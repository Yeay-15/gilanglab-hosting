<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Allowlist URL Git (ADR-07/PRD bag. 6.2): hanya https ke github.com/
 * gitlab.com atau SSH git@github.com:/git@gitlab.com:. Host selain itu
 * (termasuk IP private/loopback, file://, ext::) selalu ditolak.
 */
class GitRepoUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail('URL Git harus berupa teks.');

            return;
        }

        $https = '/^https:\/\/(github\.com|gitlab\.com)\/[A-Za-z0-9_.\-]+\/[A-Za-z0-9_.\-]+?\/?$/';
        $ssh = '/^git@(github\.com|gitlab\.com):[A-Za-z0-9_.\-]+\/[A-Za-z0-9_.\-]+$/';

        if (! preg_match($https, $value) && ! preg_match($ssh, $value)) {
            $fail('URL Git hanya boleh https://github.com/... , https://gitlab.com/... , git@github.com:... , atau git@gitlab.com:...');
        }
    }
}
