<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One anonymous page view or action (工作台 → 访问统计). Kept for 90 days, then only the daily
 * totals in stat_daily remain. Never holds an IP address.
 */
class StatEvent extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'day' => 'date:Y-m-d',
            'is_entry' => 'boolean',
            'subject_id' => 'integer',
            'product_id' => 'integer',
            'results' => 'integer',
        ];
    }
}
