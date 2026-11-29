<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Components;

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\Objects\EmailList;
use Oxemis\OxiBounce\OxiBounceException;
use Oxemis\OxiBounce\Objects\EmailCheckResult;

/**
 * Upload lists of email addresses, run their analysis and get the results.
 *
 * Class for https://api.oxibounce.com/doc/#/list
 */
class ListAPI extends Component
{

    /** Filters accepted by getListResults() (the legacy spelling "NOT_SURE" is also accepted). */
    private const FILTERS = [
        EmailCheckResult::RESULT_OK,
        EmailCheckResult::RESULT_KO,
        EmailCheckResult::RESULT_NOTSURE,
    ];

    public function __construct(OxiBounceClient $apiClient)
    {
        parent::__construct($apiClient);
    }

    /**
     * Get all the lists of your account.
     *
     * Route: GET /list — https://api.oxibounce.com/doc/#/list/get_list
     *
     * @return array<EmailList>        The lists (an empty array when the account has none).
     * @throws OxiBounceException
     */
    public function getLists(): array
    {
        try {
            $answer = $this->request("GET", "/list");
        } catch (OxiBounceException $e) {
            if ($e->getHttpStatus() === 404) {
                // The API answers "404 List not found" when the account has no list
                return [];
            }
            throw $e;
        }

        $result = [];
        foreach ($this->expectListOfObjects($answer, "/list") as $list) {
            $result[] = EmailList::mapFromStdClass($list);
        }
        return $result;
    }

    /**
     * Get a list by its ID (use it to follow the progress of the analysis).
     *
     * Route: GET /list/{id} — https://api.oxibounce.com/doc/#/list/get_list__id_
     *
     * @param string $id                The ID of the list
     * @return EmailList                The list informations
     * @throws OxiBounceException       404 when the list does not exist.
     */
    public function getList(string $id): EmailList
    {
        $route = "/list/" . rawurlencode($id);
        $list = $this->expectObject($this->request("GET", $route), $route);
        return EmailList::mapFromStdClass($list);
    }

    /**
     * Upload a list of email addresses, as a CSV or a JSON file.
     *
     * - CSV: one address per line, or several columns separated by ",", ";", tab or "|"
     *   (the column holding the addresses is detected automatically, a header row is optional).
     *   Maximum size: 20 MB.
     * - JSON: an array of objects having an "email" property; other properties are kept
     *   with the address. Example: `[{"name": "Alice", "email": "alice@example.com"}]`.
     *
     * The format is detected from the extension (.csv / .json), or from the content.
     * The list is created with the status IMPORTING, then becomes WAITING: call startList()
     * to run the analysis (nothing is charged before).
     *
     * Route: POST /list — https://api.oxibounce.com/doc/#/list/post_list
     *
     * @param string      $jsonFile         The path to the CSV or JSON file
     * @param string|null $name             Name of the list (default: the file name).
     * @return EmailList                    The list informations
     * @throws OxiBounceException           666 when the file cannot be read or is not a valid JSON array,
     *                                      400 when the API rejects the file (format, size).
     */
    public function addList(string $jsonFile, ?string $name = null): EmailList
    {
        if (!is_file($jsonFile) || !is_readable($jsonFile)) {
            throw OxiBounceException::library("File not found : " . $jsonFile, OxiBounceException::REASON_FILE_NOT_FOUND);
        }

        $isJson = $this->isJsonFile($jsonFile);
        $fileName = $name !== null && trim($name) !== '' ? trim($name) : basename($jsonFile);

        if ($isJson) {
            $contentType = "application/json";
        } else {
            // The API only accepts CSV files whose name ends with ".csv" (it removes this extension from the list name)
            $contentType = "text/csv";
            if (strtolower(substr($fileName, -4)) !== '.csv') {
                $fileName .= '.csv';
            }
        }

        $result = $this->request("POST", "/list", null, null, $jsonFile, $fileName, "file", null, $contentType);
        return EmailList::mapFromStdClass($this->expectObject($result, "/list"));
    }

    /**
     * Delete a list by its ID (a list being analysed must be stopped first).
     *
     * Route: DELETE /list/{id} — https://api.oxibounce.com/doc/#/list/delete_list__id_
     *
     * @param string $id                The ID of the list
     * @return bool                     True if the list has been deleted (an error throws an exception)
     * @throws OxiBounceException       404 when the list does not exist, 400 "List in progress, please stop it first".
     */
    public function deleteList(string $id): bool
    {
        $result = $this->request("DELETE", "/list/" . rawurlencode($id));
        return $this->isSuccess($result);
    }

    /**
     * Get the results of a list. The list must be DONE or CANCELED (for a CANCELED list,
     * the addresses that were not checked have the result RESULT_CANCELED).
     *
     * Lines without any result (duplicates) are not returned. Each result is an EmailCheckResult;
     * its getStatus() is DONE for a checked address, or EMPTY / INVALID for a line rejected
     * during the import.
     *
     * Route: GET /list/{id}/results — https://api.oxibounce.com/doc/#/list/get_list__id__results
     *
     * @param string $id                The ID of the list
     * @param string|null $filterOn     Filter the results on OK, KO or NOTSURE (use the EmailCheckResult::RESULT_* constants)
     * @return array<EmailCheckResult>  The results of the list
     * @throws OxiBounceException       When the list is not DONE / CANCELED or the filter is invalid (code 0), 404…
     */
    public function getListResults(string $id, ?string $filterOn = null): array
    {

        $filter = null;
        if ($filterOn !== null && trim($filterOn) !== '') {
            $filter = strtoupper(trim($filterOn));
            if ($filter === 'NOT_SURE') {
                // Value of RESULT_NOTSURE up to version 2.0.0
                $filter = EmailCheckResult::RESULT_NOTSURE;
            }
            if (!in_array($filter, self::FILTERS, true)) {
                throw new OxiBounceException(
                    "Filter must be OK, KO or NOTSURE",
                    0,
                    null,
                    null,
                    null,
                    OxiBounceException::REASON_INVALID_ARGUMENT
                );
            }
        }

        // Check that the list exists and is DONE or CANCELED
        $list = $this->getList($id);
        if (($list->getStatus() !== EmailList::STATUS_DONE) && ($list->getStatus() !== EmailList::STATUS_CANCELED)) {
            throw new OxiBounceException(
                "The list must be DONE or CANCELED",
                0,
                null,
                null,
                null,
                OxiBounceException::REASON_INVALID_ARGUMENT
            );
        }

        $route = "/list/" . rawurlencode($id) . "/results";
        $results = $this->request("GET", $route, $filter !== null ? ["filter" => $filter] : null);

        $listResults = [];
        foreach ($this->expectListOfObjects($results, $route) as $row) {
            $ecr = EmailCheckResult::mapFromStdClass($row);
            if ($ecr->getResult() !== '') {
                $listResults[] = $ecr;
            }
        }
        return $listResults;

    }

    /**
     * Start the analysis of a list. The list must be WAITING; the credits are used at this step
     * (one per address, see EmailList::getTotalCost()).
     *
     * Route: POST /list/{id}/start — https://api.oxibounce.com/doc/#/list/post_list__id__start
     *
     * @param string $id                The ID of the list
     * @param bool   $advanced          Advanced analysis using greylisting (more reliable, slower). Default false.
     * @return bool                     True if the list has been started (an error throws an exception)
     * @throws OxiBounceException       402 "Not enough credit", 400 when the list is not WAITING
     *                                  ("List already in progress", "List import in progress"…), 404.
     */
    public function startList(string $id, bool $advanced = false): bool
    {
        $result = $this->request("POST", "/list/" . rawurlencode($id) . "/start", $advanced ? ["adv" => 1] : null);
        return $this->isSuccess($result);
    }

    /**
     * Stop the analysis of a list (its status becomes CANCELED).
     *
     * Route: POST /list/{id}/stop — https://api.oxibounce.com/doc/#/list/post_list__id__stop
     *
     * @param string $id                The ID of the list
     * @return bool                     True if the list has been stopped (an error throws an exception)
     * @throws OxiBounceException       400 "List not in progress", 404.
     */
    public function stopList(string $id): bool
    {
        $result = $this->request("POST", "/list/" . rawurlencode($id) . "/stop");
        return $this->isSuccess($result);
    }

    /**
     * True when the file holds JSON: extension .json, or content starting with "[" or "{".
     * A JSON file must be an array of objects.
     *
     * @throws OxiBounceException When a .json file is not a valid JSON array (code 666).
     */
    private function isJsonFile(string $path): bool
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($extension === 'xlsx' || $extension === 'xls') {
            throw OxiBounceException::library(
                "Only CSV and JSON files can be uploaded (convert " . basename($path) . " to CSV)",
                OxiBounceException::REASON_INVALID_FILE
            );
        }

        if ($extension === 'csv') {
            return false;
        }

        if ($extension !== 'json') {
            $start = (string)file_get_contents($path, false, null, 0, 64);
            $start = ltrim(str_starts_with($start, "\xEF\xBB\xBF") ? substr($start, 3) : $start);
            if (!str_starts_with($start, '[') && !str_starts_with($start, '{')) {
                return false;
            }
        }

        $data = json_decode((string)file_get_contents($path), true);
        if (!is_array($data) || !array_is_list($data) || $data === []) {
            throw OxiBounceException::library(
                "The JSON file must contain a non-empty array of objects having an \"email\" property",
                OxiBounceException::REASON_INVALID_FILE
            );
        }
        return true;
    }

}
