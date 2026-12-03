<?php

namespace App\Http\Controllers;

use App\Services\DocumentAccess;
use App\Services\DocumentStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Sabre\DAV\Exception;
use ZipArchive;

class DocumentUploadController
{
    public function __invoke(Request $request, DocumentStorage $storage): RedirectResponse
    {
        $actor = $request->user();
        abort_unless(DocumentAccess::canCreate($actor, false), 403);
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.intdiv(self::limit(), 1024)],
            'name' => ['nullable', 'string', 'max:175'],
            'restricted' => ['sometimes', 'boolean'],
        ]);
        $restricted = $request->boolean('restricted');
        abort_if($restricted && DocumentAccess::role($actor) !== 'admin', 403);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $original = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        if (! $this->matchesFormat($file, $extension)) {
            throw ValidationException::withMessages(['file' => 'Choose a valid DOCX, XLSX, ODT, ODS, or PDF file.']);
        }

        $stem = trim($data['name'] ?? pathinfo($original, PATHINFO_FILENAME));
        $name = $stem.'.'.$extension;
        if ($stem === '' || str_starts_with($stem, '.') || str_starts_with($stem, '~$')) {
            throw ValidationException::withMessages(['name' => 'Choose a visible file name.']);
        }

        try {
            $documentId = DB::transaction(function () use ($storage, $name, $file, $actor, $restricted): int {
                $storage->save($name, $file->get(), $actor, createOnly: true);
                $document = $storage->find($name);
                DB::table('documents')->where('id', $document->id)->update(['restricted' => $restricted]);

                return (int) $document->id;
            });
        } catch (Exception $exception) {
            throw ValidationException::withMessages(['name' => $exception->getMessage()]);
        }

        return DocumentAccess::role($actor) === 'admin'
            ? to_route('document-admin.show', ['document' => $documentId])
            : to_route('dashboard', ['history' => $documentId]);
    }

    public static function limit(): int
    {
        return min(array_filter([
            DocumentStorage::MAX_BYTES,
            ini_parse_quantity((string) ini_get('upload_max_filesize')),
            ini_parse_quantity((string) ini_get('post_max_size')) - 32_768,
        ], fn (int $limit) => $limit > 0));
    }

    private function matchesFormat(UploadedFile $file, string $extension): bool
    {
        if ($extension === 'pdf') {
            return str_contains((string) file_get_contents($file->getPathname(), length: 1024), '%PDF-');
        }
        if (! isset(DocumentStorage::TYPES[$extension])) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($file->getPathname(), ZipArchive::RDONLY) !== true) {
            return false;
        }
        try {
            return match ($extension) {
                'docx' => $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('word/document.xml') !== false,
                'xlsx' => $zip->locateName('[Content_Types].xml') !== false && $zip->locateName('xl/workbook.xml') !== false,
                'odt', 'ods' => $zip->getFromName('mimetype', 128) === DocumentStorage::TYPES[$extension]
                    && $zip->locateName('content.xml') !== false,
                default => false,
            };
        } finally {
            $zip->close();
        }
    }
}
