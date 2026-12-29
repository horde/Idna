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

namespace Horde\Idna;

final readonly class IdnaValidationResult
{
    /**
     * @param list<Diagnostic> $diagnostics
     */
    public function __construct(
        private string $input,
        private bool $valid,
        private ?string $ascii,
        private ?string $unicode,
        private array $diagnostics = [],
    ) {}

    public function input(): string
    {
        return $this->input;
    }

    public function isValid(): bool
    {
        return $this->valid;
    }

    public function ascii(): ?string
    {
        return $this->ascii;
    }

    public function unicode(): ?string
    {
        return $this->unicode;
    }

    /**
     * @return list<Diagnostic>
     */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }
}
