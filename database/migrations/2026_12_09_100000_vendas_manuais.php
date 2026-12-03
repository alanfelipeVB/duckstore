<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M12a: vendas e pagamentos manuais.
 *  - venda sem e-mail (RN-58): cliente avulso, e-mail opcional;
 *  - reserva manual depois de a cobrança do cliente ser paga (RN-31): nasce outra cobrança na mesma campanha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clientes', function (Blueprint $table) {
            $table->string('email', 254)->nullable()->change();
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('cliente_email', 254)->nullable()->change();
        });

        // A chave estrangeira da campanha usa o índice único: cria o índice comum antes de removê-lo.
        Schema::table('cobrancas', function (Blueprint $table) {
            $table->index(['campanha_id', 'cliente_id']);
        });
        Schema::table('cobrancas', function (Blueprint $table) {
            $table->dropUnique(['campanha_id', 'cliente_id']);
        });
    }

    public function down(): void
    {
        Schema::table('cobrancas', function (Blueprint $table) {
            $table->unique(['campanha_id', 'cliente_id']);
        });
        Schema::table('cobrancas', function (Blueprint $table) {
            $table->dropIndex(['campanha_id', 'cliente_id']);
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->string('cliente_email', 254)->nullable(false)->change();
        });

        Schema::table('clientes', function (Blueprint $table) {
            $table->string('email', 254)->nullable(false)->change();
        });
    }
};
