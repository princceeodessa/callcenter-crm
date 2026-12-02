<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\DealActivity;
use App\Models\IntegrationConnection;
use App\Models\OnecSaleImport;
use App\Models\Purchase;
use App\Models\PurchaseStage;
use App\Models\User;
use App\Models\WarehouseItem;
use App\Services\Onec\SaleDocExport;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Белая пара «мимо 1С» (02.12.2026): в 1С пробить не вышло — продавец сам продаёт её в CRM с отметкой; в 1С из CRM
 * она не уходит; пробили чек в 1С позже — импорт привязывает его к этой продаже и не списывает вторую пару.
 */
class WhiteOutside1cTest extends TestCase
{
    use DatabaseTransactions;

    private User $head;
    private string $marker;
    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        $this->head = User::where('role', 'sneaker_head')->firstOrFail();
        $this->marker = 'O'.strtoupper(substr(md5(uniqid('', true)), 0, 7));
        $this->token = str_repeat('t', 20).bin2hex(random_bytes(16));
        IntegrationConnection::withoutGlobalScopes()->where('provider', SaleDocExport::PROVIDER)->delete();
        IntegrationConnection::withoutGlobalScopes()->create([
            'account_id' => $this->head->account_id, 'provider' => SaleDocExport::PROVIDER, 'status' => 'active',
            'settings' => ['token' => $this->token, 'start_day' => now()->subDays(5)->toDateString(), 'import_start_day' => '2026-10-13'],
        ]);
    }

    public function test_seller_sells_white_pair_outside_1c(): void
    {
        $item = $this->item('43', 1);
        $op = User::where('role', 'sneaker_operator')->where('account_id', $this->head->account_id)->firstOrFail();

        // без отметки — как раньше: «через 1С», пара на месте
        $this->actingAs($op)->post(route('sale.quick.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'price' => 10791])
            ->assertSessionHasErrors('white');
        $this->assertSame(1, $item->fresh()->quantity);

        $page = $this->actingAs($op)->get(route('sale.quick'))->assertOk()->getContent();
        $this->assertStringContainsString('name="white_crm"', $page);
        $this->assertStringContainsString('В 1С не пробито — продать в CRM', $page);

        // с отметкой — белая продажа мимо 1С, пара списана
        $this->actingAs($op)->post(route('sale.quick.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'price' => 10791, 'white_crm' => '1', 'payment' => 'cash'])
            ->assertRedirect();
        $deal = Deal::where('warehouse_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertTrue($deal->stock_white);
        $this->assertSame(1, (int) $deal->white_outside_1c);
        $this->assertNotNull($deal->stock_deducted_at);
        $this->assertSame(0, $item->fresh()->quantity);
        $this->assertTrue(DealActivity::where('deal_id', $deal->id)->where('body', 'like', '%в 1С не пробита — продана в CRM%')->exists());

        // в «Последних продажах» — пометка, у руководителя на странице «1С» — в списке не пробитых
        $this->assertStringContainsString('мимо 1С</span>', $this->actingAs($op)->get(route('sale.quick'))->getContent());
        $onec = $this->actingAs($this->head)->get(route('onec.index'))->assertOk()->getContent();
        $this->assertStringContainsString('Проданы в CRM, в 1С не пробиты', $onec);
        $this->assertStringContainsString('#'.$deal->id, $onec);

        // в выгрузку CRM → 1С такая продажа не попадает
        $deal->forceFill(['stock_deducted_at' => now()->subHour()])->save();
        $export = app(SaleDocExport::class);
        $this->assertArrayNotHasKey('sale-'.$deal->id, $export->expected($this->head->account_id, now()->subDays(5)->toDateString()));
    }

    public function test_grey_or_mixed_size_ignores_the_checkbox(): void
    {
        $item = $this->item('44', 2, white: 1);              // белая + серая: продаётся серая
        $this->actingAs($this->head)->post(route('sale.quick.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'price' => 9000, 'white_crm' => '1']);
        $deal = Deal::where('warehouse_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertFalse($deal->stock_white);
        $this->assertSame(0, (int) $deal->white_outside_1c);
    }

    public function test_check_punched_later_is_tied_to_the_outside_sale(): void
    {
        $item = $this->item('42', 2, article: 'IF4229-'.$this->marker);   // две белые пары размера
        $this->actingAs($this->head)->post(route('sale.quick.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'price' => 10791, 'white_crm' => '1']);
        $deal = Deal::where('warehouse_item_id', $item->id)->latest('id')->firstOrFail();
        $this->assertSame(1, $item->fresh()->quantity);

        // через два дня пробили в 1С — пара в CRM ещё есть, но это та же продажа: не списываем вторую
        $doc = ['uuid' => 'c1-'.$this->marker, 'type' => 'check', 'number' => 'ЗРНФ-c1', 'date' => now()->addDays(2)->format('Y-m-d\TH:i:s'),
            'posted' => true, 'deleted' => false, 'payment' => 'cash',
            'rows' => [['row' => 1, 'code' => 'НФ-1', 'name' => 'Кроссовки мужские Adidas Adipuff, арт. IF4229-'.$this->marker.', размер 42, цвет черный', 'qty' => 1, 'price' => 10500, 'amount' => 10500, 'mark' => null]]];
        $res = $this->postJson(route('api.onec.imports'), ['docs' => [$doc]], ['X-Onec-Token' => $this->token])->assertOk()->json('results');
        $this->assertSame('linked', $res[0]['rows'][0]['status']);
        $this->assertSame($deal->id, $res[0]['rows'][0]['deal_id']);
        $this->assertSame(1, $item->fresh()->quantity, 'вторая пара на месте');
        $this->assertSame(1, Deal::where('warehouse_item_id', $item->id)->count(), 'новой сделки нет');
        $this->assertTrue(DealActivity::where('deal_id', $deal->id)->where('body', 'like', '%мимо 1С, теперь она пробита в 1С%в 1С 10 500 ₽, в CRM 10 791 ₽%')->exists());

        // теперь пробита — из списка «не пробиты» ушла; следующий чек на этот размер — обычная продажа второй пары
        $this->assertStringNotContainsString('Проданы в CRM, в 1С не пробиты', $this->actingAs($this->head)->get(route('onec.index'))->getContent());
        $doc2 = ['uuid' => 'c2-'.$this->marker, 'number' => 'ЗРНФ-c2', 'rows' => [['row' => 1] + $doc['rows'][0]]] + $doc;
        $res = $this->postJson(route('api.onec.imports'), ['docs' => [$doc2]], ['X-Onec-Token' => $this->token])->assertOk()->json('results');
        $this->assertNotSame($deal->id, $res[0]['rows'][0]['deal_id']);
        $this->assertSame(0, $item->fresh()->quantity);
    }

    public function test_neighbour_half_size_in_1c_card(): void
    {
        $item = $this->item('44.5', 1, article: 'IG6813-'.$this->marker);
        $this->actingAs($this->head)->post(route('sale.quick.store'), ['warehouse_item_id' => $item->id, 'qty' => 1, 'price' => 10791, 'white_crm' => '1']);
        $deal = Deal::where('warehouse_item_id', $item->id)->latest('id')->firstOrFail();
        $doc = ['uuid' => 'c3-'.$this->marker, 'type' => 'check', 'number' => 'ЗРНФ-c3', 'date' => now()->addHour()->format('Y-m-d\TH:i:s'),
            'posted' => true, 'deleted' => false, 'payment' => 'card',
            'rows' => [['row' => 1, 'code' => 'НФ-2', 'name' => 'Кроссовки мужские Adidas Adipuff, арт. IG6813-'.$this->marker.', размер 44, цвет белый', 'qty' => 1, 'price' => 10791, 'amount' => 10791, 'mark' => null]]];
        $res = $this->postJson(route('api.onec.imports'), ['docs' => [$doc]], ['X-Onec-Token' => $this->token])->assertOk()->json('results');
        $this->assertSame($deal->id, $res[0]['rows'][0]['deal_id']);
        $this->assertSame('linked', OnecSaleImport::withoutGlobalScopes()->where('onec_uuid', 'c3-'.$this->marker)->value('status'));
    }

    private function item(string $size, int $qty, ?int $white = null, ?string $article = null): WarehouseItem
    {
        $item = WarehouseItem::create([
            'account_id' => $this->head->account_id, 'brand' => 'OUTTEST', 'model' => 'Model '.$this->marker,
            'size' => $size, 'quantity' => $qty, 'avg_cost' => 5000, 'sale_price' => 11990,
        ]);
        $stage = PurchaseStage::where('account_id', $this->head->account_id)->where('is_stock_in', true)->firstOrFail();
        Purchase::create([
            'account_id' => $this->head->account_id, 'purchase_stage_id' => $stage->id, 'title' => $item->display_name,
            'brand' => $item->brand, 'model' => $item->model, 'size' => $size, 'quantity' => $white ?? $qty, 'article' => $article ?? 'OUT-'.$this->marker,
            'is_white' => true, 'stocked_at' => now()->subDays(10), 'stocked_quantity' => $white ?? $qty, 'warehouse_item_id' => $item->id,
        ]);

        return $item;
    }
}
