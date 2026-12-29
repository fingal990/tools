# 后台开发说明

后台是自己写的 Blade + Tailwind 4 + Alpine 后台（2026-12 从 Filament 5 迁移过来），视觉参考 ziyuan CMS 后台：
深色可折叠侧栏、⌘K 命令面板、全屏 Studio 编辑页、右上角 Toast。界面文字是中文（`SetAdminLocale` 固定 zh_CN）。

## 结构

| 位置 | 内容 |
|---|---|
| `routes/admin.php` | 后台路由。`bootstrap/app.php` 统一加 `/{ADMIN_PATH}` 前缀、`admin.` 名称前缀和 `web` + `SetAdminLocale` 中间件 |
| `app/Http/Controllers/Admin/*` | 控制器，继承 `AdminController`，每个动作先 `authorize()`；表单校验在 `app/Http/Requests/Admin/*`（`authorize()` 先于校验） |
| `app/Policies/*`、`app/Enums/AdminRole.php` | 权限。角色 → `AdminPermission` → 策略 |
| `app/Support/Admin/Navigation.php` | 侧栏和 ⌘K 面板的菜单，只显示有权限且路由存在的项 |
| `app/Support/Admin/ListQuery.php` | 列表的搜索、筛选、排序、分页（只接受白名单字段） |
| `app/Support/Admin/HasManySync.php` | 子表单行（运费方式、商品规格）同步到一对多关系 |
| `resources/views/components/layouts/admin.blade.php` | 后台外壳；登录、两步验证页用 `admin-auth.blade.php` |
| `resources/views/components/admin/*` | 公共组件：表格、筛选栏、标签页、表单字段、开关、批量操作栏、弹窗、Studio、图片选择器、富文本编辑器、媒体库 |
| `resources/js/admin/*` | Alpine 组件；`components/*.js` 自动注册。TipTap 和 Chart.js 按需加载 |
| `resources/css/admin.css` | 后台样式（组件类以 `adm-` 开头） |

## 约定

- 新模块：在 `routes/admin.php` 加路由，在 `Navigation` 加菜单项，在 `tests/Feature/Admin/RolesTest.php` 加页面权限。
- 带 slug 的模型（商品、分类、品牌、页面）在后台按 id 绑定：`->scoped(['product' => 'id'])` 或 `{product:id}`。
- 金额：表单里是元（美元），数据库里是分，用 `x-admin.money` 和 `App\Support\Money::toCents()`。
- 图片字段用 `x-admin.media-picker`，后端用 `App\Rules\MediaPath` 校验路径。
- 列表开关用 `x-admin.toggle` + `TogglesFields`（只允许白名单布尔字段）。
- 删除、批量删除先弹确认框（`x-confirm` 或 `$store.confirm.ask()`）。
- 富文本在前台显示前用 `Str::sanitizeHtml()` 过滤（`AppServiceProvider` 里注册）。
- 创建第一个 Owner：`php artisan admin:create`。

## 查阅迁移前的 Filament 代码

最后一个含 Filament 后台的提交是 `3710725`：

```bash
git ls-tree -r --name-only 3710725 app/Filament
git show 3710725:app/Filament/Resources/Orders/Pages/ViewOrder.php
```
