<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce;

use Exception;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Http\Message\ResponseInterface;
use stdClass;
use Throwable;

/**
 * The only exception thrown by this library.
 *
 * - `getCode()` is the HTTP status returned by the API (400, 401, 402, 404, 500…),
 *   `0` for a network error, or `666` (`CODE_LIBRARY`) for an error detected by the library itself.
 * - `getMessage()` is the message sent by the API (e.g. "Too many ids to check. Maximum is 100").
 * - `getReason()` is a stable machine-readable code (see the `REASON_*` constants), or null.
 * - `getHttpStatus()` and `getResponseBody()` give the raw HTTP response, when there is one.
 */
class OxiBounceException extends Exception
{
    /** Code used for errors detected by the library (missing file, invalid answer…). */
    public const CODE_LIBRARY = 666;

    /** The API could not be reached (DNS, connection refused, timeout…). See getPrevious(). */
    public const REASON_NETWORK_ERROR = 'NETWORK_ERROR';
    /** The API answered something that is not the expected JSON. */
    public const REASON_INVALID_RESPONSE = 'INVALID_RESPONSE';
    /** The API answered "429 Too Many Requests" and the retries were exhausted. */
    public const REASON_TOO_MANY_REQUESTS = 'TOO_MANY_REQUESTS';
    /** The API answered an HTTP error (4xx / 5xx). */
    public const REASON_HTTP_ERROR = 'HTTP_ERROR';
    /** The file to upload does not exist or cannot be read. */
    public const REASON_FILE_NOT_FOUND = 'FILE_NOT_FOUND';
    /** The file to upload is not a valid CSV or JSON list. */
    public const REASON_INVALID_FILE = 'INVALID_FILE';
    /** An argument given to the library is invalid. */
    public const REASON_INVALID_ARGUMENT = 'INVALID_ARGUMENT';

    private ?int $httpStatus;
    private ?string $responseBody;
    private ?string $reason;
    private mixed $details;

    /**
     * @param string         $message      Error message.
     * @param int            $code         HTTP status, 0 (network) or 666 (library).
     * @param Throwable|null $previous     Original exception (network errors).
     * @param int|null       $httpStatus   HTTP status of the response, if any.
     * @param string|null    $responseBody Raw body of the response, if any.
     * @param string|null    $reason       Machine-readable code (`REASON_*`).
     * @param mixed          $details      Additional details (e.g. "DebugDetails" sent by the API).
     */
    public function __construct(
        string $message = "",
        int $code = 0,
        ?Throwable $previous = null,
        ?int $httpStatus = null,
        ?string $responseBody = null,
        ?string $reason = null,
        mixed $details = null
    ) {
        parent::__construct($message, $code, $previous);
        $this->httpStatus = $httpStatus;
        $this->responseBody = $responseBody;
        $this->reason = $reason;
        $this->details = $details;
    }

    /**
     * HTTP status of the response, or null when the API could not be reached
     * or when the error was detected by the library.
     */
    public function getHttpStatus(): ?int
    {
        return $this->httpStatus;
    }

    /**
     * Raw body of the HTTP response, or null.
     */
    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }

    /**
     * True if no answer was received from the API (DNS error, timeout, connection refused...).
     * The original error is available with getPrevious().
     *
     * @return bool
     */
    public function isNetworkError(): bool
    {
        return $this->getHttpStatus() === null && $this->getPrevious() instanceof \GuzzleHttp\Exception\GuzzleException;
    }

    /**
     * Machine-readable code of the error (see the `REASON_*` constants), or null.
     */
    public function getReason(): ?string
    {
        return $this->reason;
    }

    /**
     * Additional details, when the API sends some (e.g. its "DebugDetails" field), or null.
     */
    public function getDetails(): mixed
    {
        return $this->details;
    }

    /**
     * Builds the exception from an HTTP error response of the API.
     *
     * The API answers errors with `{"Code": 400, "Message": "..."}`.
     *
     * @internal
     */
    public static function fromResponse(ResponseInterface $response): self
    {
        $status = $response->getStatusCode();
        $body = (string)$response->getBody();
        $message = trim("HTTP " . $status . " " . $response->getReasonPhrase());
        $code = $status;
        $details = null;

        $json = json_decode($body);
        if ($json instanceof stdClass) {
            $fields = array_change_key_case(get_object_vars($json), CASE_LOWER);
            if (isset($fields['message']) && is_scalar($fields['message'])) {
                $message = (string)$fields['message'];
            }
            if (isset($fields['code']) && is_numeric($fields['code']) && (int)$fields['code'] > 0) {
                $code = (int)$fields['code'];
            }
            $details = $fields['debugdetails'] ?? null;
        } elseif (is_string($json) && $json !== '') {
            $message = $json;
        }

        $reason = $status === 429 ? self::REASON_TOO_MANY_REQUESTS : self::REASON_HTTP_ERROR;

        return new self($message, $code, null, $status, $body, $reason, $details);
    }

    /**
     * Builds the exception from a network error (the API could not be reached).
     *
     * @internal
     */
    public static function fromNetworkError(GuzzleException $exception): self
    {
        return new self(
            "Unable to reach the OxiBounce API: " . $exception->getMessage(),
            0,
            $exception,
            null,
            null,
            self::REASON_NETWORK_ERROR
        );
    }

    /**
     * Builds an exception for an error detected by the library.
     *
     * @internal
     */
    public static function library(string $message, string $reason, ?ResponseInterface $response = null): self
    {
        return new self(
            $message,
            self::CODE_LIBRARY,
            null,
            $response?->getStatusCode(),
            $response !== null ? (string)$response->getBody() : null,
            $reason
        );
    }
}
