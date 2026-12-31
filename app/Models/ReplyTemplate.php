<?php

namespace App\Models;

use Database\Factories\ReplyTemplateFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * 设置 → 回复模板：询盘和报价单详情页「回复客户」里可选的邮件（主题和纯文本正文，英文）。
 * 占位符（PLACEHOLDERS）在填进回复框和发送时替换，见 App\Services\Sales\ReplyComposer。
 */
#[Fillable(['name', 'subject', 'body', 'is_active', 'sort'])]
class ReplyTemplate extends Model
{
    /** @use HasFactory<ReplyTemplateFactory> */
    use HasFactory;

    /**
     * 占位符 => 编辑页上的说明。
     */
    public const PLACEHOLDERS = [
        '{customer_name}' => '客户姓名（询盘或报价单上填的姓名）',
        '{quote_number}' => '报价单号，例如 Q-20270118-0012（询盘没有报价单号，这个词和前面的空格会去掉）',
        '{salesperson}' => '发送人的名字（当前登录的管理员）',
        '{store_name}' => '店铺名称（店铺设置里的「店铺名称」）',
    ];

    /**
     * 回复框和列表的顺序：排序数字小的在前，一样时先建的在前。
     *
     * @param  Builder<ReplyTemplate>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    /**
     * 新模板默认的排序：排在现有模板后面。
     */
    public static function nextSort(): int
    {
        return (int) self::query()->max('sort') + 10;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }
}
