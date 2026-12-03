<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ExtensionSettingsTest extends UnitTestCase
{
    #[Test]
    public function emptyConfigurationUsesDefaults(): void
    {
        self::assertEquals(new ExtensionSettings(), ExtensionSettings::fromArray([]));
        self::assertFalse(ExtensionSettings::fromArray([])->fetchSupportedVersions);
    }

    #[Test]
    public function settingsOfTheExtensionAreRead(): void
    {
        $extensionConfiguration = $this->createMock(ExtensionConfiguration::class);
        $extensionConfiguration->expects($this->once())->method('get')->with('update_status')->willReturn(['backendDisplay' => 'both']);

        $settings = ExtensionSettings::fromExtensionConfiguration($extensionConfiguration);

        self::assertSame(ExtensionSettings::DISPLAY_BOTH, $settings->backendDisplay);
    }

    #[Test]
    public function missingExtensionConfigurationUsesDefaults(): void
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willThrowException(new ExtensionConfigurationExtensionNotConfiguredException('Not configured', 1));

        self::assertEquals(new ExtensionSettings(), ExtensionSettings::fromExtensionConfiguration($extensionConfiguration));
    }

    #[Test]
    public function valuesFromExtensionConfigurationAreCast(): void
    {
        $settings = ExtensionSettings::fromArray([
            'apiBaseUrl' => 'https://example.org/api',
            'latestReleaseEndpoint' => '/major/{major}/release/latest/security',
            'httpTimeout' => '10',
            'lazyRefresh' => '0',
            'fetchSupportedVersions' => '1',
            'backendDisplay' => 'dropdown',
            'warningThresholdDays' => '0',
            'warningText' => ' Bitte upgraden ',
        ]);

        self::assertSame('https://example.org/api/', $settings->apiBaseUrl);
        self::assertSame('major/{major}/release/latest/security', $settings->latestReleaseEndpoint);
        self::assertSame(10, $settings->httpTimeout);
        self::assertFalse($settings->lazyRefresh);
        self::assertTrue($settings->fetchSupportedVersions);
        self::assertSame(ExtensionSettings::DISPLAY_DROPDOWN, $settings->backendDisplay);
        self::assertSame(0, $settings->warningThresholdDays);
        self::assertSame('Bitte upgraden', $settings->warningText);
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function backendDisplayDataProvider(): iterable
    {
        yield 'header' => ['header', true, false];
        yield 'dropdown' => ['dropdown', false, true];
        yield 'both' => ['both', true, true];
        yield 'none' => ['none', false, false];
    }

    #[Test]
    #[DataProvider('backendDisplayDataProvider')]
    public function backendDisplayDefinesPlacesOfOutput(string $backendDisplay, bool $header, bool $dropdown): void
    {
        $settings = ExtensionSettings::fromArray(['backendDisplay' => $backendDisplay]);

        self::assertSame($header, $settings->showInHeader());
        self::assertSame($dropdown, $settings->showInDropdown());
    }

    #[Test]
    public function invalidValuesFallBackToDefaults(): void
    {
        $settings = ExtensionSettings::fromArray([
            'httpTimeout' => '0',
            'releaseRefreshInterval' => 'daily',
            'backendDisplay' => 'sidebar',
        ]);

        self::assertSame(3, $settings->httpTimeout);
        self::assertSame(86400, $settings->releaseRefreshInterval);
        self::assertSame(ExtensionSettings::DISPLAY_HEADER, $settings->backendDisplay);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function insecureBaseUrlDataProvider(): iterable
    {
        yield 'unencrypted' => ['http://api.example.org/'];
        yield 'user and password' => ['https://user:secret@api.example.org/'];
        yield 'user only' => ['https://token@api.example.org/'];
        yield 'other scheme' => ['file:///etc/passwd'];
        yield 'without scheme' => ['api.example.org'];
        yield 'invalid' => ['https://'];
    }

    #[Test]
    #[DataProvider('insecureBaseUrlDataProvider')]
    public function insecureBaseUrlFallsBackToDefault(string $apiBaseUrl): void
    {
        self::assertSame('https://get.typo3.org/api/v1/', ExtensionSettings::fromArray(['apiBaseUrl' => $apiBaseUrl])->apiBaseUrl);
    }

    /**
     * @return iterable<string, array{mixed, bool}>
     */
    public static function booleanDataProvider(): iterable
    {
        yield 'string 0' => ['0', false];
        yield 'string false' => ['false', false];
        yield 'boolean false' => [false, false];
        yield 'string 1' => ['1', true];
        yield 'boolean true' => [true, true];
        yield 'empty uses default' => ['', true];
        yield 'invalid uses default' => ['maybe', true];
    }

    #[Test]
    #[DataProvider('booleanDataProvider')]
    public function booleansAreRead(mixed $value, bool $expected): void
    {
        self::assertSame($expected, ExtensionSettings::fromArray(['lazyRefresh' => $value])->lazyRefresh);
    }

    #[Test]
    public function timeoutAndIntervalsAreLimited(): void
    {
        $settings = ExtensionSettings::fromArray([
            'httpTimeout' => '600',
            'releaseRefreshInterval' => '1',
            'majorRefreshInterval' => '1',
            'retryInterval' => '1',
        ]);

        self::assertSame(30, $settings->httpTimeout);
        self::assertSame(60, $settings->releaseRefreshInterval);
        self::assertSame(60, $settings->majorRefreshInterval);
        self::assertSame(60, $settings->retryInterval);
    }
}
