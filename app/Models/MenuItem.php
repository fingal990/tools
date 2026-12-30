<?php

namespace App\Models;

use App\Models\Concerns\HasLocalizedFields;
use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One entry of the storefront main menu (up to three levels). See App\Support\MainMenu.
 */
#[Fillable(['parent_id', 'type', 'target_id', 'route_key', 'label', 'label_zh', 'url', 'open_new_tab', 'auto_children', 'dropdown', 'is_active', 'sort_order'])]
class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory, HasLocalizedFields;

    public const MAX_DEPTH = 3;

    public const MAX_ITEMS = 200;

    /**
     * 类型 => 后台显示的名称。
     */
    public const TYPES = [
        'route' => '内置页面',
        'category' => '商品分类',
        'page' => '页面',
        'product' => '商品',
        'project' => '工程案例',
        'link' => '自定义网址',
        'group' => '自动组',
    ];

    /**
     * 自动组：一项展开成多个同级菜单项，以后新建的分类和页面自动出现。
     */
    public const GROUPS = [
        'categories' => '全部顶级分类（含子分类）',
        'header_pages' => '顶部导航页面（页面设置里勾选）',
    ];

    /**
     * 一级菜单的下拉样式 => 后台名称。二级、三级菜单不看这个值。
     */
    public const DROPDOWNS = [
        'list' => '普通下拉',
        'mega' => '分类大菜单',
    ];

    /**
     * Built-in pages: key => [default label, route name, route patterns for highlighting, admin label].
     */
    public const ROUTES = [
        'home' => ['Home', 'home', ['home'], '首页'],
        'products' => ['Products', 'products.index', ['products.index'], '产品中心'],
        'projects' => ['Projects', 'projects.index', ['projects.*'], '工程案例'],
        'quote' => ['Get a Quote', 'quote.create', ['quote.*', 'quotes.*'], '在线报价'],
        'blog' => ['Blog', 'blog.index', ['blog.*'], '博客'],
        'compare' => ['Compare', 'compare.index', ['compare.*'], '商品对比'],
    ];

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<MenuItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'parent_id' => 'integer',
            'target_id' => 'integer',
            'open_new_tab' => 'boolean',
            'auto_children' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
