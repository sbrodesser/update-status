<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Service;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Sbrodesser\UpdateStatus\Service\LabelService;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class LabelServiceTest extends UnitTestCase
{
    /**
     * @return iterable<string, array{string, string|int, string}>
     */
    public static function configuredTextDataProvider(): iterable
    {
        yield 'string placeholder' => ['Update %s verfügbar', '14.3.12', 'Update 14.3.12 verfügbar'];
        yield 'number placeholder' => ['Noch %d Tage', 90, 'Noch 90 Tage'];
        yield 'without placeholder' => ['Bitte aktualisieren', '14.3.12', 'Bitte aktualisieren'];
        yield 'percent sign' => ['100% sicher mit %s', '14.3.12', '100% sicher mit 14.3.12'];
        yield 'width is not evaluated' => ['%2000d', 90, '%2000d'];
    }

    #[Test]
    #[DataProvider('configuredTextDataProvider')]
    public function onlyPlaceholdersAreReplaced(string $text, string|int $argument, string $expected): void
    {
        $subject = new LabelService(self::createStub(LanguageServiceFactory::class));

        self::assertSame($expected, $subject->format('status.outdated', $text, $argument));
    }
}
