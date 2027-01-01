<?php

namespace App\Support\Sales;

use Carbon\CarbonInterface;

/**
 * 往来记录里的一条：询盘、报价单或订单。文字是后台显示用的中文。
 */
final readonly class TimelineEntry
{
    /**
     * @param  'inquiry'|'quote'|'order'  $type
     */
    public function __construct(
        public string $type,
        public ?CarbonInterface $at,
        public string $title,
        public ?string $detail,
        public string $statusLabel,
        public string $statusColor,
        public ?string $assignee,
        public ?string $amount,
        public string $url,
    ) {}
}
