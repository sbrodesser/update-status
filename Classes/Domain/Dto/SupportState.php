<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Domain\Dto;

/**
 * @internal
 */
enum SupportState
{
    case Unknown;
    /** Regular support */
    case Active;
    /** Regular support has ended, paid ELTS is available */
    case Elts;
    case Ended;
}
