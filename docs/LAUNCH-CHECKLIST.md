# 上线检查清单

正式开店前逐项确认。部署步骤见 [DEPLOYMENT.md](DEPLOYMENT.md)。

## 1. 服务器与 `.env`

- [ ] `APP_ENV=production`、`APP_DEBUG=false`
- [ ] `APP_URL` 是 `https://` 正式域名,HTTPS 证书有效
- [ ] `SESSION_SECURE_COOKIE=true`(Cookie 只通过 HTTPS 发送)
- [ ] `ADMIN_PATH` 改成不容易猜到的路径
- [ ] `ADMIN_REQUIRE_MFA=true`(默认值,所有管理员必须开启两步验证)
- [ ] `PAYMENT_FAKE_ENABLED=false`
- [ ] `APP_KEY` 已生成并另外备份。丢失后无法解密管理员两步验证密钥。
- [ ] 网站根目录指向 `public/`,访问 `https://域名/.env` 返回 404 或 403
- [ ] Cron 已添加:`* * * * * php artisan schedule:run`
- [ ] 已运行 `php artisan storage:link` 和 `php artisan optimize`

## 2. 邮件

- [ ] SMTP 已配置(`MAIL_MAILER=smtp` 等),发件地址的域名配置了 SPF 和 DKIM
- [ ] 店铺设置 → 邮件与安全:发信配置显示正确,点「发送测试邮件」能收到;安全检查清单全部是绿色
- [ ] 注册一个测试账号,确认能收到验证邮件
- [ ] 用"忘记密码"确认能收到重置邮件

## 3. 支付

密钥可以填在后台 设置 → 支付方式(加密保存),也可以写在 `.env`;后台填写的优先。

**先用测试账号试通:**

- [ ] **Stripe 测试密钥**:注册 https://dashboard.stripe.com → 右上角打开「测试模式」→ 开发者 → API 密钥,复制「密钥」(`sk_test_...`),填到后台 支付方式 → Stripe,点「测试连接」,再点「测试付款 1.00」,用测试卡 `4242 4242 4242 4242`(任意未来日期、任意 CVC)付款,回到后台显示「测试付款成功」
- [ ] **PayPal 沙箱**:登录 https://developer.paypal.com → Apps & Credentials → 确认在 Sandbox 标签 → Create App,复制 Client ID 和 Secret,填到后台 支付方式 → PayPal,模式选「沙箱」,点「测试连接」。Testing Tools → Sandbox Accounts 里有自动生成的沙箱买家账号(Personal),点「测试付款 1.00」后用它登录付款
- [ ] **Stripe Webhook**(网站部署到正式域名后):Stripe 后台 → 开发者 → Webhooks → 添加端点,地址 `https://你的域名/webhooks/stripe`,事件勾选 `checkout.session.completed` 和 `checkout.session.async_payment_succeeded`;保存后复制端点的「签名密钥」(`whsec_...`)填到后台。点端点页面的「发送测试事件」,后台 支付方式 → Stripe 的「最近收到」时间会更新。本地开发可以用 Stripe CLI:`stripe listen --forward-to localhost:8000/webhooks/stripe`(它会显示一个临时的 whsec_ 签名密钥)

**上线时切换正式:**

- [ ] Stripe 换成 Live 密钥(`sk_live_...`),在 Live 模式下重新添加 Webhook 并换成新的签名密钥(测试模式和 Live 模式的 Webhook、密钥互相独立)
- [ ] Stripe 后台开启 Apple Pay、Google Pay,并验证域名
- [ ] PayPal 在 Live 标签下创建 App,换成 Live 的 Client ID 和 Secret,模式选「正式」
- [ ] 后台 支付方式 页面没有黄色提醒(例如「正式环境用的是测试密钥」);关闭「测试支付」
- [ ] 如果提供银行转账:先在 店铺设置 → 报价单 填好银行信息,再在 支付方式 打开「银行转账(T/T)」,确认付款期限(默认 7 天);下一单银行转账订单,检查订单页和邮件里的银行信息,然后在后台订单详情点「确认收款」
- [ ] 用真实银行卡下一单小额订单,确认:订单变为 Paid、收到确认邮件、店主收到新订单提醒
- [ ] 在 Stripe 或 PayPal 后台退款这笔测试订单,并在后台订单页点"记录退款"

## 4. 店铺内容

- [ ] 删除演示商品(如果运行过 `DemoCatalogSeeder`)
- [ ] 后台 设置 → 店铺设置 填写店名、联系邮箱、电话、地址;在「邮件与安全」填写线索通知邮箱和订单通知邮箱(都可以填几个,每行一个,最多 10 个)
- [ ] Shipping zones 换成实际物流价格,确认每个目标国家都能结算
- [ ] Tax rates 按税务顾问意见设置(英国 VAT、欧盟 IOSS、美国各州销售税)
- [ ] 运行 `php artisan db:seed --class=PageSeeder --force`(或在 页面管理 点「一键生成」),然后在 网站内容 → 页面管理 把模板里的 [方括号] 内容全部替换(中文和 English 两个标签都要改)
- [ ] 在联系我们页面提交一条测试留言,确认每个线索通知邮箱都收到邮件(没填线索通知邮箱时发到联系邮箱)
- [ ] Privacy Policy 和 Terms of Service 已经过专业人士审阅
- [ ] 商品都有图片、价格、库存和重量(重量用于计算运费)。数量多时可用 CSV 批量导入,见 [CSV-IMPORT.md](CSV-IMPORT.md)
- [ ] 运行 `php artisan currency:update-rates`,在 Store settings 选好要显示的参考币种
- [ ] 如需优惠活动,在 客户与营销 → 优惠券与促销 创建,并用测试订单试一次
- [ ] 如启用 Google Analytics:在 Store settings 填写 G- 开头的 ID,并在隐私政策里加上 Google Analytics 的说明

## 4a. LED 商城功能

- [ ] `.env` 的 `STOREFRONT_LOCALES=en`（只显示英文）；以后要开中文改成 `en,zh_CN`
- [ ] 删除演示数据（如果运行过 `DemoLedSeeder`）：演示商品、轮播图、工程案例和 `storage/app/public/demo/` 里的占位图片
- [ ] 每个箱体商品都填了 LED 参数（至少点间距、箱体宽高），在前台「Get a Quote」页能选到
- [ ] 每个箱体商品的「报价配套清单」按贵司的报价规则配置好（接收卡、电源、电源线、网线每个能带多少箱体/像素，哪些含在价格里），用一个已知尺寸核对一次报价合计
- [ ] 箱体商品库存状态设为「按订单生产」或填好库存；阶梯价已录入
- [ ] 店铺设置 →「在线报价单」：Logo、页脚标语、价格条款、付款条款、交期、质保、银行信息、有效期、取整方式都已填写；下载一份 PDF 核对
- [ ] 在前台提交一次报价询盘和一次商品询盘，确认收到邮件，并在后台「报价单」「询盘管理」里看到
- [ ] 店铺设置 →「在线客服」：WhatsApp 号码（带国家区号）、微信号和二维码、Tawk.to 或 Crisp 账号 ID 已填写，前台点每个按钮试一次；用了在线聊天时在隐私政策里说明
- [ ] 首页轮播图、工程案例已替换成真实图片和内容，图片都填了 Alt
- [ ] 店铺设置 →「首页 SEO」填写首页标题、关键词、描述；主要分类和商品填写各自的 SEO 标题、关键词、描述
- [ ] 店铺设置 →「品牌标识」上传 Logo 和 Favicon；「首页装修」「产品中心首屏」「页脚设置」（社交媒体链接、版权）已按实际内容填写
- [ ] 网站内容 →「导航菜单」核对前台顶部菜单：鼠标移到 Products 上，大菜单里的分类和子分类正确；手机上打开左上角菜单按钮看一次
- [ ] 分类管理里的分类排序号已调整好（大菜单左边的顺序就是分类的排序）

## 4b. 访问统计

- [ ] Cron 已添加（第 1 节）：每天的汇总、90 天前明细的清理和国家数据库更新都靠它
- [ ] 在 https://www.maxmind.com/en/geolite2/signup 免费注册 GeoLite2 账号 → 登录后 Account → Manage License Keys → Generate new license key，复制账号 ID（Account ID）和许可证密钥（只显示一次）
- [ ] 后台 工作台 → 访问统计 → 设置：填写账号 ID 和许可证密钥，点「保存并下载数据库」，状态显示「正常使用」；防火墙要允许访问 `download.maxmind.com` 和 `mm-prod-geoip-databases.a2649acb697e2c09b632799562c076f2.r2.cloudflarestorage.com`（HTTPS 443）
- [ ] 用手机或无痕窗口（不登录后台）打开几页前台，几分钟内 访问统计 → 访客与来源 →「现在在线」能看到，国家/地区正确
- [ ] 隐私政策里写明：网站使用不含 Cookie 的匿名访问统计，只记录浏览的页面、来源网站、国家、设备类型和浏览器，不保存 IP 地址；国家数据库来自 MaxMind GeoLite2（This product includes GeoLite Data created by MaxMind, available from https://www.maxmind.com）
- [ ] 如果网站在 Cloudflare 等 CDN 后面，确认 Laravel 拿到的是访客真实 IP（`TrustProxies`），否则所有访客会被当成同一个人、国家都显示为 CDN 节点所在地
- [ ] `.env` 的 `SHOP_STATS_TIMEZONE`（默认北京时间）符合你查看报表的习惯；上线后不要再改，否则前后的「天」对不上

## 4c. 销售流程

- [ ] 发信服务器已配好（第 2 节）：打开一条询盘，「回复客户」卡片上没有黄色的「发信服务器还没配好」提示、有「发送」按钮；给自己的邮箱回复一次，确认发件人显示店铺名称，点「回复」时回到业务员的邮箱
- [ ] 高级设置 → 管理员账号：给每位业务员的账号打开「接收新线索」（账号要有询盘或报价单的编辑权限才会分到），不接单的人保持关闭；请假时本人在个人资料里打开「暂停接单（请假）」。前台提交一条测试询盘，确认分给了其中一人，他收到了分配邮件
- [ ] 店铺设置 → 报价单 →「公司信息（形式发票）」填写公司全称（英文）和税号（VAT / Tax ID），在一张测试订单上点「下载 PI」，核对卖方信息、订金尾款和银行信息

## 5. 账号与权限

- [ ] 每位员工使用自己的账号,角色按需分配(Owner 尽量少)
- [ ] 所有管理员都已设置两步验证,并把恢复码保存在安全的地方
- [ ] 不再使用的管理员账号已停用
- [ ] 后台添加一个测试客户(客户管理 → 添加客户 → 发邀请邮件),确认收到邀请邮件、能设置密码并登录;测试完在客户详情页停用或保留
- [ ] `APP_KEY` 已妥善备份:后台保存的支付密钥用它加密,换了以后需要重新填写

## 6. 搜索引擎

- [ ] 店铺设置 → SEO 优化 的「禁止搜索引擎收录整个网站」已关闭(测试站才打开)
- [ ] 打开 `https://域名/robots.txt` 和 `https://域名/sitemap.xml`,内容正常
- [ ] Google Search Console / Bing 站长工具的验证码填在 店铺设置 → SEO 优化
- [ ] 在 Google Search Console 验证网站,提交 sitemap.xml
- [ ] 用 Google 富媒体搜索结果测试工具检查一个商品页(Product 结构化数据)

## 7. 备份

- [ ] 主机面板开启每日数据库和文件备份,至少保留 7 天
- [ ] 实际恢复一次备份,确认可用
- [ ] `storage/app/public`(商品图片)包含在备份里

## 8. 上线后第一周

- [ ] 每天查看后台仪表盘的待发货订单和低库存
- [ ] 查看 `storage/logs/laravel.log` 有无报错
- [ ] 关注 GitHub 上 Dependabot 提交的依赖更新 PR,尤其是安全更新
