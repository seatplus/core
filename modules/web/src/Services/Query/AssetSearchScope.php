<?php

namespace Seatplus\Web\Services\Query;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Seatplus\Eveapi\Models\Assets\Asset;

class AssetSearchScope
{
    private ?string $search_query = null;

    public function __construct(array $request)
    {
        $this->search_query = $request['search'] ?? null;
    }

    public function __invoke(Builder|Asset $arg): bool
    {
        if (! $this->search_query) {
            return true;
        }

        if ($arg instanceof Builder) {
            return $this->handleBuilder($arg);
        }

        return $this->handleAsset($arg);
    }

    private function handleBuilder(Builder $query): bool
    {
        $query->where(function (Builder $query) {
            collect(str_getcsv($this->search_query, ' ', '"', escape: '\\'))->filter()
                // ilike, because the *_normalized columns keep the casing of the source.
                ->each(fn (string $term) => $query->orWhereAny([
                    'name_normalized',
                    'type_name_normalized',
                    'group_name_normalized',
                    'category_name_normalized',
                ], 'ilike', $term.'%'));
        });

        return true;
    }

    public function handleAsset(?Asset $item): bool
    {
        $terms = collect(str_getcsv($this->search_query, ' ', '"', escape: '\\'))
            ->filter()
            ->map(fn (string $term) => Str::lower($term))
            ->toArray();

        return collect([
            $item->name_normalized,
            $item->type_name_normalized,
            $item->group_name_normalized,
            $item->category_name_normalized,
        ])->filter()
            ->map(fn (string $name) => Str::lower($name))
            ->filter(fn (string $name) => Str::startsWith($name, $terms))
            ->isNotEmpty();

    }
}
