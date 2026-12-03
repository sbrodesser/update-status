<?php

declare(strict_types=1);

/**
 * This file is part of the "update_status" Extension for TYPO3 CMS.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 */

namespace Sbrodesser\UpdateStatus\Tests\Unit\Api;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Http\Message\StreamInterface;
use Sbrodesser\UpdateStatus\Api\Typo3ApiClient;
use Sbrodesser\UpdateStatus\Configuration\ExtensionSettings;
use Sbrodesser\UpdateStatus\Exception\ApiException;
use TYPO3\CMS\Core\Http\Request;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class Typo3ApiClientTest extends UnitTestCase
{
    private RequestFactory&Stub $requestFactory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requestFactory = self::createStub(RequestFactory::class);
    }

    #[Test]
    public function fetchReleaseRequestsTheConfiguredUrlAndReturnsTheDecodedData(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $this->requestFactory = $requestFactory;
        $requestFactory->expects($this->once())->method('request')->with(
            'https://api.example.org/v1/release/13.4.20',
            'GET',
            self::callback(static fn(array $options): bool => $options['headers'] === ['Accept' => 'application/json']
                && $options['http_errors'] === false
                && ($options['allow_redirects'] ?? null) === false
                && $options['timeout'] === 5),
        )->willReturn($this->createResponse(200, '{"version":"13.4.20"}'));

        self::assertSame(['version' => '13.4.20'], $this->createSubject()->fetchRelease('13.4.20'));
    }

    #[Test]
    public function fetchReleaseReturnsNullIfTheApiAnswersWithNotFound(): void
    {
        $this->requestFactory->method('request')->willReturn($this->createResponse(404, '{"error":"not found"}'));

        self::assertNull($this->createSubject()->fetchRelease('99.0.0'));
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
    public function fetchReleaseThrowsApiExceptionOnInvalidResponses(int $statusCode, string $body): void
    {
        $this->requestFactory->method('request')->willReturn($this->createResponse($statusCode, $body));

        $this->expectException(ApiException::class);
        $this->createSubject()->fetchRelease('13.4.20');
    }

    #[Test]
    public function fetchReleaseWrapsTransportErrorsInApiException(): void
    {
        $previous = new ConnectException('Connection refused', new Request('https://api.example.org/', 'GET'));
        $this->requestFactory->method('request')->willThrowException($previous);

        try {
            $this->createSubject()->fetchRelease('13.4.20');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame($previous, $exception->getPrevious());
        }
    }

    #[Test]
    public function fetchReleaseWrapsMalformedUrlErrorsInApiException(): void
    {
        $previous = new MalformedUriException('Unable to parse URI: http://:80/release/13.4.20');
        $this->requestFactory->method('request')->willThrowException($previous);

        try {
            $this->createSubject()->fetchRelease('13.4.20');
            self::fail('ApiException expected');
        } catch (ApiException $exception) {
            self::assertSame($previous, $exception->getPrevious());
        }
    }

    #[Test]
    public function fetchLatestReleaseIncludesBugfixReleases(): void
    {
        $requestFactory = $this->createMock(RequestFactory::class);
        $this->requestFactory = $requestFactory;
        $requestFactory->expects($this->once())->method('request')
            ->with('https://api.example.org/v1/major/13/release/latest')
            ->willReturn($this->createResponse(200, '{"version":"13.4.41","type":"regular"}'));

        self::assertSame(['version' => '13.4.41', 'type' => 'regular'], $this->createSubject()->fetchLatestRelease('13'));
    }

    #[Test]
    public function fetchLatestReleaseReturnsNullIfTheMajorVersionHasNoRelease(): void
    {
        $this->requestFactory->method('request')->willReturn($this->createResponse(404, '{"status":404}'));

        self::assertNull($this->createSubject()->fetchLatestRelease('15'));
    }

    #[Test]
    public function fetchLatestReleaseReturnsNullForAnEmptyList(): void
    {
        $this->requestFactory->method('request')->willReturn($this->createResponse(200, '[]'));

        self::assertNull($this->createSubject()->fetchLatestRelease('15'));
    }

    #[Test]
    public function fetchLatestReleaseRejectsAnEmptyObject(): void
    {
        $this->requestFactory->method('request')->willReturn($this->createResponse(200, '{}'));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(1796299204);
        $this->createSubject()->fetchLatestRelease('14');
    }

    #[Test]
    public function fetchMajorVersionsReturnsAllEntries(): void
    {
        $this->requestFactory->method('request')->willReturn($this->createResponse(200, '[{"version":14},{"version":13}]'));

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
        $this->requestFactory->method('request')->willReturn($this->createResponse(200, $body));

        $this->expectException(ApiException::class);
        $this->expectExceptionCode($expectedCode);
        $this->createSubject()->fetchMajorVersions();
    }

    #[Test]
    public function responseBodyIsLimitedToOneMegabyte(): void
    {
        $sink = null;
        $this->requestFactory->method('request')->willReturnCallback(
            function (string $uri, string $method, array $options) use (&$sink): Response {
                $sink = $options['sink'] ?? null;
                return $this->createResponse(404, '');
            }
        );

        $this->createSubject()->fetchRelease('13.4.20');

        self::assertInstanceOf(StreamInterface::class, $sink);
        // Guzzle aborts the request as soon as the sink takes less than it was given
        self::assertSame(1048576, $sink->write(str_repeat('a', 1048577)));
        self::assertSame(0, $sink->write('a'));
    }

    private function createSubject(): Typo3ApiClient
    {
        $settings = ExtensionSettings::fromArray(['apiBaseUrl' => 'https://api.example.org/v1', 'httpTimeout' => 5]);
        return new Typo3ApiClient($this->requestFactory, $settings);
    }

    private function createResponse(int $statusCode, string $body): Response
    {
        $stream = new Stream('php://temp', 'rw');
        $stream->write($body);
        $stream->rewind();
        return new Response($stream, $statusCode);
    }
}
