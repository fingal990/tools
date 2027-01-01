<?php

namespace App\Support\Sales;

/**
 * 回复速度的计算和写法（仪表盘「今日待办」）：线索等了多久、近 30 天首次回复的中位数。输入都是秒数。
 */
final class ResponseTime
{
    /**
     * 中位数（秒）：从小到大排好，取中间一个；偶数个取中间两个的平均，四舍五入到秒。没有数据时 null。
     *
     * @param  list<int|float>  $seconds
     */
    public static function median(array $seconds): ?int
    {
        if ($seconds === []) {
            return null;
        }

        sort($seconds);
        $middle = intdiv(count($seconds), 2);

        return (int) round(count($seconds) % 2 === 1 ? $seconds[$middle] : ($seconds[$middle - 1] + $seconds[$middle]) / 2);
    }

    /**
     * 「2 小时 30 分钟」「45 分钟」「不到 1 分钟」，超过一天也按小时写；没有数据时「—」。
     */
    public static function format(?int $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $minutes = intdiv(max(0, $seconds), 60);
        if ($minutes < 60) {
            return $minutes < 1 ? '不到 1 分钟' : $minutes.' 分钟';
        }

        return intdiv($minutes, 60).' 小时'.($minutes % 60 > 0 ? ' '.($minutes % 60).' 分钟' : '');
    }

    /**
     * 列表里的等待时间，只写最大的单位：「45 分钟」「30 小时」「3 天」。两天以内按小时写，和「超过 24 小时标红」对得上。
     */
    public static function short(int $seconds): string
    {
        $minutes = intdiv(max(0, $seconds), 60);

        return match (true) {
            $minutes < 1 => '不到 1 分钟',
            $minutes < 60 => $minutes.' 分钟',
            $minutes < 48 * 60 => intdiv($minutes, 60).' 小时',
            default => intdiv($minutes, 24 * 60).' 天',
        };
    }
}
