<?php

declare(strict_types=1);

namespace Tests\Collection;

use Omega\Collection\CollectionImmutable;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CollectionImmutable::class)]
final class PathCompletionTest extends TestCase
{
    public function testMaxCoversEveryPath(): void
    {
        $cases = [
            [[], 0],
            [[7], 7],
            [[-5, -2], -2],
            [[5, 3], 5],
            [[5, 3, 9], 9],
            [[3, 9, 5], 9],
            [['a', 'b'], 0],
            [['a', 5], 5],
            [[5, 'a'], 5],
            [[5, 'a', 9], 9],
            [[5, 'a', 3], 5],
            [[3.5, 2], 2],
            [[null, 1], 1],
            [[false, 4], 4],
            [[1, null, 3], 3],
            [[2, 1, 0, -1], 2],
            [[0, -1, 2], 2],
            [[1, 1], 1],
            [[1, 2, 2, 1], 2],
            [[1, 2, 3], 3],
            [[1, 3, 2], 3],
            [[3, 2, 1], 3],
            [[3, 1, 2], 3],
            [[2, 3, 1, 4], 4],
            [[2, 1, 3, 4], 4],
            [[2, 3, 4, 1], 4],
            [[4, 1, 2, 3], 4],
            [[2, 1, 4, 3], 4],
            [[2, 4, 1, 3], 4],
            [['a', 2, 1, 4], 4],
            [[2, 'a', 1, 4], 4],
            [[2, 1, 'a', 4], 4],
            [[2, 1, 4, 'a'], 4],
            [[null, null, 3, null], 3],
        ];

        foreach ($cases as [$values, $expected]) {
            $this->assertSame($expected, (new CollectionImmutable($values))->max());
        }

        $keyedCases = [
            [[['rank' => 10], ['rank' => 50], ['rank' => 90]], 90],
            [[['rank' => 5], ['rank' => 3]], 5],
            [[['rank' => 'x'], ['rank' => 4]], 4],
            [[[], ['rank' => 7]], 7],
            [[['rank' => 7], []], 7],
            [[['rank' => 1.5], ['rank' => 2]], 2],
            [[(object) ['rank' => 6], (object) ['rank' => 9]], 9],
        ];

        foreach ($keyedCases as [$values, $expected]) {
            $this->assertSame($expected, (new CollectionImmutable($values))->max('rank'));
        }
    }

    public function testMinCoversEveryPath(): void
    {
        $cases = [
            [[], 0],
            [[7], 7],
            [[-5, -2], -5],
            [[5, 3], 3],
            [[3, 9, 5], 3],
            [[5, 3, 9], 3],
            [['a', 'b'], 0],
            [['a', 5], 5],
            [[5, 'a'], 5],
            [[5, 'a', 3], 3],
            [[5, 'a', 9], 5],
            [[3.5, 2], 2],
            [[null, 1], 1],
            [[false, 4], 4],
            [[1, null, 3], 1],
            [[2, 1, 0, -1], -1],
            [[0, -1, 2], -1],
            [[1, 1], 1],
            [[1, 2, 2, 1], 1],
            [[1, 2, 3], 1],
            [[1, 3, 2], 1],
            [[3, 2, 1], 1],
            [[3, 1, 2], 1],
            [[2, 3, 1, 4], 1],
            [[2, 1, 3, 4], 1],
            [[2, 3, 4, 1], 1],
            [[4, 1, 2, 3], 1],
            [[2, 1, 4, 3], 1],
            [[2, 4, 1, 3], 1],
            [['a', 2, 1, 4], 1],
            [[2, 'a', 1, 4], 1],
            [[2, 1, 'a', 4], 1],
            [[2, 1, 4, 'a'], 1],
            [[null, null, 3, null], 3],
        ];

        foreach ($cases as [$values, $expected]) {
            $this->assertSame($expected, (new CollectionImmutable($values))->min());
        }

        $keyedCases = [
            [[['rank' => 10], ['rank' => 50], ['rank' => 90]], 10],
            [[['rank' => 5], ['rank' => 3]], 3],
            [[['rank' => 'x'], ['rank' => 4]], 4],
            [[[], ['rank' => 7]], 7],
            [[['rank' => 7], []], 7],
            [[['rank' => 1.5], ['rank' => 2]], 2],
            [[(object) ['rank' => 6], (object) ['rank' => 9]], 6],
        ];

        foreach ($keyedCases as [$values, $expected]) {
            $this->assertSame($expected, (new CollectionImmutable($values))->min('rank'));
        }
    }

    public function testCountIfCoversEveryPath(): void
    {
        $this->assertSame(0, (new CollectionImmutable([]))->countIf(static fn (): bool => true));
        $this->assertSame(1, (new CollectionImmutable([1]))->countIf(static fn (): bool => true));
        $this->assertSame(0, (new CollectionImmutable([1]))->countIf(static fn (): bool => false));
        $this->assertSame(2, (new CollectionImmutable([1, 2]))->countIf(static fn (): bool => true));
        $this->assertSame(0, (new CollectionImmutable([1, 2]))->countIf(static fn (): bool => false));
        $this->assertSame(1, (new CollectionImmutable([1, 2]))->countIf(
            static fn (int $item): bool => $item === 1
        ));
        $this->assertSame(1, (new CollectionImmutable([1, 2]))->countIf(
            static fn (int $item): bool => $item === 2
        ));
        $this->assertSame(2, (new CollectionImmutable([1, 2, 3, 4]))->countIf(
            static fn (int $item): bool => $item < 3
        ));

        /** @phpstan-ignore-next-line */
        $this->assertSame(0, (new CollectionImmutable([1]))->countIf(static fn (): int => 1));
        /** @phpstan-ignore-next-line */
        $this->assertSame(0, (new CollectionImmutable([1]))->countIf(static fn (): int => 0));
        /** @phpstan-ignore-next-line */
        $this->assertSame(0, (new CollectionImmutable([1]))->countIf(static fn (): string => 'yes'));
        /** @phpstan-ignore-next-line */
        $this->assertSame(0, (new CollectionImmutable([1]))->countIf(static fn (): null => null));
        /** @phpstan-ignore-next-line */
        $this->assertSame(0, (new CollectionImmutable([1, 2]))->countIf(static fn (): int => 1));
        $this->assertSame(1, (new CollectionImmutable([1, 2]))->countIf(
            static fn (int $item): bool => $item === 1
        ));
    }

    public function testEachCoversEveryPath(): void
    {
        $coll = new CollectionImmutable([1]);
        $this->assertSame($coll, $coll->each(static fn (): bool => true));

        $coll = new CollectionImmutable([1]);
        $this->assertSame($coll, $coll->each(static fn (): bool => false));

        $coll = new CollectionImmutable([1, 2]);
        $this->assertSame($coll, $coll->each(static fn (): bool => true));

        $coll = new CollectionImmutable([1, 2]);
        $this->assertSame($coll, $coll->each(static fn (): bool => false));

        $coll = new CollectionImmutable([1, 2]);
        $this->assertSame($coll, $coll->each(static fn (int $item): bool => $item === 1));

        $coll = new CollectionImmutable([1, 2, 3]);
        $this->assertSame($coll, $coll->each(static fn (int $item): bool => $item < 3));

        $coll = new CollectionImmutable([1, 2, 3]);
        $this->assertSame($coll, $coll->each(static fn (): null => null));

        $coll = new CollectionImmutable([1, 2]);
        /** @phpstan-ignore-next-line */
        $this->assertSame($coll, $coll->each(static fn (): int => 0));

        $coll = new CollectionImmutable([1, 2]);
        /** @phpstan-ignore-next-line */
        $this->assertSame($coll, $coll->each(static fn (): string => ''));

        $coll = new CollectionImmutable([1, 2]);
        /** @phpstan-ignore-next-line */
        $this->assertSame($coll, $coll->each(static fn (): int => 1));

        $coll = new CollectionImmutable([1, 2]);
        /** @phpstan-ignore-next-line */
        $this->assertSame($coll, $coll->each(static fn (): string => 'x'));

        $coll = new CollectionImmutable([1, 2, 3]);
        /** @phpstan-ignore-next-line */
        $this->assertSame($coll, $coll->each(static fn (int $item): bool|int => $item === 2 ? false : 1));
    }

    public function testPluckCoversEveryPath(): void
    {
        $this->assertSame(['a'], (new CollectionImmutable([['user' => 'a']]))->pluck('user'));
        $this->assertSame([null], (new CollectionImmutable([['id' => 1]]))->pluck('user'));
        $this->assertSame(['b'], (new CollectionImmutable([(object) ['user' => 'b']]))->pluck('user'));
        $this->assertSame([null], (new CollectionImmutable([(object) ['user' => null]]))->pluck('user'));
        $this->assertSame([], (new CollectionImmutable([42]))->pluck('user'));
        $this->assertSame(
            ['a', 'b'],
            (new CollectionImmutable([42, ['user' => 'a'], (object) ['user' => 'b'], 'x']))->pluck('user')
        );

        $this->assertSame([1 => 'a'], (new CollectionImmutable([['user' => 'a', 'id' => 1]]))->pluck('user', 'id'));
        $this->assertSame(
            ['k' => 'a'],
            (new CollectionImmutable([['user' => 'a', 'id' => 'k']]))->pluck('user', 'id')
        );
        $this->assertSame([], (new CollectionImmutable([['user' => 'a']]))->pluck('user', 'id'));
        $this->assertSame([], (new CollectionImmutable([['user' => 'a', 'id' => null]]))->pluck('user', 'id'));
        $this->assertSame([], (new CollectionImmutable([['user' => 'a', 'id' => 1.5]]))->pluck('user', 'id'));
        $this->assertSame([], (new CollectionImmutable([['user' => 'a', 'id' => true]]))->pluck('user', 'id'));
        $this->assertSame([], (new CollectionImmutable([['user' => 'a', 'id' => []]]))->pluck('user', 'id'));
        $this->assertSame([1 => null], (new CollectionImmutable([['id' => 1]]))->pluck('user', 'id'));

        $this->assertSame(
            [1 => 'a'],
            (new CollectionImmutable([(object) ['user' => 'a', 'id' => 1]]))->pluck('user', 'id')
        );
        $this->assertSame(
            ['k' => 'a'],
            (new CollectionImmutable([(object) ['user' => 'a', 'id' => 'k']]))->pluck('user', 'id')
        );
        $this->assertSame(
            [],
            (new CollectionImmutable([(object) ['user' => 'a', 'id' => null]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [],
            (new CollectionImmutable([(object) ['user' => 'a', 'id' => 1.5]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [],
            (new CollectionImmutable([(object) ['user' => 'a', 'id' => true]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [1 => null],
            (new CollectionImmutable([(object) ['user' => null, 'id' => 1]]))->pluck('user', 'id')
        );
        $this->assertSame([], (new CollectionImmutable([42]))->pluck('user', 'id'));
        $this->assertSame(
            [1 => 'a', 'k' => 'b', 2 => null],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => 1],
                42,
                (object) ['user' => 'b', 'id' => 'k'],
                ['id' => 2],
            ]))->pluck('user', 'id')
        );
        $this->assertSame(
            [1 => 'b'],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => 1],
                ['user' => 'b', 'id' => 1],
            ]))->pluck('user', 'id')
        );

        $this->assertSame(
            [null, 'a'],
            (new CollectionImmutable([['id' => 1], ['user' => 'a']]))->pluck('user')
        );
        $this->assertSame(
            ['a', null],
            (new CollectionImmutable([(object) ['user' => 'a'], (object) ['user' => null]]))->pluck('user')
        );
        $this->assertSame(
            [1 => 'a', 2 => null],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => 1],
                ['id' => 2],
            ]))->pluck('user', 'id')
        );
        $this->assertSame(
            ['k' => 'a', 2 => null],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => 'k'],
                ['id' => 2],
            ]))->pluck('user', 'id')
        );
        $this->assertSame(
            [1 => null],
            (new CollectionImmutable([['id' => 1], ['user' => 'a', 'id' => null]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [],
            (new CollectionImmutable([['user' => 'a', 'id' => 1.5]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [],
            (new CollectionImmutable([['user' => 'a', 'id' => false]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [1 => 'a'],
            (new CollectionImmutable([(object) ['user' => 'a', 'id' => 1], 42]))->pluck('user', 'id')
        );
        $this->assertSame(
            [],
            (new CollectionImmutable([42, (object) ['user' => 'a', 'id' => null]]))->pluck('user', 'id')
        );
        $this->assertSame(
            [1 => 'a', 'k' => 'b'],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => 1],
                (object) ['user' => 'b', 'id' => 'k'],
            ]))->pluck('user', 'id')
        );
        $this->assertSame(
            [1 => 'a'],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => 1],
                (object) ['user' => 'b', 'id' => null],
            ]))->pluck('user', 'id')
        );
        $this->assertSame(
            ['k' => 'b'],
            (new CollectionImmutable([
                ['user' => 'a', 'id' => null],
                (object) ['user' => 'b', 'id' => 'k'],
            ]))->pluck('user', 'id')
        );
    }

    public function testCountByCoversEveryPath(): void
    {
        $stringable = new class {
            public function __toString(): string
            {
                return 'x';
            }
        };

        $cases = [
            [[1, 1, 2], [1 => 2, 2 => 1]],
            [[1, 2], [1 => 1, 2 => 1]],
            [['1', 1], [1 => 2]],
            [[1.5, 1.5], ['1.5' => 2]],
            [[1.5, '1.5'], ['1.5' => 2]],
            [[$stringable, 'x'], ['x' => 2]],
            [[$stringable], ['x' => 1]],
            [[null, true, ['x']], []],
            [[null, 1], [1 => 1]],
            [[1, null], [1 => 1]],
            [[1.5, null], ['1.5' => 1]],
            [[$stringable, null], ['x' => 1]],
            [['a', null, 'a'], ['a' => 2]],
            [[null, null], []],
            [[1, null, 1], [1 => 2]],
            [[null, 1, null], [1 => 1]],
            [[1.5, null, 1.5], ['1.5' => 2]],
            [[$stringable, null, $stringable], ['x' => 2]],
            [[1, 1.5, 'x', $stringable, null], [1 => 1, '1.5' => 1, 'x' => 2]],
            [['a', 'b', 'a', null, 'b'], ['a' => 2, 'b' => 2]],
            [[null, 'a', null], ['a' => 1]],
            [[1.5, '1.5', 1.5], ['1.5' => 3]],
            [[$stringable, 'x', $stringable], ['x' => 3]],
            [[1, '1', 1.0, true], [1 => 3]],
        ];

        foreach ($cases as [$values, $expected]) {
            $this->assertSame($expected, (new CollectionImmutable($values))->countBy());
        }
    }
}
