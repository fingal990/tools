<?php

namespace App\Support\Admin;

/**
 * 仪表盘「今日待办」里的一行。文字是后台显示用的中文。
 * 左边 title + detail；右边 meta（加粗）+ note（小字）。tone（danger 红 / warning 黄 / 空）给这一栏要提醒的那行字上色，
 * 哪一行由栏目的 toned 决定：询盘和报价是 meta（等了多久），订单是 note（付款截止）。
 */
final readonly class TodoItem
{
    /**
     * @param  'danger'|'warning'|''  $tone
     */
    public function __construct(
        public int $id,
        public string $url,
        public string $title,
        public ?string $detail,
        public string $meta,
        public ?string $note,
        public string $tone = '',
    ) {}
}
