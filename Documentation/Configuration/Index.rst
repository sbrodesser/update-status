..  _configuration:

=============
Configuration
=============

All settings are optional. Invalid values are replaced by the default, numbers
outside the allowed range by the nearest limit. Change the settings in the
backend module :guilabel:`Settings` under :guilabel:`Extension Configuration`,
or in :file:`config/system/additional.php`:

..  code-block:: php
    :caption: config/system/additional.php

    $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['update_status']['backendDisplay']
        = 'both';

..  contents::
    :local:

..  _configuration-backend:

Backend
=======

..  confval:: backendDisplay
    :name: backend-display
    :type: string
    :default: `header`

    Where the status is shown:

    `header`
        Next to the TYPO3 version in the backend header
    `dropdown`
        In the system information dropdown, which only administrators can see
    `both`
        In the header and the dropdown
    `none`
        Not at all, e.g. if only the :ref:`PHP API <developer>` is used

..  confval:: showRemainingDays
    :name: show-remaining-days
    :type: boolean
    :default: `1`

    Shows the remaining days of updates until the end of the :ref:`priority
    bugfixes <status-phases>` of the TYPO3 version, and the :ref:`end of ELTS
    <status-elts>` after that.

    The warning after the end of support is always shown.

..  confval:: headerForAllUsers
    :name: header-for-all-users
    :type: boolean
    :default: `0`

    Shows the status in the header to all backend users instead of
    administrators only.

..  confval:: warningThresholdDays
    :name: warning-threshold-days
    :type: integer
    :default: `90`

    From this number of remaining days, the icon is orange instead of green.

    The :ref:`status report <notification-report>` shows these days as info,
    not as a warning, so they don't trigger an email.

..  _configuration-texts:

Texts
=====

Leave a text empty to use the translated text of the extension. A custom text is
the same in all backend languages. It is shown as plain text, HTML is not
interpreted. Texts with more than 200 characters are ignored.

..  confval:: upToDateText
    :name: up-to-date-text
    :type: string
    :default: (empty)

    Replaces "Version up to date".

..  confval:: outdatedText
    :name: outdated-text
    :type: string
    :default: (empty)

    Replaces "Update %s available". `%s` is the latest release.

..  confval:: remainingDaysText
    :name: remaining-days-text
    :type: string
    :default: (empty)

    Replaces "%d days of updates". `%d` is the number of days.

..  confval:: warningText
    :name: warning-text
    :type: string
    :default: (empty)

    Replaces "This system no longer receives security updates!". `%s` is the
    major version.

..  confval:: eltsText
    :name: elts-text
    :type: string
    :default: (empty)

    Replaces "Paid ELTS support available until %s". `%s` is the last day of
    ELTS in the format of the backend user's language.

..  _configuration-update:

Fetching the data
=================

When which request is sent is described in :ref:`updating-requests`.

..  confval:: fetchSupportedVersions
    :name: fetch-supported-versions
    :type: boolean
    :default: `0`

    Also fetches the latest releases of the other LTS versions with support or
    ELTS, with one more request for each of them. Only needed by other
    extensions that :ref:`show these releases <developer-latest-releases>`.

..  confval:: releaseRefreshInterval
    :name: release-refresh-interval
    :type: integer
    :default: `86400`

    Seconds after which the latest releases are outdated. Default: one day,
    minimum: one hour (3600), maximum: one week (604800). The status is shown
    as unknown if no data was fetched for twice this interval, at least for a
    week.

..  confval:: majorRefreshInterval
    :name: major-refresh-interval
    :type: integer
    :default: `604800`

    Seconds after which the support periods are outdated. Default: one week,
    minimum: one day (86400), maximum: 30 days (2592000).

..  confval:: retryInterval
    :name: retry-interval
    :type: integer
    :default: `3600`

    Seconds to wait after a failed request. Default: one hour, minimum: 5
    minutes (300), maximum: one day (86400). As long as no data is stored, e.g.
    after the installation, the wait time is 5 minutes.

..  _configuration-api:

API of get.typo3.org
====================

These settings only need to be changed if the data comes from another address,
e.g. a mirror in the internal network.

An invalid address or path is replaced by its default. The update writes a
warning to the TYPO3 log, and the :ref:`status report <notification-report>`
shows a warning that names the setting.

..  confval:: apiBaseUrl
    :name: api-base-url
    :type: string
    :default: `https://get.typo3.org/api/v1/`

    Only HTTPS addresses. Write internationalized domain names in their
    Punycode form (`xn--…`).

..  confval:: majorEndpoint
    :name: major-endpoint
    :type: string
    :default: `major/`

    Path of the major versions, relative to the base URL.

..  confval:: latestReleaseEndpoint
    :name: latest-release-endpoint
    :type: string
    :default: `major/{major}/release/latest`

    Path of the latest release, with the same rules as `majorEndpoint`.
    `{major}` is replaced by the major version and must be part of the path.
    If the path answers HTTP 404 for all requested major versions, the update
    fails with an error, as the path is wrong. Only a major version that
    get.typo3.org does not list yet, e.g. an installed development version,
    may have no release.

..  confval:: latestSecurityReleaseEndpoint
    :name: latest-security-release-endpoint
    :type: string
    :default: `major/{major}/release/latest/security`

    Path of the latest security release, with the same rules as
    `latestReleaseEndpoint`. It is only requested if an update is available
    whose latest release is no security release, and then once per latest
    release, see :ref:`status-security-updates`. If the path answers HTTP 404,
    the update fails with an error.

..  confval:: httpTimeout
    :name: http-timeout
    :type: integer
    :default: `20`

    Timeout per request in seconds, 30 at most.
