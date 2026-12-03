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
final readonly class Release
{
    private const VERSION_PATTERN = '/^\d{1,3}\.\d{1,3}\.\d{1,3}(?:-?(?:alpha|beta|rc)\d{0,3})?$/Di';

    public function __construct(
        public string $version,
        public \DateTimeImmutable $date,
        public bool $isSecurityRelease,
        public bool $isElts,
    ) {}

    /**
     * @param array<mixed> $data Response of a get.typo3.org release endpoint
     */
    public static function fromArray(array $data): self
    {
        $version = $data['version'] ?? null;
        $date = $data['date'] ?? null;
        if (!is_string($version) || preg_match(self::VERSION_PATTERN, $version) !== 1 || !is_string($date)) {
            throw new \InvalidArgumentException('Release data needs a valid "version" and "date".', 1764504002);
        }

        return new self(
            $version,
            ApiDate::parse($date),
            ($data['type'] ?? null) === 'security',
            ($data['elts'] ?? false) === true,
        );
    }

    /**
     * @return array<string, mixed> Data for fromArray()
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'date' => $this->date->format(\DateTimeInterface::ATOM),
            'type' => $this->isSecurityRelease ? 'security' : 'regular',
            'elts' => $this->isElts,
        ];
    }
}
