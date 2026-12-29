<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daily totals built from stat_events by `php artisan stats:rollup` (kept forever).
 * dimension '' is the day's total; otherwise key is e.g. a product ID, a country code or a path.
 */
class StatDaily extends Model
{
    protected $table = 'stat_daily';

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'day' => 'date:Y-m-d',
            'count' => 'integer',
            'visitors' => 'integer',
        ];
    }
}
