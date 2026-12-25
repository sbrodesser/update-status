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
use Sbrodesser\UpdateStatus\Domain\Dto\ReleaseState;
use Sbrodesser\UpdateStatus\Domain\Dto\SupportState;

/**
 * Builds the badges shown next to the TYPO3 version in the backend header.
 *
 * @internal
 */
readonly class BackendBadgeBuilder
{
    public const STATE_INFO = 'info';
    public const STATE_SUCCESS = 'success';
    public const STATE_WARNING = 'warning';
    public const STATE_DANGER = 'danger';

    public function __construct(
        private ExtensionSettings $settings,
        private StatusTexts $texts,
    ) {}

    /**
     * Without a known latest release, no badges are shown at all, because the support period alone is misleading.
     * Without regular support, "up to date" is left out: it would play down the warning, and in the ELTS period it is
     * unknown whether the installation receives ELTS releases.
     *
     * @return list<array{text: string, state: string, tooltip?: string}>
     */
    public function build(InstalledVersionStatus $status): array
    {
        if ($status->releaseState() === ReleaseState::Unknown) {
            return [];
        }
        return array_values(array_filter([$this->releaseBadge($status), $this->supportBadge($status)]));
    }

    /**
     * @return list<array{text: string, state: string}>
     */
    public function buildForMissingData(): array
    {
        return [['text' => $this->texts->noDataText(), 'state' => self::STATE_WARNING]];
    }

    /**
     * The remaining support is left out, but the warning after its end is true whatever the latest release is.
     *
     * @return list<array{text: string, state: string}>
     */
    public function buildForUnknownRelease(InstalledVersionStatus $status): array
    {
        $badges = [['text' => $this->texts->releaseUnknownText(), 'state' => self::STATE_WARNING]];
        if ($status->supportState() === SupportState::Ended) {
            $badges[] = $this->endedSupportBadge($status);
        }
        return $badges;
    }

    /**
     * @return array{text: string, state: string, tooltip?: string}|null
     */
    private function releaseBadge(InstalledVersionStatus $status): ?array
    {
        return match ($status->releaseState()) {
            ReleaseState::Unverified => $this->unverifiedBadge($status),
            ReleaseState::UpToDate => $this->upToDateBadge($status),
            ReleaseState::Outdated => $this->outdatedBadge($status, self::STATE_DANGER),
            ReleaseState::OutdatedWithoutSecurityFixes => $this->outdatedBadge($status, self::STATE_WARNING),
            ReleaseState::Unknown, ReleaseState::UpToDateWithoutSupport => null,
        };
    }

    /**
     * @return array{text: string, state: string, tooltip?: string}
     */
    private function unverifiedBadge(InstalledVersionStatus $status): array
    {
        $badge = ['text' => $this->texts->unknownText($status), 'state' => self::STATE_WARNING];
        return $status->isUpToDate() === false ? $badge + ['tooltip' => $this->texts->outdatedText($status)] : $badge;
    }

    /**
     * The time is only in the tooltip, as there is little space in the header.
     *
     * @return array{text: string, state: string, tooltip?: string}
     */
    private function upToDateBadge(InstalledVersionStatus $status): array
    {
        $badge = ['text' => $this->texts->upToDateText(), 'state' => self::STATE_SUCCESS];
        $tooltip = $this->texts->lastFetchText($status);
        return $tooltip === null ? $badge : $badge + ['tooltip' => $tooltip];
    }

    /**
     * The tooltip explains the color. The time shows that a newer release can be missing, e.g. if the command no longer
     * runs.
     *
     * @return array{text: string, state: string, tooltip: string}
     */
    private function outdatedBadge(InstalledVersionStatus $status, string $state): array
    {
        $tooltip = rtrim($this->texts->securityFixesText($status) . "\n" . $this->texts->lastFetchText($status));
        return ['text' => $this->texts->outdatedText($status), 'state' => $state, 'tooltip' => $tooltip];
    }

    /**
     * @return array{text: string, state: string}|null
     */
    private function supportBadge(InstalledVersionStatus $status): ?array
    {
        return match ($status->supportState()) {
            SupportState::Elts => $this->settings->showRemainingDays
                ? ['text' => $this->texts->eltsText($status), 'state' => self::STATE_INFO]
                : null,
            SupportState::Ended => $this->endedSupportBadge($status),
            SupportState::Active => $this->remainingDaysBadge($status),
            SupportState::Unknown => null,
        };
    }

    /**
     * @return array{text: string, state: string}
     */
    private function endedSupportBadge(InstalledVersionStatus $status): array
    {
        return ['text' => $this->texts->noSecuritySupportText($status), 'state' => self::STATE_DANGER];
    }

    /**
     * @return array{text: string, state: string}|null
     */
    private function remainingDaysBadge(InstalledVersionStatus $status): ?array
    {
        if (!$this->settings->showRemainingDays || $status->remainingDays === null) {
            return null;
        }
        $state = $this->settings->isBelowWarningThreshold($status->remainingDays) ? self::STATE_WARNING : self::STATE_SUCCESS;
        return ['text' => $this->texts->remainingDaysText($status->remainingDays), 'state' => $state];
    }
}
