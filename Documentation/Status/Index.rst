..  _status:

============================
How the status is determined
============================

This page explains the rules behind the :ref:`status display <display>`.

..  contents::
    :local:

..  _status-phases:

Support phases
==============

TYPO3 maintains each LTS version in two phases: during the *regular updates*,
releases contain bugfixes and security fixes, during the following *priority
bugfixes* only security fixes and fixes of critical bugs. Together, they form
the regular support of the LTS version, which may be followed by paid
:ref:`ELTS <status-elts>`.

"Days of updates" counts until the end of the priority bugfixes, as the
installation receives free updates until then.

..  _status-up-to-date:

Up to date
==========

"Up to date" is shown if the latest release of the installed major version is
installed and the version has regular support. The time of the last successful
request is shown in a :ref:`tooltip in the header <display-last-check>` and as
a :ref:`separate entry in the dropdown <display-dropdown>`, as a newer release
may have been :ref:`published since then <status-delay>`. The latest
:ref:`sprint release <status-sprint-releases>` before the LTS version is shown
as up to date as well, although no end of support is known for it.

It is not shown once the regular support has ended. Otherwise an unsupported
version with its last available update installed would get a green icon as
well until the first ELTS version is released. In the ELTS period, the
extension can't tell for sure whether the installation receives ELTS releases
or not. Therefore an available update is always shown, regardless of its type.

If the data was last fetched more than a day ago, the backend shows "Update
status unknown" instead, whether the command doesn't run or the requests fail.
With a :confval:`releaseRefreshInterval <release-refresh-interval>` of more than
12 hours, this happens after two intervals. See :ref:`updating-outdated` for the
causes.

This also replaces an available update without security fixes: a security
release may have been published since the last check, just as if the installed
version was up to date then. Whoever postponed the update on purpose sees that
this decision is based on outdated data. The update is still mentioned in the
tooltip and in the dropdown.

An update with security fixes stays red, as they are missing in any case. The
same applies to an update that could not be checked for security fixes yet.

..  _status-delay:

Delay of new releases
=====================

The status is as old as the last successful request. If a release is published
after that, the backend keeps showing "Up to date" although an update, possibly
with security fixes, is available. The time of the last successful request shows
how old the status is:

*   **Normally** up to three hours, plus the time until the next run of the
    command.
*   **If the requests fail or the command doesn't run,** up to a day. After
    that, "Update status unknown" is shown.
*   **With a longer** :confval:`releaseRefreshInterval
    <release-refresh-interval>`\ **,** up to this interval, plus the time until
    the next run. If the requests fail, up to twice this interval, at least a
    day.

The header is only updated when the backend is loaded, so a tab that stays open
keeps showing the old status and its time.

For a severe vulnerability, this can be too long. A shorter interval reduces the
delay to one or two hours, but someone still has to open the backend to see the
update. The extension also only checks the TYPO3 core, not the installed
extensions.

So it doesn't replace the `TYPO3 Security Bulletins
<https://typo3.org/community/teams/security>`__, which cover the core and
extensions. Subscribe to them and act on them right away.

..  _status-security-updates:

Security updates
================

Like the status report of the TYPO3 core, the extension shows an available
update in orange and only turns it red if the installation misses security
fixes. A release with bugfixes only is no emergency, and if every update were
red, the warning would lose its meaning.

The type of the latest release alone doesn't tell whether security fixes are
missing. It only says whether this release itself is a security release:

..  code-block:: text

    13.4.41  regular   latest release
    13.4.40  security
    13.4.39  regular   installed

Here the latest release is a regular one, but the installation also misses the
security fixes of 13.4.40. So if an update is available, the extension checks
whether any release since the installed one contains security fixes, as the
core does:

*   **The latest release is a security release:** red. The type is part of the
    latest release, so no further request is needed.
*   **The latest release is a regular one:** the command
    :ref:`update-status:update <updating-command>` fetches the latest security
    release each time it fetches the latest release, as get.typo3.org can
    correct the type of a release. Red if the installed version is older
    than the latest security release, otherwise orange.

Without an update, no security release is needed.

The extension relies on the types that get.typo3.org lists. They are rarely
wrong, but 11.5.0, for example, is listed as a regular release although it fixed
vulnerabilities. Orange is therefore no guarantee that an update contains no
security fixes.

As long as the latest security release is unknown, e.g. because the request
failed, the update is shown in red. In case of doubt, the warning is stronger.
The tooltip in the header and the message in the dropdown then say that this
could not be checked yet.

The release numbers don't tell whether a release lies between the installed
and the latest one, as TYPO3 skips numbers: there is no 13.4.38. The list of all
releases of a major version would answer the question with one request, but it
contains every release with checksums: about 10 to 30 KB per major version and
day, growing with each release, instead of about 0.5 KB for the latest release.

..  _status-elts:

ELTS
====

ELTS (`Extended Long Term Support
<https://typo3.com/services/extended-support-elts>`__) is paid support by
TYPO3 GmbH after the end of regular support of an LTS version. ELTS releases
are only available with an ELTS contract.

The extension can't see whether an installation has a contract, and the
installed release doesn't tell reliably either: a regular release can fix a
severe vulnerability during the ELTS period, a new installation may not have
installed an ELTS release yet, and a contract may have ended. Remaining days
until the end of ELTS would promise support that may not exist, and "No more
security updates" would be wrong for installations with a contract. So instead
of the remaining days, the extension shows until when ELTS is available.
"Up to date" is left out in this period, even if the latest release is
installed, but an available update is still shown.

..  _status-sprint-releases:

Sprint releases
===============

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

..  _status-release-unknown:

Latest version unknown
======================

If the support data is stored but the latest release of the installed major
version is not, administrators see the hint :ref:`"Latest version unknown"
<display-hints>` instead of the status. The remaining support alone would
suggest that everything is fine, so it is not shown then. If the support has
ended, the warning "This system no longer receives security updates!" is shown
in addition to the hint, as it applies whatever the latest release is.

The command :ref:`update-status:update <updating-command>` fetches the latest
release and the support data with separate requests and stores each result
separately. get.typo3.org is often slow, so the request for the latest release
may :ref:`time out <updating-errors>` although the one for the support data
succeeds. This happens in two situations:

*   **On the first run:** the support data is stored, but the latest release has
    never been fetched.
*   **After an upgrade to a new major version,** e.g. from 13 to 14: the stored
    latest release belongs to the old major version, and the one of the new
    major version is still missing.

The display stays until a later run fetches the latest release. After an error,
the next attempt follows after the :confval:`retryInterval <retry-interval>`, on
the first run already after 5 minutes. If the warning doesn't go away, run the
command manually to see the error, and increase the :confval:`httpTimeout
<http-timeout>` if the request times out. As long as a latest release is stored,
a failed request doesn't cause this warning: the stored data stays in use.
