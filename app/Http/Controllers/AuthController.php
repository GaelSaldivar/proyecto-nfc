<?php

namespace App\Http\Controllers;

use App\Support\Activity;
use App\Support\AdminSession;
use App\Support\Cookies;
use App\Support\Crypto;
use App\Support\Limits;
use App\Support\Respond;
use App\Support\Util;
use App\Views\Pages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Inicio de sesión del administrador: usuario + contraseña. */
class AuthController extends Controller
{
    private const MIN = Limits::MIN;

    private function configured(): bool
    {
        return (bool) (config('qr.admin_password') && config('qr.session_secret'));
    }

    public function form(Request $req)
    {
        if (!$this->configured()) return Respond::message('Falta configuración', 'Define ADMIN_PASSWORD y QR_SESSION_SECRET en el archivo .env.', 500);
        return AdminSession::isAdmin($req) ? Respond::redirect('/') : Respond::html(Pages::login());
    }

    public function login(Request $req)
    {
        if (!$this->configured()) return Respond::message('Falta configuración', 'Define ADMIN_PASSWORD y QR_SESSION_SECRET en el archivo .env.', 500);
        $ip = Util::clientIp($req);
        $key = "admin:{$ip}";
        if (!Limits::allow('AUTH_LIMITER', "login:{$ip}") || Limits::isLocked($key)) return Respond::html(Pages::login('Demasiados intentos. Espera unos minutos.'), 429);
        $user = mb_substr(trim((string) $req->input('user', '')), 0, 100);
        $password = mb_substr(trim((string) $req->input('password', '')), 0, 200);
        $adminUser = (string) config('qr.admin_user');
        $okUser = $adminUser !== '' && Crypto::sameSecret(mb_strtolower($user), mb_strtolower($adminUser));   // sin usuario configurado nadie entra
        // La contraseña guardada también se recorta (a veces se cuela un espacio o un salto de línea invisible)
        $okPass = Crypto::sameSecret($password, trim((string) config('qr.admin_password')));
        if (!$okUser || !$okPass) {
            if (Limits::registerFail('admin:global', 30, 60 * self::MIN)) {
                Limits::clearFails('admin:global');
                Activity::log($req, 'sistema', 'bloqueo', null, '30 intentos fallidos al panel desde distintas conexiones');
            }
            if (Limits::registerFail($key, 5, 15 * self::MIN)) {
                Activity::log($req, 'sistema', 'bloqueo', null, 'Varios intentos fallidos al entrar al panel: esa conexión quedó bloqueada 15 minutos');
            }
            return Respond::html(Pages::login('Usuario o contraseña incorrectos.', $user), 401);
        }
        Limits::clearFails($key);
        Activity::log($req, 'admin', 'entrar', null, 'Entró al panel');
        return Respond::redirect('/', 303, ['Cache-Control' => 'no-store'], [AdminSession::create($req)]);
    }

    /** Cerrar sesión: solo por POST (un enlace o una imagen de otra web no puede cerrarte la sesión) */
    public function logout(Request $req)
    {
        if ($req->method() !== 'POST') return Respond::redirect('/');
        $s = AdminSession::get($req);
        if ($s) DB::table('admin_sessions')->where('id', $s->id)->delete();
        return Respond::redirect('/login', 303, [], [Cookies::clear(AdminSession::COOKIE)]);
    }
}
