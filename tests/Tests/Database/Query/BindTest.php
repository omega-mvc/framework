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

use Omega\Database\Query\Bind;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Bind::class)]
final class BindTest extends TestCase
{
    public function testItExposesConstructorValues(): void
    {
        $bind = new Bind('id', 1, 'id');

        $this->assertSame(':id', $bind->getBind());
        $this->assertSame(1, $bind->getValue());
        $this->assertSame('id', $bind->getColumnName());
        $this->assertTrue($bind->hasColumName());
        $this->assertFalse($bind->hasBind());
    }

    public function testItCanBeCreatedWithTheNamedConstructor(): void
    {
        $bind = Bind::set('name', 'value');

        $this->assertSame(':name', $bind->getBind());
        $this->assertSame('value', $bind->getValue());
        $this->assertSame('', $bind->getColumnName());
        $this->assertFalse($bind->hasColumName());
        $this->assertFalse($bind->hasBind());
    }

    public function testItCanChangeThePrefix(): void
    {
        $bind = new Bind('name', 'value');

        $this->assertSame($bind, $bind->prefixBind(':bind_'));
        $this->assertSame(':bind_name', $bind->getBind());
    }

    public function testItCanChangeTheBindIdentifier(): void
    {
        $bind = new Bind('name', 'value');

        $this->assertSame($bind, $bind->setBind('other'));
        $this->assertSame(':other', $bind->getBind());
    }

    public function testItCanChangeTheBindValue(): void
    {
        $bind = new Bind('name', 'value');

        $this->assertSame($bind, $bind->setValue(42));
        $this->assertSame(42, $bind->getValue());
    }

    public function testItCanChangeTheColumnName(): void
    {
        $bind = new Bind('name', 'value');

        $this->assertSame($bind, $bind->setColumnName('column'));
        $this->assertSame('column', $bind->getColumnName());
        $this->assertTrue($bind->hasColumName());
    }

    public function testItCanBeMarkedAsAColumn(): void
    {
        $bind = new Bind('name', 'value');

        $this->assertSame($bind, $bind->markAsColumn());
        $this->assertSame('name', $bind->getColumnName());
        $this->assertTrue($bind->hasColumName());
    }

    public function testItDetectsAnEmptyBindIdentifier(): void
    {
        $bind = new Bind('', null);

        $this->assertTrue($bind->hasBind());
        $this->assertSame(':', $bind->getBind());
        $this->assertFalse($bind->hasColumName());
    }
}
