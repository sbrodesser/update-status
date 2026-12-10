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
 * The latest security release of a major version, fetched while $latestVersion was its latest release.
 * It is only needed if an update without security fixes is available, and only changes with a new latest release.
 *
 * @internal
 */
final readonly class SecurityReleaseCheck
{
    public function __construct(
        public string $majorVersionKey,
        public string $latestVersion,
        /**
         * Null if the major version has no security release
         */
        public ?string $securityVersion,
    ) {}

    public function isFor(string $majorVersionKey, string $latestVersion): bool
    {
        return $this->majorVersionKey === $majorVersionKey && $this->latestVersion === $latestVersion;
    }

    /**
     * @param array<mixed> $data Data of toArray()
     */
    public static function fromArray(array $data): self
    {
        $majorVersionKey = $data['major'] ?? null;
        $latestVersion = $data['latestVersion'] ?? null;
        $securityVersion = $data['securityVersion'] ?? null;
        $isValid = is_string($majorVersionKey)
            && is_string($latestVersion) && self::isVersion($latestVersion)
            && ($securityVersion === null || (is_string($securityVersion) && self::isVersion($securityVersion)));
        if (!$isValid) {
            throw new \InvalidArgumentException('Security release check needs a valid "major", "latestVersion" and "securityVersion".', 1796939685);
        }
        return new self($majorVersionKey, $latestVersion, $securityVersion);
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'major' => $this->majorVersionKey,
            'latestVersion' => $this->latestVersion,
            'securityVersion' => $this->securityVersion,
        ];
    }

    private static function isVersion(string $version): bool
    {
        return preg_match(Release::VERSION_PATTERN, $version) === 1;
    }
}
