<?php

namespace App\Http\Controllers;

use App\Models\CashHandover;
use App\Support\Sales\CashBox;
use App\Support\Ui\Sneakers;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * «Касса» кроссовок (07.12.2026): сколько денег в кассе с последней передачи и за какие продажи (себестоимость и прибыль —
 * руководителю и владельцу), «Передал деньги» — касса обнуляется, передача остаётся в истории. Все роли кроссовок.
 */
class CashBoxController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $accId = (int) $user->account_id;
        $handover = null;
        if ($request->filled('h')) {
            $handover = CashHandover::withoutGlobalScopes()->where('account_id', $accId)->findOrFail((int) $request->query('h'));
        }

        return view('cash.index', [
            'state' => $handover ? CashBox::forHandover($handover) : CashBox::current($accId),
            'handover' => $handover,
            'history' => CashHandover::withoutGlobalScopes()->where('account_id', $accId)->with('user:id,name')
                ->orderByDesc('handed_at')->orderByDesc('id')->limit(30)->get(),
            'lastId' => CashBox::last($accId)?->id,
            'seesCost' => Sneakers::seesCost($user),
            'manages' => CashBox::manages($user),
            'done' => $request->session()->get('cash_done'),
        ]);
    }

    /** «Передал деньги»: снимок кассы на сейчас, новая касса — с этого момента */
    public function handover(Request $request)
    {
        $user = Auth::user();
        $accId = (int) $user->account_id;
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:100000000'],
            'received_by' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:255'],
            'from' => ['required', 'string'],
        ]);
        $now = now();
        $state = CashBox::current($accId, $now);
        // пока страница была открыта, деньги уже передал кто-то другой — касса другая, пусть посмотрят ещё раз
        if ($state['from']->format('Y-m-d H:i:s') !== Carbon::parse($data['from'])->format('Y-m-d H:i:s')) {
            return redirect()->route('cash.index')->withErrors(['amount' => 'Касса уже обнулялась, пока страница была открыта — проверьте сумму ещё раз.']);
        }
        $t = $state['totals'];
        $h = CashHandover::create([
            'account_id' => $accId,
            'from_at' => $state['from'],
            'handed_at' => $now,
            'carry' => $state['carry'],
            'expected' => $t['to_hand'],
            'amount' => round((float) $data['amount'], 2),
            'sales_count' => $t['count'],
            'revenue' => $t['revenue'],
            'cost' => $t['cost'],
            'profit' => $t['profit'],
            'expenses' => $t['expenses'],
            'received_by' => trim((string) ($data['received_by'] ?? '')) ?: null,
            'note' => trim((string) ($data['note'] ?? '')) ?: null,
            'user_id' => $user->id,
        ]);

        return redirect()->route('cash.index')->with('cash_done', $h->id);
    }

    /** Отменить последнюю передачу (ошиблись суммой или нажали случайно) — руководитель и владелец */
    public function destroy(CashHandover $handover)
    {
        $user = Auth::user();
        abort_unless((int) $handover->account_id === (int) $user->account_id && CashBox::manages($user), 403);
        abort_unless(CashBox::last((int) $user->account_id)?->id === $handover->id, 422, 'Отменить можно только последнюю передачу');
        $handover->delete();

        return redirect()->route('cash.index')->with('status', 'Передача отменена — касса снова считается с прошлой передачи.');
    }
}
