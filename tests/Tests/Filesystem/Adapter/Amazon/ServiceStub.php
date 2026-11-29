<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

use Exception;

final class ServiceStub
{
    /** @var array<string, list<list<mixed>>> */
    public array $calls = [];

    /**
     * @param array<string, mixed> $returns
     * @param list<string>         $throws
     */
    public function __construct(public array $returns = [], public array $throws = [])
    {
    }

    /**
     * @param list<mixed> $arguments
     */
    public function __call(string $name, array $arguments): mixed
    {
        $this->calls[$name][] = $arguments;

        if (in_array($name, $this->throws, true)) {
            throw new Exception($name);
        }

        return $this->returns[$name] ?? null;
    }
}
