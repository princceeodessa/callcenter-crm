<?php

namespace App\Support\Sales;

use App\Models\CashHandover;
use App\Models\Deal;
use App\Models\GiftCertificateSale;
use App\Models\ShopExpense;
use App\Models\StockWriteoff;
use Carbon\Carbon;
use Carbon\CarbonInterface;

/**
 * «Касса» кроссовок (07.12.2026, Глеб: «в конце недели передаю Рустаму деньги, он спрашивает, откуда эта сумма; нужно окно:
 * сколько денег в кассе — раздельно себестоимость и прибыль — и за какие позиции, а когда передаю деньги — обнулялось»).
 *
 * Решения пользователя 07.12: в кассу идут ВСЕ продажи (наличные, переводы, карта), траты «из кассы» вычитаются.
 * Касса — с последней передачи денег (cash_handovers.handed_at), первая — с START. К передаче:
 *   остаток после прошлой передачи + деньги за проданные пары (кроме части, оплаченной сертификатом: деньги за него получены
 *   раньше) + проданные сертификаты − сдача с сертификатов − обналиченные сертификаты − возвраты покупателям − траты из кассы.
 * Себестоимость и прибыль — проданных пар (как в «Продажах за день»); закупа нет — пара в «без закупа».
 */
class CashBox
{
    /** Глеб: «скопились деньги со вторника 01.12.2026» — касса до первой передачи считается с этого дня */
    public const START = '2026-12-01 00:00:00';

    public const METHODS = ['cash' => 'Наличные', 'transfer' => 'Перевод', 'card' => 'Карта', 'certificate' => 'Сертификат', '' => 'Не указано'];

    public static function last(int $accountId): ?CashHandover
    {
        return CashHandover::withoutGlobalScopes()->where('account_id', $accountId)->orderByDesc('handed_at')->orderByDesc('id')->first();
    }

    /** Текущая касса: с последней передачи (или START) по сейчас */
    public static function current(int $accountId, ?CarbonInterface $now = null): array
    {
        $last = self::last($accountId);
        $from = $last ? $last->handed_at->copy() : Carbon::parse(self::START);
        $carry = $last ? round((float) $last->expected - (float) $last->amount, 2) : 0.0;

        return self::state($accountId, $from, Carbon::instance($now ?? now()), $carry);
    }

    /** Касса за прошлую передачу — что в неё вошло */
    public static function forHandover(CashHandover $h): array
    {
        return self::state((int) $h->account_id, $h->from_at->copy(), $h->handed_at->copy(), (float) $h->carry);
    }

    public static function state(int $accountId, CarbonInterface $from, CarbonInterface $to, float $carry = 0.0): array
    {
        $deals = Deal::withoutGlobalScopes()->where('account_id', $accountId)->whereNotNull('stock_deducted_at')
            ->where('stock_deducted_at', '>=', $from)->where('stock_deducted_at', '<', $to)
            ->with(['warehouseItem:id,brand,model,size,avg_cost', 'responsible:id,name'])
            ->orderBy('stock_deducted_at')->orderBy('id')->get();

        $byMethod = array_fill_keys(array_keys(self::METHODS), 0.0);
        $sales = $deals->map(function (Deal $d) use (&$byMethod) {
            $amount = round((float) ($d->amount ?? 0), 2);
            $qty = max(1, (int) $d->sold_quantity);
            $isCert = $d->payment_method === 'certificate';
            // часть, оплаченная сертификатом: деньги за него касса получила, когда его продали
            $byCert = $isCert ? min($amount, round((float) ($d->cert_value ?? 0), 2)) : 0.0;
            $money = round($amount - $byCert, 2);
            $method = $isCert ? (string) ($d->pay_extra_method ?? '') : (string) ($d->payment_method ?? '');
            $byMethod[array_key_exists($method, self::METHODS) ? $method : ''] += $money;
            $unit = $d->unit_cost_basis;
            $cost = $unit !== null ? round((float) $unit * $qty, 2) : null;

            return [
                'id' => $d->id,
                'at' => $d->stock_deducted_at,
                'name' => $d->warehouseItem?->display_name ?? (trim((string) preg_replace('/^Продажа(?: \(1С\))?:\s*/u', '', (string) $d->title)) ?: 'Без названия'),
                'qty' => $qty,
                'amount' => $amount,
                'cert' => $byCert,
                'money' => $money,
                'change' => $isCert ? GiftCertificates::change($d) : 0.0,
                'payment' => $d->payment_method,
                'pay_label' => GiftCertificates::dealLabel($d),
                'cost' => $cost,
                'profit' => $cost !== null ? round($amount - $cost, 2) : null,
                'seller' => $d->responsible?->name,
                'outside_1c' => (bool) $d->white_outside_1c,
                'tiny' => $amount > 0 && $amount < 10,   // продажа за 1 ₽ — Глеб 07.12.2026: «это пары, которые взял Рустам»
            ];
        })->values()->all();

        $journal = fn () => GiftCertificateSale::withoutGlobalScopes()->where('account_id', $accountId)->active()
            ->where('sold_at', '>=', $from)->where('sold_at', '<', $to);
        $certSold = (float) $journal()->sales()->sum('amount');
        $certCashed = (float) $journal()->cashouts()->sum('amount');

        // возвраты покупателям: продажа была до этой кассы, вернули — деньги отдали из кассы
        $returns = Deal::withoutGlobalScopes()->where('account_id', $accountId)->whereNotNull('returned_at')
            ->where('returned_at', '>=', $from)->where('returned_at', '<', $to)
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '<', $from))
            ->with('warehouseItem:id,brand,model,size')->get()
            ->map(fn (Deal $d) => ['id' => $d->id, 'at' => $d->returned_at, 'name' => $d->warehouseItem?->display_name ?? $d->title,
                'amount' => round((float) ($d->amount ?? 0) - ($d->payment_method === 'certificate' ? min((float) $d->amount, (float) $d->cert_value) : 0), 2)])
            ->values()->all();

        // траты «из кассы» — по моменту, когда их внесли (касса обнуляется посреди дня)
        $expenses = ShopExpense::withoutGlobalScopes()->where('account_id', $accountId)->where('paid_from', 'cash')
            ->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->with('user:id,name')->orderBy('created_at')->get()
            ->map(fn (ShopExpense $e) => ['id' => $e->id, 'at' => $e->created_at, 'spent_on' => $e->spent_on, 'description' => $e->description,
                'amount' => round((float) $e->amount, 2), 'who' => $e->user?->name])
            ->values()->all();

        // списано без продажи (07.12.2026) — денег за эти пары нет, в сумму к передаче не входят; для сведения
        $writeoffs = StockWriteoff::withoutGlobalScopes()->where('account_id', $accountId)->whereNull('cancelled_at')
            ->where('written_at', '>=', $from)->where('written_at', '<', $to)
            ->with(['item:id,brand,model,size', 'user:id,name'])->orderBy('written_at')->get()
            ->map(fn (StockWriteoff $w) => ['id' => $w->id, 'at' => $w->written_at, 'name' => $w->item?->display_name ?? 'Пара удалена со склада',
                'qty' => (int) $w->quantity, 'reason' => $w->reason_label, 'note' => $w->note, 'cost' => $w->cost, 'who' => $w->user?->name])
            ->values()->all();

        $col = collect($sales);
        $money = round((float) $col->sum('money'), 2);
        $change = round((float) $col->sum('change'), 2);
        $refunds = round((float) collect($returns)->sum('amount'), 2);
        $spent = round((float) collect($expenses)->sum('amount'), 2);
        $known = $col->whereNotNull('cost');

        return [
            'from' => $from,
            'to' => $to,
            'carry' => round($carry, 2),
            'sales' => $sales,
            'returns' => $returns,
            'expenses' => $expenses,
            'writeoffs' => $writeoffs,
            'by_method' => array_filter($byMethod, fn ($v) => abs($v) >= 0.01),
            'totals' => [
                'count' => count($sales),
                'pairs' => (int) $col->sum('qty'),
                'revenue' => round((float) $col->sum('amount'), 2),
                'cert' => round((float) $col->sum('cert'), 2),
                'money' => $money,
                'cost' => round((float) $known->sum('cost'), 2),
                'profit' => round((float) $known->sum('profit'), 2),
                'no_cost' => $col->whereNull('cost')->count(),
                'no_cost_sum' => round((float) $col->whereNull('cost')->sum('amount'), 2),
                'cert_sold' => round($certSold, 2),
                'cert_cashed' => round($certCashed, 2),
                'change' => $change,
                'refunds' => $refunds,
                'expenses' => $spent,
                'to_hand' => round($carry + $money + $certSold - $certCashed - $change - $refunds - $spent, 2),
                'tiny' => $col->where('tiny', true)->count(),
            ],
        ];
    }

    /** Отменить передачу — руководитель и владелец, только последнюю (касса снова считается с прошлой) */
    public static function manages(\App\Models\User $user): bool
    {
        return in_array($user->role, ['sneaker_head', 'sneaker_owner'], true);
    }
}
