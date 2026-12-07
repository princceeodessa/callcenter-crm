@extends('layouts.sneakers')
{{-- «Касса» (07.12.2026): сколько денег к передаче с последней передачи, за какие продажи (себестоимость и прибыль — руководителю
     и владельцу), как сложилась сумма; «Передал деньги» — касса обнуляется, передача — в истории. App\Support\Sales\CashBox. --}}
@php
    $ui = \App\Support\Ui\Sneakers::class;
    $rub = fn ($v) => number_format((float) $v, abs((float) $v - round((float) $v)) < 0.005 ? 0 : 2, ',', ' ').' ₽';
    $sgn = fn ($v) => ($v < 0 ? '−' : '+').' '.$rub(abs($v));
    $t = $state['totals'];
    $from = $state['from'];
    $to = $state['to'];
    $isNow = $handover === null;
    $methods = \App\Support\Sales\CashBox::METHODS;
    $word = fn (int $n, string $a, string $b, string $c) => $n.' '.(($n % 10 === 1 && $n % 100 !== 11) ? $a : (($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 12 || $n % 100 > 14)) ? $b : $c));
    $doneH = $done ? $history->firstWhere('id', $done) : null;
@endphp

@section('title', 'Касса')
@section('ns_sub', $isNow ? 'деньги с '.$from->format('d.m.Y H:i').' по сейчас · после передачи касса обнуляется' : 'передача '.$to->format('d.m.Y H:i').' — что в неё вошло')
@section('ns_no_search', '1')

@section('content')
@if($doneH)
    <div class="ns-flash ns-ok" role="status">{!! $ui::icon('check', 'ns-sm') !!}<span><b>Передали {{ $rub($doneH->amount) }}{{ $doneH->received_by ? ' — '.$doneH->received_by : '' }}.</b>
        Касса обнулена, передача — в истории ниже@if(abs((float) $doneH->expected - (float) $doneH->amount) >= 0.01) · по CRM было {{ $rub($doneH->expected) }}, разница останется в кассе@endif.</span></div>
@endif
@if(session('status'))<div class="ns-flash ns-ok" role="status">{!! $ui::icon('check', 'ns-sm') !!}<span>{{ session('status') }}</span></div>@endif
@if($errors->any())<div class="ns-flash ns-err" role="alert">{!! $ui::icon('x', 'ns-sm') !!}<span>{{ $errors->first() }}</span></div>@endif
@unless($isNow)
    <div class="ns-flash ns-info"><span>Передача {{ $to->format('d.m.Y H:i') }}@if($handover->user) · передал(а) {{ $handover->user->name }}@endif @if($handover->received_by) · {{ $handover->received_by }}@endif:
        передали <b>{{ $rub($handover->amount) }}</b>, по CRM было {{ $rub($handover->expected) }}. Ниже — за какие продажи.</span>
        <a class="ns-btn ns-sm" href="{{ route('cash.index') }}">← к текущей кассе</a></div>
@endunless

<div class="ns-kpis">
    <div class="ns-kpi ns-cb-main"><div class="ns-kl">{{ $isNow ? 'К передаче сейчас' : 'По CRM к передаче' }}</div><div class="ns-kv">{{ $rub($t['to_hand']) }}</div>
        <div class="ns-kd">с {{ $from->format('d.m H:i') }}{{ $isNow ? '' : ' по '.$to->format('d.m H:i') }}</div></div>
    @if($seesCost)
        <div class="ns-kpi"><div class="ns-kl">Себестоимость</div><div class="ns-kv">{{ $rub($t['cost']) }}</div><div class="ns-kd">закуп проданных пар@if($t['no_cost'] > 0) · без закупа {{ $t['no_cost'] }}@endif</div></div>
        <div class="ns-kpi"><div class="ns-kl">Прибыль</div><div @class(['ns-kv', 'ns-up' => $t['profit'] > 0, 'ns-dn' => $t['profit'] < 0])>{{ $rub($t['profit']) }}</div>
            <div class="ns-kd">@if($t['expenses'] > 0)после трат из кассы — {{ $rub($t['profit'] - $t['expenses']) }}@else с проданных пар@endif</div></div>
    @endif
    <div class="ns-kpi"><div class="ns-kl">Продаж</div><div class="ns-kv">{{ $t['count'] }}</div><div class="ns-kd">{{ $word($t['pairs'], 'пара', 'пары', 'пар') }} на {{ $rub($t['revenue']) }}</div></div>
    @unless($seesCost)
        <div class="ns-kpi"><div class="ns-kl">Траты из кассы</div><div class="ns-kv">{{ $rub($t['expenses']) }}</div><div class="ns-kd">вычтены из суммы к передаче</div></div>
    @endunless
</div>

<div class="ns-grid2 ns-cb-grid">
    {{-- как сложилась сумма: каждая строка — откуда деньги или куда ушли --}}
    <div class="ns-panel ns-panel-pad ns-cb-calc">
        <div class="ns-cb-h">Откуда сумма</div>
        @if(abs($state['carry']) >= 0.01)
            <div class="ns-cb-r"><span>Осталось в кассе после прошлой передачи</span><b>{{ $sgn($state['carry']) }}</b></div>
        @endif
        <div class="ns-cb-r"><span>Продажи — {{ $word($t['count'], 'продажа', 'продажи', 'продаж') }}</span><b>+ {{ $rub($t['revenue']) }}</b></div>
        @if($seesCost && $t['count'] > 0)
            <div class="ns-cb-r ns-cb-sub"><span>в том числе себестоимость {{ $rub($t['cost']) }} и прибыль {{ $rub($t['profit']) }}@if($t['no_cost'] > 0) · без закупа {{ $rub($t['no_cost_sum']) }}@endif</span></div>
        @endif
        @if($t['cert'] > 0)<div class="ns-cb-r"><span>Оплачено сертификатами — деньги за них получены раньше</span><b>− {{ $rub($t['cert']) }}</b></div>@endif
        @if($t['cert_sold'] > 0)<div class="ns-cb-r"><span>Продано подарочных сертификатов</span><b>+ {{ $rub($t['cert_sold']) }}</b></div>@endif
        @if($t['change'] > 0)<div class="ns-cb-r"><span>Сдача с сертификатов</span><b>− {{ $rub($t['change']) }}</b></div>@endif
        @if($t['cert_cashed'] > 0)<div class="ns-cb-r"><span>Обналичили сертификаты</span><b>− {{ $rub($t['cert_cashed']) }}</b></div>@endif
        @if($t['refunds'] > 0)<div class="ns-cb-r"><span>Возвраты покупателям</span><b>− {{ $rub($t['refunds']) }}</b></div>@endif
        @if($t['expenses'] > 0)<div class="ns-cb-r"><span>Траты из кассы — {{ $word(count($state['expenses']), 'трата', 'траты', 'трат') }}</span><b>− {{ $rub($t['expenses']) }}</b></div>@endif
        <div class="ns-cb-r ns-cb-total"><span>{{ $isNow ? 'К передаче' : 'Было к передаче' }}</span><b>{{ $rub($t['to_hand']) }}</b></div>
        @if(count($state['by_method']) > 0)
            <div class="ns-cb-methods">@foreach($state['by_method'] as $m => $v)<span class="ns-tag">{{ $methods[$m] ?? $m }} {{ $rub($v) }}</span>@endforeach</div>
        @endif
    </div>

    @if($isNow)
        {{-- передача денег: сумма по CRM подставлена; другая — разница останется в кассе (или уйдёт в минус) --}}
        <form class="ns-panel ns-panel-pad ns-cb-form" method="POST" action="{{ route('cash.handover') }}" id="nsCbForm">
            @csrf
            <input type="hidden" name="from" value="{{ $from->format('Y-m-d H:i:s') }}">
            <div class="ns-cb-h">Передать деньги</div>
            <div class="ns-field"><label>Сколько передаёте, ₽</label>
                <input name="amount" id="nsCbAmt" type="number" step="0.01" min="0" inputmode="decimal" value="{{ old('amount', round($t['to_hand'], 2)) }}" data-expected="{{ round($t['to_hand'], 2) }}" required></div>
            <div class="ns-cb-diff" id="nsCbDiff" hidden></div>
            <div class="ns-field"><label>Кому</label><input name="received_by" value="{{ old('received_by', 'Рустаму') }}" maxlength="64" autocomplete="off"></div>
            <div class="ns-field"><label>Комментарий <i>— необязательно</i></label><input name="note" value="{{ old('note') }}" maxlength="255" autocomplete="off" placeholder="например: за неделю 01–07.12"></div>
            <button class="ns-btn ns-primary ns-big" type="submit">Передал — обнулить кассу</button>
            <div class="ns-muted ns-cb-hint">После передачи касса начнёт считать заново, а эта передача останется в истории — с продажами, из которых сложилась сумма.</div>
        </form>
    @endif
</div>

<div class="ns-sec-h">Продажи <span class="ns-sm">{{ $word($t['count'], 'продажа', 'продажи', 'продаж') }}</span>
    @if($t['tiny'] > 0)<span class="ns-tag">{{ $t['tiny'] }} за 1 ₽ — взял Рустам</span>@endif</div>
<div class="ns-panel" style="overflow:auto">
    @if(count($state['sales']) === 0)
        <div class="ns-empty ns-sm">{!! $ui::icon('cash') !!}<b>Продаж пока нет</b>{{ $isNow ? 'с '.$from->format('d.m.Y H:i') : 'за этот промежуток' }}</div>
    @else
        <table class="ns-tbl ns-cb-tbl">
            <thead><tr><th>Когда</th><th>Пара</th><th>Оплата</th><th class="ns-num">Сумма</th>@if($seesCost)<th class="ns-num">Себестоимость</th><th class="ns-num">Прибыль</th>@endif<th>Кто</th></tr></thead>
            <tbody>
            @foreach($state['sales'] as $s)
                <tr @class(['ns-cb-tiny' => $s['tiny']])>
                    <td class="ns-muted" style="white-space:nowrap">{{ $s['at']->format('d.m H:i') }}</td>
                    <td><a class="ns-link" href="{{ route('deals.show', $s['id']) }}">{{ $s['name'] }}</a>@if($s['qty'] > 1) × {{ $s['qty'] }}@endif
                        @if($s['outside_1c'])<span class="ns-tag ns-out1c">мимо 1С</span>@endif
                        @if($s['tiny'])<span class="ns-tag" title="пару за 1 ₽ взял Рустам">взял Рустам</span>@endif</td>
                    <td class="ns-muted">{{ $s['pay_label'] ?? 'не указано' }}@if($s['cert'] > 0)<div class="ns-sm">сертификатом {{ $rub($s['cert']) }}</div>@endif</td>
                    <td class="ns-num"><b>{{ $rub($s['amount']) }}</b></td>
                    @if($seesCost)
                        <td class="ns-num ns-muted">{{ $s['cost'] !== null ? $rub($s['cost']) : '—' }}</td>
                        <td @class(['ns-num', 'ns-up' => ($s['profit'] ?? 0) > 0, 'ns-dn' => ($s['profit'] ?? 0) < 0])>{{ $s['profit'] !== null ? $rub($s['profit']) : 'нет закупа' }}</td>
                    @endif
                    <td class="ns-muted">{{ $s['seller'] ?? '—' }}</td>
                </tr>
            @endforeach
            </tbody>
            <tfoot><tr><td colspan="3"><b>Итого</b></td><td class="ns-num"><b>{{ $rub($t['revenue']) }}</b></td>
                @if($seesCost)<td class="ns-num"><b>{{ $rub($t['cost']) }}</b></td><td class="ns-num"><b>{{ $rub($t['profit']) }}</b></td>@endif<td></td></tr></tfoot>
        </table>
    @endif
</div>

@if(count($state['expenses']) > 0)
    <div class="ns-sec-h">Траты из кассы <span class="ns-sm">вычтены из суммы к передаче</span></div>
    <div class="ns-panel" style="overflow:auto">
        <table class="ns-tbl">
            <thead><tr><th>Когда внесли</th><th>На что</th><th>Кто</th><th class="ns-num">Сумма</th></tr></thead>
            <tbody>
            @foreach($state['expenses'] as $e)
                <tr><td class="ns-muted">{{ $e['at']->format('d.m H:i') }}</td><td>{{ $e['description'] }}</td><td class="ns-muted">{{ $e['who'] ?? '—' }}</td><td class="ns-num"><b>{{ $rub($e['amount']) }}</b></td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

@if(count($state['writeoffs']) > 0)
    <div class="ns-sec-h">Списано без продажи <span class="ns-sm">денег за эти пары нет — в сумму к передаче не входят</span></div>
    <div class="ns-panel" style="overflow:auto">
        <table class="ns-tbl">
            <thead><tr><th>Когда</th><th>Пара</th><th>Почему</th><th>Кто</th>@if($seesCost)<th class="ns-num">Закупка</th>@endif</tr></thead>
            <tbody>
            @foreach($state['writeoffs'] as $w)
                <tr><td class="ns-muted" style="white-space:nowrap">{{ $w['at']->format('d.m H:i') }}</td>
                    <td>{{ $w['name'] }}@if($w['qty'] > 1) × {{ $w['qty'] }}@endif</td>
                    <td>{{ $w['reason'] }}@if($w['note'])<div class="ns-sm ns-muted">{{ $w['note'] }}</div>@endif</td>
                    <td class="ns-muted">{{ $w['who'] ?? '—' }}</td>
                    @if($seesCost)<td class="ns-num ns-muted">{{ $w['cost'] !== null ? $rub($w['cost']) : '—' }}</td>@endif</tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

@if(count($state['returns']) > 0)
    <div class="ns-sec-h">Возвраты покупателям <span class="ns-sm">деньги отдали из кассы</span></div>
    <div class="ns-panel" style="overflow:auto">
        <table class="ns-tbl">
            <tbody>
            @foreach($state['returns'] as $r)
                <tr><td class="ns-muted">{{ $r['at']->format('d.m H:i') }}</td><td><a class="ns-link" href="{{ route('deals.show', $r['id']) }}">{{ $r['name'] }}</a></td><td class="ns-num"><b>− {{ $rub($r['amount']) }}</b></td></tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endif

<div class="ns-sec-h">Передачи денег <span class="ns-sm">история</span></div>
<div class="ns-panel" style="overflow:auto;margin-bottom:18px">
    @if($history->isEmpty())
        <div class="ns-empty ns-sm">{!! $ui::icon('cash') !!}<b>Передач ещё не было</b>Касса считается с {{ \Carbon\Carbon::parse(\App\Support\Sales\CashBox::START)->format('d.m.Y') }}</div>
    @else
        <table class="ns-tbl">
            <thead><tr><th>Когда</th><th>За период</th><th>Передал(а)</th><th>Кому</th><th class="ns-num">Передали</th><th class="ns-num">По CRM</th>@if($seesCost)<th class="ns-num">Прибыль</th>@endif<th></th></tr></thead>
            <tbody>
            @foreach($history as $h)
                @php $diff = round((float) $h->amount - (float) $h->expected, 2); @endphp
                <tr @class(['ns-cb-sel' => $handover && $handover->id === $h->id])>
                    <td style="white-space:nowrap">{{ $h->handed_at->format('d.m.Y H:i') }}</td>
                    <td class="ns-muted" style="white-space:nowrap">{{ $h->from_at->format('d.m') }} — {{ $h->handed_at->format('d.m') }} · {{ $word((int) $h->sales_count, 'продажа', 'продажи', 'продаж') }}</td>
                    <td class="ns-muted">{{ $h->user?->name ?? '—' }}</td>
                    <td class="ns-muted">{{ $h->received_by ?? '—' }}</td>
                    <td class="ns-num"><b>{{ $rub($h->amount) }}</b>@if(abs($diff) >= 0.01)<div @class(['ns-sm', 'ns-dn' => $diff < 0])>{{ $diff < 0 ? 'меньше на '.$rub(-$diff) : 'больше на '.$rub($diff) }}</div>@endif</td>
                    <td class="ns-num ns-muted">{{ $rub($h->expected) }}</td>
                    @if($seesCost)<td class="ns-num">{{ $rub($h->profit) }}</td>@endif
                    <td style="white-space:nowrap"><a class="ns-link" href="{{ route('cash.index', ['h' => $h->id]) }}">что вошло</a>
                        @if($manages && $h->id === $lastId)
                            <form method="POST" action="{{ route('cash.handover.destroy', $h) }}" style="display:inline" onsubmit="return confirm('Отменить эту передачу? Касса снова будет считаться с прошлой передачи.')">@csrf @method('DELETE')
                                <button class="ns-btn ns-sm ns-ghost" type="submit">отменить</button></form>
                        @endif</td>
                </tr>
                @if($h->note)<tr class="ns-cb-note"><td></td><td colspan="{{ $seesCost ? 7 : 6 }}" class="ns-muted">{{ $h->note }}</td></tr>@endif
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const f = document.getElementById('nsCbForm');
    if (!f) return;
    const amt = document.getElementById('nsCbAmt'), diff = document.getElementById('nsCbDiff');
    const exp = parseFloat(amt.dataset.expected) || 0;
    const rub = (v) => Math.abs(v).toLocaleString('ru-RU', { maximumFractionDigits: 2 }) + ' ₽';
    const upd = () => {
        const d = Math.round(((parseFloat(amt.value) || 0) - exp) * 100) / 100;
        diff.hidden = Math.abs(d) < 0.01;
        diff.textContent = d < 0 ? 'Меньше суммы по CRM на ' + rub(d) + ' — разница останется в кассе и войдёт в следующую передачу.'
            : 'Больше суммы по CRM на ' + rub(d) + ' — в следующей кассе будет минус на эту сумму.';
        diff.classList.toggle('ns-dn', d > 0);
    };
    amt.addEventListener('input', upd);
    upd();
    f.addEventListener('submit', (e) => {
        if (!confirm('Передать ' + rub(parseFloat(amt.value) || 0) + '? Касса обнулится и начнёт считать заново.')) e.preventDefault();
    });
})();
</script>
@endpush
