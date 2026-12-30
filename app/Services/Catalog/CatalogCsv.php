<?php

namespace App\Services\Catalog;

use App\Enums\StockStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductSpec;
use App\Models\ProductVariant;
use App\Models\SpecTemplate;
use App\Models\SpecTemplateField;
use App\Support\Admin\HasManySync;
use App\Support\Csv;
use App\Support\Money;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Product and variant spreadsheets (UTF-8 CSV, comma-separated).
 *
 * Import matches rows by SKU: existing products are updated, new SKUs are
 * created. When updating, an empty cell keeps the current value.
 */
class CatalogCsv
{
    public const PRODUCT_COLUMNS = [
        'sku', 'name', 'slug', 'price', 'compare_at_price', 'price_tiers', 'quantity', 'stock_status', 'lead_time', 'weight',
        'brand', 'categories', 'is_active', 'is_featured',
        'short_description', 'description', 'meta_title', 'meta_keywords', 'meta_description', 'images',
        // 参数模板（模板名称）
        'spec_template',
        // LED 参数（ProductSpec::FIELDS），附加参数和备注
        'model', 'pixel_pitch', 'led_type', 'encapsulation', 'environment',
        'module_width', 'module_height', 'cabinet_width', 'cabinet_height', 'cabinet_weight',
        'max_power', 'avg_power', 'brightness', 'refresh_rate', 'ip_rating', 'service_access',
        'spec_extra', 'spec_note',
        // 模板参数：参数英文名:值|参数英文名:值
        'spec_params',
    ];

    public const VARIANT_COLUMNS = ['product_sku', 'sku', 'name', 'options', 'price', 'quantity'];

    public const MAX_ROWS = 10000;

    private const SKU_MESSAGE = 'The SKU may only contain letters, numbers and - _ . / (no spaces).';

    /**
     * Separator for lists inside one cell: categories, images and options.
     */
    private const LIST_SEPARATOR = '|';

    /**
     * Columns written as numbers; every other cell is protected against formulas.
     */
    private const NUMERIC_COLUMNS = [
        'price', 'compare_at_price', 'quantity', 'weight', 'is_active', 'is_featured',
        'pixel_pitch', 'module_width', 'module_height', 'cabinet_width', 'cabinet_height', 'cabinet_weight', 'max_power', 'avg_power',
    ];

    /**
     * @param  resource  $out
     */
    public function exportProducts($out): void
    {
        $this->writeRow($out, self::PRODUCT_COLUMNS);

        Product::query()->with(['brand', 'categories', 'spec', 'priceTiers', 'specTemplate.fields', 'specValues'])->orderBy('id')->chunk(500, function ($products) use ($out): void {
            foreach ($products as $product) {
                $spec = $product->spec;

                $this->writeRow($out, [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'price' => $this->decimal($product->price),
                    'compare_at_price' => $this->decimal($product->compare_at_price),
                    'price_tiers' => self::formatTiers($product->priceTiers->map(fn ($t) => ['min_quantity' => $t->min_quantity, 'price' => $t->price])->all()),
                    'quantity' => $product->quantity,
                    'stock_status' => $product->stock_status?->value ?? 'in_stock',
                    'lead_time' => $product->lead_time,
                    'weight' => $product->weight,
                    'brand' => $product->brand?->name,
                    'categories' => $product->categories->pluck('name')->implode(self::LIST_SEPARATOR),
                    'is_active' => (int) $product->is_active,
                    'is_featured' => (int) $product->is_featured,
                    'short_description' => $product->short_description,
                    'description' => $product->description,
                    'meta_title' => $product->meta_title,
                    'meta_keywords' => $product->meta_keywords,
                    'meta_description' => $product->meta_description,
                    'images' => implode(self::LIST_SEPARATOR, $product->images ?? []),
                    'spec_template' => $product->specTemplate?->name,
                    ...array_map(fn (string $field) => match ($field) {
                        'pixel_pitch' => $spec?->pitchLabel(),
                        'cabinet_weight' => $spec?->weightLabel(),
                        default => $spec?->{$field},
                    }, array_combine(ProductSpec::FIELDS, ProductSpec::FIELDS)),
                    'spec_extra' => collect($spec?->extra ?? [])->map(fn (array $row) => "{$row['label']}:{$row['value']}")->implode(self::LIST_SEPARATOR),
                    'spec_note' => $spec?->note,
                    'spec_params' => $this->formatParams($product),
                ]);
            }
        });
    }

    /**
     * @param  resource  $out
     */
    public function exportVariants($out): void
    {
        $this->writeRow($out, self::VARIANT_COLUMNS);

        ProductVariant::query()->with('product')->orderBy('product_id')->orderBy('sort_order')->chunk(500, function ($variants) use ($out): void {
            foreach ($variants as $variant) {
                $this->writeRow($out, [
                    'product_sku' => $variant->product->sku,
                    'sku' => $variant->sku,
                    'name' => $variant->name,
                    'options' => collect($variant->options ?? [])->map(fn ($value, $key) => "{$key}:{$value}")->implode(self::LIST_SEPARATOR),
                    'price' => $this->decimal($variant->price),
                    'quantity' => $variant->quantity,
                ]);
            }
        });
    }

    public function importProducts(string $path): ImportResult
    {
        $result = new ImportResult;

        foreach ($this->rows($path, ['sku', 'name', 'price']) as $line => $row) {
            $product = Product::query()->where('sku', $row['sku'] ?? '')->first();

            $validator = Validator::make($row, [
                'sku' => ['required', 'string', 'max:'.Product::SKU_MAX, 'regex:'.Product::SKU_PATTERN],
                'name' => [$product ? 'nullable' : 'required', 'string', 'max:255'],
                'slug' => ['nullable', 'alpha_dash', 'max:255', Rule::unique('products', 'slug')->ignore($product?->id)],
                'price' => [$product ? 'nullable' : 'required', 'numeric', 'min:0', 'max:9999999'],
                'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                'quantity' => ['nullable', 'integer'],
                'price_tiers' => ['nullable', 'string', 'regex:/^\s*\d+\s*:\s*\d+(\.\d{1,2})?\s*(;\s*\d+\s*:\s*\d+(\.\d{1,2})?\s*)*;?\s*$/'],
                'stock_status' => ['nullable', Rule::enum(StockStatus::class)],
                'lead_time' => ['nullable', 'string', 'max:150'],
                'weight' => ['nullable', 'integer', 'min:0'],
                'brand' => ['nullable', 'string', 'max:255'],
                'is_active' => ['nullable', Rule::in(['0', '1', 'yes', 'no', 'true', 'false'])],
                'is_featured' => ['nullable', Rule::in(['0', '1', 'yes', 'no', 'true', 'false'])],
                'meta_title' => ['nullable', 'string', 'max:255'],
                'meta_keywords' => ['nullable', 'string', 'max:500'],
                'meta_description' => ['nullable', 'string', 'max:500'],
                'images' => ['nullable', 'string', 'not_regex:/(^|\|)\s*(https?:|\/|.*\.\.)/i'],
                ...ProductSpec::rules(),
                'spec_extra' => ['nullable', 'string', 'max:5000'],
                'spec_note' => ['nullable', 'string', 'max:2000'],
                'spec_template' => ['nullable', 'string', 'max:100'],
                'spec_params' => ['nullable', 'string', 'max:5000'],
            ], [
                'images.not_regex' => 'Images must be paths of files already uploaded to the store, e.g. products/photo.jpg.',
                'sku.regex' => self::SKU_MESSAGE,
                'price_tiers.regex' => 'Volume prices must look like 1:155;10:149 (from quantity:unit price).',
            ]);

            if ($validator->fails()) {
                $result->errors[] = "Row {$line}: ".$validator->errors()->first();

                continue;
            }

            try {
                [$template, $params] = $this->templateAndParams($row, $product);
            } catch (RuntimeException $e) {
                $result->errors[] = "Row {$line}: ".$e->getMessage();

                continue;
            }

            DB::transaction(function () use ($row, $product, $result, $template, $params): void {
                $attributes = array_filter([
                    'sku' => $row['sku'],
                    'name' => $row['name'] ?? null,
                    'slug' => $row['slug'] ?? null,
                    'price' => Money::toCents($row['price'] ?? null),
                    'compare_at_price' => Money::toCents($row['compare_at_price'] ?? null),
                    'quantity' => isset($row['quantity']) ? (int) $row['quantity'] : null,
                    'stock_status' => $row['stock_status'] ?? null,
                    'lead_time' => $row['lead_time'] ?? null,
                    'weight' => isset($row['weight']) ? (int) $row['weight'] : null,
                    'is_active' => $this->boolean($row['is_active'] ?? null),
                    'is_featured' => $this->boolean($row['is_featured'] ?? null),
                    'short_description' => $row['short_description'] ?? null,
                    'description' => $row['description'] ?? null,
                    'meta_title' => $row['meta_title'] ?? null,
                    'meta_keywords' => $row['meta_keywords'] ?? null,
                    'meta_description' => $row['meta_description'] ?? null,
                    'images' => isset($row['images']) ? $this->list($row['images']) : null,
                ], fn ($value) => $value !== null);

                if (isset($row['brand'])) {
                    $attributes['brand_id'] = Brand::query()->firstOrCreate(['name' => $row['brand']])->id;
                }

                $product ??= new Product(['is_active' => true]);
                $isNew = ! $product->exists;
                $product->fill($attributes)->save();

                if (isset($row['categories'])) {
                    $product->categories()->sync(array_map(
                        fn (string $name) => (Category::query()->where('name', $name)->first() ?? Category::query()->create(['name' => $name]))->id,
                        $this->list($row['categories']),
                    ));
                }

                if (isset($row['price_tiers'])) {
                    HasManySync::sync($product->priceTiers(), self::parseTiers($row['price_tiers']));
                }

                $spec = ProductSpec::attributesFrom($row);

                // 模板不用 LED 核心参数时忽略这些列
                $target = $template ?? $product->specTemplate;

                if ($target && ! $target->uses_led_specs) {
                    $spec = array_diff_key($spec, array_flip(ProductSpec::FIELDS));
                }

                if (isset($row['spec_extra'])) {
                    $spec['extra'] = collect($this->options($row['spec_extra']))
                        ->map(fn (string $value, string $label) => ['label' => $label, 'value' => $value])
                        ->values()->all();
                }

                if (isset($row['spec_note'])) {
                    $spec['note'] = $row['spec_note'];
                }

                if ($spec !== []) {
                    $product->spec()->updateOrCreate([], $spec);
                }

                // 换模板：清除新模板用不到的数据（LED 核心参数、报价配套、别的模板的参数值）
                if ($template && $template->id !== $product->spec_template_id) {
                    app(ProductTemplateSwitcher::class)->switch($product, $template);
                }

                if ($params !== null) {
                    $product->specValues()->whereNotIn('spec_template_field_id', array_keys($params))->delete();

                    foreach ($params as $fieldId => $value) {
                        $product->specValues()->updateOrCreate(['spec_template_field_id' => $fieldId], ['value' => $value]);
                    }
                }

                $isNew ? $result->created++ : $result->updated++;
            });
        }

        return $result;
    }

    /**
     * spec_template 列的模板（按名称，不区分大小写），spec_params 列解析成 参数 id => 值（按英文名或中文名匹配，按参数类型校验）。
     * 没有 spec_params 列时 $params 为 null（保持原值）。
     *
     * @param  array<string, string>  $row
     * @return array{0: SpecTemplate|null, 1: array<int, string>|null}
     */
    private function templateAndParams(array $row, ?Product $product): array
    {
        $template = null;

        if (isset($row['spec_template'])) {
            $template = SpecTemplate::query()->with('fields')->whereRaw('lower(name) = ?', [mb_strtolower($row['spec_template'])])->first();

            if (! $template) {
                throw new RuntimeException("Unknown parameter template \u{201C}{$row['spec_template']}\u{201D}. Create it under 商品目录 → 参数模板 first.");
            }
        }

        if (! isset($row['spec_params'])) {
            return [$template, null];
        }

        $target = $template ?? $product?->specTemplate()->with('fields')->first();

        if (! $target) {
            throw new RuntimeException('spec_params needs a parameter template: fill in the spec_template column.');
        }

        $params = [];

        foreach ($this->options($row['spec_params']) as $label => $value) {
            $field = $target->fields->first(fn (SpecTemplateField $f) => mb_strtolower($f->label) === mb_strtolower($label)
                || ($f->label_zh !== null && mb_strtolower($f->label_zh) === mb_strtolower($label)));

            if (! $field) {
                throw new RuntimeException("Template \u{201C}{$target->name}\u{201D} has no parameter \u{201C}{$label}\u{201D}.");
            }

            if ($value === '') {
                continue;
            }

            $check = Validator::make(['value' => $value], ['value' => $field->rules()]);

            if ($check->fails()) {
                $allowed = $field->isSelect() ? ' Allowed: '.implode(', ', $field->optionList()).'.' : '';

                throw new RuntimeException("Parameter \u{201C}{$field->label}\u{201D}: \u{201C}{$value}\u{201D} is not valid.{$allowed}");
            }

            $params[$field->id] = $value;
        }

        return [$template, $params];
    }

    /**
     * Template parameters as "Label:value|Label:value" in template order.
     */
    private function formatParams(Product $product): string
    {
        $values = $product->specValues->pluck('value', 'spec_template_field_id');

        return collect($product->specTemplate?->fields ?? [])
            ->filter(fn (SpecTemplateField $f) => filled($values->get($f->id)))
            ->map(fn (SpecTemplateField $f) => $f->label.':'.$values->get($f->id))
            ->implode(self::LIST_SEPARATOR);
    }

    public function importVariants(string $path): ImportResult
    {
        $result = new ImportResult;

        foreach ($this->rows($path, ['product_sku', 'sku', 'name']) as $line => $row) {
            $product = Product::query()->where('sku', $row['product_sku'] ?? '')->first();
            $variant = ProductVariant::query()->where('sku', $row['sku'] ?? '')->first();

            $validator = Validator::make($row, [
                'product_sku' => ['required', 'string'],
                'sku' => ['required', 'string', 'max:'.Product::SKU_MAX, 'regex:'.Product::SKU_PATTERN],
                'name' => [$variant ? 'nullable' : 'required', 'string', 'max:255'],
                'options' => ['nullable', 'string'],
                'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                'quantity' => ['nullable', 'integer'],
            ], ['sku.regex' => self::SKU_MESSAGE]);

            if ($validator->fails()) {
                $result->errors[] = "Row {$line}: ".$validator->errors()->first();

                continue;
            }

            if (! $product) {
                $result->errors[] = "Row {$line}: No product with SKU {$row['product_sku']}. Import products first.";

                continue;
            }

            if ($variant && $variant->product_id !== $product->id) {
                $result->errors[] = "Row {$line}: SKU {$row['sku']} already belongs to another product.";

                continue;
            }

            $attributes = array_filter([
                'name' => $row['name'] ?? null,
                'sku' => $row['sku'],
                'options' => isset($row['options']) ? $this->options($row['options']) : null,
                'price' => Money::toCents($row['price'] ?? null),
                'quantity' => isset($row['quantity']) ? (int) $row['quantity'] : null,
            ], fn ($value) => $value !== null);

            if ($variant) {
                $variant->update($attributes);
                $result->updated++;
            } else {
                $product->variants()->create([...$attributes, 'sort_order' => $product->variants()->count()]);
                $result->created++;
            }
        }

        return $result;
    }

    /**
     * Rows keyed by column name, numbered as in the spreadsheet (header = row 1).
     * Empty cells are left out, so they mean "keep the current value".
     *
     * @param  list<string>  $required
     * @return Generator<int, array<string, string>>
     */
    private function rows(string $path, array $required): Generator
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException('The file could not be read.');
        }

        try {
            $header = fgetcsv($handle, escape: '');

            if ($header === false) {
                throw new RuntimeException('The file is empty.');
            }

            // Excel adds a byte order mark to UTF-8 files.
            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $header = array_map(fn ($name) => Str::snake(trim((string) $name)), $header);

            if ($missing = array_diff($required, $header)) {
                throw new RuntimeException('Missing columns: '.implode(', ', $missing).'.');
            }

            $line = 1;

            while (($cells = fgetcsv($handle, escape: '')) !== false) {
                $line++;

                if ($line - 1 > self::MAX_ROWS) {
                    throw new RuntimeException('Files can have at most '.self::MAX_ROWS.' rows. Split the file and import the parts one by one.');
                }

                if ($cells === [null] || implode('', array_map('strval', $cells)) === '') {
                    continue;
                }

                $row = [];

                foreach ($header as $index => $name) {
                    $value = trim((string) ($cells[$index] ?? ''));

                    if ($name !== '' && $value !== '') {
                        $row[$name] = $value;
                    }
                }

                yield $line => $row;
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $out
     * @param  array<int|string, mixed>  $row
     */
    private function writeRow($out, array $row): void
    {
        // Spreadsheet apps run cells that start with = + - @ as formulas.
        Csv::write($out, $row, self::NUMERIC_COLUMNS);
    }

    /**
     * [['min_quantity' => 10, 'price' => 14900]] → "10:149".
     *
     * @param  array<int, array{min_quantity: int, price: int}>  $tiers
     */
    public static function formatTiers(array $tiers): string
    {
        return collect($tiers)
            ->sortBy('min_quantity')
            ->map(fn (array $t) => $t['min_quantity'].':'.rtrim(rtrim(number_format($t['price'] / 100, 2, '.', ''), '0'), '.'))
            ->implode(';');
    }

    /**
     * "1:155;10:149" → tier rows in cents. A repeated quantity keeps the last price.
     *
     * @return list<array{min_quantity: int, price: int}>
     */
    public static function parseTiers(string $value): array
    {
        $tiers = [];

        foreach (array_filter(array_map('trim', explode(';', $value))) as $pair) {
            [$quantity, $price] = array_map('trim', explode(':', $pair, 2));
            $tiers[(int) $quantity] = ['min_quantity' => max(1, (int) $quantity), 'price' => (int) Money::toCents($price)];
        }

        ksort($tiers);

        return array_values($tiers);
    }

    private function decimal(?int $cents): string
    {
        return $cents === null ? '' : number_format($cents / 100, 2, '.', '');
    }

    private function boolean(?string $value): ?bool
    {
        return $value === null ? null : in_array(strtolower($value), ['1', 'yes', 'true'], true);
    }

    /**
     * @return list<string>
     */
    private function list(string $value): array
    {
        return array_values(array_unique(array_filter(array_map('trim', explode(self::LIST_SEPARATOR, $value)), fn ($item) => $item !== '')));
    }

    /**
     * "Size:M|Color:Red" → ['Size' => 'M', 'Color' => 'Red'].
     *
     * @return array<string, string>
     */
    private function options(string $value): array
    {
        $options = [];

        foreach ($this->list($value) as $pair) {
            [$key, $optionValue] = array_pad(explode(':', $pair, 2), 2, '');

            if (trim($key) !== '') {
                $options[trim($key)] = trim($optionValue);
            }
        }

        return $options;
    }
}
