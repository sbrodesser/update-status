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
     * @param \DateTimeImmutable|null $supportEnd End of regular support, null if unknown
     * @param int|null $remainingDays Days until $supportEnd, negative afterwards, null if unknown
     * @param \DateTimeImmutable|null $eltsEnd End of paid ELTS support, null if unknown or there is none
     * @param int|null $eltsRemainingDays Days until $eltsEnd, negative afterwards, null without $eltsEnd
     * @param \DateTimeImmutable|null $outdatedCheckAt Time of the last check, only set if it is too long ago
     * @param bool $isSupersededMinorVersion A minor version before the LTS version or before the latest sprint release
     */
    public function __construct(
        public string $installedVersion,
        public string $majorVersionKey,
        public ?Release $latestRelease,
        public ?\DateTimeImmutable $supportEnd,
        public ?int $remainingDays,
        public ?\DateTimeImmutable $eltsEnd = null,
        public ?int $eltsRemainingDays = null,
        public ?\DateTimeImmutable $outdatedCheckAt = null,
        public bool $isSupersededMinorVersion = false,
        /**
         * Whether a newer release with security fixes is available, false if up to date, null if unknown
         */
        public ?bool $isMissingSecurityFixes = null,
        /**
         * Time of the last successful request of the latest releases, null if there was none
         */
        public ?\DateTimeImmutable $releasesFetchedAt = null,
    ) {}

    public function isUpToDate(): ?bool
    {
        if (!$this->latestRelease instanceof Release) {
            return null;
        }
        return version_compare($this->installedVersion, $this->latestRelease->version, '>=');
    }

    /**
     * Regular support only, as an ELTS contract can't be detected.
     */
    public function hasSecuritySupport(): ?bool
    {
        if ($this->isSupersededMinorVersion) {
            return false;
        }
        return $this->remainingDays === null ? null : $this->remainingDays >= 0;
    }

    /**
     * Only the LTS version gets ELTS.
     */
    public function isEltsPeriod(): bool
    {
        return !$this->isSupersededMinorVersion
            && $this->hasSecuritySupport() === false
            && $this->eltsRemainingDays !== null
            && $this->eltsRemainingDays >= 0;
    }

    public function releaseState(): ReleaseState
    {
        return match (true) {
            $this->isUpToDate() === null => ReleaseState::Unknown,
            $this->isUpToDate() === false && $this->isMissingSecurityFixes !== false => ReleaseState::Outdated,
            $this->outdatedCheckAt instanceof \DateTimeImmutable => ReleaseState::Unverified,
            $this->isUpToDate() === false => ReleaseState::OutdatedWithoutSecurityFixes,
            $this->hasSecuritySupport() === false => ReleaseState::UpToDateWithoutSupport,
            default => ReleaseState::UpToDate,
        };
    }

    public function supportState(): SupportState
    {
        return match (true) {
            $this->isEltsPeriod() => SupportState::Elts,
            $this->hasSecuritySupport() === false => SupportState::Ended,
            $this->hasSecuritySupport() === true => SupportState::Active,
            default => SupportState::Unknown,
        };
    }
}
