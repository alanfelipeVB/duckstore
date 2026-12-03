<?php

use App\Support\Imutabilidade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cliente identificado pelo e-mail (RN-02); guarda os últimos dados informados.
        Schema::create('clientes', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->string('nome', 120);
            $table->string('whatsapp', 20)->nullable();
            $table->string('curso', 80)->nullable();
            $table->string('periodo', 40)->nullable();
            $table->boolean('whatsapp_autorizado')->default(false);
            $table->timestamp('anonimizado_em')->nullable();
            $table->timestamps();
        });

        // Agrupa o que é pago junto. Estoque: 1 pedido. Encomenda (M9): todas as reservas do e-mail na campanha.
        Schema::create('cobrancas', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique(); // link da página de pagamento
            $table->string('tipo', 20);
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->unsignedBigInteger('campanha_id')->nullable(); // chave estrangeira no M9
            $table->unsignedInteger('valor_centavos');
            $table->string('status', 20)->default('pendente');
            $table->timestamp('expira_em')->nullable();
            $table->timestamp('paga_em')->nullable();
            $table->boolean('teste')->default(false);
            $table->timestamps();

            $table->index(['status', 'expira_em']);
        });

        Schema::create('pedidos', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 20)->nullable()->unique();
            $table->string('tipo', 20);
            $table->string('canal', 20)->default('online');
            $table->foreignId('cliente_id')->constrained('clientes')->restrictOnDelete();
            $table->foreignId('cobranca_id')->nullable()->constrained('cobrancas')->restrictOnDelete();
            $table->unsignedBigInteger('campanha_id')->nullable();
            // Fotografia do cliente no momento da compra
            $table->string('cliente_nome', 120);
            $table->string('cliente_email', 254);
            $table->string('cliente_whatsapp', 20)->nullable();
            $table->string('cliente_curso', 80)->nullable();
            $table->string('cliente_periodo', 40)->nullable();
            $table->string('status', 30);
            $table->unsignedInteger('subtotal_centavos');
            $table->foreignId('cupom_id')->nullable()->constrained('cupons')->restrictOnDelete();
            $table->unsignedInteger('desconto_cupom_centavos')->default(0);
            $table->unsignedInteger('desconto_manual_centavos')->default(0);
            $table->string('justificativa_desconto', 200)->nullable();
            $table->unsignedInteger('total_centavos');
            $table->timestamp('aceite_termos_em')->nullable();
            $table->timestamp('aceite_sem_reembolso_em')->nullable();
            $table->timestamp('pago_em')->nullable();
            $table->timestamp('retirado_em')->nullable();
            $table->foreignId('retirado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('cancelado_em')->nullable();
            $table->string('motivo_cancelamento', 200)->nullable();
            $table->foreignId('criado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->boolean('precisa_atencao')->default(false);
            $table->boolean('teste')->default(false);
            $table->timestamps();

            $table->index(['status', 'tipo']);
            $table->index(['campanha_id', 'status']);
            $table->index('cliente_email');
            $table->index(['cupom_id', 'status']);
        });

        Schema::create('itens_pedido', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->restrictOnDelete();
            $table->foreignId('variacao_id')->nullable()->constrained('variacoes')->restrictOnDelete();
            $table->foreignId('item_kit_pai_id')->nullable()->constrained('itens_pedido')->cascadeOnDelete();
            $table->string('nome_produto', 150);
            $table->string('descricao_variacao', 150)->nullable();
            $table->unsignedSmallInteger('quantidade');
            $table->unsignedInteger('preco_unitario_centavos');
            $table->unsignedInteger('acrescimo_personalizacao_centavos')->default(0);
            $table->json('personalizacao')->nullable();
            $table->unsignedInteger('total_centavos');
            $table->timestamps();

            $table->index('variacao_id');
        });

        // Histórico permanente da máquina de status.
        Schema::create('historico_status', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->string('de', 30)->nullable();
            $table->string('para', 30);
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('observacao', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['pedido_id', 'id']);
        });
        Imutabilidade::criarGatilhos('historico_status');

        Schema::create('pagamentos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cobranca_id')->constrained('cobrancas')->restrictOnDelete();
            $table->string('origem', 20); // simulador, mercado_pago, manual
            $table->string('metodo', 20); // pix, cartao, dinheiro, maquininha, outro
            $table->string('mp_pagamento_id', 40)->nullable()->unique();
            $table->string('status', 20)->default('pendente');
            $table->string('motivo_recusa', 200)->nullable();
            $table->unsignedTinyInteger('parcelas')->default(1);
            $table->unsignedInteger('valor_base_centavos');
            $table->unsignedInteger('juros_centavos')->default(0);
            $table->unsignedInteger('valor_bruto_centavos');
            $table->unsignedInteger('taxa_mp_centavos')->nullable();
            $table->unsignedInteger('valor_liquido_centavos')->nullable();
            $table->longText('pix_qr_base64')->nullable();
            $table->text('pix_copia_cola')->nullable();
            $table->timestamp('pix_expira_em')->nullable();
            $table->string('comprovante')->nullable();
            $table->foreignId('registrado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->timestamp('pago_em')->nullable();
            $table->json('resposta_mp')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('movimentacoes_estoque', function (Blueprint $table) {
            $table->foreign('pedido_id')->references('id')->on('pedidos')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('movimentacoes_estoque', function (Blueprint $table) {
            $table->dropForeign(['pedido_id']);
        });
        Schema::dropIfExists('pagamentos');
        Imutabilidade::removerGatilhos('historico_status');
        Schema::dropIfExists('historico_status');
        Schema::dropIfExists('itens_pedido');
        Schema::dropIfExists('pedidos');
        Schema::dropIfExists('cobrancas');
        Schema::dropIfExists('clientes');
    }
};
