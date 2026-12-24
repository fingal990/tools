<?php

namespace App\Services\Catalog;

final class ImportResult
{
    public int $created = 0;

    public int $updated = 0;

    /**
     * @var list<string>
     */
    public array $errors = [];

    public function summary(): string
    {
        $failed = count($this->errors);

        return "{$this->created} created, {$this->updated} updated".($failed > 0 ? ", {$failed} ".str('row')->plural($failed).' skipped' : '').'.';
    }
}
