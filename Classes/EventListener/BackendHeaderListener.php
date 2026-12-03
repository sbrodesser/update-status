<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\EventListener;

use Psr\Log\LoggerInterface;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\UpdateService;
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
        private UpdateService $updateService,
        private StatusProvider $statusProvider,
        private BackendBadgeBuilder $badgeBuilder,
        private Context $context,
        private PageRenderer $pageRenderer,
        private LoggerInterface $logger,
    ) {}

    /**
     * @throws AspectNotFoundException
     */
    #[AsEventListener('update-status/backend-header')]
    public function __invoke(AfterBackendPageRenderEvent $event): void
    {
        if ($this->settings->lazyRefresh) {
            try {
                $this->updateService->update();
            } catch (ApiException) {
                // Already logged; the stored data is shown until the next attempt
            } catch (\Throwable $exception) {
                // The backend must stay usable, whatever goes wrong
                $logContext = ['message' => $exception->getMessage(), 'exception' => $exception];
                $this->logger->error('Updating TYPO3 release data failed: {message}', $logContext);
            }
        }

        $isAdmin = $this->context->getPropertyFromAspect('backend.user', 'isAdmin', false) === true;
        if ((!$isAdmin && !$this->settings->headerForAllUsers) || !$this->settings->showInHeader()) {
            return;
        }
        $status = $this->statusProvider->getInstalledVersionStatus();
        if (!$status instanceof InstalledVersionStatus) {
            return;
        }
        $badges = $this->badgeBuilder->build($status);
        if ($badges === []) {
            return;
        }
        $instruction = JavaScriptModuleInstruction::create('@sbrodesser/update-status/header-badge.js')
            ->invoke(null, ['badges' => $badges]);
        $this->pageRenderer->getJavaScriptRenderer()->addJavaScriptModuleInstruction($instruction);
    }
}
