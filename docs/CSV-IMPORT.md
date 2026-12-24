# 商品 CSV 导入导出

后台 Catalog → Products → **Import / export**。

- 先点 **Export products** 下载现有商品,在 Excel 或 Google 表格里修改后,另存为 **CSV UTF-8** 再导入。
- 按 **SKU** 匹配:已有的 SKU 会更新,新的 SKU 会创建商品。
- 更新时,**空单元格表示保留原值**;要清空某个值,请在后台单个商品里修改。
- 一个文件最多 10,000 行。出错的行会被跳过,导入结束后显示原因和行号,其余行照常导入。
- 先导入商品,再导入规格。

## 商品文件(products.csv)

| 列 | 说明 |
|---|---|
| `sku` | 必填,商品唯一编号 |
| `name` | 新商品必填 |
| `slug` | 网址中的名称,留空则根据商品名生成 |
| `price` | 新商品必填,美元,例如 `19.99` |
| `compare_at_price` | 划线原价 |
| `quantity` | 库存(没有规格时使用) |
| `weight` | 重量,克 |
| `brand` | 品牌名,不存在会自动创建 |
| `categories` | 分类名,多个用 `\|` 分隔,例如 `Clothing\|Jackets`。不存在会自动创建 |
| `is_active` / `is_featured` | `1` 或 `0` |
| `short_description` / `description` | 简介 / 详情(可含 HTML,显示前会过滤) |
| `meta_title` / `meta_description` | SEO 标题和描述 |
| `images` | 已上传到商店的图片路径,多个用 `\|` 分隔,例如 `products/a.jpg\|products/b.jpg`。不支持网址,图片请在后台上传 |

## 规格文件(variants.csv)

| 列 | 说明 |
|---|---|
| `product_sku` | 必填,所属商品的 SKU |
| `sku` | 必填,规格唯一编号 |
| `name` | 新规格必填,例如 `Red / M` |
| `options` | `选项:值`,多个用 `\|` 分隔,例如 `Color:Red\|Size:M` |
| `price` | 留空表示与商品同价 |
| `quantity` | 该规格的库存 |
