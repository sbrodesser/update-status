..  _configuration:

=============
Configuration
=============

All settings are optional. Invalid values are replaced by the default. This
includes negative numbers and, except for :confval:`warningThresholdDays
<warning-threshold-days>`, 0. Other numbers outside the allowed range are
replaced by the nearest limit. Change the settings in the backend module
:guilabel:`Settings` under :guilabel:`Extension Configuration`, or in
:file:`config/system/additional.php`:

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

    Shows the remaining days of regular support until the end of the
    :ref:`priority bugfixes <status-phases>` of the TYPO3 version, and the
    :ref:`end of ELTS <status-elts>` after that.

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

    Replaces "Up to date". The time of the last successful request is always
    shown as well: in the header as a :ref:`tooltip <display-last-check>`, in
    the dropdown as a separate entry.

..  confval:: outdatedText
    :name: outdated-text
    :type: string
    :default: (empty)

    Replaces "Update %s available". `%s` is the latest release. Whether the
    update contains security fixes and the time of the last successful request
    are always shown as well: in the header as a :ref:`tooltip
    <display-last-check>`, in the dropdown below the text and as a separate
    entry.

..  confval:: remainingDaysText
    :name: remaining-days-text
    :type: string
    :default: (empty)

    Replaces "%d days of regular support". `%d` is the number of days.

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

The data comes from the API of get.typo3.org. When which request is sent is
described in :ref:`updating-requests`. If the server needs a proxy for outgoing
requests, set it in :php:`$GLOBALS['TYPO3_CONF_VARS']['HTTP']['proxy']`.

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
    :default: `10800`

    Seconds after which the latest releases are outdated. Default: three hours,
    minimum: one hour (3600), maximum: one week (604800). The status is shown
    as unknown if no data was fetched for twice this interval, at least for a
    day.

    Before version 0.12.0, the default was one day (86400). TYPO3 stores the
    settings, so existing installations keep this value until it is changed.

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

    Seconds to wait after a failed request. Default: one hour, minimum: five
    minutes (300), maximum: one day (86400). As long as no data is stored, e.g.
    after the installation, the wait time is five minutes.

..  confval:: httpTimeout
    :name: http-timeout
    :type: integer
    :default: `20`

    Timeout per request in seconds, 30 at most.
