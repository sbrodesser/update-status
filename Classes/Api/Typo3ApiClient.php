<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Api;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\DroppingStream;
use GuzzleHttp\Psr7\Utils;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Exception\ReleaseNotFoundException;

/**
 * @internal
 */
readonly class Typo3ApiClient
{
    private const BASE_URL = 'https://get.typo3.org/api/v1/';
    private const MAJOR_ENDPOINT = 'major/';
    private const LATEST_RELEASE_ENDPOINT = 'major/{major}/release/latest';
    private const LATEST_SECURITY_RELEASE_ENDPOINT = 'major/{major}/release/latest/security';
    private const MAX_RESPONSE_BYTES = 1048576;
    private const PROXY_ERROR = 'cURL error 5:';

    public function __construct(
        // RequestFactory creates a client and thus a connection per request, which takes seconds if the API is slow
        private ClientInterface $httpClient,
        private ExtensionSettings $settings,
    ) {}

    /**
     * @return list<array<mixed>>
     */
    public function fetchMajorVersions(): array
    {
        $data = $this->get(self::MAJOR_ENDPOINT) ?? throw new ApiException('Major versions not found.', 1764504101);

        $majorVersions = array_values(array_filter($data, is_array(...)));
        if ($majorVersions === [] || count($majorVersions) !== count($data)) {
            throw new ApiException('Response is no list of major versions.', 1796299203);
        }
        return $majorVersions;
    }

    /**
     * @return array<mixed>|null Null if the endpoint lists no release for the major version
     * @throws ReleaseNotFoundException
     */
    public function fetchLatestRelease(string $majorVersion): ?array
    {
        return $this->fetchRelease(self::LATEST_RELEASE_ENDPOINT, $majorVersion);
    }

    /**
     * @return array<mixed>|null Null if the major version has no security release
     * @throws ReleaseNotFoundException
     */
    public function fetchLatestSecurityRelease(string $majorVersion): ?array
    {
        return $this->fetchRelease(self::LATEST_SECURITY_RELEASE_ENDPOINT, $majorVersion);
    }

    /**
     * @return array<mixed>|null
     * @throws ReleaseNotFoundException
     */
    private function fetchRelease(string $endpointTemplate, string $majorVersion): ?array
    {
        $endpoint = str_replace('{major}', rawurlencode($majorVersion), $endpointTemplate);
        $data = $this->get($endpoint) ?? throw new ReleaseNotFoundException(
            sprintf('Request to "%s" returned HTTP 404.', self::BASE_URL . $endpoint),
            1796299213,
        );
        // some endpoints, e.g. major/{major}/release/latest/security, answer with an empty list instead of HTTP 404
        return $data === [] ? null : $data;
    }

    /**
     * @return array<mixed>|null
     */
    private function get(string $endpoint): ?array
    {
        $url = self::BASE_URL . $endpoint;
        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => $this->settings->httpTimeout,
                'connect_timeout' => $this->settings->httpTimeout,
                'http_errors' => false,
                'allow_redirects' => false,
                'headers' => ['Accept' => 'application/json'],
                // Guzzle aborts the request if the sink does not take all data
                'sink' => new DroppingStream(Utils::streamFor(), self::MAX_RESPONSE_BYTES),
            ]);
        } catch (GuzzleException|\InvalidArgumentException $exception) {
            throw $this->createTransportException($url, $exception);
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

    /**
     * Older Guzzle versions include the password of the proxy in its error message. As the previous exception is logged
     * as well, it is only added to other errors.
     */
    private function createTransportException(string $url, \Throwable $exception): ApiException
    {
        if (str_starts_with($exception->getMessage(), self::PROXY_ERROR)) {
            $message = sprintf('Request to "%s" failed: %s The proxy can\'t be resolved or its address is invalid.', $url, self::PROXY_ERROR);
            return new ApiException($message, 1798200002);
        }
        return new ApiException(sprintf('Request to "%s" failed: %s', $url, $exception->getMessage()), 1796134225, $exception);
    }
}
