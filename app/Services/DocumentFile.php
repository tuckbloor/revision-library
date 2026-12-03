<?php

namespace App\Services;

use App\Models\User;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\File;
use stdClass;

class DocumentFile extends File
{
    public function __construct(private DocumentStorage $storage, private User $actor, private stdClass $document) {}

    public function getName(): string
    {
        return $this->document->name;
    }

    public function get(): string
    {
        return $this->storage->content($this->document);
    }

    public function put($data): string
    {
        return $this->storage->save($this->getName(), $data, $this->actor);
    }

    public function getSize(): int
    {
        return (int) $this->document->size;
    }

    public function getLastModified(): int
    {
        return (int) strtotime($this->document->updated_at);
    }

    public function getETag(): string
    {
        return '"'.$this->document->checksum.'"';
    }

    public function getContentType(): string
    {
        return DocumentStorage::TYPES[strtolower(pathinfo($this->getName(), PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }

    public function delete(): void
    {
        $this->storage->delete($this->document, $this->actor);
    }

    public function setName($name): void
    {
        if (DocumentAccess::level($this->actor, $this->document) !== 'edit') {
            throw new Forbidden('You do not have edit access to this document.');
        }
        if (mb_strtolower($name) !== mb_strtolower($this->getName())) {
            $this->storage->save($name, $this->get(), $this->actor);
            $this->delete();
        }
    }
}
