<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Domain\Dto;

/**
 * @internal
 */
final readonly class MajorVersionData
{
    private const TITLE_PATTERN = '/^[a-z0-9][a-z0-9 ._-]{0,49}$/Di';

    public function __construct(
        public string $key,
        public string $title,
        public ?string $ltsVersion,
        public \DateTimeImmutable $maintainedUntil,
        public ?\DateTimeImmutable $eltsUntil,
    ) {}

    /**
     * @param array<mixed> $data Entry of the get.typo3.org "major" endpoint
     */
    public static function fromArray(array $data): self
    {
        $version = $data['version'] ?? null;
        $maintainedUntil = $data['maintained_until'] ?? null;
        if (!is_numeric($version) || !is_string($maintainedUntil) || $maintainedUntil === '') {
            throw new \InvalidArgumentException('Major version data needs "version" and "maintained_until".', 1764504001);
        }
        $number = (float)$version;
        if (!self::isVersionNumber($number) || $number < 1) {
            throw new \InvalidArgumentException('Major version data has an unexpected "version".', 1796299208);
        }
        $key = self::formatVersion($number);
        $title = $data['title'] ?? null;
        $title = is_string($title) && preg_match(self::TITLE_PATTERN, $title) === 1 ? $title : 'TYPO3 ' . $key;
        $ltsVersion = self::ltsVersion($data['lts'] ?? null, $key);
        $eltsUntil = $data['elts_until'] ?? null;
        $eltsUntilDate = is_string($eltsUntil) && $eltsUntil !== '' ? ApiDate::parse($eltsUntil) : null;

        return new self(
            $key,
            $title,
            $ltsVersion,
            ApiDate::parse($maintainedUntil),
            $eltsUntilDate,
        );
    }

    /**
     * @return array<string, mixed> Data for fromArray()
     */
    public function toArray(): array
    {
        return [
            'version' => $this->key,
            'title' => $this->title,
            'maintained_until' => $this->maintainedUntil->format(\DateTimeInterface::ATOM),
            'elts_until' => $this->eltsUntil?->format(\DateTimeInterface::ATOM),
            'lts' => $this->ltsVersion,
        ];
    }

    public function isLts(): bool
    {
        return $this->ltsVersion !== null;
    }

    /**
     * E.g. 14.3 for TYPO3 14 or 6.2 for TYPO3 6.2, where the branch already contains the minor version.
     */
    private static function ltsVersion(mixed $lts, string $key): ?string
    {
        if ($lts === null) {
            return null;
        }
        $number = is_numeric($lts) ? (float)$lts : NAN;
        $ltsVersion = self::isVersionNumber($number) ? number_format($number, 1, '.', '') : '';
        if ($ltsVersion !== $key && !str_starts_with($ltsVersion, $key . '.')) {
            throw new \InvalidArgumentException('Major version data has an unexpected "lts".', 1796299209);
        }
        return $ltsVersion;
    }

    /**
     * Below 100 with at most one decimal, as major versions and minor versions in the API have one digit after the point.
     */
    private static function isVersionNumber(float $number): bool
    {
        return is_finite($number) && $number >= 0 && $number < 100 && round($number, 1) === $number;
    }

    private static function formatVersion(float $version): string
    {
        return floor($version) === $version ? (string)(int)$version : number_format($version, 1, '.', '');
    }
}
