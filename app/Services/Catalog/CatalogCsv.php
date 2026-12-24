<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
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
        'sku', 'name', 'slug', 'price', 'compare_at_price', 'quantity', 'weight',
        'brand', 'categories', 'is_active', 'is_featured',
        'short_description', 'description', 'meta_title', 'meta_description', 'images',
    ];

    public const VARIANT_COLUMNS = ['product_sku', 'sku', 'name', 'options', 'price', 'quantity'];

    public const MAX_ROWS = 10000;

    /**
     * Separator for lists inside one cell: categories, images and options.
     */
    private const LIST_SEPARATOR = '|';

    /**
     * Columns written as numbers; every other cell is protected against formulas.
     */
    private const NUMERIC_COLUMNS = ['price', 'compare_at_price', 'quantity', 'weight', 'is_active', 'is_featured'];

    /**
     * @param  resource  $out
     */
    public function exportProducts($out): void
    {
        $this->writeRow($out, self::PRODUCT_COLUMNS);

        Product::query()->with(['brand', 'categories'])->orderBy('id')->chunk(500, function ($products) use ($out): void {
            foreach ($products as $product) {
                $this->writeRow($out, [
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'price' => $this->decimal($product->price),
                    'compare_at_price' => $this->decimal($product->compare_at_price),
                    'quantity' => $product->quantity,
                    'weight' => $product->weight,
                    'brand' => $product->brand?->name,
                    'categories' => $product->categories->pluck('name')->implode(self::LIST_SEPARATOR),
                    'is_active' => (int) $product->is_active,
                    'is_featured' => (int) $product->is_featured,
                    'short_description' => $product->short_description,
                    'description' => $product->description,
                    'meta_title' => $product->meta_title,
                    'meta_description' => $product->meta_description,
                    'images' => implode(self::LIST_SEPARATOR, $product->images ?? []),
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
                'sku' => ['required', 'string', 'max:64'],
                'name' => [$product ? 'nullable' : 'required', 'string', 'max:255'],
                'slug' => ['nullable', 'alpha_dash', 'max:255', Rule::unique('products', 'slug')->ignore($product?->id)],
                'price' => [$product ? 'nullable' : 'required', 'numeric', 'min:0', 'max:9999999'],
                'compare_at_price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                'quantity' => ['nullable', 'integer'],
                'weight' => ['nullable', 'integer', 'min:0'],
                'brand' => ['nullable', 'string', 'max:255'],
                'is_active' => ['nullable', Rule::in(['0', '1', 'yes', 'no', 'true', 'false'])],
                'is_featured' => ['nullable', Rule::in(['0', '1', 'yes', 'no', 'true', 'false'])],
                'meta_title' => ['nullable', 'string', 'max:255'],
                'meta_description' => ['nullable', 'string', 'max:500'],
                'images' => ['nullable', 'string', 'not_regex:/(^|\|)\s*(https?:|\/|.*\.\.)/i'],
            ], ['images.not_regex' => 'Images must be paths of files already uploaded to the store, e.g. products/photo.jpg.']);

            if ($validator->fails()) {
                $result->errors[] = "Row {$line}: ".$validator->errors()->first();

                continue;
            }

            DB::transaction(function () use ($row, $product, $result): void {
                $attributes = array_filter([
                    'sku' => $row['sku'],
                    'name' => $row['name'] ?? null,
                    'slug' => $row['slug'] ?? null,
                    'price' => Money::toCents($row['price'] ?? null),
                    'compare_at_price' => Money::toCents($row['compare_at_price'] ?? null),
                    'quantity' => isset($row['quantity']) ? (int) $row['quantity'] : null,
                    'weight' => isset($row['weight']) ? (int) $row['weight'] : null,
                    'is_active' => $this->boolean($row['is_active'] ?? null),
                    'is_featured' => $this->boolean($row['is_featured'] ?? null),
                    'short_description' => $row['short_description'] ?? null,
                    'description' => $row['description'] ?? null,
                    'meta_title' => $row['meta_title'] ?? null,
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

                $isNew ? $result->created++ : $result->updated++;
            });
        }

        return $result;
    }

    public function importVariants(string $path): ImportResult
    {
        $result = new ImportResult;

        foreach ($this->rows($path, ['product_sku', 'sku', 'name']) as $line => $row) {
            $product = Product::query()->where('sku', $row['product_sku'] ?? '')->first();
            $variant = ProductVariant::query()->where('sku', $row['sku'] ?? '')->first();

            $validator = Validator::make($row, [
                'product_sku' => ['required', 'string'],
                'sku' => ['required', 'string', 'max:64'],
                'name' => [$variant ? 'nullable' : 'required', 'string', 'max:255'],
                'options' => ['nullable', 'string'],
                'price' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
                'quantity' => ['nullable', 'integer'],
            ]);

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
        $cells = [];

        foreach ($row as $column => $value) {
            $value = (string) ($value ?? '');

            // Spreadsheet apps run cells that start with these characters as formulas.
            if (! in_array($column, self::NUMERIC_COLUMNS, true) && preg_match('/^[=+\-@\t\r]/', $value)) {
                $value = "'".$value;
            }

            $cells[] = $value;
        }

        fputcsv($out, $cells, escape: '');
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
