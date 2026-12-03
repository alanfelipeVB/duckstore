<?php

use Illuminate\Support\Facades\Schedule;

// Na hospedagem, o cron chama "php artisan schedule:run" a cada minuto (doc 6.4).
Schedule::command('pedidos:expirar')->everyMinute()->withoutOverlapping();

// Rede de segurança do webhook (RF-PAG-06): consulta no Mercado Pago os pagamentos ainda em aberto.
Schedule::command('pagamentos:conferir')->everyFiveMinutes()->withoutOverlapping();

// Datas das campanhas de encomenda (RN-26/RN-27): fecha as reservas na Data X e encerra o pagamento na Data Y.
Schedule::command('campanhas:prazos')->everyMinute()->withoutOverlapping();
