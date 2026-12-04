<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use App\Services\Owner\ContractProfit;
use App\Services\Owner\Marketing\Http;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * «Прибыль договоров (потолки)» на сводке владельца — готовые итоги CRM БлагоДар: плитки, маржа словом, куда уходят
 * деньги, замерщики, месяцы — когда период шире месяца; без итогов — слова, а не нули; ответ в кэше 10 минут.
 */
class OwnerContractProfitTest extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'owner.contract_profit.2026-10-01.2026-10-16';

    private const DONE_KEY = 'owner.contract_profit.done.2026-10-01.2026-10-16';

    private function forget(): void
    {
        Cache::forget(self::KEY);
        Cache::forget(self::DONE_KEY);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $acc = Account::create(['name' => 'Потолки (тест прибыли)'])->id;
        $pipeline = DB::table('pipelines')->insertGetId(['account_id' => $acc, 'name' => 'Колл-центр', 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pipeline_stages')->insert(['account_id' => $acc, 'pipeline_id' => $pipeline, 'name' => 'Замер назначен', 'sort' => 40, 'is_final' => 0, 'created_at' => now(), 'updated_at' => now()]);
        config(['owner.ceilings_account_id' => $acc, 'owner.nonclosures' => ['url' => null, 'token' => null]]);
        $this->forget();
    }

    protected function tearDown(): void
    {
        Http::$fake = null;
        $this->forget();
        parent::tearDown();
    }

    private function owner(): User
    {
        $u = User::create([
            'account_id' => User::where('role', 'sneaker_head')->firstOrFail()->account_id, 'name' => 'Владелец (тест)', 'email' => 'owner_profit_'.uniqid(),
            'password' => Hash::make('password'), 'role' => 'sneaker_owner', 'is_active' => true,
        ]);
        $u->forceFill(['all_businesses' => true])->save();

        return $u;
    }

    /** Блоки CRM БлагоДар — фрагмент ?part=blagodar (страница его догружает, если в кэше нет). */
    private function page(User $u)
    {
        return $this->actingAs($u)->get(route('owner.ceilings', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-16', 'part' => 'profit']))->assertOk();
    }

    private function answer(array $over = []): string
    {
        return json_encode(array_replace_recursive([
            'updated' => ['onec' => '2026-10-16T04:45:25.586Z'],
            'stale' => [],
            'period' => ['from' => '2026-10-01', 'to' => '2026-10-16'],
            'totals' => [
                'contracts' => 205, 'incomplete' => 39, 'revenue' => '8406366.00', 'costs' => '4860200.00', 'profit' => '3546166.00', 'margin_pct' => 42.2,
                'costs_by_kind' => ['installers' => '2091065.45', 'materials' => '345248.75', 'canvas' => '454193.10', 'goods' => '252233.76',
                    'departments' => '1361831.55', 'vat' => '139759.92', 'usn' => '199725.14', 'acquiring' => '16142.33'],
                'departments' => [['key' => 'DOCUMENTS', 'title' => 'Отдел документов', 'sum' => '214362.45']],
            ],
            'by_month' => [['month' => '2026-10', 'title' => 'октябрь 2026', 'contracts' => 205, 'incomplete' => 39, 'revenue' => '8406366.00', 'profit' => '3546166.00', 'margin_pct' => 42.2]],
            'by_measurer' => [
                ['measurer' => 'Мокрушин Сергей', 'contracts' => 29, 'incomplete' => 3, 'revenue' => '1644974.00', 'profit' => '682245.72', 'margin_pct' => 41.5],
                ['measurer' => 'Петров Пётр', 'contracts' => 2, 'incomplete' => 0, 'revenue' => '100000.00', 'profit' => '-5000.00', 'margin_pct' => -5.0],
            ],
            'url' => 'https://blagodar.test/reports/contract',
        ], $over));
    }

    public function test_block_from_blagodar_totals(): void
    {
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test/', 'token' => 'secret-token-xyz']]);
        $calls = 0;
        Http::$fake = function (string $method, string $url, array $headers) use (&$calls) {
            $calls++;
            // заключено — как было; завершено — тем же адресом с basis=done
            $this->assertContains($url, ['https://blagodar.test/api/reports/contract-profit/summary?from=2026-10-01&to=2026-10-16',
                'https://blagodar.test/api/reports/contract-profit/summary?from=2026-10-01&to=2026-10-16&basis=done']);
            $this->assertSame('Bearer secret-token-xyz', $headers['Authorization']);

            return [200, $this->answer()];
        };
        $owner = $this->owner();
        $res = $this->page($owner);
        $html = $res->getContent();
        $res->assertSee('Прибыль договоров')->assertSee('Договоров')->assertSee('205')->assertSee('Получим')->assertSee('8 406 366 ₽')
            ->assertSee('Потратим')->assertSee('4 860 200 ₽')->assertSee('Заработаем')->assertSee('3 546 166 ₽')
            ->assertSee('маржа 42,2% · хорошо')
            ->assertSee('у 39 договоров в 1С не хватает цены или ставки — на деле прибыль меньше')
            ->assertSee('Куда уходят деньги')->assertSee('Монтажники')->assertSee('2 091 065 ₽')->assertSee('Отдел документов 214 362 ₽')
            // 04.12.2026: «Потратим» раскрывается прямо в блоке — статьи, доли и как считали
            ->assertSee('data-tm-toggle="pf-costs"', false)->assertSee('data-tm-det="pf-costs"', false)->assertSee('куда и как считали')
            ->assertSee('получим 8 406 366 ₽ − потратим 4 860 200 ₽ = заработаем 3 546 166 ₽')
            ->assertSee('ставка монтажникам на день договора')->assertSee('15 % с (сумма без НДС − расходы договора)')
            ->assertSee('м² строк «Монтаж потолочного покрытия» × ставка «полотно за м²»')
            ->assertSee('Мокрушин Сергей')->assertSee('41,5% · хорошо')->assertSee('-5,0% · убыток')->assertSee('Без цены в 1С')
            ->assertSee('Подробно в CRM БлагоДар')->assertSee('href="https://blagodar.test/reports/contract"', false)
            // выдача basis=done ещё не знает — ответила «заключено»: его под видом «получено» не показываем
            ->assertSee('Заключено за период')->assertSee('Завершено за период — деньги получены')
            ->assertSee('Завершённые договоры и полученные деньги считаются в CRM БлагоДар')->assertDontSee('Получено денег');
        // на самой странице (ответ уже в кэше) — блок сразу и пункт меню
        $this->actingAs($owner)->get(route('owner.ceilings', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-16']))
            ->assertOk()->assertSee('Заработаем')->assertSee('href="#profit"', false);
        $res->assertDontSee('По месяцам');                    // период в пределах месяца
        $this->assertStringNotContainsString('secret-token-xyz', $html);

        // 10 минут ответ — из памяти (оба: заключено и завершено)
        $this->page($owner);
        $this->assertSame(2, $calls);

        // период шире месяца — таблица по месяцам
        $this->forget();
        Http::$fake = fn () => [200, $this->answer(['by_month' => [1 => ['month' => '2026-09', 'title' => 'сентябрь 2026', 'contracts' => 300, 'incomplete' => 0, 'revenue' => '1.00', 'profit' => '1.00', 'margin_pct' => 12.0]],
            'stale' => ['1С не обновлялась больше суток']])];
        $this->page($owner)->assertSee('По месяцам')->assertSee('Сентябрь 2026')->assertSee('12,0% · мало')
            ->assertSee('Данные могут быть устаревшими: 1С не обновлялась больше суток');
    }

    public function test_net_after_overhead(): void
    {
        // 01–16.10 при «сегодня» 26.10: кассиры 16 × 4 700, месячные — 16/31, рекламы в CRM за период нет
        Carbon::setTestNow('2026-10-26 12:00:00');
        DB::table('owner_marketing_daily')->where('day', '>=', '2026-10-01')->where('day', '<', '2026-10-17')->delete();
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 't'], 'owner.overhead' => ['cashiers_per_day' => 4700, 'monthly' => [
            'marketing' => ['Маркетинг', 300000], 'radio' => ['Радио', 68000], 'newspapers' => ['Газеты', 20000], 'dgis' => ['2ГИС', 10000],
        ]]]);
        Http::$fake = fn () => [200, $this->answer()];
        try {
            $this->page($this->owner())->assertSee('Чистыми останется')->assertSee('3 265 547 ₽')
                ->assertSee('общие расходы 280 619 ₽')->assertSee('за 16 дней')
                ->assertSee('Кассиры')->assertSee('4 700 ₽ × 16 дней')->assertSee('75 200 ₽')
                ->assertSee('Маркетинг')->assertSee('154 839 ₽')->assertSee('Радио')->assertSee('35 097 ₽')->assertSee('Газеты')->assertSee('10 323 ₽')
                ->assertSee('2ГИС')->assertSee('5 161 ₽')
                ->assertSee('Реклама')->assertSee('Директ, VK, Авито — из CRM');
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Завершено за период — деньги получены (01.12.2026): выдача ответила на basis=done по-новому — плитки и «чистыми» двумя цифрами */
    public function test_done_contracts_money_received(): void
    {
        Carbon::setTestNow('2026-10-26 12:00:00');
        DB::table('owner_marketing_daily')->where('day', '>=', '2026-10-01')->where('day', '<', '2026-10-17')->delete();
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 't'], 'owner.overhead' => ['cashiers_per_day' => 4700, 'monthly' => [
            'marketing' => ['Маркетинг', 300000], 'radio' => ['Радио', 68000], 'newspapers' => ['Газеты', 20000], 'dgis' => ['2ГИС', 10000],
        ]]]);
        Http::$fake = fn (string $method, string $url) => [200, str_contains($url, 'basis=done') ? $this->answer([
            'period' => ['basis' => 'done'],
            'totals' => ['contracts' => 120, 'incomplete' => 4, 'revenue' => '6100000.00', 'paid' => '5950000.00', 'debt' => '150000.00',
                'costs' => '3500000.00', 'profit' => '2450000.00', 'margin_pct' => 41.2, 'date_unknown' => 7, 'plan_works' => 12],
        ]) : $this->answer()];
        try {
            $res = $this->page($this->owner());
            $res->assertSee('Заключено за период')->assertSee('8 406 366 ₽')
                ->assertSee('Завершено за период — деньги получены')->assertSee('Завершено договоров')->assertSee('120')->assertSee('у 7 день завершения примерный')
                ->assertSee('Получено денег')->assertSee('5 950 000 ₽')->assertSee('сумма договоров 6 100 000 ₽')->assertSee('не видно оплаты в 1С 150 000 ₽')
                ->assertSee('Потратили')->assertSee('3 500 000 ₽')->assertSee('монтаж по ставке, а не по выплатам, — у 12 договоров')
                ->assertSee('Заработали')->assertSee('2 450 000 ₽')->assertSee('маржа 41,2% · хорошо')
                ->assertSee('у 4 договоров в 1С не хватает цены или ставки')
                // чистыми: по заключённым 3 546 166 − 280 619, по полученным 2 450 000 − 280 619
                ->assertSee('Чистыми останется · по заключённым')->assertSee('3 265 547 ₽')
                ->assertSee('Чистыми · по полученным деньгам')->assertSee('2 169 381 ₽')
                ->assertDontSee('считаются в CRM БлагоДар')
                // ссылка на подробную страницу — с тем же периодом
                ->assertSee('Подробно: каждый договор')->assertSee('report=profit', false)
                // «Потратили» раскрывается: по выплатам бригадам, у скольких по ставке, формула от полученного
                ->assertSee('data-tm-toggle="pf-costs-done"', false)->assertSee('Куда ушли деньги')
                ->assertSee('получено 5 950 000 ₽ − потратили 3 500 000 ₽ = заработали 2 450 000 ₽')
                ->assertSee('По выплатам бригадам — приходные «ЗП» в 1С по договору')->assertSee('так посчитано у 12 договоров')
                ->assertSee('От полученного');
        } finally {
            Carbon::setTestNow();
        }
    }

    /** Ответ CRM БлагоДар на basis=done (01.12.2026): итоги, месяцы, замерщики и каждый договор */
    private function doneAnswer(): string
    {
        $item = fn (array $o) => $o + ['base' => 'unf_10', 'label' => 'Закиров новая', 'dateKnown' => true, 'planWorks' => false];

        return $this->answer([
            'period' => ['basis' => 'done'],
            'totals' => ['contracts' => 3, 'incomplete' => 1, 'no_costs' => 1, 'revenue' => '300000.00', 'paid' => '250000.00', 'debt' => '100000.00',
                'costs' => '190000.00', 'profit' => '10000.00', 'margin_pct' => 4.0, 'date_unknown' => 0, 'plan_works' => 1,
                'costs_by_kind' => ['installers' => '50000.00', 'materials' => '0', 'canvas' => '0', 'goods' => '0', 'departments' => '0', 'vat' => '0', 'usn' => '0', 'acquiring' => '0', 'other' => '140000.00']],
            'by_month' => [
                ['month' => '2026-10', 'title' => 'октябрь 2026', 'contracts' => 2, 'incomplete' => 0, 'no_costs' => 0, 'revenue' => '250000.00', 'paid' => '200000.00', 'debt' => '50000.00', 'costs' => '190000.00', 'profit' => '10000.00', 'margin_pct' => 5.0, 'plan_works' => 1],
                ['month' => '2026-09', 'title' => 'сентябрь 2026', 'contracts' => 1, 'incomplete' => 1, 'no_costs' => 1, 'revenue' => '50000.00', 'paid' => '0.00', 'debt' => '50000.00', 'costs' => '0.00', 'profit' => '0.00', 'margin_pct' => null, 'plan_works' => 0],
            ],
            'by_measurer' => [
                0 => ['measurer' => 'Зорин Саша', 'contracts' => 2, 'incomplete' => 0, 'revenue' => '250000.00', 'paid' => '200000.00', 'debt' => '50000.00', 'profit' => '10000.00', 'margin_pct' => 5.0, 'plan_works' => 1],
                1 => ['measurer' => 'Замерщик не определён', 'contracts' => 1, 'incomplete' => 1, 'revenue' => '50000.00', 'paid' => '0.00', 'debt' => '50000.00', 'profit' => '0.00', 'margin_pct' => null, 'plan_works' => 0],
            ],
            'items' => [
                $item(['base' => 'unf_18', 'label' => 'Закирова УНФ', 'number' => '302', 'contractDate' => '2026-05-26', 'doneAt' => '2026-10-12', 'revenue' => '200000.00', 'paid' => '150000.00',
                    'costs' => '160000.00', 'profit' => '-10000.00', 'margin_pct' => -6.7, 'measurer' => 'Зорин Саша', 'planWorks' => true, 'url' => 'https://blagodar.test/onec-contracts?q=302']),
                $item(['number' => '308', 'contractDate' => '2026-09-01', 'doneAt' => '2026-09-20', 'revenue' => '50000.00', 'paid' => '0.00',
                    'costs' => null, 'profit' => null, 'margin_pct' => null, 'measurer' => null, 'url' => 'javascript:alert(1)']),
                $item(['number' => '2867', 'contractDate' => '2026-10-01', 'doneAt' => '2026-10-15', 'revenue' => '50000.00', 'paid' => '50000.00',
                    'costs' => '30000.00', 'profit' => '20000.00', 'margin_pct' => 40.0, 'measurer' => 'Зорин Саша', 'url' => 'https://blagodar.test/onec-contracts?q=2867']),
            ],
        ]);
    }

    /** «Подробно: каждый договор» (?report=profit) — завершённые за период: итоги, сравнение с заключёнными, месяцы, замерщики, базы, договоры с фильтрами */
    public function test_profit_report_page(): void
    {
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 'secret-token-xyz']]);
        Http::$fake = fn (string $method, string $url) => [200, str_contains($url, 'basis=done') ? $this->doneAnswer() : $this->answer()];
        $owner = $this->owner();
        $url = route('owner.ceilings', ['report' => 'profit', 'period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-16']);
        $res = $this->actingAs($owner)->get($url)->assertOk();
        $html = $res->getContent();
        $res->assertSee('Прибыль: деньги получены')->assertSee('Завершено договоров')->assertSee('Получено денег')->assertSee('250 000 ₽')
            ->assertSee('из суммы договоров 300 000 ₽ · 83%')
            ->assertSee('Не видно оплаты в 1С')->assertSee('100 000 ₽')->assertSee('у 2 договоров, из них у 1 — ни одной оплаты')
            ->assertSee('у 1 договора в 1С нет строк заказов — в «заработали» не вошли')
            // для сравнения — заключённые за тот же период
            ->assertSee('Заключено за период')->assertSee('205')->assertSee('Заработаем по заключённым')->assertSee('3 546 166 ₽')
            ->assertSee('По месяцам')->assertSee('Октябрь 2026')->assertSee('Сентябрь 2026')->assertSee('id="pd-bars"', false)
            ->assertSee('Зорин Саша')->assertSee('не определён')
            ->assertSee('Куда ушли деньги')->assertSee('договоры до августа, без разбивки')
            ->assertSee('Закирова УНФ')->assertSee('href="https://blagodar.test/onec-contracts?q=302"', false)
            ->assertSee('data-flags="debt loss plan"', false)->assertSee('нет строк')
            ->assertSee('Не видно оплаты · 2')->assertSee('В минус · 1')->assertSee('Монтаж по ставке · 1');
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('secret-token-xyz', $html);
        $this->assertFalse(mb_stripos($html, 'заявк'));
        // свежие первыми: 15.10 → 12.10 → 20.09
        $this->assertTrue(strpos($html, '№ 2867') < strpos($html, '№ 302') && strpos($html, '№ 302') < strpos($html, '№ 308'));

        // выдача basis=done ещё не умеет — слова, а не «заключено» под видом «получено»
        $this->forget();
        Http::$fake = fn () => [200, $this->answer()];
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('считаются в CRM БлагоДар')->assertDontSee('id="pd-list"', false);

        // не владельцу всех бизнесов — нет
        $this->actingAs(User::where('role', 'sneaker_head')->firstOrFail())->get($url)->assertForbidden();
    }

    public function test_no_totals_means_words_not_zeros(): void
    {
        $owner = $this->owner();
        config(['owner.contract_profit' => ['url' => null, 'token' => null]]);
        $this->page($owner)->assertSee('Итоги по прибыли договоров строятся в CRM БлагоДар')->assertDontSee('Заработаем');

        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 't']]);
        foreach ([401 => 'нужен новый ключ', 403 => 'их выдача сейчас выключена', 500 => 'сейчас они не пришли'] as $status => $text) {
            $this->forget();
            Http::$fake = fn () => [$status, '{"message":"no"}'];
            $this->page($owner)->assertSee('Итоги по прибыли договоров строятся в CRM БлагоДар')->assertSee($text)->assertDontSee('Заработаем');
        }
        $this->forget();
        Http::$fake = fn () => throw new \RuntimeException('Сеть: timeout');
        $this->page($owner)->assertSee('сейчас она не ответила')->assertDontSee('Заработаем');
    }

    public function test_page_does_not_wait_for_blagodar(): void
    {
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 't']]);
        $calls = 0;
        Http::$fake = function () use (&$calls) {
            $calls++;

            return [200, $this->answer()];
        };
        $owner = $this->owner();
        $url = route('owner.ceilings', ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-16']);
        // в кэше нет — страница без запроса в БлагоДар, с заглушкой, которая догрузит блоки
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('class="bd-lazy"', false)->assertSee('part=profit', false)->assertDontSee('part=nonclosures', false)   // незаключённые не настроены — их слова сразу, без догрузки
            ->assertSee('Загружаю итоги из CRM БлагоДар')->assertDontSee('Заработаем');
        $this->assertSame(0, $calls);
        // фрагмент сходил в БлагоДар; дальше страница рисует блоки сразу, из кэша
        $this->page($owner)->assertSee('Заработаем')->assertDontSee('<html', false);
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('Заработаем')->assertDontSee('class="bd-lazy"', false);
        $this->assertSame(2, $calls);   // заключено + завершено
    }

    public function test_measurers_sorted_by_contracts(): void
    {
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 't']]);
        Http::$fake = fn () => [200, $this->answer(['by_measurer' => [0 => ['measurer' => 'Мало договоров', 'contracts' => 3], 1 => ['measurer' => 'Много договоров', 'contracts' => 40]]])];
        $p = ContractProfit::forPeriod(\Carbon\Carbon::parse('2026-10-01'), \Carbon\Carbon::parse('2026-10-17'));
        $this->assertSame(['Много договоров', 'Мало договоров'], array_column($p['data']['by_measurer'], 'measurer'));
    }

    public function test_margin_in_words(): void
    {
        $w = fn ($m) => ContractProfit::verdict($m)[0];
        $this->assertSame(['хорошо', 'хорошо', 'средне', 'средне', 'мало', 'мало', 'убыток', ''], [$w(42.2), $w(30.0), $w(29.9), $w(15.0), $w(14.9), $w(0.0), $w(-0.1), $w(null)]);
    }

    /** Выгрузка строк без цены (scripts/blagodar/cp_uncosted.js): два договора октября и один сентября — вне периода. */
    private function uncosted(): void
    {
        $file = storage_path('framework/testing/cp_uncosted_'.uniqid().'.json');
        @mkdir(dirname($file), 0775, true);
        file_put_contents($file, json_encode(['generated_at' => now()->toIso8601String(), 'shares' => ['work' => 0.2, 'goods' => 0.4, 'since' => '2026-06-01'], 'contracts' => [
            // УСН 15% «доходы минус расходы»: расход +1 000 → налог −150
            ['date' => '2026-10-05', 'measurer' => 'Мокрушин Сергей', 'revenue' => '100000.00', 'income' => '100000.00', 'before_tax' => '50000.00', 'usn' => '7500.00',
                'usn_pct' => 15, 'min_pct' => 1, 'other_missing' => false, 'lines' => [
                    ['kind' => 'work', 'name' => 'Доставка', 'unit' => 'шт', 'qty' => 2, 'sum' => '1000.00'],
                    ['kind' => 'goods', 'name' => 'Карниз ПВХ', 'unit' => 'шт', 'qty' => 1, 'sum' => '2000.00'],
                ]],
            // без налога; не хватает ещё и ставки отдела — неполным остаётся
            ['date' => '2026-10-10', 'measurer' => null, 'revenue' => '50000.00', 'income' => '50000.00', 'before_tax' => '20000.00', 'usn' => '0.00',
                'usn_pct' => 0, 'min_pct' => 0, 'other_missing' => true, 'lines' => [['kind' => 'work', 'name' => 'Доставка', 'unit' => 'шт', 'qty' => 1, 'sum' => '500.00']]],
            ['date' => '2026-09-20', 'measurer' => 'Мокрушин Сергей', 'revenue' => '10000.00', 'income' => '10000.00', 'before_tax' => '1000.00', 'usn' => '1350.00',
                'usn_pct' => 15, 'min_pct' => 1, 'other_missing' => false, 'lines' => [['kind' => 'work', 'name' => 'Демонтаж сложный', 'unit' => 'м2', 'qty' => 10, 'sum' => '3000.00']]],
        ]], JSON_UNESCAPED_UNICODE));
        config(['owner.contract_profit' => ['url' => 'https://blagodar.test', 'token' => 't', 'uncosted_file' => $file]]);
        $this->beforeApplicationDestroyed(fn () => @unlink($file));
        Http::$fake = fn () => [200, $this->answer()];
    }

    public function test_uncosted_lines_filled_by_average_share_with_usn(): void
    {
        $this->uncosted();
        $p = \App\Services\Owner\ContractProfitFill::apply(ContractProfit::forPeriod(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-17')), Carbon::parse('2026-10-01'), Carbon::parse('2026-10-17'));
        $d = $p['data'];
        // 1-й: работы 1 000 × 20% + товар 2 000 × 40% = 1 000, УСН −150 → −850; 2-й: 500 × 20% = 100
        $this->assertEqualsWithDelta(3546166 - 950, $d['totals']['profit'], 0.001);
        $this->assertEqualsWithDelta(4860200 + 950, $d['totals']['costs'], 0.001);
        $this->assertSame(42.2, $d['totals']['margin']);
        $this->assertSame(38, $d['totals']['incomplete']);                 // досчитан целиком только первый
        $this->assertEquals(['contracts' => 2, 'closed' => 1, 'share_lines' => 3, 'rate_lines' => 0], array_intersect_key($d['fill'], array_flip(['contracts', 'closed', 'share_lines', 'rate_lines'])));
        $this->assertEqualsWithDelta(1100, $d['fill']['share_sum'], 0.001);
        $this->assertEqualsWithDelta(-150, $d['fill']['usn'], 0.001);
        $this->assertSame(3546166.0, $d['fill']['blagodar_profit']);
        $m = collect($d['by_measurer'])->firstWhere('measurer', 'Мокрушин Сергей');
        $this->assertEqualsWithDelta(682245.72 - 850, $m['profit'], 0.001);
        $this->assertSame(2, $m['incomplete']);
        $this->assertSame(38, $d['by_month'][0]['incomplete']);
        $kinds = array_column($d['kinds'], 'sum', 'key');
        $this->assertEqualsWithDelta(2091065.45 + 300, $kinds['installers'], 0.001);
        $this->assertEqualsWithDelta(252233.76 + 800, $kinds['goods'], 0.001);
        $this->assertEqualsWithDelta(199725.14 - 150, $kinds['usn'], 0.001);

        // минимальный налог: расход больше, а УСН не меньше 1% дохода
        $this->assertSame(0.0, \App\Services\Owner\ContractProfitFill::usnDelta(['income' => 10000, 'before_tax' => 9950, 'usn' => 100, 'usn_pct' => 15, 'min_pct' => 1], 100));

        // на сводке: прибыль с досчётом и что досчитано
        $this->page($this->owner())->assertSee('3 545 216 ₽')->assertSee('Досчитано у нас: −950 ₽ к прибыли по 2 договорам')
            ->assertSee('в CRM БлагоДар прибыль 3 546 166 ₽')->assertSee('по средней доле (работы 20,0% цены, товары 40,0%) — 3 строки на 1 100 ₽')
            ->assertSee('у 38 договоров в 1С не хватает цены или ставки')->assertSee('Ставки для строк без цены');
    }

    public function test_owner_sets_rates_and_profit_uses_them(): void
    {
        $this->uncosted();
        $owner = $this->owner();
        $q = ['period' => 'custom', 'from' => '2026-10-01', 'to' => '2026-10-16'];
        $this->actingAs($owner)->get(route('owner.ceilings', ['rates' => 1] + $q))->assertOk()
            ->assertSee('Строки без цены')->assertSee('Доставка')->assertSee('Карниз ПВХ')->assertSee('Демонтаж сложный')
            ->assertSee('работы — 20,0% цены, товары — 40,0%')->assertSee('2 / 2')->assertSee('0 / 1');

        // ставка за штуку, % от суммы; больше 100% и мусор — не сохраняются
        $items = [['kind' => 'work', 'name' => 'Доставка', 'unit' => 'шт', 'mode' => 'unit', 'value' => '300'],
            ['kind' => 'goods', 'name' => 'Карниз ПВХ', 'unit' => 'шт', 'mode' => 'share', 'value' => '55,5'],
            ['kind' => 'work', 'name' => 'Демонтаж сложный', 'unit' => 'м2', 'mode' => 'share', 'value' => '150'],
            ['kind' => 'work', 'name' => 'Что-то', 'unit' => 'шт', 'mode' => 'unit', 'value' => 'abc']];
        $this->actingAs($owner)->post(route('owner.ceilings.rates'), ['items' => json_encode($items)] + $q)
            ->assertRedirect(route('owner.ceilings', ['rates' => 1] + $q))->assertSessionHas('status', 'Ставки сохранены: 2. Прибыль договоров пересчитана.');
        $this->assertSame(2, DB::table('owner_cost_rates')->count());

        // 1-й: 2 × 300 + 2 000 × 55,5% = 1 710, УСН −256,5 → −1 453,5; 2-й: 1 × 300
        $p = \App\Services\Owner\ContractProfitFill::apply(ContractProfit::forPeriod(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-17')), Carbon::parse('2026-10-01'), Carbon::parse('2026-10-17'));
        $this->assertEqualsWithDelta(3546166 - 1753.5, $p['data']['totals']['profit'], 0.001);
        $this->assertSame(3, $p['data']['fill']['rate_lines']);
        $this->actingAs($owner)->get(route('owner.ceilings', ['rates' => 1] + $q))->assertSee('value="300"', false)->assertSee('value="55,5"', false);

        // пустое значение убирает ставку; чужим — нельзя
        $this->actingAs($owner)->post(route('owner.ceilings.rates'), ['items' => json_encode([['kind' => 'work', 'name' => 'Доставка', 'unit' => 'шт', 'mode' => 'unit', 'value' => '']])] + $q);
        $this->assertSame(1, DB::table('owner_cost_rates')->count());
        $head = User::where('role', 'sneaker_head')->firstOrFail();
        $this->actingAs($head)->post(route('owner.ceilings.rates'), ['items' => json_encode($items)])->assertForbidden();
        $this->actingAs($head)->get(route('owner.ceilings', ['rates' => 1]))->assertForbidden();
    }
}
