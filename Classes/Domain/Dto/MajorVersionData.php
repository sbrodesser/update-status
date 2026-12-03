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
    private const TITLE_PATTERN = '/^[a-z0-9 ._-]{1,50}$/Di';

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
        $key = self::formatVersion((float)$version);
        $title = $data['title'] ?? null;
        $title = is_string($title) && preg_match(self::TITLE_PATTERN, $title) === 1 ? $title : 'TYPO3 ' . $key;
        $lts = $data['lts'] ?? null;
        $ltsVersion = is_numeric($lts) ? number_format((float)$lts, 1, '.', '') : null;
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

    private static function formatVersion(float $version): string
    {
        return floor($version) === $version ? (string)(int)$version : number_format($version, 1, '.', '');
    }
}
