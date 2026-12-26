..  _developer:

=======
PHP API
=======

:php:`Sbrodesser\UpdateStatus\Service\VersionService` provides the fetched data
for other extensions. It is available via dependency injection and only reads
stored data, so it never sends requests itself.

Only this class and the data objects on this page are public API. All other
classes are internal and can change at any time.

..  contents::
    :local:

..  _developer-example:

Example
=======

..  code-block:: php
    :caption: Classes/Controller/MajorVersionController.php

    use Psr\Http\Message\ResponseInterface;
    use Sbrodesser\UpdateStatus\Service\VersionService;
    use TYPO3\CMS\Extbase\Mvc\Controller\ActionController;

    final class MajorVersionController extends ActionController
    {
        public function __construct(
            private readonly VersionService $versionService,
        ) {}

        public function listAction(): ResponseInterface
        {
            $this->versionService->registerPageCache($this->request);
            $majorVersions = $this->versionService->getMajorVersions();
            $this->view->assign('majorVersions', $majorVersions);
            return $this->htmlResponse();
        }
    }

..  code-block:: html
    :caption: Resources/Private/Templates/MajorVersion/List.html

    <f:for each="{majorVersions}" as="majorVersion">
        <f:if condition="{majorVersion.ltsSupport.isActive}">
            <f:then>
                {majorVersion.title}:
                {majorVersion.ltsSupport.remainingDays} days of regular support
            </f:then>
            <f:else>{majorVersion.title}: Support has ended</f:else>
        </f:if>
    </f:for>

..  _developer-methods:

Methods
=======

..  _developer-installed-version:

getInstalledVersion()
---------------------

Returns an :ref:`InstalledVersion <developer-dto-installed-version>`, or
:php:`null` for development versions and before the data has been fetched for
the first time.

..  _developer-major-versions:

getMajorVersions()
------------------

Returns a list of :ref:`MajorVersion <developer-dto-major-version>` objects: all
major versions since TYPO3 7, newest first, including those without support.

..  _developer-latest-releases:

getLatestReleases()
-------------------

Returns the latest releases by major version, newest first:

..  code-block:: php

    // Default: only the installed major version
    [14 => '14.3.12']

    // With fetchSupportedVersions
    [14 => '14.3.12', 13 => '13.4.40', 12 => '12.4.52']

:confval:`fetchSupportedVersions <fetch-supported-versions>` takes effect with
the next update of the data.

..  _developer-page-cache:

registerPageCache($request)
---------------------------

Call this method in frontend plugins that show the data. The cached page then
expires at midnight, when the remaining days change, and is flushed when changed
data is stored.

Call it even if there is no data yet. Otherwise the empty output stays in the
cache after the first update.

..  _developer-dto:

Data objects
============

The classes are in the namespace :php:`Sbrodesser\UpdateStatus\Domain\Dto` and
only have public read-only properties.

..  _developer-dto-installed-version:

InstalledVersion
----------------

:php:`string $version`
    Installed version, e.g. `14.3.10`

:php:`?string $latestRelease`
    Latest release of the same major version, :php:`null` if unknown

:php:`?bool $isUpToDate`
    :php:`null` if unknown, e.g. because the last successful check is too long
    ago

:php:`?SupportPeriod $support`
    Regular support of the installed version, also in the ELTS period: the
    extension can't tell whether there is an ELTS contract. The ELTS period is
    in :ref:`MajorVersion <developer-dto-major-version>` :php:`$eltsSupport`.
    :php:`null` if no end of support is known, e.g. for 14.2.0, as get.typo3.org
    only provides it for LTS versions

:php:`?bool $isMissingSecurityFixes`
    Whether a newer release with security fixes is available, also if it lies
    between the installed and the latest release, see
    :ref:`status-security-updates`. The type of the latest release alone
    doesn't tell this. :php:`false` if the installed version is up to date,
    :php:`null` if unknown, e.g. because the last successful check is too long
    ago. If security fixes were already missing then, it stays :php:`true`

..  _developer-dto-major-version:

MajorVersion
------------

:php:`int $number`
    Major version, e.g. `14`

:php:`string $title`
    Title from get.typo3.org, e.g. `TYPO3 14 LTS`

:php:`?string $ltsVersion`
    LTS version, e.g. `14.3`, :php:`null` before the LTS release

:php:`SupportPeriod $ltsSupport`
    Free support, until the end of the priority bugfixes

:php:`?SupportPeriod $eltsSupport`
    Paid support after that, :php:`null` without ELTS

..  _developer-dto-support-period:

SupportPeriod
-------------

:php:`\DateTimeImmutable $endDate`
    Last day with support

:php:`bool $isActive`
    Still :php:`true` on the last day

:php:`int $remainingDays`
    Calendar days until `$endDate`, 0 on the last day. Negative afterwards:
    `-376` means that support ended 376 days ago
