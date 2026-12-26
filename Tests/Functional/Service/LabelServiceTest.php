<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Functional\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Service\LabelService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class LabelServiceTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'sbrodesser/update-status',
    ];

    /**
     * @return iterable<string, array{string, string|int|null, string, string}>
     */
    public static function labelDataProvider(): iterable
    {
        yield 'up to date' => ['status.upToDate', null, 'Up to date', 'Aktuell'];
        yield 'last fetch' => [
            'status.lastFetch',
            null,
            'Last successful check on %1$s at %2$s',
            'Letzte erfolgreiche Abfrage am %1$s um %2$s Uhr',
        ];
        yield 'time of the last fetch' => ['status.lastFetchTime', null, '%1$s at %2$s', '%1$s um %2$s Uhr'];
        yield 'outdated' => ['status.outdated', '14.3.12', 'Update 14.3.12 available', 'Update 14.3.12 verfügbar'];
        yield 'with security fixes' => [
            'status.withSecurityFixes',
            null,
            'This update contains security fixes.',
            'Dieses Update schließt Sicherheitslücken.',
        ];
        yield 'without security fixes' => [
            'status.withBugFixes',
            null,
            'This update contains bug fixes.',
            'Dieses Update behebt Fehler.',
        ];
        yield 'security fixes unknown' => [
            'status.securityFixesUnknown',
            null,
            'It could not be checked yet whether this update contains security fixes.',
            'Ob dieses Update Sicherheitslücken schließt, konnte noch nicht geprüft werden.',
        ];
        yield 'unknown' => [
            'status.unknown',
            '2026-11-20',
            'Update status unknown, last check: 2026-11-20',
            'Update-Status unbekannt, letzte Prüfung: 2026-11-20',
        ];
        yield 'remaining days' => ['status.remainingDays', 90, '90 days of regular support', '90 Tage regulärer Support'];
        yield 'ELTS available' => [
            'status.eltsAvailable',
            '30.04.2030',
            'Paid ELTS support available until 30.04.2030',
            'Bezahlter ELTS-Support bis 30.04.2030 verfügbar',
        ];
        yield 'no support' => [
            'status.noSecuritySupport',
            '14',
            'This system no longer receives security updates!',
            'Dieses System erhält keine Sicherheitsupdates mehr!',
        ];
        yield 'report: unknown' => ['report.release.unknown', '20.11.2026', 'Unknown since 20.11.2026', 'Unbekannt seit 20.11.2026'];
        yield 'report: remaining days' => ['report.support.remainingDays', 90, '90 days left', 'Noch 90 Tage'];
        yield 'report: ELTS' => ['report.support.elts', '30.04.2030', 'ELTS until 30.04.2030', 'ELTS bis 30.04.2030'];
        yield 'report: ended' => ['report.support.ended', null, 'Ended', 'Beendet'];
    }

    /**
     * @return iterable<string, array{string, string|int|null}>
     */
    public static function reportValueDataProvider(): iterable
    {
        yield 'no data' => ['report.noData.value', null];
        yield 'unknown' => ['report.release.unknown', 'date'];
        yield 'remaining days' => ['report.support.remainingDays', 9999];
        yield 'ELTS' => ['report.support.elts', 'date'];
        yield 'ended' => ['report.support.ended', null];
    }

    /**
     * The email of the "System Status Update" task cuts values after 30 bytes.
     */
    #[Test]
    #[DataProvider('reportValueDataProvider')]
    public function reportValueFitsIntoTheStatusEmail(string $key, string|int|null $argument): void
    {
        $subject = $this->get(LabelService::class);
        foreach (['default', 'de'] as $language) {
            $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create($language);
            $value = $subject->format($key, '', $argument === 'date' ? $subject->formatDate(new \DateTimeImmutable('2030-09-30')) : $argument);

            self::assertLessThanOrEqual(30, strlen($value), $language . ': ' . $value);
        }
    }

    #[Test]
    #[DataProvider('labelDataProvider')]
    public function labelIsShownInLanguageOfBackendUser(string $key, string|int|null $argument, string $english, string $german): void
    {
        $subject = $this->get(LabelService::class);

        unset($GLOBALS['LANG']);
        self::assertSame($english, $subject->format($key, '', $argument));

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('de');
        self::assertSame($german, $subject->format($key, '', $argument));
    }

    #[Test]
    public function dateIsFormattedWithLocaleOfBackendUser(): void
    {
        $subject = $this->get(LabelService::class);
        $date = new \DateTimeImmutable('2030-04-30T00:00:00+02:00');

        unset($GLOBALS['LANG']);
        self::assertSame('Apr 30, 2030', $subject->formatDate($date));

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('de');
        self::assertSame('30.04.2030', $subject->formatDate($date));
    }

    #[Test]
    public function timeIsFormattedWithLocaleOfBackendUser(): void
    {
        $subject = $this->get(LabelService::class);
        $date = new \DateTimeImmutable('2026-12-04T14:05:00+01:00');

        unset($GLOBALS['LANG']);
        // depending on the ICU version, a narrow no-break space precedes "PM"
        self::assertSame('2:05 PM', str_replace("\u{202F}", ' ', $subject->formatTime($date)));

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('de');
        self::assertSame('14:05', $subject->formatTime($date));
    }

    #[Test]
    public function dateIsFormattedInItsOwnTimeZone(): void
    {
        $timeZone = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $date = $this->get(LabelService::class)->formatDate(new \DateTimeImmutable('2030-04-30T00:00:00+02:00'));
        } finally {
            date_default_timezone_set($timeZone);
        }

        self::assertSame('Apr 30, 2030', $date);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function labelReferenceDataProvider(): iterable
    {
        yield 'latest release' => ['dropdown.latestRelease', 'Latest version'];
        yield 'last fetch' => ['dropdown.lastFetch', 'Last check'];
        yield 'security support' => ['dropdown.securitySupport', 'Support'];
    }

    #[Test]
    #[DataProvider('labelReferenceDataProvider')]
    public function labelReferenceCanBeResolved(string $key, string $expected): void
    {
        $languageService = $this->get(LanguageServiceFactory::class)->create('default');

        self::assertSame($expected, $languageService->sL($this->get(LabelService::class)->labelReference($key)));
    }
}
