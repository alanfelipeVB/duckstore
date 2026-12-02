<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conteúdo da loja (M3): configurações, banners, páginas institucionais e equipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('configuracoes', function (Blueprint $table) {
            $table->id();
            $table->string('chave', 80)->unique();
            $table->json('valor')->nullable();
            $table->boolean('criptografado')->default(false);
            $table->timestamps();
        });

        Schema::create('banners', function (Blueprint $table) {
            $table->id();
            $table->string('titulo', 120);
            $table->string('imagem_desktop');
            $table->string('imagem_mobile')->nullable();
            $table->string('link')->nullable();
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->dateTime('inicia_em')->nullable();
            $table->dateTime('termina_em')->nullable();
            $table->boolean('ativo')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('paginas', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('titulo', 120);
            $table->longText('conteudo');
            $table->foreignId('atualizado_por')->nullable()->constrained('usuarios')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('diretorias', function (Blueprint $table) {
            $table->id();
            $table->string('nome', 80);
            $table->unsignedInteger('ordem')->default(0)->index();
            $table->timestamps();
        });

        Schema::create('integrantes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('diretoria_id')->constrained('diretorias')->restrictOnDelete();
            $table->string('nome', 120);
            $table->string('cargo', 80);
            $table->text('descricao')->nullable();
            $table->string('foto')->nullable();
            $table->string('instagram', 60)->nullable();
            $table->unsignedInteger('ordem')->default(0);
            $table->boolean('ativo')->default(true);
            $table->timestamps();

            $table->index(['diretoria_id', 'ordem']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integrantes');
        Schema::dropIfExists('diretorias');
        Schema::dropIfExists('paginas');
        Schema::dropIfExists('banners');
        Schema::dropIfExists('configuracoes');
    }
};
