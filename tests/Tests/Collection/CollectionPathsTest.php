<?php

declare(strict_types=1);

namespace Tests\Collection;

use Omega\Collection\Collection;
use PHPUnit\Framework\Attributes\CoversClass;
use stdClass;
use Tests\TestCase;

#[CoversClass(Collection::class)]
final class CollectionPathsTest extends TestCase
{
    public function testFilterByConditionCoversAllBranches(): void
    {
        $this->assertSame([], (new Collection([]))->filter(static fn (mixed $value): bool => true)->all());
        $this->assertSame([0 => 1], (new Collection([1]))->filter(static fn (mixed $value): bool => true)->all());
        $this->assertSame([], (new Collection([1]))->filter(static fn (mixed $value): bool => false)->all());
        $this->assertSame([0 => 1], (new Collection([1]))->reject(static fn (mixed $value): bool => false)->all());
        $this->assertSame([], (new Collection([1]))->reject(static fn (mixed $value): bool => true)->all());
        $this->assertSame(
            [0 => 1, 2 => 3],
            (new Collection([1, 2, 3]))->filter(
                static fn (int $value, int $key = 0): bool => 0 === $key || 2 === $key
            )->all()
        );
        $this->assertSame(
            [0 => 1],
            (new Collection([1, 2, 3]))->reject(
                static fn (int $value, int $key = 0): bool => 0 !== $key
            )->all()
        );
    }

    public function testExceptCoversAllBranches(): void
    {
        $this->assertSame([], (new Collection([]))->except([])->all());
        $this->assertSame(['a' => 1], (new Collection(['a' => 1]))->except([])->all());
        $this->assertSame([], (new Collection(['a' => 1]))->except(['a'])->all());
        $this->assertSame(['b' => 2], (new Collection(['a' => 1, 'b' => 2]))->except(['a'])->all());
        $this->assertSame([], (new Collection(['a' => 1, 'b' => 2]))->except(['a', 'b'])->all());
        $this->assertSame(['a' => 1, 'b' => 2], (new Collection(['a' => 1, 'b' => 2]))->except(['c'])->all());
    }

    public function testOnlyCoversAllBranches(): void
    {
        $this->assertSame([], (new Collection([]))->only([])->all());
        $this->assertSame([], (new Collection(['a' => 1]))->only([])->all());
        $this->assertSame(['a' => 1], (new Collection(['a' => 1]))->only(['a'])->all());
        $this->assertSame(['b' => 2], (new Collection(['a' => 1, 'b' => 2]))->only(['b'])->all());
        $this->assertSame(['a' => 1, 'b' => 2], (new Collection(['a' => 1, 'b' => 2]))->only(['a', 'b'])->all());
        $this->assertSame([], (new Collection(['a' => 1]))->only(['b'])->all());
    }

    public function testAssocByCoversAllBranches(): void
    {
        $this->assertSame([], (new Collection([]))->assocBy(static fn (mixed $value): array => ['k' => $value])->all());
        $this->assertSame([], (new Collection([1]))->assocBy(static fn (mixed $value): array => [])->all());
        $this->assertSame(
            ['k' => 1],
            (new Collection([1]))->assocBy(static fn (mixed $value): array => ['k' => $value])->all()
        );
        $callable = static fn (int $value, int $key = 0): array => 0 === $key ? ['k0' => $value] : ['k1' => $value];
        $this->assertSame(['k0' => 1, 'k1' => 2], (new Collection([1, 2]))->assocBy($callable)->all());
        $callable = static fn (int $value, int $key = 0): array => 0 === $key ? [] : ['k1' => $value];
        $this->assertSame(['k1' => 2], (new Collection([1, 2]))->assocBy($callable)->all());
    }

    public function testDiffCoversAllBranches(): void
    {
        $unstringable = new stdClass();
        $stringable = new class {
            public function __toString(): string
            {
                return 'x';
            }
        };

        $this->assertSame([], (new Collection([]))->diff([])->all());
        $this->assertSame([0 => 1], (new Collection([1]))->diff([])->all());
        $this->assertSame([], (new Collection([1]))->diff([1])->all());
        $this->assertSame([0 => 1], (new Collection([1]))->diff([$unstringable])->all());
        $this->assertSame([0 => $unstringable], (new Collection([$unstringable]))->diff([])->all());
        $this->assertSame([0 => $unstringable], (new Collection([$unstringable, 1]))->diff([1])->all());
        $this->assertSame([], (new Collection([1.5]))->diff(['1.5'])->all());
        $this->assertSame([0 => 'a'], (new Collection(['a']))->diff([1])->all());
        $this->assertSame([], (new Collection([$stringable]))->diff(['x'])->all());
        $this->assertSame([0 => $stringable], (new Collection([$stringable]))->diff(['y'])->all());
        $this->assertSame([0 => true, 1 => [1]], (new Collection([true, [1]]))->diff([])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([1, 2]))->diff([3])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([1, 2]))->diff([$unstringable])->all());
        $this->assertSame([0 => $unstringable, 1 => 2], (new Collection([$unstringable, 2]))->diff([3])->all());
        $this->assertSame(
            [0 => $unstringable, 1 => 2],
            (new Collection([$unstringable, 2]))->diff([$unstringable])->all()
        );
        $this->assertSame([0 => 1], (new Collection([1, 2]))->diff([2])->all());
        $this->assertSame([], (new Collection([]))->diff([3])->all());
        $this->assertSame([], (new Collection([]))->diff([$unstringable])->all());
    }

    public function testComplementCoversAllBranches(): void
    {
        $unstringable = new stdClass();
        $stringable = new class {
            public function __toString(): string
            {
                return 'x';
            }
        };

        $this->assertSame([], (new Collection([]))->complement([])->all());
        $this->assertSame([0 => 1], (new Collection([]))->complement([1])->all());
        $this->assertSame([], (new Collection([1]))->complement([1])->all());
        $this->assertSame([0 => 1], (new Collection([$unstringable]))->complement([1])->all());
        $this->assertSame([0 => $unstringable], (new Collection([1]))->complement([$unstringable])->all());
        $this->assertSame([0 => $unstringable], (new Collection([1]))->complement([$unstringable, 1])->all());
        $this->assertSame([0 => 1.5], (new Collection([]))->complement([1.5])->all());
        $this->assertSame([], (new Collection(['x']))->complement([$stringable])->all());
        $this->assertSame([0 => $stringable], (new Collection(['y']))->complement([$stringable])->all());
        $this->assertSame([0 => true, 1 => [1]], (new Collection([]))->complement([true, [1]])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([]))->complement([1, 2])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([$unstringable]))->complement([1, 2])->all());
        $this->assertSame([0 => $unstringable, 1 => 2], (new Collection([3]))->complement([$unstringable, 2])->all());
        $this->assertSame([0 => 1], (new Collection([2]))->complement([1, 2])->all());
        $this->assertSame([], (new Collection([3]))->complement([])->all());
        $this->assertSame([], (new Collection([$unstringable]))->complement([])->all());
    }

    public function testDiffAssocCoversAllBranches(): void
    {
        $unstringable = new stdClass();

        $this->assertSame([], (new Collection([]))->diffAssoc([])->all());
        $this->assertSame([0 => 1], (new Collection([1]))->diffAssoc([])->all());
        $this->assertSame([], (new Collection([1]))->diffAssoc([0 => 1])->all());
        $this->assertSame([0 => 1], (new Collection([1]))->diffAssoc([0 => 2])->all());
        $this->assertSame([0 => $unstringable], (new Collection([$unstringable]))->diffAssoc([])->all());
        $this->assertSame([0 => 1], (new Collection([1]))->diffAssoc([0 => $unstringable])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([1, 2]))->diffAssoc([0 => 3, 1 => 4])->all());
        $this->assertSame([1 => 2], (new Collection([1, 2]))->diffAssoc([0 => 1, 1 => 4])->all());
        $this->assertSame(['a' => 1], (new Collection(['a' => 1]))->diffAssoc(['b' => 1])->all());
        $this->assertSame([0 => $unstringable, 1 => 2], (new Collection([$unstringable, 2]))->diffAssoc([])->all());
        $this->assertSame([0 => $unstringable], (new Collection([$unstringable, 2]))->diffAssoc([1 => 2])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([1, 2]))->diffAssoc([3 => 3])->all());
    }

    public function testComplementAssocCoversAllBranches(): void
    {
        $unstringable = new stdClass();

        $this->assertSame([], (new Collection([]))->complementAssoc([])->all());
        $this->assertSame([0 => 1], (new Collection([]))->complementAssoc([0 => 1])->all());
        $this->assertSame([], (new Collection([1]))->complementAssoc([0 => 1])->all());
        $this->assertSame([0 => 1], (new Collection([2]))->complementAssoc([0 => 1])->all());
        $this->assertSame([0 => $unstringable], (new Collection([]))->complementAssoc([0 => $unstringable])->all());
        $this->assertSame([0 => 1], (new Collection([$unstringable]))->complementAssoc([0 => 1])->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([]))->complementAssoc([0 => 1, 1 => 2])->all());
        $this->assertSame([1 => 2], (new Collection([1]))->complementAssoc([0 => 1, 1 => 2])->all());
        $this->assertSame(['b' => 1], (new Collection(['a' => 1]))->complementAssoc(['b' => 1])->all());
        $this->assertSame(
            [0 => $unstringable, 1 => 2],
            (new Collection([]))->complementAssoc([$unstringable, 2])->all()
        );
        $this->assertSame(
            [1 => $unstringable],
            (new Collection([2]))->complementAssoc([0 => 2, 1 => $unstringable])->all()
        );
        $this->assertSame([0 => 1, 1 => 2], (new Collection([]))->complementAssoc([0 => 1, 1 => 2])->all());
    }

    public function testFlattenRecursingCoversAllBranches(): void
    {
        $this->assertSame([], (new Collection([]))->flatten()->all());
        $this->assertSame([0 => 1], (new Collection([1]))->flatten()->all());
        $this->assertSame(['a' => 1], (new Collection(['a' => 1]))->flatten()->all());
        $this->assertSame([], (new Collection([[]]))->flatten()->all());
        $this->assertSame([1, 2], (new Collection([[1, 2]]))->flatten()->all());
        $this->assertSame([1, 2], (new Collection([new Collection([1, 2])]))->flatten()->all());
        $this->assertSame([1, ['a' => 2]], (new Collection([[1, ['a' => 2]]]))->flatten(1)->all());
        $this->assertSame([1, 2], (new Collection([[1, [2]]]))->flatten()->all());
        $this->assertSame([1, 2, 3, 4], (new Collection([[1, 2], [3, 4]]))->flatten()->all());
        $this->assertSame([1, 2], (new Collection([[1], 2]))->flatten()->all());
        $this->assertSame(['a' => 1, 'b' => 2], (new Collection([['a' => 1], ['b' => 2]]))->flatten()->all());
        $this->assertSame(['a' => 2], (new Collection([['a' => 1], ['a' => 2]]))->flatten()->all());
        $this->assertSame([0 => 1, 1 => 2], (new Collection([[1], [2]]))->flatten()->all());
        $this->assertSame([1, 2, 3], (new Collection([[1, [2, 3]]]))->flatten(2)->all());
        $this->assertSame([], (new Collection([]))->flatten(1)->all());
        $this->assertSame(['a' => 1], (new Collection([new Collection(['a' => 1])]))->flatten()->all());
        $this->assertSame([1, 2], (new Collection([new Collection([1]), new Collection([2])]))->flatten()->all());
        $this->assertSame([0 => ['a' => 1]], (new Collection([new Collection([['a' => 1]])]))->flatten(1)->all());
        $this->assertSame(
            [[1], [2]],
            (new Collection([new Collection([[1]]), new Collection([[2]])]))->flatten(1)->all()
        );
        $this->assertSame(['a' => 1], (new Collection([new Collection([['a' => 1]])]))->flatten()->all());
        $this->assertSame([1, 2], (new Collection([new Collection([[1]]), new Collection([[2]])]))->flatten()->all());
        $this->assertSame([0 => ['a' => 1]], (new Collection([[['a' => 1]]]))->flatten(1)->all());
        $this->assertSame([[1], [2]], (new Collection([[[1]], [[2]]]))->flatten(1)->all());
        $this->assertSame(['a' => 1], (new Collection([[['a' => 1]]]))->flatten()->all());
        $this->assertSame([1, 2], (new Collection([[[1]], [[2]]]))->flatten()->all());
        $this->assertSame([1 => 1], (new Collection([new Collection([]), 1]))->flatten()->all());
        $this->assertSame([1 => 1], (new Collection([[[]], 1]))->flatten()->all());
    }
}
