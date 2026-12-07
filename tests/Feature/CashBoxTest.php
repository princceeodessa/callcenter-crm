<?php

namespace Tests\Feature;

use App\Models\CashHandover;
use App\Models\ShopExpense;
use App\Models\User;
use App\Models\WarehouseItem;
use App\Support\Sales\CashBox;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * «Касса» кроссовок (07.12.2026): деньги с последней передачи — все продажи минус траты из кассы; себестоимость и прибыль —
 * руководителю и владельцу; «Передал деньги» обнуляет кассу, разница остаётся в кассе; отменить можно последнюю передачу.
 */
class CashBoxTest extends TestCase
{
    use DatabaseTransactions;

    private User $head;
    private User $op;
    private int $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->head = User::where('role', 'sneaker_head')->firstOrFail();
        $this->acc = (int) $this->head->account_id;
        $this->op = User::where('role', 'sneaker_operator')->where('account_id', $this->acc)->firstOrFail();
        // касса этого теста начинается с «прошлой передачи» в 10:00 — чужие продажи базы в неё не попадают
        CashHandover::withoutGlobalScopes()->create(['account_id' => $this->acc, 'from_at' => '2026-12-08 09:00:00', 'handed_at' => '2026-12-08 10:00:00',
            'carry' => 0, 'expected' => 0, 'amount' => 0, 'user_id' => $this->head->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(float $cost): WarehouseItem
    {
        return WarehouseItem::create(['account_id' => $this->acc, 'brand' => 'CASHTEST', 'model' => 'Model '.uniqid(), 'size' => '42', 'quantity' => 3, 'avg_cost' => $cost, 'sale_price' => 12000]);
    }

    private function sell(WarehouseItem $i, float $price, string $payment, string $at): void
    {
        Carbon::setTestNow($at);
        $this->actingAs($this->op)->post(route('sale.quick.store'), ['warehouse_item_id' => $i->id, 'qty' => 1, 'price' => $price, 'payment' => $payment])->assertRedirect();
    }

    public function test_cash_counts_all_sales_minus_cash_expenses_and_resets_on_handover(): void
    {
        $a = $this->item(6000);
        $b = $this->item(3000);
        $this->sell($a, 10000, 'cash', '2026-12-08 10:05:00');
        $this->sell($b, 5000, 'transfer', '2026-12-08 11:00:00');
        Carbon::setTestNow('2026-12-08 12:00:00');
        $this->actingAs($this->op)->post(route('expenses.store'), ['amount' => '1500', 'description' => 'Пакеты', 'category' => 'packaging', 'paid_from' => 'cash', 'spent_on' => '2026-12-08']);
        $this->actingAs($this->op)->post(route('expenses.store'), ['amount' => '700', 'description' => 'Такси картой', 'category' => 'transport', 'paid_from' => 'card', 'spent_on' => '2026-12-08']);

        Carbon::setTestNow('2026-12-08 18:00:00');
        $s = CashBox::current($this->acc);
        $this->assertSame([2, 15000.0, 9000.0, 6000.0, 1500.0, 13500.0], [$s['totals']['count'], $s['totals']['revenue'], $s['totals']['cost'],
            $s['totals']['profit'], $s['totals']['expenses'], $s['totals']['to_hand']]);
        $this->assertSame(['cash' => 10000.0, 'transfer' => 5000.0], $s['by_method']);

        // руководитель видит себестоимость и прибыль, продавец — нет
        $page = $this->actingAs($this->head)->get(route('cash.index'))->assertOk()->getContent();
        $this->assertStringContainsString('13 500 ₽', $page);
        $this->assertStringContainsString('в том числе себестоимость 9 000 ₽ и прибыль 6 000 ₽', $page);
        $this->assertStringContainsString('Пакеты', $page);
        $this->assertStringNotContainsString('Такси картой', $page, 'трата картой — не из кассы');
        $opPage = $this->actingAs($this->op)->get(route('cash.index'))->assertOk()->getContent();
        $this->assertStringContainsString('13 500 ₽', $opPage);
        $this->assertStringNotContainsString('Себестоимость', $opPage);
        $this->assertStringNotContainsString('прибыль 6 000', $opPage);

        // передали 13 000 из 13 500: касса обнулилась, 500 остались и войдут в следующую
        $this->actingAs($this->op)->post(route('cash.handover'), ['amount' => '13000', 'received_by' => 'Рустаму', 'from' => '2026-12-08 10:00:00'])
            ->assertRedirect(route('cash.index'));
        $h = CashHandover::withoutGlobalScopes()->where('account_id', $this->acc)->latest('id')->firstOrFail();
        $this->assertSame([13500.0, 13000.0, 2, 6000.0, 'Рустаму'], [(float) $h->expected, (float) $h->amount, (int) $h->sales_count, (float) $h->profit, $h->received_by]);
        $next = CashBox::current($this->acc);
        $this->assertSame([0, 500.0, 500.0], [$next['totals']['count'], $next['carry'], $next['totals']['to_hand']]);

        // вторая передача по той же (старой) странице — не проходит
        $this->actingAs($this->op)->post(route('cash.handover'), ['amount' => '13000', 'from' => '2026-12-08 10:00:00'])->assertSessionHasErrors('amount');
        $this->assertSame(1, CashHandover::withoutGlobalScopes()->where('account_id', $this->acc)->where('amount', 13000)->count());

        // что вошло в передачу — те же две продажи
        $detail = $this->actingAs($this->head)->get(route('cash.index', ['h' => $h->id]))->assertOk()->getContent();
        $this->assertStringContainsString('что в неё вошло', $detail);
        $this->assertStringContainsString($a->fresh()->display_name, $detail);
    }

    public function test_certificate_part_and_returns_are_not_cash(): void
    {
        $a = $this->item(5000);
        Carbon::setTestNow('2026-12-08 10:30:00');
        // пара за 12 000: сертификат 10 000 (деньги за него получены раньше) + доплата 2 000 наличными
        $pipe = \App\Models\Pipeline::withoutGlobalScopes()->where('account_id', $this->acc)->orderByDesc('is_default')->firstOrFail();
        $stage = \App\Models\PipelineStage::withoutGlobalScopes()->where('pipeline_id', $pipe->id)->where('is_final', 1)->orderBy('sort')->firstOrFail();
        $deal = \App\Models\Deal::create(['account_id' => $this->acc, 'pipeline_id' => $pipe->id, 'stage_id' => $stage->id,
            'title' => 'Продажа: cert', 'amount' => 12000, 'currency' => 'RUB', 'warehouse_item_id' => $a->id, 'sold_quantity' => 1,
            'payment_method' => 'certificate', 'cert_value' => 10000, 'pay_extra_method' => 'cash', 'closed_result' => 'won', 'closed_at' => now()]);
        $deal->forceFill(['stock_deducted_at' => now(), 'sold_unit_cost' => 5000])->save();

        Carbon::setTestNow('2026-12-08 18:00:00');
        $t = CashBox::current($this->acc)['totals'];
        $this->assertSame([12000.0, 10000.0, 2000.0, 7000.0], [$t['revenue'], $t['cert'], $t['to_hand'], $t['profit']]);
    }

    public function test_only_head_or_owner_cancels_the_last_handover(): void
    {
        $last = CashBox::last($this->acc);
        $this->actingAs($this->op)->delete(route('cash.handover.destroy', $last))->assertForbidden();
        $this->actingAs($this->head)->delete(route('cash.handover.destroy', $last))->assertRedirect(route('cash.index'));
        $this->assertNull(CashHandover::withoutGlobalScopes()->find($last->id));
    }

    public function test_menu_and_access(): void
    {
        $this->actingAs($this->op)->get(route('sale.quick'))->assertOk()->assertSee(route('cash.index'), false);
        $ceilings = User::where('account_id', '!=', $this->acc)->whereNotIn('role', ['sneaker_owner', 'sneaker_head', 'sneaker_operator', 'smm'])->firstOrFail();
        $this->actingAs($ceilings)->get(route('cash.index'))->assertForbidden();
    }
}
