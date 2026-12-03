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
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use Sbrodesser\UpdateStatus\Tests\Unit\Fixtures\TestDataTrait;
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
}
