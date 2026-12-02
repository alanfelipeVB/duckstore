<?php

use App\Support\Imutabilidade;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auditoria', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $table->string('acao', 60);
            $table->string('entidade_tipo', 60)->nullable();
            $table->unsignedBigInteger('entidade_id')->nullable();
            $table->json('antes')->nullable();
            $table->json('depois')->nullable();
            $table->string('origem', 10); // web | console
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['entidade_tipo', 'entidade_id']);
            $table->index(['usuario_id', 'created_at']);
            $table->index('acao');
            $table->index('created_at');
        });

        Imutabilidade::criarGatilhos('auditoria');
    }

    public function down(): void
    {
        Imutabilidade::removerGatilhos('auditoria');
        Schema::dropIfExists('auditoria');
    }
};
