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
use Sbrodesser\UpdateStatus\Domain\Dto\ReleaseState;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use TYPO3\CMS\Backend\Controller\Event\AfterBackendPageRenderEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\Exception\AspectNotFoundException;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\PageRenderer;

/**
 * BeforeBackendPageRenderEvent only exists in TYPO3 v14. AfterBackendPageRenderEvent is dispatched in v13 and v14
 * before the PageRenderer renders the response, so JavaScript modules can still be added there.
 *
 * @internal
 */
final readonly class BackendHeaderListener
{
    public function __construct(
        private ExtensionSettings $settings,
        private StatusProvider $statusProvider,
        private BackendBadgeBuilder $badgeBuilder,
        private Context $context,
        private PageRenderer $pageRenderer,
    ) {}

    /**
     * @throws AspectNotFoundException
     */
    #[AsEventListener('update-status/backend-header')]
    public function __invoke(AfterBackendPageRenderEvent $event): void
    {
        $isAdmin = $this->context->getPropertyFromAspect('backend.user', 'isAdmin', false) === true;
        if ((!$isAdmin && !$this->settings->headerForAllUsers) || !$this->settings->showInHeader()) {
            return;
        }
        $status = $this->statusProvider->getInstalledVersionStatus();
        if ($status instanceof InstalledVersionStatus && $status->releaseState() !== ReleaseState::Unknown) {
            $badges = $this->badgeBuilder->build($status);
        } elseif ($status instanceof InstalledVersionStatus) {
            $badges = $isAdmin ? $this->badgeBuilder->buildForUnknownRelease($status) : [];
        } elseif ($isAdmin && $this->statusProvider->isAwaitingFirstUpdate()) {
            $badges = $this->badgeBuilder->buildForMissingData();
        } else {
            return;
        }
        if ($badges === []) {
            return;
        }
        $instruction = JavaScriptModuleInstruction::create('@sbrodesser/update-status/header-badge.js')
            ->invoke(null, ['badges' => $badges]);
        $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction($instruction);
    }
}
