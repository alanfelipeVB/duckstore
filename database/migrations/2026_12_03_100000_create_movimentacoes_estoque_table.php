<?php

use App\Support\Imutabilidade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Histórico permanente: correções são feitas com uma nova movimentação (ajuste), nunca editando.
        Schema::create('movimentacoes_estoque', function (Blueprint $table) {
            $table->id();
            $table->foreignId('variacao_id')->constrained('variacoes')->restrictOnDelete();
            $table->string('tipo', 20);
            $table->integer('quantidade'); // com sinal: + entrou, − saiu
            $table->unsignedInteger('estoque_apos');
            $table->unsignedBigInteger('pedido_id')->nullable(); // chave estrangeira entra no M8 (pedidos)
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('observacao', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['variacao_id', 'created_at']);
            $table->index('pedido_id');
        });

        Imutabilidade::criarGatilhos('movimentacoes_estoque');
    }

    public function down(): void
    {
        Imutabilidade::removerGatilhos('movimentacoes_estoque');
        Schema::dropIfExists('movimentacoes_estoque');
    }
};
