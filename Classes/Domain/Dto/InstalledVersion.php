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
 * @api
 */
final readonly class InstalledVersion
{
    /**
     * @param string $version e.g. "14.3.10"
     * @param string|null $latestRelease Latest release of the same major version, e.g. "14.3.12", null if unknown
     * @param bool|null $isUpToDate Null if unknown, e.g. because the last check is too long ago
     * @param SupportPeriod|null $support Regular support, also in the ELTS period (see MajorVersion::$eltsSupport).
     *                                    Null if no end of support is known, e.g. for releases before the LTS version
     * @param bool|null $isMissingSecurityFixes Whether a newer release with security fixes is available, also between the
     *                                          installed and the latest release. False if up to date, null if unknown,
     *                                          e.g. because the last check is too long ago
     */
    public function __construct(
        public string $version,
        public ?string $latestRelease,
        public ?bool $isUpToDate,
        public ?SupportPeriod $support,
        public ?bool $isMissingSecurityFixes = null,
    ) {}
}
