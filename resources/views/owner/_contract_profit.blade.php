{{--
    «Прибыль договоров (потолки)» — готовые итоги CRM БлагоДар (App\Services\Owner\ContractProfit), только на странице владельца.
    Нет итогов — пишем словами, нули не рисуем. Помощники $money, $n, $pct, $plural — из owner/ceilings, а отдельно (?part=profit) — свои.
--}}
@php
    $n ??= fn ($v) => number_format((float) $v, 0, ',', ' ');
    $pct ??= fn ($v) => $v === null ? '—' : number_format((float) $v, 1, ',', ' ').'%';
    $money ??= fn ($v) => $v === null ? '—' : number_format((float) $v, 0, ',', ' ').' ₽';
    $plural ??= function (int $k, string $one, string $few, string $many) {
        $k = abs($k) % 100;
        $k1 = $k % 10;

        return $k > 10 && $k < 20 ? $many : ($k1 > 1 && $k1 < 5 ? $few : ($k1 === 1 ? $one : $many));
    };
    $pf = $profit['data'] ?? null;
    $pfT = $pf['totals'] ?? null;
    // общие расходы сверх расходов договоров (App\Services\Owner\Overhead) — «Чистыми останется»
    $overhead ??= null;
    $net = $pfT && $overhead && $overhead['days'] > 0 ? (float) $pfT['profit'] - (float) $overhead['total'] : null;
    // завершённые за период — деньги получены (01.12.2026): ContractProfit basis=done; пока CRM БлагоДар их не отдаёт — словами
    $done ??= null;
    $dnT = ($done['state'] ?? null) === 'ok' ? ($done['data']['totals'] ?? null) : null;
    $dnProfit = $dnT && $dnT['profit'] !== null ? (float) $dnT['profit'] : null;
    $netDone = $dnProfit !== null && $net !== null ? $dnProfit - (float) $overhead['total'] : null;
    // досчёт у нас строк без ставки или цены закупки (App\Services\Owner\ContractProfitFill)
    $fill = $pf['fill'] ?? null;
    $sharePct = fn ($v) => number_format((float) $v * 100, 1, ',', ' ').'%';
    $ratesUrl = route('owner.ceilings', ['rates' => 1] + request()->only(['period', 'from', 'to']));
    [$pfWord, $pfTone] = \App\Services\Owner\ContractProfit::verdict($pfT['margin'] ?? null);
    $pfMargin = fn (?float $m) => $m === null ? '—' : $pct($m);
    $pfTag = function (?float $m) use ($pfMargin) {
        [$w, $tone] = \App\Services\Owner\ContractProfit::verdict($m);

        return $m === null ? '<span class="muted">—</span>' : '<span class="tag '.$tone.'">'.e($pfMargin($m).($w !== '' ? ' · '.$w : '')).'</span>';
    };
@endphp
{{-- цифра плашки «Прибыль договоров» на сводке (07.12.2026) --}}
<i hidden data-tile-src="profit" @if(($profit['state'] ?? 'off') === 'ok') data-val="{{ $money($pfT['profit']) }}" data-tone="{{ ($pfT['profit'] ?? 0) < 0 ? 'neg' : '' }}"
   data-sub="заработаем по заключённым{{ $dnProfit !== null ? ' · заработали '.$money($dnProfit) : '' }}" @else data-val="—" data-sub="итогов из CRM БлагоДар нет" @endif></i>
<div class="sec" id="profit"><h2>Прибыль договоров</h2>
    <span class="note">заключённые и завершённые договоры · итоги CRM БлагоДар@if($pf && $pf['updated']) · 1С на {{ $pf['updated']->format($pf['updated']->isToday() ? 'H:i' : 'd.m H:i') }}@endif</span>
</div>
@if(($profit['state'] ?? 'off') !== 'ok')
    <div class="card empty-card">{{ $profit['message'] }}</div>
@else
    @foreach($pf['stale'] as $warn)
        <div class="card empty-card bad">Данные могут быть устаревшими: {{ $warn }}</div>
    @endforeach
    {{-- 07.12.2026: блок вкладками — не листать: заключено / деньги получены / чистыми / по замерщикам и месяцам --}}
    <div class="ov-sub" data-subtabs="profit">
    <div class="ov-tabs" role="tablist"><button type="button" data-sub-btn="signed" role="tab">Заключено</button><button type="button" data-sub-btn="done" role="tab">Деньги получены</button>@if($net !== null)<button type="button" data-sub-btn="net" role="tab">Чистыми</button>@endif @if(count($pf['by_measurer']) > 0 || count($pf['by_month']) > 1)<button type="button" data-sub-btn="tables" role="tab">{{ count($pf['by_month']) > 1 ? 'По замерщикам и месяцам' : 'По замерщикам' }}</button>@endif</div>
    <div data-sub="signed">
    <div class="pf-basis"><b>Заключено за период</b><span>по дню договора — эти деньги ещё придут</span></div>
    <div class="kpis4 profit-kpis">
        <div class="card mini">
            <div class="lbl">Договоров</div>
            <div class="val num">{{ $n($pfT['contracts']) }}</div>
            <div class="sub">заключено за период</div>
        </div>
        <div class="card mini">
            <div class="lbl">Получим</div>
            <div class="val num">{{ $money($pfT['revenue']) }}</div>
            <div class="sub">сумма договоров</div>
        </div>
        @php $pfCan = count($pf['kinds']) > 0; @endphp
        <div @class(['card mini', 'pf-tog' => $pfCan]) @if($pfCan) data-tm-toggle="pf-costs" tabindex="0" role="button" aria-expanded="false" title="Куда потратим и как считали" @endif>
            <div class="lbl">Потратим</div>
            <div class="val num">{{ $money($pfT['costs']) }}</div>
            <div class="sub">монтаж, материалы, отделы, налоги</div>
            @if($pfCan)<div class="pf-tog-l"><i class="tm-chev"></i>куда и как считали</div>@endif
        </div>
        <div class="card mini">
            <div class="lbl">Заработаем</div>
            <div class="val num {{ ($pfT['profit'] ?? 0) < 0 ? 'neg' : '' }}">{{ $money($pfT['profit']) }}</div>
            <div class="sub">@if($pfT['margin'] !== null)<span class="tag {{ $pfTone }}">маржа {{ $pfMargin($pfT['margin']) }} · {{ $pfWord }}</span>@endif</div>
            @if($pfT['incomplete'] > 0)
                <div class="warn">у {{ $n($pfT['incomplete']) }} {{ $plural($pfT['incomplete'], 'договора', 'договоров', 'договоров') }} в 1С не хватает цены или ставки — на деле прибыль меньше</div>
            @endif
        </div>
    </div>
    @if($pfCan)
        @include('owner._pf_costs', ['key' => 'pf-costs', 'basis' => 'signed', 'd' => $pf])
    @endif

    @if($fill)
        <div class="card fill-card">
            <div class="fill-tx">
                <b>Досчитано у нас: −{{ $money($fill['delta']) }} к прибыли по {{ $n($fill['contracts']) }} {{ $plural($fill['contracts'], 'договору', 'договорам', 'договорам') }}</b>
                <span>в 1С у них нет ставки монтажникам или цены закупки, в CRM БлагоДар прибыль {{ $money($fill['blagodar_profit']) }} ·
                    @if($fill['rate_lines'] > 0)по ставкам руководства — {{ $n($fill['rate_lines']) }} {{ $plural($fill['rate_lines'], 'строка', 'строки', 'строк') }} на {{ $money($fill['rate_sum']) }}@if($fill['share_lines'] > 0), @endif @endif
                    @if($fill['share_lines'] > 0)по средней доле (работы {{ $sharePct($fill['shares']['work'] ?? 0) }} цены, товары {{ $sharePct($fill['shares']['goods'] ?? 0) }}) — {{ $n($fill['share_lines']) }} {{ $plural($fill['share_lines'], 'строка', 'строки', 'строк') }} на {{ $money($fill['share_sum']) }}@endif
                    · <span class="{{ $fill['stale'] ? 'fill-stale' : '' }}">строки на {{ $fill['at']->format($fill['at']->isToday() ? 'H:i' : 'd.m H:i') }}</span></span>
            </div>
            <a class="export" href="{{ $ratesUrl }}">Ставки для строк без цены</a>
        </div>
    @endif

    </div>
    <div data-sub="done">
    <div class="pf-basis" id="profit-done"><b>Завершено за период — деньги получены</b><span>договоры, у которых все заказы в 1С «Завершен», по дню завершения</span>
        @if($dnT)<a class="tm-more" href="{{ route('owner.ceilings', ['report' => 'profit'] + request()->only(['period', 'from', 'to'])) }}">Подробно: каждый договор →</a>@endif</div>
    @if($dnT)
        @php [$dnWord, $dnTone] = \App\Services\Owner\ContractProfit::verdict($dnT['margin']); @endphp
        <div class="kpis4 profit-kpis">
            <div class="card mini">
                <div class="lbl">Завершено договоров</div>
                <div class="val num">{{ $n($dnT['contracts']) }}</div>
                <div class="sub">{{ $dnT['date_unknown'] > 0 ? 'у '.$n($dnT['date_unknown']).' день завершения примерный' : 'по дню завершения' }}</div>
            </div>
            <div class="card mini">
                <div class="lbl">Получено денег</div>
                <div class="val num">{{ $money($dnT['paid']) }}</div>
                <div class="sub">сумма договоров {{ $money($dnT['revenue']) }}@if(($dnT['debt'] ?? 0) >= 1) · <span class="pf-debt" title="сумма договоров минус полученное: часто оплата заведена в 1С без договора — не обязательно долг">не видно оплаты в 1С {{ $money($dnT['debt']) }}</span>@endif</div>
            </div>
            @php $dnCan = count($done['data']['kinds'] ?? []) > 0; @endphp
            <div @class(['card mini', 'pf-tog' => $dnCan]) @if($dnCan) data-tm-toggle="pf-costs-done" tabindex="0" role="button" aria-expanded="false" title="Куда потратили и как считали" @endif>
                <div class="lbl">Потратили</div>
                <div class="val num">{{ $money($dnT['costs']) }}</div>
                <div class="sub">{{ $dnT['plan_works'] > 0 ? 'монтаж по ставке, а не по выплатам, — у '.$n($dnT['plan_works']).' '.$plural($dnT['plan_works'], 'договора', 'договоров', 'договоров') : 'монтаж — по выплатам бригадам' }}</div>
                @if($dnCan)<div class="pf-tog-l"><i class="tm-chev"></i>куда и как считали</div>@endif
            </div>
            <div class="card mini">
                <div class="lbl">Заработали</div>
                <div class="val num {{ ($dnProfit ?? 0) < 0 ? 'neg' : '' }}">{{ $money($dnProfit) }}</div>
                <div class="sub">@if($dnT['margin'] !== null)<span class="tag {{ $dnTone }}">маржа {{ $pfMargin($dnT['margin']) }} · {{ $dnWord }}</span>@endif</div>
                @if($dnT['no_costs'] > 0)
                    <div class="warn">у {{ $n($dnT['no_costs']) }} {{ $plural($dnT['no_costs'], 'договора', 'договоров', 'договоров') }} в 1С нет строк заказов — в «заработали» не вошли</div>
                @elseif($dnT['incomplete'] > 0)
                    <div class="warn">у {{ $n($dnT['incomplete']) }} {{ $plural($dnT['incomplete'], 'договора', 'договоров', 'договоров') }} в 1С не хватает цены или ставки — на деле прибыль меньше</div>
                @endif
            </div>
        </div>
        @if($dnCan)
            @include('owner._pf_costs', ['key' => 'pf-costs-done', 'basis' => 'done', 'd' => $done['data']])
        @endif
    @else
        <div class="card empty-card">{{ $done['message'] ??'Завершённые договоры и полученные деньги считаются в CRM БлагоДар — появятся здесь, когда их выдача начнёт их отдавать.' }}</div>
    @endif

    </div>
    <div data-sub="net">
    @if($net !== null)
        <div class="card net-card">
            <div class="net-col">
                <div class="net-main">
                    <div class="lbl">Чистыми останется{{ $netDone !== null ? ' · по заключённым' : '' }}</div>
                    <div class="val num {{ $net < 0 ? 'neg' : '' }}">{{ $money($net) }}</div>
                    <div class="sub">заработаем {{ $money($pfT['profit']) }} − общие расходы {{ $money($overhead['total']) }}
                        за {{ $overhead['days'] }} {{ $plural($overhead['days'], 'день', 'дня', 'дней') }}</div>
                </div>
                @if($netDone !== null)
                    <div class="net-main">
                        <div class="lbl">Чистыми · по полученным деньгам</div>
                        <div class="val num {{ $netDone < 0 ? 'neg' : '' }}">{{ $money($netDone) }}</div>
                        <div class="sub">заработали {{ $money($dnProfit) }} − те же общие расходы</div>
                    </div>
                @endif
            </div>
            <div class="net-list">
                @foreach($overhead['items'] as $it)
                    <div class="net-item"><span>{{ $it['label'] }}<i>{{ $it['note'] }}</i></span><b class="num">{{ $money($it['sum']) }}</b></div>
                @endforeach
            </div>
        </div>
    @endif

    </div>
    <div data-sub="tables">
    {{-- «Куда уходят деньги» с 04.12.2026 — в раскрытии плитки «Потратим» (owner/_pf_costs) --}}

    <div class="profit-tables">
        @if(count($pf['by_measurer']) > 0)
            <div class="card tbl-card">
                <div class="tbl-head"><h2>По замерщикам</h2><span class="note">чьи замеры стали договорами</span></div>
                <div class="tbl-wrap"><table class="t sortable" data-sorted="1">
                    <thead><tr><th>Замерщик</th><th class="num">Договоров</th><th class="num">Получим</th><th class="num">Заработаем</th><th>Маржа</th><th class="num" title="у стольких договоров в 1С не хватает цены или ставки — прибыль по ним на деле меньше">Без цены в 1С</th></tr></thead>
                    <tbody>
                    @foreach($pf['by_measurer'] as $r)
                        <tr>
                            <td>{{ $r['measurer'] }}</td>
                            <td class="num">{{ $n($r['contracts']) }}</td>
                            <td class="num">{{ $money($r['revenue']) }}</td>
                            <td class="num">{{ $money($r['profit']) }}</td>
                            <td>{!! $pfTag($r['margin']) !!}</td>
                            <td class="num {{ $r['incomplete'] > 0 ? 'pf-inc' : 'muted' }}">{{ $r['incomplete'] > 0 ? $n($r['incomplete']) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif
        {{-- по месяцам — когда период шире месяца --}}
        @if(count($pf['by_month']) > 1)
            <div class="card tbl-card">
                <div class="tbl-head"><h2>По месяцам</h2></div>
                <div class="tbl-wrap"><table class="t">
                    <thead><tr><th>Месяц</th><th class="num">Договоров</th><th class="num">Получим</th><th class="num">Заработаем</th><th>Маржа</th><th class="num" title="у стольких договоров в 1С не хватает цены или ставки — прибыль по ним на деле меньше">Без цены в 1С</th></tr></thead>
                    <tbody>
                    @foreach($pf['by_month'] as $r)
                        <tr>
                            <td>{{ mb_convert_case($r['title'], MB_CASE_TITLE) }}</td>
                            <td class="num">{{ $n($r['contracts']) }}</td>
                            <td class="num">{{ $money($r['revenue']) }}</td>
                            <td class="num">{{ $money($r['profit']) }}</td>
                            <td>{!! $pfTag($r['margin']) !!}</td>
                            <td class="num {{ $r['incomplete'] > 0 ? 'pf-inc' : 'muted' }}">{{ $r['incomplete'] > 0 ? $n($r['incomplete']) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif
    </div>

    @if($pf['url'])
        <div class="profit-more"><a class="export" href="{{ $pf['url'] }}" target="_blank" rel="noopener">Подробно в CRM БлагоДар
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M7 17L17 7M9 7h8v8"/></svg></a></div>
    @endif
    </div>
    </div>{{-- .ov-sub --}}
@endif
