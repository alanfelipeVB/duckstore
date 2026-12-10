<?php

use Illuminate\Support\Facades\Schedule;

// Na hospedagem, o cron chama "php artisan schedule:run" a cada minuto (doc 6.4).
Schedule::command('pedidos:expirar')->everyMinute()->withoutOverlapping();

// Rede de segurança do webhook (RF-PAG-06): consulta no Mercado Pago os pagamentos ainda em aberto.
Schedule::command('pagamentos:conferir')->everyFiveMinutes()->withoutOverlapping();

// Datas das campanhas de encomenda (RN-26/RN-27): fecha as reservas na Data X e encerra o pagamento na Data Y.
Schedule::command('campanhas:prazos')->everyMinute()->withoutOverlapping();

// Lembretes de pagamento das encomendas (RN-28): às 9h de 2 dias antes e do dia da Data Y.
Schedule::command('emails:lembretes')->everyFiveMinutes()->withoutOverlapping();

// Fila dos e-mails (RNF-16): a hospedagem compartilhada não mantém processo aberto, então o cron a esvazia.
Schedule::command('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping();

// Backup diário do banco e dos arquivos enviados (RNF-17); a verificação avisa os admins se o último
// tiver mais de 1 dia ou se o espaço passar do limite.
Schedule::command('backup:clean')->dailyAt('02:00')->withoutOverlapping();
Schedule::command('backup:run')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('backup:monitor')->dailyAt('08:00');
