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
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Information\Typo3Version;

/**
 * @internal
 */
readonly class StatusProvider
{
    private const MAX_AGE = 604800;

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

        // ELTS support only counts when the installed release is an ELTS release
        $isElts = $this->storage->isEltsRelease($installedVersion);
        $supportEnd = null;
        $remainingDays = null;
        if ($majorVersion instanceof MajorVersionData && $this->calculator->isLtsRelease($installedVersion, $majorVersion)) {
            $supportEnd = $this->calculator->supportEnd($majorVersion, $isElts);
            $remainingDays = $this->calculator->remainingDays($supportEnd, $this->today());
        }

        return new InstalledVersionStatus(
            $installedVersion,
            $majorVersionKey,
            $latestRelease,
            $supportEnd,
            $isElts,
            $remainingDays,
            $this->outdatedCheckAt(),
        );
    }

    /**
     * @throws AspectNotFoundException
     */
    private function outdatedCheckAt(): ?\DateTimeImmutable
    {
        $fetchedAt = $this->storage->getLatestReleasesFetchedAt();
        $maxAge = max(self::MAX_AGE, 2 * $this->settings->releaseRefreshInterval);
        $today = $this->today();
        return $today->getTimestamp() - $fetchedAt > $maxAge ? $today->setTimestamp($fetchedAt) : null;
    }

    /**
     * @throws AspectNotFoundException
     */
    public function today(): \DateTimeImmutable
    {
        $now = $this->context->getPropertyFromAspect('date', 'full');
        return $now instanceof \DateTimeImmutable ? $now : new \DateTimeImmutable();
    }
}
