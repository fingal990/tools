<?php

namespace App\Models\Concerns;

/**
 * Resolves localized database attributes based on the active application locale.
 */
trait HasLocalizedFields
{
    public function localized(string $field): mixed
    {
        if (app()->getLocale() === 'zh_CN') {
            $zhValue = $this->getAttribute("{$field}_zh");

            if (is_string($zhValue) ? $zhValue !== '' : $zhValue !== null) {
                return $zhValue;
            }
        }

        return $this->getAttribute($field);
    }
}
