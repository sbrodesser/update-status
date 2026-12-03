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

Updates are important, but they can be easily forgotten (or ignored): a site
keeps working without them, so nobody notices that one is missing. The end of
support goes unnoticed in the same way.

This extension acts as a friendly reminder to keep things up to date:
it shows in the TYPO3 backend whether an update is missing and how long the
installed version is still supported.

..  figure:: /Images/BackendHeader.png
    :alt: Backend header with version, update status and support

    Update status and remaining support next to the TYPO3 version, as shown on
    December 6th, 2026.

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
    Configuration/Index
    Updating/Index
    Notification/Index
    Developer/Index
