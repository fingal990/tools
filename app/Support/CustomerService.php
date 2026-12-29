<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Floating customer service buttons: WhatsApp, WeChat QR code, live chat
 * (Tawk.to or Crisp, loaded only when the visitor opens it) and an email form.
 * Accounts are set in the admin: 店铺设置 → 在线客服.
 */
class CustomerService
{
    public const PROVIDERS = ['none' => '不使用', 'tawk' => 'Tawk.to', 'crisp' => 'Crisp'];

    public function __construct(private StoreSettings $settings) {}

    /**
     * Digits only, as wa.me expects: "+86 133-0246" → "861330246".
     */
    public function whatsappNumber(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $this->settings->get('whatsapp_number'));

        return $digits !== '' ? $digits : null;
    }

    /**
     * wa.me link with a prefilled message; on a product page the product name is added.
     */
    public function whatsappUrl(?string $about = null): ?string
    {
        $number = $this->whatsappNumber();

        if (! $number) {
            return null;
        }

        $text = trim(implode(' ', array_filter([
            $this->settings->get('whatsapp_greeting') ?: 'Hello, I would like to know more about your LED displays.',
            $about ? "Product: {$about}" : null,
        ])));

        return "https://wa.me/{$number}?text=".rawurlencode($text);
    }

    public function wechatId(): ?string
    {
        return $this->settings->get('wechat_id') ?: null;
    }

    public function wechatQrUrl(): ?string
    {
        $path = $this->settings->get('wechat_qr');

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function hasWechat(): bool
    {
        return $this->wechatId() !== null || $this->wechatQrUrl() !== null;
    }

    /**
     * @return array{provider: string, property: string, widget: string}|null
     */
    public function chat(): ?array
    {
        $provider = (string) $this->settings->get('chat_provider');
        $property = (string) $this->settings->get('chat_property_id');

        if (! in_array($provider, ['tawk', 'crisp'], true) || $property === '') {
            return null;
        }

        return ['provider' => $provider, 'property' => $property, 'widget' => $this->settings->get('chat_widget_id') ?: 'default'];
    }
}
