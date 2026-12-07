@extends('layouts.sneakers')
{{-- «Списания» (07.12.2026): пары, которые ушли со склада без продажи — возврат поставщику, взял Рустам, подарок / бартер.
     В продажи, кассу и прибыль не идут. Закупка — руководителю и владельцу, отменить (пара вернётся на склад) — им же.
     App\Http\Controllers\StockWriteoffController. --}}
@php
    $ui = \App\Support\Ui\Sneakers::class;
    $rub = fn ($v) => number_format((float) $v, abs((float) $v - round((float) $v)) < 0.005 ? 0 : 2, ',', ' ').' ₽';
    $word = fn (int $n, string $a, string $b, string $c) => $n.' '.(($n % 10 === 1 && $n % 100 !== 11) ? $a : (($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 12 || $n % 100 > 14)) ? $b : $c));
    $mon = ['январе', 'феврале', 'марте', 'апреле', 'мае', 'июне', 'июле', 'августе', 'сентябре', 'октябре', 'ноябре', 'декабре'];
@endphp

@section('title', 'Списания')
@section('ns_sub', 'пары, которые ушли со склада без продажи — в продажи, кассу и прибыль не попадают')
@section('ns_no_search', '1')

@section('content')
<div class="ns-kpis ns-wo-kpis">
    <div class="ns-kpi"><div class="ns-kl">Списано в {{ $mon[now()->month - 1] }}</div><div class="ns-kv">{{ $word($monthPairs, 'пара', 'пары', 'пар') }}</div>
        <div class="ns-kd">@if($seesCost && $monthPairs > 0)по закупке {{ $rub($monthCost) }}@else без продажи, денег за них нет@endif</div></div>
    @foreach($byReason as $key => $r)
        <div class="ns-kpi"><div class="ns-kl">{{ $r['label'] }}</div><div class="ns-kv">{{ $word($r['pairs'], 'пара', 'пары', 'пар') }}</div>
            <div class="ns-kd">@if($seesCost)по закупке {{ $rub($r['cost']) }}@else в этом месяце@endif</div></div>
    @endforeach
</div>

@if($canWrite)
    <div class="ns-flash ns-info"><span>Как списать: <b>«Продажа»</b> → найдите модель → нажмите размер → сверху <b>«Списать без продажи»</b> → выберите причину.
        Так оформляют возврат поставщику (брак), пары, которые взял Рустам, подарки и бартер — чтобы они не попадали в продажи и кассу.</span>
        <a class="ns-btn ns-sm" href="{{ route('sale.quick') }}">К продаже</a></div>
@endif

<div class="ns-panel" style="overflow:auto;margin-bottom:18px">
    @if($rows->isEmpty())
        <div class="ns-empty ns-sm">{!! $ui::icon('boxout') !!}<b>Списаний пока нет</b>Пары, отданные без продажи, появятся здесь</div>
    @else
        <table class="ns-tbl ns-wo-tbl">
            <thead><tr><th>Когда</th><th>Пара</th><th class="ns-num">Пар</th><th>Почему</th><th>Кто</th>@if($seesCost)<th class="ns-num">Закупка</th>@endif<th></th></tr></thead>
            <tbody>
            @foreach($rows as $w)
                <tr @class(['ns-wo-off' => $w->cancelled_at])>
                    <td class="ns-muted" style="white-space:nowrap">{{ $w->written_at->format('d.m.Y H:i') }}</td>
                    <td><span class="ns-wo-name">{{ $w->item?->display_name ?? 'Пара удалена со склада' }}</span>
                        @if($w->white_qty > 0)<span class="ns-tag" title="белая пара — в 1С её списывают отдельно">белая</span>@endif</td>
                    <td class="ns-num">{{ $w->quantity }}</td>
                    <td><span class="ns-wo-reason ns-r-{{ $w->reason }}">{{ $w->reason_label }}</span>@if($w->note)<div class="ns-sm ns-muted">{{ $w->note }}</div>@endif</td>
                    <td class="ns-muted">{{ $w->user?->name ?? '—' }}</td>
                    @if($seesCost)<td class="ns-num ns-muted">{{ $w->cost !== null ? $rub($w->cost) : '—' }}</td>@endif
                    <td style="white-space:nowrap">
                        @if($w->cancelled_at)
                            <span class="ns-sm ns-muted">отменено {{ $w->cancelled_at->format('d.m H:i') }}@if($w->canceller) · {{ $w->canceller->name }}@endif</span>
                        @elseif($manages)
                            <form method="POST" action="{{ route('writeoffs.destroy', $w) }}" style="display:inline" onsubmit="return confirm('Отменить списание? Пара вернётся на склад.')">@csrf @method('DELETE')
                                <button class="ns-btn ns-sm ns-ghost" type="submit">отменить</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</div>
@endsection
