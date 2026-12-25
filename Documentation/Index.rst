..  _start:

=============
Update Status
=============

:Extension key:
    update_status

:Package name:
    sbrodesser/update-status

:Language:
    en

:Author:
    Serjosha Brodesser

:License:
    GPL-2.0-or-later

----

..  important::
    **No replacement for the security bulletins:** This extension is a
    reminder, not a security alert. It usually takes a few hours until it shows
    a new security release, or longer if the requests fail, and it doesn't
    report vulnerabilities in third-party extensions at all. Subscribe to the
    `TYPO3 Security Bulletins
    <https://typo3.org/community/teams/security>`__ and act on them right away.
    :ref:`Details <status-delay>`

    **Beta:** How the extension determines updates, security releases, and
    support periods has not been reviewed by a member of the TYPO3 Core or
    Security Team yet. Feedback is welcome in the `issue tracker
    <https://github.com/sbrodesser/update-status/issues>`__.

Updates are important, but they can be easily forgotten (or ignored): a site
keeps working without them, and only the status report of the Core
(:guilabel:`Administration > Reports > Status Report`, in TYPO3 v13
:guilabel:`System > Reports`) shows that one is available, if someone opens it.
It doesn't show when support ends until it has ended.

The Update Status extension (update_status) acts as a friendly reminder to keep
things up to date. It shows in the backend header on every page whether an
update is available and how long the installed version is still supported. It
also adds the support period to the :ref:`status report <notification-report>`.

..  figure:: /Images/BackendHeader.png
    :alt: Backend header with version, update status, and support

    Example of the update status and remaining support next to the TYPO3
    version.

By default, only administrators see the status. It can be
:confval:`shown to all backend users <header-for-all-users>` as well.

Other extensions can use the data via a :ref:`PHP API <developer>`.

----

**Table of contents**

..  toctree::
    :maxdepth: 2
    :titlesonly:

    Installation/Index
    Display/Index
    Status/Index
    Configuration/Index
    Updating/Index
    Notification/Index
    Developer/Index
