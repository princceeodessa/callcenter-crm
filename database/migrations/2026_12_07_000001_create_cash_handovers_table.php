<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Касса» кроссовок (07.12.2026, Глеб: «окно, сколько денег в кассе — раздельно себестоимость и прибыль — и за какие
 * позиции, а когда передаю деньги, чтоб обнулялось»). Каждая передача денег — строка: за какой промежуток, сколько
 * ожидалось и сколько передали; следующая касса считается с момента передачи. Цифры — снимок на момент передачи.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->timestamp('from_at');                       // касса считалась с этого момента
            $table->timestamp('handed_at');                     // передали — с этого момента новая касса
            $table->decimal('carry', 12, 2)->default(0);        // осталось в кассе после прошлой передачи
            $table->decimal('expected', 12, 2);                 // к передаче по CRM
            $table->decimal('amount', 12, 2);                   // передали на самом деле
            $table->unsignedInteger('sales_count')->default(0);
            $table->decimal('revenue', 12, 2)->default(0);
            $table->decimal('cost', 12, 2)->default(0);
            $table->decimal('profit', 12, 2)->default(0);
            $table->decimal('expenses', 12, 2)->default(0);
            $table->string('received_by', 64)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'handed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_handovers');
    }
};
