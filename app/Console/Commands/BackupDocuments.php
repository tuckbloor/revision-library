<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;

class BackupDocuments extends Command
{
    protected $signature = 'documents:backup';

    protected $description = 'Create and verify a private SQLite snapshot and its document revision files';

    public function handle(): int
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->error('This backup command requires SQLite.');

            return self::FAILURE;
        }

        $root = storage_path('app/private/backups');
        File::ensureDirectoryExists($root);
        $name = now('UTC')->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        $pending = $root.'/'.$name;
        File::makeDirectory($pending);
        $snapshot = $pending.'/database.sqlite';

        try {
            DB::connection()->getPdo()->prepare('VACUUM INTO ?')->execute([$snapshot]);
            $copy = new PDO('sqlite:'.$snapshot);
            $integrity = $copy->query('PRAGMA integrity_check');
            if ($integrity === false || $integrity->fetchColumn() !== 'ok') {
                throw new RuntimeException('The SQLite snapshot failed its integrity check.');
            }

            $revisions = $copy->query('SELECT v.document_id, v.version, v.checksum, v.content, d.name
                FROM document_versions v JOIN documents d ON d.id = v.document_id
                WHERE d.temporary = 0 AND v.content IS NOT NULL ORDER BY v.document_id, v.version');
            if ($revisions === false) {
                throw new RuntimeException('Could not read the snapshot revision list.');
            }

            $integrity = null;
            $count = 0;
            foreach ($revisions as $row) {
                $bytes = base64_decode($row['content'], true);
                if ($bytes === false || ! hash_equals($row['checksum'], hash('sha256', $bytes))) {
                    throw new RuntimeException('A document revision failed its checksum.');
                }

                $extension = strtolower(pathinfo($row['name'], PATHINFO_EXTENSION));
                $folder = $pending.'/versions/'.(int) $row['document_id'].'/v'.(int) $row['version'];
                File::ensureDirectoryExists($folder);
                if (File::put($folder.'/file.'.$extension, $bytes) !== strlen($bytes)) {
                    throw new RuntimeException('A revision could not be written to the backup.');
                }
                $count++;
            }
            $revisions = null;
            $copy = null;

            $manifest = json_encode([
                'created_utc' => now('UTC')->toIso8601String(),
                'sqlite_sha256' => hash_file('sha256', $snapshot),
                'revisions' => $count,
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
            if (File::put($pending.'/manifest.pending', $manifest."\n") === false || ! rename($pending.'/manifest.pending', $pending.'/manifest.json')) {
                throw new RuntimeException('The verified backup could not be finalized.');
            }
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Verified backup {$name} with {$count} saved revisions.");

        return self::SUCCESS;
    }
}
