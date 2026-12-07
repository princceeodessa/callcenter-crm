@extends('layouts.owner')

@php
    $money = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $navUser = auth()->user();
    $isOwner = $navUser?->role === 'sneaker_owner';
    $pFrom = \Carbon\Carbon::parse($fromValue);
    $pTo = \Carbon\Carbon::parse($toValue);
    $periodLabel = $pFrom->isSameDay($pTo) ? $pFrom->format('d.m.Y') : $pFrom->format('d.m.Y').' — '.$pTo->format('d.m.Y');

    // ряд по дням (или месяцам) из контроллера — графики в карточках и «по дням»
    $rows = $series['rows'];
    $showChart = count($rows) >= 2;
    $byMonth = $series['by'] === 'month';
    $titles = array_map(fn ($r) => $byMonth ? \Carbon\Carbon::parse($r['key'].'-01')->translatedFormat('F Y') : \Carbon\Carbon::parse($r['key'])->format('d.m.Y'), $rows);
    $axis = array_map(fn ($r) => $byMonth ? \Carbon\Carbon::parse($r['key'].'-01')->translatedFormat('M') : \Carbon\Carbon::parse($r['key'])->format('d'), $rows);
    $spark = fn (string $key, $unit) => json_encode(['data' => array_map(fn ($r) => round($r[$key]), $rows), 'labels' => $titles, 'unit' => $unit], JSON_UNESCAPED_UNICODE);
    $bars = json_encode(['labels' => $axis, 'titles' => $titles, 'sets' => [
        ['label' => 'выручка, ₽', 'data' => array_map(fn ($r) => round($r['revenue']), $rows), 'color' => '--blue'],
        ['label' => 'прибыль, ₽', 'data' => array_map(fn ($r) => round($r['profit']), $rows), 'color' => '--accent'],
    ]], JSON_UNESCAPED_UNICODE);
@endphp

@section('brand', 'shag')
@section('title', 'Кроссовки')
@section('subtitle')Сводка бизнеса · Кроссовки · {{ $periodLabel }} · склад в деньгах, продажи и прибыль по каждому заказу@endsection

@section('nav')
    <a href="#top" class="active"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg> Обзор</a>
    <a href="#stock"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8l-9-5-9 5 9 5 9-5z"/><path d="M3 8v8l9 5 9-5V8"/><path d="M12 13v8"/></svg> Склад</a>
    @if($showChart)
        <a href="#days"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="M8 17V11M13 17V7M18 17v-4"/></svg> {{ $byMonth ? 'По месяцам' : 'По дням' }}</a>
    @endif
    <a href="#expenses"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 7V5a1 1 0 00-1-1H5a2 2 0 00-2 2v12a2 2 0 002 2h14a1 1 0 001-1v-3"/><path d="M3 6a2 2 0 002 2h14a1 1 0 011 1v3h-4a2 2 0 000 4h4"/></svg> Расходы и чистыми</a>
    <a href="#balance"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg> Вложения и поставщики</a>
    <a href="#models"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l9 5-9 5-9-5 9-5z"/><path d="M3 12l9 5 9-5M3 17l9 5 9-5"/></svg> Модели и источники</a>
    <a href="#sales"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.4"/><circle cx="18" cy="21" r="1.4"/><path d="M1 1h4l2.7 13.4a2 2 0 002 1.6h9.7a2 2 0 002-1.6L23 6H6"/></svg> Все продажи</a>
    <span class="lbl">{{ $isOwner ? 'Ещё' : 'CRM' }}</span>
    <a href="{{ route('sale.day') }}" class="sub" title="Продажи кроссовок за день"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="3"/><path d="M3 9h18M8 2v4M16 2v4"/></svg> Продажи за день</a>
    <a href="{{ route('expenses.index') }}" class="sub" title="Траты магазина: все сотрудники, чеки, к возврату"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 7V5a1 1 0 00-1-1H5a2 2 0 00-2 2v12a2 2 0 002 2h14a1 1 0 001-1v-3"/><path d="M3 6a2 2 0 002 2h14a1 1 0 011 1v3h-4a2 2 0 000 4h4"/></svg> Расходы</a>
    <a href="{{ route('owner.smm', ['business' => 'sneakers']) }}" class="sub"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="3"/><path d="M10 8l5 4-5 4V8z"/></svg> SMM-контент</a>
    @unless($isOwner)
        <a href="{{ route('sale.quick') }}" class="sub"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 18l-6-6 6-6"/></svg> Вернуться в CRM</a>
    @endunless
@endsection

@section('content')
<div id="dash">
    <div class="filters" id="top">
        @include('owner._biz_tabs', ['biz' => 'sneakers', 'tab' => 'summary'])
        <div class="seg">
            @foreach($periods as $key => $label)
                <a href="{{ route('owner.dashboard', ['period' => $key]) }}" class="{{ $period === $key ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>
        <div class="spacer"></div>
        @include('owner._daterange', ['action' => route('owner.dashboard'), 'params' => ['period' => 'custom'], 'from' => $fromValue, 'to' => $toValue])
    </div>

    {{-- KPI за месяц --}}
    <div class="kpis">
        <div class="card kpi accent ov-tile {{ $showChart ? '' : 'no-chart' }}" data-ov="days" data-ov-name="По дням" role="button" tabindex="0" aria-expanded="false" title="Выручка и прибыль по дням — подробно">
            <div class="top"><span class="lbl">Выручка</span>
                <span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="5" width="20" height="14" rx="3"/><path d="M2 10h20M6 15h4"/></svg></span>
            </div>
            <div class="val num">{{ $money($revenue) }} ₽</div>
            <div class="cap">заказов {{ $count }} · средний чек {{ $count > 0 ? $money($avg).' ₽' : '—' }}</div>
            <div class="ov-more"><i class="tm-chev"></i>{{ $byMonth ? 'по месяцам' : 'по дням' }}</div>
            @if($showChart)<div class="kpi-chart"><canvas id="sp-rev" data-on-accent="1" data-spark="{{ $spark('revenue', '₽') }}"></canvas></div>@endif
        </div>
        <div class="card kpi ov-tile {{ $showChart ? '' : 'no-chart' }}" data-ov="expenses" data-ov-name="Расходы и чистыми" role="button" tabindex="0" aria-expanded="false" title="Расходы магазина и чистыми — подробно">
            <div class="top"><span class="lbl">Прибыль с продаж</span>
                <span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 17l6-6 4 4 8-8"/><path d="M14 7h7v7"/></svg></span>
            </div>
            <div class="val num" style="{{ $profit < 0 ? 'color:var(--neg)' : '' }}">{{ $money($profit) }} ₽</div>
            <div style="margin-bottom:4px"><span class="badge {{ $profit >= 0 ? 'up' : 'down' }}">маржа {{ $revenue > 0 ? round($margin).'%' : '—' }}</span></div>
            <div class="cap">чистыми {{ $money($profit - $expenses['total']) }} ₽ после расходов</div>
            <div class="ov-more"><i class="tm-chev"></i>расходы и чистыми</div>
            @if($showChart)<div class="kpi-chart"><canvas id="sp-prof" data-spark="{{ $spark('profit', '₽') }}"></canvas></div>@endif
        </div>
        <div class="card kpi ov-tile {{ $showChart ? '' : 'no-chart' }}" data-ov="models" data-ov-name="Модели и источники" role="button" tabindex="0" aria-expanded="false" title="Топ моделей и источники — подробно">
            <div class="top"><span class="lbl">Продано пар</span>
                <span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 17h20v3H2zM4 17l2-7 5 2 3-4 6 4 2 5"/></svg></span>
            </div>
            <div class="val num">{{ $units }}</div>
            <div class="cap">{{ $periodLabel }}</div>
            <div class="ov-more"><i class="tm-chev"></i>модели и источники</div>
            @if($showChart)<div class="kpi-chart"><canvas id="sp-units" data-spark="{{ $spark('units', ['пара', 'пары', 'пар']) }}"></canvas></div>@endif
        </div>
        <div class="card kpi ov-tile {{ $showChart ? '' : 'no-chart' }}" data-ov="sales" data-ov-name="Все продажи" role="button" tabindex="0" aria-expanded="false" title="Каждый заказ с прибылью — подробно">
            <div class="top"><span class="lbl">Заказов</span>
                <span class="ic"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.4"/><circle cx="18" cy="21" r="1.4"/><path d="M1 1h4l2.7 13.4a2 2 0 002 1.6h9.7a2 2 0 002-1.6L23 6H6"/></svg></span>
            </div>
            <div class="val num">{{ $count }}</div>
            <div class="cap">средний чек {{ $count > 0 ? $money($avg).' ₽' : '—' }}</div>
            <div class="ov-more"><i class="tm-chev"></i>каждый заказ</div>
            @if($showChart)<div class="kpi-chart"><canvas id="sp-orders" data-spark="{{ $spark('orders', ['заказ', 'заказа', 'заказов']) }}"></canvas></div>@endif
        </div>
    </div>

    @if($noCostCount > 0)
        <div class="card insights" style="border-left-color:var(--neg)">
            <div class="st">Прибыль посчитана не по всем заказам</div>
            <ul><li>У {{ $noCostCount }} заказ(ов) не указана закупочная цена — их прибыль в расчёт не вошла и показана как «—».
                Проставьте закуп на складе (⚙️ Управление товаром → Цены), чтобы прибыль считалась полностью.</li></ul>
        </div>
    @endif

    {{-- 07.12.2026, владелец: «не листать далеко, быстро находить». Плашка открывает свой блок под плашками (layouts/owner, window.bdOv). --}}
    @php $showCerts = ($certs['sold_qty'] ?? 0) > 0 || ($certs['redeemed_count'] ?? 0) > 0 || ($certs['cashed_qty'] ?? 0) > 0 || abs($certs['outstanding'] ?? 0) > 0; @endphp
    <div class="ov-tiles ov-t3">
        <div class="card mini ov-tile" data-ov="stock" data-ov-name="Склад" role="button" tabindex="0" aria-expanded="false">
            @include('owner._ov_icon', ['i' => 'stock'])
            <div class="lbl">Склад в деньгах</div>
            <div class="val num">{{ $money($stockCostValue) }} ₽</div>
            <div class="sub">по закупке · {{ $totalUnits }} пар на складе@if($inDeliveryUnits > 0) · в доставке {{ $inDeliveryUnits }}@endif</div>
            <div class="ov-more"><i class="tm-chev"></i>склад подробно</div>
        </div>
        <div class="card mini ov-tile" data-ov="balance" data-ov-name="Вложения и поставщики" role="button" tabindex="0" aria-expanded="false">
            @include('owner._ov_icon', ['i' => 'balance'])
            <div class="lbl">Поставщики должны</div>
            <div class="val num" style="{{ ($balance['owed'] ?? 0) > 0 ? 'color:var(--neg)' : '' }}">{{ $balance['owed'] !== null ? $money($balance['owed']).' ₽' : '—' }}</div>
            <div class="sub">вложено {{ $balance['values']['invested'] !== null ? $money($balance['values']['invested']).' ₽' : '—' }} · продажи за всё время {{ $money($balance['sales']) }} ₽</div>
            <div class="ov-more"><i class="tm-chev"></i>вложения и поставщики</div>
        </div>
        @if($showCerts)
            <div class="card mini ov-tile" data-ov="certs" data-ov-name="Сертификаты" role="button" tabindex="0" aria-expanded="false">
                @include('owner._ov_icon', ['i' => 'certs'])
                <div class="lbl">Сертификаты на руках</div>
                <div class="val num">{{ $money(max(0, $certs['outstanding'])) }} ₽</div>
                <div class="sub">продано за период {{ $certs['sold_qty'] }} шт на {{ $money($certs['sold_amount']) }} ₽</div>
                <div class="ov-more"><i class="tm-chev"></i>сертификаты</div>
            </div>
        @endif
    </div>

    <div class="ov-panels">
    <section class="ov-panel" data-panel="expenses" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>
    {{-- Расходы магазина (24.11.2026): вносят сотрудники на странице «Расходы»; чистыми = прибыль с продаж − расходы --}}
    @php $net = $profit - $expenses['total']; $expCats = \App\Support\Sales\ShopExpenses::CATEGORIES; @endphp
    <div class="sec" id="expenses"><h2>Расходы и чистыми</h2><span class="note">расходы вносят сотрудники в CRM — вкладка «Расходы»</span></div>
    <div class="kpis4">
        <div class="card mini"><div class="lbl">Прибыль с продаж</div><div class="val num">{{ $money($profit) }} ₽</div><div class="lbl">выручка − закуп проданных пар</div></div>
        <div class="card mini"><div class="lbl">Расходы магазина</div><div class="val num" style="{{ $expenses['total'] > 0 ? 'color:var(--neg)' : '' }}">{{ $expenses['total'] > 0 ? '−' : '' }}{{ $money($expenses['total']) }} ₽</div><div class="lbl">{{ $expenses['count'] }} шт. за период</div></div>
        <div class="card mini"><div class="lbl">Чистыми останется</div><div class="val num" style="color:{{ $net >= 0 ? 'var(--pos)' : 'var(--neg)' }}">{{ $money($net) }} ₽</div><div class="lbl">прибыль с продаж − расходы</div></div>
        <div class="card mini"><div class="lbl">К возврату сотрудникам</div><div class="val num">{{ $money($expenses['owed']) }} ₽</div><div class="lbl">{{ $expenses['owed_count'] > 0 ? 'своими деньгами: '.$expenses['owed_count'].' шт.' : 'всем всё вернули' }}</div></div>
    </div>
    @if($expenses['count'] > 0)
        <div class="grid2">
            <div class="card tbl-card">
                <div class="tbl-head"><h2>Расходы по категориям</h2><a class="note" href="{{ route('expenses.index', ['period' => 'custom', 'from' => $fromValue, 'to' => $toValue]) }}">все траты →</a></div>
                <div class="tbl-wrap"><table class="t">
                    <thead><tr><th>Категория</th><th class="num">Сумма</th><th class="num">Доля</th></tr></thead>
                    <tbody>
                    @foreach($expenses['by_category'] as $k => $sum)
                        <tr><td>{{ $expCats[$k] ?? $k }}</td><td class="num">{{ $money($sum) }} ₽</td><td class="num muted">{{ round($sum / max(1, $expenses['total']) * 100) }}%</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
            <div class="card tbl-card">
                <div class="tbl-head"><h2>Последние траты</h2><span class="note">кто и на что</span></div>
                <div class="tbl-wrap"><table class="t">
                    <thead><tr><th>Дата</th><th>На что</th><th>Кто</th><th class="num">Сумма</th></tr></thead>
                    <tbody>
                    @foreach($expensesRecent as $e)
                        <tr><td class="muted">{{ $e->spent_on->format('d.m') }}</td><td class="wrap">{{ $e->description }}</td><td class="muted">{{ $e->user?->name ?? '—' }}</td><td class="num">{{ $money($e->amount) }} ₽</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        </div>
    @endif

    </section>

    {{-- Подарочные сертификаты (10.11.2026): деньги за проданные — не выручка; выручка, когда ими платят за пару --}}
    {{-- 26.11.2026: сдача с сертификата и обналичивание — деньги из кассы, не выручка; пары за сертификаты — по цене пары, с маржой --}}
    @if($showCerts)
    <section class="ov-panel" data-panel="certs" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>

        <div class="sec" id="certs"><h2>Подарочные сертификаты</h2><span class="note">продажа сертификата не входит в выручку — выручка, когда им платят за пару, по цене пары</span></div>
        <div class="kpis4">
            <div class="card mini"><div class="lbl">Продано за период</div><div class="val num">{{ $money($certs['sold_amount']) }} ₽</div><div class="lbl">{{ $certs['sold_qty'] }} шт</div></div>
            <div class="card mini"><div class="lbl">Пары за сертификаты</div><div class="val num">{{ $money($certs['revenue']) }} ₽</div>
                <div class="lbl">{{ $certs['redeemed_count'] }} продаж · маржа {{ $money($certs['profit']) }} ₽@if($certs['revenue'] > 0 && $certs['no_cost'] === 0) · {{ number_format($certs['profit'] / $certs['revenue'] * 100, 1, ',', ' ') }}%@endif @if($certs['no_cost'] > 0) · без закупа {{ $certs['no_cost'] }}@endif</div></div>
            <div class="card mini"><div class="lbl">Выдано деньгами</div><div class="val num">{{ $money($certs['change'] + $certs['cashed_amount']) }} ₽</div>
                <div class="lbl">сдача {{ $money($certs['change']) }} ₽ · обналичили {{ $money($certs['cashed_amount']) }} ₽@if($certs['burned'] > 0) · сгорело {{ $money($certs['burned']) }} ₽@endif</div></div>
            <div class="card mini"><div class="lbl">На руках у клиентов</div><div class="val num">{{ $money(max(0, $certs['outstanding'])) }} ₽</div><div class="lbl">проданы, не потрачены и не обналичены</div></div>
        </div>
    </section>
    @endif

    <section class="ov-panel" data-panel="balance" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>
    {{-- Вложения и поставщики (30.11.2026): за всё время. Вложено и поставщики вносят владелец/руководитель (каждое сохранение
         остаётся в истории), продажи за весь период считает CRM — все продажи, списанные со склада, как выручка выше. --}}
    @php
        $bv = $balance['values'];
        $bm = fn ($v) => $v === null ? '—' : $money($v).' ₽';
        $bLines = \App\Support\Sales\OwnerBalance::LINES;
        $bShort = \App\Support\Sales\OwnerBalance::SHORT;
        $bAt = $balance['updated_at'];
        $bOpen = $errors->has('values.*') || $errors->has('note');
        $bPlural = fn (int $n) => ($n % 10 === 1 && $n % 100 !== 11) ? 'продажа' : (($n % 10 >= 2 && $n % 10 <= 4 && ($n % 100 < 12 || $n % 100 > 14)) ? 'продажи' : 'продаж');
    @endphp
    <div class="sec" id="balance"><h2>Вложения и поставщики</h2>
        <span class="note">за всё время, без учёта периода@if($bAt) · цифры обновлены {{ $bAt->format('d.m.Y') }}@if($balance['updated_by']) — {{ $balance['updated_by'] }}@endif @endif</span></div>
    @if(session('balance_status'))
        <div class="card empty-card rates-ok bal-ok">{{ session('balance_status') }}</div>
    @endif
    <div class="kpis4 bal-kpis">
        <div class="card mini"><div class="lbl">Вложено за всё время</div><div @class(['val num', 'muted' => $bv['invested'] === null])>{{ $bm($bv['invested']) }}</div>
            <div class="bal-cap">{{ $bv['invested'] === null ? 'ещё не внесено' : 'внесено вручную' }}</div></div>
        <div class="card mini"><div class="lbl">Продажи за весь период</div><div class="val num">{{ $money($balance['sales']) }} ₽</div>
            <div class="bal-cap">по CRM: {{ $balance['sales_count'] }} {{ $bPlural($balance['sales_count']) }}@if($balance['sales_since']) с {{ $balance['sales_since']->format('d.m.Y') }}@endif
                @if($balance['sales_share'] !== null)<br>это {{ number_format($balance['sales_share'], 1, ',', ' ') }}% вложенного@endif</div></div>
        <div class="card mini bal-split"><div class="lbl">Поставщики вернули</div><div @class(['val num', 'muted' => $balance['refunds'] === null]) style="{{ $balance['refunds'] ? 'color:var(--pos)' : '' }}">{{ $bm($balance['refunds']) }}</div>
            <div class="bal-rows">@foreach(\App\Support\Sales\OwnerBalance::REFUNDS as $k)<div><span>{{ $bShort[$k] }}</span><b>{{ $bm($bv[$k]) }}</b></div>@endforeach</div></div>
        <div class="card mini bal-split"><div class="lbl">Поставщики должны</div><div @class(['val num', 'muted' => $balance['owed'] === null]) style="{{ $balance['owed'] ? 'color:var(--neg)' : '' }}">{{ $bm($balance['owed']) }}</div>
            <div class="bal-rows">@foreach(\App\Support\Sales\OwnerBalance::OWED as $k)<div><span>{{ $bShort[$k] }}</span><b>{{ $bm($bv[$k]) }}</b></div>@endforeach</div></div>
    </div>
    @if($balanceEdit || count($balance['history']) > 1)
        <div class="bal-more">
            @if($balanceEdit)
                <details class="card bal-box" @if($bOpen || $bAt === null) open @endif>
                    <summary>{{ $bAt ? 'Изменить цифры' : 'Внести цифры' }}</summary>
                    <form method="POST" action="{{ route('owner.balance') }}" class="bal-form">
                        @csrf
                        @foreach(request()->only(['period', 'from', 'to']) as $k => $v)
                            <input type="hidden" name="{{ $k }}" value="{{ $v }}">
                        @endforeach
                        <div class="bal-grid">
                            @foreach($bLines as $k => $label)
                                <label><span>{{ $label }}, ₽</span>
                                    <input name="values[{{ $k }}]" value="{{ old('values.'.$k, \App\Support\Sales\OwnerBalance::input($bv[$k])) }}" inputmode="decimal" autocomplete="off" placeholder="—" @error('values.'.$k) aria-invalid="true" @enderror>
                                    @error('values.'.$k)<small class="bal-err">{{ $message }}</small>@enderror
                                </label>
                            @endforeach
                            <label class="bal-wide"><span>Комментарий — необязательно</span>
                                <input name="note" value="{{ old('note') }}" maxlength="255" autocomplete="off" placeholder="например: поставщик вернул за брак" @error('note') aria-invalid="true" @enderror>
                                @error('note')<small class="bal-err">{{ $message }}</small>@enderror
                            </label>
                        </div>
                        <div class="bal-actions"><span class="note">Продажи CRM считает сама. Прежние цифры останутся в истории.</span>
                            <button type="submit" class="export">Сохранить</button></div>
                    </form>
                </details>
            @endif
            @if(count($balance['history']) > 1)
                <details class="card bal-box">
                    <summary>История изменений · {{ count($balance['history']) }}</summary>
                    <div class="tbl-wrap"><table class="t bal-hist">
                        <thead><tr><th>Когда</th><th>Кто</th>@foreach($bLines as $label)<th class="num">{{ $label }}</th>@endforeach<th>Комментарий</th></tr></thead>
                        <tbody>
                        @foreach($balance['history'] as $h)
                            <tr>
                                <td class="muted">{{ $h['at']?->format('d.m.Y H:i') }}</td>
                                <td>{{ $h['by'] ?? 'администратор' }}</td>
                                @foreach($bLines as $k => $label)<td @class(['num', 'bal-ch' => in_array($k, $h['changed'], true)])>{{ $bm($h['values'][$k]) }}</td>@endforeach
                                <td class="wrap muted">{{ $h['note'] ?? '' }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                </details>
            @endif
        </div>
    @endif

    </section>

    <section class="ov-panel" data-panel="stock" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>
    {{-- Склад в деньгах --}}
    <div class="sec" id="stock"><h2>Склад в деньгах</h2><span class="note">сейчас, без учёта месяца</span></div>
    <div class="kpis4">
        <div class="card mini"><div class="lbl">Товаров</div><div class="val num">{{ $productsCount }}</div></div>
        <div class="card mini"><div class="lbl">Пар на складе</div><div class="val num">{{ $totalUnits }}</div></div>
        <div class="card mini"><div class="lbl">Доступно</div><div class="val num">{{ $availableSum }}</div></div>
        <div class="card mini"><div class="lbl">Вложено · по закупке</div><div class="val num">{{ $money($stockCostValue) }} ₽</div></div>
        <div class="card mini"><div class="lbl">Стоимость · по продаже</div><div class="val num">{{ $money($stockSaleValue) }} ₽</div></div>
        <div class="card mini"><div class="lbl">Потенц. прибыль</div><div class="val num" style="color:var(--accent)">{{ $money($potentialProfit) }} ₽</div></div>
        <div class="card mini"><div class="lbl">Пар в доставке</div><div class="val num">{{ $inDeliveryUnits }}</div></div>
        <div class="card mini"><div class="lbl">В доставке · по закупке</div><div class="val num">{{ $money($inDeliveryValue) }} ₽</div></div>
    </div>

    </section>

    <section class="ov-panel" data-panel="days" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>
    @if($showChart)
        <div class="card chartcard" id="days" style="margin-top:10px">
            <div class="sec" style="margin:0 0 4px">
                <h2>Выручка и прибыль {{ $byMonth ? 'по месяцам' : 'по дням' }}</h2>
                <div class="legend">
                    <span class="lg"><span class="dot2" style="background:var(--blue)"></span>выручка</span>
                    <span class="lg"><span class="dot2" style="background:var(--accent)"></span>прибыль</span>
                </div>
            </div>
            <div class="chart-h"><canvas id="bars-days" data-bars="{{ $bars }}"></canvas></div>
        </div>
    @else
        <div class="card empty-card">За один день графика нет: выручка {{ $money($revenue) }} ₽, прибыль {{ $money($profit) }} ₽ — каждый заказ в «Все продажи».</div>
    @endif

    </section>

    <section class="ov-panel" data-panel="models" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>
    {{-- Топ моделей и источники --}}
    <div class="grid2" id="models">
        <div class="card tbl-card">
            <div class="tbl-head"><h2>Топ моделей за период</h2><span class="note">по прибыли</span></div>
            <div class="tbl-wrap"><table class="t">
                <thead><tr><th>Модель</th><th class="num">Пар</th><th class="num">Выручка</th><th class="num">Прибыль</th></tr></thead>
                <tbody>
                @forelse($topModels as $t)
                    <tr>
                        <td class="wrap"><span class="prod-cell">
                            @if($t['image'])
                                <img class="prod-thumb prod-photo" src="{{ $t['image'] }}" alt="" loading="lazy">
                            @else
                                {{-- фото в CRM нет — цветная плашка с кроссовком, как в макете --}}
                                <span class="prod-thumb" style="background:linear-gradient(135deg,{{ ['#6a85f1,#9a6cf0', '#f0a26c,#f06c8e', '#2bb673,#1fae63', '#5b8def,#43c6ac', '#f06c6c,#f0a26c', '#9a6cf0,#5b8def', '#1fae63,#43c6ac', '#f0b84c,#f0906c'][crc32($t['name']) % 8] }})">
                                    <svg viewBox="0 0 48 48" width="22" height="22" fill="none" aria-hidden="true"><path fill="#fff" d="M9.8 23.4c.2-.3.4-.6.7-.8l2-3.3 3 3 2.1-2.1 2.6 3.6c.7 1 1.8 1.6 3 1.7 5 .4 9.8 2 14 4.8 1 .7 1.6 1.8 1.6 3 0 .9-.8 1.7-1.7 1.7H10.4c-1.4 0-2.6-1-2.8-2.4-.3-2.3.1-4.6 1.3-6.6Z"/><rect x="8" y="35.4" width="32" height="3" rx="1.5" fill="#fff" opacity=".55"/></svg>
                                </span>
                            @endif
                            {{ $t['name'] }}</span></td>
                        <td class="num">{{ $t['units'] }}</td>
                        <td class="num">{{ $money($t['revenue']) }} ₽</td>
                        <td class="num" style="color:var(--pos);font-weight:700">{{ $money($t['profit']) }} ₽</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Продаж за период нет.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
        <div class="card tbl-card">
            <div class="tbl-head"><h2>По источникам за период</h2></div>
            <div class="tbl-wrap"><table class="t">
                <thead><tr><th>Источник</th><th class="num">Заказов</th><th class="num">Выручка</th><th class="num">Прибыль</th></tr></thead>
                <tbody>
                @forelse($bySource as $s)
                    <tr>
                        <td><span class="nm-inline">@include('owner._src_logo', ['name' => $s['name']]){{ $s['name'] }}</span></td>
                        <td class="num">{{ $s['count'] }}</td>
                        <td class="num">{{ $money($s['revenue']) }} ₽</td>
                        <td class="num" style="color:var(--pos);font-weight:700">{{ $money($s['profit']) }} ₽</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Нет данных.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
    </div>

    </section>

    <section class="ov-panel" data-panel="sales" hidden>
    <div class="ov-bar"><button type="button" class="ov-close" data-ov-close>Свернуть ✕</button></div>
    {{-- Все продажи за месяц с маржой по каждому заказу --}}
    <div class="card tbl-card" id="sales">
        <div class="tbl-head"><h2>Все продажи за период — прибыль по каждому заказу</h2><span class="note">{{ $count }} заказ(ов) · «—» = закуп не указан</span></div>
        <div class="tbl-wrap tbl-scroll"><table class="t">
            <thead><tr>
                <th>Дата</th><th>Товар</th><th>Источник</th><th>Продавец</th>
                <th class="num">Пар</th><th class="num">Сумма</th><th class="num">Себест.</th><th class="num">Прибыль</th><th class="num">Маржа</th>
            </tr></thead>
            <tbody>
            @forelse($sold as $d)
                @php
                    $dProfit = $d->sale_profit;
                    $dMargin = $d->sale_margin_percent;
                    $dCost = $d->unit_cost_basis;
                @endphp
                <tr>
                    <td class="muted">{{ optional($d->stock_deducted_at)->format('d.m H:i') }}</td>
                    <td class="wrap">{{ $d->warehouseItem?->display_name ?? $d->title }}</td>
                    <td>{{ $d->manual_source ?: '—' }}</td>
                    <td>{{ $d->responsible?->name ?? '—' }}</td>
                    <td class="num">{{ (int) $d->sold_quantity }}</td>
                    <td class="num">{{ $money($d->amount) }} ₽</td>
                    <td class="num muted">{{ $dCost !== null ? $money($dCost).' ₽' : '—' }}</td>
                    <td class="num" style="font-weight:700;color:{{ $dProfit === null ? 'var(--muted)' : ($dProfit >= 0 ? 'var(--pos)' : 'var(--neg)') }}">{{ $dProfit !== null ? $money($dProfit).' ₽' : '—' }}</td>
                    <td class="num {{ $dMargin === null ? 'muted' : '' }}">{{ $dMargin !== null ? $dMargin.'%' : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="muted">Продаж за выбранный период нет.</td></tr>
            @endforelse
            </tbody>
        </table></div>
    </div>
    </section>
    </div>{{-- .ov-panels --}}
</div>
@endsection
