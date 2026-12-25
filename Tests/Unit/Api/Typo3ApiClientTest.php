<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Api;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Http\Message\StreamInterface;
use Sbrodesser\UpdateStatus\Api\Typo3ApiClient;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use Sbrodesser\UpdateStatus\Exception\ReleaseNotFoundException;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class Typo3ApiClientTest extends UnitTestCase
{
    private ClientInterface&Stub $httpClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->httpClient = self::createStub(ClientInterface::class);
    }

    #[Test]
    public function requestUsesTheApiOfGetTypo3OrgAndReturnsTheDecodedData(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $this->httpClient = $httpClient;
        $httpClient->expects($this->once())->method('request')->with(
            'GET',
            'https://get.typo3.org/api/v1/major/13/release/latest',
            self::callback(static fn(array $options): bool => $options['headers'] === ['Accept' => 'application/json']
                && $options['http_errors'] === false
                && ($options['allow_redirects'] ?? null) === false
                && $options['timeout'] === 5),
        )->willReturn($this->createResponse(200, '{"version":"13.4.20"}'));

        self::assertSame(['version' => '13.4.20'], $this->createSubject()->fetchLatestRelease('13'));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function invalidResponseDataProvider(): array
    {
        return [
            'server error' => [500, '{}'],
            'redirect' => [301, ''],
            'invalid JSON' => [200, '{"version":'],
            'JSON scalar' => [200, '"13.4.20"'],
        ];
    }

    #[Test]
    #[DataProvider('invalidResponseDataProvider')]
    public function requestThrowsApiExceptionOnInvalidResponses(int $statusCode, string $body): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse($statusCode, $body));

        $this->expectException(ApiException::class);
        $this->createSubject()->fetchLatestRelease('13');
    }

    #[Test]
    public function requestWrapsTransportErrorsInApiException(): void
    {
        $previous = new ConnectException('Connection refused', new Request('https://api.example.org/', 'GET'));
        $this->httpClient->method('request')->willThrowException($previous);

        try {
            $this->createSubject()->fetchLatestRelease('13');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame($previous, $exception->getPrevious());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function proxyErrorDataProvider(): iterable
    {
        yield 'invalid port' => ["cURL error 5: Unsupported proxy syntax in 'http://user:my#s3cr3t@proxy:8080': Port number was not a decimal number"];
        yield 'older libcurl' => ['cURL error 5: Could not resolve proxy: s3cr3t@proxy'];
    }

    /**
     * Older Guzzle versions don't remove the password from the message. It is stored, logged and sent by email. The
     * previous exception would be logged as well.
     */
    #[Test]
    #[DataProvider('proxyErrorDataProvider')]
    public function passwordOfTheProxyIsNotPartOfTheError(string $message): void
    {
        $this->httpClient->method('request')->willThrowException(new ConnectException($message, new Request('https://api.example.org/', 'GET')));

        try {
            $this->createSubject()->fetchLatestRelease('13');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertStringContainsString('cURL error 5:', $exception->getMessage());
            self::assertStringNotContainsString('s3cr3t', (string)$exception);
        }
    }

    #[Test]
    public function requestWrapsMalformedUrlErrorsInApiException(): void
    {
        $previous = new MalformedUriException('Unable to parse URI: http://:80/major/13/release/latest');
        $this->httpClient->method('request')->willThrowException($previous);

        try {
            $this->createSubject()->fetchLatestRelease('13');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame($previous, $exception->getPrevious());
        }
    }

    /**
     * Installations may still have the removed settings of an own API address in their configuration.
     */
    #[Test]
    public function removedApiSettingsAreIgnored(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $httpClient->expects($this->once())->method('request')
            ->with('GET', 'https://get.typo3.org/api/v1/major/13/release/latest')
            ->willReturn($this->createResponse(200, '{"version":"13.4.20"}'));
        $settings = ExtensionSettings::fromArray([
            'apiBaseUrl' => 'https://api.example.org/v1/',
            'majorEndpoint' => 'majors/',
            'latestReleaseEndpoint' => 'majors/{major}/latest',
            'latestSecurityReleaseEndpoint' => 'majors/{major}/security',
        ]);

        self::assertSame(['version' => '13.4.20'], (new Typo3ApiClient($httpClient, $settings))->fetchLatestRelease('13'));
    }

    #[Test]
    public function fetchLatestReleaseThrowsReleaseNotFoundExceptionOnHttp404(): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse(404, '{"status":404}'));

        $this->expectException(ReleaseNotFoundException::class);
        $this->expectExceptionCode(1796299213);
        $this->createSubject()->fetchLatestRelease('15');
    }

    #[Test]
    public function fetchLatestReleaseReturnsNullForAnEmptyList(): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse(200, '[]'));

        self::assertNull($this->createSubject()->fetchLatestRelease('15'));
    }

    #[Test]
    public function fetchLatestSecurityReleaseUsesItsEndpoint(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $this->httpClient = $httpClient;
        $httpClient->expects($this->once())->method('request')
            ->with('GET', 'https://get.typo3.org/api/v1/major/13/release/latest/security')
            ->willReturn($this->createResponse(200, '{"version":"13.4.40","type":"security"}'));

        self::assertSame(['version' => '13.4.40', 'type' => 'security'], $this->createSubject()->fetchLatestSecurityRelease('13'));
    }

    #[Test]
    public function fetchLatestSecurityReleaseReturnsNullForAnEmptyList(): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse(200, '[]'));

        self::assertNull($this->createSubject()->fetchLatestSecurityRelease('14'));
    }

    #[Test]
    public function fetchLatestSecurityReleaseThrowsReleaseNotFoundExceptionOnHttp404(): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse(404, '{"status":404}'));

        $this->expectException(ReleaseNotFoundException::class);
        $this->createSubject()->fetchLatestSecurityRelease('14');
    }

    #[Test]
    public function fetchLatestReleaseRejectsAnEmptyObject(): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse(200, '{}'));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299204);
        $this->createSubject()->fetchLatestRelease('14');
    }

    #[Test]
    public function fetchMajorVersionsReturnsAllEntries(): void
    {
        $httpClient = $this->createMock(ClientInterface::class);
        $this->httpClient = $httpClient;
        $httpClient->expects($this->once())->method('request')
            ->with('GET', 'https://get.typo3.org/api/v1/major/')
            ->willReturn($this->createResponse(200, '[{"version":14},{"version":13}]'));

        self::assertSame([['version' => 14], ['version' => 13]], $this->createSubject()->fetchMajorVersions());
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function invalidMajorVersionsDataProvider(): array
    {
        return [
            'empty list' => ['[]', 1796299203],
            'empty object' => ['{}', 1796299204],
            'error message' => ['{"error":"maintenance"}', 1796299203],
            'list with an invalid entry' => ['[{"version":14},"13"]', 1796299203],
        ];
    }

    #[Test]
    #[DataProvider('invalidMajorVersionsDataProvider')]
    public function fetchMajorVersionsRejectsInvalidLists(string $body, int $expectedCode): void
    {
        $this->httpClient->method('request')->willReturn($this->createResponse(200, $body));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode($expectedCode);
        $this->createSubject()->fetchMajorVersions();
    }

    #[Test]
    public function responseBodyIsLimitedToOneMegabyte(): void
    {
        $sink = null;
        $this->httpClient->method('request')->willReturnCallback(
            function (string $method, string $uri, array $options) use (&$sink): Response {
                $sink = $options['sink'] ?? null;
                return $this->createResponse(200, '[]');
            }
        );

        $this->createSubject()->fetchLatestRelease('13');

        self::assertInstanceOf(StreamInterface::class, $sink);
        // Guzzle aborts the request as soon as the sink takes less than it was given
        self::assertSame(1048576, $sink->write(str_repeat('a', 1048577)));
        self::assertSame(0, $sink->write('a'));
    }

    private function createSubject(): Typo3ApiClient
    {
        $settings = ExtensionSettings::fromArray(['httpTimeout' => 5]);
        return new Typo3ApiClient($this->httpClient, $settings);
    }

    private function createResponse(int $statusCode, string $body): Response
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write($body);
        $stream->rewind();
        return new Response($stream, $statusCode);
    }
}
