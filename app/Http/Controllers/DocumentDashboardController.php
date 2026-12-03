<?php

namespace App\Http\Controllers;

use App\Services\DocumentAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

class DocumentDashboardController
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $role = DocumentAccess::role($user);
        $search = trim((string) $request->query('q', ''));
        $type = $request->query('type');
        $type = in_array($type, ['docx', 'xlsx', 'pdf', 'odt', 'ods'], true) ? $type : '';
        $visible = DocumentAccess::visible($user);
        $summary = (clone $visible)->where('deleted', false)->selectRaw(
            "COUNT(*) AS total,
             SUM(CASE WHEN name_key LIKE '%.docx' OR name_key LIKE '%.odt' THEN 1 ELSE 0 END) AS word,
             SUM(CASE WHEN name_key LIKE '%.xlsx' OR name_key LIKE '%.ods' THEN 1 ELSE 0 END) AS spreadsheets,
             SUM(CASE WHEN name_key LIKE '%.pdf' THEN 1 ELSE 0 END) AS pdf"
        )->first();
        $query = (clone $visible)->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when($type !== '', fn ($query) => $query->where('name_key', 'like', '%.'.$type));
        $selected = $request->integer('history');
        $selectedDocument = $selected ? (clone $visible)->where('id', $selected)->first() : null;
        $selectedFile = $selectedDocument?->id;
        $page = $query->orderBy('deleted')->orderBy('name')->orderBy('id')->paginate(12)->withQueryString()
            ->through(fn (stdClass $document) => [
                'id' => $document->id, 'name' => $document->name, 'size' => $document->size,
                'version' => $document->version, 'saved_by' => $document->saved_by, 'updated_at' => $document->updated_at,
                'deleted' => (bool) $document->deleted, 'restricted' => (bool) $document->restricted,
                'can_edit' => DocumentAccess::level($user, $document) === 'edit',
            ]);

        return Inertia::render('Dashboard', [
            'staff' => $role !== null,
            'uploadLimit' => DocumentUploadController::limit(),
            'role' => $role,
            'hasKey' => (bool) $user->getAttribute('dav_secret_hash'),
            'davUrl' => url('/dav/'),
            'documents' => $page,
            'summary' => [
                'total' => (int) ($summary->total ?? 0),
                'word' => (int) ($summary->word ?? 0),
                'spreadsheets' => (int) ($summary->spreadsheets ?? 0),
                'pdf' => (int) ($summary->pdf ?? 0),
            ],
            'selected' => $selectedFile,
            'selectedDocument' => $selectedDocument ? [
                'id' => $selectedDocument->id,
                'name' => $selectedDocument->name,
                'version' => $selectedDocument->version,
                'saved_by' => $selectedDocument->saved_by,
                'deleted' => (bool) $selectedDocument->deleted,
                'restricted' => (bool) $selectedDocument->restricted,
                'can_edit' => DocumentAccess::level($user, $selectedDocument) === 'edit',
            ] : null,
            'search' => $search,
            'fileType' => $type,
            'view' => $request->query('view') === 'grid' ? 'grid' : 'table',
        ]);
    }
}
