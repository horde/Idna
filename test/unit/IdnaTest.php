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

use Horde\Idna\Backend\BackendInterface;
use Horde\Idna\Backend\Intl;
use Horde\Idna\Backend\Punycode;
use Horde\Idna\Capability;
use Horde\Idna\DiagnosticCategory;
use Horde\Idna\Idna;
use Horde\Idna\IdnaValidationResult;
use Horde\Idna\RootDotPolicy;
use Horde\Idna\StrictValidatorInterface;
use Horde\Idna\UnsupportedCapabilityException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Idna::class)]
class IdnaTest extends TestCase
{
    public function testCreateReturnsIdnaInstance(): void
    {
        $idna = Idna::create();
        $this->assertInstanceOf(Idna::class, $idna);
    }

    public function testConstructorAcceptsBackendInterface(): void
    {
        $backend = $this->createStub(BackendInterface::class);
        $idna = new Idna($backend);
        $this->assertInstanceOf(Idna::class, $idna);
    }

    public function testEncodeEmptyStringReturnsEmptyString(): void
    {
        $backend = $this->createMock(BackendInterface::class);
        $backend->expects($this->never())->method('encode');

        $idna = new Idna($backend);
        $this->assertSame('', $idna->encode(''));
    }

    public function testDecodeEmptyStringReturnsEmptyString(): void
    {
        $backend = $this->createMock(BackendInterface::class);
        $backend->expects($this->never())->method('decode');

        $idna = new Idna($backend);
        $this->assertSame('', $idna->decode(''));
    }

    public function testEncodeDelegatesToBackend(): void
    {
        $backend = $this->createMock(BackendInterface::class);
        $backend->expects($this->once())
            ->method('encode')
            ->with('münchen.de')
            ->willReturn('xn--mnchen-3ya.de');

        $idna = new Idna($backend);
        $this->assertSame('xn--mnchen-3ya.de', $idna->encode('münchen.de'));
    }

    public function testDecodeDelegatesToBackend(): void
    {
        $backend = $this->createMock(BackendInterface::class);
        $backend->expects($this->once())
            ->method('decode')
            ->with('xn--mnchen-3ya.de')
            ->willReturn('münchen.de');

        $idna = new Idna($backend);
        $this->assertSame('münchen.de', $idna->decode('xn--mnchen-3ya.de'));
    }

    public function testCreateWithIntlExtension(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('Requires intl extension');
        }

        $idna = Idna::create();
        $this->assertSame('xn--mnchen-3ya.de', $idna->encode('münchen.de'));
        $this->assertContains(
            Capability::StrictIdna2008,
            $idna->capabilities(),
        );
    }

    public function testCreateWithExplicitIntlBackend(): void
    {
        if (!extension_loaded('intl')) {
            $this->markTestSkipped('Requires intl extension');
        }

        $idna = new Idna(new Intl());
        $this->assertSame('xn--mnchen-3ya.de', $idna->encode('münchen.de'));
        $this->assertSame('münchen.de', $idna->decode('xn--mnchen-3ya.de'));
    }

    public function testCreateWithExplicitPunycodeBackend(): void
    {
        $idna = new Idna(new Punycode());
        $this->assertSame('xn--mnchen-3ya.de', $idna->encode('münchen.de'));
        $this->assertSame('münchen.de', $idna->decode('xn--mnchen-3ya.de'));
    }

    public function testEncodeAsciiPassthrough(): void
    {
        $idna = Idna::create();
        $this->assertSame('attglobal.net', $idna->encode('attglobal.net'));
    }

    public function testDecodeAsciiPassthrough(): void
    {
        $idna = Idna::create();
        $this->assertSame('attglobal.net', $idna->decode('attglobal.net'));
    }

    public function testCapabilitiesAreExposedByBackend(): void
    {
        $idna = new Idna(new Punycode());

        $this->assertSame(
            [Capability::LegacyConversion],
            $idna->capabilities(),
        );
    }

    public function testValidateReturnsUnsupportedCapabilityDiagnostic(): void
    {
        $idna = new Idna(new Punycode());

        $result = $idna->validate('example.com');

        $this->assertFalse($result->isValid());
        $this->assertSame('example.com', $result->input());
        $this->assertNull($result->ascii());
        $this->assertNull($result->unicode());
        $this->assertSame(
            DiagnosticCategory::UnsupportedCapability,
            $result->diagnostics()[0]->category,
        );
    }

    public function testAssertValidThrowsUnsupportedCapabilityException(): void
    {
        $idna = new Idna(new Punycode());

        $this->expectException(UnsupportedCapabilityException::class);
        $idna->assertValid('example.com');
    }

    public function testExplicitValidatorProvidesStrictCapability(): void
    {
        $validator = $this->createStub(StrictValidatorInterface::class);
        $validator->method('validate')->willReturn(
            new IdnaValidationResult(
                'münchen.de',
                true,
                'xn--mnchen-3ya.de',
                'münchen.de',
            ),
        );

        $idna = new Idna(new Punycode(), $validator);

        $this->assertSame(
            [
                Capability::LegacyConversion,
                Capability::StrictIdna2008,
            ],
            $idna->capabilities(),
        );
        $this->assertSame(
            'xn--mnchen-3ya.de',
            $idna->validate('münchen.de')->ascii(),
        );
    }

    public function testValidatorReceivesRootDotPolicy(): void
    {
        $validator = $this->createMock(StrictValidatorInterface::class);
        $validator->expects($this->once())
            ->method('validate')
            ->with('example.com.', RootDotPolicy::Accept)
            ->willReturn(
                new IdnaValidationResult(
                    'example.com.',
                    true,
                    'example.com.',
                    'example.com.',
                ),
            );

        $idna = new Idna(new Punycode(), $validator);
        $idna->validate('example.com.', RootDotPolicy::Accept);
    }

    public function testValidateDomainDoesNotParseMailbox(): void
    {
        $idna = Idna::create();

        $result = $idna->validateDomain('δοκιμή@παράδειγμα.ελ');

        $this->assertFalse($result->isValid());
    }

    public function testNormalizeForDnsRetainsDisplayInput(): void
    {
        $idna = Idna::create();

        $result = $idna->normalizeForDns('παράδειγμα.ελ');

        $this->assertTrue($result->isValid());
        $this->assertSame('παράδειγμα.ελ', $result->input());
        $this->assertSame(
            'xn--hxajbheg2az3al.xn--qxam',
            $result->ascii(),
        );
    }

    public function testValidateAsciiHostnameNormalizesCase(): void
    {
        $idna = new Idna(new Punycode());

        $result = $idna->validateAsciiHostname('Mail.Example');

        $this->assertTrue($result->isValid());
        $this->assertSame('Mail.Example', $result->input());
        $this->assertSame('mail.example', $result->ascii());
        $this->assertSame('mail.example', $result->unicode());
    }

    public function testValidateAsciiHostnameRejectsInternationalInput(): void
    {
        $idna = new Idna(new Punycode());

        $result = $idna->validateAsciiHostname('παράδειγμα.ελ');

        $this->assertFalse($result->isValid());
        $this->assertSame(
            DiagnosticCategory::InvalidCodePoint,
            $result->diagnostics()[0]->category,
        );
    }

    public function testAssertValidAsciiHostnameThrowsForInvalidInput(): void
    {
        $idna = new Idna(new Punycode());

        $this->expectException(\Horde\Idna\Exception::class);
        $idna->assertValidAsciiHostname('bad_host.example');
    }

}
