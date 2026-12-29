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

namespace Horde\Idna\Test\Validator;

use Horde\Idna\DiagnosticCategory;
use Horde\Idna\RootDotPolicy;
use Horde\Idna\Validator\Intl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[CoversClass(Intl::class)]
#[RequiresPhpExtension('intl')]
class IntlTest extends TestCase
{
    private Intl $validator;

    protected function setUp(): void
    {
        $this->validator = new Intl();
    }

    public function testReturnsNormalizedAsciiAndUnicodeForms(): void
    {
        $result = $this->validator->validate('παράδειγμα.ελ');

        $this->assertTrue($result->isValid());
        $this->assertSame(
            'xn--hxajbheg2az3al.xn--qxam',
            $result->ascii(),
        );
        $this->assertSame('παράδειγμα.ελ', $result->unicode());
        $this->assertSame([], $result->diagnostics());
    }

    public function testPreservesAcceptedRootDot(): void
    {
        $result = $this->validator->validate(
            'example.com.',
            RootDotPolicy::Accept,
        );

        $this->assertTrue($result->isValid());
        $this->assertSame('example.com.', $result->ascii());
        $this->assertSame('example.com.', $result->unicode());
    }

    public function testRejectsRootDotByDefault(): void
    {
        $result = $this->validator->validate('example.com.');

        $this->assertDiagnostic(
            $result,
            DiagnosticCategory::EmptyLabel,
        );
    }

    #[DataProvider('invalidDomainsProvider')]
    public function testReportsStableDiagnosticCategories(
        string $domain,
        DiagnosticCategory $category,
    ): void {
        $this->assertDiagnostic(
            $this->validator->validate($domain),
            $category,
        );
    }

    public function testRejectsInvalidUtf8(): void
    {
        $this->assertDiagnostic(
            $this->validator->validate("\xC3\x28"),
            DiagnosticCategory::InvalidUtf8,
        );
    }

    public static function invalidDomainsProvider(): array
    {
        return [
            'empty label' => [
                'example..com',
                DiagnosticCategory::EmptyLabel,
            ],
            'root only' => [
                '.',
                DiagnosticCategory::EmptyLabel,
            ],
            'label too long' => [
                str_repeat('a', 64) . '.com',
                DiagnosticCategory::LabelTooLong,
            ],
            'domain too long' => [
                str_repeat('a', 63) . '.'
                    . str_repeat('b', 63) . '.'
                    . str_repeat('c', 63) . '.'
                    . str_repeat('d', 63) . '.e',
                DiagnosticCategory::DomainTooLong,
            ],
            'hyphen placement' => [
                '-example.com',
                DiagnosticCategory::InvalidHyphenPlacement,
            ],
            'invalid ace' => [
                'xn--not-valid',
                DiagnosticCategory::InvalidAce,
            ],
            'disallowed code point' => [
                "example.\0com",
                DiagnosticCategory::InvalidCodePoint,
            ],
        ];
    }

    private function assertDiagnostic(
        \Horde\Idna\IdnaValidationResult $result,
        DiagnosticCategory $category,
    ): void {
        $this->assertFalse($result->isValid());
        $this->assertNotEmpty($result->diagnostics());
        $this->assertSame($category, $result->diagnostics()[0]->category);
    }
}
