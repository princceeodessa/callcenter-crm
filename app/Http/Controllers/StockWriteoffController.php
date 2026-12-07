<?php

namespace App\Http\Controllers;

use App\Models\StockWriteoff;
use App\Models\WarehouseItem;
use App\Services\Warehouse\WarehouseService;
use App\Support\Sales\CashBox;
use App\Support\Ui\Sneakers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * «Списать без продажи» (07.12.2026, Глеб): возврат поставщику, взял Рустам, подарок / бартер — пара уходит со склада,
 * в продажи, кассу и прибыль не попадает. Списывают продавец и руководитель (в «Продаже»), список «Списания» видят все
 * роли кроссовок (закупку — руководитель и владелец), отменить — руководитель и владелец.
 */
class StockWriteoffController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $accId = (int) $user->account_id;
        $rows = StockWriteoff::withoutGlobalScopes()->where('account_id', $accId)
            ->with(['item:id,brand,model,size', 'user:id,name', 'canceller:id,name'])
            ->orderByDesc('written_at')->orderByDesc('id')->limit(300)->get();

        // за этот месяц — по причинам (отменённые не считаются)
        $month = $rows->filter(fn (StockWriteoff $w) => ! $w->cancelled_at && $w->written_at->gte(now()->startOfMonth()));
        $byReason = [];
        foreach (StockWriteoff::REASONS as $key => $label) {
            $list = $month->where('reason', $key);
            if ($list->isNotEmpty()) {
                $byReason[$key] = ['label' => $label, 'pairs' => (int) $list->sum('quantity'), 'cost' => round((float) $list->sum(fn ($w) => (float) $w->cost), 2)];
            }
        }

        return view('writeoffs.index', [
            'rows' => $rows,
            'byReason' => $byReason,
            'monthPairs' => (int) $month->sum('quantity'),
            'monthCost' => round((float) $month->sum(fn ($w) => (float) $w->cost), 2),
            'seesCost' => Sneakers::seesCost($user),
            'manages' => CashBox::manages($user),
            'canWrite' => in_array($user->role, ['sneaker_head', 'sneaker_operator'], true),
        ]);
    }

    public function store(Request $request, WarehouseService $warehouse)
    {
        $user = Auth::user();
        abort_unless(in_array($user->role, ['sneaker_head', 'sneaker_operator'], true), 403);
        $data = $request->validate([
            'warehouse_item_id' => ['required', 'integer'],
            'qty' => ['required', 'integer', 'min:1', 'max:1000'],
            'reason' => ['required', Rule::in(array_keys(StockWriteoff::REASONS))],
            'note' => [Rule::requiredIf(fn () => $request->input('reason') === 'other'), 'nullable', 'string', 'max:200'],
        ], [
            'reason.required' => 'Выберите, почему пара уходит без продажи.',
            'note.required' => 'Напишите, почему списываете пару.',
        ]);
        $item = WarehouseItem::where('account_id', $user->account_id)->whereKey((int) $data['warehouse_item_id'])->first();
        if (! $item) {
            return back()->withErrors(['warehouse_item_id' => 'Товар не найден на складе.']);
        }
        try {
            $w = $warehouse->writeOff($item, (int) $data['qty'], $data['reason'], trim((string) ($data['note'] ?? '')) ?: null);
        } catch (\RuntimeException $e) {
            return redirect()->route('sale.quick', ['item' => $item->id])->withErrors(['qty' => $e->getMessage()]);
        }

        return redirect()->route('sale.quick', ['written' => $w->id]);
    }

    /** Отменить списание (ошиблись парой или причиной) — пары вернутся на склад */
    public function destroy(StockWriteoff $writeoff, WarehouseService $warehouse)
    {
        $user = Auth::user();
        abort_unless((int) $writeoff->account_id === (int) $user->account_id && CashBox::manages($user), 403);
        if ($writeoff->cancelled_at) {
            return back()->with('status', 'Это списание уже отменено.');
        }
        $warehouse->cancelWriteOff($writeoff);

        return back()->with('status', 'Списание отменено — '.($writeoff->item?->display_name ?? 'пара').' × '.$writeoff->quantity.' вернулась на склад.');
    }
}
