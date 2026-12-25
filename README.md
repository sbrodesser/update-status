# Update Status

[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-orange.svg)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg)](https://get.typo3.org/version/14)
[![CI](https://github.com/sbrodesser/update-status/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sbrodesser/update-status/actions/workflows/ci.yml)
[![Coverage Status](https://coveralls.io/repos/github/sbrodesser/update-status/badge.svg?branch=main)](https://coveralls.io/github/sbrodesser/update-status?branch=main)
[![Total downloads](https://img.shields.io/packagist/dt/sbrodesser/update-status)](https://packagist.org/packages/sbrodesser/update-status)
[![License](https://img.shields.io/github/license/sbrodesser/update-status)](LICENSE)

The Update Status extension (`update_status`) shows the latest TYPO3 update and the remaining support period for the installed TYPO3 version in the backend. It provides information about releases and support periods of TYPO3 major versions via a PHP API.

> [!IMPORTANT]
> **No replacement for the security bulletins:** This extension is a reminder, not a security alert. It usually takes a few hours until it shows a new security release, or longer if the requests fail, and it doesn't report vulnerabilities in third-party extensions at all. Subscribe to the [TYPO3 Security Bulletins](https://typo3.org/community/teams/security) and act on them right away.
>
> **Beta:** How the extension determines updates, security releases, and support periods has not been reviewed by a member of the TYPO3 Core or Security Team yet. Feedback is welcome in the [issue tracker](https://github.com/sbrodesser/update-status/issues).

## Why?

Updates are important, but they can be easily forgotten (or ignored): a site keeps working without them, and only the status report of the Core (Administration > Reports > Status Report, in TYPO3 v13 System > Reports) shows that one is available, if someone opens it. It doesn't show when support ends until it has ended.

This extension puts both next to the TYPO3 version in the backend header, where administrators (optionally all backend users) see them on every page, and adds the support period to the status report:

![Backend header with version, update status, and support](https://raw.githubusercontent.com/sbrodesser/update-status/main/Documentation/Images/BackendHeader.png)

*Example of the update status and remaining support next to the TYPO3 version.*

- **Up to date**, with the time of the last successful request in a tooltip, or **Update *x.y.z* available**, in red if security fixes are missing, otherwise in orange
- ***n* days of updates**, after the end of regular support **Paid ELTS support available until *date***, then **This system no longer receives security updates!**

## How it works

1. **Fetch:** The extension asks the public API of [get.typo3.org](https://get.typo3.org) for the support periods of the TYPO3 versions and the latest release of the installed major version. If an update is available and the latest release isn't a security release, it also requests the latest security release.
2. **Store:** The result is saved in the TYPO3 registry (database table `sys_registry`).
3. **Show:** The backend compares the stored data with the installed version.

Only a command fetches the data, the backend never sends requests. Run it regularly, e.g. every hour, with the scheduler task "Execute console commands" or as a cron job:

```bash
vendor/bin/typo3 update-status:update
```

It only sends requests when the stored data is outdated: by default the latest release every three hours and the support periods once a week, with one request each. Until the first successful run, administrators see a hint in the backend instead of the status.

If the API can't be reached, the stored data stays in use and the next attempt follows an hour later, or after five minutes if no data is stored yet. Until an update succeeds, the scheduler task stays marked as failed. After a day without a successful update, whatever the reason, the backend shows a warning instead of "Up to date" or an update without security fixes.

The requests contain the installed TYPO3 major version, but no other data about the site.

## Installation

```bash
composer require sbrodesser/update-status
```

Or install the extension `update_status` from the [TYPO3 Extension Repository](https://extensions.typo3.org/extension/update_status).

Intervals, texts, and the position in the backend can be changed in the extension configuration. All settings are described in the [manual](https://docs.typo3.org/p/sbrodesser/update-status/main/en-us/Configuration/Index.html).

## Notification by email

With the system extension `reports`, the status report (Administration > Reports > Status Report, in TYPO3 v13 System > Reports) shows how long the installed version is supported and warns about missing or outdated data. Whether an update is available is already shown there by the TYPO3 Core. Its scheduler task "System Status Update" sends warnings and errors by email. See the [manual](https://docs.typo3.org/p/sbrodesser/update-status/main/en-us/Notification/Index.html).

## Use the data in other extensions

Inject `Sbrodesser\UpdateStatus\Service\VersionService`. It only reads the stored data and never sends requests itself:

```php
$installedVersion = $this->versionService->getInstalledVersion();
$isUpToDate = $installedVersion?->isUpToDate;
$remainingDays = $installedVersion?->support?->remainingDays;
```

The [manual](https://docs.typo3.org/p/sbrodesser/update-status/main/en-us/Developer/Index.html) describes all methods and data objects, with an example for a frontend plugin.

## Compatibility

TYPO3 13.4 LTS and 14.3 LTS with PHP 8.2–8.5

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
