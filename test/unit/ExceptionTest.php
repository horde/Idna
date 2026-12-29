<?php

/**
 * Copyright 2026-2026 The Horde Project (https://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (BSD-2-Clause). If you
 * did not receive this file, see https://www.horde.org/licenses/bsd.
 *
 * @author   Ralf Lang <ralf.lang@horde.org>
 * @category Horde
 * @license  https://www.horde.org/licenses/bsd BSD-2-Clause
 * @package  Idna
 */

declare(strict_types=1);

namespace Horde\Idna\Test;

use Horde\Exception\HordeException;
use Horde\Idna\Exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Exception::class)]
class ExceptionTest extends TestCase
{
    public function testExtendsHordeException(): void
    {
        $exception = new Exception('test');
        $this->assertInstanceOf(HordeException::class, $exception);
    }

    public function testExtendsBaseException(): void
    {
        $exception = new Exception('test');
        $this->assertInstanceOf(\Exception::class, $exception);
    }

    public function testMessageIsPreserved(): void
    {
        $exception = new Exception('Domain name is too long');
        $this->assertSame('Domain name is too long', $exception->getMessage());
    }

    public function testCodeIsPreserved(): void
    {
        $exception = new Exception('error', 42);
        $this->assertSame(42, $exception->getCode());
    }

    public function testPreviousExceptionIsPreserved(): void
    {
        $previous = new RuntimeException('original');
        $exception = new Exception('wrapped', 0, $previous);
        $this->assertSame($previous, $exception->getPrevious());
    }
}
