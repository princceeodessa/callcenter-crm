<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Списать без продажи» (07.12.2026): пара уходит со склада не продажей — возврат поставщику (брак), взял Рустам,
 * подарок / бартер. Раньше такие пары пробивали продажами «по закупке» или за 1 ₽, и они попадали в продажи, кассу и
 * прибыль. Строка — одно списание; остаток уменьшает движение склада 'writeoff', отмена — 'writeoff_reversal'.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_writeoffs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->foreignId('warehouse_item_id')->index();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('white_qty')->default(0);   // из них белых (закупки «в белую») — уменьшают белый остаток
            $table->string('reason', 24);                       // StockWriteoff::REASONS
            $table->string('note', 255)->nullable();
            $table->decimal('unit_cost', 12, 2)->nullable();    // закупка пары на момент списания
            $table->timestamp('written_at');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'written_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_writeoffs');
    }
};
