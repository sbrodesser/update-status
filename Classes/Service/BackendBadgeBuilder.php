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
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Builds the badges shown next to the TYPO3 version in the backend header.
 *
 * @internal
 */
class BackendBadgeBuilder
{
    public const STATE_SUCCESS = 'success';
    public const STATE_WARNING = 'warning';
    public const STATE_DANGER = 'danger';

    public function __construct(
        private readonly ExtensionSettings $settings,
        private readonly LabelService $labelService,
    ) {}

    /**
     * Without a known latest release, no badges are shown at all, because the support period alone is misleading.
     *
     * @return list<array{text: string, state: string}>
     */
    public function build(InstalledVersionStatus $status): array
    {
        $badges = [];
        $isUpToDate = $status->isUpToDate();
        if ($isUpToDate === null) {
            return [];
        }
        if ($isUpToDate && $status->outdatedCheckAt instanceof \DateTimeImmutable) {
            $badges[] = ['text' => $this->unknownText($status->outdatedCheckAt), 'state' => self::STATE_WARNING];
        } elseif ($isUpToDate) {
            $text = $this->labelService->format('status.upToDate', $this->settings->upToDateText);
            $badges[] = ['text' => $text, 'state' => self::STATE_SUCCESS];
        } elseif ($status->latestRelease instanceof Release) {
            $latestVersion = $status->latestRelease->version;
            $text = $this->labelService->format('status.outdated', $this->settings->outdatedText, $latestVersion);
            $badges[] = ['text' => $text, 'state' => self::STATE_DANGER];
        }

        if ($status->hasSecuritySupport() === false) {
            $badges[] = ['text' => $this->warningText($status), 'state' => self::STATE_DANGER];
        } elseif ($this->settings->showRemainingDays && $status->remainingDays !== null) {
            $text = $this->remainingDaysText($status);
            $state = $this->remainingDaysState($status->remainingDays);
            $badges[] = ['text' => $text, 'state' => $state];
        }

        return $badges;
    }

    public function remainingDaysText(InstalledVersionStatus $status): string
    {
        $text = $this->labelService->format('status.remainingDays', $this->settings->remainingDaysText, (int)$status->remainingDays);
        return $status->isElts ? $text . ' (ELTS)' : $text;
    }

    public function unknownText(\DateTimeImmutable $lastCheck): string
    {
        return $this->labelService->format('status.unknown', '', BackendUtility::date($lastCheck->getTimestamp()));
    }

    public function warningText(InstalledVersionStatus $status): string
    {
        return $this->labelService->format('status.noSecuritySupport', $this->settings->warningText, $status->majorVersionKey);
    }

    public function isBelowWarningThreshold(int $remainingDays): bool
    {
        return $remainingDays <= $this->settings->warningThresholdDays;
    }

    private function remainingDaysState(int $remainingDays): string
    {
        return $this->isBelowWarningThreshold($remainingDays) ? self::STATE_WARNING : self::STATE_SUCCESS;
    }
}
