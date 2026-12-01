@extends('layouts.owner')

{{--
    «Прибыль: деньги получены» подробно (потолки) — завершённые договоры за выбранный период по готовым итогам CRM БлагоДар
    (App\Services\Owner\ContractProfit, basis=done; ответ их разработчика — docs/agent/blagodar-contract-profit-done-answer.md).
    01.12.2026, владелец: «и просто заключённых, и именно полученных денег — это по сути завершённых». Итоги, сравнение с заключёнными,
    месяцы, замерщики, базы 1С, куда ушли деньги и каждый договор с фильтрами. Только владелец всех бизнесов (?report=profit).
--}}
@php
    $n = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 0, ',', ' ').' ₽';
    $pct = fn ($v) => $v === null ? '—' : number_format((float) $v, 1, ',', ' ').'%';
    $plural = function (int $k, string $one, string $few, string $many) {
        $k = abs($k) % 100;
        $k1 = $k % 10;

        return $k > 10 && $k < 20 ? $many : ($k1 > 1 && $k1 < 5 ? $few : ($k1 === 1 ? $one : $many));
    };
    $tag = function (?float $m) use ($pct) {
        [$w, $tone] = \App\Services\Owner\ContractProfit::verdict($m);

        return $m === null ? '<span class="muted">—</span>' : '<span class="tag '.$tone.'">'.e($pct($m).($w !== '' ? ' · '.$w : '')).'</span>';
    };
    $pFrom = \Carbon\Carbon::parse($fromValue);
    $pTo = \Carbon\Carbon::parse($toValue);
    $periodLabel = $pFrom->isSameDay($pTo) ? $pFrom->format('d.m.Y') : $pFrom->format('d.m.Y').' — '.$pTo->format('d.m.Y');
    $yearFrom = now()->startOfYear()->toDateString();
    $isYear = $period === 'custom' && $fromValue === $yearFrom && $toValue === now()->toDateString();
    $dn = ($done['state'] ?? null) === 'ok' ? $done['data'] : null;
    $T = $dn['totals'] ?? null;
    $sg = ($signed['state'] ?? null) === 'ok' ? $signed['data'] : null;
    $S = $sg['totals'] ?? null;
    $items = collect($dn['items'] ?? []);
    $debtOf = fn ($i) => max(0.0, (float) ($i['revenue'] ?? 0) - (float) ($i['paid'] ?? 0));
    $withDebt = $items->filter(fn ($i) => $debtOf($i) >= 1);
    $noPay = $items->filter(fn ($i) => (float) ($i['paid'] ?? 0) < 1);
    $losses = $items->filter(fn ($i) => $i['profit'] !== null && $i['profit'] < 0);
    $months = collect($dn['by_month'] ?? [])->sortByDesc('key')->values();
    $chrono = $months->reverse()->values();
    $sgMonths = collect($sg['by_month'] ?? [])->keyBy('key');
    $monthTitle = fn (string $key) => preg_match('/^\d{4}-\d{2}$/', $key) ? \Illuminate\Support\Str::ucfirst(\Carbon\Carbon::parse($key.'-01')->translatedFormat('F Y')) : $key;
    $short = ['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];
    $bars = json_encode([
        'labels' => $chrono->map(fn ($m) => preg_match('/^\d{4}-(\d{2})$/', $m['key'], $x) ? $short[(int) $x[1] - 1] : $m['key'])->all(),
        'titles' => $chrono->map(fn ($m) => $monthTitle($m['key']))->all(),
        'sets' => [
            ['label' => 'получено, ₽', 'data' => $chrono->map(fn ($m) => round((float) $m['paid']))->all(), 'color' => '--blue'],
            ['label' => 'заработали, ₽', 'data' => $chrono->map(fn ($m) => round((float) $m['profit']))->all(), 'color' => '--accent'],
        ],
    ], JSON_UNESCAPED_UNICODE);
    $byBase = $items->groupBy('label')->map(fn ($g, $name) => [
        'name' => $name ?: '—', 'contracts' => $g->count(), 'revenue' => $g->sum('revenue'), 'paid' => $g->sum('paid'), 'profit' => $g->sum(fn ($i) => (float) ($i['profit'] ?? 0)),
    ])->sortByDesc('contracts')->values();
    $netDone = $T && $T['profit'] !== null && $overhead && $overhead['days'] > 0 ? (float) $T['profit'] - (float) $overhead['total'] : null;
    $kindsSum = $dn ? array_sum(array_map(fn ($k) => max(0, $k['sum']), $dn['kinds'])) : 0;
    $who = fn ($name) => $name ?: 'не определён';
    $day = fn (?string $d) => $d ? \Carbon\Carbon::parse($d)->format('d.m.Y') : '—';
    $q = fn (array $p) => route('owner.ceilings', ['report' => 'profit'] + $p);
@endphp

@section('title', 'Прибыль: деньги получены')
@section('subtitle')Потолки · завершённые договоры · {{ $periodLabel }} · из 1С через CRM БлагоДар@endsection

@section('nav')
    <a href="{{ $back }}#profit"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg> Сводка</a>
    <a href="#top" class="active"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 1v22M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg> Деньги получены</a>
    @if($months->count() > 1)
        <a href="#pd-months"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="17" rx="2"/><path d="M3 9h18M8 2v4M16 2v4"/></svg> По месяцам</a>
    @endif
    <a href="#pd-measurers"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.8-3.5 3.4-5.5 6.5-5.5s5.7 2 6.5 5.5M16 4.5a3.5 3.5 0 010 7M18.5 14.8c1.6.8 2.6 2.6 3 5.2"/></svg> По замерщикам</a>
    <a href="#pd-list"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01"/></svg> Все договоры</a>
@endsection

@section('content')
<div id="top"></div>
<div class="filters">
    <div class="seg">
        <a href="{{ $q(['period' => 'month']) }}" class="{{ $period === 'month' ? 'active' : '' }}">Этот месяц</a>
        <a href="{{ $q(['period' => 'prev_month']) }}" class="{{ $period === 'prev_month' ? 'active' : '' }}">Прошлый месяц</a>
        <a href="{{ $q(['period' => 'custom', 'from' => $yearFrom, 'to' => now()->toDateString()]) }}" class="{{ $isYear ? 'active' : '' }}">С начала года</a>
    </div>
    <div class="spacer"></div>
    @include('owner._daterange', ['action' => route('owner.ceilings'), 'params' => ['period' => 'custom', 'report' => 'profit'], 'from' => $fromValue, 'to' => $toValue])
</div>

@if(! $T)
    <div class="card empty-card {{ ($done['state'] ?? '') === 'error' ? 'bad' : '' }}">{{ $done['message'] ?? 'Завершённые договоры считает CRM БлагоДар по 1С; сейчас данные не пришли.' }}</div>
@else
    <div class="card rates-intro">
        <p><b>Завершён</b> — договор, у которого в 1С все заказы «Завершен». <b>День завершения</b> — когда в 1С завершили последний заказ договора
            (по истории изменений заказа). <b>Получено</b> — деньги заказчика по договору: касса, счёт и карта минус возвраты.
            <b>Заработали</b> — получено минус расход: монтаж — по выплатам бригадам, где они есть, иначе по ставке; материалы, отделы, налоги — как в «Прибыли договоров».</p>
        <p class="muted"><b>Не видно оплаты</b> — сумма договора минус полученное. Часто это не долг: оплату завели в 1С без договора
            или к другому договору того же заказчика, и привязать её нельзя. Считает CRM БлагоДар по обеим рабочим базам 1С@if($dn['updated']), 1С на {{ $dn['updated']->format($dn['updated']->isToday() ? 'H:i' : 'd.m.Y H:i') }}@endif.
            Номер договора открывает его в CRM БлагоДар («Договоры в 1С»).</p>
        @foreach($dn['stale'] as $warn)
            <p class="tm-warn">{{ $warn }}</p>
        @endforeach
    </div>

    <div class="kpis4 pd-kpis">
        <div class="card mini">
            <div class="lbl">Завершено договоров</div>
            <div class="val num">{{ $n($T['contracts']) }}</div>
            <div class="sub">{{ $periodLabel }}@if($T['date_unknown'] > 0) · у {{ $n($T['date_unknown']) }} день примерный@endif</div>
        </div>
        <div class="card mini">
            <div class="lbl">Получено денег</div>
            <div class="val num">{{ $money($T['paid']) }}</div>
            <div class="sub">из суммы договоров {{ $money($T['revenue']) }}@if(($T['revenue'] ?? 0) > 0) · {{ number_format((float) $T['paid'] / (float) $T['revenue'] * 100, 0, ',', ' ') }}%@endif</div>
        </div>
        <div class="card mini">
            <div class="lbl">Потратили</div>
            <div class="val num">{{ $money($T['costs']) }}</div>
            <div class="sub">{{ $T['plan_works'] > 0 ? 'монтаж по ставке, а не по выплатам, — у '.$n($T['plan_works']).' '.$plural($T['plan_works'], 'договора', 'договоров', 'договоров') : 'монтаж — по выплатам бригадам' }}</div>
        </div>
        <div class="card mini">
            <div class="lbl">Заработали</div>
            <div class="val num {{ ($T['profit'] ?? 0) < 0 ? 'neg' : '' }}" style="{{ ($T['profit'] ?? 0) >= 0 ? 'color:var(--pos)' : '' }}">{{ $money($T['profit']) }}</div>
            <div class="sub">{!! $tag($T['margin']) !!} <span class="muted">от полученного</span></div>
            @if($T['no_costs'] > 0)
                <div class="warn">у {{ $n($T['no_costs']) }} {{ $plural($T['no_costs'], 'договора', 'договоров', 'договоров') }} в 1С нет строк заказов — в «заработали» не вошли</div>
            @endif
        </div>
        <div class="card mini">
            <div class="lbl">Не видно оплаты в 1С</div>
            <div class="val num">{{ $money($T['debt']) }}</div>
            <div class="sub">у {{ $n($withDebt->count()) }} {{ $plural($withDebt->count(), 'договора', 'договоров', 'договоров') }}@if($noPay->count() > 0), из них у {{ $n($noPay->count()) }} — ни одной оплаты@endif</div>
        </div>
        <div class="card mini">
            <div class="lbl">Заключено за период</div>
            <div class="val num">{{ $S ? $n($S['contracts']) : '—' }}</div>
            <div class="sub">{{ $S ? 'на '.$money($S['revenue']).' · эти деньги ещё придут' : 'итоги заключённых сейчас не пришли' }}</div>
        </div>
        <div class="card mini">
            <div class="lbl">Заработаем по заключённым</div>
            <div class="val num">{{ $S ? $money($S['profit']) : '—' }}</div>
            <div class="sub">@if($S){!! $tag($S['margin']) !!}@endif</div>
        </div>
        <div class="card mini">
            <div class="lbl">Чистыми по полученным</div>
            <div class="val num {{ ($netDone ?? 0) < 0 ? 'neg' : '' }}">{{ $netDone !== null ? $money($netDone) : '—' }}</div>
            <div class="sub">{{ $netDone !== null ? 'заработали − общие расходы '.$money($overhead['total']) : 'общих расходов за будущие дни нет' }}</div>
        </div>
    </div>

    @if($chrono->count() > 1)
        <div class="card chartcard">
            <div class="sec" style="margin:0 0 4px">
                <h2>Получено и заработано по месяцам</h2>
                <div class="legend">
                    <span class="lg"><span class="dot2" style="background:var(--blue)"></span>получено</span>
                    <span class="lg"><span class="dot2" style="background:var(--accent)"></span>заработали</span>
                </div>
            </div>
            <div class="chart-h"><canvas id="pd-bars" data-bars="{{ $bars }}"></canvas></div>
        </div>

        <div class="card tbl-card" id="pd-months">
            <div class="tbl-head"><h2>По месяцам</h2><span class="note">завершено — по дню завершения, заключено — по дню договора</span></div>
            <div class="tbl-wrap"><table class="t">
                <thead><tr><th>Месяц</th><th class="num">Завершено</th><th class="num">Сумма договоров</th><th class="num">Получено</th><th class="num">Не видно оплаты</th>
                    <th class="num">Потратили</th><th class="num">Заработали</th><th>Маржа</th><th class="num pd-sg">Заключено</th><th class="num pd-sg">Заработаем</th></tr></thead>
                <tbody>
                @foreach($months as $m)
                    @php $s = $sgMonths[$m['key']] ?? null; @endphp
                    <tr>
                        <td>{{ $monthTitle($m['key']) }}</td>
                        <td class="num"><b>{{ $n($m['contracts']) }}</b></td>
                        <td class="num">{{ $money($m['revenue']) }}</td>
                        <td class="num">{{ $money($m['paid']) }}</td>
                        <td class="num muted">{{ ($m['debt'] ?? 0) >= 1 ? $money($m['debt']) : '—' }}</td>
                        <td class="num">{{ $money($m['costs']) }}</td>
                        <td class="num"><b class="{{ ($m['profit'] ?? 0) < 0 ? 'tm-neg' : '' }}">{{ $money($m['profit']) }}</b></td>
                        <td>{!! $tag($m['margin']) !!}</td>
                        <td class="num pd-sg">{{ $s ? $n($s['contracts']) : '—' }}</td>
                        <td class="num pd-sg">{{ $s ? $money($s['profit']) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr class="tm-total">
                    <td>Итого</td>
                    <td class="num"><b>{{ $n($T['contracts']) }}</b></td>
                    <td class="num">{{ $money($T['revenue']) }}</td>
                    <td class="num">{{ $money($T['paid']) }}</td>
                    <td class="num">{{ $money($T['debt']) }}</td>
                    <td class="num">{{ $money($T['costs']) }}</td>
                    <td class="num"><b>{{ $money($T['profit']) }}</b></td>
                    <td>{!! $tag($T['margin']) !!}</td>
                    <td class="num pd-sg">{{ $S ? $n($S['contracts']) : '—' }}</td>
                    <td class="num pd-sg">{{ $S ? $money($S['profit']) : '—' }}</td>
                </tr></tfoot>
            </table></div>
        </div>
    @endif

    @if(count($dn['by_measurer']) > 0)
        <div class="card tbl-card" id="pd-measurers">
            <div class="tbl-head"><h2>По замерщикам</h2><span class="note">чьи договоры завершены · нажмите замерщика — ниже только его договоры</span></div>
            <div class="tbl-wrap"><table class="t sortable" data-sorted="1">
                <thead><tr><th>Замерщик</th><th class="num">Договоров</th><th class="num">Получено</th><th class="num">Не видно оплаты</th><th class="num">Заработали</th><th>Маржа</th>
                    <th class="num" title="у стольких договоров монтаж посчитан по ставке, а не по выплатам бригадам">Монтаж по ставке</th></tr></thead>
                <tbody>
                @foreach($dn['by_measurer'] as $r)
                    @php $name = $r['measurer'] === 'Замерщик не определён' ? '' : $r['measurer']; @endphp
                    <tr>
                        <td><a href="#pd-list" class="tm-who" data-who-f="{{ $name ?: '—' }}">@include('owner._op_ava', ['name' => $who($name)])</a></td>
                        <td class="num"><b>{{ $n($r['contracts']) }}</b></td>
                        <td class="num" data-v="{{ (float) $r['paid'] }}">{{ $money($r['paid']) }}</td>
                        <td class="num muted" data-v="{{ (float) $r['debt'] }}">{{ ($r['debt'] ?? 0) >= 1 ? $money($r['debt']) : '—' }}</td>
                        <td class="num" data-v="{{ (float) $r['profit'] }}">{{ $money($r['profit']) }}</td>
                        <td data-v="{{ $r['margin'] ?? -9999 }}">{!! $tag($r['margin']) !!}</td>
                        <td class="num {{ $r['plan_works'] > 0 ? '' : 'muted' }}">{{ $r['plan_works'] > 0 ? $n($r['plan_works']) : '—' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    @endif

    <div class="tm-split">
        @if(count($dn['kinds']) > 0 && $kindsSum > 0)
            <div class="card profit-flow" style="margin:0">
                <div class="pf-head"><b>Куда ушли деньги</b><span class="note">из {{ $money($T['costs']) }} расхода</span></div>
                <div class="pf-bar" role="img" aria-label="Расход по статьям">
                    @foreach($dn['kinds'] as $k)
                        @if($k['sum'] > 0)<span style="width:{{ round($k['sum'] / $kindsSum * 100, 2) }}%;background:{{ $k['color'] }}" title="{{ $k['label'] }} — {{ $money($k['sum']) }}"></span>@endif
                    @endforeach
                </div>
                <div class="pf-list">
                    @foreach($dn['kinds'] as $k)
                        <div class="pf-item"><span class="dot2" style="background:{{ $k['color'] }}"></span>{{ $k['label'] }}
                            <b class="num">{{ $money($k['sum']) }}</b><span class="muted num">{{ round(max(0, $k['sum']) / $kindsSum * 100) }}%</span></div>
                    @endforeach
                </div>
            </div>
        @endif
        @if($byBase->count() > 0)
            <div class="card tbl-card" style="margin:0">
                <div class="tbl-head"><h2>По базам 1С</h2></div>
                <div class="tbl-wrap"><table class="t">
                    <thead><tr><th>База</th><th class="num">Договоров</th><th class="num">Получено</th><th class="num">Заработали</th></tr></thead>
                    <tbody>
                    @foreach($byBase as $r)
                        <tr><td>{{ $r['name'] }}</td><td class="num"><b>{{ $n($r['contracts']) }}</b></td><td class="num">{{ $money($r['paid']) }}</td><td class="num">{{ $money($r['profit']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif
    </div>

    {{-- каждый договор: фильтры (что смотреть, замерщик, база, номер), сортировка по столбцам; длинный список — по 300 строк --}}
    <div class="card tbl-card" id="pd-list">
        <div class="tbl-head"><h2>Все договоры</h2><span class="note" id="pdShown">{{ $n($items->count()) }} {{ $plural($items->count(), 'договор', 'договора', 'договоров') }}</span></div>
        @if($items->isEmpty())
            <div class="empty-card" style="margin:0">Завершённых договоров за период нет.</div>
        @else
            <div class="tm-filters">
                <div class="seg" role="group" aria-label="Какие договоры">
                    <button type="button" class="active" data-flag-f="">Все</button>
                    <button type="button" data-flag-f="debt">Не видно оплаты · {{ $n($withDebt->count()) }}</button>
                    <button type="button" data-flag-f="loss">В минус · {{ $n($losses->count()) }}</button>
                    <button type="button" data-flag-f="plan">Монтаж по ставке · {{ $n($items->where('plan_works', true)->count()) }}</button>
                </div>
                <select id="pdWho" aria-label="Замерщик">
                    <option value="">Все замерщики</option>
                    @foreach($items->groupBy(fn ($i) => $i['measurer'] ?? '—')->map->count()->sortDesc() as $name => $cnt)
                        <option value="{{ $name }}">{{ $name === '—' ? 'не определён' : $name }} · {{ $cnt }}</option>
                    @endforeach
                </select>
                @if($byBase->count() > 1)
                    <select id="pdBase" aria-label="База 1С">
                        <option value="">Все базы 1С</option>
                        @foreach($byBase as $r)<option value="{{ $r['name'] }}">{{ $r['name'] }} · {{ $r['contracts'] }}</option>@endforeach
                    </select>
                @endif
                <input type="search" id="pdNum" class="pd-num" placeholder="№ договора" inputmode="numeric" autocomplete="off" aria-label="Номер договора">
                <button type="button" class="tm-reset" id="pdReset" hidden>Сбросить</button>
            </div>
            <div class="tbl-wrap"><table class="t sortable pd-list" data-sorted="2">
                <thead><tr><th>Договор</th><th>Договор от</th><th>Завершён</th><th class="num">Сумма</th><th class="num">Получено</th><th class="num">Не видно оплаты</th>
                    <th class="num">Расход</th><th class="num">Заработали</th><th>Маржа</th><th>Замерщик</th></tr></thead>
                <tbody>
                @foreach($items as $i)
                    @php
                        $debt = $debtOf($i);
                        $flags = trim(($debt >= 1 ? 'debt ' : '').($i['profit'] !== null && $i['profit'] < 0 ? 'loss ' : '').($i['plan_works'] ? 'plan' : ''));
                    @endphp
                    <tr data-pd data-flags="{{ $flags }}" data-who="{{ $i['measurer'] ?? '—' }}" data-base="{{ $i['label'] ?: '—' }}" data-num="{{ $i['number'] }}"
                        data-paid="{{ (float) $i['paid'] }}" data-profit="{{ (float) ($i['profit'] ?? 0) }}">
                        <td>@if($i['url'])<a href="{{ $i['url'] }}" target="_blank" rel="noopener" title="Открыть договор в CRM БлагоДар"><b>№ {{ $i['number'] }}</b></a>@else<b>№ {{ $i['number'] }}</b>@endif
                            <span class="muted pd-base">{{ $i['label'] }}</span></td>
                        <td class="muted" data-v="{{ $i['contract_date'] ? str_replace('-', '', $i['contract_date']) : 0 }}">{{ $day($i['contract_date']) }}</td>
                        <td data-v="{{ $i['done_at'] ? str_replace('-', '', $i['done_at']) : 0 }}">{{ $day($i['done_at']) }}@if(! $i['date_known']) <span class="muted" title="точного дня завершения в 1С нет">≈</span>@endif</td>
                        <td class="num" data-v="{{ (float) $i['revenue'] }}">{{ $money($i['revenue']) }}</td>
                        <td class="num" data-v="{{ (float) $i['paid'] }}">{{ $money($i['paid']) }}</td>
                        <td class="num {{ $debt >= 1 ? 'pd-debt' : 'muted' }}" data-v="{{ $debt }}">{{ $debt >= 1 ? $money($debt) : '—' }}</td>
                        <td class="num" data-v="{{ (float) ($i['costs'] ?? -1) }}">{{ $i['costs'] !== null ? $money($i['costs']) : 'нет строк' }}@if($i['plan_works']) <span class="muted" title="монтаж по ставке, а не по выплатам бригадам">·ст</span>@endif</td>
                        <td class="num" data-v="{{ (float) ($i['profit'] ?? 0) }}"><b class="{{ ($i['profit'] ?? 0) < 0 ? 'tm-neg' : '' }}">{{ $money($i['profit']) }}</b></td>
                        <td data-v="{{ $i['margin'] ?? -9999 }}">{!! $tag($i['margin']) !!}</td>
                        <td>{{ $who($i['measurer']) }}</td>
                    </tr>
                @endforeach
                <tr class="grp tm-none" hidden><td colspan="10" class="muted">Таких договоров нет.</td></tr>
                </tbody>
            </table></div>
            <div class="pd-more" id="pdMore" hidden><button type="button" class="export" id="pdMoreBtn">Показать все</button></div>
            <p class="foot-note tm-foot">·ст — монтаж посчитан по ставке: выплат бригаде по договору в 1С нет (у договоров до августа — всегда).</p>
        @endif
    </div>
@endif
@endsection

@push('scripts')
<script>
(function () {
    var box = document.getElementById('pd-list');
    if (!box || !box.querySelector('tr[data-pd]')) return;
    var LIMIT = 300, all = false, flag = '';
    var who = document.getElementById('pdWho'), base = document.getElementById('pdBase'), num = document.getElementById('pdNum');
    var reset = document.getElementById('pdReset'), more = document.getElementById('pdMore'), moreBtn = document.getElementById('pdMoreBtn');
    var fmt = function (v) { return Math.round(v).toLocaleString('ru-RU') + ' ₽'; };
    var word = function (k) { var d = Math.abs(k) % 100, d1 = d % 10; return d > 10 && d < 20 ? 'договоров' : (d1 > 1 && d1 < 5 ? 'договора' : (d1 === 1 ? 'договор' : 'договоров')); };
    function apply() {
        var w = who ? who.value : '', b = base ? base.value : '', q = num ? num.value.trim() : '';
        var total = 0, shown = 0, paid = 0, profit = 0, rows = box.querySelectorAll('tbody tr[data-pd]');
        rows.forEach(function (tr) {
            var on = (!flag || (' ' + tr.dataset.flags + ' ').indexOf(' ' + flag + ' ') >= 0) && (!w || tr.dataset.who === w)
                && (!b || tr.dataset.base === b) && (!q || tr.dataset.num.indexOf(q) >= 0);
            if (on) { total++; paid += +tr.dataset.paid; profit += +tr.dataset.profit; }
            var vis = on && (all || shown < LIMIT);
            if (vis) shown++;
            tr.hidden = !vis;
        });
        box.querySelector('tr.tm-none').hidden = total > 0;
        var filtered = flag || w || b || q;
        document.getElementById('pdShown').textContent = (filtered ? 'показано ' : '') + total + ' ' + word(total) + ' · получено ' + fmt(paid) + ' · заработали ' + fmt(profit);
        reset.hidden = !filtered;
        more.hidden = shown >= total;
        moreBtn.textContent = 'Показать все ' + total + ' ' + word(total);
    }
    function setFlag(f) {
        flag = f;
        box.querySelectorAll('[data-flag-f]').forEach(function (x) { x.classList.toggle('active', x.dataset.flagF === f); });
    }
    box.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-flag-f]');
        if (btn) { setFlag(btn.dataset.flagF); apply(); }
        // сортировка столбцом переставила строки — первые 300 считаем заново
        if (e.target.closest('th')) setTimeout(apply, 0);
    });
    [who, base].forEach(function (s) { if (s) s.addEventListener('change', apply); });
    if (num) num.addEventListener('input', apply);
    moreBtn.addEventListener('click', function () { all = true; apply(); });
    reset.addEventListener('click', function () { setFlag(''); if (who) who.value = ''; if (base) base.value = ''; if (num) num.value = ''; apply(); });
    document.addEventListener('click', function (e) {
        var a = e.target.closest('[data-who-f]');
        if (!a || !who) return;
        e.preventDefault();
        who.value = a.dataset.whoF;
        apply();
        box.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    apply();
})();
</script>
@endpush
