<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Quem levou as peças, quando não foi o próprio cliente (M11). */
    public function up(): void
    {
        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('retirado_por_nome', 120)->nullable()->after('retirado_por');
        });
    }

    public function down(): void
    {
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropColumn('retirado_por_nome'));
    }
};
