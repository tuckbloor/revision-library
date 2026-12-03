<?php

namespace App\Services;

use App\Models\User;
use Sabre\DAV\Collection;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;

class DocumentCollection extends Collection
{
    public function __construct(private DocumentStorage $storage, private User $actor, private ?int $documentId = null) {}

    public function getName(): string
    {
        return 'documents';
    }

    public function getChildren(): array
    {
        return DocumentAccess::visible($this->actor)->where('deleted', false)->when($this->documentId !== null, fn ($query) => $query->where('id', $this->documentId))->orderBy('name')
            ->get()->map(fn ($document) => new DocumentFile($this->storage, $this->actor, $document))->all();
    }

    public function getChild($name): DocumentFile
    {
        $document = $this->storage->find($name);
        if (! $document || ($this->documentId !== null && (int) $document->id !== $this->documentId) || DocumentAccess::level($this->actor, $document) === 'none') {
            throw new NotFound('Document not found.');
        }

        return new DocumentFile($this->storage, $this->actor, $document);
    }

    public function childExists($name): bool
    {
        $document = $this->storage->find($name);

        return $document && ($this->documentId === null || (int) $document->id === $this->documentId) && DocumentAccess::level($this->actor, $document) !== 'none';
    }

    public function createFile($name, $data = null): string
    {
        if ($this->documentId !== null) {
            throw new Forbidden('This editing link only permits saving the selected file.');
        }

        return $this->storage->save($name, $data, $this->actor);
    }
}
