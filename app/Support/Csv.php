<?php

namespace App\Support;

/**
 * CSV 输出的公共处理：防止表格软件把单元格当成公式执行（CSV 注入）。
 */
final class Csv
{
    /**
     * 写一行。$numeric 里的列（金额、数量）原样输出，其余以 = + - @ 制表符或回车开头的值前面加 '。
     *
     * @param  resource  $out
     * @param  array<int|string, mixed>  $row
     * @param  list<int|string>  $numeric
     */
    public static function write($out, array $row, array $numeric = []): void
    {
        $cells = [];

        foreach ($row as $column => $value) {
            $value = (string) ($value ?? '');

            if (! in_array($column, $numeric, true) && preg_match('/^[=+\-@\t\r]/', $value)) {
                $value = "'".$value;
            }

            $cells[] = $value;
        }

        fputcsv($out, $cells, escape: '');
    }
}
