<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('puntos_progresos', function (Blueprint $table) {
            $table->string('origen', 30)->default('mision')->after('estado')->index();
        });
    }

    public function down(): void
    {
        Schema::table('puntos_progresos', function (Blueprint $table) {
            $table->dropIndex(['origen']);
            $table->dropColumn('origen');
        });
    }
};
