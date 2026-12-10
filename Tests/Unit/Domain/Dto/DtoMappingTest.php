<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Domain\Dto;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class DtoMappingTest extends UnitTestCase
{
    use TestDataTrait;

    #[Test]
    public function majorVersionIsMappedFromApiResponse(): void
    {
        $majorVersions = array_map(
            static fn(mixed $data): MajorVersionData => MajorVersionData::fromArray(is_array($data) ? $data : []),
            self::loadJsonFixture('major.json')
        );

        self::assertSame('14', $majorVersions[0]->key);
        self::assertSame('TYPO3 14 LTS', $majorVersions[0]->title);
        self::assertSame('14.3', $majorVersions[0]->ltsVersion);
        self::assertSame('2029-06-30', $majorVersions[0]->maintainedUntil->format('Y-m-d'));
        self::assertSame('2032-06-30', $majorVersions[0]->eltsUntil?->format('Y-m-d'));
        self::assertTrue($majorVersions[0]->isLts());
    }

    #[Test]
    public function majorVersionWithoutLtsAndEltsIsMapped(): void
    {
        $majorVersion = MajorVersionData::fromArray([
            'version' => 6.1,
            'maintained_until' => '2014-03-25T00:00:00+01:00',
        ]);

        self::assertSame('6.1', $majorVersion->key);
        self::assertSame('TYPO3 6.1', $majorVersion->title);
        self::assertFalse($majorVersion->isLts());
        self::assertNull($majorVersion->eltsUntil);
    }

    #[Test]
    public function majorVersionSurvivesConversionToArray(): void
    {
        foreach (self::loadJsonFixture('major.json') as $data) {
            $majorVersion = MajorVersionData::fromArray(is_array($data) ? $data : []);

            self::assertEquals($majorVersion, MajorVersionData::fromArray($majorVersion->toArray()));
        }
        $oldMajorVersion = MajorVersionData::fromArray(['version' => 6.1, 'maintained_until' => '2014-03-25T17:34:43+00:00']);

        self::assertEquals($oldMajorVersion, MajorVersionData::fromArray($oldMajorVersion->toArray()));
    }

    /**
     * @return iterable<string, array{float, float|null, string, string|null}>
     */
    public static function realMajorVersions(): iterable
    {
        yield 'current' => [14.0, 14.3, '14', '14.3'];
        yield 'without minor in the branch' => [7.0, 7.6, '7', '7.6'];
        yield 'with minor in the branch' => [6.2, 6.2, '6.2', '6.2'];
        yield 'old LTS' => [4.5, 4.5, '4.5', '4.5'];
        yield 'without LTS' => [3.3, null, '3.3', null];
    }

    #[Test]
    #[DataProvider('realMajorVersions')]
    public function majorVersionOfTheRealApiIsAccepted(float $version, ?float $lts, string $expectedKey, ?string $expectedLts): void
    {
        $majorVersion = MajorVersionData::fromArray(['version' => $version, 'lts' => $lts, 'maintained_until' => '2029-06-30T00:00:00+02:00']);

        self::assertSame($expectedKey, $majorVersion->key);
        self::assertSame($expectedLts, $majorVersion->ltsVersion);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidMajorVersionNumbers(): iterable
    {
        yield 'exponent' => ['1e2'];
        yield 'negative' => [-5];
        yield 'zero' => [0];
        yield 'three digits' => [100];
        yield 'two decimals' => [14.75];
        yield 'infinite' => ['1e400'];
    }

    #[Test]
    #[DataProvider('invalidMajorVersionNumbers')]
    public function invalidMajorVersionNumberIsRejected(mixed $version): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1796299208);

        MajorVersionData::fromArray(['version' => $version, 'maintained_until' => '2029-06-30T00:00:00+02:00']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLtsVersions(): iterable
    {
        yield 'two decimals' => ['14.25'];
        yield 'two decimals as number' => [14.25];
        yield 'exponent' => ['1e300'];
        yield 'other major version' => [13.4];
        yield 'boolean' => [true];
        yield 'text' => ['14.3 LTS'];
    }

    /**
     * Without an LTS version, the support period would silently disappear, so the update fails and keeps the old data.
     */
    #[Test]
    #[DataProvider('invalidLtsVersions')]
    public function invalidLtsVersionIsRejected(mixed $lts): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1796299209);

        MajorVersionData::fromArray(['version' => 14.0, 'lts' => $lts, 'maintained_until' => '2029-06-30T00:00:00+02:00']);
    }

    #[Test]
    public function majorVersionWithoutMaintenanceDateIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1764504001);

        MajorVersionData::fromArray(['version' => 14.0]);
    }

    #[Test]
    public function releaseIsMappedFromApiResponse(): void
    {
        $release = Release::fromArray(self::loadJsonFixture('latest-release-14.json'));

        self::assertSame('14.3.12', $release->version);
        self::assertSame('2026-11-17T10:55:22+01:00', $release->date->format(\DateTimeInterface::ATOM));
        self::assertTrue($release->isSecurityRelease);
    }

    /**
     * @return iterable<string, array{mixed, bool|null}>
     */
    public static function releaseTypeDataProvider(): iterable
    {
        yield 'security' => ['security', true];
        yield 'regular' => ['regular', false];
        yield 'missing, e.g. stored by an older version' => [null, null];
        yield 'unknown type' => ['development', null];
        yield 'no string' => [1, null];
    }

    #[Test]
    #[DataProvider('releaseTypeDataProvider')]
    public function releaseTypeIsMapped(mixed $type, ?bool $expected): void
    {
        $release = Release::fromArray(['version' => '14.3.13', 'date' => '2026-12-08T11:48:09+01:00', 'type' => $type]);

        self::assertSame($expected, $release->isSecurityRelease);
    }

    #[Test]
    public function releaseTypeSurvivesConversionToArray(): void
    {
        foreach (['security', 'regular'] as $type) {
            $release = Release::fromArray(['version' => '14.3.13', 'date' => '2026-12-08T11:48:09+01:00', 'type' => $type]);

            self::assertSame($type, $release->toArray()['type'] ?? null);
            self::assertEquals($release, Release::fromArray($release->toArray()));
        }
    }

    #[Test]
    public function releaseWithoutVersionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1764504002);

        Release::fromArray(['date' => '2026-11-17T10:55:22+01:00']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validVersions(): iterable
    {
        yield 'release' => ['14.3.12'];
        yield 'old release' => ['4.5.40'];
        yield 'zero minor and patch version' => ['10.0.0'];
        yield 'pre-release as in the API' => ['6.2.0rc1'];
        yield 'pre-release with hyphen' => ['14.0.0-rc1'];
    }

    #[Test]
    #[DataProvider('validVersions')]
    public function releaseWithValidVersionIsAccepted(string $version): void
    {
        $release = Release::fromArray(['version' => $version, 'date' => '2026-11-17T10:55:22+01:00']);

        self::assertSame($version, $release->version);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidVersions(): iterable
    {
        yield 'prefix' => ['v99.0.0'];
        yield 'HTML' => ['<img src=x onerror=alert(1)>'];
        yield 'console tag' => ['14.3.12<fg=nocolor>x</>'];
        yield 'missing patch version' => ['14.3'];
        yield 'unknown suffix' => ['14.3.12-foo'];
        yield 'trailing line break' => ["14.3.12\n"];
        yield 'leading zero in major version' => ['014.3.12'];
        yield 'leading zero in minor version' => ['14.03.12'];
        yield 'leading zero in patch version' => ['14.3.012'];
    }

    #[Test]
    #[DataProvider('invalidVersions')]
    public function releaseWithInvalidVersionIsRejected(string $version): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionCode(1764504002);

        Release::fromArray(['version' => $version, 'date' => '2026-11-17T10:55:22+01:00']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        yield 'relative' => ['+100 years'];
        yield 'keyword' => ['now'];
        yield 'timestamp' => ['@9999999999999'];
        yield 'date only' => ['2026-11-17'];
        yield 'line break' => ["2026-11-17T10:55:22+01:00\nforged log entry"];
        yield 'trailing line break' => ["2026-11-17T10:55:22+01:00\n"];
        yield 'impossible date' => ['2026-13-45T10:55:22+01:00'];
        yield 'day that does not exist' => ['2026-02-31T10:55:22+01:00'];
    }

    #[Test]
    #[DataProvider('invalidDates')]
    public function invalidReleaseDateIsRejectedWithoutApiText(string $date): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('Date does not have the expected format.', 1796299201));

        Release::fromArray(['version' => '14.3.12', 'date' => $date]);
    }

    #[Test]
    #[DataProvider('invalidDates')]
    public function invalidMaintenanceDateIsRejectedWithoutApiText(string $date): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('Date does not have the expected format.', 1796299201));

        MajorVersionData::fromArray(['version' => 14.0, 'maintained_until' => $date]);
    }

    #[Test]
    #[DataProvider('invalidDates')]
    public function invalidEltsDateIsRejectedWithoutApiText(string $date): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('Date does not have the expected format.', 1796299201));

        MajorVersionData::fromArray(['version' => 14.0, 'maintained_until' => '2029-06-30T00:00:00+02:00', 'elts_until' => $date]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unexpectedTitles(): iterable
    {
        yield 'HTML' => ['<img src=x onerror=alert(1)>'];
        yield 'line break' => ["TYPO3 14 LTS\n"];
        yield 'empty' => [''];
        yield 'spaces only' => ['   '];
        yield 'punctuation only' => ['.-_'];
        yield 'leading space' => [' TYPO3 14'];
        yield 'too long' => [str_repeat('TYPO3 ', 100)];
    }

    #[Test]
    #[DataProvider('unexpectedTitles')]
    public function unexpectedTitleIsReplaced(string $title): void
    {
        $majorVersion = MajorVersionData::fromArray([
            'version' => 14.0,
            'title' => $title,
            'maintained_until' => '2029-06-30T00:00:00+02:00',
        ]);

        self::assertSame('TYPO3 14', $majorVersion->title);
    }
}
