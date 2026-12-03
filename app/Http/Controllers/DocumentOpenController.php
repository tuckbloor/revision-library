<?php

namespace App\Http\Controllers;

use App\Services\DocumentAccess;
use App\Services\DocumentStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

class DocumentOpenController
{
    public function launch(Request $request, int $document): JsonResponse
    {
        $user = $request->user();
        $file = DocumentAccess::visible($user)->where('deleted', false)->where('id', $document)->first();
        abort_if($file === null, 404);
        $desktop = $request->boolean('desktop');
        $local = app()->environment('local')
            && PHP_OS_FAMILY === 'Windows'
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1'], true)
            && $request->getPort() === 8013;
        abort_if($desktop && ! $local, 409, 'Direct desktop opening is available on the Windows PC running this local library.');
        $token = bin2hex(random_bytes(32));
        DB::table('document_editor_sessions')->where('expires_at', '<=', now())->delete();
        DB::table('document_editor_sessions')->insert([
            'token_hash' => hash('sha256', $token),
            'user_id' => $user->id,
            'document_id' => $file->id,
            'saved_version' => $file->version,
            'expires_at' => now()->addHours(2),
        ]);

        $path = $token.'/'.rawurlencode($file->name);
        $format = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        $editor = $user->getAttribute('desktop_editor') === 'office' && in_array($format, ['docx', 'xlsx'], true) ? 'office' : 'libreoffice';
        if ($desktop) {
            if (! $this->sendToDesktop('document-server://'.$editor.'/'.$path)) {
                DB::table('document_editor_sessions')->where('token_hash', hash('sha256', $token))->delete();
                abort(503, $editor === 'office' ? 'Microsoft Office did not start. Check that it is installed or choose LibreOffice in Default editor.' : 'The local desktop launcher could not start LibreOffice. Check that LibreOffice and the launcher are running on this PC.');
            }
        }

        return response()->json([
            'address' => url('/dav/edit/'.$path),
            'local' => $local,
            'editor' => $editor,
        ])->header('Cache-Control', 'no-store');
    }

    private function sendToDesktop(string $link): bool
    {
        $queue = storage_path('app/private/desktop-launch');
        $heartbeat = $queue.'/heartbeat';
        if (! is_file($heartbeat) || filemtime($heartbeat) < time() - 5) {
            return false;
        }

        $job = $queue.'/'.bin2hex(random_bytes(16));
        $staging = $job.'.pending';
        $request = $job.'.request';
        $result = $job.'.result';
        try {
            if (file_put_contents($staging, $link) === false || ! rename($staging, $request)) {
                return false;
            }

            for ($attempt = 0; $attempt < 35; $attempt++) {
                clearstatcache(true, $result);
                if (is_file($result)) {
                    return trim((string) file_get_contents($result)) === 'started';
                }
                usleep(100_000);
            }

            return false;
        } finally {
            foreach ([$staging, $request, $result] as $temporary) {
                if (is_file($temporary)) {
                    unlink($temporary);
                }
            }
        }
    }

    public function revision(Request $request, int $document, int $version): Response
    {
        $file = DocumentAccess::visible($request->user())->where('id', $document)->first();
        abort_if($file === null, 404);
        $saved = DB::table('document_versions')->where('document_id', $document)
            ->where('version', $version)->whereNotNull('content')->first();
        abort_if($saved === null, 404);
        $extension = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));
        $name = pathinfo($file->name, PATHINFO_FILENAME)." - v{$version}.{$extension}";

        return response(base64_decode($saved->content), 200, [
            'Content-Type' => DocumentStorage::TYPES[$extension] ?? 'application/octet-stream',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $name, "version-{$version}.{$extension}"),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, int $document, DocumentStorage $storage): Response
    {
        $file = DocumentAccess::visible($request->user())->where('deleted', false)->where('id', $document)->first();
        abort_if($file === null || ! str_ends_with(strtolower($file->name), '.pdf'), 404);

        return response($storage->content($file), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition('inline', $file->name, 'document.pdf'),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'",
        ]);
    }
}
