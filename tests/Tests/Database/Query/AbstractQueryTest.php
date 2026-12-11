<?php

/**
 * Part of Omega - Tests\Database\Query Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Database\Query;

use InvalidArgumentException;
use Omega\Database\Query\AbstractQuery;
use Omega\Database\Query\Bind;
use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Where;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use Tests\Database\Query\Fixtures\ConcreteQuery;
use Tests\TestCase;

#[CoversClass(AbstractQuery::class)]
final class AbstractQueryTest extends TestCase
{
    public function testItResetsAllMutableQueryState(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');
        $query->setSubQuery(new InnerQuery(table: 'orders'));
        $query->setColumn(['id']);
        $query->setBinds([Bind::set('id', 1)]);
        $query->setLimitRange(5, 10);
        $query->setWhere(['users.id = :id']);
        $query->setGroupFilters([['filters' => [], 'strict' => false]]);
        $query->setFilters(['id' => $this->filter(1, 'id')]);
        $query->setStrictMode(false);

        $this->assertSame($query, $query->reset());

        $this->assertSame('', $this->read($query, 'table'));
        $this->assertNull($this->read($query, 'subQuery'));
        $this->assertSame(['*'], $this->read($query, 'column'));
        $this->assertSame([], $this->read($query, 'binds'));
        $this->assertSame(0, $this->read($query, 'limitStart'));
        $this->assertSame(0, $this->read($query, 'limitEnd'));
        $this->assertSame([], $this->read($query, 'where'));
        $this->assertSame([], $this->read($query, 'groupFilters'));
        $this->assertSame([], $this->read($query, 'filters'));
        $this->assertTrue($this->read($query, 'strictMode'));
    }

    public function testItBuildsAnEmptyQueryByDefault(): void
    {
        $this->assertSame('', (new ConcreteQuery())->build());
    }

    public function testItPrefixesUnqualifiedColumnsWithTheTableName(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');

        $result = $query->splitFilterGroup([
            'filters' => ['name' => $this->filter('John', 'name')],
            'strict'  => true,
        ]);

        $this->assertSame('(users.name = :name)', $result);
    }

    public function testItKeepsQualifiedColumnsUnchanged(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');

        $result = $query->splitFilterGroup([
            'filters' => ['users.id' => $this->filter(5, 'id')],
            'strict'  => true,
        ]);

        $this->assertSame('(users.id = :id)', $result);
    }

    public function testItUsesTheSubQueryAliasWhenPresent(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');
        $query->setSubQuery(new InnerQuery(table: 'orders'));

        $result = $query->splitFilterGroup([
            'filters' => ['name' => $this->filter('John', 'name')],
            'strict'  => true,
        ]);

        $this->assertSame('(orders.name = :name)', $result);
    }

    public function testItSkipsFiltersWithoutAValue(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');
        $query->setSubQuery(new InnerQuery(table: 'orders'));

        $result = $query->splitFilterGroup([
            'filters' => ['name' => $this->filter('', 'name')],
            'strict'  => false,
        ]);

        $this->assertSame('', $result);
    }

    public function testItJoinsFiltersWithAndWhenStrict(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');

        $result = $query->splitFilterGroup([
            'filters' => [
                'users.id' => $this->filter(5, 'id'),
                'name'     => $this->filter('John', 'name'),
                'skip'     => $this->filter('', 'skip'),
            ],
            'strict'  => true,
        ]);

        $this->assertSame('(users.id = :id) AND (users.name = :name)', $result);
    }

    public function testItJoinsFiltersWithOrWhenNotStrict(): void
    {
        $query = new ConcreteQuery();
        $query->setTable('users');
        $query->setSubQuery(new InnerQuery(table: 'orders'));

        $result = $query->splitFilterGroup([
            'filters' => [
                'orders.id' => $this->filter(5, 'id'),
                'name'      => $this->filter('John', 'name'),
            ],
            'strict'  => false,
        ]);

        $this->assertSame('(orders.id = :id) OR (orders.name = :name)', $result);
    }

    public function testItHandlesEmptyFilterGroups(): void
    {
        foreach ([true, false] as $strict) {
            foreach ([false, true] as $withSubQuery) {
                $query = new ConcreteQuery();
                $query->setTable('users');
                if ($withSubQuery) {
                    $query->setSubQuery(new InnerQuery(table: 'orders'));
                }

                $this->assertSame('', $query->splitFilterGroup([
                    'filters' => [],
                    'strict'  => $strict,
                ]));
            }
        }
    }

    public function testItCoversEveryFilterCombination(): void
    {
        foreach ([true, false] as $strict) {
            foreach ([false, true] as $withSubQuery) {
                foreach (['name', 'users.id'] as $field) {
                    foreach (['John', ''] as $value) {
                        $query = new ConcreteQuery();
                        $query->setTable('users');
                        if ($withSubQuery) {
                            $query->setSubQuery(new InnerQuery(table: 'orders'));
                        }

                        $qualified = str_contains($field, '.')
                            ? $field
                            : ($withSubQuery ? 'orders' : 'users') . '.' . $field;

                        $expected = '' === $value ? '' : "({$qualified} = :bind)";

                        $this->assertSame($expected, $query->splitFilterGroup([
                            'filters' => [$field => $this->filter($value, 'bind')],
                            'strict'  => $strict,
                        ]));
                    }
                }
            }
        }
    }

    public function testItSkipsBindsWithoutANameAndKeepsTheDefaultBuilder(): void
    {
        $query = new ConcreteQuery([Bind::set('', true), Bind::set('id', 7)]);

        $this->assertSame('', $query->queryBind());
    }

    public function testItReturnsAnEmptyQueryWhenThereAreNoBinds(): void
    {
        $this->assertSame('', (new ConcreteQuery())->queryBind());
    }

    public function testItQuotesEveryScalarBindValue(): void
    {
        $query = new class extends AbstractQuery {
            public function __construct()
            {
                $this->binds = [
                    Bind::set('string', "O'Brien"),
                    Bind::set('true', true),
                    Bind::set('false', false),
                    Bind::set('null', null),
                    Bind::set('int', 42),
                    Bind::set('float', 1.5),
                ];
            }

            protected function builder(): string
            {
                return 'VALUES (:string, :true, :false, :null, :int, :float)';
            }
        };

        $this->assertSame(
            "VALUES ('O''Brien', true, false, NULL, 42, 1.5)",
            $query->queryBind()
        );
    }

    public function testItRejectsNonScalarBindValues(): void
    {
        $query = new class extends AbstractQuery {
            public function __construct()
            {
                $this->binds = [Bind::set('payload', ['a'])];
            }

            protected function builder(): string
            {
                return 'VALUES (:payload)';
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Bind value must be a scalar or null.');

        $query->queryBind();
    }

    public function testItDestructsEmptyBinds(): void
    {
        $this->assertSame([[], [], []], (new ConcreteQuery())->bindsDestructor());
    }

    public function testItDestructsASingleBind(): void
    {
        $query = new ConcreteQuery([Bind::set('id', 1, 'id')]);

        $this->assertSame([[':id'], [1], ['id']], $query->bindsDestructor());
    }

    public function testItDestructsDuplicateAndDistinctColumns(): void
    {
        $query = new ConcreteQuery([
            Bind::set('id', 1, 'id'),
            Bind::set('other_id', 2, 'id'),
            Bind::set('name', 'John', 'name'),
        ]);

        $this->assertSame(
            [[':id', ':other_id', ':name'], [1, 2, 'John'], ['id', 'name']],
            $query->bindsDestructor()
        );
    }

    public function testItIgnoresANullWhereReference(): void
    {
        $query = new ConcreteQuery();

        $this->assertSame($query, $query->whereRef(null));
        $this->assertSame([], $query->getBinds());
    }

    public function testItIgnoresAnEmptyWhereReference(): void
    {
        $query = new ConcreteQuery();

        $this->assertSame($query, $query->whereRef(new Where('users')));
        $this->assertSame([], $query->getBinds());
    }

    public function testItCopiesAWhereReferenceWithOnlyStrictMode(): void
    {
        $query = new ConcreteQuery();
        $where = (new Where('users'))->strictMode(false);

        $this->assertSame($query, $query->whereRef($where));
        $this->assertSame([], $query->getBinds());
        $this->assertSame([], $this->read($query, 'where'));
        $this->assertSame([], $this->read($query, 'filters'));
        $this->assertFalse($this->read($query, 'strictMode'));
    }

    public function testItCopiesEveryWhereReferenceSection(): void
    {
        $where = new Where('users');
        $where->equal('name', 'John');
        $where->where('users.active = :active', [Bind::set('active', true)]);
        $where->strictMode(false);

        $query = new ConcreteQuery();

        $this->assertSame($query, $query->whereRef($where));

        $binds = $query->getBinds();
        $this->assertCount(2, $binds);
        $this->assertSame(':name', $binds[0]->getBind());
        $this->assertSame(':active', $binds[1]->getBind());
        $this->assertSame(['users.active = :active'], $this->read($query, 'where'));
        $this->assertSame(
            ['name' => $this->filter('John', 'name')],
            $this->read($query, 'filters')
        );
        $this->assertFalse($this->read($query, 'strictMode'));
    }

    /**
     * @return array{value: bool|int|string|null, comparison: string, bind: string, 0: bool}
     */
    private function filter(bool|int|string|null $value, string $bind, string $comparison = '='): array
    {
        return [
            'value'      => $value,
            'comparison' => $comparison,
            'bind'       => $bind,
            0            => false,
        ];
    }

    private function read(AbstractQuery $query, string $property): mixed
    {
        return (new ReflectionProperty(AbstractQuery::class, $property))->getValue($query);
    }
}
