<?php

declare(strict_types=1);

namespace Oxemis\OxiBounce\Objects;

use DateTime;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Oxemis\OxiBounce\Configuration;
use stdClass;

/**
 * Base class of the objects returned by the library.
 *
 * Mapping rules:
 * - JSON keys are matched to setters without taking the case into account ("ID" → setId);
 * - unknown keys are ignored (the API may add new fields);
 * - a missing or null value leaves the property at its default value: getters never fail.
 *
 * Subclasses must keep a constructor without required parameters.
 *
 * @phpstan-consistent-constructor
 */
abstract class ApiObject
{

    /**
     * This method is used to transform stdClass objects (returned by calling the api) into
     * ApiObjects. If a class needs a special transformation it can declare a "myMapFromStdClass"
     * method. This method will be called automatically.
     *
     * @param stdClass $s
     * @return static
     */
    public static function mapFromStdClass(stdClass $s)
    {

        $o = new static();

        foreach (get_object_vars($s) as $property => $value) {
            // method_exists() and method calls are case-insensitive in PHP
            $setter = "set" . $property;
            if (method_exists($o, $setter)) {
                $o->{$setter}($value);
            }
        }

        // That method allows custom object loading
        // For example for JSON object with sub structures
        if (method_exists($o, "myMapFromStdClass")) {
            $o->{"myMapFromStdClass"}($s);
        }

        return $o;

    }

    /**
     * Value of the first of the given keys found in $s (case-insensitive), or null.
     */
    protected static function readField(stdClass $s, string ...$names): mixed
    {
        $fields = array_change_key_case(get_object_vars($s), CASE_LOWER);
        foreach ($names as $name) {
            $key = strtolower($name);
            if (array_key_exists($key, $fields)) {
                return $fields[$key];
            }
        }
        return null;
    }

    protected static function toString(mixed $value, string $default = ''): string
    {
        if (is_string($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return (string)$value;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        return $default;
    }

    protected static function toInt(mixed $value, int $default = 0): int
    {
        return self::toNullableInt($value) ?? $default;
    }

    protected static function toNullableInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) || (is_string($value) && is_numeric(trim($value)))) {
            return (int)$value;
        }
        if (is_bool($value)) {
            return $value ? 1 : 0;
        }
        return null;
    }

    /**
     * Booleans may arrive as true/false, 1/0 or "Yes"/"No".
     */
    protected static function toBool(mixed $value, bool $default = false): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if (in_array($v, ['yes', 'true', '1', 'y', 'on'], true)) {
                return true;
            }
            if (in_array($v, ['no', 'false', '0', 'n', 'off', ''], true)) {
                return false;
            }
        }
        return $default;
    }

    /**
     * An instant ("2026-11-29 10:00:00 CET"), in the time zone given by the API. Null when empty or invalid.
     */
    protected static function toDateTime(mixed $value): ?DateTime
    {
        if ($value instanceof DateTimeInterface) {
            return DateTime::createFromInterface($value);
        }
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return new DateTime($value);
        } catch (Exception) {
            return null;
        }
    }

    /**
     * A calendar day ("2026-12-31") at 00:00, Paris time. Null when empty or invalid.
     */
    protected static function toCalendarDay(mixed $value): ?DateTime
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }
        $timezone = new DateTimeZone(Configuration::CALENDAR_TIMEZONE);
        $value = trim($value);

        $day = DateTime::createFromFormat('!Y-m-d', substr($value, 0, 10), $timezone);
        if ($day !== false && preg_match('/^\d{4}-\d{2}-\d{2}/', $value) === 1) {
            return $day;
        }

        try {
            $date = new DateTime($value, $timezone);
        } catch (Exception) {
            return null;
        }
        return $date->setTimezone($timezone)->setTime(0, 0);
    }

}
