<?php

use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\DocumentAccounts;
use App\Services\DocumentStorage;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('documents:access {email} {--role=} {--revoke}', function (): void {
    $user = User::query()->where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->fail('No account with that email exists.');
    }

    $role = $this->option('role') ?? DocumentAccess::role($user) ?? 'editor';
    if (! in_array($role, DocumentAccess::ROLES, true)) {
        $this->fail('Choose admin, editor, or viewer.');
    }

    $accounts = app(DocumentAccounts::class);
    try {
        if ($this->option('revoke')) {
            $accounts->changeRole($user, null);
            $secret = null;
        } else {
            $accounts->changeRole($user, $role);
            $secret = $accounts->setKey($user, true);
        }
    } catch (ValidationException $exception) {
        $this->fail($exception->getMessage());
    }
    $this->info($secret === null ? 'Document access revoked.' : 'Document access key (shown once): '.$secret);
});

Artisan::command('documents:export-versions', function (DocumentStorage $storage): void {
    $errors = 0;
    $count = 0;
    DB::table('document_versions as versions')
        ->join('documents', 'documents.id', '=', 'versions.document_id')
        ->where('documents.temporary', false)->whereNotNull('versions.content')
        ->select('versions.id as revision_id', 'versions.document_id', 'versions.version', 'versions.content', 'documents.name')
        ->chunkById(50, function ($rows) use ($storage, &$errors, &$count): void {
            foreach ($rows as $row) {
                $extension = strtolower(pathinfo($row->name, PATHINFO_EXTENSION));
                if ($storage->writeVersionCopy((int) $row->document_id, (int) $row->version, $extension, base64_decode($row->content))) {
                    $count++;
                } else {
                    $errors++;
                }
            }
        }, 'versions.id', 'revision_id');
    $this->info("Wrote {$count} version copies.");
    if ($errors) {
        $this->fail("Could not write {$errors} version copies.");
    }
});
