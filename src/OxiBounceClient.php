<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce;

use InvalidArgumentException;
use Oxemis\OxiBounce\Components\CheckAPI;
use Oxemis\OxiBounce\Components\ListAPI;
use Oxemis\OxiBounce\Components\UserAPI;
use Oxemis\OxiBounce\Http\Transport;
use Psr\Http\Message\ResponseInterface;

/**
 * API Client for OxiBounce.
 *
 * ```php
 * $client = new OxiBounceClient('API_LOGIN', 'API_PASSWORD');
 * $user = $client->userAPI->getUser();
 * ```
 *
 * @see https://api.oxibounce.com/doc/
 */
class OxiBounceClient
{

    /** Options accepted by the constructor, with their default values. */
    private const DEFAULT_OPTIONS = [
        'base_url' => Configuration::MAIN_URL,
        'timeout' => Configuration::DEFAULT_TIMEOUT,
        'connect_timeout' => Configuration::DEFAULT_CONNECT_TIMEOUT,
        'max_retries' => Configuration::DEFAULT_MAX_RETRIES,
        'user_agent' => null,
        'handler' => null,
        'sleeper' => null,
    ];

    private string $auth;
    private string $baseURL;
    private string $userAgent;
    private Transport $transport;

    /** Your OxiBounce account (credits, validity of the credits). */
    public UserAPI $userAPI;

    /** Check email addresses one by one (synchronously or asynchronously). */
    public CheckAPI $checkAPI;

    /** Upload lists of email addresses, run their analysis and download the results. */
    public ListAPI $listAPI;

    /**
     * @param string $apiLogin    Your API login (created in the OxiBounce application).
     * @param string $apiPassword Your API password.
     * @param array{
     *     base_url?: string,
     *     timeout?: int|float,
     *     connect_timeout?: int|float,
     *     max_retries?: int,
     *     user_agent?: string|null,
     *     handler?: callable|null,
     *     sleeper?: (callable(float): void)|null
     * } $options Optional settings:
     *   - `base_url`: URL of the API (default https://api.oxibounce.com);
     *   - `timeout`: total timeout of a request in seconds (default 30);
     *   - `connect_timeout`: connection timeout in seconds (default 10);
     *   - `max_retries`: retries when the API answers "429 Too Many Requests" (default 3,
     *     the Retry-After header is honoured);
     *   - `user_agent`: text appended to the User-Agent header (e.g. "my-app/1.2");
     *   - `handler`: Guzzle handler, for tests (e.g. a `GuzzleHttp\Handler\MockHandler`);
     *   - `sleeper`: internal, for tests: function used to wait, receives seconds.
     * @throws InvalidArgumentException When an unknown option is given.
     */
    public function __construct(string $apiLogin, string $apiPassword, array $options = [])
    {
        $unknown = array_diff(array_keys($options), array_keys(self::DEFAULT_OPTIONS));
        if ($unknown !== []) {
            throw new InvalidArgumentException("Unknown option(s): " . implode(', ', $unknown));
        }

        $baseUrl = $options['base_url'] ?? Configuration::MAIN_URL;
        $userAgentSuffix = $options['user_agent'] ?? null;

        $this->auth = base64_encode($apiLogin . ":" . $apiPassword);
        $this->userAgent = Configuration::USER_AGENT . PHP_VERSION . '/' . Configuration::WRAPPER_VERSION;
        if (is_string($userAgentSuffix) && trim($userAgentSuffix) !== '') {
            $this->userAgent .= ' ' . trim($userAgentSuffix);
        }
        $this->baseURL = rtrim($baseUrl, '/');

        $this->transport = new Transport(
            $this->baseURL,
            'Basic ' . $this->auth,
            $this->userAgent,
            (float)($options['timeout'] ?? Configuration::DEFAULT_TIMEOUT),
            (float)($options['connect_timeout'] ?? Configuration::DEFAULT_CONNECT_TIMEOUT),
            $options['max_retries'] ?? Configuration::DEFAULT_MAX_RETRIES,
            $options['handler'] ?? null,
            $options['sleeper'] ?? null
        );

        $this->userAPI = new UserAPI($this);
        $this->checkAPI = new CheckAPI($this);
        $this->listAPI = new ListAPI($this);

    }

    /**
     * Base64 of "login:password" (the value sent after "Basic " in the Authorization header).
     */
    public function getAuth(): string
    {
        return $this->auth;
    }

    /**
     * Base URL of the API (without trailing slash).
     */
    public function getBaseURL(): string
    {
        return $this->baseURL;
    }

    /**
     * User-Agent header sent with every request.
     */
    public function getUserAgent(): string
    {
        return $this->userAgent;
    }

    /**
     * Last HTTP response received from the API (status, headers, raw body), or null.
     * Useful for debugging.
     */
    public function getLastResponse(): ?ResponseInterface
    {
        return $this->transport->getLastResponse();
    }

    /**
     * Shared HTTP transport.
     *
     * @internal Used by the components; not part of the public API.
     */
    public function getTransport(): Transport
    {
        return $this->transport;
    }

}
