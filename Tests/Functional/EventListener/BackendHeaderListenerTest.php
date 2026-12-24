<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Functional\EventListener;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Backend\Controller\BackendController;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class BackendHeaderListenerTest extends FunctionalTestCase
{
    private const ADMIN = 1;
    private const EDITOR = 2;
    private const BADGE_TEXT = 'badge-of-update-status';

    protected array $testExtensionsToLoad = [
        'sbrodesser/update-status',
    ];

    /**
     * @return iterable<string, array{int, string, array<string, string>, bool}>
     */
    public static function visibilityDataProvider(): iterable
    {
        yield 'admin, default' => [self::ADMIN, 'header', [], true];
        yield 'editor, default' => [self::EDITOR, 'header', [], false];
        yield 'editor, header and dropdown' => [self::EDITOR, 'both', [], false];
        yield 'editor, explicitly allowed' => [self::EDITOR, 'header', ['headerForAllUsers' => '1'], true];
    }

    /**
     * @param array<string, string> $configuration
     */
    #[Test]
    #[DataProvider('visibilityDataProvider')]
    public function badgesInTheBackendAreOnlyVisibleToAllowedUsers(int $userUid, string $backendDisplay, array $configuration, bool $expected): void
    {
        $configuration += ['backendDisplay' => $backendDisplay, 'upToDateText' => self::BADGE_TEXT];
        $this->get(ExtensionConfiguration::class)->set('update_status', $configuration);
        $this->storeCurrentVersionAsLatestRelease();

        self::assertSame($expected, str_contains($this->renderBackend($userUid), self::BADGE_TEXT));
    }

    #[Test]
    public function upToDateHasATooltipWithTheTimeOfTheLastFetch(): void
    {
        $this->get(ExtensionConfiguration::class)->set('update_status', ['backendDisplay' => 'header']);
        $this->storeCurrentVersionAsLatestRelease();

        $html = $this->renderBackend(self::ADMIN);

        self::assertMatchesRegularExpression('/Last successful check on [A-Z][a-z]{2} \d{1,2}, \d{4} at \d{1,2}:\d{2}/', $html);
        self::assertStringNotContainsString('(as of', $html);
    }

    /**
     * The badge texts are passed to the JavaScript module as data, which inserts them with textContent.
     */
    #[Test]
    public function configuredTextCannotBreakOutOfTheModuleData(): void
    {
        $text = '</script><img src=x onerror=alert(1)>';
        $this->get(ExtensionConfiguration::class)->set('update_status', ['backendDisplay' => 'header', 'upToDateText' => $text]);
        $this->storeCurrentVersionAsLatestRelease();

        $html = $this->renderBackend(self::ADMIN);

        self::assertStringContainsString('onerror=alert(1)', $html);
        self::assertStringNotContainsString('</script><img', $html);
        self::assertStringNotContainsString('<img src=x', $html);
    }

    #[Test]
    public function adminIsToldToScheduleTheUpdateAsLongAsNoDataIsStored(): void
    {
        $this->get(ExtensionConfiguration::class)->set('update_status', ['backendDisplay' => 'header']);

        self::assertStringContainsString('schedule the command update-status:update', $this->renderBackend(self::ADMIN));
    }

    #[Test]
    public function adminIsWarnedIfTheLatestReleaseIsUnknown(): void
    {
        $this->get(ExtensionConfiguration::class)->set('update_status', ['backendDisplay' => 'header']);
        $typo3Version = new Typo3Version();
        $this->get(StatusStorage::class)->setMajorVersions(
            [['version' => $typo3Version->getMajorVersion(), 'lts' => $typo3Version->getBranch(), 'maintained_until' => '2099-12-31T00:00:00+01:00']],
            time()
        );

        self::assertStringContainsString('Latest version unknown', $this->renderBackend(self::ADMIN));
    }

    private function storeCurrentVersionAsLatestRelease(): void
    {
        $typo3Version = new Typo3Version();
        $version = $typo3Version->getVersion();
        $release = ['version' => $version, 'date' => '2026-11-17T10:55:22+01:00'];
        $this->get(StatusStorage::class)->setLatestReleases([$typo3Version->getMajorVersion() => $release], $version, time());
    }

    private function renderBackend(int $userUid): string
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/be_users.csv');
        $backendUser = $this->setUpBackendUser($userUid);
        $this->get(Context::class)->setAspect('backend.user', new UserAspect($backendUser));
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);

        $request = new ServerRequest('https://example.org/typo3/main', 'GET', 'php://input', [], [
            'HTTP_HOST' => 'example.org',
            'HTTPS' => 'on',
            'REQUEST_URI' => '/typo3/main',
            'SCRIPT_NAME' => '/index.php',
        ]);
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request))
            ->withAttribute('route', new Route('/main', ['packageName' => 'typo3/cms-backend', '_identifier' => 'main']));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return (string)$this->get(BackendController::class)->mainAction($request)->getBody();
    }
}
