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
enum ReleaseState
{
    /** No latest release is known */
    case Unknown;
    /** Up to date with the stored data, but the last check is too long ago */
    case Unverified;
    case UpToDate;
    /** Up to date, but without regular support, so "up to date" would play down the warning */
    case UpToDateWithoutSupport;
    /** An update with security fixes is available, or it is unknown whether it contains them */
    case Outdated;
    /** Only updates without security fixes are available */
    case OutdatedWithoutSecurityFixes;
}
