<?php

namespace Tests\Feature\Admin;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * 后台页面的统一写法，扫描 resources/views/admin 下的模板（不需要数据库）。
 * 还没改完的页面放在白名单里；改好一个就从名单里删掉，名单只能变短。
 */
class AdminUiConventionsTest extends TestCase
{
    /** 规则 A：页面左对齐铺满，不用 mx-auto + max-w-3xl…7xl 把整页居中。 */
    private const CENTERED_PAGES = [];

    /** 规则 B：删除统一用 x-admin.delete-button（列表）或 x-admin.delete-form（编辑页），不在页面里手写 DELETE 表单。 */
    private const HAND_WRITTEN_DELETE_FORMS = [];

    /** 规则 C：管理员看得到的文字里不出现开发术语（服务器变量名、命令行命令、代码仓库里的文档路径）。 */
    private const DEVELOPER_JARGON = [];

    /** 规则 C 查找的写法。.env 和 SMTP 可以放在括号里给技术人员看，所以不在这里。 */
    private const JARGON = '/\bAPP_(?:KEY|ENV)\b|php artisan|queue:work|schedule:run|\bdocs\//';

    private const RULES = [
        'centered-page' => [
            'allowlist' => self::CENTERED_PAGES,
            'constant' => 'CENTERED_PAGES',
            'fix' => '页面要左对齐铺满：去掉 mx-auto max-w-*（外层用 w-full）。小的内部元素可以继续用 max-w-md 之类。',
        ],
        'delete-form' => [
            'allowlist' => self::HAND_WRITTEN_DELETE_FORMS,
            'constant' => 'HAND_WRITTEN_DELETE_FORMS',
            'fix' => "删除改用 <x-admin.delete-form id=\"…\" :action=\"…\" />（放在主表单外面，按钮交给 x-admin.form-actions 的 delete-form）或列表里的 <x-admin.delete-button />，不要在页面里写 @method('DELETE')。",
        ],
        'developer-jargon' => [
            'allowlist' => self::DEVELOPER_JARGON,
            'constant' => 'DEVELOPER_JARGON',
            'fix' => '用店主看得懂的话说明要做什么，例如「需要技术人员在服务器配置文件（.env）里修改」。不要写 APP_KEY / APP_ENV、php artisan 等命令，也不要指向 docs/ 里的文档（管理员打不开），把要点直接写在页面上。',
        ],
    ];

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
        $new = array_diff_key(self::violations($rule), array_flip(self::RULES[$rule]['allowlist']));

        $this->assertSame([], $new, sprintf(
            "这些后台模板违反了规则「%s」：\n%s\n怎么改：%s",
            $rule,
            implode("\n", array_map(fn (string $file, array $lines) => "  {$file}:".implode(',', $lines), array_keys($new), $new)),
            self::RULES[$rule]['fix'],
        ));
    }

    #[DataProvider('rules')]
    public function test_the_allowlist_only_shrinks(string $rule): void
    {
        $fixed = array_values(array_diff(self::RULES[$rule]['allowlist'], array_keys(self::violations($rule))));

        $this->assertSame([], $fixed, sprintf(
            "这些文件已经符合规则「%s」（或者已经不存在），请把它们从 %s::%s 里删掉：\n  %s",
            $rule,
            self::class,
            self::RULES[$rule]['constant'],
            implode("\n  ", $fixed),
        ));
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
