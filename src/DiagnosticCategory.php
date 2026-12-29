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

enum DiagnosticCategory: string
{
    case InvalidUtf8 = 'invalid-utf8';
    case EmptyLabel = 'empty-label';
    case LabelTooLong = 'label-too-long';
    case DomainTooLong = 'domain-too-long';
    case InvalidCodePoint = 'invalid-code-point';
    case InvalidHyphenPlacement = 'invalid-hyphen-placement';
    case InvalidAce = 'invalid-ace';
    case BackendConversionFailure = 'backend-conversion-failure';
    case UnsupportedCapability = 'unsupported-capability';
}
