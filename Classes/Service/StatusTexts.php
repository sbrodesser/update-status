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

/**
 * The status texts of the header badges, the system information dropdown and the reports module. Texts configured in
 * the extension configuration replace the labels.
 *
 * @internal
 */
readonly class StatusTexts
{
    public function __construct(
        private ExtensionSettings $settings,
        private LabelService $labelService,
    ) {}

    public function noDataText(): string
    {
        return $this->labelService->format('status.noData');
    }

    public function releaseUnknownText(): string
    {
        return $this->labelService->format('status.releaseUnknown');
    }

    /**
     * Always with date and time: a release may have been published since the last request, and the backend header is
     * only rendered when the backend is loaded, so "today" would be wrong in a tab that stays open overnight.
     */
    public function upToDateText(InstalledVersionStatus $status): string
    {
        $text = $this->labelService->format('status.upToDate', $this->settings->upToDateText);
        if (!$status->releasesFetchedAt instanceof \DateTimeImmutable) {
            return $text;
        }
        return $text . ' ' . $this->labelService->format('status.asOf', argument: $this->labelService->formatDateTime($status->releasesFetchedAt));
    }

    public function outdatedText(InstalledVersionStatus $status): string
    {
        return $this->labelService->format('status.outdated', $this->settings->outdatedText, $status->latestRelease->version ?? '');
    }

    public function remainingDaysText(int $remainingDays): string
    {
        return $this->labelService->format('status.remainingDays', $this->settings->remainingDaysText, $remainingDays);
    }

    public function eltsText(InstalledVersionStatus $status): string
    {
        $eltsEnd = $status->eltsEnd instanceof \DateTimeImmutable ? $this->labelService->formatDate($status->eltsEnd) : '';
        return $this->labelService->format('status.eltsAvailable', $this->settings->eltsText, $eltsEnd);
    }

    public function unknownText(InstalledVersionStatus $status): string
    {
        $lastCheck = $status->outdatedCheckAt instanceof \DateTimeImmutable ? $this->labelService->formatDate($status->outdatedCheckAt) : '';
        return $this->labelService->format('status.unknown', argument: $lastCheck);
    }

    public function noSecuritySupportText(InstalledVersionStatus $status): string
    {
        return $this->labelService->format('status.noSecuritySupport', $this->settings->warningText, $status->majorVersionKey);
    }
}
