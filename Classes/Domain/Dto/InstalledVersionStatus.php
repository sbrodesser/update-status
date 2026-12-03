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
final readonly class InstalledVersionStatus
{
    /**
     * @param \DateTimeImmutable|null $supportEnd Null if unknown, like $remainingDays
     * @param \DateTimeImmutable|null $outdatedCheckAt Time of the last check, only set if it is too long ago
     */
    public function __construct(
        public string $installedVersion,
        public string $majorVersionKey,
        public ?Release $latestRelease,
        public ?\DateTimeImmutable $supportEnd,
        public bool $isElts,
        public ?int $remainingDays,
        public ?\DateTimeImmutable $outdatedCheckAt = null,
    ) {}

    public function isUpToDate(): ?bool
    {
        if (!$this->latestRelease instanceof Release) {
            return null;
        }
        return version_compare($this->installedVersion, $this->latestRelease->version, '>=');
    }

    public function hasSecuritySupport(): ?bool
    {
        return $this->remainingDays === null ? null : $this->remainingDays >= 0;
    }
}
