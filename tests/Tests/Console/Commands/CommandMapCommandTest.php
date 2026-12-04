<?php

declare(strict_types=1);

namespace Tests\Console\Commands;

use Omega\Application\Application;
use Omega\Console\Commands\CommandMapCommand;
use Omega\Console\Style;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionObject;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\TestCase;

#[CoversClass(CommandMapCommand::class)]
final class CommandMapCommandTest extends TestCase
{
    public function testCachesTheDiscoveredCommandMap(): void
    {
        $base = sys_get_temp_dir() . '/omegacm-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app = new Application($base);

        $cachePath = $app->getApplicationCachePath() . 'commands.php';
        mkdir($app->getApplicationCachePath(), 0777, true);

        $command = new CommandMapCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertStringContainsString("Command map successfully cached at: {$cachePath}", $result->getDisplay());
        $this->assertFileExists($cachePath);

        $content = (string) file_get_contents($cachePath);
        $this->assertStringContainsString('use Omega\Console\Commands\MakeCommand;', $content);
        $this->assertStringContainsString("'make:command' => MakeCommand::class,", $content);
        $this->assertStringContainsString('return [', $content);

        $app->flush();
    }

    public function testAbortsWhenCommandShortNamesCollide(): void
    {
        $base = sys_get_temp_dir() . '/omegacm-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app = new Application($base);
        require_once __DIR__ . '/Fixtures/MakeCommand.php';
        $app->set('path.command', __DIR__ . '/Fixtures');

        $command = new CommandMapCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString("short-name collision on 'MakeCommand'", $result->getDisplay());

        $app->flush();
    }

    public function testFailsWhenTheCommandsCannotBeDiscovered(): void
    {
        $base = sys_get_temp_dir() . '/omegacm-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app = new Application($base);

        unset($app['path.command']);

        $command = new CommandMapCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString('Failed to discover console commands:', $result->getDisplay());

        $app->flush();
    }

    public function testFailsWhenWritingTheCacheThrows(): void
    {
        $app = new Application(sys_get_temp_dir() . '/omegacm-' . bin2hex(random_bytes(4)) . "\0");

        $command = new CommandMapCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString('Failed to write cache file: ', $result->getDisplay());

        $app->flush();
    }

    public function testFailsWhenTheCacheFileCannotBeWritten(): void
    {
        $base = sys_get_temp_dir() . '/omegacm-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app = new Application($base);

        $cachePath = $app->getApplicationCachePath() . 'commands.php';
        mkdir(dirname(dirname($cachePath)), 0777, true);
        touch(dirname($cachePath));

        $command = new CommandMapCommand();
        $command->app = $app;

        set_error_handler(static fn (int $severity, string $message): bool => true);

        $result = (new CommandTester($command))->run([]);

        restore_error_handler();

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString("Failed to write cache file at: {$cachePath}", $result->getDisplay());

        $app->flush();
    }

    public function testBuildsNoShortNamesWhenThereAreNoCommands(): void
    {
        $command = $this->commandWithIo();

        $this->assertSame([], $this->callMethod($command, 'buildClassShortNames', []));
    }

    public function testBuildsTheShortNameForASingleCommand(): void
    {
        $command = $this->commandWithIo();

        $this->assertSame(
            [CommandMapCommand::class => 'CommandMapCommand'],
            $this->callMethod($command, 'buildClassShortNames', ['command:map' => CommandMapCommand::class])
        );
    }

    public function testAllowsTheSameClassDiscoveredUnderSeveralNames(): void
    {
        $command = $this->commandWithIo();

        $this->assertSame(
            [CommandMapCommand::class => 'CommandMapCommand'],
            $this->callMethod($command, 'buildClassShortNames', [
                'command:map'    => CommandMapCommand::class,
                'command:map:do' => CommandMapCommand::class,
            ])
        );
    }

    public function testRejectsCollidingShortNamesFromDifferentClasses(): void
    {
        require_once __DIR__ . '/Fixtures/MakeCommand.php';

        $command = $this->commandWithIo();

        $appMakeCommand = 'App\\Console\\Commands\\MakeCommand';

        $result = $this->callMethod($command, 'buildClassShortNames', [
            'make:command' => \Omega\Console\Commands\MakeCommand::class,
            'app:make'     => $appMakeCommand,
        ]);

        $this->assertNull($result);
    }

    /**
     * Build a command with the input, output, and style bindings set.
     *
     * @return CommandMapCommand The prepared command.
     */
    private function commandWithIo(): CommandMapCommand
    {
        $command = new CommandMapCommand();

        $input = new ArrayInput([]);
        $output = new BufferedOutput();

        $properties = new ReflectionObject($command);
        $properties->getProperty('input')->setValue($command, $input);
        $properties->getProperty('output')->setValue($command, $output);
        $properties->getProperty('io')->setValue($command, new Style($input, $output));

        return $command;
    }

    /**
     * Invoke a private method on the command.
     *
     * @param CommandMapCommand $command The command under test.
     * @param string $method The method name.
     * @param mixed ...$arguments The method arguments.
     * @return mixed The method result.
     */
    private function callMethod(CommandMapCommand $command, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($command, $method))->invoke($command, ...$arguments);
    }
}
