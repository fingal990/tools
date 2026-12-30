<?php

namespace App\Models;

use Database\Factories\ProductSpecFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * LED display parameters of one product. Sizes are in millimetres, weight in
 * kilograms, power in watts per square metre.
 */
#[Fillable([
    'model', 'pixel_pitch', 'led_type', 'encapsulation', 'environment',
    'module_width', 'module_height', 'cabinet_width', 'cabinet_height', 'cabinet_weight',
    'max_power', 'avg_power', 'brightness', 'refresh_rate', 'ip_rating', 'service_access', 'extra', 'note',
])]
class ProductSpec extends Model
{
    /** @use HasFactory<ProductSpecFactory> */
    use HasFactory;

    public const ENCAPSULATIONS = ['SMD', 'GOB', 'COB'];

    public const ENVIRONMENTS = ['indoor' => 'Indoor', 'outdoor' => 'Outdoor'];

    /**
     * Fields a bulk edit or CSV import may set, besides `extra` and `note`.
     */
    public const FIELDS = [
        'model', 'pixel_pitch', 'led_type', 'encapsulation', 'environment',
        'module_width', 'module_height', 'cabinet_width', 'cabinet_height', 'cabinet_weight',
        'max_power', 'avg_power', 'brightness', 'refresh_rate', 'ip_rating', 'service_access',
    ];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Pixel pitch, cabinet width and height are known: the quote calculator can use it.
     */
    public function isCabinet(): bool
    {
        return $this->pitch() > 0 && $this->cabinet_width > 0 && $this->cabinet_height > 0;
    }

    public function pitch(): float
    {
        return (float) $this->pixel_pitch;
    }

    /**
     * "4.81" rather than "4.810".
     */
    public function pitchLabel(): ?string
    {
        return $this->pitch() > 0 ? rtrim(rtrim(number_format($this->pitch(), 3, '.', ''), '0'), '.') : null;
    }

    /**
     * Dots along a length in millimetres.
     */
    public function dots(?int $millimetres): ?int
    {
        return $this->pitch() > 0 && $millimetres > 0 ? (int) round($millimetres / $this->pitch()) : null;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    public function moduleResolution(): ?array
    {
        $w = $this->dots($this->module_width);
        $h = $this->dots($this->module_height);

        return $w && $h ? [$w, $h] : null;
    }

    /**
     * @return array{0: int, 1: int}|null
     */
    public function cabinetResolution(): ?array
    {
        $w = $this->dots($this->cabinet_width);
        $h = $this->dots($this->cabinet_height);

        return $w && $h ? [$w, $h] : null;
    }

    /**
     * Modules across and down one cabinet.
     *
     * @return array{0: int, 1: int}|null
     */
    public function modulesPerCabinet(): ?array
    {
        if (! ($this->module_width > 0 && $this->module_height > 0 && $this->cabinet_width > 0 && $this->cabinet_height > 0)) {
            return null;
        }

        return [max(1, (int) round($this->cabinet_width / $this->module_width)), max(1, (int) round($this->cabinet_height / $this->module_height))];
    }

    /**
     * Dots per square metre.
     */
    public function pixelDensity(): ?int
    {
        return $this->pitch() > 0 ? (int) round(1_000_000 / ($this->pitch() ** 2)) : null;
    }

    /**
     * Validation rules for the fixed fields (admin form, bulk edit, CSV import).
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        $size = ['nullable', 'integer', 'min:1', 'max:20000'];
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];

        return [
            'model' => $text(100),
            'pixel_pitch' => ['nullable', 'numeric', 'min:0.1', 'max:200', 'decimal:0,3'],
            'led_type' => $text(50),
            'encapsulation' => ['nullable', 'string', 'in:'.implode(',', self::ENCAPSULATIONS)],
            'environment' => ['nullable', 'string', 'in:'.implode(',', array_keys(self::ENVIRONMENTS))],
            'module_width' => $size,
            'module_height' => $size,
            'cabinet_width' => $size,
            'cabinet_height' => $size,
            'cabinet_weight' => ['nullable', 'numeric', 'min:0', 'max:10000', 'decimal:0,2'],
            'max_power' => ['nullable', 'integer', 'min:0', 'max:60000'],
            'avg_power' => ['nullable', 'integer', 'min:0', 'max:60000'],
            'brightness' => $text(100),
            'refresh_rate' => $text(100),
            'ip_rating' => $text(50),
            'service_access' => $text(150),
        ];
    }

    /**
     * 中文字段名，用于校验提示。
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'model' => '型号', 'pixel_pitch' => '点间距', 'led_type' => '灯珠型号', 'encapsulation' => '封装工艺',
            'environment' => '使用环境', 'module_width' => '模组宽度', 'module_height' => '模组高度',
            'cabinet_width' => '箱体宽度', 'cabinet_height' => '箱体高度', 'cabinet_weight' => '箱体重量',
            'max_power' => '最大功耗', 'avg_power' => '平均功耗', 'brightness' => '亮度', 'refresh_rate' => '刷新率',
            'ip_rating' => '防护等级', 'service_access' => '维护方式',
        ];
    }

    /**
     * Validated input → column values; empty strings become null.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function attributesFrom(array $input): array
    {
        $integers = ['module_width', 'module_height', 'cabinet_width', 'cabinet_height', 'max_power', 'avg_power'];
        $values = [];

        foreach (self::FIELDS as $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }

            $value = is_string($input[$field]) ? trim($input[$field]) : $input[$field];

            $values[$field] = match (true) {
                $value === null || $value === '' => null,
                in_array($field, $integers, true) => (int) $value,
                default => (string) $value,
            };
        }

        return $values;
    }

    public function environmentLabel(): ?string
    {
        return self::ENVIRONMENTS[$this->environment] ?? null;
    }

    /**
     * Cabinet weight without trailing zeros: "8" or "7.5".
     */
    public function weightLabel(): ?string
    {
        return $this->cabinet_weight > 0 ? rtrim(rtrim(number_format((float) $this->cabinet_weight, 2, '.', ''), '0'), '.') : null;
    }

    /**
     * Specification table rows in the order of the quotation PDF, skipping empty values: the fixed
     * LED parameters, then the extra rows. Product::specRows() puts the template parameters in between.
     *
     * @return list<array{label: string, value: string}>
     */
    public function rows(): array
    {
        return [...$this->coreRows(), ...$this->extraRows()];
    }

    /**
     * The fixed LED parameters (with the derived resolutions), skipping empty values.
     *
     * @return list<array{label: string, value: string}>
     */
    public function coreRows(): array
    {
        $pair = fn (?array $wh, string $unit) => $wh ? "{$wh[0]} x {$wh[1]} = ".number_format($wh[0] * $wh[1])." {$unit}" : null;
        $size = fn (?int $w, ?int $h) => $w && $h ? "{$w} x {$h} mm" : null;

        $rows = [
            'Model' => $this->model,
            'Application' => $this->environmentLabel(),
            'LED lamp' => $this->led_type,
            'Encapsulation' => $this->encapsulation,
            'Pixel pitch' => $this->pitchLabel() ? $this->pitchLabel().' mm' : null,
            'Module size' => $size($this->module_width, $this->module_height),
            'Module resolution' => $pair($this->moduleResolution(), 'dots'),
            'Cabinet size' => $size($this->cabinet_width, $this->cabinet_height),
            'Modules per cabinet' => $pair($this->modulesPerCabinet(), 'pcs'),
            'Cabinet resolution' => $pair($this->cabinetResolution(), 'dots'),
            'Pixel density' => $this->pixelDensity() ? number_format($this->pixelDensity()).' dots/sqm' : null,
            'Cabinet weight' => $this->weightLabel() ? 'about '.$this->weightLabel().' kg/pcs' : null,
            'Protection level' => $this->ip_rating,
            'Service access' => $this->service_access,
            'Brightness' => $this->brightness,
            'Refresh rate' => $this->refresh_rate,
            'Max / average power consumption' => $this->max_power || $this->avg_power
                ? ($this->max_power ?: '-').' / '.($this->avg_power ?: '-').' W/sqm'
                : null,
        ];

        $result = [];

        foreach ($rows as $label => $value) {
            if (filled($value)) {
                $result[] = ['label' => $label, 'value' => (string) $value];
            }
        }

        return $result;
    }

    /**
     * Free-form extra rows entered on the product.
     *
     * @return list<array{label: string, value: string}>
     */
    public function extraRows(): array
    {
        $result = [];

        foreach ($this->extra ?? [] as $row) {
            if (filled($row['label'] ?? null) && filled($row['value'] ?? null)) {
                $result[] = ['label' => (string) $row['label'], 'value' => (string) $row['value']];
            }
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pixel_pitch' => 'decimal:3',
            'module_width' => 'integer',
            'module_height' => 'integer',
            'cabinet_width' => 'integer',
            'cabinet_height' => 'integer',
            'cabinet_weight' => 'decimal:2',
            'max_power' => 'integer',
            'avg_power' => 'integer',
            'extra' => 'array',
        ];
    }
}
