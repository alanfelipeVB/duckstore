<?php

namespace Database\Seeders;

use App\Models\Usuario;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Dados fictícios para testar o sistema na máquina do desenvolvedor.
 * Uso: php artisan db:seed --class=DemonstracaoSeeder
 */
class DemonstracaoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('O DemonstracaoSeeder só pode rodar com APP_ENV=local.');
        }

        Usuario::firstOrCreate(
            ['email' => 'admin@duckstore.test'],
            ['nome' => 'Admin Demonstração', 'password' => 'DuckStore2026'],
        );
    }
}
