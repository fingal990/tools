# 后台开发说明

后台是自己写的 Blade + Tailwind 4 + Alpine 后台（2026-12 从 Filament 5 迁移过来），视觉参考 ziyuan CMS 后台：
深色可折叠侧栏、⌘K 命令面板、全屏 Studio 编辑页、右上角 Toast。界面文字是中文（`SetAdminLocale` 固定 zh_CN）。

## 结构

| 位置 | 内容 |
|---|---|
| `routes/admin.php` | 后台路由。`bootstrap/app.php` 统一加 `/{ADMIN_PATH}` 前缀、`admin.` 名称前缀和 `web` + `SetAdminLocale` 中间件 |
| `app/Http/Controllers/Admin/*` | 控制器，继承 `AdminController`，每个动作先 `authorize()`；表单校验在 `app/Http/Requests/Admin/*`（`authorize()` 先于校验） |
| `app/Enums/AdminPermission.php`、`app/Models/Role.php`、`app/Policies/*` | 权限。账号 → 角色（`admin_roles` 表）→ `AdminPermission` → 策略，见下面「权限」 |
| `app/Support/Admin/Navigation.php` | 侧栏和 ⌘K 面板的菜单，只显示有权限且路由存在的项 |
| `app/Support/Admin/ListQuery.php` | 列表的搜索、筛选、排序、分页（只接受白名单字段） |
| `app/Support/Admin/HasManySync.php` | 子表单行（运费方式、商品规格）同步到一对多关系 |
| `resources/views/components/layouts/admin.blade.php` | 后台外壳；登录、两步验证页用 `admin-auth.blade.php` |
| `resources/views/components/admin/*` | 公共组件：表格、筛选栏、标签页、表单字段、开关、批量操作栏、弹窗、Studio、图片选择器、富文本编辑器、媒体库 |
| `resources/js/admin/*` | Alpine 组件；`components/*.js` 自动注册。TipTap 和 Chart.js 按需加载 |
| `resources/css/admin.css` | 后台样式（组件类以 `adm-` 开头） |

## 约定

- 新模块：按下面「新增一个模块」的步骤加权限、路由、菜单和测试。
- 带 slug 的模型（商品、分类、品牌、页面）在后台按 id 绑定：`->scoped(['product' => 'id'])` 或 `{product:id}`。
- 金额：表单里是元（美元），数据库里是分，用 `x-admin.money` 和 `App\Support\Money::toCents()`。
- 图片字段用 `x-admin.media-picker`，后端用 `App\Rules\MediaPath` 校验路径。
- 列表开关用 `x-admin.toggle` + `TogglesFields`（只允许白名单布尔字段）。
- 删除、批量删除先弹确认框（`x-confirm` 或 `$store.confirm.ask()`）。
- 富文本在前台显示前用 `Str::sanitizeHtml()` 过滤（`AppServiceProvider` 里注册）。
- 创建第一个超级管理员：`php artisan admin:create`。

## 权限

- 权限值是「模块.动作」，全部列在 `AdminPermission` 里。增删改查是 `view` / `create` / `update` / `delete`，其余是特殊操作：
  - 订单 `orders`：`ship` 发货、`complete` 完成、`cancel` 取消、`refund` 退款、`export` 导出 CSV（订单没有新增、编辑、删除）
  - 顾客 `customers`：`password_reset` 发送重置密码邮件
  - 商品 `products`：`import` / `export` CSV
  - 商品评价 `reviews`：`moderate` 审核（通过、拒绝）
  - 文件管理器 `media`：`upload` 上传；`update` 是重命名、移动和文件夹
  - 管理员账号 `admins`：`reset_2fa` 重置别人的两步验证
  - 博客文章 `blog_posts`、博客分类 `blog_categories`：只有增删改查
  - 客户留言 `contact_messages`：查看、编辑（标记已处理 / 未处理）、删除；留言只由前台联系表单创建，没有新增
- 有任何一项权限时自动带上同一模块的「查看」（`AdminPermission::normalize()`，保存角色时调用）。
- 角色存在 `admin_roles`，`permissions` 是 JSON 数组。`is_system` 的超级管理员角色固定拥有全部权限，策略禁止修改和删除。`RolePreset` 只用来写入预设角色和在测试里取角色。
- 策略继承 `PermissionPolicy`，只需实现 `module()`：`viewAny`/`view` → view，`create` → create，`update`（含列表开关）→ update，`delete`/`deleteAny`（含批量删除）→ delete。特殊操作写成策略里的方法，例如 `OrderPolicy::refund()`。
- 停用的账号没有任何权限。

**防止越权**

- 分配角色：超级管理员可以分配任何角色；其他人不能分配超级管理员角色，也只能分配权限不超过自己的角色（`Admin::canAssignRole()`）。权限比自己大的账号只能查看，不能修改、删除或重置两步验证。
- 编辑角色：只能勾选自己拥有的权限（`Admin::canGrant()`）。角色里原有、自己没有的权限保持不变，权限表里显示为灰色。
- 不能修改自己的角色和启用状态，不能删除自己；至少保留一个启用的超级管理员；正在使用的角色不能删除。

**只读模式**

编辑页的 `edit()` 只检查 `view`。没有 `update` 权限时：

```blade
@php($readonly = $model->exists && ! auth('admin')->user()->can('update', $model))
@if ($readonly) <x-admin.readonly-notice /> @endif
<fieldset @disabled($readonly) class="min-w-0 space-y-6"> … </fieldset>
```

保存按钮用 `@unless ($readonly)` 隐藏，删除按钮用 `@can('delete', $model)`。富文本编辑器在禁用的 fieldset 里自动只读；`x-admin.studio` 传 `:readonly="$readonly"`，列表开关 `x-admin.toggle` 传 `:disabled="! $canUpdate"`。列表里用 `x-admin.edit-link :editable="$canUpdate"`（没有编辑权限时显示「查看」）。

**新增一个模块**

1. `AdminPermission` 加 case（至少 `view`），在 `MODULES` 里登记分组和名称；特殊操作在 `label()` 里加动作名。
2. 新建 `app/Policies/XxxPolicy.php` 继承 `PermissionPolicy`。
3. 控制器每个动作先 `authorize()`；FormRequest 的 `authorize()` 检查 create / update。
4. `routes/admin.php` 加路由，`Navigation` 加菜单项（`$can('viewAny', Xxx::class)`）。
5. 需要的话在 `RolePreset::permissions()` 里给预设角色加上（只影响新安装；已有站点由超级管理员在后台勾选）。
6. `tests/Feature/Admin/RolesTest.php` 的 `pages()` 加页面。

权限表（`x-admin.permission-matrix`）和角色卡片会自动显示新模块。

## 独立页面和客户留言

- `Page` 的 `footer_group`（`service` 客户服务 / `company` 关于我们 / `legal` 政策条款，见 `Page::FOOTER_GROUPS`）决定页脚分栏，`show_in_header` 加到顶部导航，`template`（`default` / `contact`）为 `contact` 时页面下方显示留言表单（`storefront/partials/contact-form.blade.php`）。
- 前台页脚、顶部导航、政策链接都来自 `Page::menus()`：一次查询所有已发布页面，缓存在 `Page::MENU_CACHE_KEY`，页面保存或删除时清除。`Page::urlFor()` 和 `Page::policyLinks()` 也走这个缓存。商品页和结算页用 `<x-policy-links />` 显示配送说明、退货退款、支付方式。
- 预设页面在 `App\Support\PagePresets`（网址别名、中英文标题、分栏、模板），内容是 `database/seeders/pages/{slug}.html` 和 `{slug}.zh.html`。`PageSeeder` 创建已发布的页面；后台「一键生成」（`admin.pages.presets`，需要 `pages.create`）创建草稿。两者都只补缺少的，不覆盖已有页面。
- 联系表单：`POST /contact`（`contact.store`，每 IP 10 分钟 5 次）。`ContactRequest::looksAutomated()` 判断机器人：陷阱字段 `website` 有值，或加密时间戳 `_t` 无效、打开不到 3 秒就提交。机器人看到同样的成功提示，但不保存不发信。留言存 `contact_messages`，邮件 `ContactMessageReceived` 排队发到店铺设置的联系邮箱（没有时用新订单通知邮箱），回复地址是顾客邮箱。
- 后台客户留言：`Admin\ContactMessageController`，菜单角标是未处理数量。留言里的订单号只有在订单邮箱和留言邮箱一致、并且当前管理员能查看订单时才链接到订单页。

## 博客

- 模型 `BlogCategory`（一级分类）和 `BlogPost`；后台 `Admin\BlogPostController`、`Admin\BlogCategoryController`，前台 `Storefront\BlogController`（`/blog`、`/blog/category/{slug}`、`/blog/{slug}`）。
- 文章状态：草稿（`is_published = false`）、定时发布（`published_at` 在将来）、已发布。前台只用 `BlogPost::published()`，到时间自动出现，不需要定时任务。发布时没填时间，模型保存时填成当前时间。
- 浏览量：`App\Services\Blog\PostViewCounter`。同一 IP + User-Agent 24 小时内只计一次（`Cache::add`），爬虫、空 User-Agent 和已登录的后台管理员不计；用 `increment` 直接改库，不改 `updated_at`。
- 相关商品存在 `blog_post_product`（带 `sort_order`），最多 `BlogPost::MAX_PRODUCTS` 个，前台只显示上架的商品。
- 首页「最新文章」显示 3 篇；sitemap 包含 `/blog`、启用的分类和已发布的文章。

## 查阅迁移前的 Filament 代码

最后一个含 Filament 后台的提交是 `3710725`：

```bash
git ls-tree -r --name-only 3710725 app/Filament
git show 3710725:app/Filament/Resources/Orders/Pages/ViewOrder.php
```
