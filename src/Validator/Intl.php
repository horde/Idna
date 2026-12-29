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

namespace Horde\Idna\Validator;

use Horde\Idna\Diagnostic;
use Horde\Idna\DiagnosticCategory;
use Horde\Idna\Idna;
use Horde\Idna\IdnaValidationResult;
use Horde\Idna\RootDotPolicy;
use Horde\Idna\StrictValidatorInterface;

class Intl implements StrictValidatorInterface
{
    public function validate(
        string $domain,
        RootDotPolicy $rootDots = RootDotPolicy::Reject,
    ): IdnaValidationResult {
        if (preg_match('//u', $domain) !== 1) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::InvalidUtf8,
                        'Domain is not valid UTF-8',
                    ),
                ],
            );
        }

        if ($domain === '') {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::EmptyLabel,
                        'Domain contains an empty label',
                    ),
                ],
            );
        }

        if (preg_match('/[\x{3002}\x{FF0E}\x{FF61}]/u', $domain) === 1) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::InvalidCodePoint,
                        'Domain contains an invalid separator',
                    ),
                ],
            );
        }

        $hasRootDot = str_ends_with($domain, '.');
        if ($hasRootDot && $rootDots === RootDotPolicy::Reject) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::EmptyLabel,
                        'Domain contains a trailing root dot',
                    ),
                ],
            );
        }

        $labels = explode('.', $domain);
        if ($hasRootDot) {
            array_pop($labels);
        }

        if ($labels === []) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::EmptyLabel,
                        'Domain contains an empty label',
                    ),
                ],
            );
        }

        foreach ($labels as $label) {
            if ($label === '') {
                return $this->invalid(
                    $domain,
                    [
                        new Diagnostic(
                            DiagnosticCategory::EmptyLabel,
                            'Domain contains an empty label',
                        ),
                    ],
                );
            }
        }

        if (
            preg_match('/\A[\x00-\x7F]*\z/D', $domain) === 1
            && strlen($domain) > Idna::DNS_DOMAIN_MAX_OCTETS
        ) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::DomainTooLong,
                        'Encoded domain exceeds ' . Idna::DNS_DOMAIN_MAX_OCTETS . ' octets',
                    ),
                ],
            );
        }

        $info = [];
        $ascii = idn_to_ascii(
            $domain,
            IDNA_USE_STD3_RULES
                | IDNA_CHECK_BIDI
                | IDNA_CHECK_CONTEXTJ
                | IDNA_NONTRANSITIONAL_TO_ASCII,
            INTL_IDNA_VARIANT_UTS46,
            $info,
        );

        $diagnostics = $this->diagnosticsFromInfo($info);
        if ($diagnostics !== []) {
            return $this->invalid($domain, $diagnostics);
        }

        if ($ascii === false) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::BackendConversionFailure,
                        'The intl backend could not encode the domain',
                    ),
                ],
            );
        }

        $ascii = $this->preserveRootDot($ascii, $hasRootDot);
        $asciiLabels = explode('.', $ascii);
        if ($hasRootDot) {
            array_pop($asciiLabels);
        }

        if (strlen($ascii) > Idna::DNS_DOMAIN_MAX_OCTETS) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::DomainTooLong,
                        'Encoded domain exceeds ' . Idna::DNS_DOMAIN_MAX_OCTETS . ' octets',
                    ),
                ],
            );
        }

        foreach ($asciiLabels as $label) {
            if (strlen($label) > Idna::DNS_LABEL_MAX_OCTETS) {
                return $this->invalid(
                    $domain,
                    [
                        new Diagnostic(
                            DiagnosticCategory::LabelTooLong,
                            'Encoded label exceeds ' . Idna::DNS_LABEL_MAX_OCTETS . ' octets',
                        ),
                    ],
                );
            }
        }

        $unicodeInfo = [];
        $unicode = idn_to_utf8(
            $ascii,
            IDNA_CHECK_BIDI
                | IDNA_CHECK_CONTEXTJ
                | IDNA_NONTRANSITIONAL_TO_UNICODE,
            INTL_IDNA_VARIANT_UTS46,
            $unicodeInfo,
        );

        $unicodeDiagnostics = $this->diagnosticsFromInfo($unicodeInfo);
        if ($unicodeDiagnostics !== []) {
            return $this->invalid($domain, $unicodeDiagnostics);
        }

        if ($unicode === false) {
            return $this->invalid(
                $domain,
                [
                    new Diagnostic(
                        DiagnosticCategory::BackendConversionFailure,
                        'The intl backend could not decode the normalized domain',
                    ),
                ],
            );
        }

        return new IdnaValidationResult(
            $domain,
            true,
            $ascii,
            $unicode,
        );
    }

    /**
     * @param array<string, mixed> $info
     *
     * @return list<Diagnostic>
     */
    private function diagnosticsFromInfo(array $info): array
    {
        $errors = (int) ($info['errors'] ?? 0);
        if ($errors === 0) {
            return [];
        }

        $diagnostics = [];
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_EMPTY_LABEL,
            DiagnosticCategory::EmptyLabel,
            'Domain contains an empty label',
        );
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_LABEL_TOO_LONG,
            DiagnosticCategory::LabelTooLong,
            'Domain label exceeds the IDNA length limit',
        );
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_DOMAIN_NAME_TOO_LONG,
            DiagnosticCategory::DomainTooLong,
            'Domain exceeds the IDNA length limit',
        );
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_LEADING_HYPHEN
                | IDNA_ERROR_TRAILING_HYPHEN
                | IDNA_ERROR_HYPHEN_3_4,
            DiagnosticCategory::InvalidHyphenPlacement,
            'Domain contains an invalid hyphen placement',
        );
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_PUNYCODE | IDNA_ERROR_INVALID_ACE_LABEL,
            DiagnosticCategory::InvalidAce,
            'Domain contains an invalid ACE label',
        );
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_DISALLOWED
                | IDNA_ERROR_LEADING_COMBINING_MARK
                | IDNA_ERROR_BIDI
                | IDNA_ERROR_CONTEXTJ,
            DiagnosticCategory::InvalidCodePoint,
            'Domain contains an invalid or disallowed code point',
        );
        $this->addIfSet(
            $diagnostics,
            $errors,
            IDNA_ERROR_LABEL_HAS_DOT,
            DiagnosticCategory::BackendConversionFailure,
            'The intl backend found a dot inside a label',
        );

        if ($diagnostics === []) {
            $diagnostics[] = new Diagnostic(
                DiagnosticCategory::BackendConversionFailure,
                'The intl backend reported an unknown IDNA error',
            );
        }

        return $diagnostics;
    }

    /**
     * @param list<Diagnostic> $diagnostics
     */
    private function addIfSet(
        array &$diagnostics,
        int $errors,
        int $mask,
        DiagnosticCategory $category,
        string $message,
    ): void {
        if (($errors & $mask) !== 0) {
            $diagnostics[] = new Diagnostic($category, $message);
        }
    }

    private function preserveRootDot(string $domain, bool $hasRootDot): string
    {
        if ($hasRootDot && !str_ends_with($domain, '.')) {
            return $domain . '.';
        }

        return $domain;
    }

    /**
     * @param list<Diagnostic> $diagnostics
     */
    private function invalid(
        string $domain,
        array $diagnostics,
    ): IdnaValidationResult {
        return new IdnaValidationResult(
            $domain,
            false,
            null,
            null,
            $diagnostics,
        );
    }
}
