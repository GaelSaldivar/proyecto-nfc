<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Esquema completo de QR dinámicos en MySQL.
 * Las fechas se guardan como texto ISO 8601 en UTC («2026-11-26T10:00:00.000Z»), igual que antes.
 * Los códigos y claves usan ascii_bin: distinguen mayúsculas y minúsculas.
 */
return new class extends Migration
{
    private function key(Blueprint $t, string $col, int $len = 40)
    {
        return $t->string($col, $len)->charset('ascii')->collation('ascii_bin');
    }

    private function iso(Blueprint $t, string $col)
    {
        return $t->string($col, 30)->charset('ascii')->collation('ascii_bin');
    }

    public function up(): void
    {
        Schema::create('qrs', function (Blueprint $t) {
            $this->key($t, 'code')->primary();
            $t->unsignedBigInteger('seq')->unique();              // orden de creación (como un autonumérico)
            $t->string('name', 255);
            $t->text('destination');                               // enlace (si kind = 'url'); '' en otro caso
            $t->tinyInteger('active')->default(1);
            $t->unsignedInteger('scans')->default(0);
            $this->iso($t, 'last_scan_at')->nullable();
            $this->iso($t, 'created_at');
            $this->iso($t, 'updated_at');
            $t->string('fg', 7)->nullable();
            $t->string('bg', 7)->nullable();
            $t->mediumText('logo')->nullable();                    // logo central como data URL
            $t->string('kind', 10)->default('url');                // url | file | card | menu | wifi | empty
            $this->key($t, 'file_key', 200)->nullable();
            $t->string('file_name', 255)->nullable();
            $t->string('file_type', 60)->nullable();
            $t->unsignedInteger('file_size')->nullable();
            $t->string('edit_pw', 255)->nullable();
            $t->string('batch', 120)->nullable()->index();
            $this->iso($t, 'nfc_at')->nullable();
            $t->mediumText('card')->nullable();                    // tarjeta (JSON)
            $t->mediumText('menu')->nullable();                    // menú digital (JSON)
            $t->text('perms')->nullable();                         // permisos del dueño (JSON)
            $t->string('owner_email', 255)->nullable();
            $this->iso($t, 'owner_email_ok')->nullable();
            $this->key($t, 'client_id', 20)->nullable()->index();
            $t->text('wifi')->nullable();                          // red Wi-Fi (JSON)
            $this->key($t, 'plan_id', 20)->nullable()->index();
            $t->index(['created_at']);
        });
        // seq se llena solo (orden de creación)
        \Illuminate\Support\Facades\DB::statement('ALTER TABLE qrs MODIFY seq BIGINT UNSIGNED NOT NULL AUTO_INCREMENT');

        Schema::create('history', function (Blueprint $t) {
            $t->id();
            $this->key($t, 'code')->index();
            $t->text('destination');
            $this->iso($t, 'at');
            $t->string('by', 20)->nullable();
        });

        // Un registro por escaneo real (sin robots ni pruebas del propio administrador)
        Schema::create('scans', function (Blueprint $t) {
            $t->id();
            $this->key($t, 'code');
            $this->iso($t, 'at');
            $t->string('country', 8)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('device', 20)->nullable();
            $t->string('os', 20)->nullable();
            $t->string('source', 5)->nullable();                   // qr | nfc
            $t->index(['code', 'at']);
            $t->index(['at']);
        });

        // Límites de intentos y bloqueos
        Schema::create('login_attempts', function (Blueprint $t) {
            $t->string('ip', 191)->primary();
            $t->integer('n');
            $t->bigInteger('until');
        });

        // Sesiones del panel: id = SHA-256 del valor de la cookie
        Schema::create('admin_sessions', function (Blueprint $t) {
            $this->key($t, 'id', 64)->primary();
            $t->bigInteger('created');
            $t->bigInteger('last_seen');
            $t->bigInteger('expires');
            $t->string('ip', 64)->nullable();
            $t->string('country', 8)->nullable();
            $t->string('ua', 300)->nullable();
            $t->string('pw_fp', 64)->nullable();
        });

        // Diseños de placas (10 × 15 cm). La imagen va en el almacén con la clave d/<id>.
        Schema::create('designs', function (Blueprint $t) {
            $this->key($t, 'id', 20)->primary();
            $t->string('name', 120);
            $t->double('w_mm')->default(100);
            $t->double('h_mm')->default(150);
            $t->double('box_x');
            $t->double('box_y');
            $t->double('box_s');
            $t->string('img_type', 30);
            $t->integer('img_w')->nullable();
            $t->integer('img_h')->nullable();
            $t->integer('sort')->default(0);
            $this->iso($t, 'created_at');
        });

        // Clientes: cada negocio puede tener varios códigos
        Schema::create('clients', function (Blueprint $t) {
            $this->key($t, 'id', 20)->primary();
            $t->string('name', 120);
            $t->string('contact', 120)->nullable();
            $t->string('whatsapp', 40)->nullable();
            $t->text('notes')->nullable();
            $this->iso($t, 'created_at');
            $this->iso($t, 'updated_at');
            $this->key($t, 'portal_user', 40)->nullable()->unique();   // usuario para entrar a /cliente
            $t->string('portal_pw', 255)->nullable();
            $t->tinyInteger('portal_enabled')->default(0);
            $t->tinyInteger('portal_stats')->default(0);
            $t->tinyInteger('portal_pw_change')->default(1);
        });

        // Papelera: el código eliminado se guarda completo (JSON) 30 días
        Schema::create('trash', function (Blueprint $t) {
            $this->key($t, 'code')->primary();
            $t->string('name', 255);
            $t->string('kind', 10)->nullable();
            $t->string('batch', 120)->nullable();
            $this->key($t, 'client_id', 20)->nullable();
            $t->unsignedInteger('scans')->default(0);
            $t->longText('data');
            $this->iso($t, 'deleted_at')->index();
        });

        // Registro de actividad
        Schema::create('activity', function (Blueprint $t) {
            $t->id();
            $this->iso($t, 'at')->index();
            $t->string('actor', 10);
            $t->string('action', 20);
            $this->key($t, 'code')->nullable();
            $t->string('detail', 600)->nullable();
            $t->string('ip', 64)->nullable();
            $t->string('country', 8)->nullable();
            $t->string('device', 80)->nullable();
            $t->index(['code', 'id']);
        });

        // Respaldos (el archivo comprimido va en el almacén con la clave bk/<id>/<parte>)
        Schema::create('backups', function (Blueprint $t) {
            $this->key($t, 'id', 30)->primary();
            $this->iso($t, 'at');
            $t->unsignedBigInteger('bytes');
            $t->integer('parts');
            $t->integer('rows');
            $t->tinyInteger('auto')->default(0);
        });

        // Planes de cobro: cubren uno o varios códigos. Los códigos sin plan nunca se suspenden.
        Schema::create('plans', function (Blueprint $t) {
            $this->key($t, 'id', 20)->primary();
            $t->string('name', 120);
            $this->key($t, 'client_id', 20)->nullable()->index();
            $t->string('period', 10)->default('mensual');          // mensual | anual
            $t->double('amount')->default(0);
            $t->string('next_due', 10);                            // YYYY-MM-DD (hora de Torreón)
            $t->integer('anchor_day');
            $t->integer('grace_days')->default(5);
            $t->tinyInteger('auto_suspend')->default(1);
            $t->tinyInteger('active')->default(1);
            $t->text('notes')->nullable();
            $this->iso($t, 'created_at');
            $this->iso($t, 'updated_at');
        });

        Schema::create('payments', function (Blueprint $t) {
            $this->key($t, 'id', 20)->primary();
            $t->integer('folio');
            $this->key($t, 'plan_id', 20)->nullable();
            $t->string('plan_name', 120)->nullable();
            $this->key($t, 'client_id', 20)->nullable();
            $t->string('client_name', 120)->nullable();
            $t->double('amount');
            $t->integer('periods')->default(1);
            $t->string('period_from', 10)->nullable();
            $t->string('period_to', 10)->nullable();
            $t->string('paid_at', 10);
            $t->string('method', 30)->nullable();
            $t->text('notes')->nullable();
            $this->iso($t, 'created_at');
            $t->index(['plan_id', 'paid_at']);
            $t->index(['client_id', 'paid_at']);
        });

        // Inventario: placas, chips NFC, stickers… y sus movimientos
        Schema::create('inventory_items', function (Blueprint $t) {
            $this->key($t, 'id', 20)->primary();
            $t->string('name', 120);
            $t->string('kind', 10)->default('placa');
            $t->integer('min_stock')->default(0);
            $t->double('unit_cost')->nullable();
            $t->text('notes')->nullable();
            $this->iso($t, 'created_at');
            $this->iso($t, 'updated_at');
        });

        Schema::create('inventory_moves', function (Blueprint $t) {
            $t->id();
            $this->key($t, 'item_id', 20);
            $t->integer('qty');                                     // + entra, − sale
            $t->string('reason', 10);                               // entrada | entrega | merma | ajuste
            $this->key($t, 'client_id', 20)->nullable()->index();
            $t->string('note', 300)->nullable();
            $this->iso($t, 'at');
            $t->index(['item_id', 'id']);
        });

        // Datos de los archivos guardados (tipo, nombre, tamaño)
        Schema::create('stored_files', function (Blueprint $t) {
            $this->key($t, 'key', 200)->primary();
            $t->string('type', 60)->nullable();
            $t->string('name', 255)->nullable();
            $t->unsignedBigInteger('size')->default(0);
            $t->bigInteger('t')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['stored_files', 'inventory_moves', 'inventory_items', 'payments', 'plans', 'backups', 'activity', 'trash', 'clients',
            'designs', 'admin_sessions', 'login_attempts', 'scans', 'history', 'qrs'] as $t) Schema::dropIfExists($t);
    }
};
