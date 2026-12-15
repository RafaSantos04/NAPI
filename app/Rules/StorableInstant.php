<?php

namespace App\Rules;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Throwable;

/**
 * An ISO-8601 date (`YYYY-MM-DD`) or date-time (`YYYY-MM-DDTHH:MM:SS`, optional
 * fraction, then `Z`, a `+/-HH:MM` offset or nothing, read as UTC), real on the
 * calendar, whose instant in UTC still fits the year 0001 to 9999 range of the
 * storage and of the cast. The `date` rule alone is lenient: it reads a
 * five-digit year as a time of day and accepts `@timestamp` or an overflowing
 * day, silently shifting the instant, and an offset can push the instant out of
 * range (a 500). Input limits of P4-T04, Engineering Manager readings of
 * rounds 4 and 5.
 */
class StorableInstant implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // A JSON number or boolean would be coerced to text by the DTO and read
        // as a date by PHP's parser (a silent shift, or a 500 past year 9999).
        if (! is_string($value)) {
            $fail('The :attribute must be a string in ISO-8601 format.');

            return;
        }

        $matches = [];

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}):(\d{2}):(\d{2})(?:\.\d+)?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)?)?$/', $value, $matches) !== 1
            || ! checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
            || (int) ($matches[4] ?? 0) > 23
            || (int) ($matches[5] ?? 0) > 59
            || (int) ($matches[6] ?? 0) > 59) {
            $fail('The :attribute must be an ISO-8601 date (YYYY-MM-DD) or date-time (YYYY-MM-DDTHH:MM:SS, optional fraction, Z or +/-HH:MM offset).');

            return;
        }

        try {
            $year = CarbonImmutable::parse($value)->utc()->year;
        } catch (Throwable) {
            $fail('The :attribute is not a valid date.');

            return;
        }

        if ($year < 1 || $year > 9999) {
            $fail('The :attribute must be an instant between 0001-01-01T00:00:00Z and 9999-12-31T23:59:59Z.');
        }
    }
}
