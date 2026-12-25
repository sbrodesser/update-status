<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Service;

use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * @internal
 */
readonly class StatusProvider
{
    private const MAX_DATA_AGE = 86400;

    public function __construct(
        private StatusStorage $storage,
        private StatusCalculator $calculator,
        private Typo3Version $typo3Version,
        private Context $context,
        private ExtensionSettings $settings,
    ) {}

    /**
     * Null for development versions and as long as no data has been fetched.
     *
     * @throws AspectNotFoundException
     */
    public function getInstalledVersionStatus(): ?InstalledVersionStatus
    {
        $installedVersion = $this->typo3Version->getVersion();
        if ($this->calculator->isDevelopmentVersion($installedVersion)) {
            return null;
        }
        $majorVersionKey = $this->calculator->majorKey($installedVersion);
        $latestRelease = $this->storage->getLatestRelease($majorVersionKey);
        $majorVersion = $this->storage->getMajorVersion($majorVersionKey);
        if (!$latestRelease instanceof Release && !$majorVersion instanceof MajorVersionData) {
            return null;
        }

        $supportEnd = null;
        $remainingDays = null;
        $eltsEnd = null;
        $eltsRemainingDays = null;
        if ($majorVersion instanceof MajorVersionData && $this->calculator->isLtsRelease($installedVersion, $majorVersion)) {
            $now = $this->now();
            $supportEnd = $majorVersion->maintainedUntil;
            $remainingDays = $this->calculator->remainingDays($supportEnd, $now);
            $eltsEnd = $majorVersion->eltsUntil;
            $eltsRemainingDays = $eltsEnd instanceof \DateTimeImmutable ? $this->calculator->remainingDays($eltsEnd, $now) : null;
        }

        return new InstalledVersionStatus(
            $installedVersion,
            $majorVersionKey,
            $latestRelease,
            $supportEnd,
            $remainingDays,
            $eltsEnd,
            $eltsRemainingDays,
            $this->outdatedCheckAt(),
            $this->calculator->isSupersededMinorVersion($installedVersion, $majorVersion, $latestRelease),
            $this->isMissingSecurityFixes($installedVersion, $majorVersionKey, $latestRelease),
            $this->releasesFetchedAt(),
        );
    }

    /**
     * The type of the latest release only tells whether it is a security release itself. An older security release
     * between the installed and the latest release is found with the stored latest security release.
     *
     * @return bool|null Null if unknown
     */
    private function isMissingSecurityFixes(string $installedVersion, string $majorVersionKey, ?Release $latestRelease): ?bool
    {
        if (!$latestRelease instanceof Release) {
            return null;
        }
        if (version_compare($installedVersion, $latestRelease->version, '>=')) {
            return false;
        }
        if ($latestRelease->isSecurityRelease === true) {
            return true;
        }
        $check = $this->storage->getSecurityReleaseCheck();
        if (!$check instanceof SecurityReleaseCheck || !$check->isFor($majorVersionKey, $latestRelease->version)) {
            return null;
        }
        return $check->securityVersion !== null && version_compare($installedVersion, $check->securityVersion, '<');
    }

    /**
     * True for a supported installation as long as the command update-status:update has never fetched any data.
     */
    public function isAwaitingFirstUpdate(): bool
    {
        $installedVersion = $this->typo3Version->getVersion();
        if ($this->calculator->isDevelopmentVersion($installedVersion)) {
            return false;
        }
        $majorVersionKey = $this->calculator->majorKey($installedVersion);
        return $this->storage->getMajorVersions() === [] && !$this->storage->getLatestRelease($majorVersionKey) instanceof Release;
    }

    /**
     * Empty if the last update succeeded or its error is unknown, e.g. because the process was terminated.
     */
    public function getLastErrorMessage(): string
    {
        return $this->storage->getLastErrorMessage();
    }

    /**
     * @throws AspectNotFoundException
     */
    private function outdatedCheckAt(): ?\DateTimeImmutable
    {
        $fetchedAt = $this->storage->getLatestReleasesFetchedAt();
        $maxAge = max(self::MAX_DATA_AGE, 2 * $this->settings->releaseRefreshInterval);
        $now = $this->now();
        // A later time was stored with a wrong clock
        return abs($now->getTimestamp() - $fetchedAt) > $maxAge ? $now->setTimestamp($fetchedAt) : null;
    }

    /**
     * @throws AspectNotFoundException
     */
    private function releasesFetchedAt(): ?\DateTimeImmutable
    {
        $fetchedAt = $this->storage->getLatestReleasesFetchedAt();
        return $fetchedAt > 0 ? $this->now()->setTimestamp($fetchedAt) : null;
    }

    /**
     * @throws AspectNotFoundException
     */
    private function now(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');
        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
