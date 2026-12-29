<?php

namespace App\Http\Controllers\Admin;

use App\Models\Product;
use App\Services\Catalog\CatalogCsv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 商品和规格的 CSV 导入导出（格式见 docs/CSV-IMPORT.md）。
 */
class ProductCsvController extends AdminController
{
    private const TYPES = ['products', 'variants'];

    public function export(string $type, CatalogCsv $csv): StreamedResponse
    {
        $this->authorize('viewAny', Product::class);
        abort_unless(in_array($type, self::TYPES, true), 404);

        return response()->streamDownload(function () use ($type, $csv): void {
            $out = fopen('php://output', 'w');
            // 字节顺序标记，让 Excel 按 UTF-8 打开
            fwrite($out, "\xEF\xBB\xBF");
            $type === 'products' ? $csv->exportProducts($out) : $csv->exportVariants($out);
            fclose($out);
        }, "{$type}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function import(Request $request, CatalogCsv $csv): RedirectResponse
    {
        $this->authorize('create', Product::class);

        $data = $request->validateWithBag('import', [
            'type' => ['required', Rule::in(self::TYPES)],
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ], [], ['file' => 'CSV 文件']);

        $disk = Storage::disk('local');
        $path = $request->file('file')->store('imports', 'local');

        try {
            $result = $data['type'] === 'products'
                ? $csv->importProducts($disk->path($path))
                : $csv->importVariants($disk->path($path));
        } catch (RuntimeException $e) {
            return back()->with('error', '导入失败：'.$e->getMessage());
        } finally {
            $disk->delete($path);
        }

        $errors = array_slice($result->errors, 0, 10);
        $more = count($result->errors) - count($errors);
        $message = '导入完成：'.$result->summary()
            .($errors === [] ? '' : "\n".implode("\n", $errors))
            .($more > 0 ? "\n……还有 {$more} 条错误。" : '');

        return redirect()->route('admin.products.index')->with($result->errors === [] ? 'success' : 'warning', $message);
    }
}
