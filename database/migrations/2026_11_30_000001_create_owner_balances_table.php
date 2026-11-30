<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Вложения и поставщики» на сводке кроссовок (30.11.2026): вложено за всё время и расчёты с поставщиками —
 * цифры, которых в CRM нет, их вносит владелец или руководитель. Каждое сохранение — новая строка,
 * текущие цифры = последняя строка, прежние остаются историей.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('owner_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->json('values');                     // App\Support\Sales\OwnerBalance::LINES → сумма в ₽ (null — не указано)
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('owner_balances');
    }
};
