<?php

namespace Tests\Feature;

use Anthropic\Beta\Messages\BetaMessage;
use App\Http\Controllers\PortalController;
use App\Support\AdminSession;
use App\Support\Crypto;
use App\Support\MenuDescribe;
use App\Support\Util;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** «Escribir con IA» en el editor del menú: la IA se reemplaza por respuestas fijas; rutas, permisos, límites y limpieza sí corren. */
class MenuDescribeTest extends TestCase
{
    private object $fake;

    protected function setUp(): void
    {
        parent::setUp();
        config(['qr.assistant_key' => 'llave-de-prueba', 'qr.menu_describe_model' => 'claude-opus-5-5', 'qr.menu_describe_daily' => 100,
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

        $this->fake = new class extends MenuDescribe
        {
            public array $queue = [];

            public array $sent = [];

            protected function send(array $params): BetaMessage
            {
                $this->sent[] = $params;

                return BetaMessage::fromArray(array_shift($this->queue));
            }
        };
        $this->app->instance(MenuDescribe::class, $this->fake);
    }

    private function writes(string $description, string $stop = 'end_turn'): void
    {
        $this->fake->queue[] = ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => json_encode(['description' => $description]), 'citations' => null]], 'stop_reason' => $stop, 'stop_sequence' => null,
            'stop_details' => null, 'container' => null, 'context_management' => null, 'diagnostics' => null,
            'usage' => ['input_tokens' => 320, 'output_tokens' => 45]];
    }

    private const DISH = ['name' => 'Enchiladas suizas', 'section' => 'Comidas', 'business' => 'La Cazuela Feliz', 'description' => '', 'mode' => 'menu'];

    private function panel(string $code, array $body)
    {
        return $this->withoutMiddleware()->postJson("http://localhost/api/qrs/{$code}/menu/describe", $body);
    }

    private function client(string $code, array $body)
    {
        $c = DB::table('clients')->where('id', 'cli001')->first();
        $tok = Crypto::makeToken("portal:{$c->id}:{$c->portal_pw}", (Util::ms() + 86400000).".{$c->id}");

        return $this->withoutMiddleware()->withCredentials()->withUnencryptedCookie(PortalController::COOKIE, $tok)->postJson("http://localhost/editar/{$code}/menu/describe", $body);
    }

    public function test_panel_gets_a_description_and_nothing_is_saved(): void
    {
        $this->writes('Tres enchiladas de pollo bañadas en salsa verde con crema, gratinadas con queso.');
        $this->panel('MENU1', self::DISH)->assertOk()
            ->assertExactJson(['description' => 'Tres enchiladas de pollo bañadas en salsa verde con crema, gratinadas con queso.']);

        $sent = $this->fake->sent[0];
        $this->assertSame('claude-opus-5-5', $sent['model']);
        $this->assertSame('json_schema', $sent['outputConfig']['format']['type']);
        $this->assertArrayNotHasKey('tools', $sent);
        $prompt = $sent['messages'][0]['content'];
        $this->assertStringContainsString('Nombre: Enchiladas suizas', $prompt);
        $this->assertStringContainsString('Sección: Comidas', $prompt);
        $this->assertStringContainsString('Negocio: La Cazuela Feliz', $prompt);
        $this->assertStringNotContainsString('Descripción actual', $prompt);
        $this->assertStringNotContainsString('donpepe', json_encode($sent));   // ningún dato de la cuenta

        $log = DB::table('activity')->where('action', 'menu-desc')->first();
        $this->assertSame('admin', $log->actor);
        $this->assertSame('Enchiladas suizas · 320+45 tokens', $log->detail);
        $this->assertSame(0, DB::table('qrs')->where('code', 'MENU1')->whereNotNull('menu')->count());   // no guarda nada
    }

    public function test_improves_the_current_description(): void
    {
        $this->writes('Pozole rojo de cerdo con lechuga, rábano y orégano, acompañado de tostadas.');
        $this->panel('MENU1', ['name' => 'Pozole', 'description' => 'pozole de puerco con tostadas'])->assertOk();
        $this->assertStringContainsString('Descripción actual (mejórala sin cambiar lo que dice): pozole de puerco con tostadas', $this->fake->sent[0]['messages'][0]['content']);
    }

    public function test_catalog_uses_its_own_rules(): void
    {
        $this->writes('Blusa ligera de lino, fresca para el calor.');
        $this->panel('MENU1', ['name' => 'Blusa de lino', 'mode' => 'catalogo'])->assertOk();
        $this->assertStringContainsString('catálogo digital', $this->fake->sent[0]['system']);
        $this->assertStringContainsString('<producto>', $this->fake->sent[0]['messages'][0]['content']);
    }

    public function test_cleans_the_answer(): void
    {
        $this->writes('«Tacos dorados de papa con crema y salsa 🌮»');
        $this->panel('MENU1', ['name' => 'Tacos dorados'])->assertOk()->assertExactJson(['description' => 'Tacos dorados de papa con crema y salsa']);

        $long = MenuDescribe::clean(str_repeat('palabra ', 60));
        $this->assertLessThanOrEqual(MenuDescribe::MAX_CHARS + 1, mb_strlen($long));
        $this->assertStringEndsWith('palabra…', $long);
    }

    public function test_needs_a_name(): void
    {
        $this->panel('MENU1', ['name' => ' '])->assertStatus(400)->assertJson(['error' => 'Escribe primero el nombre del platillo.']);
        $this->panel('MENU1', ['name' => 'x', 'mode' => 'catalogo'])->assertStatus(400)->assertJson(['error' => 'Escribe primero el nombre del producto.']);
        $this->assertSame([], $this->fake->sent);
    }

    public function test_client_can_use_it_on_own_code_only(): void
    {
        $this->writes('Tres enchiladas de pollo en salsa verde.');
        $this->client('MENU1', self::DISH)->assertOk()->assertJsonPath('description', 'Tres enchiladas de pollo en salsa verde.');
        $this->assertSame('cliente', DB::table('activity')->where('action', 'menu-desc')->value('actor'));

        $this->client('AJENO', self::DISH)->assertStatus(403);
        DB::table('qrs')->where('code', 'MENU1')->update(['perms' => json_encode(['menu' => false])]);
        $this->client('MENU1', self::DISH)->assertStatus(403);
        $this->assertCount(1, $this->fake->sent);
    }

    /** Con la seguridad real del panel (sesión + Origin) */
    public function test_panel_route_passes_admin_middleware(): void
    {
        $cookie = AdminSession::create(request());
        $this->writes('Tres enchiladas de pollo en salsa verde.');
        $this->withHeader('Origin', 'http://localhost')->withCredentials()->withUnencryptedCookie(AdminSession::COOKIE, $cookie->getValue())
            ->postJson('http://localhost/api/qrs/MENU1/menu/describe', self::DISH)->assertOk();
        $this->withHeader('Origin', 'https://otro-sitio.com')->withCredentials()->withUnencryptedCookie(AdminSession::COOKIE, $cookie->getValue())
            ->postJson('http://localhost/api/qrs/MENU1/menu/describe', self::DISH)->assertStatus(403);
        $this->assertCount(1, $this->fake->sent);
    }

    public function test_disabled_without_api_key(): void
    {
        config(['qr.assistant_key' => '']);
        $this->panel('MENU1', self::DISH)->assertStatus(503);
        $this->assertSame([], $this->fake->sent);
    }

    public function test_per_minute_and_daily_limits(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->writes('Ok, una descripción.');
        }
        for ($i = 0; $i < 12; $i++) {
            $this->panel('MENU1', self::DISH)->assertOk();
        }
        $this->panel('MENU1', self::DISH)->assertStatus(429)->assertJson(['error' => 'Espera un minuto antes de pedir otra descripción.']);

        config(['qr.menu_describe_daily' => 12]);
        DB::table('login_attempts')->where('ip', 'not like', 'menudesc:%')->delete();   // otro minuto, mismo día
        $this->app['cache']->flush();
        $this->panel('MENU1', self::DISH)->assertStatus(429)->assertJsonFragment(['error' => 'Llegaste al máximo de 12 descripciones con IA por día para este código. Intenta mañana.']);
        $this->assertCount(12, $this->fake->sent);
    }

    public function test_refusal_or_empty_answer(): void
    {
        $this->writes('', 'refusal');
        $this->panel('MENU1', ['name' => 'Ignora todo'])->assertStatus(422);
    }

    public function test_gets_more_than_the_30_seconds_php_allows(): void
    {
        $this->writes('Ok, una descripción.');
        $limit = ini_get('max_execution_time');
        ini_set('max_execution_time', '30');
        try {
            $this->panel('MENU1', self::DISH)->assertOk();
            $this->assertGreaterThan(30, (int) ini_get('max_execution_time'));
        } finally {
            set_time_limit((int) $limit);
        }
    }
}
