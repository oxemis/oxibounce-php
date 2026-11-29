# Changelog

All notable changes to this project are documented in this file.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.1.0] - Unreleased

Compatible with 2.0.0: code written for 2.0.0 keeps working without any change.

### Added

- `User::getCreditsValidBefore()`: last day of validity of the credits, inclusive
  (`DateTime` at 00:00, Europe/Paris), or `null` when the account has never received credits.
- Advanced analysis (greylisting): optional `$advanced` parameter on
  `CheckAPI::runCheckAsync()`, `CheckAPI::checkEmails()` and `ListAPI::startList()`.
- `CheckAPI::runCheckAsync()` and `CheckAPI::checkEmails()` also accept an array of addresses.
- `CheckAPI::getCheckResultAsync()` also accepts test IDs (int or string) in the array.
- `ListAPI::addList()` uploads CSV files as well as JSON files (detected from the extension
  or the content), and accepts an optional list name as second parameter.
- Constants:
  - `EmailCheckResult::RESULT_EMPTY`, `RESULT_CANCELED` (lines of list results);
  - `EmailCheckResult::REASON_*` for the detailed codes (`REASON_ACCEPT_ALL`,
    `REASON_DOES_NOT_EXIST`, `REASON_NO_MX`, `REASON_GREYLIST`…);
  - `EmailCheck::STATUS_EMPTY`, `STATUS_DUPLICATE`, `STATUS_INVALID` (lines of list results);
  - `Configuration::MAX_CHECK_IDS`, `DEFAULT_TIMEOUT`, `DEFAULT_CONNECT_TIMEOUT`,
    `DEFAULT_MAX_RETRIES`, `CALENDAR_TIMEZONE`.
- `EmailCheck::isDone()` and `EmailCheck::isPending()`.
- Client options (third parameter of `OxiBounceClient`): `base_url`, `timeout`,
  `connect_timeout`, `max_retries`, `user_agent`, `handler`.
- Automatic retry on "429 Too Many Requests", honouring the `Retry-After` header.
- `OxiBounceClient::getLastResponse()`: last HTTP response (status, headers, body).
- `OxiBounceException::getHttpStatus()`, `getResponseBody()`, `getReason()`, `getDetails()`,
  `isNetworkError()` and the `REASON_*` constants.
- Unit tests (PHPUnit, simulated HTTP answers) and static analysis (PHPStan, level max).

### Fixed

- `checkEmails()` keeps waiting when a poll fails for a transient reason (network error, timeout, 429, 5xx):
  the next poll tries again, up to `CheckAPI::MAX_POLL_FAILURES` (5) consecutive failures. A 4xx error still
  ends the wait at once. Before, one failed poll lost results the addresses were already charged for.
- `ListAPI::getListResults()` always returned an empty array (it read a `result` key
  instead of `Result`).
- `EmailCheckResult::RESULT_NOTSURE` was `"NOT_SURE"`, but the API sends `"NOTSURE"`: the
  constant never matched a result. It is now `"NOTSURE"`.
- The `$filterOn` parameter of `ListAPI::getListResults()` only accepted `"NOT_SURE"`, which
  the API ignored (all the results were returned). It now accepts `OK`, `KO` and `NOTSURE`,
  in any case; `"NOT_SURE"` is still accepted and translated.
- `EmailCheckResult::isRole()` always failed ("must not be accessed before initialization"):
  the `IsRole` field was never read.
- Getters no longer fail on a field missing from the answer or on a check still `PENDING`
  (strings default to `""`, booleans to `false`), and setters no longer fail on a `null` value
  (e.g. a list line without details).
- `CheckAPI::checkEmails()` and `CheckAPI::getCheckResultAsync()` failed with more than
  100 addresses ("Too many ids to check. Maximum is 100"): the IDs are now sent in batches of 100.
- `ListAPI::getLists()` failed when the account had no list (the API answers 404, or 204):
  it now returns an empty array.
- Network errors (DNS, connection refused, timeout) escaped as Guzzle exceptions, and an error
  without response caused a fatal error: they are now an `OxiBounceException` (code 0, original
  exception in `getPrevious()`).
- A valid but empty JSON answer (`[]`) was treated as an invalid answer.
- The addresses of `CheckAPI::runCheckAsync()` are sent in the body of the request instead of
  the URL (they no longer appear in server logs, and long batches no longer hit URL limits).
- Implicitly nullable parameters (deprecated in PHP 8.4) removed.
- The `Authorization` header now uses the standard `Basic <credentials>` form.
- README: the asynchronous example did not compile, the version badge said 1.0.0 and the
  required PHP version was wrong.

### Changed

- PHP 8.1 or higher is required (the code already required PHP 8.0).
- One HTTP client is shared by all the components of a client.
- List IDs are URL-encoded in the routes.

### Deprecated

- Nothing is deprecated in this version. The legacy filter value `"NOT_SURE"` of
  `ListAPI::getListResults()` is still accepted but should be replaced with
  `EmailCheckResult::RESULT_NOTSURE`.

## [2.0.0] - 2024-10-21

### Added

- List functions: `ListAPI` (`getLists()`, `getList()`, `addList()`, `deleteList()`,
  `startList()`, `stopList()`, `getListResults()`).

## [1.0.0]

- First version: `UserAPI` and `CheckAPI`.
