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
use Sbrodesser\UpdateStatus\Configuration\BackendDisplay;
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

        self::assertSame(BackendDisplay::Both, $settings->backendDisplay);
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
            'fetchSupportedVersions' => '1',
            'backendDisplay' => 'dropdown',
            'warningThresholdDays' => '0',
            'warningText' => ' Bitte upgraden ',
            'eltsText' => ' ELTS bis %s ',
        ]);

        self::assertSame('https://example.org/api/', $settings->apiBaseUrl);
        self::assertSame('major/{major}/release/latest/security', $settings->latestReleaseEndpoint);
        self::assertSame(10, $settings->httpTimeout);
        self::assertTrue($settings->fetchSupportedVersions);
        self::assertSame(BackendDisplay::Dropdown, $settings->backendDisplay);
        self::assertSame(0, $settings->warningThresholdDays);
        self::assertSame('Bitte upgraden', $settings->warningText);
        self::assertSame('ELTS bis %s', $settings->eltsText);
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

        self::assertSame(20, $settings->httpTimeout);
        self::assertSame(86400, $settings->releaseRefreshInterval);
        self::assertSame(BackendDisplay::Header, $settings->backendDisplay);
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
        yield 'line break' => ["https://api.example.org/v1\nforged log entry"];
        yield 'space' => ['https://api.example.org/v 1/'];
        yield 'query' => ['https://api.example.org/v1/?token=secret'];
        yield 'fragment' => ['https://api.example.org/v1/#x'];
        yield 'Unicode line separator' => ["https://api.example.org/v1\u{2028}forged log entry"];
        yield 'next line' => ["https://api.example.org/v1\u{85}forged log entry"];
        yield 'non-breaking space' => ["https://api.example.org/v\u{A0}1/"];
        yield 'bidirectional override' => ["https://api.example.org/\u{202E}1v/"];
        yield 'Unicode host' => ['https://äpi.example.org/v1/'];
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidEndpointDataProvider(): iterable
    {
        yield 'line break' => ['majorEndpoint', "major/\nforged log entry"];
        yield 'space' => ['majorEndpoint', 'major versions/'];
        yield 'absolute URL' => ['majorEndpoint', 'https://evil.example.org/major/'];
        yield 'parent directory' => ['majorEndpoint', '../../admin/'];
        yield 'parent directory inside' => ['latestReleaseEndpoint', 'major/{major}/../../../x'];
        yield 'query' => ['majorEndpoint', 'major/?debug=1'];
        yield 'HTML' => ['majorEndpoint', '<b>major</b>'];
        yield 'without placeholder' => ['latestReleaseEndpoint', 'major/14/release/latest'];
        yield 'unknown placeholder' => ['majorEndpoint', 'major/{version}/'];
        yield 'unknown placeholder besides {major}' => ['latestReleaseEndpoint', 'major/{major}/release/{type}'];
        yield 'single brace' => ['latestReleaseEndpoint', 'major/{major}/release/latest}'];
        yield 'nested braces' => ['latestReleaseEndpoint', 'major/{{major}}/release/latest'];
        yield 'security release without placeholder' => ['latestSecurityReleaseEndpoint', 'major/14/release/latest/security'];
        yield 'security release with parent directory' => ['latestSecurityReleaseEndpoint', 'major/{major}/../../x'];
    }

    #[Test]
    #[DataProvider('invalidEndpointDataProvider')]
    public function invalidEndpointFallsBackToDefault(string $key, string $endpoint): void
    {
        $defaults = new ExtensionSettings();
        $settings = ExtensionSettings::fromArray([$key => $endpoint]);

        self::assertSame(
            [$defaults->majorEndpoint, $defaults->latestReleaseEndpoint, $defaults->latestSecurityReleaseEndpoint],
            [$settings->majorEndpoint, $settings->latestReleaseEndpoint, $settings->latestSecurityReleaseEndpoint]
        );
        self::assertSame([$key], $settings->invalidSettings);
    }

    #[Test]
    public function latestSecurityReleaseEndpointIsRead(): void
    {
        self::assertSame('major/{major}/release/latest/security', (new ExtensionSettings())->latestSecurityReleaseEndpoint);
        self::assertSame(
            'mirror/{major}/security',
            ExtensionSettings::fromArray(['latestSecurityReleaseEndpoint' => '/mirror/{major}/security'])->latestSecurityReleaseEndpoint
        );
    }

    #[Test]
    public function invalidApiBaseUrlIsListedAsInvalidSetting(): void
    {
        self::assertSame(['apiBaseUrl'], ExtensionSettings::fromArray(['apiBaseUrl' => 'http://api.example.org/v1/'])->invalidSettings);
    }

    #[Test]
    public function validAndEmptySettingsAreNotListedAsInvalid(): void
    {
        $settings = ExtensionSettings::fromArray([
            'apiBaseUrl' => '',
            'majorEndpoint' => 'major/',
            'latestReleaseEndpoint' => 'major/{major}/release/latest/security',
        ]);

        self::assertSame([], $settings->invalidSettings);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function textDataProvider(): iterable
    {
        yield 'line break' => ["Update\r\nverfügbar: %s", 'Update verfügbar: %s'];
        yield 'tab and null byte' => ["Update\t%s\0", 'Update %s'];
        yield 'bidirectional override' => ["Update \u{202E}%s\u{202C} verfügbar", 'Update %s verfügbar'];
        yield 'bidirectional marks' => ["Update \u{200F}%s\u{200E} verfügbar\u{61C}", 'Update %s verfügbar'];
        yield 'HTML stays text' => ['<b>Update %s</b>', '<b>Update %s</b>'];
        yield '200 characters' => [str_repeat('ä', 200), str_repeat('ä', 200)];
        yield 'more than 200 characters' => [str_repeat('ä', 201), ''];
        yield 'invalid UTF-8' => ["Update \xC3\x28", ''];
    }

    #[Test]
    #[DataProvider('textDataProvider')]
    public function textsAreCleanedAndLimited(string $text, string $expected): void
    {
        $settings = ExtensionSettings::fromArray([
            'upToDateText' => $text,
            'outdatedText' => $text,
            'remainingDaysText' => $text,
            'warningText' => $text,
            'eltsText' => $text,
        ]);

        self::assertSame(
            array_fill(0, 5, $expected),
            [$settings->upToDateText, $settings->outdatedText, $settings->remainingDaysText, $settings->warningText, $settings->eltsText]
        );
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
        self::assertSame($expected, ExtensionSettings::fromArray(['showRemainingDays' => $value])->showRemainingDays);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function negativeNumberDataProvider(): iterable
    {
        yield 'integer' => ['-1'];
        yield 'fraction' => ['-0.5'];
        yield 'exponent' => ['-1e30'];
    }

    #[Test]
    #[DataProvider('negativeNumberDataProvider')]
    public function negativeNumbersFallBackToDefaults(string $number): void
    {
        $settings = ExtensionSettings::fromArray([
            'httpTimeout' => $number,
            'warningThresholdDays' => $number,
            'releaseRefreshInterval' => $number,
            'majorRefreshInterval' => $number,
            'retryInterval' => $number,
        ]);

        self::assertEquals(new ExtensionSettings(), $settings);
    }

    #[Test]
    public function httpTimeoutIsLimited(): void
    {
        self::assertSame(30, ExtensionSettings::fromArray(['httpTimeout' => '600'])->httpTimeout);
    }

    /**
     * @return iterable<string, array{string, string, string, int, int, int}>
     */
    public static function smallIntervalDataProvider(): iterable
    {
        yield 'one second' => ['1', '1', '1', 3600, 86400, 300];
        yield 'just below the minimum' => ['3599', '86399', '299', 3600, 86400, 300];
        yield 'minimum' => ['3600', '86400', '300', 3600, 86400, 300];
    }

    /**
     * Otherwise a scheduler task running every minute would request the API more than 1000 times a day.
     */
    #[Test]
    #[DataProvider('smallIntervalDataProvider')]
    public function intervalsHaveALowerLimit(
        string $releaseRefreshInterval,
        string $majorRefreshInterval,
        string $retryInterval,
        int $expectedReleaseRefreshInterval,
        int $expectedMajorRefreshInterval,
        int $expectedRetryInterval,
    ): void {
        $settings = ExtensionSettings::fromArray([
            'releaseRefreshInterval' => $releaseRefreshInterval,
            'majorRefreshInterval' => $majorRefreshInterval,
            'retryInterval' => $retryInterval,
        ]);

        self::assertSame($expectedReleaseRefreshInterval, $settings->releaseRefreshInterval);
        self::assertSame($expectedMajorRefreshInterval, $settings->majorRefreshInterval);
        self::assertSame($expectedRetryInterval, $settings->retryInterval);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function hugeIntervalDataProvider(): iterable
    {
        yield 'typo' => ['8640000000'];
        yield 'largest integer' => [(string)PHP_INT_MAX];
        yield 'exponent' => ['1e30'];
    }

    /**
     * Otherwise the data would never be fetched again or marked as outdated.
     */
    #[Test]
    #[DataProvider('hugeIntervalDataProvider')]
    public function intervalsHaveAnUpperLimit(string $interval): void
    {
        $settings = ExtensionSettings::fromArray([
            'releaseRefreshInterval' => $interval,
            'majorRefreshInterval' => $interval,
            'retryInterval' => $interval,
        ]);

        self::assertSame(604800, $settings->releaseRefreshInterval);
        self::assertSame(2592000, $settings->majorRefreshInterval);
        self::assertSame(86400, $settings->retryInterval);
    }

    /**
     * @return iterable<string, array{int, int, bool}>
     */
    public static function warningThresholdDataProvider(): iterable
    {
        yield 'above threshold' => [90, 91, false];
        yield 'threshold' => [90, 90, true];
        yield 'last day' => [90, 0, true];
        yield 'threshold 0, day before the last day' => [0, 1, false];
        yield 'threshold 0, last day' => [0, 0, true];
    }

    #[Test]
    #[DataProvider('warningThresholdDataProvider')]
    public function remainingDaysUpToThresholdAreBelowWarningThreshold(int $warningThresholdDays, int $remainingDays, bool $expected): void
    {
        $settings = new ExtensionSettings(warningThresholdDays: $warningThresholdDays);

        self::assertSame($expected, $settings->isBelowWarningThreshold($remainingDays));
    }
}
