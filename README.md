# Update Status

[![TYPO3 13](https://img.shields.io/badge/TYPO3-13-orange.svg)](https://get.typo3.org/version/13)
[![TYPO3 14](https://img.shields.io/badge/TYPO3-14-orange.svg)](https://get.typo3.org/version/14)
[![CI](https://github.com/sbrodesser/update-status/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/sbrodesser/update-status/actions/workflows/ci.yml)
[![Coverage Status](https://coveralls.io/repos/github/sbrodesser/update-status/badge.svg?branch=main)](https://coveralls.io/github/sbrodesser/update-status?branch=main)
[![Total downloads](https://img.shields.io/packagist/dt/sbrodesser/update-status)](https://packagist.org/packages/sbrodesser/update-status)
[![License](https://img.shields.io/github/license/sbrodesser/update-status)](LICENSE)

Shows the latest TYPO3 update and the remaining support period for the currently installed TYPO3 version in the backend and provides the data via API.

## Installation

```bash
composer require sbrodesser/update-status
```

Or install the extension `update_status` from the [TYPO3 Extension Repository](https://extensions.typo3.org/extension/update_status).

## Use the data in other extensions

Inject `Sbrodesser\UpdateStatus\Service\VersionService`. It only reads the stored data and never sends requests itself.

The data comes from [get.typo3.org](https://get.typo3.org). It is updated when someone opens the backend, or with the command `vendor/bin/typo3 update-status:update`.

| Method | Returns |
|---|---|
| `getInstalledVersion()` | Installed version, latest release and support period, or `null` for development versions and before the first update of the data |
| `getMajorVersions()` | All major versions since TYPO3 7 with their LTS and ELTS support, newest first |
| `getLatestReleases()` | Latest releases by major version, e.g. `[14 => '14.3.12']` |
| `registerPageCache($request)` | Nothing. Renews cached frontend pages at midnight and when the data changes |

Example for a frontend plugin:

```php
public function listAction(): ResponseInterface
{
    $this->versionService->registerPageCache($this->request);
    $this->view->assign('majorVersions', $this->versionService->getMajorVersions());
    return $this->htmlResponse();
}
```

```html
<f:for each="{majorVersions}" as="majorVersion">
    <f:if condition="{majorVersion.ltsSupport.isActive}">
        <p>{majorVersion.title}: {majorVersion.ltsSupport.remainingDays} more days of support</p>
    </f:if>
</f:for>
```

By default, `getLatestReleases()` only contains the installed major version. To get the other LTS versions with support or ELTS as well, enable `fetchSupportedVersions` in the extension configuration. This takes one more small request per day for each of them.

## Compatibility

| Extension | TYPO3 | PHP |
|---|---|---|
| 1.x | 13.4 LTS, 14.3 | 8.2 – 8.5 |

## License

GPL-2.0-or-later, see [LICENSE](LICENSE).
