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
final readonly class MajorVersion
{
    /**
     * @param int $number e.g. 14
     * @param string $title e.g. "TYPO3 14 LTS"
     * @param string|null $ltsVersion e.g. "14.3", null before the LTS release
     * @param SupportPeriod|null $eltsSupport Paid support after the end of $ltsSupport, null if there is none
     */
    public function __construct(
        public int $number,
        public string $title,
        public ?string $ltsVersion,
        public SupportPeriod $ltsSupport,
        public ?SupportPeriod $eltsSupport,
    ) {}
}
