<?php

namespace App\Services\Sales;

use App\Models\Admin;
use App\Models\ContactMessage;
use App\Models\Quote;
use App\Models\ReplyTemplate;

/**
 * 「回复客户」框里的内容：启用的回复模板（占位符换成这条线索和当前管理员的值）、默认主题，
 * 以及发送前替换管理员手写的占位符。
 */
final class ReplyComposer
{
    /**
     * 占位符 => 这条线索的值。询盘没有报价单号，值为空。
     *
     * @return array<string, string>
     */
    public function values(ContactMessage|Quote $lead, Admin $by): array
    {
        return [
            '{customer_name}' => trim((string) $lead->name),
            '{quote_number}' => $lead instanceof Quote ? (string) $lead->number : '',
            '{salesperson}' => trim((string) $by->name),
            '{store_name}' => (string) config('app.name'),
        ];
    }

    /**
     * 替换占位符。值为空时连同前面的一个空格一起去掉（「quotation {quote_number} for」→「quotation for」）。
     * 值以句号结尾、占位符后面紧跟句号时只留一个（「contacting {store_name}.」+「Co., Ltd.」不会变成「Ltd..」）。
     * 一次替换完，客户姓名里碰巧有占位符也不会再被替换。
     *
     * @param  array<string, string>  $values
     */
    public function fill(string $text, array $values): string
    {
        foreach (array_filter($values, fn (string $value) => $value === '') as $placeholder => $value) {
            $text = (string) preg_replace('/[ \t]?'.preg_quote($placeholder, '/').'/u', '', $text);
        }

        $replace = array_filter($values, fn (string $value) => $value !== '');
        foreach ($replace as $placeholder => $value) {
            if (str_ends_with($value, '.')) {
                // strtr 先匹配最长的键，「{store_name}.」优先于「{store_name}」
                $replace[$placeholder.'.'] = $value;
            }
        }

        return strtr($text, $replace);
    }

    /**
     * 回复框的模板下拉框：启用的模板，按排序。
     *
     * @return list<array{id: int, name: string, subject: string, body: string}>
     */
    public function templates(ContactMessage|Quote $lead, Admin $by): array
    {
        $values = $this->values($lead, $by);

        return ReplyTemplate::query()->where('is_active', true)->ordered()->get()
            ->map(fn (ReplyTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'subject' => $this->fill($template->subject, $values),
                'body' => $this->fill($template->body, $values),
            ])
            ->values()
            ->all();
    }

    /**
     * 不选模板时的主题。
     */
    public function defaultSubject(ContactMessage|Quote $lead): string
    {
        $store = (string) config('app.name');

        return $lead instanceof Quote
            ? "Re: {$store} quotation {$lead->number}"
            : 'Re: '.$store.($lead->product ? ' - '.$lead->product->name : '');
    }
}
