<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AssistantController;
use App\Http\Controllers\Api\BillingController;
use App\Http\Controllers\Api\ClientController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\QrController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PublicController;
use App\Http\Middleware\AdminAuth;
use Illuminate\Support\Facades\Route;

/*
| Todas estas rutas pasan por el grupo «qr» (QrGuard: https, CSRF por Origin, límites y encabezados de seguridad).
| Direcciones públicas, acceso de clientes, inicio de sesión y API del panel.
*/
$code = '[A-Za-z0-9_-]{1,40}';
$id = '[a-z0-9]{6,20}';

// ---------- 1) Públicas ----------
Route::get('/r/{code}', [PublicController::class, 'scan'])->where('code', $code);
Route::get('/n/{code}', [PublicController::class, 'scan'])->where('code', $code);
Route::get('/r/{code}/', [PublicController::class, 'scan'])->where('code', $code);
Route::get('/n/{code}/', [PublicController::class, 'scan'])->where('code', $code);
Route::get('/m/{code}/{photo}', [PublicController::class, 'menuPhoto'])->where(['code' => $code, 'photo' => '[a-z0-9]{16}']);
Route::get('/v/{code}.vcf', [PublicController::class, 'vcard'])->where('code', $code);
Route::get('/p/{code}/{photo}', [PublicController::class, 'cardImage'])->where(['code' => $code, 'photo' => '[a-z0-9]{1,20}']);
Route::get('/f/{code}/{name?}', [PublicController::class, 'file'])->where(['code' => $code, 'name' => '[^/]*']);
Route::get('/reporte/{kind}/{id}/{month}/{sig}', [PublicController::class, 'report'])
    ->where(['kind' => 'c|k', 'id' => $code, 'month' => '\d{4}-\d{2}', 'sig' => '[A-Za-z0-9_-]{22}(?:\.pdf)?']);
Route::post('/chat/{code}', [PublicController::class, 'menuChat'])->where('code', $code);   // chat de recomendaciones del menú
Route::get('/robots.txt', [PublicController::class, 'robots']);
Route::get('/.well-known/security.txt', [PublicController::class, 'securityTxt']);

// ---------- 2) Acceso único del cliente ----------
Route::get('/cliente', [PortalController::class, 'home']);
Route::post('/cliente', [PortalController::class, 'login']);
Route::any('/cliente/salir', [PortalController::class, 'logout']);
Route::post('/cliente/contrasena', [PortalController::class, 'password']);
Route::any('/cliente/{rest}', [PortalController::class, 'other'])->where('rest', '.*');
Route::any('/editar', [PortalController::class, 'other']);
Route::any('/editar/{code}/{action?}', [PortalController::class, 'edit'])->where(['code' => $code, 'action' => '[a-z]+(/[a-z]+(-[a-z]+)?)?']);

// ---------- 3) Inicio de sesión del administrador ----------
Route::get('/login', [AuthController::class, 'form']);
Route::post('/login', [AuthController::class, 'login']);
Route::any('/logout', [AuthController::class, 'logout']);

// ---------- 4) Panel de administración (requiere sesión) ----------
Route::middleware(AdminAuth::class)->group(function () use ($code, $id) {
    Route::get('/', [AdminController::class, 'panel']);
    Route::get('/api/config', [AdminController::class, 'config']);
    Route::post('/api/maps/review-link', [AdminController::class, 'reviewLink']);
    Route::get('/api/sessions', [AdminController::class, 'sessions']);
    Route::post('/api/sessions/revoke', [AdminController::class, 'revokeSession']);

    Route::get('/api/qrs', [QrController::class, 'index']);
    Route::post('/api/qrs', [QrController::class, 'store']);
    Route::post('/api/batches', [QrController::class, 'batch']);
    Route::delete('/api/batches/{batch}', [QrController::class, 'destroyBatch'])->where('batch', '[^/]{1,200}');
    Route::post('/api/delete-qrs', [QrController::class, 'destroyMany']);
    Route::get('/api/qrs/{code}/stats', [QrController::class, 'stats'])->where('code', $code);
    Route::put('/api/qrs/{code}/card', [QrController::class, 'card'])->where('code', $code);
    Route::match(['POST', 'DELETE'], '/api/qrs/{code}/card/{which}', [QrController::class, 'cardImage'])->where(['code' => $code, 'which' => 'photo|cover']);
    Route::match(['GET', 'PUT'], '/api/qrs/{code}/menu', [QrController::class, 'menu'])->where('code', $code);
    Route::patch('/api/qrs/{code}/menu/available', [QrController::class, 'menuAvailable'])->where('code', $code);
    Route::post('/api/qrs/{code}/menu/photo', [QrController::class, 'menuPhoto'])->where('code', $code);
    Route::post('/api/qrs/{code}/menu/from-photo', [QrController::class, 'menuFromPhoto'])->where('code', $code);
    Route::post('/api/qrs/{code}/menu/describe', [QrController::class, 'menuDescribe'])->where('code', $code);
    Route::post('/api/qrs/{code}/file', [QrController::class, 'file'])->where('code', $code);
    Route::put('/api/qrs/{code}/wifi', [QrController::class, 'wifi'])->where('code', $code);
    Route::patch('/api/qrs/{code}', [QrController::class, 'update'])->where('code', $code);
    Route::delete('/api/qrs/{code}', [QrController::class, 'destroy'])->where('code', $code);

    Route::get('/api/trash', [AdminController::class, 'trash']);
    Route::post('/api/trash/restore', [AdminController::class, 'restore']);
    Route::post('/api/trash/purge', [AdminController::class, 'purge']);

    Route::get('/api/clients', [ClientController::class, 'index']);
    Route::post('/api/clients', [ClientController::class, 'store']);
    Route::patch('/api/clients/{id}', [ClientController::class, 'update'])->where('id', $id);
    Route::delete('/api/clients/{id}', [ClientController::class, 'destroy'])->where('id', $id);
    Route::post('/api/assign-client', [ClientController::class, 'assign']);

    Route::get('/api/plans', [BillingController::class, 'index']);
    Route::post('/api/plans', [BillingController::class, 'store']);
    Route::patch('/api/plans/{id}', [BillingController::class, 'update'])->where('id', $id);
    Route::delete('/api/plans/{id}', [BillingController::class, 'destroy'])->where('id', $id);
    Route::post('/api/plans/{id}/pay', [BillingController::class, 'pay'])->where('id', $id);
    Route::get('/api/payments', [BillingController::class, 'payments']);
    Route::delete('/api/payments/{id}', [BillingController::class, 'destroyPayment'])->where('id', $id);

    Route::get('/api/inventory', [InventoryController::class, 'index']);
    Route::post('/api/inventory', [InventoryController::class, 'store']);
    Route::patch('/api/inventory/{id}', [InventoryController::class, 'update'])->where('id', $id);
    Route::delete('/api/inventory/{id}', [InventoryController::class, 'destroy'])->where('id', $id);
    Route::post('/api/inventory/{id}/move', [InventoryController::class, 'move'])->where('id', $id);

    Route::get('/api/summary', [AdminController::class, 'summary']);
    Route::get('/api/activity', [AdminController::class, 'activity']);
    Route::get('/api/backups', [AdminController::class, 'backups']);
    Route::post('/api/backups', [AdminController::class, 'makeBackup']);
    Route::get('/api/backups/{id}/download', [AdminController::class, 'downloadBackup'])->where('id', '[0-9a-z-]{10,30}');
    Route::delete('/api/backups/{id}', [AdminController::class, 'deleteBackup'])->where('id', '[0-9a-z-]{10,30}');
    Route::get('/api/report-link', [AdminController::class, 'reportLink']);
    Route::post('/api/assistant', [AssistantController::class, 'ask']);

    Route::get('/api/designs', [AdminController::class, 'designs']);
    Route::post('/api/designs', [AdminController::class, 'storeDesign']);
    Route::get('/api/designs/{id}/image', [AdminController::class, 'designImage'])->where('id', $id);
    Route::patch('/api/designs/{id}', [AdminController::class, 'updateDesign'])->where('id', $id);
    Route::delete('/api/designs/{id}', [AdminController::class, 'destroyDesign'])->where('id', $id);

    // Cualquier otra dirección con sesión: «no encontrado»
    Route::any('/api/{rest}', [PublicController::class, 'notFound'])->where('rest', '.*');
});

Route::fallback(function (\Illuminate\Http\Request $req) {
    // Sin sesión, /api/… responde 401 y lo demás lleva al inicio de sesión (como antes)
    if (!\App\Support\AdminSession::get($req)) {
        return str_starts_with($req->getPathInfo(), '/api/') ? \App\Support\Respond::error('Sesión caducada. Recarga la página.', 401) : \App\Support\Respond::redirect('/login');
    }
    return app(PublicController::class)->notFound($req);
});
