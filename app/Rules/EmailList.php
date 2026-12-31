<?php

namespace App\Rules;

use Closure;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Several e-mail addresses in one field, separated by commas, semicolons or new lines
 * (full-width ，； too). At most MAX addresses; each is checked like Laravel's `email` rule.
 */
class EmailList implements ValidationRule
{
    public const MAX = 10;

    /**
     * The addresses in the text: trimmed, empty parts dropped, repeats (ignoring case) kept once.
     *
     * @return list<string>
     */
    public static function split(mixed $value): array
    {
        $addresses = [];

        foreach (preg_split('/[,;，；\r\n]+/u', is_string($value) ? $value : '') ?: [] as $part) {
            $address = trim($part);

            if ($address !== '') {
                $addresses[mb_strtolower($address)] ??= $address;
            }
        }

        return array_values($addresses);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            $fail(':attribute请填写邮箱地址。');

            return;
        }

        $addresses = self::split($value);

        if (count($addresses) > self::MAX) {
            $fail(':attribute最多填 '.self::MAX.' 个邮箱。');

            return;
        }

        foreach ($addresses as $address) {
            if (mb_strlen($address) > 255 || ! (new EmailValidator)->isValid($address, new RFCValidation)) {
                $fail(':attribute里的「'.Str::limit($address, 60).'」不是有效的邮箱地址。');

                return;
            }
        }
    }
}
