<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

final class AsyncResultStub
{
    /**
     * @param list<object> $contents
     */
    public function __construct(
        private ?string $contentType = null,
        private ?AsyncBodyStub $body = null,
        private mixed $lastModified = null,
        private ?int $contentLength = null,
        private mixed $key = null,
        private array $contents = [],
        private bool $success = true
    ) {
    }

    public function getContentType(): ?string
    {
        return $this->contentType;
    }

    public function getBody(): ?AsyncBodyStub
    {
        return $this->body;
    }

    public function getLastModified(): mixed
    {
        return $this->lastModified;
    }

    public function getContentLength(): ?int
    {
        return $this->contentLength;
    }

    public function getKey(): mixed
    {
        return $this->key;
    }

    /**
     * @return list<object>
     */
    public function getContents(bool $withPrefix = false): array
    {
        return $this->contents;
    }

    public function isSuccess(): bool
    {
        return $this->success;
    }
}
