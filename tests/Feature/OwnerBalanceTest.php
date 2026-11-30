<?php

namespace Tests\Feature;

use App\Models\Deal;
use App\Models\OwnerBalance;
use App\Models\User;
use App\Support\Sales\OwnerBalance as Balance;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * «Вложения и поставщики» на сводке кроссовок (30.11.2026): вложено и расчёты с поставщиками вносят владелец
 * и руководитель (каждое сохранение — в истории), продажи за весь период CRM считает сама.
 */
class OwnerBalanceTest extends TestCase
{
    use DatabaseTransactions;

    private User $head;
    private int $acc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->head = User::where('role', 'sneaker_head')->firstOrFail();
        $this->acc = (int) $this->head->account_id;
        OwnerBalance::withoutGlobalScopes()->delete();   // внутри транзакции теста — откатится
    }

    private function owner(): User
    {
        return User::where('role', 'sneaker_owner')->where('account_id', $this->acc)->first()
            ?? User::create(['account_id' => $this->acc, 'name' => 'Владелец (тест)', 'email' => 'own'.uniqid().'@t.local', 'password' => bcrypt('x'), 'role' => 'sneaker_owner', 'is_active' => 1]);
    }

    /** Цифры из сообщения владельца 30.11.2026 — так, как их обычно пишут */
    private function figures(array $over = []): array
    {
        return ['values' => $over + [
            'invested' => '14 119 640', 'refund_grey' => '106590', 'refund_defect' => '26 895 ₽',
            'owed_white' => '668 484', 'owed_grey' => '23137 руб.',
        ]];
    }

    private function text(string $html): string
    {
        return preg_replace('/\s+/u', ' ', str_replace("\u{00A0}", ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)))));
    }

    public function test_owner_enters_figures_and_sees_block(): void
    {
        $owner = $this->owner();
        $before = $this->actingAs($owner)->get(route('owner.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Вложения и поставщики', $before);
        $this->assertStringContainsString('Внести цифры', $before);
        $this->assertStringContainsString('ещё не внесено', $before);

        $this->actingAs($owner)->post(route('owner.balance'), $this->figures() + ['period' => 'month'])
            ->assertRedirect(route('owner.dashboard', ['period' => 'month']).'#balance');
        $row = OwnerBalance::withoutGlobalScopes()->where('account_id', $this->acc)->latest('id')->firstOrFail();
        $this->assertSame([14119640.0, 106590.0, 26895.0, 668484.0, 23137.0], array_values(Balance::values($row)));
        $this->assertSame((int) $owner->id, (int) $row->user_id);

        $sales = (float) Deal::withoutGlobalScopes()->where('account_id', $this->acc)->whereNotNull('stock_deducted_at')->sum('amount');
        $page = $this->actingAs($owner)->get(route('owner.dashboard', ['period' => 'month']))->assertOk()->getContent();
        $t = $this->text($page);
        $this->assertStringContainsString('Цифры сохранены', $t);
        $this->assertStringContainsString('Вложено за всё время 14 119 640 ₽', $t);
        $this->assertStringContainsString('Продажи за весь период '.number_format($sales, 0, ',', ' ').' ₽', $t);
        $this->assertStringContainsString('Поставщики вернули 133 485 ₽ нет серого товара 106 590 ₽ брак товара 26 895 ₽', $t);
        $this->assertStringContainsString('Поставщики должны 691 621 ₽ нет белого товара 668 484 ₽ нет серого товара 23 137 ₽', $t);
        $this->assertStringContainsString('цифры обновлены '.now()->format('d.m.Y'), $t);
        // в форме — текущие цифры, готовые к правке
        $this->assertStringContainsString('name="values[owed_white]" value="668 484"', $page);
        $this->assertStringContainsString('Изменить цифры', $page);
        $this->assertStringNotContainsString('История изменений', $page);
        $this->assertFalse(mb_stripos($page, 'заявк'));
    }

    public function test_head_updates_history_keeps_old_figures(): void
    {
        $this->actingAs($this->owner())->post(route('owner.balance'), $this->figures());
        // поставщик довёз часть белого товара — руководитель правит одну строку с комментарием
        $this->actingAs($this->head)->post(route('owner.balance'), $this->figures(['owed_white' => '600 000']) + ['note' => 'довезли 7 пар'])
            ->assertSessionHas('balance_status');
        $this->assertSame(2, OwnerBalance::withoutGlobalScopes()->where('account_id', $this->acc)->count());

        $page = $this->actingAs($this->head)->get(route('owner.dashboard'))->assertOk()->getContent();
        $t = $this->text($page);
        $this->assertStringContainsString('Поставщики должны 623 137 ₽', $t);
        $this->assertStringContainsString('История изменений · 2', $t);
        $this->assertStringContainsString('довезли 7 пар', $t);
        $this->assertSame(1, substr_count($page, 'bal-ch'), 'выделена только поменявшаяся строка');
        $this->assertStringContainsString($this->head->name, $t);

        // то же самое ещё раз — новой строки нет
        $this->actingAs($this->head)->post(route('owner.balance'), $this->figures(['owed_white' => '600000']))
            ->assertSessionHas('balance_status', 'Изменений нет.');
        $this->assertSame(2, OwnerBalance::withoutGlobalScopes()->where('account_id', $this->acc)->count());
    }

    public function test_wrong_numbers_are_rejected_and_empty_is_allowed(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->post(route('owner.balance'), $this->figures(['owed_white' => 'много', 'owed_grey' => '-5']))
            ->assertRedirect(route('owner.dashboard').'#balance')
            ->assertSessionHasErrors(['values.owed_white', 'values.owed_grey']);
        $this->assertSame(0, OwnerBalance::withoutGlobalScopes()->where('account_id', $this->acc)->count());

        // форма открыта, ошибка у поля, введённое не пропало
        $page = $this->actingAs($owner)->withSession(['errors' => session('errors'), '_old_input' => session('_old_input')])
            ->get(route('owner.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Нужна сумма в рублях', $page);
        $this->assertStringContainsString('value="много"', $page);

        // пустая строка — «не указано», плитка без неё
        $this->actingAs($owner)->post(route('owner.balance'), $this->figures(['owed_grey' => '', 'refund_defect' => '26895,50']));
        $row = OwnerBalance::withoutGlobalScopes()->where('account_id', $this->acc)->latest('id')->firstOrFail();
        $this->assertNull(Balance::values($row)['owed_grey']);
        $t = $this->text($this->actingAs($owner)->get(route('owner.dashboard'))->getContent());
        $this->assertStringContainsString('Поставщики должны 668 484 ₽ нет белого товара 668 484 ₽ нет серого товара —', $t);
        $this->assertStringContainsString('брак товара 26 896 ₽', $t);
    }

    public function test_only_owner_and_head(): void
    {
        $op = User::where('role', 'sneaker_operator')->where('account_id', $this->acc)->firstOrFail();
        $this->actingAs($op)->post(route('owner.balance'), $this->figures())->assertForbidden();
        $ceil = User::where('account_id', '!=', $this->acc)->whereNotIn('role', ['sneaker_owner', 'sneaker_head', 'sneaker_operator', 'smm'])->firstOrFail();
        $this->actingAs($ceil)->post(route('owner.balance'), $this->figures())->assertForbidden();
        $this->assertSame(0, OwnerBalance::withoutGlobalScopes()->count());
    }

    public function test_parse(): void
    {
        $this->assertSame(14119640.0, Balance::parse('14 119 640'));
        $this->assertSame(14119640.0, Balance::parse("14\u{00A0}119\u{00A0}640 ₽"));
        $this->assertSame(26895.5, Balance::parse('26895,5'));
        $this->assertSame(23137.0, Balance::parse('23137 руб.'));
        $this->assertNull(Balance::parse(' '));
        $this->assertFalse(Balance::parse('-5'));
        $this->assertFalse(Balance::parse('1.234.567'));
        $this->assertSame('14 119 640', Balance::input(14119640.0));
        $this->assertSame('26 895,50', Balance::input(26895.5));
    }
}
