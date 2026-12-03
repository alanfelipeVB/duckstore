<?php

use Illuminate\Support\Facades\Schedule;

// Na hospedagem, o cron chama "php artisan schedule:run" a cada minuto (doc 6.4).
Schedule::command('pedidos:expirar')->everyMinute()->withoutOverlapping();
