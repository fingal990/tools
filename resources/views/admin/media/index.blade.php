<x-layouts.admin title="文件管理器">
    <div class="flex w-full flex-1 flex-col space-y-6">
        <x-admin.page-header title="媒体资产中心" description="商品图片、分类图、品牌 Logo 和页面里的图片都存放在这里。可以直接把文件拖进来上传。" />

        <x-admin.media-library mode="manager" class="flex-1" />
    </div>
</x-layouts.admin>
