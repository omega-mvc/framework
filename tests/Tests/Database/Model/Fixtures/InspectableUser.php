<?php

declare(strict_types=1);

namespace Tests\Database\Model\Fixtures;

use Omega\Database\Model\Model;
use Tests\Database\Support\User;

/**
 * Test-only model that exposes the protected fluent query state.
 *
 * @internal
 * @property-read array<string, bool|int|string|null> $selfRelation
 * @property-read mixed $scalarRelation
 */
final class InspectableUser extends User
{
    /**
     * @return array{0: int, 1: int, 2: int}
     */
    public function limits(): array
    {
        return [$this->limitStart, $this->limitEnd, $this->offset];
    }

    /**
     * @return array<string, string>
     */
    public function sortOrder(): array
    {
        return $this->sortOrder;
    }

    /**
     * @param array<array<array-key, mixed>> $fresh
     */
    public function setFresh(array $fresh): void
    {
        $this->fresh = $fresh;
    }

    public function selfRelation(): Model
    {
        return $this;
    }

    public function scalarRelation(): string
    {
        return 'scalar';
    }
}
