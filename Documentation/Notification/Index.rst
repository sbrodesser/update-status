..  _notification:

=====================
Notification by email
=====================

The extension doesn't send emails itself. With the system extension
:t3ext:`reports`, the status report
(:guilabel:`Administration > Reports > Status Report`, in TYPO3 v13
:guilabel:`System > Reports`) shows a section "Update Status", and the scheduler
task of the Core sends its warnings and errors by email.

The section shows the support period and warns about missing or outdated data.
Whether a newer release is available is already reported by the Core in the
entry "TYPO3" of the section "TYPO3 System", which asks get.typo3.org each time
the report is opened. The extension doesn't repeat it.

..  _notification-report:

Status report
=============

..  list-table::
    :header-rows: 1
    :widths: 50 20

    *   -   State
        -   Severity
    *   -   Regular support for more than
            :confval:`warningThresholdDays <warning-threshold-days>`
        -   OK
    *   -   Regular support ends within
            :confval:`warningThresholdDays <warning-threshold-days>`
        -   Info
    *   -   Regular support has ended, ELTS is available
        -   Info
    *   -   No data yet, or the data was last fetched
            :ref:`more than a day ago <status-up-to-date>`. The message
            contains the last error, if there was one.
        -   Warning
    *   -   ELTS has ended, or regular support without ELTS, or a
            :ref:`superseded sprint release <status-sprint-releases>` is
            installed
        -   Error

The email of the Core cuts the value of each entry after 30 characters. So the
value is short, e.g. "90 days left", "ELTS until Apr 30, 2030", or "Ended", and
the message below it contains the full text of the backend header, including
:ref:`custom texts <configuration-texts>`. As the reports module shows the
message as HTML, it is escaped: special characters like `&` or `<` appear as
`&amp;` or `&lt;` in the email.

..  _notification-email:

Email
=====

Add the scheduler task :guilabel:`System Status Update` and enter the
recipients. It sends an email if any status report, not only this one, has a
warning or error. This includes an available update, which the Core reports
in the entry "TYPO3".

..  note::
    The task sends an email on every run as long as a problem exists. Run it
    e.g. once a week, not as often as the command
    :ref:`update-status:update <updating-command>`.

    The extension therefore reports a warning only for a problem that an
    administrator can fix, such as missing or outdated data. The approaching
    end of support and the ELTS period are info: only an upgrade to the next
    major version removes them, and they would trigger an email on every run
    for months. The end of support without ELTS is an error.

    In the ELTS period, the Core itself reports each new ELTS release as an
    available update in the entry "TYPO3", even without an ELTS subscription.
    So the task sends an email on every run then, whatever this extension
    reports.

Configure the sender in
:php:`$GLOBALS['TYPO3_CONF_VARS']['MAIL']['defaultMailFromAddress']`.
