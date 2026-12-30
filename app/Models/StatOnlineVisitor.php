<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Last activity of an anonymous visitor, for "online now" and for telling when a new visit starts.
 */
class StatOnlineVisitor extends Model
{
    protected $primaryKey = 'visitor';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime'];
    }
}
