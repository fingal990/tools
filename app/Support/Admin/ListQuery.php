<?php

namespace App\Support\Admin;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * 后台列表的搜索、筛选、排序和分页。只接受白名单里的字段，查询参数原样保留到分页链接里。
 *
 *   $rates = ListQuery::for(TaxRate::query(), $request)
 *       ->search(['name', 'country_code', 'state'])
 *       ->sorts(['country' => 'country_code', 'rate' => 'rate'], default: 'country')
 *       ->paginate();
 *
 * @template TModel of \Illuminate\Database\Eloquent\Model
 */
class ListQuery
{
    private string $sortKey = '';

    private string $sortDirection = 'asc';

    /**
     * @param  Builder<TModel>  $query
     */
    private function __construct(private Builder $query, private Request $request) {}

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<T>  $query
     * @return self<T>
     */
    public static function for(Builder $query, Request $request): self
    {
        return new self($query, $request);
    }

    /**
     * 关键词（参数 q）模糊匹配任意一列；也可以传自定义闭包。
     *
     * @param  list<string>|Closure(Builder<TModel>, string): void  $columns
     * @return $this
     */
    public function search(array|Closure $columns): static
    {
        $term = trim((string) $this->request->query('q', ''));

        if ($term === '') {
            return $this;
        }

        if ($columns instanceof Closure) {
            $columns($this->query, $term);

            return $this;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        $this->query->where(function (Builder $query) use ($columns, $like): void {
            foreach ($columns as $column) {
                $query->orWhere($column, 'like', $like);
            }
        });

        return $this;
    }

    /**
     * 参数有值时才执行筛选。
     *
     * @param  Closure(Builder<TModel>, mixed): void  $apply
     * @return $this
     */
    public function filter(string $param, Closure $apply): static
    {
        $value = $this->request->query($param);

        if ($value !== null && $value !== '' && $value !== []) {
            $apply($this->query, $value);
        }

        return $this;
    }

    /**
     * 排序：参数 sort=键名，dir=asc|desc。值可以是列名或闭包。
     *
     * @param  array<string, string|Closure(Builder<TModel>, string): void>  $allowed
     * @return $this
     */
    public function sorts(array $allowed, string $default, string $defaultDirection = 'asc'): static
    {
        $key = (string) $this->request->query('sort', $default);
        $direction = strtolower((string) $this->request->query('dir', $key === $default ? $defaultDirection : 'asc'));

        if (! array_key_exists($key, $allowed)) {
            $key = $default;
            $direction = $defaultDirection;
        }

        $direction = $direction === 'desc' ? 'desc' : 'asc';
        $this->sortKey = $key;
        $this->sortDirection = $direction;

        $sort = $allowed[$key];
        $sort instanceof Closure ? $sort($this->query, $direction) : $this->query->orderBy($sort, $direction);

        // 排序值相同时按 ID 保持稳定顺序，避免翻页时重复或漏掉记录。
        $this->query->orderBy($this->query->getModel()->getQualifiedKeyName(), $direction);

        return $this;
    }

    /**
     * @return LengthAwarePaginator<int, TModel>
     */
    public function paginate(int $perPage = 20): LengthAwarePaginator
    {
        return $this->query->paginate($perPage)->withQueryString();
    }

    /**
     * @return Builder<TModel>
     */
    public function query(): Builder
    {
        return $this->query;
    }

    public function sortKey(): string
    {
        return $this->sortKey;
    }

    public function sortDirection(): string
    {
        return $this->sortDirection;
    }
}
