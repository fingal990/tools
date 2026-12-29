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
php artisan db:seed --class=PageSeeder          # 隐私政策等页面模板
php artisan storage:link         # 让上传的图片可以访问
npm install
composer run dev                 # 同时启动 PHP 服务和 Vite
```

- 前台:http://localhost:8000
- 后台:http://localhost:8000/admin

### 后台角色

| 角色 | 权限 |
|---|---|
| Owner | 全部,包括店铺设置和管理员账号 |
| Manager | 商品、订单、顾客、促销、运费与税、内容页面、文件管理器、销售报表 |
| Fulfillment | 查看订单、标记发货/完成(不能取消或退款) |
| Catalog editor | 商品、分类、品牌、评论、文件管理器 |

`admin:create` 创建的账号是 Owner,其他账号在后台 系统设置 → 管理员账号 里添加。

本地开发时可以在 `.env` 里设 `ADMIN_REQUIRE_MFA=false`,跳过后台两步验证。

没有 Stripe/PayPal 账户时,在 `.env` 里设 `PAYMENT_FAKE_ENABLED=true`,结算时会出现一个不扣款的测试支付方式。

## 测试与代码规范

```bash
php artisan test
vendor/bin/pint
```

每次推送都会由 GitHub Actions 运行代码规范检查、前端构建和测试(MySQL 8.4)。
