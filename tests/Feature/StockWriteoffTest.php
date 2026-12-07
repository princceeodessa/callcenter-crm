<?php

namespace Tests\Feature;

use App\Models\CashHandover;
use App\Models\Deal;
use App\Models\Purchase;
use App\Models\PurchaseStage;
use App\Models\StockMovement;
use App\Models\StockWriteoff;
use App\Models\User;
use App\Models\WarehouseItem;
use App\Services\Warehouse\WarehouseService;
use App\Support\Sales\CashBox;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * «Списать без продажи» (07.12.2026): возврат поставщику, взял Рустам, подарок — пара уходит со склада, но не в продажи,
 * кассу и прибыль; белая пара уменьшает белый остаток; отменяют руководитель и владелец — пара возвращается на склад.
 */
class StockWriteoffTest extends TestCase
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
        CashHandover::withoutGlobalScopes()->create(['account_id' => $this->acc, 'from_at' => '2026-12-08 09:00:00', 'handed_at' => '2026-12-08 10:00:00',
            'carry' => 0, 'expected' => 0, 'amount' => 0, 'user_id' => $this->head->id]);
        Carbon::setTestNow('2026-12-08 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function item(int $qty, int $white = 0): WarehouseItem
    {
        $item = WarehouseItem::create(['account_id' => $this->acc, 'brand' => 'WOTEST', 'model' => 'Model '.uniqid(), 'size' => '42',
            'quantity' => $qty, 'avg_cost' => 7000, 'sale_price' => 12990]);
        if ($white > 0) {
            $stage = PurchaseStage::where('account_id', $this->acc)->where('is_stock_in', true)->firstOrFail();
            Purchase::create(['account_id' => $this->acc, 'purchase_stage_id' => $stage->id, 'title' => $item->display_name, 'brand' => $item->brand,
                'model' => $item->model, 'size' => '42', 'quantity' => $white, 'article' => 'WO-'.$item->id, 'is_white' => true,
                'stocked_at' => now()->subDays(5), 'stocked_quantity' => $white, 'warehouse_item_id' => $item->id]);
        }

        return $item;
    }

    public function test_writeoff_leaves_stock_but_not_sales_or_cash(): void
    {
        $item = $this->item(3);
        $deals = Deal::withoutGlobalScopes()->where('account_id', $this->acc)->count();
        $cash = CashBox::current($this->acc)['totals'];

        $this->actingAs($this->op)->post(route('writeoffs.store'), ['warehouse_item_id' => $item->id, 'qty' => 2, 'reason' => 'owner', 'note' => 'на подарок'])
            ->assertRedirect();
        $w = StockWriteoff::withoutGlobalScopes()->where('warehouse_item_id', $item->id)->firstOrFail();
        $this->assertSame([2, 'owner', 'Взял Рустам', 7000.0, 14000.0, 0], [(int) $w->quantity, $w->reason, $w->reason_label, (float) $w->unit_cost, $w->cost, (int) $w->white_qty]);
        $this->assertSame(1, (int) $item->fresh()->quantity);
        $this->assertSame(-2, (int) StockMovement::where('source_type', 'writeoff')->where('source_id', $w->id)->where('type', 'writeoff')->value('quantity'));
        $this->assertSame($deals, Deal::withoutGlobalScopes()->where('account_id', $this->acc)->count(), 'списание — не сделка');

        // касса: сумма та же, списание — отдельным блоком для сведения
        Carbon::setTestNow('2026-12-08 12:05:00');
        $now = CashBox::current($this->acc);
        $this->assertSame([$cash['count'], $cash['to_hand']], [$now['totals']['count'], $now['totals']['to_hand']]);
        $this->assertCount(1, $now['writeoffs']);

        // продавцу — без закупки, руководителю — с закупкой
        $opPage = $this->actingAs($this->op)->get(route('writeoffs.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Взял Рустам', $opPage);
        $this->assertStringContainsString('на подарок', $opPage);
        $this->assertStringNotContainsString('14 000 ₽', $opPage);
        $this->assertStringContainsString('14 000 ₽', $this->actingAs($this->head)->get(route('writeoffs.index'))->assertOk()->getContent());
        $this->assertStringContainsString('Списано без продажи', $this->actingAs($this->op)->get(route('sale.quick', ['written' => $w->id]))->assertOk()->getContent());
    }

    public function test_white_pair_writeoff_lowers_white_stock(): void
    {
        $item = $this->item(2, 2);   // обе белые
        $this->actingAs($this->op)->post(route('writeoffs.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'reason' => 'supplier_return', 'note' => 'Пойзон, брак'])
            ->assertRedirect();
        $this->assertSame(1, (int) StockWriteoff::withoutGlobalScopes()->where('warehouse_item_id', $item->id)->value('white_qty'));
        $this->assertSame(['white' => 1, 'other' => 0], app(WarehouseService::class)->whiteSplit($item->fresh()));
    }

    public function test_validation_and_cancel_rights(): void
    {
        $item = $this->item(1);
        $this->actingAs($this->op)->post(route('writeoffs.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'reason' => 'other'])->assertSessionHasErrors('note');
        $this->actingAs($this->op)->post(route('writeoffs.store'), ['warehouse_item_id' => $item->id, 'qty' => 2, 'reason' => 'gift'])->assertSessionHasErrors('qty');
        $this->assertSame(0, StockWriteoff::withoutGlobalScopes()->where('warehouse_item_id', $item->id)->count());

        $this->actingAs($this->op)->post(route('writeoffs.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'reason' => 'gift']);
        $w = StockWriteoff::withoutGlobalScopes()->where('warehouse_item_id', $item->id)->firstOrFail();
        $this->assertSame(0, (int) $item->fresh()->quantity);

        $this->actingAs($this->op)->delete(route('writeoffs.destroy', $w))->assertForbidden();
        $this->actingAs($this->head)->delete(route('writeoffs.destroy', $w))->assertRedirect();
        $this->assertNotNull($w->fresh()->cancelled_at);
        $this->assertSame(1, (int) $item->fresh()->quantity, 'отмена вернула пару на склад');
        $this->actingAs($this->head)->delete(route('writeoffs.destroy', $w))->assertRedirect();   // второй раз — без второго возврата
        $this->assertSame(1, (int) $item->fresh()->quantity);
    }

    public function test_owner_sees_list_but_cannot_write_off_and_ceilings_forbidden(): void
    {
        $owner = User::where('role', 'sneaker_owner')->where('account_id', $this->acc)->firstOrFail();
        $this->actingAs($owner)->get(route('writeoffs.index'))->assertOk();
        $item = $this->item(1);
        $this->actingAs($owner)->post(route('writeoffs.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'reason' => 'gift'])->assertForbidden();
        $ceilings = User::where('account_id', '!=', $this->acc)->whereNotIn('role', ['sneaker_owner', 'sneaker_head', 'sneaker_operator', 'smm'])->firstOrFail();
        $this->actingAs($ceilings)->get(route('writeoffs.index'))->assertForbidden();
    }
}
