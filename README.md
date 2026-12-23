# tools

An OpenCart-style online store for English-speaking overseas markets, built with Laravel 13 and Filament 5.

- 项目规划:[docs/PLAN.md](docs/PLAN.md)
- 部署说明:[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)

## 本地开发

需要 PHP 8.3+、Composer、Node 22+、MySQL 8。

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan make:filament-user   # 创建后台管理员
php artisan db:seed --class=DemoCatalogSeeder   # 可选:生成演示商品
php artisan storage:link         # 让上传的图片可以访问
npm install
composer run dev                 # 同时启动 PHP 服务和 Vite
```

- 前台:http://localhost:8000
- 后台:http://localhost:8000/admin

## 测试与代码规范

```bash
php artisan test
vendor/bin/pint
```

每次推送都会由 GitHub Actions 运行代码规范检查、前端构建和测试(MySQL 8.4)。
