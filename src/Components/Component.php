<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Components;

use GuzzleHttp\Psr7\Utils;
use GuzzleHttp\RequestOptions;
use Oxemis\OxiBounce\Http\Transport;
use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\OxiBounceException;
use Psr\Http\Message\ResponseInterface;

/**
 * Base class of the API components (UserAPI, CheckAPI, ListAPI).
 *
 * All the components of a client share the same HTTP transport.
 */
abstract class Component
{

    private Transport $transport;

    /**
     * @param OxiBounceClient $apiClient
     */
    public function __construct(OxiBounceClient $apiClient)
    {
        $this->transport = $apiClient->getTransport();
    }

    /**
     * Sends a request to the API and decodes its JSON answer.
     *
     * @param string                    $verb            HTTP Verb (GET POST DELETE...).
     * @param string                    $route           Subroute of the component (/user for example).
     * @param array<string, mixed>|null $parameters      HTTP query parameters.
     * @param string|null               $body            Raw HTTP body.
     * @param string|null               $file            File to upload (full path).
     * @param string|null               $fileName        Name of the file sent to the API (default: basename of $file).
     * @param string|null               $fileVarName     Name of the variable in the form data.
     * @param array<string, mixed>|null $formParams      Form fields sent in the body (application/x-www-form-urlencoded).
     * @param string|null               $fileContentType Content-Type of the uploaded file.
     * @return mixed                    Decoded JSON (stdClass, array, scalar), or null for a 204 / empty answer.
     * @throws OxiBounceException       HTTP error (code = HTTP status), network error (code = 0)
     *                                  or invalid answer / missing file (code = 666).
     */
    protected function request(
        string $verb,
        string $route,
        ?array $parameters = null,
        ?string $body = null,
        ?string $file = null,
        ?string $fileName = null,
        ?string $fileVarName = null,
        ?array $formParams = null,
        ?string $fileContentType = null
    ): mixed {

        $options = [];
        if ($parameters !== null && $parameters !== []) {
            $options[RequestOptions::QUERY] = $parameters;
        }
        if ($body !== null) {
            $options[RequestOptions::BODY] = $body;
        }
        if ($formParams !== null) {
            $options[RequestOptions::FORM_PARAMS] = $formParams;
        }
        if ($file !== null) {

            if (!is_file($file) || !is_readable($file)) {
                throw OxiBounceException::library("File not found : " . $file, OxiBounceException::REASON_FILE_NOT_FOUND);
            }

            if ($fileVarName === null || $fileVarName === '') {
                throw OxiBounceException::library(
                    "You must provide a fileVarName when uploading a file",
                    OxiBounceException::REASON_INVALID_ARGUMENT
                );
            }

            $part = [
                'name' => $fileVarName,
                'contents' => Utils::streamFor(Utils::tryFopen($file, 'r')),
                'filename' => ($fileName !== null && $fileName !== '') ? $fileName : basename($file),
            ];
            if ($fileContentType !== null) {
                $part['headers'] = ['Content-Type' => $fileContentType];
            }
            $options[RequestOptions::MULTIPART] = [$part];
        }

        $response = $this->transport->send($verb, $route, $options);

        return $this->decode($response);

    }

    /**
     * Shared HTTP transport (for components that need the raw response).
     */
    protected function transport(): Transport
    {
        return $this->transport;
    }

    /**
     * Decodes a JSON answer. A 204 or an empty body gives null; valid but "empty" JSON
     * (`[]`, `0`, `false`) is returned as is.
     *
     * @throws OxiBounceException When the body is not valid JSON (code 666).
     */
    protected function decode(ResponseInterface $response): mixed
    {
        if ($response->getStatusCode() === 204) {
            return null;
        }

        $raw = (string)$response->getBody();
        if (trim($raw) === '') {
            return null;
        }

        $decoded = json_decode($raw);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw OxiBounceException::library(
                "Invalid JSON answer from API : " . substr($raw, 0, 500),
                OxiBounceException::REASON_INVALID_RESPONSE,
                $response
            );
        }

        return $decoded;
    }

    /**
     * Throws when the answer is not a JSON object.
     *
     * @throws OxiBounceException
     */
    protected function expectObject(mixed $answer, string $route): \stdClass
    {
        if (!$answer instanceof \stdClass) {
            throw OxiBounceException::library(
                "Unexpected answer from API for " . $route . " (an object was expected)",
                OxiBounceException::REASON_INVALID_RESPONSE,
                $this->transport->getLastResponse()
            );
        }
        return $answer;
    }

    /**
     * Keeps the objects of a JSON array answer (null / 204 gives an empty array).
     *
     * @return list<\stdClass>
     * @throws OxiBounceException When the answer is neither null nor an array.
     */
    protected function expectListOfObjects(mixed $answer, string $route): array
    {
        if ($answer === null) {
            return [];
        }
        if ($answer instanceof \stdClass) {
            // A single object where an array was expected: be tolerant.
            return [$answer];
        }
        if (!is_array($answer)) {
            throw OxiBounceException::library(
                "Unexpected answer from API for " . $route . " (an array was expected)",
                OxiBounceException::REASON_INVALID_RESPONSE,
                $this->transport->getLastResponse()
            );
        }
        return array_values(array_filter($answer, static fn ($item): bool => $item instanceof \stdClass));
    }

    /**
     * True when an "action" answer (`{"Code": 200, "Message": "OK"}`) reports a success.
     */
    protected function isSuccess(mixed $answer): bool
    {
        if ($answer === null) {
            return true;
        }
        if ($answer instanceof \stdClass) {
            $fields = array_change_key_case(get_object_vars($answer), CASE_LOWER);
            $code = $fields['code'] ?? 200;
            return is_numeric($code) && (int)$code >= 200 && (int)$code < 300;
        }
        return $answer !== false;
    }

}
