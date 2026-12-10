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
    public const VERSION_PATTERN = '/^(?:0|[1-9]\d{0,2})\.(?:0|[1-9]\d{0,2})\.(?:0|[1-9]\d{0,2})(?:-?(?:alpha|beta|rc)\d{0,3})?$/Di';
    private const TYPE_SECURITY = 'security';
    private const TYPE_REGULAR = 'regular';

    public function __construct(
        public string $version,
        public \DateTimeImmutable $date,
        /**
         * Null if the type is unknown, e.g. for data stored by an older version of the extension
         */
        public ?bool $isSecurityRelease = null,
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

        $isSecurityRelease = match ($data['type'] ?? null) {
            self::TYPE_SECURITY => true,
            self::TYPE_REGULAR => false,
            default => null,
        };

        return new self($version, ApiDate::parse($date), $isSecurityRelease);
    }

    /**
     * @return array<string, mixed> Data for fromArray()
     */
    public function toArray(): array
    {
        $data = [
            'version' => $this->version,
            'date' => $this->date->format(\DateTimeInterface::ATOM),
        ];
        if ($this->isSecurityRelease !== null) {
            $data['type'] = $this->isSecurityRelease ? self::TYPE_SECURITY : self::TYPE_REGULAR;
        }
        return $data;
    }
}
