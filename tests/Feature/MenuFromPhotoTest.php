<?php

namespace Tests\Feature;

use Anthropic\Beta\Messages\BetaMessage;
use App\Http\Controllers\PortalController;
use App\Support\AdminSession;
use App\Support\Crypto;
use App\Support\MenuFromPhoto;
use App\Support\Util;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** «Menú desde foto» (#7, #8): la IA se reemplaza por respuestas fijas; rutas, permisos, límites y limpieza sí corren. */
class MenuFromPhotoTest extends TestCase
{
    private object $fake;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qr.assistant_key' => 'llave-de-prueba', 'qr.menu_photo_model' => 'claude-opus-5-5', 'qr.menu_photo_daily' => 10,
            'qr.session_secret' => str_repeat('s', 64), 'qr.admin_password' => 'clave-de-prueba', 'qr.local' => true]);
        // las mismas columnas que usa el código (la migración real es solo para MySQL)
        Schema::create('clients', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->string('name', 120);
            $t->string('created_at', 30);
            $t->string('updated_at', 30);
            $t->string('portal_user', 40)->nullable();
            $t->string('portal_pw', 255)->nullable();
            $t->tinyInteger('portal_enabled')->default(0);
            $t->tinyInteger('portal_stats')->default(0);
            $t->tinyInteger('portal_pw_change')->default(1);
        });
        Schema::create('qrs', function (Blueprint $t) {
            $t->string('code', 40)->primary();
            $t->string('name', 255);
            $t->text('destination');
            $t->string('kind', 10)->default('url');
            $t->string('client_id', 20)->nullable();
            $t->text('menu')->nullable();
            $t->text('perms')->nullable();
            $t->string('created_at', 30);
            $t->string('updated_at', 30);
        });
        Schema::create('login_attempts', function (Blueprint $t) {
            $t->string('ip', 120)->primary();
            $t->integer('n')->default(0);
            $t->bigInteger('until')->default(0);
        });
        Schema::create('admin_sessions', function (Blueprint $t) {
            $t->string('id', 64)->primary();
            $t->bigInteger('created');
            $t->bigInteger('last_seen');
            $t->bigInteger('expires');
            $t->string('ip', 64)->nullable();
            $t->string('country', 8)->nullable();
            $t->string('ua', 300)->nullable();
            $t->string('pw_fp', 64)->nullable();
        });
        Schema::create('activity', function (Blueprint $t) {
            $t->id();
            $t->string('at', 30);
            $t->string('actor', 10);
            $t->string('action', 20);
            $t->string('code', 40)->nullable();
            $t->string('detail', 600)->nullable();
            $t->string('ip', 64)->nullable();
            $t->string('country', 8)->nullable();
            $t->string('device', 80)->nullable();
        });
        $now = Util::now();
        DB::table('clients')->insert(['id' => 'cli001', 'name' => 'Tacos Don Pepe', 'created_at' => $now, 'updated_at' => $now,
            'portal_user' => 'donpepe', 'portal_pw' => 'hash-de-prueba', 'portal_enabled' => 1]);
        foreach (['MENU1' => 'cli001', 'AJENO' => null] as $code => $client) {
            DB::table('qrs')->insert(['code' => $code, 'name' => "Menú {$code}", 'kind' => 'menu', 'destination' => '', 'client_id' => $client, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->fake = new class extends MenuFromPhoto {
            public array $queue = [];
            public array $sent = [];

            protected function send(array $params): BetaMessage
            {
                $this->sent[] = $params;
                return BetaMessage::fromArray(array_shift($this->queue));
            }
        };
        $this->app->instance(MenuFromPhoto::class, $this->fake);
    }

    /** Respuesta de la IA con el JSON del menú */
    private function reads(array $data, string $stop = 'end_turn'): void
    {
        $this->fake->queue[] = ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode($data), 'citations' => null]], 'stop_reason' => $stop, 'stop_sequence' => null,
            'stop_details' => null, 'container' => null, 'context_management' => null, 'diagnostics' => null,
            'usage' => ['input_tokens' => 2500, 'output_tokens' => 800]];
    }

    private static function photo(string $name = 'menu.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 40, 40);
    }

    private function panel(string $code, array $photos, string $mode = 'menu')
    {
        return $this->withoutMiddleware()->post("http://localhost/api/qrs/{$code}/menu/from-photo", ['photos' => $photos, 'mode' => $mode], ['Accept' => 'application/json']);
    }

    private function client(string $code, array $photos)
    {
        $c = DB::table('clients')->where('id', 'cli001')->first();
        $tok = Crypto::makeToken("portal:{$c->id}:{$c->portal_pw}", (Util::ms() + 86400000) . ".{$c->id}");
        return $this->withoutMiddleware()->withUnencryptedCookie(PortalController::COOKIE, $tok)
            ->post("http://localhost/editar/{$code}/menu/from-photo", ['photos' => $photos, 'mode' => 'menu'], ['Accept' => 'application/json']);
    }

    private const MENU = ['sections' => [
        ['name' => 'Tacos', 'description' => '', 'items' => [
            ['name' => 'Taco de pastor', 'description' => 'Con piña', 'price' => 25, 'variants' => [], 'tags' => ['picante']],
            ['name' => 'Taco de suadero', 'description' => '', 'price' => null, 'variants' => [], 'tags' => []],
        ]],
        ['name' => 'Bebidas', 'description' => '', 'items' => [
            ['name' => 'Agua fresca', 'description' => '', 'price' => null, 'variants' => [['label' => 'Chica', 'price' => 20], ['label' => 'Grande', 'price' => 35]], 'tags' => []],
        ]],
    ], 'warnings' => ['No se leyó el precio de Taco de suadero']];

    public function test_panel_returns_clean_draft_and_logs_cost(): void
    {
        $this->reads(self::MENU);
        $r = $this->panel('MENU1', [self::photo(), self::photo('hoja2.png')]);

        $r->assertOk();
        $this->assertSame(['Tacos', 'Bebidas'], array_column($r->json('menu.sections'), 'name'));
        $this->assertSame(25, $r->json('menu.sections.0.items.0.price'));
        $this->assertNull($r->json('menu.sections.0.items.1.price'));          // nunca se inventa un precio
        $this->assertSame('Grande', $r->json('menu.sections.1.items.0.variants.1.label'));
        $this->assertContains('No se leyó el precio de Taco de suadero', $r->json('warnings'));

        // a la IA solo van las imágenes y las instrucciones, con salida estructurada
        $sent = $this->fake->sent[0];
        $images = array_values(array_filter($sent['messages'][0]['content'], fn ($b) => $b['type'] === 'image'));
        $this->assertCount(2, $images);
        $this->assertSame('json_schema', $sent['outputConfig']['format']['type']);
        $this->assertStringNotContainsString('Don Pepe', json_encode($sent['messages']));

        $log = DB::table('activity')->where('action', 'menu-foto')->first();
        $this->assertSame('admin', $log->actor);
        $this->assertStringContainsString('2 foto(s) → 3 platillos', $log->detail);
        $this->assertStringContainsString('2500+800 tokens', $log->detail);
        $this->assertSame(0, DB::table('qrs')->where('code', 'MENU1')->whereNotNull('menu')->count());   // no guarda nada
    }

    public function test_client_can_use_it_on_own_code_only(): void
    {
        $this->reads(self::MENU);
        $this->client('MENU1', [self::photo()])->assertOk()->assertJsonPath('menu.sections.0.name', 'Tacos');
        $this->assertSame('cliente', DB::table('activity')->where('action', 'menu-foto')->value('actor'));

        $this->client('AJENO', [self::photo()])->assertStatus(403);
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_client_without_menu_permission_is_refused(): void
    {
        DB::table('qrs')->where('code', 'MENU1')->update(['perms' => json_encode(['menu' => false])]);
        $this->client('MENU1', [self::photo()])->assertStatus(403);
        $this->assertSame([], $this->fake->sent);
    }

    /** Con la seguridad real del panel (sesión + Origin): la subida de fotos no se rechaza por no ser JSON */
    public function test_panel_upload_passes_admin_middleware(): void
    {
        $cookie = AdminSession::create(request());
        $this->reads(self::MENU);
        $this->withHeader('Origin', 'http://localhost')->withUnencryptedCookie(AdminSession::COOKIE, $cookie->getValue())
            ->post('http://localhost/api/qrs/MENU1/menu/from-photo', ['photos' => [self::photo()], 'mode' => 'menu'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('menu.sections.0.name', 'Tacos');
    }

    /** Fotos reales (cientos de KB cada una) pasan la protección general; más de 5 × 3 MB se rechaza */
    public function test_real_photo_sizes_pass_the_size_guard(): void
    {
        $cookie = AdminSession::create(request());
        $send = fn (int $bytes) => $this->withHeader('Origin', 'http://localhost')->withHeader('Content-Length', (string) $bytes)
            ->withUnencryptedCookie(AdminSession::COOKIE, $cookie->getValue())
            ->post('http://localhost/api/qrs/MENU1/menu/from-photo', ['photos' => [self::photo(), self::photo('hoja2.jpg')], 'mode' => 'menu'], ['Accept' => 'application/json']);

        $this->reads(self::MENU);
        $send(1_500_000)->assertOk();
        $send(17 * 1048576)->assertStatus(413);
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_reading_gets_more_than_the_30_seconds_php_allows(): void
    {
        $this->reads(self::MENU);
        $limit = ini_get('max_execution_time');
        ini_set('max_execution_time', '30');   // what PHP allows on a web server
        try {
            $this->panel('MENU1', [self::photo()])->assertOk();
            $this->assertGreaterThan(30, (int) ini_get('max_execution_time'));
        } finally {
            set_time_limit((int) $limit);
        }
    }

    public function test_disabled_without_api_key(): void
    {
        config(['qr.assistant_key' => '']);
        $this->panel('MENU1', [self::photo()])->assertStatus(503)->assertJsonPath('error', fn ($e) => str_contains($e, 'ANTHROPIC_API_KEY'));
    }

    public function test_rejects_bad_files(): void
    {
        $this->panel('MENU1', [])->assertStatus(400);
        $this->panel('MENU1', [UploadedFile::fake()->createWithContent('menu.jpg', '%PDF-1.4 no es foto')])->assertStatus(400);
        $this->panel('MENU1', array_map(fn ($i) => self::photo("m{$i}.jpg"), range(1, 6)))->assertStatus(400);
        $this->assertSame([], $this->fake->sent);
    }

    public function test_per_minute_and_daily_limits(): void
    {
        for ($i = 0; $i < 3; $i++) { $this->reads(self::MENU); $this->panel('MENU1', [self::photo()])->assertOk(); }
        $this->panel('MENU1', [self::photo()])->assertStatus(429);
        $this->assertCount(3, $this->fake->sent);

        config(['qr.menu_photo_daily' => 3]);
        $this->app['cache']->store()->flush();   // pasó el minuto
        $this->panel('MENU1', [self::photo()])->assertStatus(429)->assertJsonPath('error', fn ($e) => str_contains($e, 'por día'));
        $this->assertCount(3, $this->fake->sent);
    }

    public function test_not_a_menu_and_cut_off_answers(): void
    {
        $this->reads(['sections' => [], 'warnings' => ['La foto es de un perro']]);
        $this->panel('MENU1', [self::photo()])->assertStatus(422);

        $this->app['cache']->store()->flush();
        $this->reads(self::MENU, 'max_tokens');
        $this->panel('MENU1', [self::photo()])->assertStatus(422)->assertJsonPath('error', fn ($e) => str_contains($e, 'menos hojas'));
    }
}
