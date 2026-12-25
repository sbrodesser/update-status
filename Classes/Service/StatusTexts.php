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

    public function upToDateText(): string
    {
        return $this->labelService->format('status.upToDate', $this->settings->upToDateText);
    }

    public function lastFetchText(InstalledVersionStatus $status): ?string
    {
        return $this->formatLastFetch('status.lastFetch', $status);
    }

    public function lastFetchTimeText(InstalledVersionStatus $status): ?string
    {
        return $this->formatLastFetch('status.lastFetchTime', $status);
    }

    public function outdatedText(InstalledVersionStatus $status): string
    {
        return $this->labelService->format('status.outdated', $this->settings->outdatedText, $status->latestRelease->version ?? '');
    }

    /**
     * Of all releases since the installed one: the latest release can be a regular one, although an earlier one that is
     * missing as well contains security fixes. The absence of security fixes is not stated, as it depends on the type that
     * get.typo3.org lists for each release.
     */
    public function securityFixesText(InstalledVersionStatus $status): string
    {
        return $this->labelService->format(match (true) {
            $status->isMissingSecurityFixes === true => 'status.withSecurityFixes',
            $status->isMissingSecurityFixes === null => 'status.securityFixesUnknown',
            default => 'status.withBugFixes',
        });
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

    /**
     * Always with the date: the backend header is only rendered when the backend is loaded, so "today" would be wrong
     * in a tab that stays open overnight.
     */
    private function formatLastFetch(string $key, InstalledVersionStatus $status): ?string
    {
        if (!$status->releasesFetchedAt instanceof \DateTimeImmutable) {
            return null;
        }
        return strtr($this->labelService->format($key), [
            '%1$s' => $this->labelService->formatDate($status->releasesFetchedAt),
            '%2$s' => $this->labelService->formatTime($status->releasesFetchedAt),
        ]);
    }
}
