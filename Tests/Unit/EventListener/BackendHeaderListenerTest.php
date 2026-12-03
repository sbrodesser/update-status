<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\EventListener\BackendHeaderListener;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\UpdateService;
use TYPO3\CMS\Backend\Controller\Event\AfterBackendPageRenderEvent;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Locking\Exception\LockCreateException;
use TYPO3\CMS\Core\Page\JavaScriptModuleInstruction;
use TYPO3\CMS\Core\Page\JavaScriptRenderer;
use TYPO3\CMS\Core\Page\PageRenderer;
use TYPO3\CMS\Core\View\ViewInterface;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class BackendHeaderListenerTest extends UnitTestCase
{
    /**
     * @var list<JavaScriptModuleInstruction>
     */
    private array $instructions = [];

    private ?InstalledVersionStatus $status = null;

    protected function setUp(): void
    {
        parent::setUp();
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'), true, false);
        $this->status = new InstalledVersionStatus('14.3.12', '14', $release, null, false, null);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function backendDisplayDataProvider(): iterable
    {
        yield 'header' => ['header', 1];
        yield 'both' => ['both', 1];
        yield 'dropdown' => ['dropdown', 0];
        yield 'none' => ['none', 0];
    }

    #[Test]
    #[DataProvider('backendDisplayDataProvider')]
    public function badgeModuleIsAddedDependingOnBackendDisplay(string $backendDisplay, int $expectedInstructions): void
    {
        $this->createSubject(new ExtensionSettings(lazyRefresh: false, backendDisplay: $backendDisplay), true)->__invoke($this->createEvent());

        self::assertCount($expectedInstructions, $this->instructions);
    }

    #[Test]
    public function badgeModuleGetsBadges(): void
    {
        $this->createSubject(new ExtensionSettings(lazyRefresh: false), true)->__invoke($this->createEvent());

        $instruction = $this->instructions[0]->jsonSerialize();
        self::assertSame('@sbrodesser/update-status/header-badge.js', $instruction['name'] ?? null);
        $items = $instruction['items'] ?? null;
        self::assertIsArray($items);
        self::assertIsArray($items[0] ?? null);
        self::assertSame([['badges' => [['text' => 'status.upToDate', 'state' => 'success']]]], $items[0]['args'] ?? null);
    }

    #[Test]
    public function headerIsHiddenForEditorsByDefault(): void
    {
        $this->createSubject(new ExtensionSettings(lazyRefresh: false), false)->__invoke($this->createEvent());

        self::assertSame([], $this->instructions);
    }

    /**
     * @return iterable<string, array{InstalledVersionStatus|null}>
     */
    public static function unknownStatusDataProvider(): iterable
    {
        yield 'no data' => [null];
        yield 'unknown latest release' => [new InstalledVersionStatus('14.3.12', '14', null, null, false, 900)];
    }

    #[Test]
    #[DataProvider('unknownStatusDataProvider')]
    public function headerIsUnchangedWithoutKnownLatestRelease(?InstalledVersionStatus $status): void
    {
        $this->status = $status;

        $this->createSubject(new ExtensionSettings(lazyRefresh: false), true)->__invoke($this->createEvent());

        self::assertSame([], $this->instructions);
    }

    /**
     * @return iterable<string, array{\Throwable, int}>
     */
    public static function updateErrorDataProvider(): iterable
    {
        yield 'API error, already logged by the service' => [new ApiException('timeout', 1), 0];
        yield 'lock error' => [new LockCreateException('No lock', 1), 1];
        yield 'database error' => [new \RuntimeException('Data too long', 1), 1];
        yield 'PHP error' => [new \TypeError('Wrong type', 1), 1];
    }

    #[Test]
    #[DataProvider('updateErrorDataProvider')]
    public function failedUpdateKeepsTheBackendUsable(\Throwable $error, int $expectedLogEntries): void
    {
        $updateService = self::createStub(UpdateService::class);
        $updateService->method('update')->willThrowException($error);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->exactly($expectedLogEntries))->method('error');

        $this->createSubject(new ExtensionSettings(), true, $updateService, $logger)->__invoke($this->createEvent());

        self::assertCount(1, $this->instructions);
    }

    private function createEvent(): AfterBackendPageRenderEvent
    {
        return new AfterBackendPageRenderEvent('', self::createStub(ViewInterface::class));
    }

    private function createSubject(
        ExtensionSettings $settings,
        bool $isAdmin,
        ?UpdateService $updateService = null,
        LoggerInterface $logger = new NullLogger(),
    ): BackendHeaderListener {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('format')->willReturnArgument(0);
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($this->status);
        $javaScriptRenderer = self::createStub(JavaScriptRenderer::class);
        $javaScriptRenderer->method('addJavaScriptModuleInstruction')->willReturnCallback(
            function (JavaScriptModuleInstruction $instruction): void {
                $this->instructions[] = $instruction;
            }
        );
        $pageRenderer = self::createStub(PageRenderer::class);
        $pageRenderer->method('getJavaScriptRenderer')->willReturn($javaScriptRenderer);
        $backendUser = new BackendUserAuthentication();
        $backendUser->user = ['uid' => 1, 'admin' => $isAdmin ? 1 : 0];
        $context = new Context();
        $context->setAspect('backend.user', new UserAspect($backendUser));

        return new BackendHeaderListener(
            $settings,
            $updateService ?? self::createStub(UpdateService::class),
            $statusProvider,
            new BackendBadgeBuilder($settings, $labelService),
            $context,
            $pageRenderer,
            $logger,
        );
    }
}
