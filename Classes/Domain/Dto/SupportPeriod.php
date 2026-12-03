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
 * @api
 */
final readonly class SupportPeriod
{
    /**
     * @param \DateTimeImmutable $endDate Last day with support
     * @param int $remainingDays Days until $endDate, 0 on the last day, negative afterwards (days without support)
     */
    public function __construct(
        public \DateTimeImmutable $endDate,
        public bool $isActive,
        public int $remainingDays,
    ) {}
}
