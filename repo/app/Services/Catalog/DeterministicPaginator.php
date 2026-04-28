<?php

namespace App\Services\Catalog;

use Illuminate\Database\Eloquent\Builder;

class DeterministicPaginator
{
    public function paginate(Builder $query, array $sort, int $page, int $perPage): array
    {
        // sort is list of [column, direction]; always append id ASC tiebreaker for determinism
        $hasId = false;
        foreach ($sort as [$col, $dir]) {
            $query->orderBy($col, strtolower($dir) === 'desc' ? 'desc' : 'asc');
            if ($col === 'id') $hasId = true;
        }
        if (!$hasId) $query->orderBy('id', 'asc');

        $perPage = max(1, min(200, $perPage));
        $page = max(1, $page);

        $total = (clone $query)->toBase()->getCountForPagination();
        $items = $query->forPage($page, $perPage)->get();

        return [
            'data' => $items,
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => (int) ceil($total / $perPage),
        ];
    }
}
