<?php

namespace Tests\Feature\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 新建/编辑页的共用布局（x-admin.edit-page、x-admin.form-section 的语言切换、x-admin.sort-input），用分类编辑页检查。
 */
class EditPageTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private Category $child;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(Admin::factory()->create(), 'admin');
        $this->category = Category::factory()->create(['name' => 'Rental', 'name_zh' => '租赁屏', 'description_zh' => '舞台租赁用的显示屏', 'meta_title_zh' => '租赁屏报价']);
        $this->child = Category::factory()->create(['name' => 'Indoor Rental', 'parent_id' => $this->category->id]);
        $this->product = Product::factory()->create();
        $this->product->categories()->attach($this->category);
    }

    private function editUrl(): string
    {
        return route('admin.categories.edit', $this->category);
    }

    public function test_a_view_only_admin_only_gets_back_links(): void
    {
        $this->actingAs(Admin::factory()->withPermissions([AdminPermission::CategoriesView])->create(), 'admin');

        $html = $this->get($this->editUrl())->assertOk()
            ->assertDontSee('保存修改')
            ->assertDontSee('删除分类')
            ->assertDontSee('form="delete-category"', false)
            ->assertDontSee('id="delete-category"', false)
            ->getContent();

        // 页头和侧栏各一个
        $this->assertSame(2, substr_count($html, '>返回</a>'));
        // 左边内容和「发布与排序」里的字段都不能改
        $this->assertSame(2, substr_count($html, '<fieldset disabled'));
        // 侧栏卡片不禁用：子分类链接照样能点
        $this->assertStringContainsString(route('admin.categories.edit', $this->child), $html);
    }

    public function test_the_header_and_sidebar_delete_buttons_submit_the_confirmed_delete_form(): void
    {
        $html = $this->get($this->editUrl())->assertOk()->getContent();

        $this->assertSame(2, preg_match_all('/<button type="submit" form="delete-category"[^>]*>/', $html));
        $this->assertMatchesRegularExpression(
            '/<form id="delete-category" method="POST" action="'.preg_quote(route('admin.categories.destroy', $this->category), '/').'"[^>]*x-confirm=/',
            $html,
        );
        $this->assertStringContainsString('删除「租赁屏」后无法恢复。它的 1 个子分类会变成顶级分类。1 个商品只是不再属于这个分类，不会被删除。', $html);

        $this->delete(route('admin.categories.destroy', $this->category))->assertRedirect(route('admin.categories.index'));

        $this->assertModelMissing($this->category);
        $this->assertNull($this->child->fresh()->parent_id);
        $this->assertModelExists($this->product);
        $this->assertSame(0, $this->product->categories()->count());
    }

    public function test_the_sort_order_has_step_buttons(): void
    {
        $html = $this->get($this->editUrl())->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input[^>]*type="number"[^>]*name="sort_order"[^>]*min="0"[^>]*max="65535"/', $html);
        $this->assertMatchesRegularExpression('/<button type="button"[^>]*aria-label="减 10">−10<\/button>\s*<button type="button"[^>]*aria-label="加 10">\+10<\/button>/', $html);
    }

    public function test_without_the_chinese_storefront_only_english_shows_but_chinese_fields_still_submit(): void
    {
        $html = $this->get($this->editUrl())->assertOk()
            ->assertDontSee('aria-label="内容语言"', false)
            ->assertDontSee('>English</button>', false)
            ->getContent();

        foreach (['name_zh', 'description_zh', 'meta_title_zh', 'meta_keywords_zh', 'meta_description_zh'] as $field) {
            $this->assertStringContainsString('name="'.$field.'"', $html);
        }
        $this->assertStringContainsString('舞台租赁用的显示屏', $html);
        $this->assertStringContainsString('value="租赁屏报价"', $html);
        // 中文描述和中文 SEO 两块隐藏
        $this->assertSame(2, preg_match_all('/data-lang-pane="zh"[^>]*\bhidden\b/', $html));
        $this->assertSame(0, preg_match_all('/data-lang-pane="en"[^>]*\bhidden\b/', $html));
    }

    public function test_with_the_chinese_storefront_english_and_chinese_tabs_show_english_first(): void
    {
        $this->enableChineseStorefront();

        $html = $this->get($this->editUrl())->assertOk()->getContent();

        // 「描述与配图」和「搜索引擎优化」各一组切换，English 在前、默认打开
        $this->assertSame(2, preg_match_all('/<button type="button" aria-pressed="true"[^>]*>English<\/button>\s*<button type="button" aria-pressed="false"[^>]*>中文<\/button>/', $html));
        $this->assertSame(['en', 'en'], $this->openTabs($html));
        $this->assertSame(0, preg_match_all('/data-lang-pane="zh"[^>]*\bhidden\b/', $html));
    }

    public function test_after_a_failed_save_the_language_with_the_error_opens(): void
    {
        $this->enableChineseStorefront();

        // 不在这里用 assertSessionHasErrors：调用它以后，下一个页面就读不到闪存的错误了
        $this->from($this->editUrl())->put(route('admin.categories.update', $this->category), [
            'name' => 'Rental', 'is_active' => '1', 'meta_title_zh' => str_repeat('长', 256),
        ])->assertRedirect($this->editUrl());

        $html = $this->get($this->editUrl())->assertOk()->assertSee('不能超过 255 个字符')->getContent();

        // 描述没有错误，还是 English；SEO 的中文有错误，默认打开中文并在「中文」上标红点
        $this->assertSame(['en', 'zh'], $this->openTabs($html));
        $this->assertSame(1, preg_match_all('/data-lang-pane="zh"\s+data-has-errors/', $html));
        $this->assertMatchesRegularExpression('/aria-pressed="true"[^>]*>中文<span[^>]*><\/span><span class="sr-only">（有错误）<\/span><\/button>/', $html);

        // 两种语言都有错误时先打开 English
        $this->from($this->editUrl())->put(route('admin.categories.update', $this->category), [
            'name' => 'Rental', 'is_active' => '1', 'meta_title' => str_repeat('x', 256), 'meta_title_zh' => str_repeat('长', 256),
        ])->assertRedirect($this->editUrl());

        $html = $this->get($this->editUrl())->assertOk()->getContent();
        $this->assertSame(['en', 'en'], $this->openTabs($html));
        $this->assertSame(1, preg_match_all('/data-lang-pane="en"\s+data-has-errors/', $html));
    }

    /**
     * 每张带语言切换的卡片当前打开的语言（按页面顺序）。
     *
     * @return list<string>
     */
    private function openTabs(string $html): array
    {
        preg_match_all('/data-lang-tab="(en|zh)"/', $html, $matches);

        return $matches[1];
    }
}
