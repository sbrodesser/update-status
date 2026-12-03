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
final class ApiDate
{
    private const PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D';

    /**
     * The exception message must not contain the value, as it ends up in the log and on the console.
     */
    public static function parse(string $value): \DateTimeImmutable
    {
        $date = preg_match(self::PATTERN, $value) === 1
            ? \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $value)
            : false;
        // PHP moves dates like February 31 to the next month
        if ($date === false || $date->format(\DateTimeInterface::ATOM) !== $value) {
            throw new \InvalidArgumentException('Date does not have the expected format.', 1796299201);
        }
        return $date;
    }
}
