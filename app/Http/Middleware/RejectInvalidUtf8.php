<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Text that is not valid UTF-8 never reaches validation, route binding or
 * PostgreSQL, which rejects it with a 500 (FIND-026, ADR-0013 item 26). The
 * request is malformed rather than invalid, hence 400 and not 422.
 *
 * U+0000 is valid UTF-8, but PostgreSQL stores no null character: the driver
 * cuts the value there, and bcrypt throws (FIND-043). Same refusal. TrimStrings
 * runs before, so one at either end of a trimmed field is gone by then.
 *
 * Checks query and form keys and values (nested arrays included), the decoded
 * JSON included, and a raw JSON body. The path is already checked by Laravel's
 * global ValidatePathEncoding (400, "Malformed URL."), and every route
 * parameter is a ULID or a number. Uploaded files are binary and stay out.
 */
class RejectInvalidUtf8
{
    public function handle(Request $request, Closure $next): Response
    {
        $isValidUtf8 = fn (string $text): bool => mb_check_encoding($text, 'UTF-8');
        $hasNoNull = fn (string $text): bool => ! str_contains($text, "\0");

        if (! $this->everyText($request, $isValidUtf8) || ($request->isJson() && ! $isValidUtf8($request->getContent()))) {
            throw new BadRequestHttpException('The request contains text that is not valid UTF-8.');
        }

        // In JSON the character only exists after decoding, as \u0000; a raw
        // one is not JSON at all.
        if (! $this->everyText($request, $hasNoNull)) {
            throw new BadRequestHttpException('The request contains a null character.');
        }

        return $next($request);
    }

    /**
     * @param  Closure(string): bool  $passes
     */
    private function everyText(Request $request, Closure $passes): bool
    {
        return $this->everyTextIn($request->query->all(), $passes)
            && $this->everyTextIn($request->request->all(), $passes);
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @param  Closure(string): bool  $passes
     */
    private function everyTextIn(array $input, Closure $passes): bool
    {
        foreach ($input as $key => $value) {
            if (is_string($key) && ! $passes($key)) {
                return false;
            }

            if (is_array($value) ? ! $this->everyTextIn($value, $passes) : (is_string($value) && ! $passes($value))) {
                return false;
            }
        }

        return true;
    }
}
