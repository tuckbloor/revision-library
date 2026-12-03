<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DocumentAccess;
use App\Services\DocumentCollection;
use App\Services\DocumentStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Sabre\DAV\Exception as DavException;
use Sabre\DAV\Locks\Backend\PDO;
use Sabre\DAV\Locks\Plugin;
use Sabre\DAV\Server;
use Sabre\HTTP\Request as DavRequest;
use Sabre\HTTP\Response as DavResponse;
use Symfony\Component\HttpFoundation\Response;

class DocumentDavController
{
    public function __invoke(Request $request, DocumentStorage $storage): Response
    {
        $localLoopback = app()->environment('local')
            && in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true)
            && in_array($request->getHost(), ['localhost', '127.0.0.1', '::1'], true);
        abort_unless($localLoopback || $request->isSecure(), 403, 'HTTPS is required.');

        if ($request->isMethod('OPTIONS')) {
            return response('', 200, [
                'Allow' => 'OPTIONS, GET, HEAD, PROPFIND, PUT, LOCK, UNLOCK, DELETE, COPY, MOVE',
                'DAV' => '1, 2',
                'MS-Author-Via' => 'DAV',
                'Cache-Control' => 'no-store',
            ]);
        }

        $ticket = $request->route('ticket');
        $documentId = null;
        $sessionKey = null;
        $base = '/dav/';
        if (is_string($ticket)) {
            $sessionKey = hash('sha256', $ticket);
            $session = DB::table('document_editor_sessions')->where('token_hash', $sessionKey)
                ->where('expires_at', '>', now())->first();
            abort_if($session === null, 404);
            $actor = User::query()->whereKey($session->user_id)->firstOrFail();
            $documentId = (int) $session->document_id;
            $file = DocumentAccess::visible($actor)->where('id', $documentId)->where('deleted', false)->first();
            abort_if($file === null, 404);
            $path = $request->route('path');
            abort_if(is_string($path) && $path !== '' && $path !== $file->name, 404);
            if (in_array($request->getRealMethod(), ['PUT', 'LOCK', 'UNLOCK'], true)) {
                abort_unless($path === $file->name && DocumentAccess::level($actor, $file) === 'edit', 403);
            }
            $base .= 'edit/'.$ticket.'/';
        } else {
            abort_if(str_starts_with($request->getPathInfo(), '/dav/edit/'), 405);
            $actor = $this->authenticate($request);
            if ($actor instanceof Response) {
                return $actor;
            }
        }

        $server = new Server(new DocumentCollection($storage, $actor, $documentId));
        $server->setBaseUri($base);
        $server->addPlugin(new Plugin(new PDO(DB::connection()->getPdo())));
        $headers = $request->headers->all();
        unset($headers['authorization']);
        $input = new DavRequest($request->getRealMethod(), $request->getRequestUri(), $headers, $request->getContent(true));
        $input->setBaseUrl($base);
        $output = new DavResponse;
        $server->httpRequest = $input;
        $server->httpResponse = $output;

        try {
            if (in_array($request->getRealMethod(), ['COPY', 'MOVE'], true)
                && DocumentAccess::role($actor) !== 'admin'
                && $storage->find($input->getPath())?->restricted) {
                return response('An administrator must move or copy a restricted file.', 403);
            }
            if (in_array($request->getRealMethod(), ['LOCK', 'UNLOCK', 'PROPPATCH'], true)) {
                $name = $input->getPath();
                $document = $storage->find($name);
                if ($document ? DocumentAccess::level($actor, $document) !== 'edit' : ! DocumentAccess::canCreate($actor, false)) {
                    return response('You do not have edit access to this document.', 403);
                }
            }
            $invoke = fn () => $server->invokeMethod($input, $output, false);
            if (in_array($request->getRealMethod(), ['GET', 'HEAD', 'OPTIONS', 'PROPFIND'], true)) {
                $invoke();
            } else {
                DB::transaction(function () use ($invoke, $request, $output, $documentId, $sessionKey): void {
                    if ($sessionKey === null || ! $request->isMethod('PUT')) {
                        $invoke();

                        return;
                    }

                    $session = DB::table('document_editor_sessions')->where('token_hash', $sessionKey);
                    $version = DB::table('documents')->where('id', $documentId)->lockForUpdate()->value('version');
                    abort_if((int) $session->value('saved_version') !== (int) $version, 412, 'A newer revision was saved. Your changes have not replaced it.');
                    $invoke();

                    if ($output->getStatus() >= 200 && $output->getStatus() < 300) {
                        $session->update(['saved_version' => DB::table('documents')->where('id', $documentId)->value('version')]);
                    }
                });
            }
        } catch (DavException $exception) {
            return response($exception->getMessage(), $exception->getHTTPCode(), $exception->getHTTPHeaders($server));
        }

        $body = $output->getBody();
        $responseHeaders = $output->getHeaders();
        $responseHeaders['Cache-Control'] = 'private, no-store';
        $responseHeaders['X-Content-Type-Options'] = 'nosniff';
        if (is_resource($body)) {
            return response()->stream(static function () use ($body): void {
                fpassthru($body);
                fclose($body);
            }, $output->getStatus(), $responseHeaders);
        }

        if (! is_string($body) && is_callable($body)) {
            return response()->stream(function () use ($body): void {
                $body();
            }, $output->getStatus(), $responseHeaders);
        }

        return response(is_string($body) ? $body : '', $output->getStatus(), $responseHeaders);
    }

    private function authenticate(Request $request): User|Response
    {
        $email = (string) $request->getUser();
        $secret = (string) $request->getPassword();
        $throttle = 'dav-auth:'.$request->ip();
        if (RateLimiter::tooManyAttempts($throttle, 20)) {
            return response('Too many authentication attempts.', 429, ['Retry-After' => (string) RateLimiter::availableIn($throttle)]);
        }
        $actor = User::query()->where('email', $email)->first();
        $secretHash = $actor?->getAttribute('dav_secret_hash');
        if (! $actor || DocumentAccess::role($actor) === null || ! is_string($secretHash) || ! hash_equals($secretHash, hash('sha256', $secret))) {
            if ($email !== '' || $secret !== '') {
                RateLimiter::hit($throttle, 60);
            }

            return response('Sign in with your document access key.', 401, ['WWW-Authenticate' => 'Basic realm="Staff documents"']);
        }

        return $actor;
    }
}
