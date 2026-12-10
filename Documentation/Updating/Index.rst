..  _updating:

=================
Updating the data
=================

The data comes from the public API of `get.typo3.org <https://get.typo3.org>`__
and is stored in the TYPO3 registry (database table :sql:`sys_registry`). By
default, the latest release is fetched once a day and the support periods once a
week. If an update without known security fixes is available, the latest
security release is fetched once for each new release, see
:ref:`display-security-updates`.

Only the command :ref:`update-status:update <updating-command>` fetches the
data.

..  _updating-command:

Command
=======

..  code-block:: bash

    vendor/bin/typo3 update-status:update

Run it regularly, e.g. every hour, with the scheduler task
:guilabel:`Execute console commands` or as a cron job. It only fetches data that
is outdated, so running it more often than the refresh intervals doesn't send
more requests.
`--force` fetches everything and ignores the wait time after an error.

If the API can't be reached, the command fails with exit code 1.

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

..  _updating-errors:

The API can't be reached
------------------------

The stored data stays in use, and the next attempt follows after the
:confval:`retryInterval <retry-interval>`. As long as no data is stored, it
follows after 5 minutes. Errors are written to the TYPO3 log.

Possible causes:

*   A firewall blocks outgoing requests to get.typo3.org.
*   The server needs a proxy, which is not set in
    :php:`$GLOBALS['TYPO3_CONF_VARS']['HTTP']['proxy']`.
*   get.typo3.org is slow. Increase the :confval:`httpTimeout <http-timeout>`.

If only the request for the latest release fails, administrators see
:ref:`"Latest version unknown" <display-release-unknown>` instead of the status.

If the last successful check is more than a week old, the backend shows "Update
status unknown" instead of "Version up to date". With a
:confval:`releaseRefreshInterval <release-refresh-interval>` of more than half a
week, this happens after two intervals.

..  _updating-privacy:

Transmitted data
================

The requests contain the major version of TYPO3, but no other data about the
site. As with every request, the
server sees the IP address.
