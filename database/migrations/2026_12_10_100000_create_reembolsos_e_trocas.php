<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M12b: reembolsos (estorno automático pelo provedor ou devolução manual) e trocas de tamanho.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reembolsos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pagamento_id')->constrained('pagamentos')->restrictOnDelete();
            $table->foreignId('cobranca_id')->constrained('cobrancas')->restrictOnDelete();
            $table->string('tipo', 20); // automatico (API do provedor), manual (devolução pela atlética)
            $table->string('contexto', 30); // estorno (botão do pedido), campanha_cancelada
            $table->unsignedInteger('valor_centavos');
            $table->string('status', 20)->default('pendente'); // pendente, concluido, falhou
            $table->string('motivo', 200);
            $table->string('erro', 255)->nullable();
            $table->unsignedSmallInteger('tentativas')->default(0);
            $table->string('mp_reembolso_id', 40)->nullable();
            $table->string('metodo', 20)->nullable(); // devolução manual: pix, dinheiro...
            $table->string('comprovante')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('concluido_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'tipo']);
        });

        Schema::create('trocas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('item_pedido_id')->constrained('itens_pedido')->restrictOnDelete();
            $table->foreignId('variacao_origem_id')->constrained('variacoes')->restrictOnDelete();
            $table->foreignId('variacao_destino_id')->constrained('variacoes')->restrictOnDelete();
            $table->unsignedSmallInteger('quantidade');
            $table->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $table->boolean('excecao_prazo')->default(false);
            $table->string('observacao', 200)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trocas');
        Schema::dropIfExists('reembolsos');
    }
};
