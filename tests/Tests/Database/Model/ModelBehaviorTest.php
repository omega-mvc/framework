<?php

declare(strict_types=1);

namespace Tests\Database\Model;

use Omega\Database\ConnectionInterface;
use Omega\Database\Model\Model;
use Omega\Database\Model\ModelCollection;
use Omega\Database\Query\Query;
use Omega\Event\Dispatcher\DispatcherInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionProperty;
use Tests\Database\Model\Fixtures\BrokenRelationProbe;
use Tests\Database\Model\Fixtures\EmptyQuery;
use Tests\Database\Model\Fixtures\FindOrCreateProbe;
use Tests\Database\Model\Fixtures\InspectableUser;
use Tests\Database\Model\Fixtures\NotAModel;
use Tests\Database\Model\Fixtures\UntabledModel;
use Tests\Database\Support\Profile;
use Tests\Database\Support\User;
use Tests\TestCase;

#[CoversClass(Model::class)]
#[CoversClass(ModelCollection::class)]
final class ModelBehaviorTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createStub(ConnectionInterface::class);
    }

    protected function tearDown(): void
    {
        self::resetEventDispatcher();

        parent::tearDown();
    }

    public function testItCanCheckisClean(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertTrue($user->isClean());
        $this->assertTrue($user->isClean('stat'));
    }

    public function testItCanCheckisDirty(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $user->setter('stat', 75);

        $this->assertTrue($user->isDirty());
        $this->assertTrue($user->isDirty('stat'));
    }

    public function testItCanGetChangeColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $this->assertEquals([], $user->changes());

        $user->setter('stat', 75);
        $this->assertEquals([
            'stat' => 75,
        ], $user->changes());
    }

    public function testItCanHiddeColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertArrayNotHasKey('password', $user->first());
    }

    public function testItCanGetPrimaryKey(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertEquals('taylor', $user->getPrimaryKey());
    }

    public function testItCanConvertToArray(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertEquals([
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
        ], $user->toArray());
    }

    public function testItCanGetUsingGetterInColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $this->assertEquals(100, $user->getter('stat', 0));
    }

    public function testItCanSetUsingSetterterInColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $user->setter('stat', 80);
        $columns = $user->toArray();
        $this->assertEquals(80, $columns[0]['stat']);
    }

    public function testItCanCheckExist(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertTrue($user->has('user'));
    }

    public function testItCanGetUsingMagicGetterInColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $this->assertEquals(100, $user->stat);
    }

    public function testItCanSetUsingMagicSetterterInColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $user->stat = 80;
        $columns = $user->toArray();
        $this->assertEquals(80, $columns[0]['stat']);
    }

    public function testItCanGetUsingArray(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $this->assertEquals(100, $user['stat']);
    }

    public function testItCanSetUsingArray(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $user['stat'] = 80;
        $columns = $user->toArray();
        $this->assertEquals(80, $columns[0]['stat']);
    }

    public function testItCanCheckUsingMagicIsset(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $this->assertTrue(isset($user['user']));
    }

    public function testItCanUnsetUsingArray(): void
    {
        $user = self::user($this->connection, self::singleUser());

        unset($user['stat']);
        $columns = $user->toArray();
        $this->assertEquals(100, $columns[0]['stat']);
    }

    public function testItCanConvertCollectionToModelEveryItems(): void
    {
        $user = self::user($this->connection, self::multiUser());

        foreach ($user->get() as $model) {
            $this->assertTrue($model->has('user'));
        }
    }

    public function testItCanGetAllPrimaryKeysFromCollection(): void
    {
        $user = self::user($this->connection, self::multiUser());

        $this->assertEqualsCanonicalizing(['nuno', 'taylor', 'pradana'], $user->get()->getPrimaryKey());
    }

    public function testItCollectsPrimaryKeysOfEverySupportedTypeAndSkipsTheRest(): void
    {
        $user = self::user($this->connection, [
            [
                'user' => 1,
                'stat' => 10,
            ],
            [
                'user' => 'taylor',
                'stat' => 20,
            ],
            [
                'user' => true,
                'stat' => 30,
            ],
        ]);

        $this->assertSame([1, 'taylor'], $user->get()->getPrimaryKey());
    }

    public function testItConvertsTheCollectionToAnArrayOfArrays(): void
    {
        $user = self::user($this->connection, self::multiUser());

        $this->assertSame([
            [
                'user' => 'nuno',
                'stat' => 90,
            ],
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'pradana',
                'stat' => 80,
            ],
        ], $user->get()->toArrayArray());
    }

    public function testItConvertsAnEmptyCollectionToAnEmptyArray(): void
    {
        $user = self::user($this->connection, []);

        $this->assertSame([], $user->get()->toArrayArray());
    }

    public function testItCanCheckCollectionIsClean(): void
    {
        $user = self::user($this->connection, self::multiUser());

        $this->assertTrue($user->get()->isClean());
    }

    public function testItCanCheckCollectionIsDirty(): void
    {
        $user = self::user($this->connection, self::multiUser());

        $this->assertFalse($user->get()->isDirty());
    }

    public function testItExposesDebugInfoWithoutStashedColumns(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertSame([
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
        ], $user->__debugInfo());
    }

    public function testItBuildsTheIteratorFromTheFirstColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertSame([
            'user' => 'taylor',
            'stat' => 100,
        ], iterator_to_array($user));
    }

    public function testItSetsLimitStartAndLimitEndTogether(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame($user, $user->limit(3, 10));
        $this->assertSame([3, 10, 0], $user->limits());
    }

    public function testItNeverStoresALimitStartBelowZero(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame($user, $user->limitStart(5));
        $this->assertSame([5, 0, 0], $user->limits());

        $user->limitStart(-2);
        $this->assertSame([0, 0, 0], $user->limits());
    }

    public function testItNeverStoresALimitEndBelowZero(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame($user, $user->limitEnd(8));
        $this->assertSame([0, 8, 0], $user->limits());

        $user->limitEnd(-3);
        $this->assertSame([0, 0, 0], $user->limits());
    }

    public function testItNeverStoresAnOffsetBelowZero(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame($user, $user->offset(4));
        $this->assertSame([0, 0, 4], $user->limits());

        $user->offset(-1);
        $this->assertSame([0, 0, 0], $user->limits());
    }

    public function testItSetsLimitAndOffsetTogether(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame($user, $user->limitOffset(4, 2));
        $this->assertSame([4, 0, 2], $user->limits());
    }

    public function testItOrdersColumnsUsingBothDirectionsAndTableOverrides(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame($user, $user->order('stat'));
        $this->assertSame(['users.stat' => 'ASC'], $user->sortOrder());

        $user->order('user', Query::ORDER_DESC, 'accounts');
        $this->assertSame([
            'users.stat'    => 'ASC',
            'accounts.user' => 'DESC',
        ], $user->sortOrder());
    }

    public function testItSetsAndGetsTheEventDispatcher(): void
    {
        $dispatcher = $this->createStub(DispatcherInterface::class);

        Model::setEventDispatcher($dispatcher);

        $this->assertSame($dispatcher, Model::getEventDispatcher());
    }

    private static function resetEventDispatcher(): void
    {
        $dispatcher = new ReflectionProperty(Model::class, 'dispatcher');
        $dispatcher->setValue(null, null);
    }

    public function testItFindsOrCreatesUsingEveryIdentifierType(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);

        FindOrCreateProbe::$exists  = true;
        FindOrCreateProbe::$inserts = true;

        foreach ([true, 7, 'taylor', null, []] as $id) {
            $model = FindOrCreateProbe::findOrCreate($id, ['user' => 'taylor'], $connection);

            $this->assertInstanceOf(FindOrCreateProbe::class, $model);
        }
    }

    public function testItCreatesAMissingRecordUsingEveryIdentifierType(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);

        FindOrCreateProbe::$exists  = false;
        FindOrCreateProbe::$inserts = true;

        foreach ([true, 7, 'taylor', null, []] as $id) {
            $model = FindOrCreateProbe::findOrCreate($id, ['user' => 'taylor'], $connection);

            $this->assertInstanceOf(FindOrCreateProbe::class, $model);
        }
    }

    public function testItThrowsWhenFindOrCreateCannotInsert(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);

        FindOrCreateProbe::$exists  = false;
        FindOrCreateProbe::$inserts = false;

        foreach ([true, 7, 'taylor', null, []] as $id) {
            try {
                FindOrCreateProbe::findOrCreate($id, ['user' => 'taylor'], $connection);
                $this->fail('Expected exception was not thrown.');
            } catch (\Exception $exception) {
                $this->assertSame('Cannot insert data.', $exception->getMessage());
            }
        }
    }

    public function testItFindsRecordsUsingEveryEqualValueType(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);

        foreach ([true, 7, 'taylor', null, []] as $value) {
            $this->assertInstanceOf(User::class, User::equal('user', $value, $connection));
        }
    }

    public function testItThrowsWhenTheFirstColumnIsMissing(): void
    {
        $user = new User($this->connection, []);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Empty columns, try to assign using read.');

        $user->setter('stat', 1);
    }

    public function testItSkipsFreeFormBindsWhenReading(): void
    {
        $user = new User($this->connection, []);
        $user->identifier()->where('1 = 1', [['', 'ignored']]);

        $this->assertFalse($user->read());
    }

    public function testItSkipsFreeFormBindsAndReportsNoDeletedRows(): void
    {
        $user = new User($this->connection, self::singleUser());
        $user->identifier()->where('1 = 1', [['', 'ignored']]);

        $this->assertFalse($user->delete());
    }

    public function testItDispatchesEventsWhenADispatcherIsSet(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('rowCount')->willReturn(1);

        $dispatcher = $this->createMock(DispatcherInterface::class);
        $dispatcher->expects($this->once())->method('dispatch')->willReturnArgument(0);

        Model::setEventDispatcher($dispatcher);

        $user = new User($connection, self::singleUser());

        $this->assertTrue($user->insert());
    }

    public function testItReturnsFalseFromExecuteWhenTheQueryIsEmpty(): void
    {
        $user = new User($this->connection, self::singleUser());

        $query = new EmptyQuery();

        $execute = new ReflectionMethod(Model::class, 'execute');

        $this->assertFalse($execute->invoke($user, $query));
    }

    public function testItIgnoresArrayOffsetsThatAreNotStrings(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $user[0]    = 80;
        $user[null] = 90;

        $this->assertSame([
            'user' => 'taylor',
            'stat' => 100,
        ], $user->first());
    }

    public function testItReturnsSupportedValuesWhenTheCurrentColumnIsNotInFreshData(): void
    {
        $user = new InspectableUser($this->connection, [
            [
                'user'   => 'taylor',
                'stat'   => 100,
                'note'   => null,
                'active' => true,
                'score'  => 1.5,
                'tags'   => ['a'],
                0        => 'numeric',
            ],
        ]);
        $user->setFresh([]);

        $this->assertSame([
            'user'   => 'taylor',
            'stat'   => 100,
            'note'   => null,
            'active' => true,
        ], $user->changes());
    }

    public function testItReturnsOnlySupportedAndChangedValuesPresentInFreshData(): void
    {
        $user = new InspectableUser($this->connection, [
            [
                'user'  => 'taylor',
                'stat'  => 100,
                'extra' => 'new',
                'score' => 1.5,
                0       => 'numeric',
            ],
        ]);
        $user->setFresh([
            [
                'user' => 'taylor',
                'stat' => 90,
            ],
        ]);

        $this->assertSame([
            'stat' => 100,
        ], $user->changes());
    }

    public function testItResolvesAModelReturningMethodThroughTheMagicGetter(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertSame([
            'user' => 'taylor',
            'stat' => 100,
        ], $user->selfRelation);
    }

    public function testItResolvesACollectionReturningMethodThroughTheMagicGetter(): void
    {
        $user = self::user($this->connection, self::multiUser());

        $this->assertSame([
            [
                'user' => 'nuno',
                'stat' => 90,
            ],
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'pradana',
                'stat' => 80,
            ],
        ], $user->get);
    }

    public function testItFallsBackToTheColumnGetterWhenAMethodReturnsAScalar(): void
    {
        $user = new InspectableUser($this->connection, self::singleUser());

        $this->assertNull($user->scalarRelation);
    }

    public function testItBuildsRelationsFromATableName(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('resultset')->willReturn([]);
        $connection->method('single')->willReturn([]);

        $user = new User($connection, self::singleUser());

        $this->assertInstanceOf(Model::class, $user->hasOne('profiles'));
        $this->assertSame([], $user->hasMany('profiles')->toArrayArray());
    }

    public function testItBuildsRelationsFromAClassWithoutAnExplicitReference(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('resultset')->willReturn([]);
        $connection->method('single')->willReturn([]);

        $user = new User($connection, self::singleUser());

        $this->assertInstanceOf(Profile::class, $user->hasOne(Profile::class));
        $this->assertSame([], $user->hasMany(Profile::class)->toArrayArray());
    }

    public function testItRejectsRelatedClassesThatDoNotExtendTheModel(): void
    {
        $user = new User($this->connection, self::singleUser());

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(
            sprintf('The related model `%s` must extend %s.', NotAModel::class, Model::class)
        );

        $user->hasOne(NotAModel::class);
    }

    public function testItDerivesTheTableNameFromTheShortClassName(): void
    {
        $model = new UntabledModel($this->connection, []);

        $this->assertSame('untabledmodel', $model->getTableName());
    }

    public function testItThrowsWhenCheckingAColumnMissingFromTheColumns(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Column {missing} is not in table `{users}`.');

        $user->isClean('missing');
    }

    public function testItThrowsWhenCheckingAColumnMissingFromTheFreshData(): void
    {
        $user = new InspectableUser($this->connection, [
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
        ]);
        $user->setFresh([
            [
                'user' => 'taylor',
            ],
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Column {stat} is not in table `{users}`.');

        $user->isClean('stat');
    }

    public function testItReportsDirtyWhenTheColumnRowKeysDiffer(): void
    {
        $user = new InspectableUser($this->connection, [
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
        ]);
        $user->setFresh([
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'nuno',
                'stat' => 90,
            ],
        ]);

        $this->assertFalse($user->isClean('stat'));
    }

    public function testItTreatsAnEmptyModelAsCleanForAColumn(): void
    {
        $user = new InspectableUser($this->connection, []);

        $this->assertTrue($user->isClean('stat'));
    }

    public function testItChecksEveryRowOfAColumn(): void
    {
        $user = new InspectableUser($this->connection, [
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'nuno',
                'stat' => 90,
            ],
        ]);
        $user->setFresh([
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'nuno',
                'stat' => 90,
            ],
        ]);

        $this->assertTrue($user->isClean('stat'));
    }

    public function testItStopsCheckingRowsAtTheFirstDirtyColumn(): void
    {
        $user = new InspectableUser($this->connection, [
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'nuno',
                'stat' => 90,
            ],
        ]);
        $user->setFresh([
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'user' => 'nuno',
                'stat' => 80,
            ],
        ]);

        $this->assertFalse($user->isClean('stat'));
    }

    public function testItDoesNotUpdateACleanModel(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertFalse($user->update());
    }

    public function testItRefusesToUpdateWithoutAWhereCondition(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $user->setter('stat', 90);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot update table `users` without a WHERE condition.');

        $user->update();
    }

    public function testItReturnsFalseWhenTheUpdateAffectsNoRows(): void
    {
        $user = self::user($this->connection, self::singleUser());
        $user->setter('stat', 90);
        $user->identifier()->equal('user', 'taylor');

        $this->assertFalse($user->update());
    }

    public function testItUpdatesDirtyModels(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('rowCount')->willReturn(1);

        $user = new User($connection, self::singleUser());
        $user->setter('stat', 90);
        $user->identifier()->equal('user', 'taylor');

        $this->assertTrue($user->update());
    }

    public function testItBuildsEveryCollectionRowFromThePrimaryKeyState(): void
    {
        $user = self::user($this->connection, [
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'stat' => 50,
            ],
            [
                'user' => 1.5,
                'stat' => 25,
            ],
        ]);

        $this->assertSame([
            [
                'user' => 'taylor',
                'stat' => 100,
            ],
            [
                'stat' => 50,
            ],
            [
                'user' => 1.5,
                'stat' => 25,
            ],
        ], $user->get()->toArrayArray());
    }

    public function testItCannotInsertWhenThereAreNoColumns(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $user = new User($connection, []);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Empty columns, try to assign using read.');

        $user->insert();
    }

    public function testItSkipsKeysAndValuesThatCannotBeInserted(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('rowCount')->willReturn(1);

        $user = new User($connection, [
            [
                0       => 'numeric',
                'user'  => 'taylor',
                'score' => 1.5,
                'tags'  => ['a'],
            ],
        ]);

        $this->assertTrue($user->insert());
    }

    public function testItStopsInsertingWhenAQueryFails(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('rowCount')->willReturn(0);

        $user = new User($connection, self::singleUser());

        $this->assertFalse($user->insert());
    }

    public function testItStopsInsertingAtTheFirstFailedColumn(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('rowCount')->willReturnOnConsecutiveCalls(1, 0);

        $user = new User($connection, self::multiUser());

        $this->assertFalse($user->insert());
    }

    public function testItInsertsEveryColumn(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('rowCount')->willReturn(1);

        $user = new User($connection, self::multiUser());

        $this->assertTrue($user->insert());
    }

    public function testItIgnoresSettingAColumnThatDoesNotExist(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->assertSame($user, $user->setter('missing', 1));
        $this->assertArrayNotHasKey('missing', $user->first());
    }

    public function testItRefusesToReadAStashedColumn(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage("Can't read this column `password`.");

        $user->getter('password');
    }

    public function testItThrowsWhenThePrimaryKeyIsMissing(): void
    {
        $user = self::user($this->connection, [
            [
                'stat' => 100,
            ],
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(
            'This ' . Model::class . ' model does not contain a correct record, please check your query.'
        );

        $user->getPrimaryKey();
    }

    public function testItRefusesToDeleteWithoutAWhereCondition(): void
    {
        $user = self::user($this->connection, self::singleUser());

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Cannot delete from table `users` without a WHERE condition.');

        $user->delete();
    }

    public function testItRejectsAHasOneRelationThatIsNotAModel(): void
    {
        $user = new BrokenRelationProbe($this->connection, self::singleUser());
        $user->returnsCollection = true;

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(
            sprintf('The relation `%s` must resolve to a %s instance.', 'profiles', Model::class)
        );

        $user->hasOne('profiles');
    }

    public function testItRejectsAHasManyRelationThatIsNotACollection(): void
    {
        $user = new BrokenRelationProbe($this->connection, self::singleUser());

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage(
            sprintf('The relation `%s` must resolve to a %s instance.', 'profiles', ModelCollection::class)
        );

        $user->hasMany('profiles');
    }

    /**
     * Build a single-row User model without touching any database engine.
     *
     * @param array<int, array<string, bool|float|int|string|null>> $rows
     * @return User
     */
    private static function user(ConnectionInterface $connection, array $rows): User
    {
        return new User($connection, $rows);
    }

    /**
     * @return array<int, array<string, bool|int|string|null>>
     */
    private static function singleUser(): array
    {
        return [
            [
                'user'     => 'taylor',
                'password' => 'secret',
                'stat'     => 100,
            ],
        ];
    }

    /**
     * @return array<int, array<string, bool|int|string|null>>
     */
    private static function multiUser(): array
    {
        return [
            [
                'user'     => 'nuno',
                'password' => 'secret',
                'stat'     => 90,
            ],
            [
                'user'     => 'taylor',
                'password' => 'secret',
                'stat'     => 100,
            ],
            [
                'user'     => 'pradana',
                'password' => 'secret',
                'stat'     => 80,
            ],
        ];
    }
}
