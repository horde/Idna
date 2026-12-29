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

namespace Horde\Idna\Test\Backend;

use Horde\Idna\Backend\BackendInterface;
use Horde\Idna\Backend\Intl;
use Horde\Idna\Backend\Punycode;
use Horde\Idna\Capability;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

/**
 * @coversNothing
 */
class ConformanceTest extends TestCase
{
    public function testPunycodeDeclaresLegacyConversionOnly(): void
    {
        $this->assertSame(
            [Capability::LegacyConversion],
            (new Punycode())->capabilities(),
        );
    }

    #[RequiresPhpExtension('intl')]
    public function testIntlDeclaresItsAvailableCapabilities(): void
    {
        $this->assertSame(
            [Capability::LegacyConversion, Capability::Uts46],
            (new Intl())->capabilities(),
        );
    }

    #[DataProvider('backendProvider')]
    public function testValidDomainsHaveTheSameConversionContract(
        BackendInterface $backend,
        string $unicode,
        string $ascii,
    ): void {
        $this->assertSame($ascii, $backend->encode($unicode));
        $this->assertSame($unicode, $backend->decode($ascii));
    }

    #[RequiresPhpExtension('intl')]
    #[DataProvider('domainProvider')]
    public function testIntlAndPunycodeProduceTheSameResults(
        string $unicode,
        string $ascii,
    ): void {
        $intl = new Intl();
        $punycode = new Punycode();

        $this->assertSame($intl->encode($unicode), $punycode->encode($unicode));
        $this->assertSame($intl->decode($ascii), $punycode->decode($ascii));
    }

    /**
     * @return iterable<string, array{BackendInterface, string, string}>
     */
    public static function backendProvider(): iterable
    {
        foreach (self::domainProvider() as $name => [$unicode, $ascii]) {
            yield 'Punycode ' . $name => [new Punycode(), $unicode, $ascii];

            if (extension_loaded('intl')) {
                yield 'Intl ' . $name => [new Intl(), $unicode, $ascii];
            }
        }
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function domainProvider(): iterable
    {
        yield 'ASCII' => ['example.com', 'example.com'];
        yield 'Greek' => [
            'παράδειγμα.ελ',
            'xn--hxajbheg2az3al.xn--qxam',
        ];
        yield 'already encoded' => [
            'παράδειγμα.ελ',
            'xn--hxajbheg2az3al.xn--qxam',
        ];
    }
}
