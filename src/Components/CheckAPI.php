<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Components;

use Oxemis\OxiBounce\Configuration;
use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\OxiBounceException;
use Oxemis\OxiBounce\Objects\EmailCheck;
use Oxemis\OxiBounce\Objects\EmailCheckResult;

/**
 * Check email addresses one by one.
 *
 * Class for https://api.oxibounce.com/doc/#/check
 */
class CheckAPI extends Component
{

    /** Consecutive transient failures tolerated while checkEmails() waits for the results. */
    public const MAX_POLL_FAILURES = 5;


    public function __construct(OxiBounceClient $apiClient)
    {
        parent::__construct($apiClient);
    }

    /**
     * Starts the check of one or several addresses, without waiting for the result.
     * Keep the returned objects (or their IDs) to get the results with getCheckResultAsync().
     *
     * One credit is used per address. To check many addresses, prefer the lists (ListAPI).
     *
     * Route: POST /check — https://api.oxibounce.com/doc/#/check/post_check
     * The addresses are sent in the body of the request (not in the URL).
     *
     * @param string|array<string> $email    The email you want to check (you can set multiple emails
     *                                       by separating them with a ";", or give an array).
     * @param bool                 $advanced Advanced analysis using greylisting (more reliable, slower). Default false.
     * @return array<EmailCheck>             Check informations (one per address; keep the ID in order to get results).
     * @throws OxiBounceException            400 when no address is given or the credits are insufficient, 401, 0 on network error.
     */
    public function runCheckAsync(string|array $email, bool $advanced = false): array
    {
        $form = ["email" => implode(";", self::splitList($email))];
        if ($advanced) {
            $form["adv"] = 1;
        }

        $checks = $this->expectListOfObjects(
            $this->request("POST", "/check", null, null, null, null, null, $form),
            "/check"
        );

        $result = [];
        foreach ($checks as $check) {
            $result[] = EmailCheck::mapFromStdClass($check);
        }
        return $result;
    }

    /**
     * Gets the status and, when available, the result of checks started with runCheckAsync().
     * Batches of more than 100 checks are split automatically (the API accepts 100 IDs per call).
     *
     * @param array<EmailCheck|int|string> $emailChecks The checks you want the result of (EmailCheck objects or IDs).
     * @return array<string, EmailCheckResult>         The status of the tests, indexed by email address.
     * @throws OxiBounceException                      404 when none of the tests is found, 0 on network error.
     */
    public function getCheckResultAsync(array $emailChecks): array
    {
        $ids = [];
        foreach ($emailChecks as $emailCheck) {
            $ids[] = $emailCheck instanceof EmailCheck ? (string)$emailCheck->getId() : (string)$emailCheck;
        }
        return $this->getCheckResultAsyncFromId(implode(";", $ids));
    }

    /**
     * Gets the status and, when available, the result of checks from their IDs.
     * Batches of more than 100 IDs are split automatically (the API accepts 100 IDs per call).
     *
     * Route: GET /check — https://api.oxibounce.com/doc/#/check/get_check
     *
     * Note: the result is indexed by email address; if the same address was checked
     * several times, only one result is kept for it.
     *
     * @param string $id                           The ID of the test (you can check multiple IDs by separating them with a ;)
     * @return array<string, EmailCheckResult>     The status of the tests, indexed by email address. IDs unknown
     *                                             to the API are ignored.
     * @throws OxiBounceException                  400 when no ID is given, 404 when none of the tests is found, 0 on network error.
     */
    public function getCheckResultAsyncFromId(string $id): array
    {
        $ids = array_values(array_unique(self::splitList($id)));
        if ($ids === []) {
            // Let the API answer its usual error ("Missing parameter : id")
            $ids = [''];
        }

        $result = [];
        $notFound = null;
        foreach (array_chunk($ids, Configuration::MAX_CHECK_IDS) as $chunk) {
            try {
                $tests = $this->expectListOfObjects(
                    $this->request("GET", "/check", ["id" => implode(";", $chunk)]),
                    "/check"
                );
            } catch (OxiBounceException $e) {
                if ($e->getHttpStatus() === 404) {
                    // None of the IDs of this batch exists: the other batches may still have results
                    $notFound = $e;
                    continue;
                }
                throw $e;
            }

            foreach ($tests as $test) {
                $ecr = EmailCheckResult::mapFromStdClass($test);
                $result[$ecr->getEmail()] = $ecr;
            }
        }

        if ($result === [] && $notFound !== null) {
            throw $notFound;
        }

        return $result;
    }

    /**
     * This method is a wrapper for the async methods. It allows you to check synchronously an email
     * and handle a timeout. The results are polled every second.
     * Please note that if the timeout is reached you MAY have some tests with a "PENDING" status.
     * Some checks take time to complete because of the complexity of the tests.
     *
     * @param string|array<string> $emails   The emails you want to test (you can set multiple emails by separating them with a ";", or give an array)
     * @param int                  $timeout  The time allowed to check (in seconds). 0 means no timeout
     * @param bool                 $advanced Advanced analysis using greylisting (more reliable, slower). Default false.
     * @return array<string, EmailCheckResult> The result of the tests, indexed by email address.
     * @throws OxiBounceException
     */
    public function checkEmails(string|array $emails, int $timeout = 0, bool $advanced = false): array
    {

        $tests = $this->runCheckAsync($emails, $advanced);
        if ($tests === []) {
            return [];
        }

        $start = microtime(true);
        $waited = 0.0;
        $results = [];
        $failures = 0;
        $lastError = null;

        do {

            // We need at least 1 second to make the test !
            $this->transport()->sleep(1.0);
            $waited += 1.0;

            // Get the results. A transient failure (network error, timeout, 429, 5xx) does not end
            // the wait: the addresses are already charged, the next poll will try again.
            $done = false;
            try {
                $results = $this->getCheckResultAsync($tests);
                $failures = 0;
                $done = true;
                foreach ($results as $result) {
                    if ($result->getStatus() === EmailCheck::STATUS_PENDING) {
                        // At least one pending job
                        $done = false;
                        break;
                    }
                }
            } catch (OxiBounceException $e) {
                if (!self::isTransientFailure($e) || ++$failures >= self::MAX_POLL_FAILURES) {
                    throw $e;
                }
                $lastError = $e;
            }

            // If the jobs are not completed and a timeout is specified
            if (!$done && $timeout > 0) {
                $elapsed = max(microtime(true) - $start, $waited);
                if ($elapsed >= $timeout) {
                    if ($results === [] && $lastError !== null) {
                        // Nothing could be read at all
                        throw $lastError;
                    }
                    // Timeout is reached: we consider that the job is complete
                    $done = true;
                }
            }

        } while (!$done);

        return $results;

    }

    /**
     * Splits "a;b;c" (or an array) into a list of trimmed, non-empty values.
     *
     * @param string|array<mixed> $values
     * @return list<string>
     */
    private static function splitList(string|array $values): array
    {
        $items = is_array($values) ? $values : explode(";", $values);
        $result = [];
        foreach ($items as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            foreach (explode(";", (string)$item) as $value) {
                $value = trim($value);
                if ($value !== '') {
                    $result[] = $value;
                }
            }
        }
        return $result;
    }

    /** Network error, timeout, 429 or 5xx: worth polling again. */
    private static function isTransientFailure(OxiBounceException $e): bool
    {
        $status = $e->getHttpStatus();
        return $e->isNetworkError() || $status === 429 || ($status !== null && $status >= 500);
    }

}
