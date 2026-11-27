<?php

use App\Support\Tasks;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Tarea diaria (3:00 en Torreón): vacía la papelera vieja, limpia registros, hace el respaldo semanal
// y revisa que no queden contraseñas legibles en la base.
// Para que corra, el servidor debe ejecutar cada minuto:  php artisan schedule:run
Schedule::call(fn () => Tasks::daily())->name('qr-diaria')->dailyAt('03:00')->timezone('America/Monterrey')->withoutOverlapping();

Artisan::command('qr:daily', function () {
    Tasks::daily();
    $this->info('Tarea diaria terminada.');
})->purpose('Ejecuta ahora la tarea diaria (papelera, limpieza y respaldo semanal)');
