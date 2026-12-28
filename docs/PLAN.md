# 在线商城项目规划(类 OpenCart)

> 状态:v1 定稿。M0 到 M5 全部完成。上线前按 [LAUNCH-CHECKLIST.md](LAUNCH-CHECKLIST.md) 逐项检查,见第 8 节。主机配置由项目负责人处理,部署步骤见 [DEPLOYMENT.md](DEPLOYMENT.md)。

## 1. 已确认的前提

| 项 | 决定 |
|---|---|
| 技术栈 | PHP + Laravel |
| 市场 | 海外,前台英文,基础币种 USD |
| 店铺 | 单店铺 |
| 规模 | 约 2000 个商品 |
| 部署 | 云虚拟主机(共享主机) |
| 代码位置 | `tools` 仓库根目录 |

## 2. 范围

**MVP(第一阶段)**
- 前台(英文):首页、分类、商品列表/详情、搜索、购物车、结算、注册登录、My Account(订单、地址)
- 后台:商品、分类、订单、客户、信息页、轮播图、设置、管理员与角色
- 支付:Stripe(信用卡、Apple Pay、Google Pay)+ PayPal
- 物流:固定运费、按重量运费、满额包邮,按国家/地区分区(对应 OpenCart 的 Geo Zone)
- 税:按国家/州配置税率(对应 OpenCart 的 Tax Class)
- 合规:Cookie 同意提示、Privacy Policy、Terms 页面(GDPR 基础要求)

**后续阶段**:优惠券与促销、多币种显示、多语言、商品评论、愿望单、Stripe Tax 自动算税、插件市场。

## 3. 技术选型

虚拟主机通常没有 Docker、Redis 和常驻进程,所以选型以"只需 PHP + MySQL + Cron"为准。

| 层 | 选择 | 说明 |
|---|---|---|
| 语言 | PHP 8.3+ | Laravel 13 的最低要求 |
| 框架 | Laravel 13 | 当前最新主版本 |
| 数据库 | MySQL 8 / MariaDB 10.6+ | 虚拟主机标配 |
| 缓存、会话 | `file` 或 `database` 驱动 | 不依赖 Redis |
| 队列 | `database` 驱动 + Cron | 每分钟运行 `schedule:run`,由它执行 `queue:work --stop-when-empty` |
| 前台 | Blade + Tailwind CSS + Alpine.js | 服务端渲染,利于 SEO |
| 后台 | Blade + Tailwind 4 + Alpine(自建) | 控制器 + 策略做权限，界面参考 ziyuan CMS 后台 |
| 搜索 | MySQL FULLTEXT | 2000 个商品足够,不需要 Meilisearch |
| 图片 | Intervention Image(GD) | 上传时生成缩略图 |
| 邮件 | SMTP(Mailgun / Amazon SES / 主机自带) | 订单确认、发货通知、找回密码 |
| 本地开发 | Laravel Sail(Docker)或 Herd | 只用于开发,生产环境不需要 |
| CI/CD | GitHub Actions | 测试 → 构建 → 通过 SSH 或 FTP 上传 |

## 4. 功能模块

1. **Catalog**:分类(多级)、品牌、商品、规格选项(尺码/颜色)与 SKU、库存、图片、SEO URL
2. **Cart & Checkout**:游客购物车、登录后合并、游客结账、地址、运费、税、支付
3. **Order**:状态流转(Pending → Paid → Shipped → Completed,另有 Canceled、Refunded)、状态历史、运单号、退款记录
4. **Customer**:注册登录、邮箱验证、找回密码、地址簿、订单历史
5. **Content**:信息页、首页轮播、首页推荐模块
6. **Admin**:管理员、角色权限、操作日志、仪表盘(销售额、订单数)
7. **Settings**:店铺信息、货币格式、税率、运费、邮件、支付密钥
8. **扩展接口**:支付、物流、订单合计各定义一个 PHP 接口,新增渠道只需加一个实现类

## 5. 数据模型(核心表)

`users`、`admins`、`roles`、`addresses`、`countries`、`zones`、`categories`、`brands`、`products`、`product_variants`、`product_options`、`product_images`、`carts`、`cart_items`、`orders`、`order_items`、`order_status_history`、`payments`、`shipments`、`tax_rates`、`shipping_methods`、`pages`、`banners`、`settings`、`jobs`、`sessions`、`cache`

约定:
- 金额以整数"分"存储(USD cents)。
- 下单时在 `order_items` 保存商品名、SKU、单价快照。
- 库存在下单事务内用 `SELECT ... FOR UPDATE` 扣减,防止超卖。
- 订单状态以支付网关的 Webhook 为准,不信任前端跳转结果。

## 6. 目录结构

```
tools/                    仓库根目录 = Laravel 根目录
├─ app/
│  ├─ Domain/             业务代码按领域划分
│  │  ├─ Catalog/
│  │  ├─ Cart/
│  │  ├─ Order/
│  │  ├─ Customer/
│  │  ├─ Payment/         Stripe、PayPal 实现
│  │  └─ Shipping/
│  ├─ Http/Controllers/Admin/  后台
│  └─ Http/               前台控制器
├─ database/migrations/ seeders/
├─ resources/views/       前台 Blade 模板
├─ public/                唯一对外的 Web 目录
├─ tests/
├─ docs/
└─ .github/workflows/
```

## 7. 虚拟主机部署方案

- **Web 根目录**:主机域名指向 `public/`。如果面板不允许修改,在根目录放一个 `.htaccess` 把请求重写到 `public/`,并禁止访问 `.env`、`storage/`、`vendor/`。
- **构建**:主机上通常没有 Node,也不一定有 Composer。由 GitHub Actions 执行 `composer install --no-dev` 和 `npm run build`,再把产物上传。
- **上传**:主机支持 SSH 时用 rsync,然后运行 `php artisan migrate --force` 和 `optimize`。只有 FTP 时用 FTP 上传,数据库迁移在后台加一个受保护的"系统升级"按钮来执行。
- **Cron**:主机面板添加 `* * * * * php /path/artisan schedule:run`,负责队列、清理过期购物车、生成 sitemap。
- **HTTPS**:必须启用。Stripe 和 PayPal 的 Webhook 要求 HTTPS。
- **备份**:每天由 Cron 导出数据库并保留 7 天,另用主机面板的备份功能。

## 8. 里程碑

| 阶段 | 内容 | 预计 |
|---|---|---|
| M0 ✅ | Laravel 脚手架、后台、Tailwind、CI、代码规范、发布打包 | 已完成 |
| M1 ✅ | 分类、品牌、商品、SKU 后台 + 前台列表/详情/搜索 | 已完成 |
| M2 ✅ | 购物车、客户注册登录、地址簿 | 已完成 |
| M3 ✅ | 结算、运费、税、Stripe、PayPal、订单邮件 | 已完成 |
| M4 ✅ | 后台订单/客户管理、角色权限、设置、仪表盘 | 已完成 |
| M5 ✅ | 测试、安全加固、SEO(sitemap、结构化数据)、上线准备 | 已完成,上线前按 [LAUNCH-CHECKLIST.md](LAUNCH-CHECKLIST.md) 检查 |

按单人全职估算,合计约 8–9 周。

## 9. 非功能要求

- **安全**:CSRF、输出转义、Eloquent 参数化查询、argon2 密码哈希、Webhook 验签、登录限流、后台路径加 2FA,密钥只放 `.env`
- **性能**:页面和分类树缓存、商品列表分页、图片缩略图 + 懒加载,可选 Cloudflare CDN
- **SEO**:友好 URL(`/category/slug`、`/product/slug`)、canonical、sitemap.xml、Product 结构化数据
- **测试**:PHPUnit(Laravel 默认)覆盖下单、支付回调、库存扣减,CI 通过才能合并
