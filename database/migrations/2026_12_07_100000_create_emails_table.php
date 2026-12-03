<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Registro dos e-mails automáticos (RF-NOT, RNF-16): enviado ou falhou, com reenvio pelo painel. */
    public function up(): void
    {
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            $table->string('tipo', 40);
            $table->string('destinatario', 190);
            $table->foreignId('pedido_id')->nullable()->constrained('pedidos')->nullOnDelete();
            $table->foreignId('cobranca_id')->nullable()->constrained('cobrancas')->nullOnDelete();
            $table->foreignId('campanha_id')->nullable()->constrained('campanhas')->nullOnDelete();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios')->nullOnDelete(); // admin que reenviou
            $table->string('chave', 120)->nullable()->unique(); // evita repetir (lembretes)
            $table->json('dados')->nullable();
            $table->string('assunto', 200)->nullable();
            $table->string('status', 20)->default('pendente');
            $table->unsignedTinyInteger('tentativas')->default(0);
            $table->text('erro')->nullable();
            $table->timestamp('enviado_em')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });

        Schema::table('campanhas', function (Blueprint $table) {
            $table->timestamp('prorrogada_em')->nullable()->after('fechada_em');
        });
    }

    public function down(): void
    {
        Schema::table('campanhas', fn (Blueprint $table) => $table->dropColumn('prorrogada_em'));
        Schema::dropIfExists('emails');
    }
};
