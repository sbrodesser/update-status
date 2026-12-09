<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Report;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Domain\Dto\InstalledVersionStatus;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Report\UpdateStatusReport;
use Sbrodesser\UpdateStatus\Service\LabelService;
use Sbrodesser\UpdateStatus\Service\StatusProvider;
use Sbrodesser\UpdateStatus\Service\StatusTexts;
use TYPO3\CMS\Core\Type\ContextualFeedbackSeverity;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class UpdateStatusReportTest extends UnitTestCase
{
    private const HTML = '<img src=x onerror=alert(1)>';
    private const ESCAPED_HTML = '&lt;img src=x onerror=alert(1)&gt;';

    #[Test]
    public function missingDataIsReportedAsWarning(): void
    {
        $statuses = $this->createSubject(null, true)->getStatus();

        self::assertSame(['updateStatusData'], array_keys($statuses));
        self::assertSame(ContextualFeedbackSeverity::WARNING, $statuses['updateStatusData']->getSeverity());
        self::assertSame('report.noData.value', $statuses['updateStatusData']->getValue());
        self::assertSame('status.noData', $statuses['updateStatusData']->getMessage());
    }

    #[Test]
    public function invalidSettingsAreReportedAsWarning(): void
    {
        $settings = ExtensionSettings::fromArray(['apiBaseUrl' => 'http://api.example.org/v1/', 'latestReleaseEndpoint' => 'major/{major2}/release/latest2']);

        $statuses = $this->createSubject(null, false, $settings)->getStatus();

        self::assertSame(['updateStatusSettings'], array_keys($statuses));
        self::assertSame(ContextualFeedbackSeverity::WARNING, $statuses['updateStatusSettings']->getSeverity());
        self::assertSame('report.invalidSettings.title', $statuses['updateStatusSettings']->getTitle());
        self::assertSame('report.invalidSettings.value', $statuses['updateStatusSettings']->getValue());
        self::assertSame('report.invalidSettings.message apiBaseUrl, latestReleaseEndpoint', $statuses['updateStatusSettings']->getMessage());
    }

    #[Test]
    public function invalidSettingsAreReportedBesidesTheVersionStatus(): void
    {
        $settings = ExtensionSettings::fromArray(['majorEndpoint' => '../admin/']);

        $statuses = $this->createSubject($this->createStatus('14.3.12', null), false, $settings)->getStatus();

        self::assertSame('updateStatusSettings', array_key_last($statuses));
        self::assertCount(2, $statuses);
    }

    #[Test]
    public function nothingIsReportedWithoutStatusOnceDataIsStored(): void
    {
        self::assertSame([], $this->createSubject(null, false)->getStatus());
    }

    /**
     * @return iterable<string, array{string, ?\DateTimeImmutable, ContextualFeedbackSeverity, string, string}>
     */
    public static function releaseDataProvider(): iterable
    {
        yield 'up to date' => ['14.3.12', null, ContextualFeedbackSeverity::OK, 'status.upToDate', ''];
        yield 'update available' => [
            '14.3.11',
            null,
            ContextualFeedbackSeverity::WARNING,
            'status.outdated 14.3.12',
            'report.installedVersion.message 14.3.11',
        ];
        yield 'data outdated' => [
            '14.3.12',
            new \DateTimeImmutable('2026-11-01'),
            ContextualFeedbackSeverity::WARNING,
            'report.release.unknown 01.11.2026',
            'status.unknown 01.11.2026 report.outdatedData.message',
        ];
    }

    #[Test]
    #[DataProvider('releaseDataProvider')]
    public function latestReleaseIsReported(
        string $installedVersion,
        ?\DateTimeImmutable $outdatedCheckAt,
        ContextualFeedbackSeverity $expectedSeverity,
        string $expectedValue,
        string $expectedMessage,
    ): void {
        $status = $this->createStatus($installedVersion, null, $outdatedCheckAt);

        $statuses = $this->createSubject($status)->getStatus();

        self::assertSame(['updateStatusRelease'], array_keys($statuses));
        self::assertSame('dropdown.latestRelease', $statuses['updateStatusRelease']->getTitle());
        self::assertSame($expectedSeverity, $statuses['updateStatusRelease']->getSeverity());
        self::assertSame($expectedValue, $statuses['updateStatusRelease']->getValue());
        self::assertSame($expectedMessage, $statuses['updateStatusRelease']->getMessage());
    }

    #[Test]
    public function nothingIsReportedForAnUnknownLatestRelease(): void
    {
        $status = new InstalledVersionStatus('14.3.12', '14', null, null, null);

        self::assertSame([], $this->createSubject($status)->getStatus());
    }

    /**
     * @return iterable<string, array{int, int|null, ContextualFeedbackSeverity, string, string}>
     */
    public static function supportDataProvider(): iterable
    {
        yield 'long support' => [91, null, ContextualFeedbackSeverity::OK, 'report.support.remainingDays 91', 'status.remainingDays 91'];
        yield 'support ends soon' => [90, null, ContextualFeedbackSeverity::WARNING, 'report.support.remainingDays 90', 'status.remainingDays 90'];
        yield 'last day' => [0, null, ContextualFeedbackSeverity::WARNING, 'report.support.remainingDays 0', 'status.remainingDays 0'];
        yield 'support ended' => [-1, null, ContextualFeedbackSeverity::ERROR, 'report.support.ended', 'status.noSecuritySupport 14'];
        yield 'first day of ELTS' => [-1, 900, ContextualFeedbackSeverity::INFO, 'report.support.elts 30.06.2032', 'status.eltsAvailable 30.06.2032'];
        yield 'last day of ELTS' => [-900, 0, ContextualFeedbackSeverity::INFO, 'report.support.elts 30.06.2032', 'status.eltsAvailable 30.06.2032'];
        yield 'ELTS ended' => [-1000, -1, ContextualFeedbackSeverity::ERROR, 'report.support.ended', 'status.noSecuritySupport 14'];
    }

    /**
     * The email of the status report cuts the value after 30 bytes, so it is short and the message has the full text.
     */
    #[Test]
    #[DataProvider('supportDataProvider')]
    public function supportPeriodIsReported(
        int $remainingDays,
        ?int $eltsRemainingDays,
        ContextualFeedbackSeverity $expectedSeverity,
        string $expectedValue,
        string $expectedMessage,
    ): void {
        $statuses = $this->createSubject($this->createStatus('14.3.12', $remainingDays, eltsRemainingDays: $eltsRemainingDays))->getStatus();

        self::assertArrayHasKey('updateStatusSupport', $statuses);
        self::assertSame('dropdown.securitySupport', $statuses['updateStatusSupport']->getTitle());
        self::assertSame($expectedSeverity, $statuses['updateStatusSupport']->getSeverity());
        self::assertSame($expectedValue, $statuses['updateStatusSupport']->getValue());
        self::assertSame($expectedMessage, $statuses['updateStatusSupport']->getMessage());
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function endedSupportDataProvider(): iterable
    {
        yield 'up to date' => ['14.3.12', ['updateStatusSupport']];
        yield 'update available' => ['14.3.11', ['updateStatusRelease', 'updateStatusSupport']];
    }

    /**
     * @param list<string> $expectedKeys
     */
    #[Test]
    #[DataProvider('endedSupportDataProvider')]
    public function upToDateIsNotReportedWithoutSecuritySupport(string $installedVersion, array $expectedKeys): void
    {
        $statuses = $this->createSubject($this->createStatus($installedVersion, -1))->getStatus();

        self::assertSame($expectedKeys, array_keys($statuses));
    }

    #[Test]
    public function upToDateIsNotReportedInEltsPeriod(): void
    {
        $statuses = $this->createSubject($this->createStatus('14.3.12', -1, eltsRemainingDays: 900))->getStatus();

        self::assertSame(['updateStatusSupport'], array_keys($statuses));
    }

    #[Test]
    public function outdatedDataIsReportedEvenWithoutSecuritySupport(): void
    {
        $statuses = $this->createSubject($this->createStatus('14.3.12', -1, new \DateTimeImmutable('2026-11-01')))->getStatus();

        self::assertSame(ContextualFeedbackSeverity::WARNING, $statuses['updateStatusRelease']->getSeverity());
        self::assertSame('report.release.unknown 01.11.2026', $statuses['updateStatusRelease']->getValue());
        self::assertSame(ContextualFeedbackSeverity::ERROR, $statuses['updateStatusSupport']->getSeverity());
    }

    #[Test]
    public function supportPeriodIsReportedEvenIfRemainingDaysAreHiddenInTheBackend(): void
    {
        $settings = new ExtensionSettings(showRemainingDays: false);

        $statuses = $this->createSubject($this->createStatus('14.3.12', 30), settings: $settings)->getStatus();

        self::assertSame(ContextualFeedbackSeverity::WARNING, $statuses['updateStatusSupport']->getSeverity());
    }

    #[Test]
    public function supersededMinorVersionIsReportedAsError(): void
    {
        $status = new InstalledVersionStatus('14.2.0', '14', new Release('14.3.12', new \DateTimeImmutable('2026-11-17')), null, null, isSupersededMinorVersion: true);

        $statuses = $this->createSubject($status)->getStatus();

        self::assertSame(['updateStatusRelease', 'updateStatusSupport'], array_keys($statuses));
        self::assertSame(ContextualFeedbackSeverity::ERROR, $statuses['updateStatusSupport']->getSeverity());
        self::assertSame('report.support.ended', $statuses['updateStatusSupport']->getValue());
        self::assertSame('status.noSecuritySupport 14', $statuses['updateStatusSupport']->getMessage());
    }

    /**
     * @return iterable<string, array{ExtensionSettings, InstalledVersionStatus|null, string}>
     */
    public static function configuredTextDataProvider(): iterable
    {
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $eltsEnd = new \DateTimeImmutable('2032-06-30');
        yield 'up to date' => [new ExtensionSettings(upToDateText: self::HTML), new InstalledVersionStatus('14.3.12', '14', $release, null, 900), 'updateStatusRelease'];
        yield 'outdated' => [new ExtensionSettings(outdatedText: self::HTML), new InstalledVersionStatus('14.3.11', '14', $release, null, 900), 'updateStatusRelease'];
        yield 'remaining days' => [new ExtensionSettings(remainingDaysText: self::HTML), new InstalledVersionStatus('14.3.12', '14', $release, null, 900), 'updateStatusSupport'];
        yield 'ELTS' => [new ExtensionSettings(eltsText: self::HTML), new InstalledVersionStatus('14.3.12', '14', $release, null, -1, $eltsEnd, 900), 'updateStatusSupport'];
        yield 'no support' => [new ExtensionSettings(warningText: self::HTML), new InstalledVersionStatus('14.3.12', '14', $release, null, -1), 'updateStatusSupport'];
    }

    /**
     * The reports module outputs the message as HTML, while the value is escaped.
     */
    #[Test]
    #[DataProvider('configuredTextDataProvider')]
    public function configuredTextIsEscapedInTheMessage(ExtensionSettings $settings, InstalledVersionStatus $status, string $key): void
    {
        $statuses = $this->createSubject($status, settings: $settings)->getStatus();

        self::assertStringStartsWith(self::ESCAPED_HTML, $statuses[$key]->getMessage());
        self::assertStringNotContainsString('<', $statuses[$key]->getMessage());
        self::assertStringNotContainsString(self::HTML, $statuses[$key]->getValue());
    }

    #[Test]
    public function installedVersionIsEscapedInTheMessage(): void
    {
        $release = new Release('14.3.12', new \DateTimeImmutable('2026-11-17'));
        $status = new InstalledVersionStatus('14.3.11<b>', '14', $release, null, 900);

        $statuses = $this->createSubject($status)->getStatus();

        self::assertSame('report.installedVersion.message 14.3.11&lt;b&gt;', $statuses['updateStatusRelease']->getMessage());
    }

    #[Test]
    public function labelNamesTheExtension(): void
    {
        self::assertSame('Update Status', $this->createSubject(null)->getLabel());
    }

    private function createStatus(
        string $installedVersion,
        ?int $remainingDays,
        ?\DateTimeImmutable $outdatedCheckAt = null,
        ?int $eltsRemainingDays = null,
    ): InstalledVersionStatus {
        return new InstalledVersionStatus(
            $installedVersion,
            '14',
            new Release('14.3.12', new \DateTimeImmutable('2026-11-17')),
            null,
            $remainingDays,
            $eltsRemainingDays !== null ? new \DateTimeImmutable('2032-06-30') : null,
            $eltsRemainingDays,
            $outdatedCheckAt,
        );
    }

    private function createSubject(
        ?InstalledVersionStatus $status,
        bool $isAwaitingFirstUpdate = false,
        ExtensionSettings $settings = new ExtensionSettings(),
    ): UpdateStatusReport {
        $labelService = self::createStub(LabelService::class);
        $labelService->method('formatDate')->willReturnCallback(static fn(\DateTimeImmutable $date): string => $date->format('d.m.Y'));
        $labelService->method('format')->willReturnCallback(
            static function (string $key, string $configuredText = '', string|int|null $argument = null): string {
                if ($configuredText !== '') {
                    return strtr($configuredText, ['%s' => (string)$argument, '%d' => (string)$argument]);
                }
                return trim($key . ' ' . $argument);
            }
        );
        $statusProvider = self::createStub(StatusProvider::class);
        $statusProvider->method('getInstalledVersionStatus')->willReturn($status);
        $statusProvider->method('isAwaitingFirstUpdate')->willReturn($isAwaitingFirstUpdate);

        return new UpdateStatusReport($settings, $statusProvider, new StatusTexts($settings, $labelService), $labelService);
    }
}
