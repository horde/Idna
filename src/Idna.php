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
}
