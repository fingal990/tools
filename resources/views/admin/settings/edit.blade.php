@php
    use App\Http\Requests\Admin\StoreSettingsRequest;
    use App\Support\SiteLayout;

    $tabs = StoreSettingsRequest::TABS;
    $canEditMenu = auth('admin')->user()?->can('viewAny', \App\Models\MenuItem::class);
@endphp

<x-layouts.admin title="店铺设置">
    {{-- 测试邮件是单独的表单；输入框和按钮放在「邮件与安全」标签里，用 form 属性关联到这里。 --}}
    @unless ($readonly)
        <form id="test-mail-form" method="POST" action="{{ route('admin.settings.test-mail') }}" class="hidden">
            @csrf
        </form>
    @endunless

    {{-- 离开页面提醒（unsaved-guard.js）；点「发送测试邮件」提交上面的表单时不提醒 --}}
    <form method="POST" action="{{ route('admin.settings.update') }}" class="w-full space-y-6"
          @unless ($readonly) x-unsaved-guard="{{ $errors->any() ? 'true' : 'false' }}" @endunless
          x-data="adminSettingsTabs({ tab: @js($tab), tabs: @js(array_keys($tabs)) })">
        @csrf
        @method('PUT')
        <input type="hidden" name="_tab" value="{{ $tab }}" :value="tab">

        <x-admin.page-header title="店铺设置" description="店铺名称和联系方式、Logo、首页和产品中心、导航和页脚、搜索引擎优化（SEO）、邮件、在线客服和报价单都在这里设置。用上面的标签切换，所有标签的修改点底部按钮一起保存。">
            <x-slot:actions>
                <a href="{{ route('home') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-ghost">
                    <x-admin.icon name="external" class="h-4 w-4" /> 查看前台
                </a>
            </x-slot:actions>
        </x-admin.page-header>

        @if ($readonly)
            <x-admin.readonly-notice />
        @endif

        {{-- 标签栏滚动时固定在顶部（负 top 抵消 .adm-main 的内边距；背景色同页面背景） --}}
        <div class="sticky -top-4 z-20 -mx-4 bg-[#f4f7fa]/95 px-4 py-2 backdrop-blur sm:-top-8 sm:-mx-8 sm:px-8 sm:py-3">
            <div class="adm-card rounded-2xl p-1">
            <div role="tablist" aria-label="设置分类" class="flex gap-1 overflow-x-auto p-1"
                 @keydown.right.prevent="move(1)" @keydown.left.prevent="move(-1)">
                @foreach ($tabs as $key => [$label, $icon])
                    @php($hasError = collect($errors->getBag('default')->keys())->contains(fn ($k) => StoreSettingsRequest::tabFor($k) === $key))
                    <button type="button" role="tab" id="settings-tab-{{ $key }}" aria-controls="settings-panel-{{ $key }}"
                            aria-selected="{{ $tab === $key ? 'true' : 'false' }}" :aria-selected="(tab === @js($key)).toString()"
                            tabindex="{{ $tab === $key ? '0' : '-1' }}" :tabindex="tab === @js($key) ? 0 : -1"
                            @click="select(@js($key))"
                            class="inline-flex shrink-0 items-center gap-1.5 whitespace-nowrap rounded-xl px-3.5 py-2 text-[13px] font-bold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900 aria-selected:bg-slate-900 aria-selected:text-white aria-selected:shadow-md aria-selected:shadow-slate-900/20 aria-selected:ring-2 aria-selected:ring-sky-600 aria-selected:hover:bg-slate-900 aria-selected:hover:text-white">
                        <x-admin.icon :name="$icon" class="h-4 w-4" />
                        {{ $label }}
                        @if ($hasError)
                            <span class="h-1.5 w-1.5 rounded-full bg-rose-500" title="这个标签里有需要修改的内容"></span>
                        @endif
                    </button>
                @endforeach
            </div>
            </div>
        </div>

        <fieldset @disabled($readonly) class="min-w-0">

        {{-- ───────────── 基础资料 ───────────── --}}
        <div role="tabpanel" id="settings-panel-basic" aria-labelledby="settings-tab-basic" class="space-y-6"
             x-show="tab === 'basic'" @if ($tab !== 'basic') x-cloak @endif>
            <x-admin.settings-panel title="店铺基础资料与联系方式" description="统一维护店铺名称、联系邮箱、电话和地址，以及库存预警和参考币种。会同步应用到前台页眉、页脚、PDF 报价单和系统邮件。">
                <x-admin.settings-group number="1" title="店铺主体与联系方式" description="邮箱、电话和地址显示在前台页脚、联系页和 PDF 报价单里。">
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <x-admin.input name="store_name" label="店铺名称" :value="$settings['store_name']" maxlength="100" :placeholder="config('app.name')" hint="显示在前台顶部、页面标题和系统邮件里。" />
                        <x-admin.input name="contact_email" label="联系邮箱" type="email" :value="$settings['contact_email']" maxlength="255" hint="显示在前台页脚、联系页和报价单 PDF 上；线索通知邮箱没填时，新询盘也发到这里。顾客回复询盘确认、付款提醒和订单取消邮件时，也回到这个邮箱。" />
                        <x-admin.input name="phone" label="联系电话" type="tel" :value="$settings['phone']" maxlength="32" />
                        <x-admin.textarea name="address" label="公司 / 发货地址" :value="$settings['address']" rows="2" maxlength="500" wrapper-class="sm:col-span-2 lg:col-span-3" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="价格与库存" description="库存预警和前台可以切换的参考币种。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="low_stock_threshold" label="低库存预警阈值" type="number" min="0" :value="$settings['low_stock_threshold']" required hint="库存小于或等于这个数时，商品显示为低库存。" />
                        <x-admin.field name="display_currencies" label="参考展示币种" class="sm:col-span-2"
                                       :hint="'顾客可以切换这些币种查看参考价格；实际结算仍按 '.config('shop.currency').' 计价，汇率每天自动更新。'">
                            @php($chosen = old('display_currencies', $settings['display_currencies']))
                            {{-- 空值哨兵：全部取消勾选时也会提交这个字段 --}}
                            <input type="hidden" name="display_currencies[]" value="">
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                                @foreach (App\Support\Currencies::SUPPORTED as $code => $name)
                                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-[13px] transition hover:border-sky-300 hover:bg-sky-50/50">
                                        <input type="checkbox" name="display_currencies[]" value="{{ $code }}" @checked(in_array($code, (array) $chosen, true))>
                                        <span class="font-mono font-bold text-slate-700">{{ $code }}</span>
                                        <span class="truncate text-[11px] text-slate-400">{{ $name }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </x-admin.field>
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 品牌标识 ───────────── --}}
        <div role="tabpanel" id="settings-panel-brand" aria-labelledby="settings-tab-brand" class="space-y-6"
             x-show="tab === 'brand'" @if ($tab !== 'brand') x-cloak @endif>
            <x-admin.settings-panel title="品牌标识与网站图标" description="前台顶部和页脚的 Logo、浏览器标签页图标和品牌标语。没有 Logo 时显示店铺名称。">
                <x-admin.settings-group number="1" title="Logo 与网站图标" description="Logo 显示在前台顶部和页脚，网站图标显示在浏览器标签页上。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.media-picker name="site_logo" label="网站 Logo" :value="$settings['site_logo']" hint="建议透明背景的横版 PNG 或 SVG，高度约 72 像素。顶部背景是深色，请用浅色 Logo。" />
                        <x-admin.media-picker name="site_favicon" label="网站图标（Favicon）" :value="$settings['site_favicon']" hint="正方形 PNG 或 ICO，至少 48×48 像素。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="品牌标语" description="大屏幕上显示在 Logo 下面的一行小字，留空不显示。">
                    <div class="grid gap-5">
                        <x-admin.input name="site_tagline" label="标语（英文）" :value="$settings['site_tagline']" maxlength="120"
                                       placeholder="Professional LED Display Manufacturer" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 首页装修 ───────────── --}}
        <div role="tabpanel" id="settings-panel-home" aria-labelledby="settings-tab-home" class="space-y-6"
             x-show="tab === 'home'" @if ($tab !== 'home') x-cloak @endif>
            <x-admin.settings-panel title="首页装修与栏目展示" description="首页没有启用轮播图时显示的默认横幅、横幅下方的四个卖点，以及首页各栏目的开关。">
                <x-admin.settings-group number="1" title="默认首屏横幅" description="首页没有启用的轮播图时显示这个横幅。留空的项使用默认文字。">
                    <x-slot:actions>
                        <a href="{{ route('admin.banners.index') }}" class="adm-btn adm-btn-ghost adm-btn-sm">管理首页轮播图 →</a>
                    </x-slot:actions>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="home_hero_badge" label="小标签" :value="$settings['home_hero_badge']" maxlength="80" placeholder="Next-Gen Hardware & Smart Solutions" />
                        <x-admin.input name="home_hero_title" label="标题" :value="$settings['home_hero_title']" maxlength="150" :placeholder="'Welcome to '.config('app.name')" />
                        <x-admin.textarea name="home_hero_subtitle" label="副标题" :value="$settings['home_hero_subtitle']" rows="2" maxlength="300" placeholder="Quality products, shipped worldwide." wrapper-class="sm:col-span-2" />
                        <x-admin.input name="home_hero_button_text" label="按钮文字" :value="$settings['home_hero_button_text']" maxlength="40" placeholder="Explore Catalog" />
                        <x-admin.input name="home_hero_button_link" label="按钮链接" :value="$settings['home_hero_button_link']" maxlength="500" placeholder="/products" hint="站内路径（/products）、页内锚点（#new-arrivals）或 https:// 网址。默认跳到新品区。" />
                        <x-admin.media-picker name="home_hero_image" label="背景图" :value="$settings['home_hero_image']" hint="建议 1920×700 像素以上。图片上会加深色遮罩，保证文字看得清。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="卖点卡片" description="横幅下面的四个卖点。标题留空的卡片不显示。">
                    <div class="grid gap-4 md:grid-cols-2">
                        @foreach ($layout->featureRows() as $i => $feature)
                            <div class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
                                <p class="text-[11px] font-bold tracking-wider text-slate-400">卡片 {{ $i + 1 }}</p>
                                <x-admin.input name="home_features[{{ $i }}][label]" label="小标签" :value="$feature['label']" maxlength="40" placeholder="01 · LOGISTICS" />
                                <x-admin.input name="home_features[{{ $i }}][title]" label="标题" :value="$feature['title']" maxlength="80" />
                                <x-admin.input name="home_features[{{ $i }}][text]" label="说明" :value="$feature['text']" maxlength="200" />
                            </div>
                        @endforeach
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="首页栏目" description="取消勾选的栏目不在首页显示。">
                    <x-slot:actions>
                        <a href="{{ route('admin.project-cases.index') }}" class="adm-btn adm-btn-ghost adm-btn-sm">管理工程案例 →</a>
                    </x-slot:actions>
                    <x-admin.field name="home_sections">
                        @php($sections = old('home_sections', $layout->homeSections()))
                        <input type="hidden" name="home_sections[]" value="">
                        <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (SiteLayout::HOME_SECTIONS as $key => $label)
                                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-[13px] font-semibold text-slate-700 transition hover:border-sky-300 hover:bg-sky-50/50">
                                    <input type="checkbox" name="home_sections[]" value="{{ $key }}" @checked(in_array($key, (array) $sections, true))>
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                    </x-admin.field>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 产品中心首屏 ───────────── --}}
        <div role="tabpanel" id="settings-panel-products" aria-labelledby="settings-tab-products" class="space-y-6"
             x-show="tab === 'products'" @if ($tab !== 'products') x-cloak @endif>
            <x-admin.settings-panel title="产品中心首屏与 SEO" :description="'产品中心页面 '.route('products.index', absolute: false).' 顶部的横幅和搜索结果里显示的标题、描述；页面下方是全部在售商品和 LED 参数筛选。'">
                <x-admin.settings-group number="1" title="首屏横幅" description="顶部横幅的标题、副标题、按钮和背景图。标题留空时显示 Products。">
                    <x-slot:actions>
                        <a href="{{ route('products.index') }}" target="_blank" rel="noopener" class="adm-btn adm-btn-ghost adm-btn-sm">预览 →</a>
                    </x-slot:actions>
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="products_hero_title" label="标题" :value="$settings['products_hero_title']" maxlength="150" placeholder="Products" />
                        <x-admin.input name="products_hero_button_text" label="按钮文字" :value="$settings['products_hero_button_text']" maxlength="40" placeholder="Get a Quote" hint="和按钮链接都填了才显示按钮。" />
                        <x-admin.textarea name="products_hero_subtitle" label="副标题" :value="$settings['products_hero_subtitle']" rows="2" maxlength="300" wrapper-class="sm:col-span-2" />
                        <x-admin.input name="products_hero_button_link" label="按钮链接" :value="$settings['products_hero_button_link']" maxlength="500" placeholder="/quote" />
                        <x-admin.media-picker name="products_hero_image" label="背景图" :value="$settings['products_hero_image']" hint="建议 1920×500 像素以上。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="产品中心 SEO（TDK）" description="留空时标题用「首屏标题 | 店铺名称」。">
                    <div class="grid gap-5">
                        <x-admin.input name="products_meta_title" label="标题（Title）" :value="$settings['products_meta_title']" maxlength="255" placeholder="LED Display Products – Indoor, Outdoor, Rental" />
                        <x-admin.input name="products_meta_keywords" label="关键词（Keywords）" :value="$settings['products_meta_keywords']" maxlength="500" hint="多个关键词用英文逗号分隔。" />
                        <x-admin.textarea name="products_meta_description" label="描述（Description）" :value="$settings['products_meta_description']" rows="2" maxlength="500" hint="建议 150 字符以内（英文）。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 导航菜单 ───────────── --}}
        <div role="tabpanel" id="settings-panel-navigation" aria-labelledby="settings-tab-navigation" class="space-y-6"
             x-show="tab === 'navigation'" @if ($tab !== 'navigation') x-cloak @endif>
            <x-admin.settings-panel title="顶部导航菜单与顶部栏" description="前台顶部的主导航（最多三级）和顶部栏的搜索框、币种切换。菜单在 网站内容 → 导航菜单 里编辑，运营经理也可以修改。">
                <x-admin.settings-group number="1" title="主导航菜单" description="当前保存的菜单。Products 的分类大菜单会自动列出全部启用的分类和子分类。">
                    <x-slot:actions>
                        @if ($canEditMenu && $menuInstalled)
                            <a href="{{ route('admin.menu.edit') }}" class="adm-btn adm-btn-primary adm-btn-sm">
                                <x-admin.icon name="pencil" class="h-3.5 w-3.5" /> 编辑导航菜单
                            </a>
                        @endif
                    </x-slot:actions>

                    @if (! $menuInstalled)
                        <div class="flex gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-800">
                            <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>导航菜单还没有安装好，前台暂时不显示主导航。请联系技术人员在服务器上更新数据库（migrate）。</p>
                        </div>
                    @elseif ($menuPreview === [])
                        <p class="text-[13px] text-slate-500">菜单是空的，前台顶部不显示主导航。</p>
                    @else
                        <ul class="space-y-1 text-[13px]">
                            @foreach ($menuPreview as $level1)
                                @include('admin.settings.partials.menu-node', ['node' => $level1, 'depth' => 0])
                            @endforeach
                        </ul>
                        <p class="adm-hint mt-3">灰色的项目不会在前台显示（原因见右侧标签）。「全部商品分类」「顶部页面」会自动展开成当前的分类和页面。</p>
                    @endif
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="顶部栏" description="Logo 右侧的搜索框和币种切换。">
                    <div class="space-y-4">
                        <x-admin.switch name="header_show_search" label="显示搜索框" :checked="$settings['header_show_search'] !== '0'" />
                        <x-admin.switch name="header_show_currency" label="显示币种切换" :checked="$settings['header_show_currency'] !== '0'" hint="没有选择参考展示币种时（基础资料），不论开关都不显示。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 页脚设置 ───────────── --}}
        <div role="tabpanel" id="settings-panel-footer" aria-labelledby="settings-tab-footer" class="space-y-6"
             x-show="tab === 'footer'" @if ($tab !== 'footer') x-cloak @endif>
            <x-admin.settings-panel title="页脚栏目与社交媒体" description="页脚左侧的公司简介、联系方式和版权，右侧三栏的标题，以及社交媒体图标。">
                <x-admin.settings-group number="1" title="公司信息" description="页脚左侧：Logo、简介、联系方式和版权。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.textarea name="footer_about" label="公司简介" :value="$settings['footer_about']" rows="3" maxlength="600" wrapper-class="sm:col-span-2"
                                          placeholder="We design and manufacture LED displays for rental, retail and outdoor advertising since 2010." />
                        <x-admin.switch name="footer_show_contact" label="显示联系方式" :checked="$settings['footer_show_contact'] !== '0'" hint="地址、邮箱和电话取自「基础资料」。" class="sm:col-span-2" />
                        <x-admin.input name="footer_copyright" label="版权文字" :value="$settings['footer_copyright']" maxlength="200" wrapper-class="sm:col-span-2"
                                       placeholder="© {year} {store}. All rights reserved." hint="{year} 换成当年年份，{store} 换成店铺名称。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="栏目标题" description="页脚右侧三栏的标题。每栏显示哪些页面，在 网站内容 → 页面管理 里给页面选择「页脚栏目」。">
                    <div class="grid gap-5 sm:grid-cols-3">
                        @foreach (SiteLayout::FOOTER_TITLES as $group => $default)
                            <x-admin.input name="footer_title_{{ $group }}" :label="['service' => '客户服务栏', 'company' => '关于公司栏', 'legal' => '条款政策栏'][$group]" :value="$settings['footer_title_'.$group]" maxlength="40" :placeholder="$default" />
                        @endforeach
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="社交媒体" description="填写的平台在页脚显示图标，新窗口打开。">
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        @foreach (SiteLayout::SOCIAL as $network => $name)
                            <x-admin.input name="social_{{ $network }}" :label="$name" type="url" :value="$settings['social_'.$network]" maxlength="255" placeholder="https://" />
                        @endforeach
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── SEO 优化 ───────────── --}}
        <div role="tabpanel" id="settings-panel-seo" aria-labelledby="settings-tab-seo" class="space-y-6"
             x-show="tab === 'seo'" @if ($tab !== 'seo') x-cloak @endif>
            <x-admin.settings-panel title="SEO 优化与站点验证" description="首页 TDK、全站标题格式、默认分享图、搜索引擎验证码和统计代码。商品、分类、页面、博客和工程案例的 SEO 在各自的编辑页单独设置。">
                <x-admin.settings-group number="1" title="首页 SEO（TDK）" description="首页的标题、关键词和描述，显示在搜索结果里。留空时用店铺名称。">
                    <div class="grid gap-5">
                        <x-admin.input name="home_meta_title" label="首页标题（Title）" :value="$settings['home_meta_title']" maxlength="255" placeholder="LED Display Screens – Rental, Fixed, Transparent | Factory Direct" />
                        <x-admin.input name="home_meta_keywords" label="关键词（Keywords）" :value="$settings['home_meta_keywords']" maxlength="500" placeholder="led display, rental led screen, led video wall" hint="多个关键词用英文逗号分隔。" />
                        <x-admin.textarea name="home_meta_description" label="描述（Description）" :value="$settings['home_meta_description']" rows="2" maxlength="500" hint="建议 150 字符以内（英文）。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="全站 SEO" description="其他页面的标题格式、默认分享图和搜索引擎验证。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.select name="seo_title_separator" label="标题分隔符" :value="$settings['seo_title_separator'] ?? 'pipe'"
                                        :options="collect(SiteLayout::SEPARATORS)->map(fn ($text) => 'Product'.$text.config('app.name'))->all()"
                                        hint="其他页面的标题格式：页面标题 + 分隔符 + 店铺名称。" />
                        <x-admin.media-picker name="seo_default_image" label="默认分享图" :value="$settings['seo_default_image']" hint="页面没有自己的图片时，分享到社交网络显示这张图。建议 1200×630 像素。" />
                        <x-admin.input name="google_site_verification" label="Google Search Console 验证码" :value="$settings['google_site_verification']" maxlength="100" class="font-mono" hint="HTML 标记验证方式里 content=&quot;…&quot; 的内容。" />
                        <x-admin.input name="bing_site_verification" label="Bing 站长工具验证码" :value="$settings['bing_site_verification']" maxlength="100" class="font-mono" hint="msvalidate.01 的 content 值。" />
                        <div class="sm:col-span-2 rounded-xl border border-amber-200 bg-amber-50/60 p-4">
                            <x-admin.switch name="seo_noindex" label="禁止搜索引擎收录整个网站" :checked="$settings['seo_noindex'] === '1'"
                                            hint="测试站使用：所有页面加 noindex，robots.txt 禁止抓取。正式上线前务必关闭。" />
                        </div>
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="统计与分析">
                    <x-admin.input name="ga4_measurement_id" label="Google Analytics 4 衡量 ID" :value="$settings['ga4_measurement_id']" placeholder="G-XXXXXXXXXX" class="font-mono"
                                   hint="访客同意 Cookie 后才会加载 GA4。启用前请在隐私政策里说明。" />
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 邮件与安全 ───────────── --}}
        <div role="tabpanel" id="settings-panel-mail" aria-labelledby="settings-tab-mail" class="space-y-6"
             x-show="tab === 'mail'" @if ($tab !== 'mail') x-cloak @endif>
            <x-admin.settings-panel title="邮件通知与后台安全" description="新询盘和订单的通知邮箱、当前的发信配置（只读）和测试邮件，以及根据服务器配置自动检查的安全清单。">
                <x-admin.settings-group number="1" title="邮件通知" description="有新询盘或订单时，系统自动发邮件提醒。可以填几位同事的邮箱，每个邮箱都会收到。">
                    <div class="grid gap-5 lg:grid-cols-2">
                        <x-admin.textarea name="lead_notification_emails" label="线索通知邮箱（新询盘、新报价询盘）" :value="$settings['lead_notification_emails']" rows="4"
                                          :placeholder="'sales@example.com'.PHP_EOL.'manager@example.com'" class="font-mono" autocomplete="off" spellcheck="false"
                                          hint="顾客在联系页、商品页或悬浮客服提交询盘，或者把在线报价单发给你们时，发邮件到这些邮箱。每行一个（也可以用逗号隔开），最多 10 个。留空时发到「基础资料」里的联系邮箱；联系邮箱也没填时，发到订单通知邮箱。" />
                        <x-admin.textarea name="order_notification_email" label="订单通知邮箱（新转账订单、已付款订单、到期提醒）" :value="$settings['order_notification_email']" rows="4"
                                          :placeholder="'orders@example.com'.PHP_EOL.'finance@example.com'" class="font-mono" autocomplete="off" spellcheck="false"
                                          hint="新的银行转账订单、已付款订单、转账快到期的提醒和超时自动取消的订单都发到这些邮箱。每行一个（也可以用逗号隔开），最多 10 个；留空则不发送。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="发信服务器（SMTP）" description="这些设置保存在服务器配置文件（.env）里，这里只能查看。需要修改请联系技术人员。密码不显示，也不保存在后台数据库里。">
                    @unless ($mail['delivers'])
                        <div class="mb-4 flex gap-2 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-[13px] text-amber-800">
                            <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>现在的发信方式是 <code class="font-mono font-bold">{{ $mail['transport'] }}</code>：邮件不会真正发出去，顾客收不到。正式网站上线前，请让技术人员在服务器配置文件（.env）里改用发信服务器（SMTP），并填写发信邮箱的账号和密码。</p>
                        </div>
                    @endunless
                    @if ($mail['queued'])
                        <div class="mb-4 flex gap-2 rounded-xl border border-sky-200 bg-sky-50 px-4 py-3 text-[13px] text-sky-800">
                            <x-admin.icon name="info" class="mt-0.5 h-4 w-4 shrink-0" />
                            <p>订单、留言和询盘的通知邮件会先排队，再由服务器的定时任务每分钟发出一次。需要技术人员在服务器上设置好定时任务（Cron），否则这些邮件会一直排队、发不出去。测试邮件不排队，点了马上发送。</p>
                        </div>
                    @endif

                    <dl class="grid gap-x-6 gap-y-3 rounded-xl border border-slate-200 bg-white p-4 text-[13px] sm:grid-cols-2">
                        @foreach ([
                            '发信方式' => $mail['mailer'].($mail['transport'] !== $mail['mailer'] ? ' ('.$mail['transport'].')' : ''),
                            '发信服务器' => $mail['host'] ? $mail['host'].($mail['port'] ? ':'.$mail['port'] : '') : null,
                            '加密方式' => $mail['scheme'],
                            '用户名' => $mail['username'],
                            '密码' => $mail['password_set'] ? '已设置（不显示）' : '未设置',
                            '发件人' => trim(($mail['from_name'] ?? '').' <'.($mail['from_address'] ?? '').'>'),
                        ] as $label => $value)
                            <div class="flex justify-between gap-4 border-b border-slate-100 pb-2">
                                <dt class="text-slate-500">{{ $label }}</dt>
                                <dd class="truncate font-mono font-semibold text-slate-800">{{ filled($value) ? $value : '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>

                </x-admin.settings-group>

                <x-admin.settings-group number="3" id="queue-health" title="定时任务和邮件队列" description="服务器上的定时任务每分钟运行一次：发出排队的邮件；每 5 分钟给快到期的转账订单发付款提醒、取消超时未付款的订单。定时任务需要技术人员在服务器上设置好。">
                    <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white px-4">
                        @foreach ($queueChecks as $check)
                            <li class="flex gap-3 py-2.5">
                                @if ($check['ok'])
                                    <x-admin.icon name="check-circle" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                                @else
                                    <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                                @endif
                                <div class="min-w-0 flex-1">
                                    <p class="flex flex-wrap items-baseline justify-between gap-x-4 text-[13px]">
                                        <span class="font-bold text-slate-800">{{ $check['label'] }}</span>
                                        <span @class(['font-semibold', 'text-slate-700' => $check['ok'], 'text-amber-700' => ! $check['ok']])>{{ $check['value'] }}</span>
                                    </p>
                                    <p class="text-xs text-slate-500">{{ $check['detail'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-admin.settings-group>

                @unless ($readonly)
                    <x-admin.settings-group number="4" title="发送测试邮件" description="用上面的设置马上发一封邮件，检查能不能正常发信。">
                        @if (session('test_mail_error'))
                            <p role="alert" class="mb-4 rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-700">{{ session('test_mail_error') }}</p>
                        @endif
                        <div class="flex flex-wrap items-start gap-3">
                            <x-admin.input name="test_email" type="email" bag="testMail" form="test-mail-form" :value="auth('admin')->user()?->email" maxlength="255"
                                           aria-label="收件邮箱" wrapper-class="min-w-64 flex-1" />
                            <button type="submit" form="test-mail-form" class="adm-btn adm-btn-secondary">
                                <x-admin.icon name="mail" class="h-4 w-4" /> 发送测试邮件
                            </button>
                        </div>
                    </x-admin.settings-group>
                @endunless

                <x-admin.settings-group :number="$readonly ? 4 : 5" title="安全检查" description="根据服务器的设置自动检查。没通过的项目需要技术人员在服务器配置文件（.env）里修改。">
                    <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white px-4">
                        @foreach ($security as $check)
                            <li class="flex gap-3 py-2.5">
                                @if ($check['ok'])
                                    <x-admin.icon name="check-circle" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
                                @else
                                    <x-admin.icon name="warn" class="mt-0.5 h-4 w-4 shrink-0 text-amber-500" />
                                @endif
                                <div class="min-w-0">
                                    <p class="text-[13px] font-bold text-slate-800">{{ $check['label'] }}</p>
                                    <p class="text-xs text-slate-500">{{ $check['detail'] }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 在线客服 ───────────── --}}
        <div role="tabpanel" id="settings-panel-service" aria-labelledby="settings-tab-service" class="space-y-6"
             x-show="tab === 'service'" @if ($tab !== 'service') x-cloak @endif>
            <x-admin.settings-panel title="在线客服" description="前台每页右下角的悬浮联系按钮。没填的方式不显示；「Email us」表单总是显示，留言进入 待处理 → 询盘管理。">
                <x-admin.settings-group number="1" title="WhatsApp 与微信" description="顾客点击后打开 WhatsApp 对话，或弹出微信二维码。没填的方式不显示。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="whatsapp_number" label="WhatsApp 号码" type="tel" :value="$settings['whatsapp_number']" maxlength="25" placeholder="+86 133 0246 3931" hint="带国家区号。顾客点击后打开 WhatsApp 对话。" />
                        <x-admin.input name="whatsapp_greeting" label="WhatsApp 开场白（英文）" :value="$settings['whatsapp_greeting']" maxlength="300" placeholder="Hello, I would like to know more about your LED displays." hint="在商品页会自动加上商品名称。" />
                        <x-admin.input name="wechat_id" label="微信号" :value="$settings['wechat_id']" maxlength="60" class="font-mono" />
                        <x-admin.media-picker name="wechat_qr" label="微信二维码" :value="$settings['wechat_qr']" hint="顾客点 WeChat 时弹出这张二维码。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="实时在线聊天" description="第三方聊天服务（Tawk.to 或 Crisp），访客第一次点击「Live chat」时才加载，客服用服务商的 App 或网页回复。">
                    <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <x-admin.select name="chat_provider" label="聊天服务" :options="\App\Support\CustomerService::PROVIDERS" :value="$settings['chat_provider'] ?? 'none'"
                                        hint="不使用时前台不显示 Live chat 按钮。" />
                        <x-admin.input name="chat_property_id" label="账号 ID" :value="$settings['chat_property_id']" maxlength="64" class="font-mono"
                                       hint="Tawk.to：Property ID（嵌入代码 embed.tawk.to/ 后面第一段）；Crisp：Website ID。" />
                        <x-admin.input name="chat_widget_id" label="Tawk.to Widget ID" :value="$settings['chat_widget_id']" maxlength="40" class="font-mono" placeholder="default"
                                       hint="嵌入代码 embed.tawk.to/ 后面第二段，一般是 default。Crisp 不用填。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        {{-- ───────────── 报价单 ───────────── --}}
        <div role="tabpanel" id="settings-panel-quote" aria-labelledby="settings-tab-quote" class="space-y-6"
             x-show="tab === 'quote'" @if ($tab !== 'quote') x-cloak @endif>
            <x-admin.settings-panel title="在线报价单与 PDF 版式" description="前台在线报价器、PDF 报价单和形式发票（PI）使用。PDF 上的公司地址、邮箱和电话取自「基础资料」。">
                <x-admin.settings-group number="1" title="报价规则" description="前台在线报价器按这些规则计算箱体数量和报价有效期。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.select name="quote_rounding" label="箱体数量取整" :value="$settings['quote_rounding'] ?? 'nearest'"
                                        :options="['nearest' => '四舍五入（最接近要求尺寸）', 'up' => '向上取整（不小于要求尺寸）']" hint="屏幕尺寸除以箱体尺寸不是整数时如何取箱体数量，最少 1 个。" />
                        <x-admin.input name="quote_validity_days" label="报价有效期" type="number" min="0" max="365" :value="$settings['quote_validity_days']" suffix="天" hint="填 0 表示不显示有效期。" />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="2" title="PDF 页眉与页脚" description="PDF 页眉显示这个 Logo 和店铺名称，页脚显示标语。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.media-picker name="quote_logo" label="PDF 报价单 Logo" :value="$settings['quote_logo']" hint="建议横版 PNG，约 600×100 像素。" />
                        <x-admin.input name="quote_slogan" label="页脚标语（英文）" :value="$settings['quote_slogan']" maxlength="150" placeholder="Mature product design, friendly price, professional service." />
                    </div>
                </x-admin.settings-group>

                <x-admin.settings-group number="3" title="贸易条款与银行信息" description="按原样印在 PDF 报价单和形式发票里（英文）。形式发票的付款条款优先用订单上填的。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="quote_price_term" label="价格条款（Price term）" :value="$settings['quote_price_term']" maxlength="255" placeholder="FOB Shenzhen" />
                        <x-admin.input name="quote_warranty" label="质保（Warranty）" :value="$settings['quote_warranty']" maxlength="255" placeholder="2 years" />
                        <x-admin.textarea name="quote_payment_term" label="付款条款（Payment term）" :value="$settings['quote_payment_term']" rows="2" maxlength="500" placeholder="30% T/T for deposit, full payment before shipment."
                                          hint="后台开单的订金比例默认 30%，这里写的比例请和它一致；比例不同的订单，在开单页的「付款条款」里单独改。" />
                        <x-admin.textarea name="quote_lead_time" label="交期（Lead time）" :value="$settings['quote_lead_time']" rows="2" maxlength="500" placeholder="Small orders within 15 days after the deposit." />
                        <x-admin.textarea name="quote_bank_info" label="银行信息（Bank information）" :value="$settings['quote_bank_info']" rows="6" maxlength="2000" class="font-mono" wrapper-class="sm:col-span-2"
                                          :placeholder="implode(PHP_EOL, ['Account Number: 63007963759', 'Account Name: ...', 'SWIFT/BIC Code: CHASHKHH', 'Bank Name: ...'])" hint="每行一项，格式「名称: 内容」，按原样印在 PDF 里。" />
                    </div>
                </x-admin.settings-group>
                <x-admin.settings-group number="4" title="公司信息（形式发票）" description="印在形式发票（PI）的卖方信息里。地址、邮箱和电话取自「基础资料」。">
                    <div class="grid gap-5 sm:grid-cols-2">
                        <x-admin.input name="company_legal_name" label="公司全称（英文）" :value="$settings['company_legal_name']" maxlength="255" placeholder="Shenzhen Bright LED Technology Co., Ltd." hint="营业执照上的英文名称。留空时用店铺名称。" />
                        <x-admin.input name="company_tax_id" label="税号（VAT / Tax ID）" :value="$settings['company_tax_id']" maxlength="100" placeholder="91440300MA5F000001" hint="留空时形式发票上不印税号。" />
                    </div>
                </x-admin.settings-group>
            </x-admin.settings-panel>
        </div>

        </fieldset>

        <x-admin.form-actions submit="保存全部设置" note="所有标签里的修改会一起保存。" :readonly="$readonly" />
    </form>
</x-layouts.admin>
