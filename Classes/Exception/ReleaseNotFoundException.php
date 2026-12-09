<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Exception;

/**
 * The latest release endpoint answered HTTP 404: the major version has no release yet, or the endpoint is wrong.
 *
 * @internal
 */
final class ReleaseNotFoundException extends \RuntimeException {}
