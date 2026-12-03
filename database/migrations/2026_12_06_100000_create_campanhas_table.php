<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Campanhas de encomenda (doc 5.1) e as chaves estrangeiras que ficaram pendentes desde o M4/M8. */
    public function up(): void
    {
        Schema::create('campanhas', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 120);
            $table->string('slug', 140)->unique();
            $table->text('descricao')->nullable();
            $table->dateTime('reservas_abrem_em');
            $table->dateTime('data_x'); // fim das reservas
            $table->dateTime('data_y'); // fim do pagamento (pode ser prorrogada)
            $table->dateTime('data_y_original');
            $table->string('previsao_entrega', 120)->nullable();
            $table->string('local_retirada', 200)->nullable();
            $table->string('horario_retirada', 200)->nullable();
            $table->string('status', 20)->default('rascunho');
            $table->timestamp('fechada_em')->nullable();
            $table->timestamp('cancelada_em')->nullable();
            $table->string('motivo_cancelamento', 200)->nullable();
            $table->timestamps();

            $table->index(['status', 'data_x']);
        });

        Schema::table('produtos', function (Blueprint $table) {
            $table->foreign('campanha_id')->references('id')->on('campanhas')->restrictOnDelete();
        });

        Schema::table('pedidos', function (Blueprint $table) {
            $table->foreign('campanha_id')->references('id')->on('campanhas')->restrictOnDelete();
        });

        Schema::table('cobrancas', function (Blueprint $table) {
            $table->foreign('campanha_id')->references('id')->on('campanhas')->restrictOnDelete();
            // Encomenda: uma cobrança por cliente na campanha (estoque tem campanha nula e não é afetado).
            $table->unique(['campanha_id', 'cliente_id']);
        });
    }

    public function down(): void
    {
        Schema::table('cobrancas', function (Blueprint $table) {
            $table->dropUnique(['campanha_id', 'cliente_id']);
            $table->dropForeign(['campanha_id']);
        });
        Schema::table('pedidos', fn (Blueprint $table) => $table->dropForeign(['campanha_id']));
        Schema::table('produtos', fn (Blueprint $table) => $table->dropForeign(['campanha_id']));
        Schema::dropIfExists('campanhas');
    }
};
