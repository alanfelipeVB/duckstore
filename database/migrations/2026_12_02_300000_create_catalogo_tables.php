<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo (M4): categorias, tabelas de medidas, produtos, variações, fotos, personalização e kits.
 * Valores em centavos. A quantidade em estoque só muda por movimentação (M5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categorias', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 80);
            $table->string('slug', 90)->unique();
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('tabelas_medidas', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 80);
            $table->json('colunas');  // ["Largura", "Altura"]
            $table->json('linhas');   // [{"tamanho": "P", "valores": ["50", "69"]}]
            $table->text('observacao')->nullable();
            $table->timestamps();
        });

        Schema::create('produtos', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 12)->index(); // estoque | encomenda
            // Ligada à tabela de campanhas no M9 (até lá, encomendas ficam "sem campanha").
            $table->unsignedBigInteger('campanha_id')->nullable()->index();
            $table->foreignId('categoria_id')->nullable()->constrained('categorias')->restrictOnDelete();
            $table->foreignId('tabela_medidas_id')->nullable()->constrained('tabelas_medidas')->restrictOnDelete();
            $table->string('nome', 120);
            $table->string('slug', 140)->unique();
            $table->text('descricao')->nullable();
            $table->unsignedBigInteger('preco_centavos');
            $table->unsignedBigInteger('acrescimo_personalizacao_centavos')->default(0);
            $table->boolean('eh_kit')->default(false);
            $table->json('opcoes_variacao')->nullable(); // {"tamanhos": [], "cores": [{"nome","hex"}], "modelos": []}
            $table->unsignedInteger('limite_alerta_estoque')->default(3);
            $table->unsignedInteger('ordem')->default(0);
            $table->boolean('ativo')->default(false);
            $table->softDeletes();
            $table->timestamps();

            $table->index(['tipo', 'ordem']);
        });

        Schema::create('variacoes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            // Texto vazio (não nulo) quando o produto não usa a opção: mantém o índice único confiável.
            $table->string('tamanho', 20)->default('');
            $table->string('cor', 40)->default('');
            $table->string('modelo', 40)->default('');
            $table->unsignedBigInteger('preco_centavos')->nullable(); // nulo = preço do produto
            $table->unsignedInteger('estoque_fisico')->default(0);    // nunca negativo; muda só por movimentação
            $table->unsignedInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->unique(['produto_id', 'tamanho', 'cor', 'modelo']);
        });

        Schema::create('imagens_produto', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->string('cor', 40)->nullable(); // nulo = vale para todas as cores
            $table->string('caminho');
            $table->string('caminho_miniatura');
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
        });

        Schema::create('campos_personalizacao', function (Blueprint $table) {
            $table->id();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->string('rotulo', 80);
            $table->string('tipo', 10)->default('texto'); // texto | numero
            $table->unsignedInteger('max_caracteres')->nullable();
            $table->integer('minimo')->nullable();
            $table->integer('maximo')->nullable();
            $table->boolean('obrigatorio')->default(false);
            $table->string('ajuda', 120)->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->timestamps();
        });

        Schema::create('itens_kit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kit_produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->foreignId('componente_produto_id')->constrained('produtos')->restrictOnDelete();
            $table->unsignedInteger('quantidade')->default(1);
            $table->timestamps();

            $table->unique(['kit_produto_id', 'componente_produto_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('itens_kit');
        Schema::dropIfExists('campos_personalizacao');
        Schema::dropIfExists('imagens_produto');
        Schema::dropIfExists('variacoes');
        Schema::dropIfExists('produtos');
        Schema::dropIfExists('tabelas_medidas');
        Schema::dropIfExists('categorias');
    }
};
