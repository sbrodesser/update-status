<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Configuration;

/**
 * Where the status is shown in the backend, setting "backendDisplay".
 *
 * @internal
 */
enum BackendDisplay: string
{
    case Header = 'header';
    case Dropdown = 'dropdown';
    case Both = 'both';
    case None = 'none';
}
