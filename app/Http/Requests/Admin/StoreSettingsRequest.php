<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminPermission;
use App\Models\Admin;
use App\Rules\EmailList;
use App\Rules\MediaPath;
use App\Support\Currencies;
use App\Support\CustomerService;
use App\Support\SiteLayout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 店铺设置（所有标签页是同一个表单）。只保存提交了的字段，没提交的保持原值。
 */
class StoreSettingsRequest extends FormRequest
{
    /**
     * 标签页：key => [名称, 图标]。顺序就是页面上的顺序。
     */
    public const TABS = [
        'basic' => ['基础资料', 'cog'],
        'brand' => ['品牌标识', 'sparkles'],
        'home' => ['首页装修', 'home'],
        'products' => ['产品中心首屏', 'bag'],
        'navigation' => ['导航菜单', 'list'],
        'footer' => ['页脚设置', 'layers'],
        'seo' => ['SEO 优化', 'search'],
        'mail' => ['邮件与安全', 'mail'],
        'service' => ['在线客服', 'phone'],
        'quote' => ['报价单', 'receipt'],
    ];

    /**
     * 字段所在的标签页，校验出错时自动打开对应标签。
     */
    public const TAB_FIELDS = [
        'basic' => ['store_name', 'contact_email', 'phone', 'address', 'display_currencies', 'low_stock_threshold'],
        'brand' => ['site_logo', 'site_favicon', 'site_tagline'],
        'home' => ['home_hero_badge', 'home_hero_title', 'home_hero_subtitle', 'home_hero_button_text', 'home_hero_button_link', 'home_hero_image', 'home_features', 'home_sections'],
        'products' => ['products_hero_title', 'products_hero_subtitle', 'products_hero_image', 'products_hero_button_text', 'products_hero_button_link', 'products_meta_title', 'products_meta_keywords', 'products_meta_description'],
        'navigation' => ['header_show_search', 'header_show_currency'],
        'footer' => ['footer_about', 'footer_title_service', 'footer_title_company', 'footer_title_legal', 'footer_show_contact', 'social_facebook', 'social_linkedin', 'social_youtube', 'social_instagram', 'social_tiktok', 'social_x', 'footer_copyright'],
        'seo' => ['home_meta_title', 'home_meta_keywords', 'home_meta_description', 'ga4_measurement_id', 'seo_title_separator', 'seo_default_image', 'google_site_verification', 'bing_site_verification', 'seo_noindex'],
        'mail' => ['lead_notification_emails', 'order_notification_email'],
        'service' => ['whatsapp_number', 'whatsapp_greeting', 'wechat_id', 'wechat_qr', 'chat_provider', 'chat_property_id', 'chat_widget_id'],
        'quote' => ['quote_rounding', 'quote_validity_days', 'quote_logo', 'quote_slogan', 'quote_price_term', 'quote_payment_term', 'quote_lead_time', 'quote_warranty', 'quote_bank_info', 'company_legal_name', 'company_tax_id'],
    ];

    /**
     * 站内路径（/quote）、锚点（#new-arrivals）或 http(s) 网址；不接受 javascript: 等。
     */
    private const LINK = 'regex:/^(\/(?!\/)|#|https?:\/\/)/i';

    public function authorize(): bool
    {
        $admin = $this->user('admin');

        return $admin instanceof Admin && $admin->hasPermission(AdminPermission::SettingsUpdate);
    }

    /**
     * 出错字段（例如 home_features.0.title）所在的标签页。
     */
    public static function tabFor(string $field): ?string
    {
        $key = explode('.', $field, 2)[0];

        foreach (self::TAB_FIELDS as $tab => $fields) {
            if (in_array($key, $fields, true)) {
                return $tab;
            }
        }

        return null;
    }

    /**
     * 打开设置页时先显示的标签：有错误的标签 > ?tab= > 基础资料。
     *
     * @param  iterable<string>  $errorKeys
     */
    public static function initialTab(iterable $errorKeys, mixed $requested): string
    {
        foreach ($errorKeys as $key) {
            if ($tab = self::tabFor((string) $key)) {
                return $tab;
            }
        }

        return is_string($requested) && array_key_exists($requested, self::TABS) ? $requested : 'basic';
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (int $max) => ['nullable', 'string', "max:{$max}"];
        $image = ['nullable', 'string', new MediaPath];
        $link = ['nullable', 'string', 'max:500', self::LINK];
        $social = ['nullable', 'url:https', 'max:255'];
        $verification = ['nullable', 'string', 'regex:/^[A-Za-z0-9_\-=]{1,100}$/'];

        return [
            // _tab（保存后回到的标签）不校验，tab() 里只接受已知的标签
            'store_name' => $text(100),
            'contact_email' => ['nullable', 'email', 'max:255'],
            'phone' => $text(32),
            'address' => $text(500),
            'ga4_measurement_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/'],
            'lead_notification_emails' => ['nullable', new EmailList],
            'order_notification_email' => ['nullable', new EmailList],
            'display_currencies' => ['nullable', 'array'],
            'display_currencies.*' => ['nullable', Rule::in(array_keys(Currencies::SUPPORTED))],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:100000'],

            'site_logo' => $image,
            'site_favicon' => $image,
            'site_tagline' => $text(120),
            'header_show_search' => ['nullable', 'boolean'],
            'header_show_currency' => ['nullable', 'boolean'],

            'footer_about' => $text(600),
            'footer_title_service' => $text(40),
            'footer_title_company' => $text(40),
            'footer_title_legal' => $text(40),
            'footer_show_contact' => ['nullable', 'boolean'],
            ...collect(SiteLayout::SOCIAL)->mapWithKeys(fn ($name, $key) => ["social_{$key}" => $social])->all(),
            'footer_copyright' => $text(200),

            'home_meta_title' => $text(255),
            'home_meta_keywords' => $text(500),
            'home_meta_description' => $text(500),
            'seo_title_separator' => ['nullable', Rule::in(array_keys(SiteLayout::SEPARATORS))],
            'seo_default_image' => $image,
            'google_site_verification' => $verification,
            'bing_site_verification' => $verification,
            'seo_noindex' => ['nullable', 'boolean'],

            'home_hero_badge' => $text(80),
            'home_hero_title' => $text(150),
            'home_hero_subtitle' => $text(300),
            'home_hero_button_text' => $text(40),
            'home_hero_button_link' => $link,
            'home_hero_image' => $image,
            'home_features' => ['nullable', 'array', 'max:'.SiteLayout::FEATURE_COUNT],
            'home_features.*.label' => $text(40),
            'home_features.*.title' => $text(80),
            'home_features.*.text' => $text(200),
            'home_sections' => ['nullable', 'array'],
            'home_sections.*' => ['nullable', Rule::in(array_keys(SiteLayout::HOME_SECTIONS))],

            'products_hero_title' => $text(150),
            'products_hero_subtitle' => $text(300),
            'products_hero_image' => $image,
            'products_hero_button_text' => $text(40),
            'products_hero_button_link' => $link,
            'products_meta_title' => $text(255),
            'products_meta_keywords' => $text(500),
            'products_meta_description' => $text(500),

            'quote_rounding' => ['nullable', Rule::in(['nearest', 'up'])],
            'quote_validity_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'quote_logo' => $image,
            'quote_slogan' => $text(150),
            'quote_price_term' => $text(255),
            'quote_payment_term' => $text(500),
            'quote_lead_time' => $text(500),
            'quote_warranty' => $text(255),
            'quote_bank_info' => $text(2000),
            'company_legal_name' => $text(255),
            'company_tax_id' => $text(100),

            // 只接受号码和账号 ID，不接受任意嵌入代码（防 XSS）
            'whatsapp_number' => ['nullable', 'regex:/^\+?[0-9][0-9 ()\-]{5,24}$/'],
            'whatsapp_greeting' => $text(300),
            'wechat_id' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_\-+.]+$/'],
            'wechat_qr' => $image,
            'chat_provider' => ['nullable', Rule::in(array_keys(CustomerService::PROVIDERS))],
            'chat_property_id' => [
                'nullable',
                Rule::requiredIf(in_array($this->input('chat_provider'), ['tawk', 'crisp'], true)),
                $this->input('chat_provider') === 'crisp'
                    ? 'regex:/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i'
                    : 'regex:/^[0-9a-f]{24}$/i',
            ],
            'chat_widget_id' => ['nullable', 'regex:/^[A-Za-z0-9]{4,40}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ga4_measurement_id.regex' => '请填写 Google Analytics → 管理 → 数据流 中的衡量 ID，例如 G-ABC123XYZ。',
            'whatsapp_number.regex' => '请填写带国家区号的手机号，例如 +86 133 0246 3931。',
            'wechat_id.regex' => '微信号只能包含字母、数字、下划线和减号。',
            'chat_property_id.required' => '选择了在线聊天服务时，请填写账号 ID。',
            'chat_property_id.regex' => $this->input('chat_provider') === 'crisp'
                ? 'Crisp 的 Website ID 形如 1a2b3c4d-1234-5678-9abc-1234567890ab（Crisp 后台 → Settings → Website Settings → Setup instructions）。'
                : 'Tawk.to 的 Property ID 是 24 位字母数字（Tawk 后台 → Administration → Chat Widget，嵌入代码 embed.tawk.to/ 后面的第一段）。',
            'chat_widget_id.regex' => 'Widget ID 是嵌入代码 embed.tawk.to/xxx/ 后面的第二段，例如 1h2ab3cd4，默认 default。',
            'home_hero_button_link.regex' => '链接请填写站内路径（以 / 开头）、页内锚点（以 # 开头）或 http(s):// 网址。',
            'products_hero_button_link.regex' => '链接请填写站内路径（以 / 开头）、页内锚点（以 # 开头）或 http(s):// 网址。',
            'google_site_verification.regex' => '只填验证码本身（content="…" 引号里的内容），不要粘贴整段 meta 标签。',
            'bing_site_verification.regex' => '只填验证码本身（content="…" 引号里的内容），不要粘贴整段 meta 标签。',
            'url' => ':attribute 请填写以 https:// 开头的完整网址。',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'store_name' => '店铺名称',
            'contact_email' => '联系邮箱',
            'phone' => '联系电话',
            'address' => '地址',
            'ga4_measurement_id' => 'GA4 衡量 ID',
            'lead_notification_emails' => '线索通知邮箱',
            'order_notification_email' => '订单通知邮箱',
            'low_stock_threshold' => '低库存预警阈值',
            'site_logo' => '网站 Logo',
            'site_favicon' => '网站图标（Favicon）',
            'site_tagline' => '标语',
            'footer_about' => '公司简介',
            'footer_copyright' => '版权文字',
            ...collect(SiteLayout::SOCIAL)->mapWithKeys(fn ($name, $key) => ["social_{$key}" => $name.' 链接'])->all(),
            'home_meta_title' => '首页 SEO 标题',
            'home_meta_keywords' => '首页关键词',
            'home_meta_description' => '首页 SEO 描述',
            'seo_default_image' => '默认分享图',
            'google_site_verification' => 'Google 验证码',
            'bing_site_verification' => 'Bing 验证码',
            'home_hero_title' => '横幅标题',
            'home_hero_button_link' => '横幅按钮链接',
            'home_hero_image' => '横幅背景图',
            'home_features.*.title' => '卖点标题',
            'home_features.*.text' => '卖点说明',
            'home_features.*.label' => '卖点小标签',
            'products_hero_title' => '首屏标题',
            'products_hero_button_link' => '首屏按钮链接',
            'products_hero_image' => '首屏背景图',
            'quote_validity_days' => '报价有效期',
            'quote_logo' => 'PDF 报价单 Logo',
            'quote_bank_info' => '银行信息',
            'whatsapp_number' => 'WhatsApp 号码',
            'wechat_id' => '微信号',
            'wechat_qr' => '微信二维码',
            'chat_property_id' => '在线聊天账号 ID',
            'chat_widget_id' => 'Widget ID',
            'display_currencies' => '参考展示币种',
            'home_hero_badge' => '横幅小标签',
            'home_hero_subtitle' => '横幅副标题',
            'home_hero_button_text' => '横幅按钮文字',
            'home_sections' => '首页栏目',
            'products_hero_subtitle' => '首屏副标题',
            'products_hero_button_text' => '首屏按钮文字',
            'products_meta_title' => '产品中心 SEO 标题',
            'products_meta_keywords' => '产品中心关键词',
            'products_meta_description' => '产品中心 SEO 描述',
            'header_show_search' => '显示搜索框',
            'header_show_currency' => '显示币种切换',
            'footer_show_contact' => '显示联系方式',
            'footer_title_service' => '客户服务栏标题',
            'footer_title_company' => '关于公司栏标题',
            'footer_title_legal' => '条款政策栏标题',
            'seo_title_separator' => '标题分隔符',
            'seo_noindex' => '禁止搜索引擎收录整个网站',
            'whatsapp_greeting' => 'WhatsApp 开场白',
            'chat_provider' => '聊天服务',
            'quote_rounding' => '箱体数量取整',
            'quote_slogan' => 'PDF 页脚标语',
            'quote_price_term' => '价格条款',
            'quote_warranty' => '质保',
            'quote_payment_term' => '付款条款',
            'quote_lead_time' => '交期',
            'company_legal_name' => '公司全称（英文）',
            'company_tax_id' => '税号',
        ];
    }

    /**
     * 保存后回到的标签页。
     */
    public function tab(): string
    {
        $tab = $this->input('_tab');

        return is_string($tab) && array_key_exists($tab, self::TABS) ? $tab : 'basic';
    }

    /**
     * 要保存的设置值。只包含提交了的字段。
     *
     * @return array<string, mixed>
     */
    public function settingsData(): array
    {
        $data = $this->validated();
        unset($data['_tab']);

        // 复选框组：表单里有一个空值哨兵，全部取消也能提交
        foreach (['display_currencies', 'home_sections'] as $list) {
            if (array_key_exists($list, $data)) {
                $data[$list] = implode(',', array_values(array_unique(array_filter((array) $data[$list]))));
            }
        }

        // 通知邮箱：逗号、分号或换行隔开的都存成每行一个
        foreach (['lead_notification_emails', 'order_notification_email'] as $emails) {
            if (array_key_exists($emails, $data)) {
                $data[$emails] = implode("\n", EmailList::split($data[$emails]));
            }
        }

        if (array_key_exists('home_features', $data)) {
            $rows = [];

            foreach (array_values((array) $data['home_features']) as $row) {
                $rows[] = [
                    'label' => trim((string) ($row['label'] ?? '')),
                    'title' => trim((string) ($row['title'] ?? '')),
                    'text' => trim((string) ($row['text'] ?? '')),
                ];
            }

            $data['home_features'] = json_encode($rows, JSON_UNESCAPED_UNICODE);
        }

        foreach (['header_show_search', 'header_show_currency', 'footer_show_contact', 'seo_noindex'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = $data[$flag] ? '1' : '0';
            }
        }

        foreach (['quote_rounding' => 'nearest', 'chat_provider' => 'none', 'seo_title_separator' => 'pipe'] as $key => $default) {
            if (array_key_exists($key, $data)) {
                $data[$key] ??= $default;
            }
        }

        return $data;
    }
}
