<?php

declare(strict_types=1);

namespace Tests\Console\Commands;

use ArrayObject;
use Omega\Application\Application;
use Omega\Console\Commands\ViewWatchCommand;
use Omega\Console\Style;
use Omega\View\Templator;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionObject;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Console\Commands\Fixtures\DependencyTemplator;
use Tests\Console\Commands\Fixtures\FakeTemplator;
use Tests\TestCase;

#[CoversClass(ViewWatchCommand::class)]
final class ViewWatchCommandTest extends TestCase
{
    public function testReportsAnErrorWhenThePathViewBindingIsNotAString(): void
    {
        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app = new Application($base);
        $app->set('path.view', 123);

        $command = new ViewWatchCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString(
            'The "path.view" binding must resolve to a string path.',
            $result->getDisplay()
        );

        $app->flush();
    }

    public function testReportsAFailureWhenThereAreNoViewFilesToWatch(): void
    {
        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        mkdir($base . '/views', 0777, true);

        $app = new Application($base);
        $app->set('path.view', $base . '/views');
        $app->set(Templator::class, new FakeTemplator());

        $command = new ViewWatchCommand();
        $command->app = $app;

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::FAILURE, $result->statusCode);
        $this->assertStringContainsString('Watching view files in', $result->getDisplay());

        $app->flush();
    }

    public function testPrecompilesTheIndexedViewsAndExitsWhenTheWatchLoopIsDisabled(): void
    {
        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        mkdir($base . '/views', 0777, true);
        file_put_contents($base . '/views/welcome.view.php', '<h1>Welcome</h1>');
        file_put_contents($base . '/views/page.view.php', '<p>Page</p>');

        $templator = new FakeTemplator();

        $app = new Application($base);
        $app->set('path.view', $base . '/views');
        $app->set(Templator::class, $templator);

        $command = new ViewWatchCommand();
        $command->app = $app;

        $reflection = new ReflectionObject($command);
        $shouldExit = $reflection->getProperty('shouldExit');
        $shouldExit->setValue($command, true);

        $result = (new CommandTester($command))->run([]);

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertStringContainsString('Watching view files in', $result->getDisplay());
        $this->assertStringContainsString('PRE-COMPILE', $result->getDisplay());
        $this->assertCount(2, $templator->compiled);

        $app->flush();
    }

    public function testRecompilesChangedViewsAndStopsOnInterrupt(): void
    {
        if (!function_exists('pcntl_alarm') || !function_exists('posix_kill')) {
            self::markTestSkipped('Requires the pcntl extension to interrupt the watch loop.');
        }

        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        $views = $base . '/views';
        mkdir($views, 0777, true);

        $page = $views . '/page.view.php';
        $layout = $views . '/layout.view.php';
        $child = $views . '/child.view.php';
        $partial = $views . '/partial.view.php';

        foreach ([$page, $layout, $child, $partial] as $file) {
            file_put_contents($file, '<p>view</p>');
        }

        $templator = new DependencyTemplator();
        $templator->dependencies = [
            $child  => [$layout => time()],
            $layout => [$partial => time()],
        ];

        $app = new Application($base);
        $app->set('path.view', $views);
        $app->set(Templator::class, $templator);

        $command = new ViewWatchCommand();
        $command->app = $app;

        /** @var ArrayObject<int, int> $tick */
        $tick = new ArrayObject([0]);

        $handler = static function () use ($tick, $layout, $page, $partial, $templator): void {
            pcntl_alarm(1);

            $current = $tick[0];
            $tick[0] = $current + 1;

            if (0 === $current) {
                touch($layout, time() + 10);

                return;
            }

            if (1 === $current) {
                $templator->throw = new RuntimeException('compilation failure');
                touch($partial, time() + 20);

                return;
            }

            if (2 === $current) {
                $templator->throw = null;
                unlink($page);

                return;
            }

            posix_kill(posix_getpid(), SIGINT);
        };

        pcntl_async_signals(true);
        pcntl_signal(SIGALRM, $handler);
        pcntl_alarm(1);

        try {
            $result = (new CommandTester($command))->run(['--prefix' => ['*.php']]);
        } finally {
            pcntl_alarm(0);
            pcntl_signal(SIGALRM, SIG_DFL);
        }

        $display = $result->getDisplay();

        $this->assertSame(Command::SUCCESS, $result->statusCode);
        $this->assertGreaterThanOrEqual(2, $tick[0]);
        $this->assertStringContainsString('PRE-COMPILE', $display);
        $this->assertStringContainsString('Error compiling', $display);
        $this->assertContains('/layout.view.php', $templator->compiled);
        $this->assertContains('/child.view.php', $templator->compiled);

        $app->flush();
    }

    public function testInstallsTheSignalHandlerOnlyWhenSupported(): void
    {
        if (!function_exists('pcntl_signal')) {
            self::markTestSkipped('Requires the pcntl extension.');
        }

        $command = new ViewWatchCommand();

        $this->callPrivate($command, 'installSignalHandler', true, true);
        $this->callPrivate($command, 'installSignalHandler', false, false);

        try {
            $this->callPrivate($command, 'installSignalHandler', false, true);

            $reflection = new ReflectionObject($command);
            $this->assertFalse($reflection->getProperty('shouldExit')->getValue($command));
        } finally {
            pcntl_signal(SIGINT, SIG_DFL);
        }
    }

    public function testDispatchesPendingSignalsOnlyWhenSupported(): void
    {
        $command = new ViewWatchCommand();

        $this->assertNull($this->callPrivate($command, 'dispatchSignals', false));

        if (function_exists('pcntl_signal_dispatch')) {
            $this->assertNull($this->callPrivate($command, 'dispatchSignals', true));
        }
    }

    public function testIndexesOnlyReadableFiles(): void
    {
        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $existing = $base . '/existing.view.php';
        $missing = $base . '/missing.view.php';

        file_put_contents($existing, '<p>existing</p>');

        $command = new ViewWatchCommand();

        $this->assertSame(
            [$existing => filemtime($existing)],
            $this->callPrivate($command, 'buildIndexes', [$missing, $existing])
        );
        $this->assertNull($this->callPrivate($command, 'fileTime', $missing));
        $this->assertNull($this->callPrivate($command, 'modifiedTime', $missing));
        $this->assertSame(filemtime($existing), $this->callPrivate($command, 'modifiedTime', $existing));
    }

    public function testReportsCompilationFailuresWhenTrackingViews(): void
    {
        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $file = $base . '/broken.view.php';
        file_put_contents($file, '<p>broken</p>');

        $templator = new FakeTemplator();
        $templator->throw = new RuntimeException('boom');

        $command = new ViewWatchCommand();
        $this->setProperty($command, 'viewPath', $base);
        $output = $this->attachIo($command);

        $this->callPrivate($command, 'compileAndTrack', $templator, $file, true);
        $this->callPrivate($command, 'recompileDependent', $templator, $file);
        $this->callPrivate($command, 'recompileDependent', $templator, $base . '/missing.view.php');

        $this->assertStringContainsString('Error compiling /broken.view.php: boom', $output->fetch());

        $reflection = new ReflectionObject($command);
        $this->assertSame([], $reflection->getProperty('dependencies')->getValue($command));
        $this->assertSame([], $reflection->getProperty('indexes')->getValue($command));
    }

    public function testPicksUpAddedAndRemovedViews(): void
    {
        $base = sys_get_temp_dir() . '/omegavw-' . bin2hex(random_bytes(4));
        $views = $base . '/views';
        mkdir($views, 0777, true);

        $existing = $views . '/existing.view.php';
        $removed = $views . '/removed.view.php';
        $added = $views . '/added.view.php';

        file_put_contents($existing, '<p>existing</p>');
        file_put_contents($removed, '<p>removed</p>');
        file_put_contents($added, '<p>added</p>');

        $templator = new FakeTemplator();

        $command = new ViewWatchCommand();
        $this->setProperty($command, 'viewPath', $views);
        $this->setProperty($command, 'indexes', [
            $existing => filemtime($existing),
            $removed => filemtime($removed),
        ]);
        $output = $this->attachIo($command);

        unlink($removed);

        $this->callPrivate($command, 'refreshIndexes', $templator, '*.php');

        $reflection = new ReflectionObject($command);

        /** @var array<string, int> $indexes */
        $indexes = $reflection->getProperty('indexes')->getValue($command);

        $this->assertArrayHasKey($existing, $indexes);
        $this->assertArrayHasKey($added, $indexes);
        $this->assertArrayNotHasKey($removed, $indexes);
        $this->assertContains('/added.view.php', $templator->compiled);
        $this->assertStringNotContainsString('Error compiling', $output->fetch());
    }

    /**
     * Invoke a private method of the command.
     *
     * @param ViewWatchCommand $command   The command under test.
     * @param string           $method    Private method name.
     * @param mixed            ...$arguments Method arguments.
     * @return mixed Method return value.
     */
    private function callPrivate(ViewWatchCommand $command, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($command, $method))->invoke($command, ...$arguments);
    }

    /**
     * Set a private property of the command.
     *
     * @param ViewWatchCommand $command The command under test.
     * @param string           $name    Property name.
     * @param mixed            $value   Property value.
     */
    private function setProperty(ViewWatchCommand $command, string $name, mixed $value): void
    {
        (new ReflectionObject($command))->getProperty($name)->setValue($command, $value);
    }

    /**
     * Attach a buffered console style to the command.
     *
     * @param ViewWatchCommand $command The command under test.
     * @return BufferedOutput The buffered output used by the style.
     */
    private function attachIo(ViewWatchCommand $command): BufferedOutput
    {
        $output = new BufferedOutput();
        $this->setProperty($command, 'io', new Style(new ArrayInput([]), $output));

        return $output;
    }
}
