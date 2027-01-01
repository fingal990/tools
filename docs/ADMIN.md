# 后台开发说明

后台是自己写的 Blade + Tailwind 4 + Alpine 后台（2026-12 从 Filament 5 迁移过来），视觉参考 ziyuan CMS 后台：
深色可折叠侧栏、⌘K 命令面板、全屏 Studio 编辑页、右上角 Toast。界面文字是中文（`SetAdminLocale` 固定 zh_CN）。

## 结构

| 位置 | 内容 |
|---|---|
| `routes/admin.php` | 后台路由。`bootstrap/app.php` 统一加 `/{ADMIN_PATH}` 前缀、`admin.` 名称前缀和 `web` + `SetAdminLocale` 中间件 |
| `app/Http/Controllers/Admin/*` | 控制器，继承 `AdminController`，每个动作先 `authorize()`；表单校验在 `app/Http/Requests/Admin/*`（`authorize()` 先于校验） |
| `app/Enums/AdminPermission.php`、`app/Models/Role.php`、`app/Policies/*` | 权限。账号 → 角色（`admin_roles` 表）→ `AdminPermission` → 策略，见下面「权限」 |
| `app/Support/Admin/Navigation.php` | 侧栏、顶栏位置导航和 ⌘K 面板的菜单，只显示有权限且路由存在的项 |
| `app/Support/Admin/SetupChecklist.php` | 仪表盘「开店清单」的步骤表 |
| `app/Support/Admin/TodayTodo.php` | 仪表盘「今日待办」的四栏和首次回复中位数，见下面「销售流程」 |
| `app/Support/Admin/ListQuery.php` | 列表的搜索、筛选、排序、分页（只接受白名单字段） |
| `app/Support/Admin/HasManySync.php` | 子表单行（运费方式、商品规格）同步到一对多关系 |
| `resources/views/components/layouts/admin.blade.php` | 后台外壳；登录、两步验证页用 `admin-auth.blade.php` |
| `resources/views/components/admin/*` | 公共组件：表格、筛选栏、标签页、表单字段、开关、批量操作栏、弹窗、Studio、图片选择器、富文本编辑器、媒体库 |
| `resources/js/admin/*` | Alpine 组件；`components/*.js` 自动注册。TipTap 和 Chart.js 按需加载 |
| `resources/css/admin.css` | 后台样式（组件类以 `adm-` 开头） |

## 约定

- 新模块：按下面「新增一个模块」的步骤加权限、路由、菜单和测试。
- 带 slug 的模型（商品、分类、品牌、页面）在后台按 id 绑定：`->scoped(['product' => 'id'])` 或 `{product:id}`。
- 金额：表单里是元（美元），数据库里是分，用 `x-admin.money` 和 `App\Support\Money::toCents()`。
- 图片字段用 `x-admin.media-picker`，后端用 `App\Rules\MediaPath` 校验路径。
- 文件管理器删除文件前用 `MediaLibrary::usages()` 查哪里在用（商品、分类、品牌、页面、首页轮播图、博客、工程案例、店铺设置里的 7 张图、报价单快照），在用的文件不删并列出位置。正文和 JSON 按路径匹配（选择器存的相对路径、富文本里的完整网址、JSON 里的 `\/` 写法都算），再在 PHP 里确认不是名字相近的另一个文件。新增存图片的字段时在 `usages()` 里加上。
- 列表开关用 `x-admin.toggle` + `TogglesFields`（只允许白名单布尔字段）。
- 删除、批量删除先弹确认框（`x-confirm` 或 `$store.confirm.ask()`）。
- 富文本在前台显示前用 `Str::sanitizeHtml()` 过滤（`AppServiceProvider` 里注册）。
- 创建第一个超级管理员：`php artisan admin:create`。
- ⌘K 搜索：`Admin\SearchController`（`GET search?q=`，至少 2 个字，普通 `throttle:120,1`，和导出共用每个管理员的计数），返回 `{results: [{group, label, sub, url}]}`。分组：订单（单号开头、邮箱）、报价单（单号、姓名、邮箱、公司）、询盘（姓名、邮箱、公司、电话）、商品（名称、中文名、SKU）、顾客（姓名、邮箱），每组最多 5 条，各自按 `viewAny` 显示。面板（`components/admin/command-palette.blade.php` + `palette.js`）把 `group` 显示成标签，加分组不用改前端。

## 界面约定

后台按「新手看一眼就知道怎么操作」来写页面。下面的规则 A–D 由 `tests/Feature/Admin/AdminUiConventionsTest.php` 检查（A 不居中、B 不手写删除表单、C 不出现开发者用语、D 新增 / 编辑页用 `edit-page` 且标签带 `en`），每页一个 `<h1>`、位置导航和页头说明由 `AdminPagesSmokeTest` 检查。

- **菜单**：`Navigation::definition()` 按日常工作分组（工作台、待处理、商品、客户与营销、网站内容、设置、高级设置）。`collapsible` 的分组默认收起，打开其中一页时展开，展开状态存在浏览器里。权限表（`AdminPermission::MODULES`）用同样的分组和顺序，新增菜单项时两处一起改。
- **页面外壳**：顶栏是位置导航（`Navigation::breadcrumb()`：分组 › 菜单项 › 当前页），页面标题只由 `x-admin.page-header` 显示一次（`<h1>`）。`page-header` 的 `description` 每页都要写（冒烟测试会检查），用一句话说明这页是做什么的。定时任务停了、邮件积压或发送失败时，外壳在内容最上方给有 `settings.view` 的管理员显示黄色提示（见下面「店铺设置标签」的定时任务和邮件队列），页面自己不用处理。
- **宽度**：页面左对齐铺满（外层 `w-full space-y-6`），不要用 `mx-auto max-w-3xl…7xl` 把整页居中（规则 A）。
- **新增 / 编辑页**（分类、参数模板、品牌、客户、优惠券、轮播图、工程案例、页面、博客文章、博客分类、运费区域、税率、管理员账号、角色、回复模板、后台开单）：整页用 `<x-admin.edit-page>`（规则 D），参照 `admin/categories/form.blade.php`。组件输出整个 `<form>`：页头（方形返回按钮、标题、说明，右上角「取消返回 / 删除 / 保存」），左边 8 列是内容卡片 `x-admin.form-section`（图标块 + 标题 + 说明，不带序号；第一张卡片加 `required` 显示「* 标记为必填字段」），右边 4 列是侧栏（桌面端跟着滚动）：第一张「发布与排序」卡片放 `publish` 插槽里的显示开关、排序（`x-admin.sort-input`，带 −10 / +10）、发布时间，下面是保存、`buttons` 插槽（例如「保存并继续添加」）、取消和删除；`aside` 插槽放 `x-admin.side-card`（关联数据数量、`links` 前台直达链接），只在有数据或有前台页面时显示。表单级的 Alpine 状态（`x-data` / `:x-data`）、`novalidate`、`autocomplete` 写在 `edit-page` 上，会加到 `<form>`。只读时页头和侧栏只剩「返回」，左边内容和 `publish` 插槽禁用，`aside` 不禁用（管理员页的「重置两步验证」放在这里）。左边内容很宽时（角色的权限表）加 `wide`，1280 宽以上改成 9 : 3。各组件的参数写在组件文件顶部。
- **字段标签**：输入组件（`input`、`select`、`combobox`、`textarea`、`money`、`switch`、`media-picker`、`sort-input`、`field`）写 `label="中文" en="English"`，显示成「中文 (English)」；规则 D 检查新增 / 编辑页的每个带 `label` 的输入组件都有 `en`。校验错误里的字段名仍然只用中文（各个 Request 的 `attributes()`）。
- **中英文内容**：名称这类短字段中英文并排，中文的包在 `<x-admin.zh>` 里；描述、正文、搜索引擎优化（SEO）这类长内容放在 `<x-admin.form-section langs>` 里，用 `<x-admin.lang-pane lang="en">` / `lang="zh"` 分开。前台开启中文时卡片右上角出现「English | 中文」切换，默认打开 English；服务器返回的校验错误在哪种语言里，就默认打开那一栏并加红点；浏览器拦住提交时（必填项在没打开的一栏）自动切过去（`resources/js/admin/components/lang-tabs.js`）。前台没开中文时没有切换按钮，中文一栏隐藏但仍然提交。
- **设置类页面**（店铺设置、支付方式、访问统计设置）：一个 `x-admin.settings-panel`（白色大卡片）里放带编号的 `x-admin.settings-group`（灰色内嵌卡片，标题显示成「1. 标题」），字段排成两三列。有条件显示的分组先在 `@php` 里算好序号（见 `payments/partials/method.blade.php` 的 `$groups` + `$no()`），不要在组件属性里写 `++`，Blade 可能会算两次。
- **离开页面提醒**：`x-admin.edit-page` 和店铺设置的表单带 `x-unsaved-guard`（`resources/js/admin/components/unsaved-guard.js`，只读时不加）。改过这个表单的字段（含下拉框、图片选择器）、还没保存就关闭或离开页面时，浏览器弹出自带的确认框。提交这个表单、点表单里用 `form=` 关联到其他表单的按钮（删除、发送测试邮件）不提醒；保存失败回到页面时一打开就算改过。商品编辑页、分类树、导航菜单有自己的提醒，不要再加。
- **回复客户**：询盘和报价单详情页跟进记录上面的 `<x-admin.customer-reply>`（参数写在组件文件顶部，Alpine 在 `resources/js/admin/components/customer-reply.js`），只给有这条线索编辑权限的人输出。模板下拉框的内容由服务器替换好占位符后放进页面，选一个就填好主题和正文（正文是自己写的时先确认）。「发送」当场发出，按钮在发送时变成「正在发送…」；所选模板里方括号的待填内容（例如 `[number]`）还原样留在主题或正文里时先确认；失败时卡片里显示红色的原因，主题和正文用 `old()` 留在框里。发信方式发不出邮件（`MailDiagnostics::mailer()['delivers']` 为 false）时，上方是黄色提示，不显示「发送」，换成「复制内容」（复制正文，浏览器不让复制时选中正文，提示按 ⌘C）、「用我的邮箱打开」（mailto 链接，整个链接超过 1800 个字符时截短正文并提示先复制完整正文）和「我已回复」（先确认，再提交同一个表单，`channel=external`）。能发信时「发送」下面有一个小链接「我已用其他方式回复（电话、WhatsApp 或其他邮箱）」，发送失败后或者在系统外回复了，也能照样记下（同样是 `channel=external`，时间线写「用其他方式回复了客户」）。以后其他「发给客户」的地方（形式发票）照这个做法。
- **后台开单的表单**：`admin/orders/form.blade.php` 也是 `edit-page`，但商品行、合计和订金由一个 Alpine 组件管（`resources/js/admin/components/order-form.js`，`<form x-data="adminOrderForm('order-form-state')">`）：初始内容是页面里 `<script type="application/json" id="order-form-state">` 的 JSON（`App\Services\Orders\OrderDraft`），行的输入框名字是 `items[序号][字段]`，服务器的行错误（`items.N.字段`）跟着 JSON 传进去，加行、删行后清掉。加行、删行、选商品、选客户不触发输入事件，组件在表单上发 `combobox-change`，离开页面提醒照样生效。侧栏的合计只是显示，保存时服务器重新算。
- **收款弹窗**：订单详情「收款记录」卡片的「登记收款」打开 `x-admin.modal`（`record-payment`），表单带 `x-confirm`，确认框写出填的金额、币种和到账日期，并提醒登记后不能修改或删除。金额默认填订金还差的部分（订金还没付清时）或全部待收，可以改；到账日期默认今天；流水号和备注可选。校验错误放在错误包 `recordPayment`，回到页面时弹窗自动打开并留着填过的内容。同一页还有「确认收款」弹窗，输入框的 `id` 要各自不同（`record-amount`、`record-reference` 等）。见下面「订单：分次收款和生产中」。
- **底部保存栏**：`<x-admin.form-actions submit="…" :cancel="…" :readonly="$readonly" />` 只留给店铺设置页和新建商品向导，放在 `<form>` 的最后，固定在窗口底部；默认插槽放额外的提交按钮，`submitName` / `submitValue` 给主按钮带参数。新增 / 编辑页不用它。一页有几个独立表单时（个人资料），每个面板右下角放自己的按钮。
- **删除**：编辑页在 `edit-page` 后面（表单外面，表单不能嵌套）放 `<x-admin.delete-form id="…" :action="…" title="…" message="…" />`，只给能删除的管理员输出，把 id 传给 `edit-page` 的 `delete-form`，页头和侧栏都会出现删除按钮；列表行用 `x-admin.delete-button`。不要在页面里手写 `@method('DELETE')`（规则 B）。
- **按钮**：一页只有一个主操作用 `adm-btn-primary`；取消订单、退款、删除这类不能撤销的操作用红色并先确认；其他用 `adm-btn-secondary`。深色横幅上用 `adm-btn-on-dark`。
- **空列表**：`x-admin.table` 的 `empty` + `emptyHint` + `emptyAction` 插槽（「添加第一个…」按钮，只给能新建的人看）。顾客产生的数据（订单、报价、询盘、评价）不放按钮，提示写清数据从哪里来。网址里有 page/sort/dir 以外的参数时，表格自动显示「没有符合条件的记录」和「清除筛选」。
- **文字**：提示写店主看得懂的话，写之前对照代码确认属实。网址别名叫「网址名称」，并给出前台网址的例子。服务器上的设置写成「需要技术人员在服务器配置文件（.env）里修改」，不要写 `APP_KEY`、`php artisan` 这类命令，也不要指向 `docs/` 里的文档（规则 C）。校验错误的中文在 `lang/zh_CN/validation.php`，字段名在各个 Request 的 `attributes()`。
- **开店清单**：仪表盘的「开店清单」来自 `App\Support\Admin\SetupChecklist`。新增一步就在 `steps()` 的表里加一行：`key`、`title`、`hint`、`allowed`（能打开目标页面才显示）、`done`（闭包，只对能看到的步骤执行）、`url`。标题和提示不要写其他模块的名字（「商品管理」「店铺设置」等），权限测试靠这些名字检查仪表盘有没有露出看不到的模块。
- **今日待办**：仪表盘的「今日待办」来自 `App\Support\Admin\TodayTodo`（内容见下面「销售流程」）。加一栏就在 `for()` 里按 `viewAny` 加一个 `column()`：查询（按范围 mine / all）、排序、每行的 `TodoItem`、「查看全部」的网址。栏目标题和提示同样不写其他模块的菜单名（「订单管理」「询盘管理」等），`DashboardTodoTest` 会检查。「我的 / 全部」照开店清单的做法：`<head>` 里的内联脚本在页面显示前按浏览器里记的范围给 `<html>` 加 `adm-todo-all`，卡片里用 `todo-all:` 变体切换两份列表，不用 `x-show`（`resources/js/admin/components/today-todo.js`）；`todo-all:` 的类名要在 Blade 里写全，Tailwind 才扫描得到。

## 权限

- 权限值是「模块.动作」，全部列在 `AdminPermission` 里。增删改查是 `view` / `create` / `update` / `delete`，其余是特殊操作：
  - 订单 `orders`：`create` 后台开单（新建订单、从报价单生成、修改还没收钱的后台订单）、`ship` 发货、`complete` 完成、`cancel` 取消、`refund` 退款、`confirm_payment` 确认收款（银行转账一次收齐）、`record_payment` 登记收款（订金、尾款）、`export` 导出 CSV（订单没有 `update` 和删除；修改后台订单用 `create`，见 `OrderPolicy::update`）
  - 顾客 `customers`：`password_reset` 发送重置密码邮件
  - 商品 `products`：`import` / `export` CSV
  - 商品评价 `reviews`：`moderate` 审核（通过、拒绝）
  - 文件管理器 `media`：`upload` 上传；`update` 是重命名、移动和文件夹
  - 管理员账号 `admins`：`reset_2fa` 重置别人的两步验证
  - 博客文章 `blog_posts`、博客分类 `blog_categories`：只有增删改查
  - 询盘管理 `contact_messages`：查看（含下载附件）、编辑（改状态、指派负责人、写跟进记录、回复客户）、删除、`export` 导出 CSV；询盘只由前台表单创建，没有新增
  - 报价单 `quotes`：查看、编辑（改状态、指派负责人、写跟进备注、回复客户）、删除、`export` 导出 CSV；报价单只由前台报价器生成，没有新增
  - 店铺设置 `settings`：只有查看和编辑。「设置 → 回复模板」也用这两项（`ReplyTemplatePolicy`：查看要 `settings.view`，新增、修改、删除都要 `settings.update`）；用模板回复客户只要询盘或报价单的编辑权限
  - 首页轮播图 `banners`、工程案例 `project_cases`：只有增删改查
- 有任何一项权限时自动带上同一模块的「查看」（`AdminPermission::normalize()`，保存角色时调用）。
- 角色存在 `admin_roles`，`permissions` 是 JSON 数组。`is_system` 的超级管理员角色固定拥有全部权限，策略禁止修改和删除。`RolePreset` 只用来写入预设角色和在测试里取角色。
- 策略继承 `PermissionPolicy`，只需实现 `module()`：`viewAny`/`view` → view，`create` → create，`update`（含列表开关）→ update，`delete`/`deleteAny`（含批量删除）→ delete。特殊操作写成策略里的方法，例如 `OrderPolicy::refund()`。
- 停用的账号没有任何权限。
- 员工账号编辑页「账号状态」卡片里的「接收新线索」「暂停接单（请假）」（`admins.receives_leads`、`leads_paused`）和其他字段一样，只有能编辑这个账号的人能改；个人资料页只能切换自己的「暂停接单」（`PUT profile/leads`）。

**防止越权**

- 分配角色：超级管理员可以分配任何角色；其他人不能分配超级管理员角色，也只能分配权限不超过自己的角色（`Admin::canAssignRole()`）。权限比自己大的账号只能查看，不能修改、删除或重置两步验证。
- 编辑角色：只能勾选自己拥有的权限（`Admin::canGrant()`）。角色里原有、自己没有的权限保持不变，权限表里显示为灰色。
- 不能修改自己的角色和启用状态，不能删除自己；至少保留一个启用的超级管理员；正在使用的角色不能删除。

**只读模式**

编辑页的 `edit()` 只检查 `view`。没有 `update` 权限时：

```blade
@php($readonly = $model->exists && ! auth('admin')->user()->can('update', $model))
@if ($readonly) <x-admin.readonly-notice /> @endif
<fieldset @disabled($readonly) class="min-w-0 space-y-6"> … </fieldset>
```

保存按钮用 `@unless ($readonly)` 隐藏，删除按钮用 `@can('delete', $model)`。富文本编辑器在禁用的 fieldset 里自动只读；`x-admin.studio` 传 `:readonly="$readonly"`，列表开关 `x-admin.toggle` 传 `:disabled="! $canUpdate"`。列表里用 `x-admin.edit-link :editable="$canUpdate"`（没有编辑权限时显示「查看」）。

**新增一个模块**

1. `AdminPermission` 加 case（至少 `view`），在 `MODULES` 里登记分组和名称；特殊操作在 `label()` 里加动作名。
2. 新建 `app/Policies/XxxPolicy.php` 继承 `PermissionPolicy`。
3. 控制器每个动作先 `authorize()`；FormRequest 的 `authorize()` 检查 create / update。
4. `routes/admin.php` 加路由，`Navigation` 加菜单项（`$can('viewAny', Xxx::class)`）。
5. 需要的话在 `RolePreset::permissions()` 里给预设角色加上（只影响新安装）。运营经理默认拥有除系统设置以外的全部权限；已有站点要写一个数据迁移把新权限加给 `manager` 角色，例如 `2027_01_08_000010_grant_led_permissions_to_manager_role.php`，并写对应的迁移测试。
6. `tests/Feature/Admin/RolesTest.php` 的 `pages()` 加页面。

权限表（`x-admin.permission-matrix`）和角色卡片会自动显示新模块。

## 销售流程

从线索到收完尾款的日常顺序。每一步的细节在后面各节。

1. **自动分配**：在「高级设置 → 管理员账号」给业务员打开「接收新线索」，请假时本人在个人资料里打开「暂停接单（请假）」。前台的新询盘和顾客第一次提交的报价单在这些人之间轮流分配（`LeadAssigner`，还要有询盘或报价单的编辑权限），分到的人收到邮件，时间线写「系统自动分配给 A」；没有人可分时留在「未分配」。询盘和报价单列表有「我的 / 全部 / 未分配」，打开了「接收新线索」的人默认看「我的」。见「独立页面和客户留言」「在线报价」。
2. **回复和模板**：详情页的「回复客户」卡片可以选「设置 → 回复模板」里的英文模板（占位符由服务器替换好），点「发送」当场发出，客户点回复时回到业务员的邮箱。发送成功后才记一条回复记录和首次回复时间，新询盘变「跟进中」、新报价询盘变「已联系」。发信服务器没配好时，用「复制内容」或「用我的邮箱打开」自己发，再点「我已回复」，记录和首次回复时间一样写上。能发信时，打电话、发 WhatsApp 或发送失败后用别的邮箱回复了，点「发送」下面的「我已用其他方式回复」记下来。
3. **客户往来记录**：详情页的「这位客户的全部记录（N 条）」打开客户详情页的「往来记录」卡片（客户没有账号、或者自己不能查看客户时，打开往来记录页），按账号或邮箱把询盘、报价单和订单合在一起。见「客户账号」。
4. **后台开单**：谈好价格后在报价单详情点「生成订单」，或在订单管理点「新建订单」（权限 `orders.create`）。单价、明细、运费和订金（默认 30%）都可以改；保存后订单是「待付订金」（没设订金时是「待付款」），只能银行转账，报价单变「已成交」。一分钱没收之前可以编辑。见「后台开单」。
5. **分次收款**：客户转账后，在订单详情「收款记录」卡片点「登记收款」（`orders.record_payment`）。累计到订金：变「生产中」，顾客收到订金到账邮件；累计到总额：变「已付款」，发订单确认邮件，这时才能发货。「确认收款」把待收的一次收齐，网站下单的转账订单一般用它。见「订单：分次收款和生产中」。
6. **形式发票（PI）**：订单详情「形式发票（PI）」卡片里「下载 PI」，或「发给客户」（附上 PDF，客户点回复时回到当前业务员）。见「形式发票（PI）」。
7. **今日待办**：业务员每天从仪表盘的「今日待办」开始，见下面。

**仪表盘「今日待办」**（`App\Support\Admin\TodayTodo`，视图 `admin/partials/today-todo.blade.php`）

- 在欢迎横幅下面、开店清单上面。四栏，每栏只给能查看这类记录（`viewAny`）的人看，一栏都看不了时整张卡片不显示。每栏有数量、最前面 5 条（`LIMIT`）和「查看全部」：
  - 待回复询盘：状态是「新询盘」并且还没有首次回复（`first_responded_at` 为空），提交最早的在前。「查看全部」打开询盘列表 `?assignee=mine|all&status=new&sort=created&dir=asc`。
  - 待回复报价：状态是「新询盘」（`submitted`，只生成、没提交询盘的不算）并且没有首次回复，按提交询盘的时间 `submitted_at` 排（不是生成时间）。「查看全部」打开报价单列表 `status=submitted&sort=submitted&dir=asc`。
  - 这两栏写「等了 N 分钟 / 小时 / 天」，超过 24 小时（`OVERDUE_AFTER`）标红；「全部」里写负责人或「未分配」。手动改成其他状态（跟进中、已联系、无效、已关闭）的不算待回复。
  - 待收款订单：待付款 + 银行转账 + 还有待收。网站下单的按付款截止排在前面（24 小时内到期黄色，已过期红色，和订单列表一样）；后台开的订单没有付款截止，排在后面，订金还没收齐时写「待收订金 X」，否则「待收 X」。「查看全部」打开订单列表的「待付款（转账）」标签。
  - 生产中待收尾款：生产中并且还有待收，订金到账（`deposit_paid_at`）最早的在前，写「待收尾款 X」和订金到账日期。「查看全部」打开「生产中」标签。
- 「我的 / 全部」：「我的」= 负责人是自己的询盘和报价单、自己在后台开的订单（`created_by_admin_id`）。网站下单的订单没有负责人，只在「全部」里；「我的」里有一行「另有 N 张网站下单的转账订单没有负责人」，点了切到「全部」。能查看询盘或报价单（可以被分配线索）或能后台开单的人才有这个切换，其他人（例如物流专员）只看「全部」。打开了「接收新线索」的人默认「我的」，其他人默认「全部」；选过的范围按管理员记在这个浏览器（localStorage `adm_todo_scope_{管理员 id}`）。两份列表都由服务器渲染好，切换不再请求服务器。订单列表没有按开单人的筛选，订单两栏「我的」的「查看全部」仍打开整个标签。
- 「近 30 天首次回复中位数」：卡片底部，询盘和报价单分开，跟着同一个切换（「我的」= 现在的负责人是自己）。取首次回复时间在最近 30 天（`MEDIAN_DAYS`）里的线索，询盘从提交（`created_at`）、报价单从提交询盘（`submitted_at`）算到 `first_responded_at`；`App\Support\Sales\ResponseTime::median()` 取中位数（偶数个取中间两个的平均），`format()` 写成「2 小时 30 分钟」，没有数据时「—」。只给能查看这类线索的人看。

## 独立页面和客户留言

- `Page` 的 `footer_group`（`service` 客户服务 / `company` 关于我们 / `legal` 政策条款，见 `Page::FOOTER_GROUPS`）决定页脚分栏，`show_in_header` 加到顶部导航，`template`（`default` / `contact`）为 `contact` 时页面下方显示留言表单（`storefront/partials/contact-form.blade.php`）。
- 前台页脚、顶部导航、政策链接都来自 `Page::menus()`：一次查询所有已发布页面，缓存在 `Page::MENU_CACHE_KEY`，页面保存或删除时清除。`Page::urlFor()` 和 `Page::policyLinks()` 也走这个缓存。商品页和结算页用 `<x-policy-links />` 显示配送说明、退货退款、支付方式。
- 预设页面在 `App\Support\PagePresets`（网址别名、中英文标题、分栏、模板），内容是 `database/seeders/pages/{slug}.html` 和 `{slug}.zh.html`。`PageSeeder` 创建已发布的页面；后台「一键生成」（`admin.pages.presets`，需要 `pages.create`）创建草稿。两者都只补缺少的，不覆盖已有页面。
- 联系表单：`POST /contact`（`contact.store`，每 IP 10 分钟 5 次）。`ContactRequest::looksAutomated()` 判断机器人：陷阱字段 `website` 有值，或加密时间戳 `_t` 无效、打开不到 3 秒就提交。机器人看到同样的成功提示，但不保存、不存附件、不发信。留言存 `contact_messages`，邮件 `ContactMessageReceived` 排队发到每个线索通知邮箱（`Notifications::leadRecipients()`，见下面「店铺设置标签」），回复地址是顾客邮箱；同时给顾客发英文确认邮件 `InquiryConfirmation`（提交内容摘要和店铺联系方式，回复地址是店铺联系邮箱，没填时是第一个订单通知邮箱），同一邮箱 24 小时内最多 `ContactController::CONFIRMATIONS_PER_DAY`（3）封，用 `RateLimiter` 按邮箱计数。
- 后台询盘管理：`Admin\ContactMessageController`（网址和路由名仍是 `contact-messages`）。`contact_messages.status` 是 `App\Enums\InquiryStatus`（new 新询盘 / following 跟进中 / quoted 已报价 / won 成交 / invalid 无效），菜单角标是新询盘数量（`awaitingReply()`）；`assigned_admin_id` 负责人，`last_activity_at` 最后跟进时间，`first_responded_at` 首次回复时间（见下面「回复客户」）。升级迁移 `2027_01_14_000000` 把未处理改为新询盘、已处理改为跟进中，并删除 `handled_at`（回滚时按状态恢复）。
- 跟进：`App\Services\Sales\FollowUp::apply(ContactMessage|Quote, …)` 询盘和报价单共用，改状态、负责人、写备注，每个变化记一条跟进记录（询盘 `inquiry_notes`，报价单 `quote_notes`，模型都继承 `FollowUpNote`；type = status / assign / note / auto_assign / reply，详情页时间线 `x-admin.follow-up-timeline`），指派给别人时排队发 `InquiryAssigned` / `QuoteAssigned` 给负责人（指派给自己不发）。操作人可以为空：系统分配写 `auto_assign`（时间线显示「系统自动分配给 A」，操作人显示「系统」），同样发邮件（标题「新询盘自动分配给你：…」/「新报价单自动分配给你：…」），但不更新 `last_activity_at`。可指派的人：启用的、能查看这类线索的管理员（`FollowUp::assignees(ContactMessage::class)` 要 `contact_messages.view`，报价单要 `quotes.view`）。
- 自动分配：`App\Services\Sales\LeadAssigner::assign(ContactMessage|Quote)` 在 `ContactController::store` 的事务里调用（机器人提交在这之前就返回，不分配也不占次序）。候选人 = 启用 + `admins.receives_leads`（接收新线索）+ 没有 `leads_paused`（暂停接单）+ 有 `contact_messages.update`（报价单是 `quotes.update`）；加锁后选 `last_lead_assigned_at` 最早的（从没分到过的最先，再按 id），把这个时间更新成现在（存到微秒，同一秒进来的几条也会轮下去），再用 `FollowUp` 写分配记录。没有候选人时询盘留在未分配。报价单在顾客第一次提交询盘时分配，见下面「在线报价」。
- 回复客户：详情页「回复客户」卡片（界面见上面「界面约定」）提交到 `Admin\CustomerReplyController`（`POST contact-messages/{id}/reply`、`POST quotes/{id}/reply`，命名限流器 `customer-reply`，每个管理员每分钟 20 次），要这条线索的编辑权限；还没提交询盘、没有邮箱的报价单没有回复框（接口 404）。邮件 `App\Mail\CustomerReply`（英文 markdown，**不排队**，在请求里 `Mail::send()`；构造时 `locale('en')`，因为后台请求的界面语言是中文，否则页脚和 `lang` 会变成中文）：收件人是顾客，发件人是 `mail.from.address`、名称是店铺名称，回复地址是当前管理员的邮箱和名字；正文按纯文本处理（空行分段、段内换行保留、不当 Markdown 解析），最后自动加签名（管理员名字、店铺名称、管理员邮箱、店铺电话、WhatsApp、网址）；构造参数 `$file` 留给以后附文件。发送前把主题和正文里的占位符再替换一次（`ReplyComposer::fill()`）。发送失败时 `report()`，页面显示 `MailDiagnostics::safeMessage()` 的原因，什么都不记；发信方式发不出邮件时「发送」也直接拒绝。成功（或 `channel=external` 的「我已回复」）后 `FollowUp::reply()` 在一个事务里：还是新线索时状态改成询盘「跟进中」/ 报价单「已联系」（记一条状态记录）；写一条 `reply` 记录（body = 正文，meta：subject、recipient、channel = email / external）；`first_responded_at` 为空时记成现在；更新 `last_activity_at`。时间线显示「Ada 回复了客户：主题」（external 是「Ada 用其他邮箱回复了客户：主题」），「邮件内容」展开收件人和正文。导出的「跟进次数」仍只数备注。
- 回复模板：「设置 → 回复模板」（`Admin\ReplyTemplateController`，表 `reply_templates`：名称、主题、正文、`is_active`、`sort`），新增 / 编辑页用 `edit-page`。迁移 `2027_01_18_000000` 内置 3 条英文模板（感谢询盘、发送报价、跟进催问）。占位符 `ReplyTemplate::PLACEHOLDERS`：`{customer_name}` 客户姓名、`{quote_number}` 报价单号（询盘没有，连同前面的空格去掉）、`{salesperson}` 当前管理员的名字、`{store_name}` 店铺名称，由 `App\Services\Sales\ReplyComposer` 在服务器上替换（值以句号结尾、占位符后面紧跟句号时只留一个，「Co., Ltd.」不会变成「Ltd..」）。模板里每次要按客户改的地方用方括号标出。回复框只列启用的模板，按排序。签名由邮件自动加，模板写到「Best regards,」。
- 列表：负责人标签「我的 / 全部 / 未分配」（询盘和报价单列表共用 `Admin\Concerns\ListsLeadsByAssignee`；`?assignee=mine|all|none`，也接受管理员 id，在「全部」下面的负责人下拉框里选）和状态标签排在一行。没带参数时，打开了「接收新线索」的人默认「我的」，其他人「全部」。状态标签的数量只算当前负责人范围，负责人标签的数量只算当前状态；搜索、来源、商品筛选和导出都在当前范围里。可按商品（`?product=ID`，商品编辑页侧栏「询盘」卡片链接到这里）筛选。批量改状态 `POST contact-messages/bulk-status`；批量指派 `POST contact-messages/bulk-assign`（`assignee` = 管理员 id 或 none，逐条走 `FollowUp`，写指派记录、发邮件）。
- 留言里的订单号只有在订单邮箱和留言邮箱一致、并且当前管理员能查看订单时才链接到订单页。

## 博客

- 模型 `BlogCategory`（一级分类）和 `BlogPost`；后台 `Admin\BlogPostController`、`Admin\BlogCategoryController`，前台 `Storefront\BlogController`（`/blog`、`/blog/category/{slug}`、`/blog/{slug}`）。
- 文章状态：草稿（`is_published = false`）、定时发布（`published_at` 在将来）、已发布。前台只用 `BlogPost::published()`，到时间自动出现，不需要定时任务。发布时没填时间，模型保存时填成当前时间。
- 浏览量：`App\Services\Blog\PostViewCounter`。同一 IP + User-Agent 24 小时内只计一次（`Cache::add`），爬虫、空 User-Agent 和已登录的后台管理员不计；用 `increment` 直接改库，不改 `updated_at`。
- 相关商品存在 `blog_post_product`（带 `sort_order`），最多 `BlogPost::MAX_PRODUCTS` 个，前台只显示上架的商品。
- 首页「最新文章」显示 3 篇；sitemap 包含 `/blog`、启用的分类和已发布的文章。

## 前台语言开关

- `.env` 的 `STOREFRONT_LOCALES`（`config('shop.storefront_locales')`）：`en` 只显示英文（默认，前台没有语言下拉框）；`en,zh_CN` 恢复中英文切换。
- 判断用 `App\Support\Locales`：`storefront()`、`isEnabled()`、`switchable()`、`chineseEnabled()`。`SetStorefrontLocale` 和 `LocaleController` 只接受已开启的语言。
- `*_zh` 字段和 `HasLocalizedFields::localized()` 保留。中文没开启时，后台表单的中文输入框隐藏但仍然提交，已保存的中文内容不会被清空：网格里的字段包在 `<x-admin.zh>` 里；新增 / 编辑页的长内容用 `x-admin.form-section langs` + `x-admin.lang-pane`，没开中文时不显示「English | 中文」切换、中文一栏隐藏（见上面「界面约定」）。新表单照这两种写法做。
- 测试默认只有英文；需要中文时调用 `$this->enableChineseStorefront()`。

## LED 参数、库存状态、阶梯价

- `product_specs`（`ProductSpec`，与商品一对一）：点间距、灯珠、封装（SMD/GOB/COB）、室内外、模组和箱体尺寸（毫米）、箱体重量、功耗（W/㎡）、亮度、刷新率、防护等级、维护方式，`extra` 是附加参数 `[{label, value}]`，`note` 是参数备注。`ProductSpec::rules()` / `attributesFrom()` 供商品表单、批量设置和 CSV 共用。`rows()` 按 PDF 报价单的顺序输出前台参数表（含自动计算的模组/箱体分辨率、每箱模组数）。点间距和箱体宽高都有值（`isCabinet()`）的商品才出现在在线报价器里。
- `products.stock_status`（`StockStatus`）：`made_to_order` 不检查也不扣库存（`Product::tracksStock()`），下单时 `order_items.stock_reserved = false`，取消订单不回补。每行最多购买数量是 `config('shop.max_line_quantity')`（`SHOP_MAX_LINE_QUANTITY`，默认 9999）。
- `product_price_tiers`：`Product::unitPriceFor($qty, $variant)`；规格有单独价格时不用阶梯价，限时折扣在阶梯价上再打折。购物车、结算、订单快照都通过 `CartItem::unitPrice()` 走这里；`CheckoutService::lockedItems()` 预加载 `priceTiers`。
- 分类页和搜索页的参数筛选：`Storefront\Concerns\FiltersProducts`（`?pitch[]=2.6&encapsulation[]=GOB&environment[]=indoor`），可选值取当前列表里实际存在的值；canonical 不带筛选参数。
- 商品列表勾选后「批量设置」：`ProductController::bulkUpdate()`，只改勾选的项目（库存状态、交期、上下架、点间距、箱体宽高、封装、环境、阶梯价），错误包 `bulk`。
- `LedCatalogSeeder` 建 LED 分类树，`DemoLedSeeder` 建参考 PDF 里的 P4.81 箱体、两款箱体、配件、配套清单和报价条款示例，并调用 `DemoLedContentSeeder`（轮播图、工程案例和生成的占位图片）。

## 参数模板

- 表：`spec_templates`（`key` 是预设模板的固定标识：`led_cabinet`、`module_accessory`、`other`，迁移 `2027_01_13_000000` 创建）、`spec_template_fields`（分组、英文名 `label`、中文名 `label_zh`、`type` = text / number / select、单位、下拉选项 `options`、填写提示、`show_in_compare`、`is_filterable`）、`product_spec_values`（商品 + 参数唯一，按 `(参数, 值)` 建索引供筛选）。`categories.spec_template_id` 和 `products.spec_template_id` 都是 nullOnDelete。
- 模板的两个开关决定商品编辑页显示哪些区块：`uses_led_specs`（`product_specs` 的 16 个固定字段，报价器、点间距筛选、PDF 用）、`uses_quote_components`（报价配套）。没有模板的商品（`Product::usesLedSpecs()` / `usesQuoteComponents()` 都为真）和以前一样显示全部区块。附加参数 `extra` 和参数备注 `note` 所有商品都有。
- 分类选模板，子分类没选时沿用上级（`Category::effectiveTemplate()`，分类树里显示「沿用」）。`LedCatalogSeeder` 和迁移 `2027_01_13_000001` 按 slug 给 LED 顶级分类绑定预设模板；迁移还把已有的箱体商品（点间距和箱体宽高都有）设为「LED 箱体」。
- 清除数据统一走 `App\Services\Catalog\ProductTemplateSwitcher`：`switch()` 换单个商品的模板，`clean()` 按模板当前的状态清理一批商品（模板不用 LED 核心参数时清空固定字段、都空了删除参数行；不用报价配套时删除配套清单；删除不属于模板、或在参数现在的类型和选项下无效的值），`impact()` 先算出会清除多少给界面确认，`describe()` 生成说明文字。用在：商品编辑页「更换模板」（`PATCH products/{id}/template`）、批量设置、CSV 导入、保存模板（`SpecTemplateRequest` 发现会清除数据时要求勾选 `confirm_clear`）。
- 商品表单按区块提交（`ProductRequest::SECTIONS`，表单里 `_sections[]`，不带时等于全部区块）：只校验、只保存提交了的区块，模板隐藏的区块（报价配套）和向导里其他步骤的数据保持不变。区块对应的字段见 `ProductRequest::COLUMNS`；分类、规格、阶梯价、报价配套、参数在 `ProductController::saveSections()` 里按区块同步。表单区块的 Blade 在 `resources/views/admin/products/sections/*`，完整编辑页和分步向导共用。
- 模板参数的值：`params[参数 id]`，按参数类型校验（`SpecTemplateField::rules()`），空值删除记录。前台参数表用 `Product::specRows($context)`：固定参数 → 模板参数（按模板顺序，数字加单位）→ 附加参数；`compare` 只取「在对比页显示」的模板参数，`pdf`（报价单快照）用英文名。列表页要预加载 `spec`、`specTemplate.fields`、`specValues`。
- 筛选：「在分类页筛选」的下拉参数出现在分类页、`/products` 和搜索页的筛选栏（`?attr[参数 id][]=值`，同一参数内「或」、不同参数「且」；只接受可筛选参数和它的选项，可选值取当前列表里商品实际填过的值）。
- 权限和分类共用（`SpecTemplatePolicy` 的模块是 `categories`，权限表里显示「分类与参数模板」）。

## 新建商品向导、复制商品

- 「添加新商品」（`admin.products.create`）是分步向导 `Admin\ProductSetupController`，步骤定义在 `App\Support\Admin\ProductSetup::STEPS`（步骤号 => 名称、说明、保存的区块）；模板不用报价配套时跳过第 5 步。`ProductSetupRequest` 继承 `ProductRequest`，区块由路由里的步骤决定（不看表单的 `_sections`），第一步必须选模板，最后一步的「上架 / 暂不上架」按钮提交 `publish=1/0`，上架时价格要大于 0。
- 第一步 `POST products/setup` 创建未上架商品（价格 0），之后 `GET/PUT products/{id}/setup/{step}`。`products.setup_step` 是还没完成的下一步（只增不减），null 表示完成；到过的步骤才能打开（`ProductSetup::reachable()`）。表单按钮的 `_go`：`prev` 上一步、`edit` 完整编辑页、数字 = 那一步，默认下一步；每个按钮都先保存当前步骤。第一步换模板走 `ProductTemplateSwitcher`，前端确认会清除的数据（`resources/js/admin/components/product-setup.js`）。
- 只有新增权限、没有编辑权限的管理员创建后回到商品列表；在完整编辑页保存（带 `status` 区块）后 `setup_step` 清空。商品列表对未完成的商品显示「未完成 · 第 N 步」和「继续填写」。
- 保存逻辑在 `App\Services\Catalog\ProductFormSaver`（完整编辑页和向导共用），表单区块需要的数据在 `App\Support\Admin\ProductFormData::for()`。
- 复制：`POST products/{id}/duplicate`（要原商品的查看权限和新增权限），`App\Services\Catalog\ProductDuplicator` 复制字段、分类、模板、LED 参数、模板参数值、阶梯价、规格（规格 SKU 清空）和报价配套（保留关联的配件商品）；名称加「(Copy)」/「（副本）」，slug 重新生成，SKU 用 `Product::copySku()` 生成「原 SKU-COPY」（已存在时 -COPY-2…，超长时截短原 SKU；原商品没有 SKU 时留空），未上架、不精选、没有评分。
- SKU：`ProductRequest` 的 basic 区块里必填（数据库列仍可为空，兼容以前没填的商品），先去掉首尾空格，格式 `Product::SKU_PATTERN`（字母、数字和 `- _ . /`，最长 `SKU_MAX` 64），唯一性用 `Product::skuTaken()` 按 `lower(sku)` 比较（不区分大小写）。规格 SKU 可选，填了也按同样的格式。CSV 导入商品和规格的 `sku` 列同样检查格式。没 SKU 的商品：`Product::missingSku()` / `scopeMissingSku()`，编辑页顶部提示，列表的「缺少 SKU」标签页（只在有这样的商品时显示）。
- 商品列表：SKU 显示在商品名称下面的第二行，第三行是分类、参数模板和品牌；表头「商品 / SKU」两个都能排序（`sort=sku`，搜索词在 SKU 里出现时用 `<mark>` 高亮），复制按钮用 Alpine 魔法属性 `$copy(文本, 提示)`（`resources/js/admin/components/copy.js`，Clipboard API 失败时用 `execCommand` 兜底）；`x-admin.table` 的 `compact` 缩小单元格左右留白，让各列在 1440 宽的屏幕上不用横向滚动。

## 分类树

- 后台分类列表 `Admin\CategoryController::index()` 不分页，用 `App\Support\Admin\CategoryTree::flatten()` 把全部分类按前台顺序（`sort_order`、`name`）展开成带 `depth` 的扁平列表，交给 Alpine 组件 `adminCategoryTree`（`resources/js/admin/components/category-tree.js`）。拖动、按钮移动的树操作在 `resources/js/admin/lib/tree.js`（扁平列表 + depth，按子树移动；和导航菜单编辑器同样的放置规则，但不限层级），可以给别的树形列表复用。
- 保存 `PUT categories/tree`（`CategoryTreeRequest`）：按显示顺序提交 `items[序号][id]`、`items[序号][depth]`，必须正好包含全部分类（否则提示刷新，防止覆盖别人刚添加的分类），首项是顶级、层级不能跳。控制器按 depth 还原上级，`sort_order` 是在同级里的位置（0 起），只更新有变化的行，**不删除重建**（分类 id 被商品、菜单和统计引用）；批量 update 不触发模型事件，最后手动 `MainMenu::flush()`。
- 显示开关在列表里直接 PATCH `categories/{id}/toggle`；单个删除用隐藏表单，删除后子分类变成顶级（外键 nullOnDelete）。
- `CategoryTree::options()` 生成缩进的分类下拉选项（分类表单的上级分类用，排除自己和子孙）。新增分类支持 `?parent=ID` 预选上级；`_continue=1`（「保存并继续添加」）保存后回到新增页。排序留空时，新分类和换了上级的分类排在同级最后（`CategoryRequest::sortOrder()`）。

## 在线报价

- 配套清单 `quote_components`（`QuoteComponent`）挂在箱体商品上。数量规则 `QuantityRule`：`per_cabinets`（ceil(箱体数 / N)）、`per_screen`（固定 N）、`per_pixels`（ceil(总像素 / N)，用于网线）、`optional`（不计数量）。计价 `PriceMode`：`included`（含在箱体价格里，报价单显示 0.00）、`charged`（按关联配件商品的价格和阶梯价收费，可整单加入购物车）、`optional`。关联配件在表单里填 SKU。
- 计算：`App\Services\Quote\QuoteCalculator` 返回 `ScreenQuote`（summary + items + total，单位毫米和分）。列数 = round(屏宽 / 箱宽)，店铺设置 `quote_rounding = up` 时向上取整，最少 1、最多 `MAX_SIDE_CABINETS`。分辨率 = 列数 × round(箱宽 / 点间距)。关联配件下架时该行改为「Price on request」。
- 前台：`/quote` 计算器（Alpine `quoteCalculator` 调 `POST /quote/calculate`，返回服务端渲染的结果表 `storefront/quote/partials/result.blade.php`），「Generate quotation」`POST /quote` 保存 `quotes`（summary/items 是快照，含参数表和图片路径），跳转到 `/quotes/{token}`。报价单页可下载 PDF、整单加入购物车（按当天价格）、提交询盘（`QuoteInquiryRequest`，防垃圾规则同联系表单，邮件 `QuoteInquiryReceived` 发到每个线索通知邮箱）。会员中心 Quotations 列出自己的报价单。
- PDF：`App\Services\Quote\QuotePdf`（barryvdh/laravel-dompdf，DejaVu Serif Condensed，不加载远程资源），视图 `pdf/quote.blade.php`。页码和 45° 水印由 `App\Services\Pdf\PdfDecorations` 在 `page_script` 里画（形式发票也用它）。Logo、标语、价格条款、付款条款、交期、质保、银行信息（每行「名称: 内容」）来自店铺设置「在线报价单」。
- 后台：`Admin\QuoteController`（列表、搜索、详情、跟进、PDF、CSV 导出、删除），菜单角标是「新询盘」数量。详情页有「生成订单」（要 `orders.create`，打开 `orders/create?quote=ID`，见下面「后台开单」）；已经生成过、没有取消的订单时，按钮换成「订单 #N」，右侧「订单」卡片列出这张报价单生成的所有订单。
- 跟进：`quotes.assigned_admin_id` 负责人、`last_activity_at` 最后跟进时间、`first_responded_at` 首次回复时间（第一次「回复客户」发出或点「我已回复」时写入；询盘的同名列由迁移 `2027_01_18_000001` 加上），跟进记录在 `quote_notes`（删除报价单时一起删除，批量删除靠外键级联）。详情页右侧「状态和负责人」（状态只能选 `QuoteStatus::adminChoices()`，没有「已生成」；还没提交询盘的报价单状态留空表示不改）和「跟进记录」（只能追加备注，样式同询盘）都走 `FollowUp`；两者之间是「回复客户」卡片（见上面询盘的「回复客户」）。`quotes.admin_note`（旧的内部备注）由迁移 `2027_01_17_000000` 复制成一条跟进记录（`meta.legacy`，时间线操作人显示「旧内部备注」，时间是报价单当时的更新时间），列保留但不再写入；有旧备注或状态是已联系 / 已成交 / 已关闭的报价单，迁移时最后跟进时间取当时的更新时间。
- 自动分配：`Storefront\QuoteController::inquiry` 在顾客第一次提交（`submitted_at` 为空）、报价单还没有负责人时，在同一个事务里改状态并调用 `LeadAssigner::assign($quote)`（候选人要有 `quotes.update`）；再次提交不重新分配，也不占次序；机器人提交不保存也不分配。
- 列表：负责人标签「我的 / 全部 / 未分配」、负责人列和「批量指派」（`POST quotes/bulk-assign`），规则同询盘列表。导出跟着当前范围，多了负责人、跟进次数（备注条数）、最后跟进时间，「最新备注」是最近一条跟进备注。

## 询盘、客服、轮播图、工程案例、SEO

- `contact_messages.source`：`contact` 联系页、`product` 商品页询盘（带 `product_id`，错误包 `inquiry`）、`widget` 悬浮客服的邮件表单（错误包 `widget`）。都提交到 `contact.store`，`ContactRequest::source()` / `anchor()` 决定回跳位置。后台可按来源筛选、导出 CSV（`contact_messages.export`，含状态、负责人、跟进次数和需求字段）。
- 商品页有两个询盘表单，共用 `storefront/partials/product-inquiry-form.blade.php`：页面底部（`_form=inline`）和价格下方「Inquiry Now」按钮打开的弹窗（`product-inquiry-modal.blade.php`，`_form=modal`，Esc / 点外面关闭）。两个表单共用错误包 `inquiry`，按 `old('_form')` 和 flash `inquiry_form` 只在提交的那个表单里显示错误、填过的内容和成功提示，弹窗提交后回到页面自动重新打开。只有 `source=product` 接受需求字段（`quantity`、`screen_size`、`application` 必须是 `ContactMessage::APPLICATIONS` 之一、`expected_lead_time`）和附件，其他来源用 `exclude_unless` 忽略。
- 询盘附件：最多 3 个，PDF / JPG / PNG，每个 5 MB（`File::types()` 按文件内容判断），存在私有磁盘 `local` 的 `inquiries/{询盘 id}/随机名`，表 `inquiry_attachments`。后台详情页列出，`GET contact-messages/{id}/attachments/{attachment}` 授权后下载；删除询盘（包括批量删除，逐条删除触发模型事件）时删除文件。请求超过 PHP 的 `post_max_size` 时（`PostTooLargeException`，`bootstrap/app.php`）带 `?inquiry_error=too_large` 回到商品页显示英文提示；前端选文件时先检查数量、大小和类型。服务器配置见 docs/DEPLOYMENT.md。
- 悬浮客服：`components/service-widget.blade.php` + `resources/js/storefront/service-widget.js`，配置读 `App\Support\CustomerService`。只接受号码和账号 ID，不接受嵌入代码。Tawk.to / Crisp 脚本在访客第一次点「Live chat」时才加载，并隐藏服务商自带的气泡。
- 轮播图：`Banner`（`showing()` 只取启用且在时间段内的），首页 `storefront/partials/banner-carousel.blade.php`，没有轮播图时显示默认横幅。链接只接受站内路径或 http(s) 网址。
- 工程案例：`ProjectCase`（图集 `images` + `image_alts`，相关商品 `project_case_product`），前台 `/projects`（按应用场景筛选）、`/projects/{slug}`，首页显示「首页推荐」的 3 个，sitemap 包含案例。
- SEO：商品、分类、页面、博客文章、工程案例都有 `meta_title` / `meta_keywords` / `meta_description`（及 `_zh`）；首页 TDK 在店铺设置。布局 `x-layouts.storefront` 的 `keywords` 输出 `<meta name="keywords">`，`fullTitle` 时标题不加店名后缀。商品图片 Alt 存在 `products.image_alts`（与 `images` 按位置对应），图片选择器传 `alt-name` 时显示 Alt 输入框，前台 `Product::imageAlt()` 没填时用商品名。面包屑组件同时输出 BreadcrumbList 结构化数据，首页输出 Organization。

## 店铺设置标签、前台布局、导航菜单

- 店铺设置的所有标签是同一个表单（`StoreSettingsRequest::TABS` / `TAB_FIELDS`），只保存提交了的字段。隐藏字段 `_tab` 决定保存后回到的标签（`?tab=`），校验出错时自动打开出错字段所在的标签。复选框组（`display_currencies[]`、`home_sections[]`）带一个空值哨兵，全部取消也能保存。开关存 `'1'` / `'0'`，标题分隔符存键名（`SiteLayout::SEPARATORS`）。
- 前台读取这些设置统一走 `App\Support\SiteLayout`（Logo、Favicon、标题、noindex、验证码、页脚、首页横幅和卖点、首页栏目、产品中心首屏）。`home_features` 存 JSON；从没保存过时显示内置的四张卡片（可翻译）。「禁止搜索引擎收录」打开时所有页面加 noindex，`robots.txt` 变成 `Disallow: /`。
- 邮件通知：「线索通知邮箱」`lead_notification_emails`（新询盘、报价询盘）和「订单通知邮箱」`order_notification_email`（新转账订单、已付款订单、付款提醒、自动取消）都是文本框，逗号、分号或换行隔开（`App\Rules\EmailList`：最多 10 个，逐个检查格式，错误提示写出第一个不对的邮箱），保存时整理成每行一个、去掉重复。以前只填了一个邮箱的站点照常使用。收件人统一从 `App\Support\Notifications` 取：`leadRecipients()` = 线索通知邮箱 → 没填时联系邮箱 → 再没有时订单通知邮箱；`orderRecipients()` = 订单通知邮箱（设置有值时在启动时覆盖 `.env` 的 `SHOP_ORDER_NOTIFICATION_EMAIL`，见 `StoreSettings::applyToConfig()`）；`customerReplyTo()` = 联系邮箱 → 第一个订单通知邮箱（顾客邮件的回复地址）。每个邮箱单独排队一封邮件，新增发给店里的通知也照这样写。
- 邮件与安全：`App\Support\Admin\MailDiagnostics` 只读显示 `.env` 的发信配置（不输出密码），测试邮件 `POST store-settings/test-mail`（每分钟 5 次）同步发送 `App\Mail\TestMail`，失败原因用 `MailDiagnostics::safeMessage()` 去掉密码后显示。
- 定时任务和邮件队列：`routes/console.php` 每分钟写心跳 `Cache::forever('cron:last-run', …)`（`MailDiagnostics::HEARTBEAT_KEY`，不走 `StoreSettings`）。`MailDiagnostics::queueHealth()` 返回心跳多少分钟没更新（null = 从没运行）、`jobs` 表里等了 10 分钟以上的任务数（队列不是 database 时为 null）、最近 24 小时 `failed_jobs` 的数量、`ok` 和给管理员看的中文 `problems`；`queueChecks()` 把这三项排成「邮件与安全」标签里的「定时任务和邮件队列」分组。队列是 sync 时邮件当场发出，心跳不影响 `ok`（分组里仍显示心跳，因为自动取消和付款提醒要靠定时任务）。不 `ok` 时，有 `settings.view` 的管理员在每个后台页面顶部看到黄色提示（`layouts/admin.blade.php`，`data-queue-health`），链接到这个分组。测试默认 sync 队列、心跳为空，所以不出现提示；要测提示时设 `queue.default = database`。
- 产品中心 `/products`（`products.index`，`ProductCatalogController`）：全部在售商品，复用分类页的 LED 参数筛选和排序，已加入 sitemap。
- 导航菜单：表 `menu_items`（`parent_id` 自关联，`type` = route / category / page / product / project / link / group，`target_id` 不加外键）。`App\Support\MainMenu::tree()` 生成菜单并按语言缓存（`storefront.main-menu.{locale}`），菜单项、分类、页面、商品、案例保存或删除时 `MainMenu::flush()`。目标被删除、停用、下架时自动隐藏，`tree(includeHidden: true)` 给后台预览并带隐藏原因。`group` 类型展开成多个同级项：`categories` 全部顶级分类（含子分类）、`header_pages` 勾选了顶部导航的页面。最多三级（`MenuItem::MAX_DEPTH`），表为空时使用 `MainMenu::defaultRows()`。
- 分类大菜单：`menu_items.dropdown`（`list` 普通下拉 / `mega` 分类大菜单，只对一级菜单生效，节点里非一级一律为 `list`）。内置页面 Products 的 `auto_children` 表示自动显示全部商品分类：二级是启用的顶级分类，三级是它们的子分类，排在手动添加的子项后面。默认菜单是 Products（自动分类 + 大菜单）、Projects、Get a Quote、Blog、顶部导航页面；迁移 `2027_01_10_000000` 把旧的一级「全部顶级分类」自动组转换成这种形式（菜单改过时只加列）。前台面板 `storefront/partials/mega-menu.blade.php` + `resources/js/storefront/mega-menu.js`（悬停或聚焦左侧项切换右侧子分类，服务端渲染，没有 JS 时显示第一项或当前分类）。手机端仍是 `#mobile-menu` 折叠菜单。
- 菜单编辑器：`Admin\MenuController` + `resources/js/admin/components/menu-editor.js`（视图 `admin/menu/edit.blade.php`、`partials/drawer.blade.php` 侧边编辑面板、`partials/add-dialog.blade.php` 分步添加弹窗）。内部是扁平列表 + depth，界面画成树：拖动（行的上 30% 放前面、下 30% 放后面、中间变成子菜单；超过三级、拖进自己下面、放进自动组时不显示放置提示）、「⋯」菜单里的上移/下移/改层级/移到…、右侧实时预览（用未保存的状态和 `options.categoryTree` 展开自动分类）、与上次保存的快照比较得出「有未保存的修改」、撤销修改和离开页面提醒。服务器校验错误按 `items.N.字段` 挂到对应行，`old('items')` 回填未保存的列表。提交按显示顺序的扁平列表（每项带 `depth` 0–2），`MenuRequest` 检查层级（不能跳级、自动组不能有子项）、目标是否存在、网址只能是站内路径或 http(s)，控制器在事务里整体替换并按层级还原 `parent_id`。权限 `menus.view` / `menus.update`（`MenuItemPolicy`），迁移 `2027_01_09_000001` 给已有站点的运营经理补上。

## 支付方式设置

- 表 `payment_methods`（`code` 主键：stripe / paypal / bank_transfer / fake；`is_enabled`、`mode`、`credentials`、`options`、`updated_by`），模型 `PaymentMethod`，`credentials` 是 `encrypted:array`（APP_KEY）。
- `App\Payments\PaymentSettings`（单例）在 `AppServiceProvider::boot()` 里 `apply()`：后台保存的密钥和 PayPal 模式写进 `config('payments.*')`，网关照旧读 config；清除后回到启动时记下的 `.env` 值。只缓存数据库原始行（密文，缓存键 `payment-methods`），解密失败（换了 APP_KEY）按未填写处理并在后台提示。没有记录时：Stripe/PayPal 按 `.env`（填了密钥就显示），测试支付按 `PAYMENT_FAKE_ENABLED`，银行转账关闭。
- 网关接口 `PaymentGateway` 多了 `description()` 和 `isConfigured()`；`isAvailable() = isConfigured() && PaymentSettings::isEnabled()`。`PaymentGatewayManager::available()` 决定结账页和订单付款页，`all()` 给后台。Stripe 返回页和 Webhook 直接注入网关类，关掉开关不影响已发起的付款。
- 后台 `Admin\PaymentMethodController` + `PaymentMethodRequest`：字段在 `{code}[...]` 下（同页多个表单互不干扰），密钥留空不修改，`{code}[clear][]` 清除，改密钥要 `current_password:admin`；这些字段在 `bootstrap/app.php` 的 `dontFlash` 里，校验失败也不进会话。权限 `payments.view` / `payments.update`（`PaymentMethodPolicy`），运营经理没有。
- `App\Payments\PaymentTester`：测试连接（Stripe `GET /v1/account`；PayPal 不走缓存重新申请令牌，`PayPalGateway::requestAccessToken()` 会把错误包成 `PaymentException`）；测试付款（Stripe `createTestSession()`，`metadata.admin_test=1`；PayPal `createTestOrder()` + `captureOrder()`，`custom_id=admin-test`），只在 sk_test_/rk_test_ 或沙箱模式下可用。引用号存在会话里，返回时核对；不写 orders、payments。结果放在闪存 `payment_test.{code}`，错误信息用 `safeMessage()` 去掉密钥。
- Stripe Webhook 签名有效时记录 `Cache::forever(PaymentSettings::STRIPE_WEBHOOK_KEY)`，后台显示「最近收到」；`metadata.admin_test` 的事件直接返回 OK。
- 银行转账 `BankTransferGateway`：银行信息 = `StoreSettings::bankInfo()`（店铺设置 → 报价单）；`start()` 把 `expires_at` 设为 N 天后（`options.days`，1–60），发 `BankTransferInstructions`（顾客，英文）和 `BankTransferOrderAlert`（每个订单通知邮箱，中文），一小时内重复选择不重发，返回订单页。订单页 `orders/show` 显示银行信息块，仍可改用在线支付。`orders:expire-unpaid`（每 5 分钟）先发付款提醒：待付款的转账订单离 `expires_at` 不到「到期前多少小时提醒」（`options.remind_hours`，默认 24，必须小于付款期限）、`payment_reminder_sent_at` 为空时，给顾客发 `BankTransferReminder`（英文：金额、银行信息、截止时间、订单链接，回复地址是联系邮箱）、给每个订单通知邮箱发 `BankTransferReminderAlert`，并记下 `payment_reminder_sent_at`（每个截止时间只发一次；`StartsPayments` 和 `BankTransferGateway::start()` 重设截止时间时清空）。然后取消过期的待付款订单（所有支付方式）并释放库存，给顾客发 `OrderPaymentExpired`（英文）、给每个订单通知邮箱发 `OrderExpiredAlert`；加锁后再确认订单仍是过期的待付款，`expireUnpaid()` 返回实际取消的数量。后台订单列表有「待付款（转账）」标签，全部 / 待付款 / 待付款（转账）标签有「付款截止」列（24 小时内到期黄色，已过期红色）。
- 确认收款：`Order::awaitsManualPayment()`（待付款或生产中 + 还有待收 + bank_transfer），`OrderService::confirmManualPayment()` 用全部待收金额调用 `recordManualPayment()`（见下一节），权限 `orders.confirm_payment`（`OrderPolicy::confirmPayment`），路由 `admin.orders.confirm-payment`。网站结账的转账订单一笔收齐，和以前一样变成已付款。

## 订单：分次收款和生产中

- 列（迁移 `2027_01_19_000000`）：`orders.source`（`checkout` 网站下单 / `admin` 后台开单，`Order::SOURCE_*`）、`quote_id`、`created_by_admin_id`、`deposit_amount`（订金，分；空表示不收订金）、`amount_paid`（已收，分）、`deposit_paid_at`（订金付清的时间）、`payment_terms`；`payments.kind`（`full` 全款 / `deposit` 订金 / `balance` 尾款 / `partial` 没设订金时的部分付款 / `unapplied` 未计入、需退款）、`admin_id`（登记的管理员）、`note`、`received_at`（到账时间）。`paid_at` 仍表示「已全部付清」：营业额、客户消费、已付款订单数、导出的付款时间、前台感谢页都只看它，生产中的订单不算营业额。迁移把已付清订单的 `amount_paid` 回填成总额，已有成功付款的 `received_at` 取 `updated_at`；回滚时生产中的订单和状态记录改回待付款。
- 状态 `OrderStatus::InProduction`（生产中，颜色 info）：待付款 → 生产中 / 已付款 / 已取消；生产中 → 已付款 / 已取消；只有已付款能发货。订单列表有「生产中」标签，收了一部分的订单在金额下面显示「已收」。
- `OrderService::recordManualPayment(订单, 金额（分）, 到账日期, 流水号, 备注, 管理员)`：在事务里锁住订单，只接受待付款和生产中、金额大于 0 且不超过待收；写一条 `bank_transfer` 付款记录，累加 `amount_paid`，支付方式改成银行转账，清空付款截止和提醒记录（收到过钱的订单不会被 `orders:expire-unpaid` 取消，也不再发到期提醒）。累计第一次达到订金、还没付清：记 `deposit_paid_at`，状态改生产中，给顾客发 `DepositReceived`（英文：已收、尾款、银行信息）。累计达到总额：记 `paid_at`，状态改已付款，发和网上付款一样的 `OrderConfirmation` 和每个订单通知邮箱的 `NewOrderAlert`（`sendPaidMails()`，`markPaid()` 也用它）。没达到订金、或者没设订金的部分付款只记录，状态不变。每笔都写一条英文状态记录（Deposit received / Balance received / Payment received / Paid in full，带金额、到账日期、流水号、还差多少和备注）。到账日期按服务器时间（UTC），最晚能选明天。
- 「登记收款」：权限 `orders.record_payment`（`OrderPolicy::recordPayment`，迁移 `2027_01_19_000001` 补给运营经理），`POST orders/{id}/payments`（`admin.orders.record-payment`）。订单详情的「收款记录」卡片显示订金和比例、尾款（没设订金时是订单总额）、已收、待收，以及每一笔的到账日期、类型、金额、付款方式、流水号、经办人、备注；弹窗见上面「界面约定」。
- 取消：待付款和生产中都能取消；收过钱的订单（网上付款的已付款订单除外，它们照旧提示去支付平台退款）在取消弹窗和状态记录里提醒退还已收的金额。
- 网上付款保护：`Order::acceptsOnlinePayment()` = 网站下单、一分钱没收、还在付款期限内。后台开的订单和收过钱的订单（`collectsByBankTransfer()`）在顾客订单页只显示银行信息、这次要付的金额（先订金，后尾款）、订单总额、已收和待收；`orders.pay`、`StartsPayments`、测试支付和 PayPal 返回页都在服务器上拒绝（PayPal 不扣款）。Stripe 的钱在顾客付完时已经扣了：这种订单收到网上付款时（`markPaid()`），付款记成 `unapplied`，不算进已收，状态不变，不记 `paid_at`，写一条「Refund it in Stripe」的状态记录，并给每个订单通知邮箱发 `LatePaymentAlert`（中文）。已取消订单收到迟到付款照旧：记 `paid_at` 和已收，提醒退款，不发邮件。

## 后台开单

- 订单管理页头「新建订单」、报价单详情「生成订单」，权限 `orders.create`（「后台开单」，迁移 `2027_01_20_000001` 补给运营经理）。路由 `orders/create`（`?quote=ID` 从报价单生成，要能查看报价单）、`POST orders`、`orders/{id}/edit`、`PUT orders/{id}`（`Admin\OrderFormController` + `OrderRequest`），商品和客户搜索 `orders/lookup/products`、`orders/lookup/customers`（JSON，同样要 `orders.create`）。
- 表单四块：客户（搜已有客户，或填邮箱和姓名；`OrderFactory` 按邮箱（不分大小写）找客户账号，找到就关联、不改他的资料，找不到就新建一个账号，随机密码、不发邮件，顾客用「忘记密码」设置密码后在「我的订单」里看到订单）；收货地址（`CheckoutService::ADDRESS_FIELDS`，只有收货人名字和国家/地区必填）；商品明细（搜商品带出名称、SKU、单价；有规格的商品要选规格；自定义行不关联商品；每行可以写一句顾客能看到的英文备注，存在 `order_items.note`，迁移 `2027_01_20_000000`）；运费和费用（运输方式名称、运费、折扣、税费，手填）；付款条款（订金比例默认 30%，算出订金金额，可以改比例或金额；条款文字默认是店铺设置「报价单」的付款条款，存在 `orders.payment_terms`）。侧栏是合计、订金、尾款和「发送订单邮件给客户」（默认不勾，勾上时排队发英文 `AdminOrderCreated`：明细、现在要付的金额、付款条款和银行信息）。
- 金额：`OrderRequest::orderData()` 把元换成分，`AdminOrderData` 重新算小计和总额（小计 − 折扣 + 运费 + 税费），浏览器传来的合计不用。总额要大于 0，折扣不超过小计，订金不超过总额；订金为 0 或等于总额时不收订金（`deposit_amount` 为空，一次付清）。订金金额没填时按比例算。
- `App\Services\Orders\OrderFactory::createFromAdmin()` 在事务里：锁报价单（一张报价单只能有一张没取消的订单，`Quote::activeOrder()`），按 id 顺序锁商品和规格，照结账的写法填 token、订单号（100000 + id）、币种、明细快照，`source = admin`、`created_by_admin_id`、`quote_id`、`payment_method = bank_transfer`、`expires_at` 为空（不会被自动取消），第一条状态记录「Order created by staff.」（从报价单生成时带报价单号；状态记录只在后台显示）。管库存的商品检查库存（同一个商品分几行时合起来算），扣减并记 `stock_reserved = true`；按订单生产的商品和自定义行不扣。从报价单生成时再用 `FollowUp` 把报价单改成「已成交」，写一条备注「已生成订单 #N」。
- 从报价单生成（`OrderDraft::fromQuote()`）：客户取报价单关联的账号，没有时取报价单的联系人；收费的行带商品和单价，含在箱体价格里的行单价为 0、备注「Included in display price」（和报价单 PDF 的写法一样）；可选项目列在下面，默认不带，点「加入订单」才加。
- 修改：`OrderPolicy::update` = 有 `orders.create` + `Order::isEditableByStaff()`（后台开的、一分钱没收、还是待付款）。`updateFromAdmin()` 锁订单后再检查一次，先把旧明细占用的库存退回，再按新明细检查、扣减，写一条「Order updated by staff.」；库存不够时什么都不改。收到第一笔钱以后只能查看（编辑页转回订单详情并提示，接口 403），网站结账的订单不能修改。
- 显示：订单列表「来源」一列（`Order::sourceLabel()`：网站下单 / 后台开单）；状态统一用 `Order::statusLabel()`，后台开的、设了订金还没付清订金的待付款订单显示「待付订金」（前台 "Awaiting deposit"），订单列表、详情、客户详情、往来记录、搜索和顾客的订单页都用它。订单详情写着来源、开单人、来自哪张报价单（链接）、付款条款；还没收钱时页头有「编辑订单」。取消照常退回库存。

## 形式发票（PI）

- `App\Services\Orders\ProformaPdf` + 视图 `pdf/proforma.blade.php`：英文 A4，版式照报价单 PDF（同样的页眉、页脚标语、页码和水印）。编号 `PI-订单号`，文件名 `PI-订单号.pdf`；日期是生成那天，有效期按「报价有效期」天数（0 不印）。内容：卖方（店铺设置 → 报价单 →「公司信息（形式发票）」的公司全称和税号，没填全称时用店铺名称，没填税号不印；地址、电话、邮箱取自「基础资料」）、买方和收货地址、明细（No / Item / SKU / Unit Price / Qty / Amount，行备注印在名称下面）、小计 / 折扣 / 运费（带运输方式名称）/ 税 / 总额，设了订金时印 Deposit (N%) 和 Balance，最后是 Amount received 和 Balance due；条款（价格条款、付款条款（优先用订单上的 `payment_terms`）、交期、质保）和银行信息。后台请求是中文，PDF 固定用英文渲染。
- 订单详情右侧「形式发票（PI）」卡片：「下载 PI」（`orders/{id}/proforma`，能查看订单就行，网站结账的订单也能下载；命名限流器 `proforma-pdf`，每个管理员每分钟 30 次）。「发给客户」要 `orders.create`（`OrderPolicy::sendProforma`，和后台开单是同一批业务员）：弹窗里是填好的英文主题和正文（`ProformaPdf::coverMail()`：现在要付订金还是尾款、银行信息在发票上），可以改；`POST orders/{id}/proforma/send`（`Admin\ProformaController`，限流器 `customer-reply`）用 `CustomerReply` 当场发出、附上 PDF，客户点回复时回到当前管理员的邮箱；发送成功后在订单状态记录里记一条 "Proforma invoice PI-N sent to …"（状态不变）。发送失败或发信服务器没配好（`MailDiagnostics::mailer()['delivers']` 为 false）时什么都不记，卡片上显示原因；发信服务器没配好时卡片上是黄色提示，只能下载。

## 客户账号（后台创建、编辑、停用）

- `users` 新增 `phone`、`company`、`country_code`、`admin_note`、`is_active`、`invited_at`。可批量填写的只有 phone/company/country_code；`admin_note`、`is_active`、`invited_at` 只在后台用 `forceFill` 改，`admin_note` 在 `#[Hidden]` 里。
- 权限 `customers.create`、`customers.update`（编辑和停用，`UserPolicy` 继承 `PermissionPolicy`）。`Admin\CustomerController` create/store/edit/update/invite + `CustomerRequest`（创建时 `password_mode` = invite / password）。
- 邀请：密码 broker `invites`（`config/auth.php`，表 `customer_invitation_tokens`，7 天），`App\Services\CustomerInvitations::send()` 生成令牌、设 `invited_at`、发 `CustomerInvitation` 通知（同步发送，失败时后台提示）。前台 `Auth\AccountSetupController`（`account.setup` / `account.setup.store`，guest）：设置密码、确认邮箱、清空 `invited_at`、登录。
- 初始密码：`email_verified_at = now()`，可选 `CustomerAccountCreated` 通知（不含密码）。编辑时改邮箱会清空确认时间并发确认邮件（邀请待接受的重新发邀请）。
- 停用：`LoginRequest::authenticate()` 用 `attemptWhen` 检查 `isActive()`（密码正确才提示「已停用」）；中间件 `EnsureCustomerIsActive`（web 组，后台路由跳过）退出已登录的停用账号；停用时轮换 `remember_token`。
- 迁移 `2027_01_11_000002` 给已有站点的运营经理补上 `orders.confirm_payment`、`customers.create`、`customers.update`。
- 往来记录：`App\Support\Sales\CustomerTimeline::for(?User, $email)` 把询盘、报价单和订单按「`user_id` 是这位客户，或者邮箱小写后相同」合并（询盘没有 `user_id`，只按邮箱），最新的在前；每条有类型、时间、单号（询盘是来源和商品）、状态、负责人、金额和后台链接。只包含当前管理员能查看（`viewAny`）的类型，每类最多取最近 `LIMIT`（50）条，超过时卡片顶上提示，并链接到那个列表按邮箱搜索。客户详情页订单表格上方是「往来记录」卡片（`admin/customers/partials/timeline.blade.php`），标签「全部 / 询盘 / 报价 / 订单」带数量，是 `?records=quote#records` 链接，有 Alpine 时直接在页面里切换；三类都看不了时不显示卡片。
- 游客的往来记录页 `GET customers/lookup?email=`（`admin.customers.lookup`，不在菜单里）：能看询盘、报价单、订单中任意一种就能打开，邮箱格式不对时回到上一页并提示。这个邮箱已经注册、并且能查看客户时转到客户详情页；否则显示同样的卡片和「联系信息」（取自最近的询盘和报价单，其次是订单的收货地址）。还没注册、并且有 `customers.create` 时有「为他创建客户账号」，带 `?email=&name=&company=&phone=&country_code=` 打开添加客户页预填（`CustomerController::prefilled()`，只预填，保存时照常校验）。
- 询盘、报价单、订单详情页的顾客信息卡片里有「这位客户的全部记录（N 条）」（`x-admin.customer-records-link`，`CustomerTimeline::linkFor()`）：有客户账号（记录上的，或用同一个邮箱注册的）并且能查看客户时链接到客户详情页，否则到往来记录页（网址里是小写邮箱）；N 是当前管理员在那一页能看到的条数。没有邮箱（只生成、没提交询盘的报价单）时不显示。

## 访问统计（工作台 → 访问统计）

- 表：`stat_events`（每次浏览/操作一行，`day` 是统计时区的日期，保留 90 天）、`stat_online_visitors`（访客最后动作，判断在线和新的一次访问）、`stat_daily`（按天汇总，一直保留；`metric` / `dimension` / `key` → `count`、`visitors`，`key` 在 MySQL 上是 `utf8mb4_bin`）。只用 COUNT / COUNT(DISTINCT) 和存好的 `day` 列，MySQL 和 SQLite 都能跑。
- 访客编号 `App\Support\Stats\VisitorId`：`sha256(HMAC(日期, APP_KEY) | IP | User-Agent)` 前 32 位，每天更换，不存 IP、不设 Cookie。统计时区 `config('shop.stats_timezone')`（`SHOP_STATS_TIMEZONE`，默认 Asia/Shanghai），`app.timezone` 不变。
- 记录：中间件 `RecordVisit`（web 组）在 `terminate()` 里调用 `StatsRecorder::flush()`，响应发出以后才写数据库，出错只 `report()`。自动记录成功的 GET HTML 页面（不含后台、AJAX、sitemap、robots、webhooks、payments），按路由分类型：product_view、category_view、post_view、project_view、search（`stats.results` 由 SearchController 设置）、quote_open，其余 page_view。控制器用 `StatsRecorder::record($request, 'quote_pdf', [...])` 记录操作（排进原始请求的 attributes，表单请求也一样），`once: true` 表示每人每天一次（quote_calculate）。带 token 的路由（报价单、订单、重置密码）只记 `/quotes/{quote}` 这种模板路径。
- 不计：`BotDetector`（和 `PostViewCounter` 共用）、预加载请求头（Purpose / Sec-Purpose / X-Moz / X-Purpose）、已登录的后台管理员。
- 访问：30 分钟没有动作，或从另一个外部来源进入（`TrafficSource`：utm → campaign，搜索引擎、社交媒体、其他网站，没有 Referer → direct），算新的一次；第一条记录 `is_entry = true`，来源记在这次访问的每一条上。前台 `stats-ping.js` 在页面可见时每分钟 POST `stats.ping`（最多 30 分钟，只更新在线时间）。限流用命名限流器 `stats-ping`、`stats-geoip`（普通 `throttle:x,y` 按 IP 共用一个计数）。
- 汇总：`StatsAggregator::forDay()` 生成一天的汇总行，`stats:rollup {--days=3}`（每天 00:20 统计时区）写入并加 `rollup` 标记行，会补上漏掉的日子；`stats:prune`（每小时）删除 90 天前且已汇总的明细和 1 小时前的在线记录。`StatsReport` 合并已汇总的天和还没汇总的天（实时计算，缓存 60 秒）；`StatsPeriod` 负责日期范围、分组（天/周一开始的周/月）和上一期；`StatisticsPage` 组装各标签和 CSV。
- 国家：`GeoIp` 接口，`MaxMindGeoIp` 用自带的 `MaxMindReader`（MaxMind DB 格式 2.x 的精简读取器，按需读文件，限制嵌套深度和数据量）读 `storage/app/geoip/GeoLite2-Country.mmdb`；数据库生成超过 35 天提醒，超过 45 天停用（GeoLite2 许可要求新版本发布 30 天内更新）。`GeoIpUpdater` 先 HEAD 看 Last-Modified（不占 MaxMind 每天 30 次的下载额度），有新版本才下载 tar.gz、解包、校验后替换；`stats:update-geoip {--force}` 每天 03:30。账号在 `StatisticsSettings`（settings 表，许可证密钥 `Crypt` 加密，不缓存）。测试用 `tests/Support/MmdbWriter` 生成 .mmdb。
- 权限：`statistics.view`、`statistics.export`（运营经理有，迁移 `2027_01_12_000001` 给已有站点补上）；「设置」标签查看要 `settings.view`，修改要 `settings.update`。
- 演示数据：`php artisan db:seed --class=Database\\Seeders\\DemoStatsSeeder`（最近 60 天，已有统计时会先询问，生产环境不运行）。

## 查阅迁移前的 Filament 代码

最后一个含 Filament 后台的提交是 `3710725`：

```bash
git ls-tree -r --name-only 3710725 app/Filament
git show 3710725:app/Filament/Resources/Orders/Pages/ViewOrder.php
```
