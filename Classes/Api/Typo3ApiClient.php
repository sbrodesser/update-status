<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Api;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Utils;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * @internal
 */
readonly class Typo3ApiClient
{
    private const MAX_RESPONSE_BYTES = 1048576;

    public function __construct(
        private RequestFactory $requestFactory,
        private ExtensionSettings $settings,
    ) {}

    /**
     * @return list<array<mixed>>
     */
    public function fetchMajorVersions(): array
    {
        $data = $this->get($this->settings->majorEndpoint) ?? throw new ApiException('Major versions not found.', 1764504101);

        $majorVersions = array_values(array_filter($data, is_array(...)));
        if ($majorVersions === [] || count($majorVersions) !== count($data)) {
            throw new ApiException('Response is no list of major versions.', 1796299203);
        }
        return $majorVersions;
    }

    /**
     * @return array<mixed>|null Null if the major version has no release
     */
    public function fetchLatestRelease(string $majorVersion): ?array
    {
        $endpoint = str_replace('{major}', rawurlencode($majorVersion), $this->settings->latestReleaseEndpoint);
        $data = $this->get($endpoint);
        // some endpoints, e.g. major/{major}/release/latest/security, answer with an empty list instead of HTTP 404
        return $data === [] ? null : $data;
    }

    /**
     * @return array<mixed>|null Null if the release is unknown
     */
    public function fetchRelease(string $version): ?array
    {
        $endpoint = str_replace('{version}', rawurlencode($version), $this->settings->releaseEndpoint);
        return $this->get($endpoint);
    }

    /**
     * @return array<mixed>|null
     */
    private function get(string $endpoint): ?array
    {
        $url = $this->settings->apiBaseUrl . $endpoint;
        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'timeout' => $this->settings->httpTimeout,
                'connect_timeout' => $this->settings->httpTimeout,
                'http_errors' => false,
                'allow_redirects' => false,
                'headers' => ['Accept' => 'application/json'],
                // Guzzle aborts the request if the sink does not take all data
                'sink' => new DroppingStream(Utils::streamFor(), self::MAX_RESPONSE_BYTES),
            ]);
        } catch (GuzzleException|\InvalidArgumentException $exception) {
            $message = sprintf('Request to "%s" failed: %s', $url, $exception->getMessage());
            throw new ApiException($message, 1796134225, $exception);
        }

        $statusCode = $response->getStatusCode();
        if ($statusCode === 404) {
            return null;
        }
        if ($statusCode !== 200) {
            throw new ApiException(sprintf('Request to "%s" returned HTTP %d.', $url, $statusCode), 1796134231);
        }

        $body = (string)$response->getBody();
        try {
            $data = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new ApiException(sprintf('Response of "%s" is no valid JSON.', $url), 1796134236, $exception);
        }
        if (!is_array($data)) {
            throw new ApiException(sprintf('Response of "%s" is no JSON object or array.', $url), 1796134269);
        }
        if ($data === [] && !str_starts_with(ltrim($body), '[')) {
            throw new ApiException(sprintf('Response of "%s" is an empty JSON object.', $url), 1796299204);
        }
        return $data;
    }
}
