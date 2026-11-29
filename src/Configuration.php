<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce;

/**
 * Library-wide constants.
 */
class Configuration
{
    /** Version of this library (sent in the User-Agent header). */
    public const WRAPPER_VERSION = "2.1.0";

    /** Prefix of the User-Agent header. */
    public const USER_AGENT = 'oxibounce-php/';

    /** Default base URL of the OxiBounce API. */
    public const MAIN_URL = 'https://api.oxibounce.com';

    /** Maximum number of test IDs accepted by GET /check in one call (the library splits larger batches). */
    public const MAX_CHECK_IDS = 100;

    /** Default total timeout of a request, in seconds. */
    public const DEFAULT_TIMEOUT = 30.0;

    /** Default connection timeout, in seconds. */
    public const DEFAULT_CONNECT_TIMEOUT = 10.0;

    /** Default number of retries when the API answers "429 Too Many Requests". */
    public const DEFAULT_MAX_RETRIES = 3;

    /** Time zone of calendar days returned by the API (e.g. the last day of validity of credits). */
    public const CALENDAR_TIMEZONE = 'Europe/Paris';
}
