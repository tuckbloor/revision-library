<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\DocumentAccounts;
use App\Services\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Sabre\DAV\Locks\Backend\PDO;

class DocumentAdminController
{
    public function index(Request $request): Response|RedirectResponse
    {
        $search = trim($request->string('q')->toString());
        $selected = $request->integer('document');
        if ($selected > 0) {
            return to_route('document-admin.show', ['document' => $selected] + ($search !== '' ? ['q' => $search] : []));
        }

        return $this->render($request);
    }

    public function show(Request $request, Document $document): Response
    {
        abort_if($document->getAttribute('temporary'), 404);

        return $this->render($request, $document);
    }

    private function render(Request $request, ?Document $document = null): Response
    {
        $documents = Document::query()->where('temporary', false);
        $selected = $document?->getKey();
        $search = trim($request->string('q')->toString());

        return Inertia::render('DocumentAdmin', [
            'documents' => (clone $documents)->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
                ->orderBy('name')->paginate(12, ['id', 'name', 'restricted', 'deleted', 'version'])->withQueryString(),
            'document' => $document?->only(['id', 'name', 'restricted', 'deleted', 'version', 'saved_by']),
            'history' => $document ? DB::table('document_versions')->where('document_id', $selected)
                ->select('version', 'event', 'checksum', 'saved_by', 'created_at', 'restored_from_version')
                ->orderByDesc('version')->simplePaginate(12, pageName: 'version_page')->withQueryString() : null,
            'grants' => DB::table('document_permissions')->join('users', 'users.id', '=', 'document_permissions.user_id')
                ->where('document_id', $selected)->orderBy('users.email')->get(['email', 'name', 'level']),
            'staff' => User::query()->orderBy('email')->paginate(12, ['id', 'name', 'email', 'document_role'], 'staff_page')->withQueryString(),
            'search' => $search,
            'issuedKey' => $request->session()->get('issued_document_key'),
            'davUrl' => url('/dav/'),
            'hasKey' => (bool) $request->user()->getAttribute('dav_secret_hash'),
        ]);
    }

    public function updateRole(Request $request, User $user, DocumentAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['role' => ['required', Rule::in([...DocumentAccess::ROLES, 'none'])]]);
        $accounts->changeRole($user, $data['role'] === 'none' ? null : $data['role'], $request->user());

        return back();
    }

    public function updateKey(Request $request, User $user, DocumentAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['issue', 'revoke'])]]);
        $key = $accounts->setKey($user, $data['action'] === 'issue', $request->user());

        return back()->with('issued_document_key', $key ? ['email' => $user->email, 'value' => $key] : null);
    }

    public function updateDocument(Request $request, int $document): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:180'], 'restricted' => ['required', 'boolean']]);
        DB::transaction(function () use ($document, $data): void {
            $file = DB::table('documents')->where('temporary', false)->where('id', $document)->lockForUpdate()->first();
            abort_unless($file !== null, 404);
            $name = $data['name'];
            if ($name !== $file->name) {
                $oldType = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
                if (! preg_match('/^[^\\\\\/:*?"<>|\p{C}]{1,180}$/u', $name) || str_starts_with($name, '.')
                    || str_starts_with($name, '~$') || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== $oldType) {
                    throw ValidationException::withMessages(['name' => 'Use a valid file name and keep its extension.']);
                }
                if ((new PDO(DB::connection()->getPdo()))->getLocks($file->name, false)) {
                    throw ValidationException::withMessages(['name' => 'Close the document in its editor before renaming it.']);
                }
                if (DB::table('documents')->where('name_key', mb_strtolower($name))->where('id', '<>', $document)->exists()) {
                    throw ValidationException::withMessages(['name' => 'This name is already in the library or archive.']);
                }
            }
            DB::table('documents')->where('id', $document)->update([
                'name' => $name, 'name_key' => mb_strtolower($name), 'restricted' => $data['restricted'],
            ]);
        });

        return back();
    }

    public function restoreVersion(Request $request, int $document, int $version, DocumentStorage $storage): RedirectResponse
    {
        $expected = $request->validate(['current_version' => ['required', 'integer', 'min:1']])['current_version'];
        DB::transaction(function () use ($request, $document, $version, $expected, $storage): void {
            $file = DB::table('documents')->where('temporary', false)->where('id', $document)->lockForUpdate()->first();
            abort_if($file === null, 404);
            if ((int) $file->version !== (int) $expected) {
                throw ValidationException::withMessages(['current_version' => 'A newer version was saved. Check the updated history before restoring.']);
            }
            if ($version >= (int) $file->version) {
                throw ValidationException::withMessages(['version' => 'Choose an earlier version to restore.']);
            }
            if ((new PDO(DB::connection()->getPdo()))->getLocks($file->name, false)) {
                throw ValidationException::withMessages(['version' => 'Close the document in its editor before restoring an earlier version.']);
            }

            $revision = DB::table('document_versions')->where('document_id', $document)
                ->where('version', $version)->whereNotNull('content')->first();
            abort_if($revision === null, 404);
            $bytes = base64_decode($revision->content, true);
            if ($bytes === false || ! hash_equals((string) $revision->checksum, hash('sha256', $bytes))) {
                throw ValidationException::withMessages(['version' => 'The saved copy failed its integrity check. The current file was kept.']);
            }

            $storage->save($file->name, $bytes, $request->user(), restoredFrom: $version);
        }, 3);

        return back();
    }

    public function updateGrant(Request $request, int $document): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', Rule::exists('users', 'email')->whereNotNull('document_role')],
            'level' => ['required', Rule::in(['inherit', 'none', 'read', 'edit'])],
        ]);
        abort_unless(DB::table('documents')->where('id', $document)->where('temporary', false)->exists(), 404);
        $user = User::query()->where('email', $data['email'])->firstOrFail();
        if (DocumentAccess::role($user) === 'admin') {
            throw ValidationException::withMessages(['email' => 'Administrators already have full access.']);
        }
        $key = ['document_id' => $document, 'user_id' => $user->id];
        if ($data['level'] === 'inherit') {
            DB::table('document_permissions')->where($key)->delete();
        } else {
            DB::table('document_permissions')->upsert([$key + ['level' => $data['level']]], ['document_id', 'user_id'], ['level']);
        }

        return back();
    }
}
