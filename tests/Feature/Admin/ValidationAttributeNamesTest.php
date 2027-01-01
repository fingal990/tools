<?php

namespace Tests\Feature\Admin;

use App\Http\Requests\Admin\BannerRequest;
use App\Http\Requests\Admin\BlogCategoryRequest;
use App\Http\Requests\Admin\BlogPostRequest;
use App\Http\Requests\Admin\BrandRequest;
use App\Http\Requests\Admin\CategoryRequest;
use App\Http\Requests\Admin\CouponRequest;
use App\Http\Requests\Admin\CustomerRequest;
use App\Http\Requests\Admin\OrderRequest;
use App\Http\Requests\Admin\PageRequest;
use App\Http\Requests\Admin\ProductRequest;
use App\Http\Requests\Admin\ProjectCaseRequest;
use App\Http\Requests\Admin\ReplyTemplateRequest;
use App\Http\Requests\Admin\RoleRequest;
use App\Http\Requests\Admin\ShippingZoneRequest;
use App\Http\Requests\Admin\SpecTemplateRequest;
use App\Http\Requests\Admin\StoreSettingsRequest;
use App\Http\Requests\Admin\TaxRateRequest;
use App\Models\Admin;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * 后台表单里的每个字段在中文校验提示里都有中文名，不会出现「meta title zh不能超过…」这种英文字段名。
 * 字段名从页面上的输入框读出来（中文前台开启，中文输入框也在），名字来自表单 Request 的 attributes()
 * 或 lang/zh_CN/validation.php 的 attributes。新加字段没写名字时这里会失败。
 */
class ValidationAttributeNamesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return iterable<string, array{string, class-string<FormRequest>}>
     */
    public static function forms(): iterable
    {
        yield 'categories' => ['/admin/categories/create', CategoryRequest::class];
        yield 'brands' => ['/admin/brands/create', BrandRequest::class];
        yield 'spec templates' => ['/admin/spec-templates/create', SpecTemplateRequest::class];
        yield 'customers' => ['/admin/customers/create', CustomerRequest::class];
        yield 'coupons' => ['/admin/coupons/create', CouponRequest::class];
        yield 'banners' => ['/admin/banners/create', BannerRequest::class];
        yield 'project cases' => ['/admin/project-cases/create', ProjectCaseRequest::class];
        yield 'pages' => ['/admin/pages/create', PageRequest::class];
        yield 'blog posts' => ['/admin/blog-posts/create', BlogPostRequest::class];
        yield 'blog categories' => ['/admin/blog-categories/create', BlogCategoryRequest::class];
        yield 'shipping zones' => ['/admin/shipping-zones/create', ShippingZoneRequest::class];
        yield 'tax rates' => ['/admin/tax-rates/create', TaxRateRequest::class];
        yield 'roles' => ['/admin/roles/create', RoleRequest::class];
        yield 'reply templates' => ['/admin/reply-templates/create', ReplyTemplateRequest::class];
        yield 'orders' => ['/admin/orders/create', OrderRequest::class];
        yield 'store settings' => ['/admin/store-settings', StoreSettingsRequest::class];
        yield 'product editor' => ['product', ProductRequest::class];
    }

    /**
     * @param  class-string<FormRequest>  $request
     */
    #[DataProvider('forms')]
    public function test_every_field_has_a_chinese_name_in_validation_messages(string $url, string $request): void
    {
        $this->enableChineseStorefront();
        $this->actingAs(Admin::factory()->create(), 'admin');

        if ($url === 'product') {
            $url = '/admin/products/'.Product::factory()->create()->id.'/edit';
        }

        $html = $this->get($url)->assertOk()->getContent();
        app()->setLocale('zh_CN');
        $validator = Validator::make([], [], [], (new $request)->attributes());

        $unnamed = [];
        foreach ($this->fieldNames($html) as $key) {
            if ($validator->getDisplayableAttribute($key) === str_replace('_', ' ', Str::snake($key))) {
                $unnamed[] = $key;
            }
        }

        $this->assertSame([], $unnamed, "{$url}: these fields have no Chinese name, so validation errors show the raw field name. Add them to "
            .class_basename($request).'::attributes() (or to lang/zh_CN/validation.php attributes when many forms share the field).');
    }

    public function test_seo_errors_name_the_field_in_chinese(): void
    {
        $this->actingAs(Admin::factory()->create(), 'admin');

        $this->post('/admin/categories', ['name' => 'Indoor', 'is_active' => '1', 'meta_title_zh' => str_repeat('长', 256), 'meta_keywords' => str_repeat('k', 501)])
            ->assertSessionHasErrors([
                'meta_title_zh' => 'SEO 标题（中文）不能超过 255 个字符。',
                'meta_keywords' => 'SEO 关键词（英文）不能超过 500 个字符。',
            ]);
    }

    /**
     * 页面上提交给这个表单的字段名，换成校验用的写法：a[b][] → a.b，a[0][b] → a.*.b。
     * 以 _ 开头的（_token、_method、_continue）不算；带 form="…" 的输入框交给别的表单（例如测试邮件），也不算。
     *
     * @return list<string>
     */
    private function fieldNames(string $html): array
    {
        preg_match_all('/<(?:input|select|textarea)\b[^>]*>/', $html, $tags);

        return collect($tags[0])
            ->reject(fn (string $tag) => preg_match('/\sform="/', $tag) === 1)
            ->map(fn (string $tag) => preg_match('/\sname="([^"]+)"/', $tag, $m) === 1 ? $m[1] : null)
            ->filter()
            ->reject(fn (string $name) => str_starts_with($name, '_'))
            ->map(function (string $name): string {
                $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');

                return preg_replace('/\.\d+(?=\.|$)/', '.*', $key);
            })
            ->unique()
            ->values()
            ->all();
    }
}
