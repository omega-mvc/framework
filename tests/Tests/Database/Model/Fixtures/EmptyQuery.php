<?php

declare(strict_types=1);

namespace Tests\Database\Model\Fixtures;

use Omega\Database\Query\AbstractQuery;

/**
 * Test-only query double whose compiler produces an empty SQL string.
 *
 * @internal
 */
final class EmptyQuery extends AbstractQuery
{
    public function builder(): string
    {
        return '';
    }
}
