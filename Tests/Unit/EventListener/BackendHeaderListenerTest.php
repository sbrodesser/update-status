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
use Sbrodesser\UpdateStatus\Configuration\BackendDisplay;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\EventListener\BackendHeaderListener;
use Sbrodesser\UpdateStatus\Service\BackendBadgeBuilder;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\CMS\Backend\Controller\Event\AfterBackendPageRenderEvent;
use TYPO3\CMS\Core\Authentication\BackendUserAuthentication;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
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

    private bool $isAwaitingFirstUpdate = false;

    protected function setUp(): void
    {
        parent::setUp();
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $this->status = new InstalledVersionStatus('14.3.12', '14', $release, null, null, releasesFetchedAt: new \DateTimeImmutable('2026-12-24 14:00:00'));
    }

    /**
     * @return iterable<string, array{BackendDisplay, int}>
     */
    public static function backendDisplayDataProvider(): iterable
    {
        yield 'header' => [BackendDisplay::Header, 1];
        yield 'both' => [BackendDisplay::Both, 1];
        yield 'dropdown' => [BackendDisplay::Dropdown, 0];
        yield 'none' => [BackendDisplay::None, 0];
    }

    #[Test]
    #[DataProvider('backendDisplayDataProvider')]
    public function badgeModuleIsAddedDependingOnBackendDisplay(BackendDisplay $backendDisplay, int $expectedInstructions): void
    {
        $this->createSubject(new ExtensionSettings(backendDisplay: $backendDisplay), true)->__invoke($this->createEvent());

        self::assertCount($expectedInstructions, $this->instructions);
    }

    #[Test]
    public function badgeModuleGetsBadges(): void
    {
        $this->createSubject(new ExtensionSettings(), true)->__invoke($this->createEvent());

        $instruction = $this->instructions[0]->jsonSerialize();
        self::assertSame('@sbrodesser/update-status/header-badge.js', $instruction['name'] ?? null);
        $items = $instruction['items'] ?? null;
        self::assertIsArray($items);
        self::assertIsArray($items[0] ?? null);
        self::assertSame([['badges' => [['text' => 'status.upToDate', 'state' => 'success', 'tooltip' => 'status.lastFetch']]]], $items[0]['args'] ?? null);
    }

    #[Test]
    public function headerIsHiddenForEditorsByDefault(): void
    {
        $this->createSubject(new ExtensionSettings(), false)->__invoke($this->createEvent());

        self::assertSame([], $this->instructions);
    }

    #[Test]
    public function headerIsUnchangedWithoutStatus(): void
    {
        $this->status = null;

        $this->createSubject(new ExtensionSettings(), true)->__invoke($this->createEvent());

        self::assertSame([], $this->instructions);
    }

    /**
     * @return iterable<string, array{bool, BackendDisplay, int, list<array{text: string, state: string}>}>
     */
    public static function unknownLatestReleaseDataProvider(): iterable
    {
        $badges = [['text' => 'status.releaseUnknown', 'state' => 'warning']];
        yield 'admin' => [true, BackendDisplay::Header, 900, $badges];
        yield 'admin, header and dropdown' => [true, BackendDisplay::Both, 900, $badges];
        yield 'admin, dropdown only' => [true, BackendDisplay::Dropdown, 900, []];
        yield 'editor, header for all users' => [false, BackendDisplay::Header, 900, []];
        $badges[] = ['text' => 'status.noSecuritySupport', 'state' => 'danger'];
        yield 'admin, support ended' => [true, BackendDisplay::Header, -1, $badges];
        yield 'editor, support ended' => [false, BackendDisplay::Header, -1, []];
    }

    /**
     * The support period alone would be misleading, so only administrators get a warning that the latest release is
     * unknown, e.g. because fetching it times out. The warning after the end of support is true in any case.
     *
     * @param list<array{text: string, state: string}> $expectedBadges
     */
    #[Test]
    #[DataProvider('unknownLatestReleaseDataProvider')]
    public function adminsAreWarnedWithoutKnownLatestRelease(bool $isAdmin, BackendDisplay $backendDisplay, int $remainingDays, array $expectedBadges): void
    {
        $this->status = new InstalledVersionStatus('14.3.12', '14', null, null, $remainingDays);
        $settings = new ExtensionSettings(backendDisplay: $backendDisplay, headerForAllUsers: true);

        $this->createSubject($settings, $isAdmin)->__invoke($this->createEvent());

        $this->assertBadges($expectedBadges);
    }

    /**
     * @return iterable<string, array{bool, bool, BackendDisplay, list<array{text: string, state: string}>}>
     */
    public static function missingDataDataProvider(): iterable
    {
        $badges = [['text' => 'status.noData', 'state' => 'warning']];
        yield 'admin' => [true, true, BackendDisplay::Header, $badges];
        yield 'admin, header and dropdown' => [true, true, BackendDisplay::Both, $badges];
        yield 'admin, dropdown only' => [true, true, BackendDisplay::Dropdown, []];
        yield 'admin, development version' => [true, false, BackendDisplay::Header, []];
        yield 'editor, header for all users' => [false, true, BackendDisplay::Header, []];
    }

    /**
     * @param list<array{text: string, state: string}> $expectedBadges
     */
    #[Test]
    #[DataProvider('missingDataDataProvider')]
    public function adminsAreToldToScheduleTheUpdateAsLongAsNoDataIsStored(
        bool $isAdmin,
        bool $isAwaitingFirstUpdate,
        BackendDisplay $backendDisplay,
        array $expectedBadges,
    ): void {
        $this->status = null;
        $this->isAwaitingFirstUpdate = $isAwaitingFirstUpdate;
        $settings = new ExtensionSettings(backendDisplay: $backendDisplay, headerForAllUsers: true);

        $this->createSubject($settings, $isAdmin)->__invoke($this->createEvent());

        $this->assertBadges($expectedBadges);
    }

    /**
     * @param list<array{text: string, state: string}> $expectedBadges
     */
    private function assertBadges(array $expectedBadges): void
    {
        if ($expectedBadges === []) {
            self::assertSame([], $this->instructions);
            return;
        }
        self::assertCount(1, $this->instructions);
        $items = $this->instructions[0]->jsonSerialize()['items'] ?? null;
        self::assertIsArray($items);
        self::assertIsArray($items[0] ?? null);
        self::assertSame([['badges' => $expectedBadges]], $items[0]['args'] ?? null);
    }

    private function createEvent(): AfterBackendPageRenderEvent
    {
        return new AfterBackendPageRenderEvent('', self::createStub(ViewInterface::class));
    }

    private function createSubject(ExtensionSettings $settings, bool $isAdmin): BackendHeaderListener
    {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('format')->willReturnArgument(0);
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($this->status);
        $statusProvider->method('isAwaitingFirstUpdate')->willReturn($this->isAwaitingFirstUpdate);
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
            $statusProvider,
            new BackendBadgeBuilder($settings, new StatusTexts($settings, $labelService)),
            $context,
            $pageRenderer,
        );
    }
}
