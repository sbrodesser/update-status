..  _notification:

=====================
Notification by email
=====================

The extension doesn't send emails itself. With the system extension
:t3ext:`reports`, the status report (:guilabel:`System > Reports > Status`)
shows a section "Update Status", and the scheduler task of the core sends its
warnings and errors by email.

..  _notification-report:

Status report
=============

..  list-table::
    :header-rows: 1
    :widths: 50 20

    *   -   State
        -   Severity
    *   -   The latest release is installed and supported
        -   OK
    *   -   Regular support for more than
            :confval:`warningThresholdDays <warning-threshold-days>`
        -   OK
    *   -   Regular support has ended, ELTS is available
        -   Info
    *   -   A newer release of the installed major version is available
        -   Warning
    *   -   Regular support ends within
            :confval:`warningThresholdDays <warning-threshold-days>`
        -   Warning
    *   -   No data yet, or the last successful check is more than
            :ref:`a week ago <updating-errors>`
        -   Warning
    *   -   An :ref:`API setting <configuration-api>` is invalid and replaced
            by its default
        -   Warning
    *   -   ELTS has ended, or regular support without ELTS, or a
            :ref:`superseded sprint release <display-sprint-releases>` is
            installed
        -   Error

After the end of regular support, "Version up to date" is not reported, as in
the :ref:`backend header <display-support>`.

The email of the core cuts the value of each entry after 30 characters. So the
value is short, e.g. "90 days left", "ELTS until Apr 30, 2030" or "Ended", and
the message below it contains the full text of the backend header, including
:ref:`custom texts <configuration-texts>`. As the reports module shows the
message as HTML, it is escaped: special characters like `&` or `<` appear as
`&amp;` or `&lt;` in the email.

..  _notification-email:

Email
=====

Add the scheduler task :guilabel:`System Status Update` and enter the
recipients. It sends an email if any status report, not only this one, has a
warning or error.

..  note::
    The task sends an email on every run as long as a problem exists. Run it
    e.g. once a week, not as often as the command
    :ref:`update-status:update <updating-command>`.

Configure the sender in
:php:`$GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress']`.
