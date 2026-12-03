<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Fixtures;

use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Registry;

/**
 * @phpstan-require-extends TestCase
 */
trait TestDataTrait
{
    /**
     * @var array<string, array<string, mixed>>
     */
    private array $registryEntries = [];

    private function createInMemoryRegistry(): Registry
    {
        $registry = self::createStub(Registry::class);
        $registry->method('get')->willReturnCallback(
            fn(string $namespace, string $key, mixed $default = null): mixed => $this->registryEntries[$namespace][$key] ?? $default
        );
        $registry->method('set')->willReturnCallback(
            function (string $namespace, string $key, mixed $value): void {
                $this->registryEntries[$namespace][$key] = $value;
            }
        );
        return $registry;
    }

    /**
     * @return array<mixed>
     */
    private static function loadJsonFixture(string $name): array
    {
        $data = json_decode((string)file_get_contents(__DIR__ . '/../../Fixtures/' . $name), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }
}
