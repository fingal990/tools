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
- [ ] 注册一个测试账号,确认能收到验证邮件
- [ ] 用"忘记密码"确认能收到重置邮件

## 3. 支付

- [ ] Stripe 换成 Live 密钥(`sk_live_...`),Live 模式下重新添加 Webhook 并更新 `STRIPE_WEBHOOK_SECRET`
- [ ] Stripe 后台开启 Apple Pay、Google Pay,并验证域名
- [ ] PayPal 改为 `PAYPAL_MODE=live`,换成 Live 凭据
- [ ] 用真实银行卡下一单小额订单,确认:订单变为 Paid、收到确认邮件、店主收到新订单提醒
- [ ] 在 Stripe 或 PayPal 后台退款这笔测试订单,并在后台订单页点"记录退款"

## 4. 店铺内容

- [ ] 删除演示商品(如果运行过 `DemoCatalogSeeder`)
- [ ] 后台 系统设置 → 店铺设置 填写店名、联系邮箱、电话、地址、新订单提醒邮箱
- [ ] Shipping zones 换成实际物流价格,确认每个目标国家都能结算
- [ ] Tax rates 按税务顾问意见设置(英国 VAT、欧盟 IOSS、美国各州销售税)
- [ ] 运行 `php artisan db:seed --class=PageSeeder --force`(或在 页面管理 点「一键生成」),然后在 内容管理 → 页面管理 把模板里的 [方括号] 内容全部替换(中文和 English 两个标签都要改)
- [ ] 店铺设置 填写「联系邮箱」,在联系我们页面提交一条测试留言,确认收到邮件
- [ ] Privacy Policy 和 Terms of Service 已经过专业人士审阅
- [ ] 商品都有图片、价格、库存和重量(重量用于计算运费)。数量多时可用 CSV 批量导入,见 [CSV-IMPORT.md](CSV-IMPORT.md)
- [ ] 运行 `php artisan currency:update-rates`,在 Store settings 选好要显示的参考币种
- [ ] 如需优惠活动,在 营销推广 → 优惠券与促销 创建,并用测试订单试一次
- [ ] 如启用 Google Analytics:在 Store settings 填写 G- 开头的 ID,并在隐私政策里加上 Google Analytics 的说明

## 5. 账号与权限

- [ ] 每位员工使用自己的账号,角色按需分配(Owner 尽量少)
- [ ] 所有管理员都已设置两步验证,并把恢复码保存在安全的地方
- [ ] 不再使用的管理员账号已停用

## 6. 搜索引擎

- [ ] 打开 `https://域名/robots.txt` 和 `https://域名/sitemap.xml`,内容正常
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
