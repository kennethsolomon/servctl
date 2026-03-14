<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class ValidDomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (empty($value)) {
            return;
        }

        if (! is_string($value)) {
            $fail('The :attribute must be a valid domain name or IP address.');

            return;
        }

        if (filter_var($value, FILTER_VALIDATE_IP)) {
            return;
        }

        if (! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9\-\.]+\.[a-zA-Z]{2,}$/', $value)) {
            $fail('The :attribute must be a valid domain name or IP address.');
        }
    }
}
