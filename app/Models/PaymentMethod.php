<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Settings of one payment method (系统设置 → 支付方式). Credentials are encrypted with APP_KEY.
 * Read them through App\Payments\PaymentSettings, which falls back to .env.
 */
#[Fillable(['code', 'is_enabled', 'mode', 'credentials', 'options', 'updated_by'])]
class PaymentMethod extends Model
{
    protected $primaryKey = 'code';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @return BelongsTo<Admin, $this>
     */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'updated_by');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'credentials' => 'encrypted:array',
            'options' => 'array',
        ];
    }
}
