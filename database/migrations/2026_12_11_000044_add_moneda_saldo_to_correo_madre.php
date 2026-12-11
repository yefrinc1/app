<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('correo_madre', function (Blueprint $table) {
            $table->string('moneda_saldo', 3)->default('USD')->after('saldo_usd');
        });
    }

    public function down(): void
    {
        Schema::table('correo_madre', function (Blueprint $table) {
            $table->dropColumn('moneda_saldo');
        });
    }
};
