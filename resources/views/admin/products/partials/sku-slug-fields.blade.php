{{-- SKU 和网址名称两个输入框，放在两列的 grid 里。新建向导第一步和完整编辑页「基本信息」共用；规则见 ProductRequest::rules() 和 HasSlug。 --}}
<x-admin.input name="sku" label="SKU（商品编号）" :value="$product->sku" required maxlength="64" class="font-mono" pattern="[A-Za-z0-9._/\-]+" placeholder="ISR-P3.91-500x500"
               hint="必填，每个商品的 SKU 都不能相同（不区分大小写）。只能用英文字母、数字和 - _ . /，不能有空格或中文。" />
<x-admin.input name="slug" label="网址名称" :value="$product->slug" maxlength="255" class="font-mono"
               hint="商品页网址的最后一段，例如填 p3-91-rental-cabinet，网址就是 /product/p3-91-rental-cabinet。只能用英文字母、数字、- 和 _，不能和其他商品重复；留空时按英文名称自动生成。" />
