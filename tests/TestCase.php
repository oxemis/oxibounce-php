<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Tests;

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Oxemis\OxiBounce\OxiBounceClient;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Base of the tests: a client whose HTTP answers are simulated (no network).
 */
abstract class TestCase extends BaseTestCase
{
    /** @var list<array{request: RequestInterface}> */
    protected array $history = [];

    /** @var list<float> Waits requested by the library (seconds). */
    protected array $sleeps = [];

    protected MockHandler $mock;

    /**
     * @param list<Response|\Throwable> $responses
     * @param array<string, mixed>      $options
     */
    protected function client(array $responses, array $options = []): OxiBounceClient
    {
        $this->history = [];
        $this->sleeps = [];
        $this->mock = new MockHandler($responses);
        $stack = HandlerStack::create($this->mock);
        $history = &$this->history;
        $stack->push(Middleware::history($history));

        /** @var array{base_url?: string, timeout?: int|float, connect_timeout?: int|float, max_retries?: int, user_agent?: string|null} $options */
        return new OxiBounceClient('login', 'password', $options + [
            'handler' => $stack,
            'sleeper' => function (float $seconds): void {
                $this->sleeps[] = $seconds;
            },
        ]);
    }

    /**
     * @param mixed                 $data
     * @param array<string, string> $headers
     */
    protected static function json(mixed $data, int $status = 200, array $headers = []): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'] + $headers, (string)json_encode($data));
    }

    /**
     * Error answer, as sent by the API: {"Code": ..., "Message": ...}.
     */
    protected static function error(int $status, string $message): Response
    {
        return self::json(['Code' => $status, 'Message' => $message], $status);
    }

    protected function request(int $index = 0): RequestInterface
    {
        self::assertArrayHasKey($index, $this->history, "Request #$index was not sent");
        return $this->history[$index]['request'];
    }

    /**
     * @return array<string, string>
     */
    protected static function query(RequestInterface $request): array
    {
        parse_str($request->getUri()->getQuery(), $query);
        /** @var array<string, string> $query */
        return $query;
    }

    /**
     * @return array<string, string>
     */
    protected static function form(RequestInterface $request): array
    {
        parse_str((string)$request->getBody(), $form);
        /** @var array<string, string> $form */
        return $form;
    }

    /**
     * A finished check, as returned by GET /check.
     *
     * @param array<string, mixed> $details
     * @return array<string, mixed>
     */
    protected static function doneCheck(int $id, string $email, string $result = 'OK', array $details = []): array
    {
        return [
            'ID' => $id,
            'Email' => $email,
            'Status' => 'DONE',
            'Result' => $result,
            'ResultDetails' => $details + [
                'Domain' => 'example.com',
                'IsDisposable' => false,
                'IsFreemail' => false,
                'IsFormatValid' => true,
                'IsRisky' => false,
                'IsRobot' => false,
                'IsRole' => false,
                'Suggestion' => '',
                'Reason' => 'OK',
                'MailSystem' => '',
            ],
        ];
    }
}
