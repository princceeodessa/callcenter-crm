<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Белая пара продана в CRM, потому что в 1С пробить не вышло (02.12.2026: «сделай чтобы сами могли такое пробивать»).
 * Такая продажа в 1С из CRM не выгружается; пробьют чек в 1С позже — импорт привяжет его к этой сделке, а не спишет
 * вторую пару. «В 1С не пробита» = флаг и нет строки onec_sale_imports с этой сделкой.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->boolean('white_outside_1c')->default(false)->after('stock_white');
        });
    }

    public function down(): void
    {
        Schema::table('deals', function (Blueprint $table) {
            $table->dropColumn('white_outside_1c');
        });
    }
};
