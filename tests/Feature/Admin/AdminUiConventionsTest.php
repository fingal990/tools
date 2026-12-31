<?php

namespace Tests\Feature\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 后台页面的统一写法，扫描 resources/views/admin 下的模板（不需要数据库）。
 * 规则 A：页面左对齐铺满，不用 mx-auto + max-w-3xl…7xl 把整页居中。
 * 规则 B：删除统一用 x-admin.delete-button（列表）或 x-admin.delete-form（编辑页），不在页面里手写 DELETE 表单。
 * 规则 C：管理员看得到的文字里不出现开发术语（服务器变量名、命令行命令、代码仓库里的文档路径）。
 * 规则 D：各模块的新建/编辑页（EDIT_PAGES）用 x-admin.edit-page 布局，带 label 的输入组件都写英文名 en。
 */
class AdminUiConventionsTest extends TestCase
{
    /** 规则 C 查找的写法。.env 和 SMTP 可以放在括号里给技术人员看，所以不在这里。 */
    private const JARGON = '/\bAPP_(?:KEY|ENV)\b|php artisan|queue:work|schedule:run|\bdocs\//';

    private const RULES = [
        'centered-page' => [
            'fix' => '页面要左对齐铺满：去掉 mx-auto max-w-*（外层用 w-full）。小的内部元素可以继续用 max-w-md 之类。',
        ],
        'delete-form' => [
            'fix' => "删除改用 <x-admin.delete-form id=\"…\" :action=\"…\" />（放在主表单外面，按钮交给 x-admin.edit-page 或 x-admin.form-actions 的 delete-form）或列表里的 <x-admin.delete-button />，不要在页面里写 @method('DELETE')。",
        ],
        'developer-jargon' => [
            'fix' => '用店主看得懂的话说明要做什么，例如「需要技术人员在服务器配置文件（.env）里修改」。不要写 APP_KEY / APP_ENV、php artisan 等命令，也不要指向 docs/ 里的文档（管理员打不开），把要点直接写在页面上。',
        ],
    ];

    /** 规则 D 检查的新建/编辑页：resources/views/admin/{模块}/form.blade.php。 */
    private const EDIT_PAGES = [
        'categories', 'spec-templates', 'brands', 'customers', 'coupons', 'banners', 'project-cases', 'roles',
        'pages', 'blog-posts', 'blog-categories', 'shipping-zones', 'tax-rates', 'admins', 'roles',
    ];

    /** 还没改成 x-admin.edit-page 的页面。只能删不能加：页面改好后从这里删掉（已经符合规则还留在这里，测试会失败）。 */
    private const EDIT_PAGES_NOT_MIGRATED = [
        'spec-templates', 'brands', 'customers', 'coupons', 'banners', 'project-cases', 'roles',
        'pages', 'blog-posts', 'blog-categories', 'shipping-zones', 'tax-rates', 'admins', 'roles',
    ];

    /** 规则 D：带 label 时必须同时写 en 的输入组件。 */
    private const LABELLED_INPUTS = 'input|select|combobox|textarea|money|switch|media-picker|sort-input|field';

    private const EDIT_PAGE_FIX = '页面改用 <x-admin.edit-page …>：左边的字段放进 <x-admin.form-section> 卡片，保存、取消和删除按钮由 edit-page 输出'
        .'（不再用 x-admin.form-actions、x-admin.settings-panel、x-admin.settings-group）；带 label 的输入组件加上英文名，'
        .'例如 label="网址名称" en="URL Slug"。改好的页面从 EDIT_PAGES_NOT_MIGRATED 里删掉。用法见 resources/views/components/admin/edit-page.blade.php 顶部的注释。';

    /**
     * @return iterable<string, array{string}>
     */
    public static function rules(): iterable
    {
        foreach (array_keys(self::RULES) as $rule) {
            yield $rule => [$rule];
        }
    }

    #[DataProvider('rules')]
    public function test_admin_views_follow_the_rule(string $rule): void
    {
        $found = self::violations($rule);

        $this->assertSame([], $found, sprintf(
            "这些后台模板违反了规则「%s」：\n%s\n怎么改：%s",
            $rule,
            implode("\n", array_map(fn (string $file, array $lines) => "  {$file}:".implode(',', $lines), array_keys($found), $found)),
            self::RULES[$rule]['fix'],
        ));
    }

    public function test_edit_pages_use_the_shared_layout(): void
    {
        $root = dirname(__DIR__, 3);
        $problems = [];

        foreach (self::EDIT_PAGES as $module) {
            $file = "resources/views/admin/{$module}/form.blade.php";
            $found = self::editPageProblems(file_get_contents("{$root}/{$file}"));
            $allowlisted = in_array($module, self::EDIT_PAGES_NOT_MIGRATED, true);

            if ($allowlisted && $found === []) {
                $problems[] = "  {$file}：已经符合规则，把 '{$module}' 从 EDIT_PAGES_NOT_MIGRATED 里删掉";
            } elseif (! $allowlisted) {
                array_push($problems, ...array_map(fn (string $problem) => "  {$file}{$problem}", $found));
            }
        }

        $this->assertSame([], $problems, sprintf("这些新建/编辑页违反了规则「edit-page」：\n%s\n怎么改：%s", implode("\n", $problems), self::EDIT_PAGE_FIX));
    }

    /**
     * 规则 D 在一个页面里发现的问题，每条以「:行号 说明」或「：说明」开头。
     *
     * @return list<string>
     */
    private static function editPageProblems(string $source): array
    {
        // 去掉 {{-- 注释 --}}（换成同样长度的空格，行号不变），注释里的用法示例不算
        $source = preg_replace_callback('/\{\{--.*?--\}\}/s', fn (array $m) => preg_replace('/[^\n]/', ' ', $m[0]), $source);
        $line = fn (int $offset) => substr_count($source, "\n", 0, $offset) + 1;
        $problems = [];

        if (! str_contains($source, '<x-admin.edit-page')) {
            $problems[] = '：没有用 <x-admin.edit-page>';
        }

        preg_match_all('/<x-admin\.(form-actions|settings-panel|settings-group)\b/', $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[1] as [$component, $offset]) {
            $problems[] = ":{$line($offset)} 用了 x-admin.{$component}";
        }

        preg_match_all('/<x-admin\.('.self::LABELLED_INPUTS.')(?=[\s\/>])/', $source, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $i => [, $offset]) {
            // 属性名：去掉引号里的值（值里可能有 > 和 ->）
            $attributes = preg_replace('/"[^"]*"|\'[^\']*\'/', '""', self::tagAt($source, $offset));
            if (preg_match('/\s:?label=/', $attributes) && ! preg_match('/\s:?en=/', $attributes)) {
                $problems[] = ":{$line($offset)} <x-admin.{$matches[1][$i][0]}> 有 label 没有 en";
            }
        }

        return $problems;
    }

    /**
     * 从 offset 处的 < 到这个标签结束的 >（跳过引号里的 >，例如 :value="$category->name"）。
     */
    private static function tagAt(string $source, int $offset): string
    {
        $quote = null;
        for ($i = $offset, $length = strlen($source); $i < $length; $i++) {
            $char = $source[$i];
            if ($quote !== null) {
                $quote = $char === $quote ? null : $quote;
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '>') {
                return substr($source, $offset, $i - $offset + 1);
            }
        }

        return substr($source, $offset);
    }

    /**
     * 违反规则的文件（相对项目根目录）=> 行号。
     *
     * @return array<string, list<int>>
     */
    private static function violations(string $rule): array
    {
        $root = dirname(__DIR__, 3);
        $found = [];

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/resources/views/admin', \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $source = file_get_contents($file->getPathname());
            $lines = array_map(
                fn (int $offset) => substr_count($source, "\n", 0, $offset) + 1,
                match ($rule) {
                    'centered-page' => self::centeredOffsets($source),
                    'delete-form' => self::deleteMethodOffsets($source),
                    'developer-jargon' => self::jargonOffsets($source),
                },
            );

            if ($lines !== []) {
                $found[substr($file->getPathname(), strlen($root) + 1)] = $lines;
            }
        }

        ksort($found);

        return $found;
    }

    /**
     * class="…" 里同时有 mx-auto 和 max-w-3xl…7xl（可带 sm: 之类的前缀）。
     *
     * @return list<int>
     */
    private static function centeredOffsets(string $source): array
    {
        preg_match_all('/\bclass\s*=\s*"([^"]*)"/', $source, $matches, PREG_OFFSET_CAPTURE);

        $offsets = [];
        foreach ($matches[1] as [$classes, $offset]) {
            $tokens = preg_split('/\s+/', $classes, -1, PREG_SPLIT_NO_EMPTY);
            $centered = preg_grep('/^([\w-]+:)*mx-auto$/', $tokens) !== [];
            $wide = preg_grep('/^([\w-]+:)*max-w-[3-7]xl$/', $tokens) !== [];

            if ($centered && $wide) {
                $offsets[] = $offset;
            }
        }

        return $offsets;
    }

    /**
     * @return list<int>
     */
    private static function deleteMethodOffsets(string $source): array
    {
        preg_match_all('/@method\(\s*[\'"]DELETE[\'"]\s*\)/i', $source, $matches, PREG_OFFSET_CAPTURE);

        return array_column($matches[0], 1);
    }

    /**
     * 去掉 {{-- 注释 --}} 和 @php … @endphp 代码块（换成同样长度的空格，行号不变）后剩下的开发术语。
     *
     * @return list<int>
     */
    private static function jargonOffsets(string $source): array
    {
        $visible = preg_replace_callback(
            '/\{\{--.*?--\}\}|@php\b(?!\s*\().*?@endphp/s',
            fn (array $m) => preg_replace('/[^\n]/', ' ', $m[0]),
            $source,
        );
        preg_match_all(self::JARGON, $visible, $matches, PREG_OFFSET_CAPTURE);

        return array_column($matches[0], 1);
    }
}
