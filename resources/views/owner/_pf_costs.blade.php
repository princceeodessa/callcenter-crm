{{--
    Раскрытие плиток «Потратим» (заключено) и «Потратили» (завершено) — 04.12.2026, владелец: «надо прям здесь подробно выводить,
    раскрывать, куда потрачены и как считалось». Статьи расхода — итоги CRM БлагоДар; «как считали» — по расчёту «Прибыли договоров»
    (packages/shared/src/calc/contract-profit.ts в CRM БлагоДар, правило 262). Раскрывается кликом по плитке (data-tm-toggle в owner/ceilings).
    Ждёт: $key, $basis (signed|done), $d (data из ContractProfit), помощники $money, $n, $plural из _contract_profit; $fill — досчёт у нас.
--}}
@php
    $cT = $d['totals'];
    $isDone = $basis === 'done';
    // доля статьи: у заключённых — от суммы договоров, у завершённых — от полученных денег
    $cBase = $isDone ? (float) ($cT['paid'] ?? 0) : (float) ($cT['revenue'] ?? 0);
    $cKinds = collect($d['kinds'] ?? []);
    $cSum = (float) $cKinds->sum(fn ($k) => max(0, (float) $k['sum']));
    $cShare = fn ($v, $of) => $of > 0 ? number_format((float) $v / $of * 100, 1, ',', ' ').'%' : '—';
    $cDeps = collect($d['departments'] ?? []);
    $cFill = $isDone ? [] : array_filter(['installers' => $fill['works'] ?? 0, 'goods' => $fill['goods'] ?? 0, 'usn' => $fill['usn'] ?? 0], fn ($v) => abs((float) $v) >= 1);
    $cPlan = (int) ($cT['plan_works'] ?? 0);
    $cHow = [
        'installers' => $isDone
            ? 'По выплатам бригадам — приходные «ЗП» в 1С по договору. Где выплат ещё нет — по ставке, как у заключённых'
                .($cPlan > 0 ? ': так посчитано у '.$n($cPlan).' '.$plural($cPlan, 'договора', 'договоров', 'договоров').' (у договоров до августа — всегда)' : '').'.'
            : 'Строки-работы договора × ставка монтажникам на день договора — справочник работ CRM БлагоДар и ставки 1С «Монтажникам». '
                .'Работа без ставки — по тому, сколько бухгалтерия обычно платит бригаде за неё (по прошлым «ЗП»).',
        'materials' => 'Материал компании на работы: нормы справочника работ (например, профиль под багет — 1 м на метр) × закупочная цена 1С, '
            .'но не меньше ставки «расходка на м² потолка». Что бригада покупает сама — не входит.',
        'canvas' => 'Полотно отдельной строкой в заказе не идёт: м² строк «Монтаж потолочного покрытия» × ставка «полотно за м²».',
        'goods' => 'Товары из заказов (светильники, карнизы и т. п.) — по закупочной цене 1С, нет её — по учётной.',
        'departments' => 'Проценты от суммы договора по ставкам на день договора.',
        'vat' => 'НДС из строк заказов 1С, как записан: 5 % у ИП Закировой с марта 2026, 22 % у заказов организаций, «без НДС» — ноль.',
        'usn' => 'УСН «доходы минус расходы»: 15 % с (сумма без НДС − расходы договора), но не меньше 1 % суммы без НДС.',
        'acquiring' => $isDone
            ? 'Комиссия банка с оплат картой — по факту, где оплаты картой были, иначе средняя доля.'
            : 'Средняя доля, которую банк берёт с оплат картой; комиссия по факту — у завершённых.',
        'other' => 'Договоры до августа: их расход взят из истории договоров целиком, без разбивки по статьям; монтаж там — по ставке.',
    ];
@endphp
<div class="card pf-why" data-tm-det="{{ $key }}" hidden>
    <div class="pf-head"><b>{{ $isDone ? 'Куда ушли деньги' : 'Куда уходят деньги' }}</b>
        <span class="note">{{ $isDone
            ? 'получено '.$money($cT['paid']).' − потратили '.$money($cT['costs']).' = заработали '.$money($cT['profit'])
            : 'получим '.$money($cT['revenue']).' − потратим '.$money($cT['costs']).' = заработаем '.$money($cT['profit']) }}</span></div>
    @if($cSum > 0)
        <div class="pf-bar" role="img" aria-label="Расход по статьям">
            @foreach($cKinds as $k)
                @if($k['sum'] > 0)<span style="width:{{ round($k['sum'] / $cSum * 100, 2) }}%;background:{{ $k['color'] }}" title="{{ $k['label'] }} — {{ $money($k['sum']) }}"></span>@endif
            @endforeach
        </div>
    @endif
    <div class="tbl-wrap"><table class="t pf-why-t">
        <thead><tr><th>Статья</th><th class="num">Сумма</th><th class="num">Доля расхода</th><th class="num">{{ $isDone ? 'От полученного' : 'От суммы договоров' }}</th><th>Как считали</th></tr></thead>
        <tbody>
        @foreach($cKinds as $k)
            <tr>
                <td class="pf-kind"><span class="dot2" style="background:{{ $k['color'] }}"></span>{{ \Illuminate\Support\Str::ucfirst($k['label']) }}</td>
                <td class="num"><b>{{ $money($k['sum']) }}</b></td>
                <td class="num" data-l="доля расхода">{{ $cShare(max(0, $k['sum']), $cSum) }}</td>
                <td class="num muted" data-l="{{ $isDone ? 'от полученного' : 'от суммы договоров' }}">{{ $cShare($k['sum'], $cBase) }}</td>
                <td class="pf-how">{{ $cHow[$k['key']] ?? '' }}
                    @if($k['key'] === 'departments' && $cDeps->isNotEmpty())
                        <div class="pf-sub">@foreach($cDeps as $dp){{ $dp['title'] }} {{ $money($dp['sum']) }} ({{ $cShare($dp['sum'], $cBase) }})@if(! $loop->last) · @endif @endforeach</div>
                    @endif
                    @if(isset($cFill[$k['key']]))
                        <div class="pf-sub">в том числе досчитано у нас {{ $money($cFill[$k['key']]) }} — строки, у которых в 1С нет ставки монтажникам или цены закупки</div>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr class="tm-total"><td>Итого</td><td class="num"><b>{{ $money($cT['costs']) }}</b></td><td class="num" data-l="доля расхода">100%</td><td class="num muted" data-l="{{ $isDone ? 'от полученного' : 'от суммы договоров' }}">{{ $cShare($cT['costs'], $cBase) }}</td><td></td></tr></tfoot>
    </table></div>
    @if(($cT['incomplete'] ?? 0) > 0)
        <p class="pf-why-n">У {{ $n($cT['incomplete']) }} {{ $plural($cT['incomplete'], 'договора', 'договоров', 'договоров') }} в 1С не хватает цены закупки или ставки — их расход посчитан не полностью, на деле прибыль меньше.
            @if(! $isDone && $cFill)Часть таких строк досчитана у нас — <a class="tm-more" href="{{ route('owner.ceilings', ['rates' => 1] + request()->only(['period', 'from', 'to'])) }}">ставки для строк без цены</a>.@endif</p>
    @endif
    @if($isDone && ($cT['no_costs'] ?? 0) > 0)
        <p class="pf-why-n">{{ $n($cT['no_costs']) }} {{ $plural($cT['no_costs'], 'договор', 'договора', 'договоров') }} без строк заказов в 1С: их сумма и оплата в итогах есть, а расхода и прибыли нет.</p>
    @endif
    @if($isDone)
        <p class="pf-why-n"><a class="tm-more" href="{{ route('owner.ceilings', ['report' => 'profit'] + request()->only(['period', 'from', 'to'])) }}">Расход и прибыль каждого договора — «Подробно» →</a></p>
    @endif
</div>
