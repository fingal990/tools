# 后台重写进度（Filament → Blade + Alpine）

后台从 Filament 5 面板改成自己写的 Blade + Tailwind 4 + Alpine 后台，视觉参考 ziyuan CMS 后台。
新后台从第一步起就占用 `/{ADMIN_PATH}`，按模块逐个补齐。

## 查阅旧的 Filament 代码

删除 Filament 代码之前的提交是 `3710725ce24e6e8113a4a864f7ed2c465bcbe070`。查看旧文件：

```bash
git show 3710725:app/Filament/Resources/Orders/Pages/ViewOrder.php
git show 3710725:tests/Feature/Admin/SalesAdminTest.php
git ls-tree -r --name-only 3710725 app/Filament
```

## 结构

- 路由：`routes/admin.php`，在 `bootstrap/app.php` 里统一加 `/{ADMIN_PATH}` 前缀和 `admin.` 名称前缀。
- 控制器：`app/Http/Controllers/Admin/*`，继承 `AdminController`，每个动作先 `authorize()`。
- 菜单：`app/Support/Admin/Navigation.php`，侧栏和 ⌘K 面板共用，只显示有权限且路由已存在的项。
- 视图：`resources/views/admin/**`（页面）、`resources/views/components/admin/*`（公共组件）、
  `resources/views/components/layouts/admin.blade.php`（外壳）。
- 前端：`resources/css/admin.css`、`resources/js/admin/app.js`（Alpine、Toast、`adminFetch`、确认弹窗）。
- 创建第一个 Owner 账号：`php artisan admin:create`。

## 进度

| 任务 | 内容 | 状态 |
|---|---|---|
| 1 | 基础框架、登录、后台外壳 | 完成 |
| 2 | 两步验证、个人资料、修改密码 | 完成 |
| 3 | 公共列表和表单组件、税率 | 完成 |
| 4 | 订单 | 完成 |
| 5 | 顾客 | 完成 |
| 6 | 运费区域 | 完成 |
| 7 | 优惠券 | 完成 |
| 8 | 媒体库接口、文件管理器 | 完成 |
| 9 | 图片选择器、品牌、分类 | 完成 |
| 10 | 富文本编辑器、内容页面 | 完成 |
| 11 | Studio、商品 | 完成 |
| 12 | 商品 CSV 导入导出 | 完成 |
| 13 | 评价审核 | 完成 |
| 14 | 店铺设置、管理员账号 | 完成 |
| 15 | 仪表盘 | 完成 |
| 16 | ⌘K 命令面板 | 完成 |
| 17 | 卸载 Filament、更新文档 | |
