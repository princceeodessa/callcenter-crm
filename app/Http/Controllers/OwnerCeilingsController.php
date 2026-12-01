<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\OwnerPeriod;
use App\Services\Owner\CeilingsKpi;
use App\Services\Owner\ContractProfit;
use App\Services\Owner\ContractProfitFill;
use App\Services\Owner\ContractTerminations;
use App\Services\Owner\HeadWork;
use App\Services\Owner\Marketing\MarketingStats;
use App\Services\Owner\NonClosureSummary;
use App\Services\Owner\Overhead;
use App\Support\Export\ContactsExport;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Сводка владельца — вкладка «Потолки». Только для владельца всех бизнесов (users.all_businesses):
 * остальные пользователи пространства не объединяют.
 */
class OwnerCeilingsController extends Controller
{
    use OwnerPeriod;

    public function index(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'sneaker_owner' && $user->all_businesses, 403);

        [$period, $from, $to] = $this->period($request);
        if ($request->query('export') === 'contacts') {
            return ContactsExport::download((int) config('owner.ceilings_account_id'), $from, $to);
        }
        // ставки руководства для строк без цены в 1С — по ним прибыль договоров досчитывается у нас
        if ($request->boolean('rates')) {
            return view('owner.cost_rates', [
                'positions' => ContractProfitFill::positions($from, $to),
                'period' => $period,
                'periodQuery' => $request->only(['period', 'from', 'to']),
                'periodLabel' => $from->format('d.m.Y').' — '.$to->copy()->subDay()->format('d.m.Y'),
            ]);
        }
        // расторжения договоров за весь год подробно: месяцы, замерщики по месяцам, причины, базы, все договоры с фильтрами
        if ($request->query('report') === 'terminations') {
            return view('owner.terminations', [
                'year' => ContractTerminations::year(),
                'back' => route('owner.ceilings', $request->only(['period', 'from', 'to'])),
            ]);
        }
        // прибыль подробно за выбранный период: завершённые договоры (деньги получены) по месяцам, замерщикам, базам и каждый договор
        if ($request->query('report') === 'profit') {
            return view('owner.profit', [
                'done' => ContractProfit::forPeriod($from, $to, 'done'),
                'signed' => ContractProfitFill::apply(ContractProfit::forPeriod($from, $to), $from, $to),
                'overhead' => self::overhead($from, $to),
                'period' => $period,
                'periods' => self::PERIODS,
                'fromValue' => $from->format('Y-m-d'),
                'toValue' => $to->copy()->subDay()->format('Y-m-d'),
                'back' => route('owner.ceilings', $request->only(['period', 'from', 'to'])),
            ]);
        }
        // блоки CRM БлагоДар по одному (страница догружает их параллельно); blagodar — оба, для уже открытых страниц
        switch ($request->query('part')) {
            case 'profit':
                return view('owner._contract_profit', ['profit' => ContractProfitFill::apply(ContractProfit::forPeriod($from, $to), $from, $to),
                    'done' => ContractProfit::forPeriod($from, $to, 'done'), 'overhead' => self::overhead($from, $to)]);
            case 'nonclosures':
                return view('owner._nonclosures', ['nonclosures' => NonClosureSummary::forPeriod($from, $to)]);
            case 'terminations':
                $terminations = ContractTerminations::forPeriod($from, $to);

                return view('owner._terminations', ['terminations' => $terminations, 'terminationMonths' => $terminations['state'] === 'ok' ? ContractTerminations::months() : null,
                    'fromValue' => $from->format('Y-m-d'), 'toValue' => $to->copy()->subDay()->format('Y-m-d')]);
            case 'headwork':
                return view('owner._head_work', ['headwork' => HeadWork::forPeriod($from, $to)]);
            case 'blagodar':
                return view('owner._blagodar_blocks', ['profit' => ContractProfitFill::apply(ContractProfit::forPeriod($from, $to), $from, $to),
                    'done' => ContractProfit::forPeriod($from, $to, 'done'), 'nonclosures' => NonClosureSummary::forPeriod($from, $to), 'overhead' => self::overhead($from, $to)]);
        }
        // CRM БлагоДар отвечает по 3–5 с: нет ответа в кэше — страница открывается без него, блоки догружаются следом
        $profit = ContractProfitFill::apply(ContractProfit::cached($from, $to), $from, $to);
        // завершённые договоры (деньги получены) — тем же блоком: нет в кэше — блок догрузится целиком
        $done = ContractProfit::cached($from, $to, 'done');
        if ($done === null) {
            $profit = null;
        }
        $nonclosures = NonClosureSummary::cached($from, $to);
        $headwork = HeadWork::cached($from, $to);
        $terminations = ContractTerminations::cached($from, $to);
        // помесячная таблица — только целиком из кэша; чего-то нет — блок догрузится вместе с ней
        $terminationMonths = ($terminations['state'] ?? null) === 'ok' ? ContractTerminations::months(false) : null;
        if ($terminationMonths === null && ($terminations['state'] ?? null) === 'ok') {
            $terminations = null;
        }
        $kpi = (new CeilingsKpi((int) config('owner.ceilings_account_id')))->compute($from, $to);
        $ads = MarketingStats::forPeriod($from, $to);

        return view('owner.ceilings', [
            'kpi' => $kpi,
            'ads' => $ads,
            // общие расходы (кассиры, маркетинг, радио, газеты, реклама) — «Чистыми» под прибылью договоров
            'overhead' => Overhead::forPeriod($from, $to, (float) ($ads['spend_total'] ?? 0)),
            // число замеров — по таблице замеров (решение владельца 09.10.2026)
            'measures' => MarketingStats::measurements($from, $to),
            'nonclosures' => $nonclosures,
            // работа главного по замерщикам — готовые итоги CRM БлагоДар (под незаключёнными)
            'headwork' => $headwork,
            // прибыль договоров — готовые итоги CRM БлагоДар (страница и так только владельца всех бизнесов)
            'profit' => $profit,
            'done' => $done,
            // расторжения договоров — из 1С через CRM БлагоДар (под прибылью договоров)
            'terminations' => $terminations,
            'terminationMonths' => $terminationMonths,
            'period' => $period,
            'periods' => self::PERIODS,
            'fromValue' => $from->format('Y-m-d'),
            'toValue' => $to->copy()->subDay()->format('Y-m-d'),
            // весь календарный месяц («Отчёт по месяцам») — «отчёт за сентябрь 2026»
            'monthReport' => $from->day === 1 && $to->equalTo($from->copy()->addMonthNoOverflow()) ? $from->translatedFormat('F Y') : null,
        ]);
    }

    /** Ставки со страницы «Ставки для договоров без цены»: items — JSON [{kind, name, unit, mode, value}], пустое — убрать */
    public function saveRates(Request $request)
    {
        $user = $request->user();
        abort_unless($user && $user->role === 'sneaker_owner' && $user->all_businesses, 403);
        $items = json_decode((string) $request->input('items', '[]'), true);
        $changed = ContractProfitFill::save(is_array($items) ? array_slice($items, 0, 2000) : [], (int) $user->id);

        return redirect()->route('owner.ceilings', ['rates' => 1] + $request->only(['period', 'from', 'to']))
            ->with('status', $changed > 0 ? 'Ставки сохранены: '.$changed.'. Прибыль договоров пересчитана.' : 'Изменений нет.');
    }

    /** Общие расходы периода для блока прибыли, который страница догружает отдельно */
    private static function overhead(Carbon $from, Carbon $to): array
    {
        return Overhead::forPeriod($from, $to, (float) (MarketingStats::forPeriod($from, $to)['spend_total'] ?? 0));
    }
}
