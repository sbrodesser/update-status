..  _installation:

============
Installation
============

..  code-block:: bash

    composer require sbrodesser/update-status

Without Composer, install the extension :t3ext:`update_status` from the
TYPO3 Extension Repository.

Only the command :ref:`update-status:update <updating-command>` fetches the
data, the backend never sends requests. Run it regularly with the scheduler task
:guilabel:`Execute console commands` or as a cron job, e.g. every hour. Until it
has run successfully for the first time, administrators see the hint "No update
data yet: schedule the command update-status:update" instead of the status.

Compatibility
=============

=========  ===================  =========
Extension  TYPO3                PHP
=========  ===================  =========
1.x        13.4 LTS, 14.3 LTS   8.2 – 8.5
=========  ===================  =========
