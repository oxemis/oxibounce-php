# Official OxiBounce PHP Wrapper

![MIT License](https://img.shields.io/badge/license-MIT-007EC7.svg?style=flat-square)
![Current Version](https://img.shields.io/badge/version-2.1.0-green.svg)
![PHP](https://img.shields.io/badge/php-%3E%3D8.1-777BB4.svg)

## Overview

This repository contains the official PHP wrapper for the [OxiBounce API](https://api.oxibounce.com/doc/).
You don't need to know the API to use it: every route is available as a PHP method.

OxiBounce verifies email addresses. It checks that an address is well formed and that it
**really exists**, without sending any message. To get started, create an account on
[account.oxemis.com](https://account.oxemis.com/): free credits are offered when you open it.

## Table of contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Quick start](#quick-start)
- [Authentication](#authentication)
- [Client options](#client-options)
- [Your account](#your-account)
- [Checking an email the best way](#checking-an-email-the-best-way)
- [Synchronous check](#synchronous-check)
- [Asynchronous check](#asynchronous-check)
- [Understanding the results](#understanding-the-results)
- [Managing lists](#managing-lists)
- [Error handling](#error-handling)
- [Pagination](#pagination)
- [Upgrading from 2.0](#upgrading-from-20)
- [Links](#links)
- [Contribute / Need help?](#contribute--need-help)

## Requirements

- PHP **8.1** or higher, with the `json` extension;
- [Composer](https://getcomposer.org/).

## Installation

```bash
composer require oxemis/oxibounce
```

## Quick start

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\Objects\EmailCheckResult;

$client = new OxiBounceClient('your API login', 'your API password');

// Check one address, waiting at most 10 seconds
$results = $client->checkAPI->checkEmails('john.doe@example.com', 10);

foreach ($results as $email => $result) {
    echo $email . ' : ' . $result->getResult() . ' (' . $result->getReason() . ")\n";
}
```

## Authentication

Create your API login and password in [your account](https://account.oxemis.com),
"**OxiBounce**" section, "**API — For developers**" block: "**Manage my API keys**", then
"**Create an API key**". API access is included in the price: each address checked uses one credit.

We recommend keeping them out of your code, for example in environment variables:

```bash
export OXIBOUNCE_API_LOGIN='your API login'
export OXIBOUNCE_API_PWD='your API password'
```

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;

$client = new OxiBounceClient(getenv('OXIBOUNCE_API_LOGIN'), getenv('OXIBOUNCE_API_PWD'));
```

The library sends them in a standard HTTP Basic `Authorization` header.

## Client options

The constructor accepts an optional third parameter:

```php
$client = new OxiBounceClient($login, $password, [
    'timeout'         => 30,          // total timeout of a request, in seconds (default 30)
    'connect_timeout' => 10,          // connection timeout, in seconds (default 10)
    'max_retries'     => 3,           // retries on "429 Too Many Requests" (default 3, Retry-After is honoured)
    'user_agent'      => 'my-app/1.0',// appended to the User-Agent header
    'base_url'        => 'https://api.oxibounce.com', // default
]);
```

Unknown options throw an `InvalidArgumentException`, so a typo does not go unnoticed.
For tests, the `handler` option accepts a Guzzle handler (e.g. a `GuzzleHttp\Handler\MockHandler`).

All the components of a client (`userAPI`, `checkAPI`, `listAPI`) share one HTTP connection.
`$client->getLastResponse()` returns the last HTTP response (status, headers, body), which can help debugging.

## Your account

`$client->userAPI->getUser()` returns a `User` object:

| Method | Returns |
|---|---|
| `getEmail()` | Email of the account. |
| `getCredits()` | Remaining credits (one credit = one address checked). |
| `getCreditsValidBefore()` | **Last day of validity** of the credits, **inclusive**, as a `DateTime` at 00:00 Paris time, or `null` if the account has never received credits. The credits can be used during that whole day and expire the next day. |

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;

$client = new OxiBounceClient(getenv('OXIBOUNCE_API_LOGIN'), getenv('OXIBOUNCE_API_PWD'));
$user = $client->userAPI->getUser();

echo "Account : " . $user->getEmail() . "\n";
echo "Remaining credits : " . $user->getCredits() . "\n";

$lastDay = $user->getCreditsValidBefore();
if ($lastDay !== null) {
    echo "Credits valid until : " . $lastDay->format('Y-m-d') . " (included)\n";
}
```

## Checking an email the best way

OxiBounce lets you check addresses in three ways:

- **Synchronously** (`checkEmails()`): the best choice to validate an address typed in a form.
  You set a timeout after which the method returns, so that your users are never blocked.
  The more time you allow, the better the results.
- **Asynchronously** (`runCheckAsync()` then `getCheckResultAsync()`): the best results,
  for a background worker for instance.
- **Lists** (`listAPI`): to check a whole file (thousands of addresses or more). This is much
  more efficient than checking the addresses one by one.

> **The complete validation of an email address can take time!**
>
> Many tests are carried out, some of which depend on the performance of the mail servers of
> the addresses tested. We always do our best to answer within seconds, but sometimes the
> whole test takes several minutes.
>
> **If you are limited by time, use the synchronous method with an appropriate timeout.**

Both check methods accept several addresses, as a string separated by `;` or as an array.
Batches of any size are supported: the library splits the requests for you (the API accepts
100 test IDs per call). One credit is used per address.

**Advanced analysis (greylisting).** Some servers delay their answer on purpose ("greylisting").
Pass `true` as the `$advanced` parameter to wait for them: the result is more reliable, but
the check takes longer (up to several minutes).

## Synchronous check

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\Objects\EmailCheckResult;

$client = new OxiBounceClient(getenv('OXIBOUNCE_API_LOGIN'), getenv('OXIBOUNCE_API_PWD'));

// Second parameter: timeout in seconds (0 = wait until every check is complete).
// Third parameter: advanced analysis with greylisting (optional, default false).
$results = $client->checkAPI->checkEmails('john.doe@example.com;jane.doe@example.com', 10);

foreach ($results as $result) {
    if (!$result->isDone()) {
        // The timeout was reached before the end of this check
        echo $result->getEmail() . " : the test is still 'PENDING'.\n";
        continue;
    }

    switch ($result->getResult()) {
        case EmailCheckResult::RESULT_OK:
            echo $result->getEmail() . " is valid!\n";
            break;
        case EmailCheckResult::RESULT_KO:
            echo $result->getEmail() . " is invalid (" . $result->getReason() . ")!\n";
            break;
        case EmailCheckResult::RESULT_NOTSURE:
            // The tests did not reveal whether the address is valid or not.
            // getReason() and the other properties (isRisky()…) help you decide.
            echo $result->getEmail() . " is not sure (" . $result->getReason() . ").\n";
            break;
    }
}
```

The result is indexed by email address.

> **What to do with "PENDING" checks (timeout reached)?**
>
> Short answer: consider them as "NOTSURE".
>
> You can also store their ID (`$result->getId()`) and get the result later with
> `$client->checkAPI->getCheckResultAsyncFromId()`.

## Asynchronous check

**Step 1: start the checks.** Keep the returned array (one `EmailCheck` per address), or the IDs.

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\Objects\EmailCheckResult;

$client = new OxiBounceClient(getenv('OXIBOUNCE_API_LOGIN'), getenv('OXIBOUNCE_API_PWD'));

// One address, several addresses separated by ";", or an array of addresses
$tests = $client->checkAPI->runCheckAsync(['john.doe@example.com', 'jane.doe@example.com']);

foreach ($tests as $test) {
    echo $test->getEmail() . " → test #" . $test->getId() . "\n";
}
```

**Step 2: get the status and the results.** Ask again until no check is "PENDING".
Remember that a check can take minutes.

```php
do {
    sleep(2);
    $results = $client->checkAPI->getCheckResultAsync($tests);

    $pending = false;
    foreach ($results as $result) {
        if ($result->isPending()) {
            $pending = true;
        }
    }
} while ($pending);

foreach ($results as $result) {
    echo $result->getEmail() . " : " . $result->getResult() . "\n";
}
```

From the IDs only (for instance stored in your database):

```php
$results = $client->checkAPI->getCheckResultAsyncFromId('19211;19212');
```

## Understanding the results

`getResult()` returns one of:

| Constant | Value | Meaning |
|---|---|---|
| `EmailCheckResult::RESULT_OK` | `OK` | The tests indicate that the address is valid and works. |
| `EmailCheckResult::RESULT_KO` | `KO` | The address does not work (or no longer works), or it is classified as dangerous. |
| `EmailCheckResult::RESULT_NOTSURE` | `NOTSURE` | Impossible to know without really sending a message. `getReason()` tells why. |
| `EmailCheckResult::RESULT_EMPTY` | `EMPTY` | Lists only: empty line of the file. |
| `EmailCheckResult::RESULT_CANCELED` | `CANCELED` | Lists only: the list was stopped before this address was checked. |

While a check is PENDING, `getResult()` returns `""`.

`getReason()` gives the detailed code. The most common ones have a constant
(`EmailCheckResult::REASON_*`):

| Code | Constant | Meaning |
|---|---|---|
| `OK` | `REASON_OK` | Valid address. |
| `ACCEPT_ALL` | `REASON_ACCEPT_ALL` | The most common `NOTSURE` code: the server accepts every address, even invented ones. The address can be used, but only a real sending tells whether it exists. |
| `ERR_GREYLIST` | `REASON_GREYLIST` | The server uses greylisting; the address is probably good (see the advanced analysis). |
| `ERR_DOESNOTEXIST` | `REASON_DOES_NOT_EXIST` | The mail server says that the address does not exist. |
| `ERR_NO_MX` | `REASON_NO_MX` | The domain cannot receive emails. |
| `ERR_INVALID_FORMAT` | `REASON_INVALID_FORMAT` | Invalid format. |
| `ERR_DISPOSABLE` | `REASON_DISPOSABLE` | Disposable address. |
| `ERR_DONOTSEND_*` | `REASON_DO_NOT_SEND_PREFIX` | Dangerous address: do not send to it. |
| `ERR_TIMEOUT`, `ERR_CNX`, `ERR_BL`… | `REASON_TIMEOUT`, `REASON_CONNECTION`, `REASON_BL`… | The server could not be queried: the address could not be judged. |

The full list is in our FAQ:
[OxiBounce return codes](https://faq.oxemis.com/en/faq/oxibounce/documentation-oxibounce-return-codes).

The other properties of `EmailCheckResult`, documented in the class:

| Method | Meaning |
|---|---|
| `getDomain()` | The domain of the address. |
| `isFormatValid()` | True if the address has a valid format. |
| `isDisposable()` | The address is a disposable address. Disposable addresses can be dangerous because they are not necessarily associated with a single recipient (it is sometimes enough to know the address to read its content). **Never send confidential information to such addresses.** |
| `isFreemail()` | The address is a "free" address, not associated with a particular company. |
| `isRisky()` | The address or its domain is identified as potentially dangerous. **It is strongly recommended not to send to these addresses, to preserve your reputation.** |
| `isRobot()` | The address seems to belong to a robot rather than a person or a department. **Spamtraps hide behind some of these addresses**: be very careful. |
| `isRole()` | The address is that of a department or a generic address (contact@…). |
| `getMailSystem()` | The email system of the owner of the address, when identified (e.g. "Microsoft"). |
| `getSuggestion()` | For an invalid address, a suggested correction (gmial.com → gmail.com for example). **To be used with caution, after a manual validation.** |
| `getId()`, `getEmail()`, `getStatus()` | ID of the test, address, status (`PENDING` or `DONE`). |

## Managing lists

Lists are the efficient way to check many addresses: upload a file, start its analysis,
follow it, then download the results.

**Upload a list.** CSV and JSON files are accepted:

- **CSV**: one address per line, or several columns separated by `,`, `;`, tab or `|`. The
  column holding the addresses is detected automatically and the header row is optional.
  Maximum size: 20 MB.
- **JSON**: an array of objects having an `email` property, e.g.
  `[{"name": "Alice", "email": "alice@example.com"}]`. Other properties are kept with the address.

The format is detected from the extension (`.csv`, `.json`) or from the content.

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\Objects\EmailList;

$client = new OxiBounceClient(getenv('OXIBOUNCE_API_LOGIN'), getenv('OXIBOUNCE_API_PWD'));

// Upload a file; the second parameter (optional) names the list
$list = $client->listAPI->addList('./customers.csv', 'Customers 2026');

echo 'List uploaded as #' . $list->getId() . "\n";
```

**Wait for the import.** The list starts with the status `IMPORTING`, then becomes `WAITING`
(or `ERROR` if no address was found). Its counters are then available:

```php
do {
    sleep(2);
    $list = $client->listAPI->getList((string)$list->getId());
} while ($list->getStatus() === EmailList::STATUS_IMPORTING);

echo $list->getNbEmails() . " lines, "
   . $list->getNbEmails_Duplicate() . " duplicates, "
   . $list->getNbEmails_Empty() . " empty, "
   . $list->getNbEmails_InvalidFormat() . " invalid formats\n";
echo "Cost : " . $list->getTotalCost() . " credits\n";
```

**Start the analysis.** The credits are used at this step. The second parameter (optional)
runs the advanced analysis with greylisting.

```php
$client->listAPI->startList((string)$list->getId());
```

**Follow the analysis.** The status becomes `PENDING`, then `DONE`:

```php
$list = $client->listAPI->getList((string)$list->getId());
echo "List is : " . $list->getStatus() . "\n"; // PENDING, DONE, CANCELED…
```

| Status | Meaning |
|---|---|
| `EmailList::STATUS_IMPORTING` | The file is being imported. |
| `EmailList::STATUS_WAITING` | Ready: call `startList()`. |
| `EmailList::STATUS_PENDING` | The analysis is running. |
| `EmailList::STATUS_DONE` | The analysis is complete. |
| `EmailList::STATUS_CANCELED` | Stopped by `stopList()`. |
| `EmailList::STATUS_ERROR` | The import failed (e.g. no address found in the file). |

**Get the results** (the list must be `DONE` or `CANCELED`). You can keep only one result
with the second parameter (`RESULT_OK`, `RESULT_KO` or `RESULT_NOTSURE`):

```php
use Oxemis\OxiBounce\Objects\EmailCheckResult;

$results = $client->listAPI->getListResults((string)$list->getId());
foreach ($results as $emailCheckResult) {
    echo $emailCheckResult->getEmail() . " : " . $emailCheckResult->getResult()
       . " (" . $emailCheckResult->getReason() . ")\n";
}

// Only the invalid addresses
$invalid = $client->listAPI->getListResults((string)$list->getId(), EmailCheckResult::RESULT_KO);
```

Each result is an `EmailCheckResult`. Its `getStatus()` is `DONE` for a checked address, or
`INVALID` / `EMPTY` for a line rejected during the import. Duplicates are not returned.

**Stop or delete a list.** A list being analysed must be stopped before it can be deleted.

```php
$client->listAPI->stopList((string)$list->getId());
$client->listAPI->deleteList((string)$list->getId());
```

Get all your lists with `$client->listAPI->getLists()` (an empty array if you have none).

## Error handling

Every error throws an `Oxemis\OxiBounce\OxiBounceException`:

| Method | Content |
|---|---|
| `getCode()` | The HTTP status (400, 401, 402, 404…), `0` for a network error, `666` (`OxiBounceException::CODE_LIBRARY`) for an error detected by the library (file not found, invalid answer). |
| `getMessage()` | The message of the API, e.g. `Not enough credit`, `List already in progress`. |
| `getReason()` | A stable code: `HTTP_ERROR`, `NETWORK_ERROR`, `TOO_MANY_REQUESTS`, `INVALID_RESPONSE`, `FILE_NOT_FOUND`, `INVALID_FILE`, `INVALID_ARGUMENT` (constants `OxiBounceException::REASON_*`). |
| `getHttpStatus()` | The HTTP status, or `null` when there was no answer. |
| `getResponseBody()` | The raw body of the answer, or `null`. |
| `getDetails()` | Additional details sent by the API, or `null`. |
| `getPrevious()` | For network errors (DNS, timeout, connection refused): the original exception. |

```php
<?php
require_once 'vendor/autoload.php';

use Oxemis\OxiBounce\OxiBounceClient;
use Oxemis\OxiBounce\OxiBounceException;

$client = new OxiBounceClient(getenv('OXIBOUNCE_API_LOGIN'), getenv('OXIBOUNCE_API_PWD'));

try {
    $client->listAPI->startList('123456');
} catch (OxiBounceException $e) {
    switch ($e->getCode()) {
        case 401:
            echo "Invalid API login or password\n";
            break;
        case 402:
            echo "Not enough credits to check this list\n";
            break;
        case 404:
            echo "Unknown list\n";
            break;
        case 0:
            echo "The API could not be reached: " . $e->getMessage() . "\n";
            break;
        default:
            echo "Error " . $e->getCode() . " : " . $e->getMessage() . "\n";
    }
}
```

When the API answers "429 Too Many Requests", the library waits (as told by the
`Retry-After` header) and tries again, up to `max_retries` times.

## Pagination

No route of the OxiBounce API is paginated: `getLists()` and `getListResults()` return
everything at once. For very large lists, keep in mind that the whole result is loaded in memory.

## Upgrading from 2.0

Version 2.1 is compatible with 2.0: your code keeps working. Things to know:

- `EmailCheckResult::RESULT_NOTSURE` is now `"NOTSURE"`, the value really sent by the API.
  It was `"NOT_SURE"` and never matched any result. If you compared results with the string
  `"NOT_SURE"` yourself, use the constant instead.
- `getListResults()` now returns the results (it always returned an empty array), and its
  filter works.
- `isRole()` now returns the value sent by the API (it always failed).
- PHP 8.1 or higher is required.

See [CHANGELOG.md](CHANGELOG.md) for the complete list.

## Links

- [OxiBounce API documentation](https://api.oxibounce.com/doc/)
- [OxiBounce FAQ](https://faq.oxemis.com/en)
- [OxiBounce return codes](https://faq.oxemis.com/en/faq/oxibounce/documentation-oxibounce-return-codes)
- [What are Accept-All emails?](https://faq.oxemis.com/en/faq/oxibounce/what-are-accept-all-emails)

## Contribute / Need help?

Feel free to ask anything, and contribute to this project.

```bash
composer install
composer test      # unit tests (no network: the HTTP answers are simulated)
composer analyse   # static analysis (PHPStan, level max)
```

Need help? 👉 support@oxemis.com
