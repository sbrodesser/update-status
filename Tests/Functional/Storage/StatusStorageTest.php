<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Functional\Storage;

use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Storage\StatusStorage;
use TYPO3\CMS\Core\Registry;
use TYPO3\CMS\Core\Serializer\DenyListDeserializer;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

final class StatusStorageTest extends FunctionalTestCase
{
    protected array $testExtensionsToLoad = [
        'sbrodesser/update-status',
    ];

    #[Test]
    public function dataSurvivesRoundTripThroughRegistry(): void
    {
        $storage = $this->get(StatusStorage::class);
        $majorVersions = json_decode((string)file_get_contents(__DIR__ . '/../../Fixtures/major.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($majorVersions);
        $majorVersions = array_values(array_filter($majorVersions, is_array(...)));
        $storage->setMajorVersions($majorVersions, 1764500000);
        $storage->setLatestReleases(
            ['14' => ['version' => '14.3.12', 'date' => '2026-11-17T10:55:22+01:00', 'type' => 'security', 'elts' => false]],
            '14.3.12',
            false,
            1764500000
        );

        // fresh instances read from the database instead of the registry's runtime cache
        $registry = new Registry($this->get(DenyListDeserializer::class));
        $subject = new StatusStorage($registry);

        self::assertSame('14.3', $subject->getMajorVersion('14')?->ltsVersion);
        self::assertSame('14.3.12', $subject->getLatestRelease('14')?->version);
        self::assertSame(1764500000, $subject->getMajorVersionsFetchedAt());
        self::assertSame(1764500000, $subject->getLatestReleasesFetchedAt());
        self::assertTrue($subject->hasReleaseInformation('14.3.12'));
        self::assertFalse($subject->isEltsRelease('14.3.12'));
    }

    #[Test]
    public function emptyRegistryReturnsNoData(): void
    {
        $subject = $this->get(StatusStorage::class);

        self::assertSame([], $subject->getMajorVersions());
        self::assertNull($subject->getLatestRelease('14'));
        self::assertSame(0, $subject->getLatestReleasesFetchedAt());
        self::assertFalse($subject->hasReleaseInformation('14.3.12'));
    }
}
