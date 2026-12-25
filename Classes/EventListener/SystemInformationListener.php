<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\EventListener;

use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Domain\Dto\ReleaseState;
use Sbrodesser\UpdateStatus\Domain\Dto\SupportState;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\CMS\Backend\Backend\Event\SystemInformationToolbarCollectorEvent;
use TYPO3\CMS\Backend\Backend\ToolbarItems\SystemInformationToolbarItem;
use TYPO3\CMS\Backend\Toolbar\InformationStatus;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;

/**
 * @internal
 */
final readonly class SystemInformationListener
{
    private const TYPO3_VERSION_TITLE = 'LLL:EXT:backend/Resources/Private/Language/locallang_toolbar.xlf:toolbarItems.sysinfo.typo3-version';

    public function __construct(
        private ExtensionSettings $settings,
        private StatusProvider $statusProvider,
        private StatusTexts $texts,
        private LabelService $labelService,
    ) {}

    /**
     * @throws AspectNotFoundException
     */
    #[AsEventListener('update-status/system-information')]
    public function __invoke(SystemInformationToolbarCollectorEvent $event): void
    {
        if (!$this->settings->showInDropdown()) {
            return;
        }
        $toolbarItem = $event->getToolbarItem();
        $status = $this->statusProvider->getInstalledVersionStatus();
        if (!$status instanceof InstalledVersionStatus) {
            if ($this->statusProvider->isAwaitingFirstUpdate()) {
                $toolbarItem->addSystemMessage(htmlspecialchars($this->texts->noDataText()), InformationStatus::WARNING);
            }
            return;
        }
        $numberOfEntries = count($this->getEntries($toolbarItem));

        $this->addLatestReleaseEntry($toolbarItem, $status);
        $this->addSupportEntry($toolbarItem, $status);

        $this->moveNewEntriesBehindTypo3Version($toolbarItem, $numberOfEntries);
    }

    private function addLatestReleaseEntry(SystemInformationToolbarItem $toolbarItem, InstalledVersionStatus $status): void
    {
        if (!$status->latestRelease instanceof Release) {
            $toolbarItem->addSystemMessage(htmlspecialchars($this->texts->releaseUnknownText()), InformationStatus::WARNING);
            return;
        }
        [$text, $icon, $informationStatus] = match ($status->releaseState()) {
            ReleaseState::Unverified => [$this->texts->unknownText($status), 'actions-exclamation-circle', InformationStatus::WARNING],
            ReleaseState::UpToDate => [$this->texts->upToDateText(), 'actions-check-circle', InformationStatus::OK],
            ReleaseState::Outdated => [null, 'actions-exclamation-circle', InformationStatus::ERROR],
            ReleaseState::OutdatedWithoutSecurityFixes => [null, 'actions-exclamation-circle', InformationStatus::WARNING],
            default => [null, 'actions-info-circle', InformationStatus::NOTICE],
        };
        $value = $status->latestRelease->version . ($text !== null ? ' – ' . $text : '');
        $toolbarItem->addSystemInformation($this->labelService->labelReference('dropdown.latestRelease'), $value, $icon, $informationStatus);
        if (in_array($status->releaseState(), [ReleaseState::UpToDate, ReleaseState::Outdated, ReleaseState::OutdatedWithoutSecurityFixes], true)) {
            $this->addLastFetchEntry($toolbarItem, $status);
        }
        // Without any message, the core states that the system is fully operational
        $messageLines = match ($status->releaseState()) {
            ReleaseState::Unverified => $status->isUpToDate() === false
                ? [$this->texts->unknownText($status), $this->texts->outdatedText($status)]
                : [$this->texts->unknownText($status)],
            ReleaseState::Outdated, ReleaseState::OutdatedWithoutSecurityFixes => [
                $this->texts->outdatedText($status),
                $this->texts->securityFixesText($status),
            ],
            default => [],
        };
        if ($messageLines !== []) {
            $toolbarItem->addSystemMessage(implode('<br>', array_map(htmlspecialchars(...), $messageLines)), $informationStatus);
        }
    }

    /**
     * A release may have been published since the last request, so the status is only true as of this time.
     */
    private function addLastFetchEntry(SystemInformationToolbarItem $toolbarItem, InstalledVersionStatus $status): void
    {
        $lastFetch = $this->texts->lastFetchTimeText($status);
        if ($lastFetch !== null) {
            $toolbarItem->addSystemInformation($this->labelService->labelReference('dropdown.lastFetch'), $lastFetch, 'actions-clock', InformationStatus::NOTICE);
        }
    }

    private function addSupportEntry(SystemInformationToolbarItem $toolbarItem, InstalledVersionStatus $status): void
    {
        $supportState = $status->supportState();
        if ($supportState === SupportState::Ended) {
            $toolbarItem->addSystemMessage(htmlspecialchars($this->texts->noSecuritySupportText($status)), InformationStatus::ERROR);
            return;
        }
        // The support period alone would suggest that everything is fine
        if (!$this->settings->showRemainingDays || $status->releaseState() === ReleaseState::Unknown) {
            return;
        }
        $title = $this->labelService->labelReference('dropdown.securitySupport');
        if ($supportState === SupportState::Elts) {
            $toolbarItem->addSystemInformation($title, $this->texts->eltsText($status), 'actions-calendar', InformationStatus::INFO);
        } elseif ($supportState === SupportState::Active && $status->remainingDays !== null) {
            $informationStatus = $this->settings->isBelowWarningThreshold($status->remainingDays)
                ? InformationStatus::WARNING
                : InformationStatus::NOTICE;
            $toolbarItem->addSystemInformation($title, $this->texts->remainingDaysText($status->remainingDays), 'actions-calendar', $informationStatus);
        }
    }

    /**
     * The core only appends entries, so they are moved directly behind the TYPO3 version.
     * The list is internal to the toolbar item; if its structure changes, the entries stay at the end.
     */
    private function moveNewEntriesBehindTypo3Version(SystemInformationToolbarItem $toolbarItem, int $numberOfExistingEntries): void
    {
        $entries = $this->getEntries($toolbarItem);
        $existingEntries = array_slice($entries, 0, $numberOfExistingEntries);
        $newEntries = array_slice($entries, $numberOfExistingEntries);
        // Not array_column(), as it would skip entries without title and thus shift the positions
        $titles = array_map(static fn(mixed $entry): mixed => is_array($entry) ? $entry['title'] ?? null : null, $existingEntries);
        $typo3VersionPosition = array_search(self::TYPO3_VERSION_TITLE, $titles, true);
        if ($typo3VersionPosition === false || $newEntries === []) {
            return;
        }
        array_splice($existingEntries, $typo3VersionPosition + 1, 0, $newEntries);
        $this->getEntriesProperty()?->setValue($toolbarItem, $existingEntries);
    }

    /**
     * @return list<mixed>
     */
    private function getEntries(SystemInformationToolbarItem $toolbarItem): array
    {
        $entries = $this->getEntriesProperty()?->getValue($toolbarItem);
        return is_array($entries) ? array_values($entries) : [];
    }

    private function getEntriesProperty(): ?\ReflectionProperty
    {
        return property_exists(SystemInformationToolbarItem::class, 'systemInformation')
            ? new \ReflectionProperty(SystemInformationToolbarItem::class, 'systemInformation')
            : null;
    }
}
