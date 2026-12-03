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
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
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
        private BackendBadgeBuilder $badgeBuilder,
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
        $status = $this->statusProvider->getInstalledVersionStatus();
        if (!$status instanceof InstalledVersionStatus) {
            return;
        }
        $toolbarItem = $event->getToolbarItem();
        $numberOfEntries = count($this->getEntries($toolbarItem));

        if ($status->latestRelease instanceof Release) {
            $value = $status->latestRelease->version;
            $icon = 'actions-check-circle';
            $informationStatus = InformationStatus::OK;
            if ($status->isUpToDate() === true && $status->outdatedCheckAt instanceof \DateTimeImmutable) {
                $value .= ' – ' . $this->badgeBuilder->unknownText($status->outdatedCheckAt);
                $icon = 'actions-exclamation-circle';
                $informationStatus = InformationStatus::WARNING;
            } elseif ($status->isUpToDate() === true) {
                $value .= ' – ' . $this->labelService->format('status.upToDate', $this->settings->upToDateText);
            }
            $title = $this->labelService->labelReference('dropdown.latestRelease');
            $toolbarItem->addSystemInformation($title, $value, $icon, $informationStatus);
        }

        if ($status->remainingDays !== null && $status->remainingDays < 0) {
            $warningText = $this->badgeBuilder->warningText($status);
            $toolbarItem->addSystemMessage(htmlspecialchars($warningText), InformationStatus::ERROR);
        } elseif ($status->remainingDays !== null && $this->settings->showRemainingDays) {
            $title = $this->labelService->labelReference('dropdown.securitySupport');
            $value = $this->badgeBuilder->remainingDaysText($status);
            $informationStatus = $this->badgeBuilder->isBelowWarningThreshold($status->remainingDays)
                ? InformationStatus::WARNING
                : InformationStatus::NOTICE;
            $toolbarItem->addSystemInformation($title, $value, 'actions-calendar', $informationStatus);
        }

        $this->moveNewEntriesBehindTypo3Version($toolbarItem, $numberOfEntries);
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
        $isTypo3VersionEntry = static fn(mixed $entry): bool => is_array($entry) && ($entry['title'] ?? null) === self::TYPO3_VERSION_TITLE;
        $typo3VersionPosition = array_find_key($existingEntries, $isTypo3VersionEntry);
        if ($typo3VersionPosition === null || $newEntries === []) {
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
