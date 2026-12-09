<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Report;

use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Domain\Dto\ReleaseState;
use Sbrodesser\UpdateStatus\Domain\Dto\SupportState;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\CMS\Reports\Status;
use TYPO3\CMS\Reports\StatusProviderInterface;

/**
 * Only registered if EXT:reports is installed (Configuration/Services.php). Its scheduler task
 * "System Status Update" sends the warnings and errors by email. The email cuts values after 30 bytes, so the values
 * are short labels and the message contains the full text.
 *
 * @internal
 */
final readonly class UpdateStatusReport implements StatusProviderInterface
{
    public function __construct(
        private ExtensionSettings $settings,
        private StatusProvider $statusProvider,
        private StatusTexts $texts,
        private LabelService $labelService,
    ) {}

    /**
     * @return array<string, Status>
     * @throws AspectNotFoundException
     */
    public function getStatus(): array
    {
        $statuses = $this->versionStatuses();
        if ($this->settings->invalidSettings !== []) {
            $statuses['updateStatusSettings'] = $this->invalidSettingsStatus();
        }
        return $statuses;
    }

    public function getLabel(): string
    {
        return 'Update Status';
    }

    /**
     * @return array<string, Status>
     * @throws AspectNotFoundException
     */
    private function versionStatuses(): array
    {
        $status = $this->statusProvider->getInstalledVersionStatus();
        if (!$status instanceof InstalledVersionStatus) {
            return $this->statusProvider->isAwaitingFirstUpdate() ? ['updateStatusData' => $this->missingDataStatus()] : [];
        }
        $statuses = [];
        $releaseStatus = $this->releaseStatus($status);
        if ($releaseStatus instanceof Status) {
            $statuses['updateStatusRelease'] = $releaseStatus;
        }
        $supportStatus = $this->supportStatus($status);
        if ($supportStatus instanceof Status) {
            $statuses['updateStatusSupport'] = $supportStatus;
        }
        return $statuses;
    }

    private function invalidSettingsStatus(): Status
    {
        $value = $this->labelService->format('report.invalidSettings.value');
        $message = $this->labelService->format('report.invalidSettings.message', argument: implode(', ', $this->settings->invalidSettings));
        return new Status(
            $this->labelService->format('report.invalidSettings.title'),
            $value,
            $this->message($value, $message),
            ContextualFeedbackSeverity::WARNING,
        );
    }

    private function missingDataStatus(): Status
    {
        return new Status(
            $this->labelService->format('dropdown.latestRelease'),
            $this->labelService->format('report.noData.value'),
            $this->message('', $this->texts->noDataText()),
            ContextualFeedbackSeverity::WARNING,
        );
    }

    private function releaseStatus(InstalledVersionStatus $status): ?Status
    {
        if (!$status->latestRelease instanceof Release) {
            return null;
        }
        $title = $this->labelService->format('dropdown.latestRelease');
        return match ($status->releaseState()) {
            ReleaseState::Unverified => $this->unverifiedReleaseStatus($title, $status),
            ReleaseState::UpToDate => $this->upToDateReleaseStatus($title),
            ReleaseState::Outdated => $this->outdatedReleaseStatus($title, $status, $status->latestRelease),
            ReleaseState::Unknown, ReleaseState::UpToDateWithoutSupport => null,
        };
    }

    private function unverifiedReleaseStatus(string $title, InstalledVersionStatus $status): Status
    {
        $lastCheck = $status->outdatedCheckAt instanceof \DateTimeImmutable ? $this->labelService->formatDate($status->outdatedCheckAt) : '';
        $value = $this->labelService->format('report.release.unknown', argument: $lastCheck);
        $message = $this->message(
            $value,
            $this->texts->unknownText($status),
            $this->labelService->format('report.outdatedData.message'),
        );
        return new Status($title, $value, $message, ContextualFeedbackSeverity::WARNING);
    }

    private function upToDateReleaseStatus(string $title): Status
    {
        $value = $this->labelService->format('status.upToDate');
        return new Status($title, $value, $this->message($value, $this->texts->upToDateText()), ContextualFeedbackSeverity::OK);
    }

    private function outdatedReleaseStatus(string $title, InstalledVersionStatus $status, Release $latestRelease): Status
    {
        $value = $this->labelService->format('status.outdated', argument: $latestRelease->version);
        $message = $this->message(
            $value,
            $this->texts->outdatedText($status),
            $this->labelService->format('report.installedVersion.message', argument: $status->installedVersion),
        );
        return new Status($title, $value, $message, ContextualFeedbackSeverity::WARNING);
    }

    private function supportStatus(InstalledVersionStatus $status): ?Status
    {
        $title = $this->labelService->format('dropdown.securitySupport');
        return match ($status->supportState()) {
            SupportState::Elts => $this->eltsSupportStatus($title, $status),
            SupportState::Ended => $this->endedSupportStatus($title, $status),
            SupportState::Active => $this->remainingDaysSupportStatus($title, (int)$status->remainingDays),
            SupportState::Unknown => null,
        };
    }

    private function eltsSupportStatus(string $title, InstalledVersionStatus $status): Status
    {
        $eltsEnd = $status->eltsEnd instanceof \DateTimeImmutable ? $this->labelService->formatDate($status->eltsEnd) : '';
        $value = $this->labelService->format('report.support.elts', argument: $eltsEnd);
        return new Status($title, $value, $this->message($value, $this->texts->eltsText($status)), ContextualFeedbackSeverity::INFO);
    }

    private function endedSupportStatus(string $title, InstalledVersionStatus $status): Status
    {
        $value = $this->labelService->format('report.support.ended');
        return new Status($title, $value, $this->message($value, $this->texts->noSecuritySupportText($status)), ContextualFeedbackSeverity::ERROR);
    }

    /**
     * Active support implies known remaining days.
     */
    private function remainingDaysSupportStatus(string $title, int $remainingDays): Status
    {
        $severity = $this->settings->isBelowWarningThreshold($remainingDays)
            ? ContextualFeedbackSeverity::WARNING
            : ContextualFeedbackSeverity::OK;
        $value = $this->labelService->format('report.support.remainingDays', argument: $remainingDays);
        return new Status($title, $value, $this->message($value, $this->texts->remainingDaysText($remainingDays)), $severity);
    }

    /**
     * The full text, unless the value already is, and further sentences. Escaped, as the reports module outputs the
     * message as HTML. The email contains it as plain text.
     */
    private function message(string $value, string $fullText, string ...$sentences): string
    {
        $parts = $fullText === $value ? $sentences : [$fullText, ...$sentences];
        return implode(' ', array_map(htmlspecialchars(...), $parts));
    }
}
