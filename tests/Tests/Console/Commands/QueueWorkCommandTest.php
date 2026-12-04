<?php

declare(strict_types=1);

namespace Tests\Console\Commands;

use Omega\Application\Application;
use Omega\Console\Commands\QueueWorkCommand;
use Omega\Facade\AbstractFacade;
use Omega\Queue\Exception\QueueException;
use Omega\Queue\Facade\Queue;
use Omega\Queue\Job;
use Omega\Queue\QueueManager;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use RuntimeException;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Console\Commands\Fixtures\FakeQueueAdapter;
use Tests\TestCase;

#[CoversClass(Application::class)]
#[CoversClass(Queue::class)]
#[CoversClass(QueueManager::class)]
#[CoversClass(QueueWorkCommand::class)]
final class QueueWorkCommandTest extends TestCase
{
    /**
     * @return array{0: Application, 1: FakeQueueAdapter}
     */
    private function queueWorkApp(): array
    {
        $base = sys_get_temp_dir() . '/omegaqw-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app     = new Application($base);
        $adapter = new FakeQueueAdapter();
        $app->set('queue', new QueueManager('database', $adapter));

        return [$app, $adapter];
    }

    public function testFailsWhenTheQueueManagerIsNotBound(): void
    {
        $base = sys_get_temp_dir() . '/omegaqw-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app     = new Application($base);
        $command = new QueueWorkCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString('Queue is not set yet.', $result->getDisplay());

        $app->flush();
    }

    public function testExitsImmediatelyWhenTheWorkerFlagIsAlreadySet(): void
    {
        [$app] = $this->queueWorkApp();

        AbstractFacade::flushInstance();
        Queue::setFacadeBase($app);

        $command = new QueueWorkCommand();
        $command->app = $app;

        (new ReflectionClass($command))->getProperty('shouldExit')->setValue($command, true);

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertStringContainsString('Omega Queue Worker', $result->getDisplay());
        $this->assertStringContainsString('Processing jobs from the queue...', $result->getDisplay());
        $this->assertStringContainsString('Press CTRL+C to stop the worker.', $result->getDisplay());

        $app->flush();
    }

    public function testProcessesAJobAndDeletesItOnSuccess(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('posix_kill')) {
            self::markTestSkipped('Requires the pcntl extension to stop the worker loop.');
        }

        [$app, $adapter] = $this->queueWorkApp();

        AbstractFacade::flushInstance();
        Queue::setFacadeBase($app);

        $adapter->push(function (): void {
            posix_kill(posix_getpid(), SIGINT);
        });

        $command = new QueueWorkCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertStringContainsString('Processing job #1 from queue "default"', $result->getDisplay());
        $this->assertStringContainsString('Done!', $result->getDisplay());
        $this->assertCount(1, $adapter->getDeletedJobs());

        $app->flush();
    }

    public function testMarksAJobAsFailedWhenProcessingThrows(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('posix_kill')) {
            self::markTestSkipped('Requires the pcntl extension to stop the worker loop.');
        }

        [$app, $adapter] = $this->queueWorkApp();

        AbstractFacade::flushInstance();
        Queue::setFacadeBase($app);

        $adapter->push(function (): void {
            posix_kill(posix_getpid(), SIGINT);

            throw new RuntimeException('boom');
        });

        $command = new QueueWorkCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertStringContainsString('Failed: boom', $result->getDisplay());
        $this->assertCount(1, $adapter->getFailedJobs());

        $app->flush();
    }

    public function testSkipsAnEmptyQueueAndRejectsNonInvokablePayloads(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('posix_kill')) {
            self::markTestSkipped('Requires the pcntl extension to stop the worker loop.');
        }

        $base = sys_get_temp_dir() . '/omegaqw-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $adapter = new class () extends FakeQueueAdapter {
            private int $calls = 0;

            public function shift(): ?Job
            {
                ++$this->calls;

                if (1 === $this->calls) {
                    return null;
                }

                if (2 === $this->calls) {
                    posix_kill(posix_getpid(), SIGINT);

                    return new Job(
                        id: 7,
                        queue: 'emails',
                        payload: serialize(new stdClass()),
                        attempts: 0,
                        reservedAt: null,
                        availableAt: null,
                        createdAt: (string) time(),
                    );
                }

                return null;
            }
        };

        $app = new Application($base);
        $app->set('queue', new QueueManager('database', $adapter));

        AbstractFacade::flushInstance();
        Queue::setFacadeBase($app);

        $command = new QueueWorkCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $display = $result->getDisplay();

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertStringContainsString('Processing job #7 from queue "emails"', $display);
        $this->assertStringContainsString('Failed: Unserialized job payload is not invokable.', $display);
        $this->assertCount(1, $adapter->getFailedJobs());

        $app->flush();
    }

    public function testSkipsSignalRegistrationWhenAsyncSignalsAreUnavailable(): void
    {
        [$app] = $this->queueWorkApp();

        $command = new QueueWorkCommand();
        $command->app = $app;

        $previousHandler = pcntl_signal_get_handler(SIGINT);

        try {
            (new ReflectionClass($command))
                ->getMethod('registerSignalHandlers')
                ->invoke($command, false);

            $this->assertSame($previousHandler, pcntl_signal_get_handler(SIGINT));
            $this->assertFalse(
                (new ReflectionClass($command))->getProperty('shouldExit')->getValue($command)
            );
        } finally {
            $app->flush();
        }
    }

    public function testRejectsNonObjectPayloads(): void
    {
        [$app] = $this->queueWorkApp();

        $command = new QueueWorkCommand();
        $command->app = $app;

        try {
            (new ReflectionClass($command))
                ->getMethod('invokePayload')
                ->invoke($command, 'not-an-object');

            self::fail('Expected a QueueException for a non-object payload.');
        } catch (QueueException $e) {
            $this->assertSame('Unserialized job payload is not invokable.', $e->getMessage());
        } finally {
            $app->flush();
        }
    }
}
