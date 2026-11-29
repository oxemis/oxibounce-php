<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Http;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\RequestOptions;
use Oxemis\OxiBounce\OxiBounceException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

/**
 * HTTP transport shared by all the components of a client.
 *
 * - one Guzzle client per OxiBounceClient;
 * - HTTP errors (4xx / 5xx) and network errors become an OxiBounceException;
 * - "429 Too Many Requests" is retried, honouring the Retry-After header.
 *
 * @internal This class is not part of the public API of the library.
 */
final class Transport
{
    /** Longest wait between two retries, in seconds. */
    private const MAX_RETRY_DELAY = 60;

    private GuzzleClient $http;
    private string $baseUrl;
    private int $maxRetries;
    /** @var callable(float): void */
    private $sleeper;
    private ?ResponseInterface $lastResponse = null;

    /**
     * @param callable|null          $handler Guzzle handler (e.g. a MockHandler in tests).
     * @param (callable(float): void)|null $sleeper Function used to wait (seconds); tests replace it.
     */
    public function __construct(
        string $baseUrl,
        string $authorization,
        string $userAgent,
        float $timeout,
        float $connectTimeout,
        int $maxRetries,
        ?callable $handler = null,
        ?callable $sleeper = null
    ) {
        $config = [
            RequestOptions::HEADERS => [
                'User-Agent' => $userAgent,
                'Authorization' => $authorization,
                'Accept' => 'application/json',
            ],
            RequestOptions::TIMEOUT => $timeout,
            RequestOptions::CONNECT_TIMEOUT => $connectTimeout,
            RequestOptions::HTTP_ERRORS => false,
        ];
        if ($handler !== null) {
            $config['handler'] = $handler instanceof HandlerStack ? $handler : HandlerStack::create($handler);
        }

        $this->http = new GuzzleClient($config);
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->maxRetries = max(0, $maxRetries);
        $this->sleeper = $sleeper ?? static function (float $seconds): void {
            if ($seconds > 0) {
                usleep((int)round($seconds * 1_000_000));
            }
        };
    }

    /**
     * Sends a request and returns the response (status < 400).
     *
     * @param string               $method  HTTP verb.
     * @param string               $route   Route, starting with "/" (e.g. "/list/12").
     * @param array<string, mixed> $options Guzzle request options.
     * @throws OxiBounceException On HTTP error (code = HTTP status) or network error (code = 0).
     */
    public function send(string $method, string $route, array $options = []): ResponseInterface
    {
        $attempt = 0;

        while (true) {
            $this->rewindBodies($options);

            try {
                $response = $this->http->request($method, $this->baseUrl . $route, $options);
            } catch (RequestException $e) {
                $response = $e->getResponse();
                if ($response === null) {
                    throw OxiBounceException::fromNetworkError($e);
                }
            } catch (GuzzleException $e) {
                throw OxiBounceException::fromNetworkError($e);
            }

            $this->lastResponse = $response;

            if ($response->getStatusCode() === 429 && $attempt < $this->maxRetries) {
                $attempt++;
                ($this->sleeper)((float)$this->retryDelay($response, $attempt));
                continue;
            }

            if ($response->getStatusCode() >= 400) {
                throw OxiBounceException::fromResponse($response);
            }

            return $response;
        }
    }

    /**
     * Waits for the given number of seconds (used by the polling of CheckAPI::checkEmails()).
     */
    public function sleep(float $seconds): void
    {
        ($this->sleeper)($seconds);
    }

    /**
     * Last HTTP response received (headers, status, raw body), or null.
     */
    public function getLastResponse(): ?ResponseInterface
    {
        return $this->lastResponse;
    }

    /**
     * Delay before the next attempt: Retry-After (seconds or HTTP date), else 1, 2, 4… seconds.
     */
    private function retryDelay(ResponseInterface $response, int $attempt): int
    {
        $header = trim($response->getHeaderLine('Retry-After'));
        if ($header !== '') {
            if (ctype_digit($header)) {
                return min((int)$header, self::MAX_RETRY_DELAY);
            }
            $date = strtotime($header);
            if ($date !== false) {
                return max(0, min($date - time(), self::MAX_RETRY_DELAY));
            }
        }

        return min(2 ** ($attempt - 1), self::MAX_RETRY_DELAY);
    }

    /**
     * Rewinds the uploaded streams so that a retried request sends them again from the start.
     *
     * @param array<string, mixed> $options
     */
    private function rewindBodies(array $options): void
    {
        $parts = $options[RequestOptions::MULTIPART] ?? [];
        if (!is_array($parts)) {
            return;
        }
        foreach ($parts as $part) {
            if (is_array($part) && ($part['contents'] ?? null) instanceof StreamInterface) {
                $stream = $part['contents'];
                if ($stream->isSeekable()) {
                    $stream->rewind();
                }
            }
        }
    }
}
