<?php

namespace App\Support;

use App\Rules\EmailList;

/**
 * Where the shop's own notification e-mails go (店铺设置 → 邮件与安全 → 邮件通知).
 * Callers queue one mail per address.
 */
class Notifications
{
    /**
     * New inquiries and submitted quotations: 线索通知邮箱, else 联系邮箱, else the order addresses.
     *
     * @return list<string>
     */
    public static function leadRecipients(): array
    {
        $store = app(StoreSettings::class);

        return EmailList::split($store->get('lead_notification_emails'))
            ?: EmailList::split($store->get('contact_email'))
            ?: self::orderRecipients();
    }

    /**
     * New bank transfer orders, paid orders, payment reminders and auto-canceled orders: 订单通知邮箱
     * (a saved setting replaces SHOP_ORDER_NOTIFICATION_EMAIL at boot, see StoreSettings::applyToConfig). Empty = none.
     *
     * @return list<string>
     */
    public static function orderRecipients(): array
    {
        return EmailList::split(config('shop.order_notification_email'));
    }

    /**
     * Reply-To for e-mails to customers: 联系邮箱, else the first order address.
     */
    public static function customerReplyTo(): ?string
    {
        return EmailList::split(app(StoreSettings::class)->get('contact_email'))[0] ?? self::orderRecipients()[0] ?? null;
    }
}
