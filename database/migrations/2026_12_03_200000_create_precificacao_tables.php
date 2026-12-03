<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cupons', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40)->unique(); // sempre em maiúsculas
            $table->string('tipo', 12); // percentual | fixo
            $table->unsignedInteger('valor'); // percentual em centésimos (1500 = 15%) ou centavos
            $table->dateTime('inicia_em')->nullable();
            $table->dateTime('termina_em')->nullable();
            $table->unsignedInteger('limite_total')->nullable();
            $table->unsignedInteger('limite_por_email')->nullable();
            $table->unsignedInteger('valor_minimo_centavos')->nullable();
            $table->string('campanha_promocional', 80)->nullable();
            $table->boolean('ativo')->default(true);
            $table->timestamps();
        });

        Schema::create('cupom_produtos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cupom_id')->constrained('cupons')->cascadeOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->cascadeOnDelete();
            $table->unique(['cupom_id', 'produto_id']);
        });

        Schema::create('cupom_emails', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cupom_id')->constrained('cupons')->cascadeOnDelete();
            $table->string('email', 254); // sempre em minúsculas
            $table->unique(['cupom_id', 'email']);
        });

        // Juros do parcelamento: percentual total por número de parcelas (2x em diante; 1x é sem juros).
        Schema::create('tabela_juros', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('parcelas')->unique();
            $table->unsignedInteger('percentual_centesimos'); // 450 = 4,50%
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tabela_juros');
        Schema::dropIfExists('cupom_emails');
        Schema::dropIfExists('cupom_produtos');
        Schema::dropIfExists('cupons');
    }
};
