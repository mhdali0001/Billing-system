<?php

namespace App\Http\Presenters;

/**
 * يحوّل نتائج FinanceReport (التي تحمل نماذج Eloquent كاملة) إلى مصفوفات صغيرة لصفحات Vue.
 */
final class ReportPresenter
{
    /**
     * @param  array{rows: \Illuminate\Support\Collection<int, array<string, mixed>>, general_expenses: float, salaries: float}  $byShop
     * @return array<string, mixed>
     */
    public static function byShop(array $byShop): array
    {
        return [
            'rows' => $byShop['rows']->map(fn (array $row) => [
                ...$row,
                'shop' => [
                    'id' => $row['shop']->id,
                    'name' => $row['shop']->name,
                    'is_active' => (bool) $row['shop']->is_active,
                ],
            ])->values(),
            'general_expenses' => $byShop['general_expenses'],
            'salaries' => $byShop['salaries'],
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $rows
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function bySeller($rows)
    {
        return $rows->map(fn (array $row) => [
            ...$row,
            'user' => $row['user'] ? ['id' => $row['user']->id, 'name' => $row['user']->name] : null,
        ])->values();
    }
}
