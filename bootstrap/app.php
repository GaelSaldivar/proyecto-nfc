<?php

use App\Http\Middleware\QrGuard;
use App\Support\Respond;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        // Sin el grupo «web» de Laravel (sesiones, cookies cifradas y token CSRF): este sitio usa sus propias
        // cookies firmadas y la protección CSRF por Origin del middleware QrGuard, igual que la versión anterior.
        using: function () {
            Route::middleware('qr')->group(base_path('routes/web.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->group('qr', [QrGuard::class]);
        // Solo si hay un proxy o balanceador delante (TRUSTED_PROXIES = su IP): así se sabe si la petición llegó por https
        // y la IP real. Sin proxy no se confía en X-Forwarded-For (si no, cualquiera podría falsear su IP y saltarse los límites).
        if (env('TRUSTED_PROXIES')) $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (config('app.debug')) return null;
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                $st = $e->getStatusCode();
                if ($st === 405) return str_starts_with($request->getPathInfo(), '/api/') ? Respond::error('Método no permitido', 405) : Respond::redirect('/');
                return null;
            }
            return str_starts_with($request->getPathInfo(), '/api/') ? Respond::error('Petición inválida', 400)
                : Respond::message('Algo salió mal', 'Inténtalo de nuevo en un momento.', 500);
        });
    })->create();
