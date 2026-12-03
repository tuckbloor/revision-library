<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Sabre\DAV\Exception\BadRequest;
use Sabre\DAV\Exception\Conflict;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\UnsupportedMediaType;
use stdClass;

class DocumentStorage
{
    public const MAX_BYTES = 16 * 1024 * 1024;

    public const TYPES = [
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'pdf' => 'application/pdf',
    ];

    public function find(string $name): ?stdClass
    {
        return DB::table('documents')->where('name_key', mb_strtolower($name))->where('deleted', false)->first();
    }

    public function content(stdClass $document): string
    {
        $content = DB::table('document_versions')->where('document_id', $document->id)
            ->where('version', $document->version)->value('content');

        return base64_decode((string) $content);
    }

    public function save(string $name, mixed $body, User $actor, bool $createOnly = false, ?int $restoredFrom = null): string
    {
        if (! preg_match('/^[^\\\\\/:*?"<>|\p{C}]{1,180}$/u', $name) || str_ends_with($name, '.') || trim($name) !== $name) {
            throw new BadRequest('Invalid document name.');
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $temporary = str_starts_with($name, '~$') || str_starts_with($name, '.~lock.') || $extension === 'tmp';
        if (! $temporary && ! isset(self::TYPES[$extension])) {
            throw new UnsupportedMediaType('Use a Word, Excel, LibreOffice or PDF document.');
        }

        $existing = DB::table('documents')->where('name_key', mb_strtolower($name))->lockForUpdate()->first();
        if ($existing ? DocumentAccess::level($actor, $existing) !== 'edit' : ! DocumentAccess::canCreate($actor, $temporary)) {
            throw new Forbidden('You do not have edit access to this document.');
        }

        $bytes = is_resource($body) ? stream_get_contents($body, self::MAX_BYTES + 1) : (string) $body;
        if ($bytes === false || strlen($bytes) > self::MAX_BYTES) {
            throw new Forbidden('The document exceeds the 16 MiB limit.');
        }

        $checksum = hash('sha256', $bytes);
        $key = mb_strtolower($name);
        $now = now();
        $created = DB::table('documents')->insertOrIgnore([
            'name' => $name, 'name_key' => $key, 'temporary' => $temporary, 'owner_id' => $actor->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        if ($createOnly && $created !== 1) {
            throw new Conflict('This name is already in the library or archive. Choose a different name.');
        }
        $document = DB::table('documents')->where('name_key', $key)->lockForUpdate()->first();
        if (DocumentAccess::level($actor, $document) !== 'edit') {
            throw new Forbidden('You do not have edit access to this document.');
        }
        if ($restoredFrom === null && $document->checksum === $checksum && ! $document->deleted) {
            return '"'.$checksum.'"';
        }

        $version = $document->version + 1;
        DB::table('document_versions')->insert([
            'document_id' => $document->id, 'version' => $version,
            'event' => $restoredFrom !== null ? 'restored' : ($version === 1 ? 'created' : 'saved'),
            'restored_from_version' => $restoredFrom,
            'size' => strlen($bytes), 'checksum' => $checksum, 'content' => base64_encode($bytes),
            'actor_id' => $actor->id, 'saved_by' => $actor->name, 'created_at' => $now,
        ]);
        DB::table('documents')->where('id', $document->id)->update([
            'name' => $name, 'deleted' => false, 'version' => $version,
            'size' => strlen($bytes), 'checksum' => $checksum, 'saved_by' => $actor->name, 'updated_at' => $now,
        ]);

        if (! $temporary) {
            DB::afterCommit(fn () => $this->writeVersionCopy((int) $document->id, $version, $extension, $bytes));
        }

        return '"'.$checksum.'"';
    }

    public function writeVersionCopy(int $document, int $version, string $extension, string $bytes): bool
    {
        if (! isset(self::TYPES[$extension])) {
            return false;
        }

        $path = "documents/versions/{$document}/v{$version}/file.{$extension}";
        $saved = Storage::disk('local')->put($path, $bytes) === true;
        if (! $saved) {
            logger()->warning('The database revision was saved but its version folder copy could not be written.', [
                'document' => $document, 'version' => $version,
            ]);
        }

        return $saved;
    }

    public function delete(stdClass $document, User $actor): void
    {
        if (DocumentAccess::level($actor, $document) !== 'edit') {
            throw new Forbidden('You do not have edit access to this document.');
        }

        if ($document->temporary) {
            DB::table('document_versions')->where('document_id', $document->id)->delete();
            DB::table('documents')->where('id', $document->id)->delete();

            return;
        }

        $version = $document->version + 1;
        DB::table('document_versions')->insert([
            'document_id' => $document->id, 'version' => $version,
            'event' => 'removed', 'size' => 0, 'actor_id' => $actor->id,
            'saved_by' => $actor->name, 'created_at' => now(),
        ]);
        DB::table('documents')->where('id', $document->id)->update([
            'deleted' => true, 'version' => $version, 'checksum' => null,
            'size' => 0, 'updated_at' => now(), 'saved_by' => $actor->name,
        ]);
    }
}
