..  _display:

==============
Status display
==============

The backend header shows up to two pieces of information next to the TYPO3
version: the update status and the remaining support period in days.
The color of the icon shows whether something needs to be done:

*   Green: everything is fine
*   Orange: needs attention soon, e.g. an update without security fixes, or the
    status is unknown
*   Red: action required
*   Blue: neutral or undecidable, see
    :ref:`Remaining support <remaining-support>`

..  _display-update:

Update status
=============

..  list-table::
    :header-rows: 1
    :widths: 45 55

    *   -   Display
        -   Meaning
    *   -   ..  image:: /Images/StateUpToDate.png
                :alt: Green icon: Up to date, followed by an info icon
                :width: 109px
        -   The latest release is installed and the version has regular
            support. :ref:`Details <status-up-to-date>`. The info icon
            shows the :ref:`time of the last check <display-last-check>`.
    *   -   ..  image:: /Images/StateOutdated.png
                :alt: Red icon: Update 14.3.13 available, with info icon
                :width: 197px
        -   A newer release of the installed major version with
            :ref:`security fixes <status-security-updates>` is available, or
            it is unknown whether it contains any. The info icon tells which of
            them applies.
    *   -   ..  image:: /Images/StateOutdatedWithoutSecurityFixes.png
                :alt: Orange icon: Update 14.3.13 available, with info icon
                :width: 197px
        -   Newer releases of the installed major version are available, but
            none of them is listed as a :ref:`security release
            <status-security-updates>`.
    *   -   ..  image:: /Images/StateUnknown.png
                :alt: Orange icon: Update status unknown
                :width: 333px
        -   The last successful check is :ref:`too long ago
            <status-up-to-date>`, and no missing security fixes were known then.
            If an update was already available, an info icon shows it.

..  _display-last-check:

New releases appear :ref:`with a delay <status-delay>`. "Up to date" and "Update
… available" with the info icon therefore show the time of the last successful
request in a tooltip, on hover, on touch, or with the keyboard:

..  figure:: /Images/UpToDateTooltip.png
    :alt: Tooltip of the info icon with date and time of the last check
    :width: 486px

If an update is available, the tooltip also tells whether it contains security
fixes. This includes all releases since the installed one, see
:ref:`status-security-updates`:

*   **Red:** "This update contains security fixes."
*   **Orange:** "This update contains bug fixes."
*   **Red, until the check succeeds:** "It could not be checked yet whether this
    update contains security fixes."

..  figure:: /Images/UpdateTooltip.png
    :alt: Tooltip of an update: security fixes and time of the last check
    :width: 500px

Development versions such as `15.0.0-dev` have no status. Dates are shown in
the format of the backend user's language, e.g. "Apr 30, 2030" in English or
"30.04.2030" in German. The texts can be changed in the :ref:`extension
configuration <configuration-texts>`. The screenshots are from TYPO3 v14. In
v13, the icons look slightly different.

How each state is determined, e.g. for security updates, ELTS, or sprint
releases, is explained in :ref:`How the status is determined <status>`.

..  _display-support:

Remaining support
=================

The days count until the installation stops receiving free updates, see
:ref:`support phases <status-phases>`.

..  list-table::
    :header-rows: 1
    :widths: 45 55

    *   -   Display
        -   Meaning
    *   -   ..  image:: /Images/StateSupport.png
                :alt: Green icon: 933 days of updates
                :width: 153px
        -   The installed version has regular support.
    *   -   ..  image:: /Images/StateSupportEnding.png
                :alt: Orange icon: 60 days of updates
                :width: 146px
        -   Regular support ends in 90 days or less. The number of days can be
            changed with
            :confval:`warningThresholdDays <warning-threshold-days>`.
    *   -   ..  image:: /Images/StateElts.png
                :alt: Blue icon: Paid ELTS support available until Jun 30, 2032
                :width: 310px
        -   Regular support has ended, but paid :ref:`ELTS <status-elts>` is
            still available for the major version.
    *   -   ..  image:: /Images/StateSupportEnded.png
                :alt: Red icon: This system no longer receives security updates!
                :width: 326px
        -   ELTS has ended as well, or there is none for the major version.
            Upgrade to a newer major version. Also shown for a
            :ref:`superseded minor version <status-sprint-releases>`.

..  _display-hints:

Hints for administrators
========================

If the status can't be determined, administrators see an orange icon with a
hint instead. Other backend users see nothing, even with
:confval:`headerForAllUsers <header-for-all-users>`.

..  list-table::
    :header-rows: 1
    :widths: 45 55

    *   -   Display
        -   Meaning
    *   -   ..  image:: /Images/StateNoData.png
                :alt: Orange icon: No update data yet
                :width: 431px
        -   The command :ref:`update-status:update <updating-command>` has not
            fetched the data yet, see :ref:`troubleshooting
            <updating-nothing-shown>`.
    *   -   ..  image:: /Images/StateReleaseUnknown.png
                :alt: Orange icon: Latest version unknown
                :width: 513px
        -   The support data is stored, but the latest release of the installed
            major version is not, e.g. because the request :ref:`timed out
            <updating-errors>`. If the support has ended, the red warning about
            it is shown as well. :ref:`Details <status-release-unknown>`

The full texts are "No update data yet: schedule the command
update-status:update" and "Latest version unknown: check the command
update-status:update and the log".

..  _display-dropdown:

System information dropdown
===========================

With :confval:`backendDisplay <backend-display>` set to `dropdown` or `both`,
the system information dropdown shows:

*   **Latest version:** the latest release, with "Up to date" if it is
    installed and supported. In TYPO3 v14, an available update is marked in red
    or orange, as in the header, and an unknown status in orange. TYPO3 v13
    doesn't mark entries. Without regular support, the latest release has no
    mark.
*   **Last check:** the time of the last successful request. Only shown together
    with "Up to date" or an available update.
*   **Support:** the remaining days, marked as a warning from 90 days, and the
    end of ELTS after the end of regular support. Not shown if the latest
    release is unknown.
*   An error message if an update with security fixes is available, or if it is
    unknown whether it contains any.
*   A warning if only an update without security fixes is available.
*   Both messages also tell whether the update contains security fixes, like the
    tooltip in the header.
*   A warning if the update status is unknown, with the update that was already
    available at the last check, if any.
*   An error message after the end of ELTS, or of regular support without ELTS,
    and for superseded sprint releases.
*   A warning as long as no data has been fetched, or if the latest release is
    unknown.
