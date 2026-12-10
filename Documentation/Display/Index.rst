..  _display:

==============
Status display
==============

The backend header shows up to two pieces of information next to the TYPO3
version: the update status and the remaining support period in days.
The color of the icon shows whether something needs to be done:

*   Green: everything is fine
*   Orange: needs attention soon, or the status is unknown
*   Red: action required

The screenshots are from TYPO3 v14. In v13, the icons look slightly different.

..  _display-update:

Update status
=============

..  list-table::
    :header-rows: 1
    :widths: 45 55

    *   -   Display
        -   Meaning
    *   -   ..  image:: /Images/StateUpToDate.png
                :alt: Green icon: Version up to date
                :width: 141px
        -   The latest release is installed.
    *   -   ..  image:: /Images/StateOutdated.png
                :alt: Red icon: Update 14.3.12 available
                :width: 182px
        -   A newer release of the installed major version is available.
    *   -   ..  image:: /Images/StateUnknown.png
                :alt: Orange icon: Update status unknown
                :width: 329px
        -   No update was known at the last successful check, but that is more
            than :ref:`a week ago <updating-errors>`.

"Version up to date" is not shown once the regular :ref:`support
<display-support>` has ended. Otherwise an unsupported version with its last
available update installed would get a green icon as well until the first
ELTS version is released. In the :ref:`ELTS period <display-elts>`, the
extension can't tell for sure whether the installation receives ELTS releases
or not. Therefore an available update is always shown, regardless of its type.

The texts can be changed in the :ref:`extension configuration
<configuration-texts>`.

..  _display-support:

Remaining support
=================

..  list-table::
    :header-rows: 1
    :widths: 45 55

    *   -   Display
        -   Meaning
    *   -   ..  image:: /Images/StateSupport.png
                :alt: Green icon: 937 days of updates
                :width: 152px
        -   The installed version has regular support.
    *   -   ..  image:: /Images/StateSupportEnding.png
                :alt: Orange icon: 60 days of updates
                :width: 145px
        -   Regular support ends in 90 days or less. The number of days can be
            changed with
            :confval:`warningThresholdDays <warning-threshold-days>`.
    *   -   ..  image:: /Images/StateElts.png
                :alt: Blue icon: Paid ELTS support until Apr 30, 2030
                :width: 306px
        -   Regular support has ended, but paid :ref:`ELTS <display-elts>` is
            still available for the major version. "Version up to date" is
            :ref:`left out <display-update>` then.
    *   -   ..  image:: /Images/StateSupportEnded.png
                :alt: Red icon: No more security updates
                :width: 326px
        -   ELTS has ended as well, or there is none for the major version.
            Upgrade to a newer major version. Also shown for a
            :ref:`superseded minor version <display-sprint-releases>`.

The days count until the end of the priority bugfixes. TYPO3 maintains each
LTS version in two phases: during the *regular updates*, releases contain
bugfixes and security fixes, during the following *priority bugfixes* only
security fixes and fixes of critical bugs. "Days of updates" covers both
phases, as the installation receives free updates until the end of the
priority bugfixes. Together, they form the regular support of the LTS version,
which may be followed by paid ELTS.

Dates are shown in the format of the backend user's language, e.g.
"Apr 30, 2030" in English or "30.04.2030" in German.

The texts can be changed in the :ref:`extension configuration
<configuration-texts>`.

..  _display-sprint-releases:

Sprint releases
---------------

Before the LTS version of a major version is released, each sprint release
only gets security updates until the next one, e.g. 14.1 until 14.2. So the
warning "No more security updates" is shown together with the available update
if the installed minor version is older than the LTS version or than the latest
sprint release, e.g. for 14.2.0 once 14.3 LTS is released. ELTS is only
available for the LTS version, so the ELTS notice is not shown for these
versions.

The latest sprint release before the LTS version, e.g. 14.2.0 before 14.3 is
released, shows the update status without remaining support, as no end of
support is known for it.

..  _display-elts:

ELTS
----

ELTS (`Extended Long Term Support
<https://typo3.com/services/extended-support-elts>`__) is paid support by
TYPO3 GmbH after the end of regular support of an LTS version. ELTS releases
are only available with an ELTS contract.

The extension can't see whether an installation has a contract, and the
installed release doesn't tell reliably either: a regular release can fix a
severe vulnerability during the ELTS period, a new installation may not have
installed an ELTS release yet, and a contract may have ended. Remaining days
until the end of ELTS would promise support that may not exist, and "No more
security updates" would be wrong for installations with a contract. So the
extension only shows until when ELTS is available, and "Version up to date" is
left out.

..  _display-no-data:

No data yet
===========

Until the command :ref:`update-status:update <updating-command>` has fetched the
data for the first time, administrators see an orange icon with "No update data
yet: schedule the command update-status:update". Other backend users see
nothing, even with :confval:`headerForAllUsers <header-for-all-users>`.

..  _display-release-unknown:

Latest version unknown
======================

If the support data is stored but the latest release of the installed major
version is not, e.g. because the request :ref:`times out <updating-errors>`,
administrators see an orange icon with "Latest version unknown: check the
command update-status:update and the log". The remaining support alone would
suggest that everything is fine, so it is not shown then. Other backend users
see nothing, even with :confval:`headerForAllUsers <header-for-all-users>`.

..  _display-none:

No display
==========

Nothing is shown for development versions. The remaining support is missing for
the latest :ref:`sprint release <display-sprint-releases>` before the LTS
version, as no end of support is known for it.

..  _display-dropdown:

System information dropdown
===========================

With :confval:`backendDisplay <backend-display>` set to `dropdown` or `both`,
the system information dropdown shows:

*   **Latest version:** the latest release, with "Version up to date" if it is
    installed and supported. If the status is unknown, the entry is marked as a
    warning.
*   **Support:** the remaining days, marked as a warning from 90 days, and the
    end of ELTS after the end of regular support.
*   An error message after the end of ELTS, or of regular support without ELTS,
    and for superseded sprint releases.
*   A warning as long as no data has been fetched, or if the latest release is
    unknown.
