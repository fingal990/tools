# tools

An OpenCart-style online store for English-speaking overseas markets, built with Laravel 13. The back office is a Blade + Tailwind + Alpine admin.

- 项目规划:[docs/PLAN.md](docs/PLAN.md)
- 部署说明:[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)
- 上线检查清单:[docs/LAUNCH-CHECKLIST.md](docs/LAUNCH-CHECKLIST.md)
- 商品 CSV 导入导出:[docs/CSV-IMPORT.md](docs/CSV-IMPORT.md)
- 后台开发说明:[docs/ADMIN.md](docs/ADMIN.md)

## 本地开发

需要 PHP 8.3+、Composer、Node 22+、MySQL 8。

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan admin:create         # 创建后台管理员(Owner)
php artisan db:seed --class=DemoCatalogSeeder   # 可选:生成演示商品
php artisan db:seed --class=ShippingZoneSeeder  # 默认运费区域
php artisan db:seed --class=PageSeeder          # 关于我们、联系我们、配送、退货、支付、隐私、条款 7 个页面模板
php artisan storage:link         # 让上传的图片可以访问
npm install
composer run dev                 # 同时启动 PHP 服务和 Vite
```

- 前台:http://localhost:8000
- 后台:http://localhost:8000/admin

### 后台角色与权限

角色保存在数据库里。每个模块分开设置查看、新增、编辑、删除，另外还有特殊操作（例如订单的发货、退款、导出 CSV，商品的导入导出，重置别人的两步验证）。安装时预设四个角色：

| 角色 | 权限 |
|---|---|
| 超级管理员 | 全部,包括店铺设置、管理员账号和角色。内置角色,不能修改或删除 |
| 运营经理 | 商品、订单(含退款和导出)、顾客、促销、运费与税、内容页面、博客、文件管理器、销售报表 |
| 物流专员 | 查看订单、标记发货/完成(不能取消或退款) |
| 商品编辑 | 商品、分类、品牌、评价、文件管理器 |

`admin:create` 创建的账号是超级管理员。其他账号在后台 系统设置 → 管理员账号 里添加,角色在 系统设置 → 角色与权限 里修改或新建。只有查看权限时,编辑页以只读方式打开。

本地开发时可以在 `.env` 里设 `ADMIN_REQUIRE_MFA=false`,跳过后台两步验证。

没有 Stripe/PayPal 账户时,在 `.env` 里设 `PAYMENT_FAKE_ENABLED=true`,结算时会出现一个不扣款的测试支付方式。

### 独立页面与客户留言

后台 内容管理 → 页面管理 维护关于我们、联系我们、配送说明、退货退款、支付方式、隐私政策、服务条款等页面(中英文)。每个页面可以选择显示在页脚的哪一栏(客户服务 / 关于我们 / 政策条款)或加到顶部导航。缺少常用页面时,列表顶部有「一键生成」按钮,生成带 [方括号] 占位文字的草稿模板。

页面模板选「联系我们」时,页面下方显示留言表单和店铺联系方式。留言保存在 销售管理 → 客户留言,同时发邮件到店铺设置的「联系邮箱」(没填时发到「新订单通知邮箱」),直接回复邮件就是回复顾客。商品页和结算页会自动链接已发布的配送说明、退货退款和支付方式页面。

### 博客

前台 `/blog` 按分类浏览文章,首页显示最新 3 篇。后台 内容管理 → 博客文章 / 博客分类 里管理:中英文内容、封面图、草稿、定时发布(发布时间填将来的时间)、文章底部的相关商品(最多 8 个)。每篇文章统计浏览量,同一访客 24 小时内只计一次,搜索引擎爬虫和已登录的后台管理员不计。

## 测试与代码规范

```bash
php artisan test
vendor/bin/pint
```

每次推送都会由 GitHub Actions 运行代码规范检查、前端构建和测试(MySQL 8.4)。
