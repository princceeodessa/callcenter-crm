<?php

namespace App\Support\Sales;

use App\Models\Deal;
use App\Models\OwnerBalance as Entry;
use App\Models\User;
use Carbon\Carbon;

/**
 * «Вложения и поставщики» — блок сводки кроссовок за всё время (30.11.2026).
 * Вложено и расчёты с поставщиками (вернули / должны за непришедший и бракованный товар) в CRM не ведутся —
 * их вносят владелец или руководитель; продажи за весь период CRM считает сама: все продажи, списанные со склада
 * (как выручка сводки), возвраты в них не входят.
 */
class OwnerBalance
{
    public const LINES = [
        'invested' => 'Вложено за всё время',
        'refund_grey' => 'Вернули за отсутствие серого товара',
        'refund_defect' => 'Вернули за брак товара',
        'owed_white' => 'Должны за отсутствие белого товара',
        'owed_grey' => 'Должны за отсутствие серого товара',
    ];

    /** Подписи строк внутри плиток «Вернули» / «Должны» */
    public const SHORT = [
        'refund_grey' => 'нет серого товара',
        'refund_defect' => 'брак товара',
        'owed_white' => 'нет белого товара',
        'owed_grey' => 'нет серого товара',
    ];

    public const REFUNDS = ['refund_grey', 'refund_defect'];

    public const OWED = ['owed_white', 'owed_grey'];

    private const HISTORY = 12;

    /** Кто может менять цифры: владелец и руководитель — те, кому открыта сводка */
    public static function manages(?User $user): bool
    {
        return $user !== null && in_array($user->role, ['sneaker_owner', 'sneaker_head'], true);
    }

    public static function current(int $accountId): ?Entry
    {
        return Entry::withoutGlobalScopes()->where('account_id', $accountId)->orderByDesc('id')->first();
    }

    /** Значения строки: все ключи LINES, сумма или null */
    public static function values(?Entry $e): array
    {
        $out = [];
        foreach (array_keys(self::LINES) as $k) {
            $v = $e?->values[$k] ?? null;
            $out[$k] = $v === null || $v === '' ? null : round((float) $v, 2);
        }

        return $out;
    }

    public static function summary(int $accountId): array
    {
        $rows = Entry::withoutGlobalScopes()->where('account_id', $accountId)
            ->with('user:id,name')->orderByDesc('id')->limit(self::HISTORY + 1)->get();
        $cur = $rows->first();
        $values = self::values($cur);
        $sum = function (array $keys) use ($values) {
            $known = array_filter(array_map(fn ($k) => $values[$k], $keys), fn ($v) => $v !== null);

            return $known ? array_sum($known) : null;
        };

        $sales = Deal::withoutGlobalScopes()->where('account_id', $accountId)->whereNotNull('stock_deducted_at')
            ->selectRaw('count(*) as n, coalesce(sum(amount), 0) as total, min(stock_deducted_at) as since')->first();
        $salesTotal = round((float) ($sales->total ?? 0), 2);
        $invested = $values['invested'];

        // история: что поменялось относительно предыдущего сохранения
        $history = [];
        foreach ($rows->take(self::HISTORY) as $i => $row) {
            $v = self::values($row);
            $prev = isset($rows[$i + 1]) ? self::values($rows[$i + 1]) : null;
            $history[] = [
                'at' => $row->created_at,
                'by' => $row->user?->name,
                'note' => $row->note,
                'values' => $v,
                'changed' => $prev === null ? [] : array_keys(array_filter($v, fn ($x, $k) => $x !== $prev[$k], ARRAY_FILTER_USE_BOTH)),
            ];
        }

        return [
            'values' => $values,
            'refunds' => $sum(self::REFUNDS),
            'owed' => $sum(self::OWED),
            'sales' => $salesTotal,
            'sales_count' => (int) ($sales->n ?? 0),
            'sales_since' => $sales?->since ? Carbon::parse($sales->since) : null,
            'sales_share' => $invested > 0 ? $salesTotal / $invested * 100 : null,
            'updated_at' => $cur?->created_at,
            'updated_by' => $cur?->user?->name,
            'note' => $cur?->note,
            'history' => $history,
        ];
    }

    /**
     * Сумма из поля формы: «14 119 640», «14119640,50», «668 484 ₽», «26895 руб.» → число; пусто → null; не сумма → false.
     */
    public static function parse(mixed $raw): float|null|false
    {
        if ($raw === null || is_array($raw)) {
            return $raw === null ? null : false;
        }
        $s = preg_replace('/[\s\x{00A0}\x{202F}]+/u', '', (string) $raw);
        $s = preg_replace('/(₽|руб\.?|р\.?)$/iu', '', $s);
        if ($s === '') {
            return null;
        }
        $s = str_replace(',', '.', $s);
        if (! preg_match('/^\d{1,11}(\.\d{1,2})?$/', $s)) {
            return false;
        }

        return round((float) $s, 2);
    }

    /** Значение для поля формы: 14119640 → «14 119 640», 0,5 → «0,50» */
    public static function input(?float $v): string
    {
        if ($v === null) {
            return '';
        }

        return number_format($v, fmod($v, 1.0) == 0.0 ? 0 : 2, ',', ' ');
    }
}
