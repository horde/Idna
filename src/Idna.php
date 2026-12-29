<?php

/**
 * Copyright 2026-2026 The Horde Project (https://www.horde.org/)
 *
 * See the enclosed file LICENSE for license information (BSD-2-Clause). If you
 * did not receive this file, see https://www.horde.org/licenses/bsd.
 *
 * @author   Ralf Lang <ralf.lang@horde.org>
 * @author   Michael Slusarz <slusarz@horde.org>
 * @category Horde
 * @license  https://www.horde.org/licenses/bsd BSD-2-Clause
 * @package  Idna
 */

declare(strict_types=1);

namespace Horde\Idna;

use Horde\Idna\Backend\BackendInterface;
use Horde\Idna\Backend\CapabilityProviderInterface;
use Horde\Idna\Backend\Intl;
use Horde\Idna\Backend\Punycode;
use Horde\Idna\Backend\StrictValidationInterface;
use Horde\Idna\Validator\Intl as IntlValidator;

class Idna
{
    public const int DNS_LABEL_MAX_OCTETS = 63;
    public const int DNS_DOMAIN_MAX_OCTETS = 255;

    public function __construct(
        private readonly BackendInterface $backend,
        private readonly ?StrictValidatorInterface $validator = null,
    ) {}

    public static function create(?StrictValidatorInterface $validator = null): self
    {
        $backend = extension_loaded('intl')
            ? new Intl()
            : new Punycode();

        if ($validator === null && extension_loaded('intl')) {
            $validator = new IntlValidator();
        }

        return new self($backend, $validator);
    }

    /**
     * @throws Exception
     */
    public function encode(string $domain): string
    {
        if ($domain === '') {
            return '';
        }

        return $this->backend->encode($domain);
    }

    /**
     * @throws Exception
     */
    public function decode(string $domain): string
    {
        if ($domain === '') {
            return '';
        }

        return $this->backend->decode($domain);
    }

    /**
     * @return list<Capability>
     */
    public function capabilities(): array
    {
        $capabilities = $this->backend instanceof CapabilityProviderInterface
            ? $this->backend->capabilities()
            : [];

        if (
            $this->validator !== null
            || $this->backend instanceof StrictValidationInterface
        ) {
            if (!in_array(Capability::StrictIdna2008, $capabilities, true)) {
                $capabilities[] = Capability::StrictIdna2008;
            }
        }

        return $capabilities;
    }

    public function validate(
        string $domain,
        RootDotPolicy $rootDots = RootDotPolicy::Reject,
    ): IdnaValidationResult
    {
        $validator = $this->validator;
        if ($validator === null && $this->backend instanceof StrictValidationInterface) {
            $validator = $this->backend;
        }

        if ($validator === null) {
            return new IdnaValidationResult(
                $domain,
                false,
                null,
                null,
                [
                    new Diagnostic(
                        DiagnosticCategory::UnsupportedCapability,
                        'Strict IDNA2008 validation is not supported by this backend',
                    ),
                ],
            );
        }

        return $validator->validate($domain, $rootDots);
    }

    /**
     * Validate an internationalized domain.
     */
    public function validateDomain(
        string $domain,
        RootDotPolicy $rootDots = RootDotPolicy::Reject,
    ): IdnaValidationResult {
        return $this->validate($domain, $rootDots);
    }

    /**
     * Validate and return the A-label form used for DNS operations.
     *
     * The result retains the original display form in input() and returns the
     * DNS form in ascii(). Length limits are measured in octets.
     */
    public function normalizeForDns(
        string $domain,
        RootDotPolicy $rootDots = RootDotPolicy::Reject,
    ): IdnaValidationResult {
        return $this->validateDomain($domain, $rootDots);
    }

    /**
     * Validate an ASCII EHLO/LHLO hostname.
     *
     * Hostname labels are limited to 63 octets and the complete hostname to
     * 255 octets. Rejects trailing root dots.
     */
    public function validateAsciiHostname(string $hostname): IdnaValidationResult
    {
        if ($hostname === '') {
            return $this->invalidHostname(
                $hostname,
                DiagnosticCategory::EmptyLabel,
                'Hostname contains an empty label',
            );
        }

        if (preg_match('//u', $hostname) !== 1) {
            return $this->invalidHostname(
                $hostname,
                DiagnosticCategory::InvalidUtf8,
                'Hostname is not valid UTF-8',
            );
        }

        if (preg_match('/[^\x00-\x7F]/', $hostname) === 1) {
            return $this->invalidHostname(
                $hostname,
                DiagnosticCategory::InvalidCodePoint,
                'Hostname contains a non-ASCII code point',
            );
        }

        if (strlen($hostname) > self::DNS_DOMAIN_MAX_OCTETS) {
            return $this->invalidHostname(
                $hostname,
                DiagnosticCategory::DomainTooLong,
                'Hostname exceeds 255 octets',
            );
        }

        foreach (explode('.', $hostname) as $label) {
            if ($label === '') {
                return $this->invalidHostname(
                    $hostname,
                    DiagnosticCategory::EmptyLabel,
                    'Hostname contains an empty label',
                );
            }

            if (strlen($label) > self::DNS_LABEL_MAX_OCTETS) {
                return $this->invalidHostname(
                    $hostname,
                    DiagnosticCategory::LabelTooLong,
                    'Hostname label exceeds 63 octets',
                );
            }

            if (
                preg_match(
                    '/\A[a-zA-Z0-9](?:[a-zA-Z0-9-]*[a-zA-Z0-9])?\z/D',
                    $label,
                ) !== 1
            ) {
                $category = str_starts_with($label, '-')
                    || str_ends_with($label, '-')
                    ? DiagnosticCategory::InvalidHyphenPlacement
                    : DiagnosticCategory::InvalidCodePoint;

                return $this->invalidHostname(
                    $hostname,
                    $category,
                    'Hostname contains an invalid label',
                );
            }
        }

        $normalized = strtolower($hostname);

        return new IdnaValidationResult(
            $hostname,
            true,
            $normalized,
            $normalized,
        );
    }

    /**
     * @throws Exception
     */
    public function assertValidAsciiHostname(string $hostname): void
    {
        $result = $this->validateAsciiHostname($hostname);
        if ($result->isValid()) {
            return;
        }

        throw new Exception(
            $result->diagnostics()[0]?->message ?? 'Invalid ASCII hostname',
        );
    }

    /**
     * @throws Exception
     */
    public function assertValid(
        string $domain,
        RootDotPolicy $rootDots = RootDotPolicy::Reject,
    ): void
    {
        $result = $this->validate($domain, $rootDots);
        if ($result->isValid()) {
            return;
        }

        $diagnostic = $result->diagnostics()[0] ?? null;
        if ($diagnostic?->category === DiagnosticCategory::UnsupportedCapability) {
            throw new UnsupportedCapabilityException($diagnostic->message);
        }

        throw new Exception($diagnostic?->message ?? 'Invalid domain');
    }

    private function invalidHostname(
        string $hostname,
        DiagnosticCategory $category,
        string $message,
    ): IdnaValidationResult {
        return new IdnaValidationResult(
            $hostname,
            false,
            null,
            null,
            [new Diagnostic($category, $message)],
        );
    }
}
