<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Storage;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Domain\Dto\SecurityReleaseCheck;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
use TYPO3\CMS\Core\Registry;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class StatusStorageTest extends UnitTestCase
{
    use TestDataTrait;

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidMajorVersionDataProvider(): iterable
    {
        yield 'no array' => ['13'];
        yield 'missing support end' => [['version' => '13']];
        yield 'invalid date' => [['version' => '13', 'maintained_until' => 'soon']];
    }

    #[Test]
    #[DataProvider('invalidMajorVersionDataProvider')]
    public function invalidMajorVersionDoesNotAffectOthers(mixed $invalidMajorVersion): void
    {
        $subject = new StatusStorage($this->createInMemoryRegistry());
        $this->registryEntries['update_status']['majorVersions'] = [
            $invalidMajorVersion,
            ['version' => '14', 'maintained_until' => '2029-06-30T00:00:00+02:00'],
        ];

        self::assertSame(['14'], array_column($subject->getMajorVersions(), 'key'));
        self::assertNull($subject->getMajorVersion('13'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLatestReleaseDataProvider(): iterable
    {
        yield 'no array' => ['13.4.30'];
        yield 'invalid version' => [['version' => '<b>13</b>', 'date' => '2026-11-17T10:55:22+01:00']];
        yield 'invalid date' => [['version' => '13.4.30', 'date' => 'yesterday-ish']];
    }

    #[Test]
    #[DataProvider('invalidLatestReleaseDataProvider')]
    public function invalidLatestReleaseIsUnknown(mixed $invalidRelease): void
    {
        $subject = new StatusStorage($this->createInMemoryRegistry());
        $this->registryEntries['update_status']['latestReleases'] = [
            13 => $invalidRelease,
            14 => ['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00'],
        ];

        self::assertNull($subject->getLatestRelease('13'));
        self::assertSame('14.3.12', $subject->getLatestRelease('14')?->version);
        self::assertSame([14], array_keys($subject->getLatestReleases()));
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function securityReleaseCheckDataProvider(): iterable
    {
        yield 'with security release' => ['13.4.40'];
        yield 'without security release' => [null];
    }

    #[Test]
    #[DataProvider('securityReleaseCheckDataProvider')]
    public function securityReleaseCheckIsStored(?string $securityVersion): void
    {
        $subject = new StatusStorage($this->createInMemoryRegistry());
        $check = new SecurityReleaseCheck('13', '13.4.41', $securityVersion);

        $subject->setSecurityReleaseCheck($check);

        self::assertEquals($check, $subject->getSecurityReleaseCheck());
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidSecurityReleaseCheckDataProvider(): iterable
    {
        yield 'no array' => ['13.4.40'];
        yield 'missing latest version' => [['major' => '13', 'securityVersion' => '13.4.40']];
        yield 'invalid security version' => [['major' => '13', 'latestVersion' => '13.4.41', 'securityVersion' => '<b>13</b>']];
        yield 'invalid latest version' => [['major' => '13', 'latestVersion' => 13, 'securityVersion' => null]];
    }

    #[Test]
    #[DataProvider('invalidSecurityReleaseCheckDataProvider')]
    public function invalidSecurityReleaseCheckIsUnknown(mixed $invalidCheck): void
    {
        $subject = new StatusStorage($this->createInMemoryRegistry());
        $this->registryEntries['update_status']['securityReleaseCheck'] = $invalidCheck;

        self::assertNull($subject->getSecurityReleaseCheck());
    }

    /**
     * @return iterable<string, array{\Closure(StatusStorage, string): void}>
     */
    public static function pageCacheDataProvider(): iterable
    {
        yield 'major versions' => [static function (StatusStorage $storage, string $version): void {
            $storage->setMajorVersions([['version' => $version, 'maintained_until' => '2029-06-30T00:00:00+02:00']], 1796299200);
        }];
        yield 'latest releases' => [static function (StatusStorage $storage, string $version): void {
            $storage->setLatestReleases([$version => ['version' => $version . '.4.1', 'date' => '2026-11-17T10:55:22+01:00']], '14.3.12', 1796299200);
        }];
        yield 'installed version' => [static function (StatusStorage $storage, string $version): void {
            $storage->setLatestReleases([], $version . '.4.1', 1796299200);
        }];
        yield 'security release' => [static function (StatusStorage $storage, string $version): void {
            $storage->setSecurityReleaseCheck(new SecurityReleaseCheck($version, $version . '.4.1', null));
        }];
    }

    /**
     * @param \Closure(StatusStorage, string): void $store
     */
    #[Test]
    #[DataProvider('pageCacheDataProvider')]
    public function pageCacheIsOutdatedAfterChangesUntilItIsFlushed(\Closure $store): void
    {
        $subject = new StatusStorage($this->createInMemoryRegistry());
        self::assertFalse($subject->isPageCacheOutdated());

        $store($subject, '13');
        self::assertTrue($subject->isPageCacheOutdated());

        $subject->markPageCacheAsFlushed();
        $store($subject, '13');
        self::assertFalse($subject->isPageCacheOutdated());

        $store($subject, '14');
        self::assertTrue($subject->isPageCacheOutdated());
    }

    /**
     * So the flush is not lost if the process is terminated directly after storing the data.
     */
    #[Test]
    public function pageCacheIsMarkedAsOutdatedBeforeTheDataIsStored(): void
    {
        $storedKeys = [];
        $registry = self::createStub(Registry::class);
        $registry->method('set')->willReturnCallback(static function (string $namespace, string $key) use (&$storedKeys): void {
            $storedKeys[] = $key;
        });

        (new StatusStorage($registry))->setMajorVersions([['version' => '14']], 1796299200);

        self::assertSame(['pageCacheOutdated', 'majorVersions', 'majorVersionsFetchedAt'], $storedKeys);
    }

    /**
     * Otherwise an attempt that is terminated would be reported with the error of an earlier one.
     */
    #[Test]
    public function newAttemptRemovesThePreviousErrorMessage(): void
    {
        $subject = new StatusStorage($this->createInMemoryRegistry());
        $subject->setLastErrorMessage('timeout');

        $subject->startAttempt(1796299200);

        self::assertSame(1796299200, $subject->getLastErrorAt());
        self::assertSame('', $subject->getLastErrorMessage());
    }
}
