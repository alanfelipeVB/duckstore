<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Avisos recebidos dos provedores (doc 5.6). O par origem + evento_id garante que nada é aplicado duas vezes. */
    public function up(): void
    {
        Schema::create('eventos_webhook', function (Blueprint $table) {
            $table->id();
            $table->string('origem', 30);
            $table->string('evento_id', 100);
            $table->string('tipo', 60)->nullable();
            $table->string('recurso_id', 60)->nullable(); // id do pagamento no provedor
            $table->json('payload');
            $table->timestamp('processado_em')->nullable();
            $table->string('resultado', 200)->nullable();
            $table->string('erro', 500)->nullable();
            $table->timestamps();

            $table->unique(['origem', 'evento_id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eventos_webhook');
    }
};
