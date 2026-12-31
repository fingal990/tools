# 部署到云虚拟主机

## 主机要求

- PHP 8.3+,扩展:`pdo_mysql`、`intl`、`gd`、`bcmath`、`fileinfo`、`mbstring`、`openssl`、`zip`
- MySQL 8 或 MariaDB 10.6+
- 支持 Cron 定时任务
- 已启用 HTTPS
- 上传大小:商品询盘可以附 3 个文件,每个最大 5 MB。PHP 设置 `upload_max_filesize = 5M`、`post_max_size = 20M`(在主机面板的 PHP 设置或 `.user.ini` 里改);用 Nginx 时加 `client_max_body_size 20m;`。默认的 `post_max_size = 8M` 放不下 3 个大文件,顾客会看到「文件太大,询盘没有发送」的提示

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
ADMIN_REQUIRE_MFA=true
SESSION_SECURE_COOKIE=true
```

`APP_DEBUG` 必须为 `false`,否则出错时会把配置泄露到页面上。

第一次登录后台时,系统会要求用手机验证器 App(Google Authenticator、Authy、1Password 等)扫码开启两步验证,并显示一组恢复码,请妥善保存。

## 4. 初始化(需要 SSH)

```bash
php artisan key:generate --force
php artisan migrate --force
php artisan storage:link
php artisan admin:create           # 创建第一个后台管理员(角色为 Owner)
php artisan db:seed --class=PageSeeder --force   # 关于我们、联系我们、配送、退货、支付、隐私、条款等页面模板(中英文)
php artisan optimize
```

## 5. 运费、税和支付

**运费区域**:先导入默认区域(美国、英国、欧盟、日韩、东南亚),再到后台 高级设置 → 运费区域 按实际物流价格修改。默认价格只是示例。

```bash
php artisan db:seed --class=ShippingZoneSeeder --force
```

**税率**:后台 高级设置 → 税率。商品价格按不含税处理,税在结算时另加。是否需要收英国 VAT、欧盟 VAT(IOSS)或美国各州销售税,取决于你的注册情况,请向税务顾问确认后再填写。

**Stripe**(信用卡、Apple Pay、Google Pay):

1. 在 Stripe 后台 Developers → API keys 复制 Secret key,填入 `STRIPE_SECRET_KEY`。
2. Developers → Webhooks 添加端点 `https://你的域名/webhooks/stripe`,勾选事件 `checkout.session.completed` 和 `checkout.session.async_payment_succeeded`,把 Signing secret 填入 `STRIPE_WEBHOOK_SECRET`。
3. 在 Settings → Payment methods 中开启 Apple Pay、Google Pay。

**PayPal**:在 developer.paypal.com 创建 App,把 Client ID 和 Secret 填入 `PAYPAL_CLIENT_ID`、`PAYPAL_CLIENT_SECRET`。测试用 `PAYPAL_MODE=sandbox`,正式收款改为 `live` 并换成 Live 凭据。

两种支付都先用测试密钥跑通一单,再换正式密钥。`PAYMENT_FAKE_ENABLED` 只用于本地体验,生产环境会自动忽略。

## 6. Cron

在主机面板添加每分钟执行的任务(路径按实际修改):

```
* * * * * cd /home/USER/shop && php artisan schedule:run >> /dev/null 2>&1
```

它负责发送订单邮件、每 5 分钟给快到期的银行转账订单发付款提醒并取消超时未付款的订单(释放库存、通知顾客)、每天清理过期的访客购物车、每天更新参考汇率。它每分钟还会记一次心跳:超过 5 分钟没有心跳(或者从没运行过,`QUEUE_CONNECTION=sync` 时不算)、邮件排队超过 10 分钟、最近 24 小时有邮件发送失败时,后台每页顶部会给能看店铺设置的管理员显示黄色提示,详情在 店铺设置 → 邮件与安全。

## 7. 升级

上传新的安装包覆盖文件(保留 `.env` 和 `storage/`),然后运行:

```bash
php artisan migrate --force
php artisan optimize
```

第一次升级到带多币种显示的版本后,运行一次 `php artisan currency:update-rates` 获取汇率;之后由 Cron 每天自动更新。

第一次升级到带文件管理器的版本后,运行一次 `php artisan media:import`,把之前上传的商品、分类、品牌图片加入文件管理器(按原目录建立 Products、Categories、Brands 文件夹)。重复运行不会重复导入。

第一次升级到自建后台(不再使用 Filament)的版本后:后台网址不变,但两步验证换了实现,旧的验证器绑定和恢复码会被清空。每位管理员下次登录时会被要求重新扫码绑定,并保存新的恢复码。

第一次升级到「角色与权限」版本后:迁移会建立 `admin_roles` 表,写入四个预设角色(超级管理员、运营经理、物流专员、商品编辑),并把每个已有账号放进对应的角色(原来的 Owner / Manager / Fulfillment / Catalog editor),所以升级后每个人的权限不变。之后超级管理员可以在后台 高级设置 → 角色与权限 里修改预设角色或新建角色。超级管理员角色是内置的,固定拥有全部权限,不能修改或删除。

第一次升级到带博客的版本后:运行 `php artisan migrate --force` 会建立博客的数据表,并给「运营经理」角色加上博客文章和博客分类的全部权限(其他自定义角色不变,需要的话由超级管理员在 角色与权限 里勾选)。定时发布不需要额外的 Cron,到了发布时间文章会自动出现在前台。

第一次升级到带「页面分栏和客户留言」的版本后:运行 `php artisan migrate --force`,已有页面会按网址别名自动归入页脚分栏(隐私政策、服务条款归「政策条款」,配送与退货、联系我们归「客户服务」,其他归「关于我们」),`contact` 页面自动使用「联系我们」模板,显示留言表单;运营经理角色自动获得客户留言权限。然后到后台 页面管理 点「一键生成」补齐缺少的页面(关于我们、配送说明、退货退款、支付方式等),生成的是草稿,把方括号里的内容改成店铺实际信息后再发布。旧的「Shipping & Returns」页面可以在新页面写好后关闭发布。要收到留言邮件,需要在 店铺设置 → 邮件与安全 里填写「线索通知邮箱」(或在基础资料里填写「联系邮箱」),并保证上面的 Cron 在运行(邮件通过队列发送)。

第一次升级到带「参数模板、分类树和询盘管理」的版本后:运行 `php artisan migrate --force`。

- **参数模板**:建立「LED 箱体」「模组及配件」「其他」三个预设模板;已经填了点间距和箱体宽高的商品自动设为「LED 箱体」,其他商品不设模板(编辑页和以前一样显示全部区块,可以在编辑页侧栏选择模板)。`LedCatalogSeeder` 建的分类(租赁屏、固装屏、透明屏、海报屏、模组及配件)自动绑定对应的模板,子分类沿用上级;自己建的分类到 分类管理 里编辑,在「发布设置」选择模板。
- **询盘管理**:「客户留言与询盘」改名为「询盘管理」,网址不变。原来「未处理」的留言变成「新询盘」,「已处理」的变成「跟进中」,之后可以逐条改成已报价、成交或无效。权限不变(有「编辑」权限的可以改状态、指派和写跟进记录)。确认上面的上传大小设置;顾客确认邮件和指派提醒都通过队列发送,需要 Cron 在运行。
