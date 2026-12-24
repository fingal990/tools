<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

#[Fillable(['parent_id', 'name'])]
class MediaFolder extends Model
{
    /**
     * @return BelongsTo<MediaFolder, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(MediaFolder::class, 'parent_id');
    }

    /**
     * @return HasMany<MediaFolder, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(MediaFolder::class, 'parent_id')->orderBy('name');
    }

    /**
     * @return HasMany<MediaFile, $this>
     */
    public function files(): HasMany
    {
        return $this->hasMany(MediaFile::class);
    }

    /**
     * From the top-level folder down to this one, for breadcrumbs.
     *
     * @return Collection<int, MediaFolder>
     */
    public function trail(): Collection
    {
        $trail = collect([$this]);
        $parent = $this->parent;

        while ($parent && ! $trail->contains('id', $parent->id)) {
            $trail->prepend($parent);
            $parent = $parent->parent;
        }

        return $trail;
    }

    /**
     * "Products / Jackets".
     */
    public function fullName(): string
    {
        return $this->trail()->pluck('name')->implode(' / ');
    }

    /**
     * All folders as id => "Parent / Child", sorted, for "move to" lists.
     *
     * @return array<int, string>
     */
    public static function options(): array
    {
        $folders = static::query()->get()->keyBy('id');

        $label = function (MediaFolder $folder) use ($folders): string {
            $names = [$folder->name];
            $seen = [$folder->id];
            $parent = $folders->get($folder->parent_id);

            while ($parent && ! in_array($parent->id, $seen, true)) {
                array_unshift($names, $parent->name);
                $seen[] = $parent->id;
                $parent = $folders->get($parent->parent_id);
            }

            return implode(' / ', $names);
        };

        return $folders->map($label)->sort(SORT_NATURAL | SORT_FLAG_CASE)->all();
    }
}
