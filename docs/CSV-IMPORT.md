# 商品 CSV 导入导出

后台 商品目录 → 商品管理 → **导入 / 导出**。

- 先点 **Export products** 下载现有商品,在 Excel 或 Google 表格里修改后,另存为 **CSV UTF-8** 再导入。
- 按 **SKU** 匹配:已有的 SKU 会更新,新的 SKU 会创建商品。
- 更新时,**空单元格表示保留原值**;要清空某个值,请在后台单个商品里修改。
- 一个文件最多 10,000 行。出错的行会被跳过,导入结束后显示原因和行号,其余行照常导入。
- 先导入商品,再导入规格。

## 商品文件(products.csv)

| 列 | 说明 |
|---|---|
| `sku` | 必填,商品唯一编号。只能用英文字母、数字和 `- _ . /`,不能有空格,最长 64 个字符;不符合的行会报错跳过 |
| `name` | 新商品必填 |
| `slug` | 网址中的名称,留空则根据商品名生成 |
| `price` | 新商品必填,美元,例如 `19.99` |
| `compare_at_price` | 划线原价 |
| `price_tiers` | 阶梯价,`起订数量:单价`,用 `;` 分隔,例如 `1:155;10:149;50:139`。填了就替换原有的阶梯价 |
| `quantity` | 库存(没有规格时使用) |
| `stock_status` | `in_stock`(现货,按库存销售)或 `made_to_order`(按订单生产,不限数量、不扣库存) |
| `lead_time` | 交期说明(英文),例如 `Ships within 15 days` |
| `weight` | 重量,克 |
| `brand` | 品牌名,不存在会自动创建 |
| `categories` | 分类名,多个用 `\|` 分隔,例如 `Clothing\|Jackets`。不存在会自动创建 |
| `is_active` / `is_featured` | `1` 或 `0` |
| `short_description` / `description` | 简介 / 详情(可含 HTML,显示前会过滤) |
| `meta_title` / `meta_keywords` / `meta_description` | SEO 标题、关键词和描述 |
| `images` | 已上传到商店的图片路径,多个用 `\|` 分隔,例如 `products/a.jpg\|products/b.jpg`。不支持网址,图片请在后台上传 |

### LED 参数列(可选)

填了任意一列就会创建或更新商品的 LED 参数。尺寸单位毫米。

| 列 | 说明 |
|---|---|
| `model` | 型号(Model No) |
| `pixel_pitch` | 点间距,毫米,例如 `4.81` |
| `led_type` | 灯珠型号,例如 `SMD2020` |
| `encapsulation` | `SMD`、`GOB` 或 `COB` |
| `environment` | `indoor` 或 `outdoor` |
| `module_width` / `module_height` | 模组宽高 |
| `cabinet_width` / `cabinet_height` | 箱体宽高。和点间距一起填写后,商品出现在在线报价器里 |
| `cabinet_weight` | 箱体重量,千克 |
| `max_power` / `avg_power` | 最大 / 平均功耗,W/㎡ |
| `brightness` / `refresh_rate` / `ip_rating` / `service_access` | 亮度、刷新率、防护等级、维护方式,原样显示 |
| `spec_extra` | 附加参数,`名称:值`,多个用 `\|` 分隔,例如 `Cabinet material:Die-casting aluminium\|Input voltage:110-220V`。填了就替换原有的附加参数 |
| `spec_note` | 参数备注,显示在参数表下方和 PDF 报价单里 |

参数模板不用 LED 核心参数时(例如「模组及配件」),这些 LED 参数列会被忽略。

### 参数模板列(可选)

| 列 | 说明 |
|---|---|
| `spec_template` | 参数模板名称,例如 `LED 箱体`、`模组及配件`(不区分大小写)。模板要先在 商品目录 → 参数模板 里建好,名称对不上时这一行报错。换成别的模板时,和后台「更换模板」一样会清除新模板用不到的数据(LED 核心参数、报价配套、不属于新模板的参数值),附加参数和参数备注保留 |
| `spec_params` | 模板参数,`参数名:值`,多个用 `\|` 分隔,例如 `Control system:Novastar\|Lifespan:100000`。参数名用模板里的英文名或中文名(不区分大小写);下拉参数的值必须是模板里的选项之一,数字参数只填数字(单位不用写)。填了就替换这个商品原有的全部模板参数值;没有 `spec_template` 列时按商品现在的模板匹配 |

报价配套清单(每个箱体配几个电源、接收卡等)不在 CSV 里,请在后台商品编辑页的「报价配套」里设置。

## 规格文件(variants.csv)

| 列 | 说明 |
|---|---|
| `product_sku` | 必填,所属商品的 SKU |
| `sku` | 必填,规格唯一编号,格式要求和商品 SKU 一样 |
| `name` | 新规格必填,例如 `Red / M` |
| `options` | `选项:值`,多个用 `\|` 分隔,例如 `Color:Red\|Size:M` |
| `price` | 留空表示与商品同价 |
| `quantity` | 该规格的库存 |
