<?php

declare(strict_types=1);

namespace Tests\Database\Model\Fixtures;

use Omega\Database\Model\Model;
use Omega\Database\Model\ModelCollection;
use Tests\Database\Support\User;

/**
 * Test-only model forcing buildRelation to return the wrong relation type.
 *
 * @internal
 */
final class BrokenRelationProbe extends User
{
    public bool $returnsCollection = false;

    protected function buildRelation(string $model, ?string $ref, bool $multiple): Model|ModelCollection
    {
        if ($this->returnsCollection) {
            return new ModelCollection([], $this);
        }

        return new static($this->pdo, []);
    }
}
