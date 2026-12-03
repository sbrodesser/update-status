<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Service;

use Sbrodesser\UpdateStatus\Domain\Dto\MajorVersionData;
use Sbrodesser\UpdateStatus\Domain\Dto\Release;
use Sbrodesser\UpdateStatus\Domain\Dto\SupportPeriod;

/**
 * @internal
 */
final readonly class StatusCalculator
{
    /**
     * Up to TYPO3 6.2, the minor version was part of the branch name, and get.typo3.org lists each minor version as a
     * major version.
     */
    public const FIRST_MAJOR_WITHOUT_MINOR_IN_KEY = 7;

    /**
     * "14.3.12" => "14", "6.2.14" => "6.2"
     */
    public function majorKey(string $version): string
    {
        $parts = explode('.', $version);
        $major = (int)$parts[0];
        if ($major < self::FIRST_MAJOR_WITHOUT_MINOR_IN_KEY && isset($parts[1])) {
            return $major . '.' . (int)$parts[1];
        }
        return (string)$major;
    }

    public function isDevelopmentVersion(string $version): bool
    {
        return str_contains($version, '-dev');
    }

    /**
     * The support period of a major version only applies to its LTS version, e.g. to 14.3.12, but not to 14.2.0.
     */
    public function isLtsRelease(string $version, MajorVersionData $majorVersion): bool
    {
        return $majorVersion->ltsVersion !== null && str_starts_with($version, $majorVersion->ltsVersion . '.');
    }

    /**
     * Once the LTS version is released, only it gets security updates. Before that, each sprint release only gets
     * them until the next one, e.g. 14.1 until 14.2.
     */
    public function isSupersededMinorVersion(string $version, ?MajorVersionData $majorVersion, ?Release $latestRelease): bool
    {
        $minorVersion = $this->minorVersion($version);
        $ltsVersion = $majorVersion?->ltsVersion;
        if ($ltsVersion !== null && version_compare($minorVersion, $ltsVersion, '<')) {
            return true;
        }
        return $latestRelease instanceof Release && version_compare($minorVersion, $this->minorVersion($latestRelease->version), '<');
    }

    /**
     * Last day with regular support or, if there is one, paid ELTS support.
     */
    public function supportEnd(MajorVersionData $majorVersion): \DateTimeImmutable
    {
        return $majorVersion->eltsUntil ?? $majorVersion->maintainedUntil;
    }

    /**
     * Calendar days from $today until $end.
     * The end day itself still counts as supported, so the result is 0 on the end day and negative afterwards.
     */
    public function remainingDays(\DateTimeImmutable $end, \DateTimeImmutable $today): int
    {
        $todayDate = $today->setTime(0, 0);
        $endDate = $this->endDate($end, $today);
        $days = $todayDate->diff($endDate)->days;

        return $endDate < $todayDate ? -$days : $days;
    }

    /**
     * Whether the major version still receives releases, with regular or ELTS support.
     */
    public function isSupported(MajorVersionData $majorVersion, \DateTimeImmutable $today): bool
    {
        return $this->remainingDays($this->supportEnd($majorVersion), $today) >= 0;
    }

    public function supportPeriod(\DateTimeImmutable $end, \DateTimeImmutable $today): SupportPeriod
    {
        $remainingDays = $this->remainingDays($end, $today);
        return new SupportPeriod($this->endDate($end, $today), $remainingDays >= 0, $remainingDays);
    }

    /**
     * "14.2.0-rc1" => "14.2"
     */
    private function minorVersion(string $version): string
    {
        $parts = explode('.', $version);
        return (int)$parts[0] . '.' . (int)($parts[1] ?? 0);
    }

    /**
     * The date as given by the API, at midnight in the time zone of $today. Converting the time instead could move it to another day.
     */
    private function endDate(\DateTimeImmutable $end, \DateTimeImmutable $today): \DateTimeImmutable
    {
        return new \DateTimeImmutable($end->format('Y-m-d'), $today->getTimezone());
    }
}
