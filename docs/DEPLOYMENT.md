# 部署到云虚拟主机

## 主机要求

- PHP 8.3+,扩展:`pdo_mysql`、`intl`、`gd`、`bcmath`、`fileinfo`、`mbstring`、`openssl`、`zip`
- MySQL 8 或 MariaDB 10.6+
- 支持 Cron 定时任务
- 已启用 HTTPS

## 1. 获取安装包

在 GitHub 的 **Actions → Release package** 中运行工作流(或推送 `v*` 标签),下载生成的 `shop.zip`。安装包已包含 `vendor/` 和 `public/build/`,服务器不需要 Composer 或 Node。

## 2. 上传

把 `shop.zip` 解压到网站目录,例如 `/home/USER/shop/`。

- **推荐**:在主机面板把域名的根目录指向 `/home/USER/shop/public`。
- 面板不允许修改时:域名指向 `/home/USER/shop`,根目录自带的 `.htaccess` 会把请求转到 `public/`。

确保 `storage/` 和 `bootstrap/cache/` 可写(755 或 775)。

## 3. 配置 `.env`

复制 `.env.example` 为 `.env`,至少修改:

```
APP_NAME="Your Store"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com
APP_KEY=            # 见下方生成方法

DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS="orders@your-domain.com"

ADMIN_PATH=a-hard-to-guess-path
```

`APP_DEBUG` 必须为 `false`,否则出错时会把配置泄露到页面上。

## 4. 初始化(需要 SSH)

```bash
php artisan key:generate --force
php artisan migrate --force
php artisan storage:link
php artisan make:filament-user      # 创建第一个后台管理员
php artisan optimize
```

## 5. Cron

在主机面板添加每分钟执行的任务(路径按实际修改):

```
* * * * * cd /home/USER/shop && php artisan schedule:run >> /dev/null 2>&1
```

它负责处理队列(订单邮件等)和其他定时任务。

## 6. 升级

上传新的安装包覆盖文件(保留 `.env` 和 `storage/`),然后运行:

```bash
php artisan migrate --force
php artisan optimize
```
