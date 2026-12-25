..  _updating:

=================
Updating the data
=================

The data comes from the public API of `get.typo3.org <https://get.typo3.org>`__
and is stored in the TYPO3 registry (database table :sql:`sys_registry`). Only
the command :ref:`update-status:update <updating-command>` fetches the data. By
default, it requests the latest release every three hours and the support
periods once a week, see :ref:`updating-requests`.

..  _updating-command:

Command
=======

..  code-block:: bash

    vendor/bin/typo3 update-status:update

Run it regularly, e.g. every hour, with the scheduler task
:guilabel:`Execute console commands` or as a cron job. It only fetches data that
is outdated, so running it more often than the refresh intervals doesn't send
more requests. All intervals count as passed up to a minute early, so a cron job
that starts a few seconds earlier than the last time doesn't skip a run.

If the API can't be reached, the command fails with exit code 1. It also fails
without sending requests until the :confval:`retryInterval <retry-interval>` has
passed, so the scheduler task stays marked as failed until an update succeeds.
The scheduler module shows the error message.

..  _updating-requests:

Requests
========

The command sends up to three requests. Normally:

..  list-table::
    :header-rows: 1
    :widths: 40 60

    *   -   Request
        -   Sent
    *   -   Latest release of the installed major version
        -   Every three hours, see
            :confval:`releaseRefreshInterval <release-refresh-interval>`
    *   -   Support periods of all major versions
        -   Once a week, see
            :confval:`majorRefreshInterval <major-refresh-interval>`
    *   -   Latest security release
        -   Together with the latest release, but only if an update is available
            whose latest release is no security release, see
            :ref:`status-security-updates`

After a TYPO3 update, the command requests the latest release at its next run,
regardless of the interval. After an upgrade to a new major version, it also
requests the support periods. With
:confval:`fetchSupportedVersions <fetch-supported-versions>`, the latest
releases of the other supported LTS versions are requested as well, one request
each.

After an error, no requests are sent until the
:confval:`retryInterval <retry-interval>` has passed. `--force` requests the
latest release and the support periods at once and ignores this wait time.

..  _updating-troubleshooting:

Troubleshooting
===============

..  _updating-nothing-shown:

The backend shows no status
---------------------------

By default, only administrators see the status, see
:confval:`headerForAllUsers <header-for-all-users>`.

If administrators see "No update data yet", the command has not run
successfully yet: check that the scheduler task or cron job exists and runs.
Run the command manually, which also shows the error if the request fails:

..  code-block:: bash

    vendor/bin/typo3 update-status:update --force

..  _updating-outdated:

The backend shows "Update status unknown"
-----------------------------------------

The data was last fetched :ref:`more than a day ago <status-up-to-date>`:

*   The command doesn't run regularly, e.g. because it was only run manually
    after the installation. Set up the scheduler task or cron job, see
    :ref:`updating-command`.
*   The requests fail, see :ref:`updating-errors`. The scheduler task is marked
    as failed, and the :ref:`status report <notification-report>` shows the
    error.

..  _updating-errors:

The API can't be reached
------------------------

The stored data stays in use, and the next attempt follows after the
:confval:`retryInterval <retry-interval>`. As long as no data is stored, it
follows after 5 minutes. Errors are written to the TYPO3 log.

The scheduler task is marked as failed until an update succeeds. The backend
only shows a warning after a day, as get.typo3.org is sometimes slow for a
short time.

Possible causes:

*   A firewall blocks outgoing requests to get.typo3.org.
*   The server needs a proxy, which is not set in
    :php:`$GLOBALS['TYPO3_CONF_VARS']['HTTP']['proxy']`.
*   The address of the proxy is wrong ("cURL error 5"). Special characters in
    its password, e.g. `#`, `/` or `@`, must be URL-encoded. The error message
    doesn't contain the address, as it can include the password.
*   get.typo3.org is slow. Increase the :confval:`httpTimeout <http-timeout>`.
    Don't forget to use `--force` if the last request was within
    the :confval:`retryInterval <retry-interval>`.

The latest release of the installed major version is requested and stored first.
So an available update is shown even if a later request fails, e.g. the one for
the support periods. The command still fails then and repeats the requests after
the :confval:`retryInterval <retry-interval>`.

If only the request for the latest release fails and none is stored yet,
administrators see :ref:`"Latest version unknown" <display-hints>` instead of
the status.

An answer without a latest release for a major version whose latest release is
already stored counts as an error, too, as a major version doesn't lose its
releases. The stored release stays in use.

..  _updating-privacy:

Transmitted data
================

The requests contain the major version of TYPO3, but no other data about the
site. As with every request, the
server sees the IP address.
