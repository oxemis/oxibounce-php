<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Tests;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use Oxemis\OxiBounce\Configuration;
use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\OxiBounceException;

final class ClientTest extends TestCase
{
    public function testStandardBasicAuthenticationAndUserAgent(): void
    {
        $client = $this->client([self::json(['Email' => 'me@example.com', 'Credits' => 1])], ['user_agent' => 'my-app/1.0']);
        $client->userAPI->getUser();

        $request = $this->request();
        self::assertSame('Basic ' . base64_encode('login:password'), $request->getHeaderLine('Authorization'));
        self::assertSame(base64_encode('login:password'), $client->getAuth());
        self::assertStringStartsWith('oxibounce-php/' . PHP_VERSION . '/' . Configuration::WRAPPER_VERSION, $request->getHeaderLine('User-Agent'));
        self::assertStringEndsWith(' my-app/1.0', $request->getHeaderLine('User-Agent'));
        self::assertSame('https://api.oxibounce.com/user', (string)$request->getUri());
    }

    public function testBaseUrlOption(): void
    {
        $client = $this->client([self::json(['Email' => 'me@example.com'])], ['base_url' => 'http://localhost:8080/']);
        $client->userAPI->getUser();

        self::assertSame('http://localhost:8080', $client->getBaseURL());
        self::assertSame('http://localhost:8080/user', (string)$this->request()->getUri());
    }

    public function testUnknownOptionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new OxiBounceClient('login', 'password', ['timout' => 3]);
    }

    public function testComponentsShareTheTransport(): void
    {
        $client = $this->client([self::json(['Email' => 'me@example.com']), self::json([])]);
        $client->userAPI->getUser();
        $client->listAPI->getLists();

        self::assertCount(2, $this->history);
        self::assertNotNull($client->getLastResponse());
    }

    public function testApiErrorBecomesExceptionWithDetails(): void
    {
        $client = $this->client([self::json(['Code' => 400, 'Message' => 'Too many ids to check. Maximum is 100', 'DebugDetails' => 'x'], 400)]);

        try {
            $client->checkAPI->getCheckResultAsyncFromId('1');
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(400, $e->getCode());
            self::assertSame(400, $e->getHttpStatus());
            self::assertSame('Too many ids to check. Maximum is 100', $e->getMessage());
            self::assertSame(OxiBounceException::REASON_HTTP_ERROR, $e->getReason());
            self::assertSame('x', $e->getDetails());
            self::assertStringContainsString('Too many ids', (string)$e->getResponseBody());
        }
    }

    public function testNonJsonErrorBecomesException(): void
    {
        $client = $this->client([new Response(502, [], '<html>Bad gateway</html>')]);

        try {
            $client->userAPI->getUser();
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(502, $e->getCode());
            self::assertSame('HTTP 502 Bad Gateway', $e->getMessage());
            self::assertSame('<html>Bad gateway</html>', $e->getResponseBody());
        }
    }

    public function testNetworkErrorIsWrapped(): void
    {
        $connect = new ConnectException('Connection refused', new Request('GET', 'https://api.oxibounce.com/user'));
        $client = $this->client([$connect]);

        try {
            $client->userAPI->getUser();
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(0, $e->getCode());
            self::assertNull($e->getHttpStatus());
            self::assertSame(OxiBounceException::REASON_NETWORK_ERROR, $e->getReason());
            self::assertSame($connect, $e->getPrevious());
            self::assertTrue($e->isNetworkError());
        }
    }

    public function testTooManyRequestsIsRetriedWithRetryAfter(): void
    {
        $client = $this->client([
            new Response(429, ['Retry-After' => '2']),
            new Response(429, []),
            self::json(['Email' => 'me@example.com', 'Credits' => 3]),
        ]);

        self::assertSame(3, $client->userAPI->getUser()->getCredits());
        self::assertCount(3, $this->history);
        self::assertSame([2.0, 2.0], $this->sleeps);
    }

    public function testTooManyRequestsGivesUpAfterMaxRetries(): void
    {
        $client = $this->client([new Response(429, ['Retry-After' => '0']), new Response(429, ['Retry-After' => '0'])], ['max_retries' => 1]);

        try {
            $client->userAPI->getUser();
            self::fail('No exception');
        } catch (OxiBounceException $e) {
            self::assertSame(429, $e->getCode());
            self::assertSame(OxiBounceException::REASON_TOO_MANY_REQUESTS, $e->getReason());
            self::assertCount(2, $this->history);
        }
    }

    public function testInvalidJsonAnswer(): void
    {
        $client = $this->client([new Response(200, [], 'not json')]);

        $this->expectException(OxiBounceException::class);
        $this->expectExceptionCode(OxiBounceException::CODE_LIBRARY);
        $client->userAPI->getUser();
    }

    public function testExceptionKeepsHistoricalConstructor(): void
    {
        $e = new OxiBounceException('message', 12);
        self::assertSame(12, $e->getCode());
        self::assertNull($e->getReason());
        self::assertNull($e->getHttpStatus());
    }
}
