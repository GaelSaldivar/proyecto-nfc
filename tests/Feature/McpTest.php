<?php

namespace Tests\Feature;

use App\Mcp\Servers\QrServer;
use App\Mcp\Tools\InventarioTool;
use App\Mcp\Tools\ReporteClienteTool;
use App\Support\Crypto;
use App\Support\Inventory;
use App\Support\Report;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class McpTest extends TestCase
{
    private const MCP_SECRET = 'mcp-llave-de-prueba-0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'qr.base_url' => 'https://qr.ejemplo.com',
            'qr.session_secret' => 'secreto-de-sesion-de-prueba',
            'qr.admin_password' => 'contrasena-del-panel',
            'qr.mcp_secret' => self::MCP_SECRET,
        ]);
        // Las tablas que usa el MCP, con las mismas columnas que la migración (que solo corre en MySQL)
        Schema::create('clients', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->string('name', 120);
            $t->string('contact', 120)->nullable();
            $t->string('whatsapp', 40)->nullable();
            $t->text('notes')->nullable();
            $t->string('created_at', 30);
            $t->string('updated_at', 30);
            $t->string('portal_user', 40)->nullable();
            $t->string('portal_pw', 255)->nullable();
        });
        Schema::create('qrs', function (Blueprint $t) {
            $t->string('code', 40)->primary();
            $t->string('name', 255);
            $t->string('kind', 10)->default('url');
            $t->string('client_id', 20)->nullable();
            $t->string('edit_pw', 255)->nullable();
            $t->text('card')->nullable();
            $t->string('created_at', 30);
        });
        Schema::create('inventory_items', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->string('name', 120);
            $t->string('kind', 10)->default('placa');
            $t->integer('min_stock')->default(0);
            $t->double('unit_cost')->nullable();
            $t->text('notes')->nullable();
            $t->string('created_at', 30);
            $t->string('updated_at', 30);
        });
        Schema::create('inventory_moves', function (Blueprint $t) {
            $t->id();
            $t->string('item_id', 20);
            $t->integer('qty');
            $t->string('reason', 10);
            $t->string('client_id', 20)->nullable();
            $t->string('note', 300)->nullable();
            $t->string('at', 30);
        });
        Schema::create('login_attempts', function (Blueprint $t) {
            $t->string('ip', 100)->primary();
            $t->integer('n')->default(0);
            $t->bigInteger('until')->default(0);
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
    }

    private function client(string $id, string $name, array $extra = []): void
    {
        DB::table('clients')->insert(['id' => $id, 'name' => $name, 'created_at' => 'x', 'updated_at' => 'x', ...$extra]);
    }

    private function item(string $id, string $name, string $kind, int $min, array $moves): void
    {
        DB::table('inventory_items')->insert(['id' => $id, 'name' => $name, 'kind' => $kind, 'min_stock' => $min, 'unit_cost' => 45, 'notes' => 'proveedor', 'created_at' => 'x', 'updated_at' => 'x']);
        foreach ($moves as [$qty, $reason]) DB::table('inventory_moves')->insert(['item_id' => $id, 'qty' => $qty, 'reason' => $reason, 'at' => 'x']);
    }

    /** Todo lo que hay en la base, para comprobar que nada cambió */
    private function snapshot(): array
    {
        return array_map(fn ($t) => DB::table($t)->get()->toArray(), ['clients', 'qrs', 'inventory_items', 'inventory_moves']);
    }

    // ---------- enlace del reporte ----------

    public function test_devuelve_el_mismo_enlace_que_el_boton_reporte_del_panel(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        DB::table('qrs')->insert(['code' => 'Xy12ab', 'name' => 'Mesa', 'client_id' => 'abc123def4', 'created_at' => 'x']);
        $month = Report::prevMonth(Report::currentMonth());
        // Lo que responde /api/report-link?client=…&month=… (AdminController::reportLink)
        $panel = Crypto::reportUrl(config('qr.base_url'), 'k', 'abc123def4', $month);

        $res = QrServer::tool(ReporteClienteTool::class, ['cliente' => 'cafe penon', 'mes' => 'el mes pasado']);

        $res->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('enlace', $panel)
            ->where('enlace_pdf', $panel . '.pdf')
            ->where('mes', $month)
            ->where('cliente', ['id' => 'abc123def4', 'nombre' => 'Café Peñón'])
            ->where('codigos', 1)
            ->etc());
        // La firma del enlace es la que valida PublicController::report
        $sig = basename($panel);
        $this->assertTrue(hash_equals(Crypto::reportSig('k', 'abc123def4', $month), $sig));
    }

    public function test_entiende_octubre_y_busca_por_id(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        $res = QrServer::tool(ReporteClienteTool::class, ['cliente' => 'abc123def4', 'mes' => 'octubre de 2026']);
        $res->assertOk()->assertSee('https://qr.ejemplo.com/reporte/k/abc123def4/2026-10/');
    }

    public function test_avisa_si_el_cliente_no_tiene_codigos(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        QrServer::tool(ReporteClienteTool::class, ['cliente' => 'Café Peñón', 'mes' => '2026-10'])
            ->assertOk()->assertSee('no tiene códigos asignados');
    }

    public function test_mes_no_valido(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        QrServer::tool(ReporteClienteTool::class, ['cliente' => 'Café Peñón', 'mes' => 'frutas'])
            ->assertHasErrors(['No entendí el mes «frutas»']);
        QrServer::tool(ReporteClienteTool::class, ['cliente' => 'Café Peñón', 'mes' => '2026-13'])
            ->assertHasErrors(['No entendí el mes']);
    }

    public function test_mes_que_todavia_no_llega(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        $next = (int) substr(Report::currentMonth(), 0, 4) + 1 . '-01';
        QrServer::tool(ReporteClienteTool::class, ['cliente' => 'Café Peñón', 'mes' => $next])
            ->assertHasErrors(['todavía no existe']);
    }

    public function test_cliente_inexistente(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        QrServer::tool(ReporteClienteTool::class, ['cliente' => 'Taquería Lupita', 'mes' => 'octubre'])
            ->assertHasErrors(['No encontré ningún cliente que se llame «Taquería Lupita»']);
    }

    public function test_varios_clientes_coinciden(): void
    {
        $this->client('aaa111bbb2', 'Café Centro');
        $this->client('ccc333ddd4', 'Café Norte');
        QrServer::tool(ReporteClienteTool::class, ['cliente' => 'cafe', 'mes' => 'octubre'])
            ->assertHasErrors(['Hay varios clientes', 'Café Centro (id aaa111bbb2)', 'Café Norte (id ccc333ddd4)']);
    }

    // ---------- inventario ----------

    public function test_inventario_coincide_con_la_seccion_inventario(): void
    {
        $this->item('it00000001', 'Placa Reseñas 10×15', 'placa', 5, [[20, 'entrada'], [-16, 'entrega']]);   // 4: hay que reponer
        $this->item('it00000002', 'Chip NFC NTAG215', 'nfc', 10, [[30, 'entrada'], [-20, 'entrega']]);      // 10: en el mínimo
        $this->item('it00000003', 'Sticker', 'sticker', 0, []);                                             // sin mínimo: nunca avisa
        $this->item('it00000004', 'Placa Menú', 'placa', 3, [[50, 'entrada'], [-2, 'merma']]);              // 48: bien

        $res = QrServer::tool(InventarioTool::class);
        $res->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('por_reponer', ['Chip NFC NTAG215', 'Placa Reseñas 10×15'])
            ->where('existencia_por_tipo', ['Chip NFC' => 10, 'Placa' => 52, 'Sticker' => 0])
            ->has('materiales', 4)
            ->where('materiales.0', ['id' => 'it00000002', 'nombre' => 'Chip NFC NTAG215', 'tipo' => 'Chip NFC', 'existencia' => 10, 'minimo' => 10, 'entregados' => 20, 'reponer' => true])
            ->where('materiales.2', ['id' => 'it00000001', 'nombre' => 'Placa Reseñas 10×15', 'tipo' => 'Placa', 'existencia' => 4, 'minimo' => 5, 'entregados' => 16, 'reponer' => true])
            ->where('materiales.3.reponer', false));

        // Mismos números que la sección Inventario (InventoryController::index usa Inventory::items)
        foreach (Inventory::items() as $i) $res->assertSee('"existencia":' . $i->stock);
    }

    public function test_inventario_filtrado_por_tipo(): void
    {
        $this->item('it00000001', 'Placa Reseñas', 'placa', 5, [[20, 'entrada']]);
        $this->item('it00000002', 'Chip NFC', 'nfc', 10, [[30, 'entrada']]);
        QrServer::tool(InventarioTool::class, ['tipo' => 'nfc'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->has('materiales', 1)->where('materiales.0.nombre', 'Chip NFC')->etc());
        QrServer::tool(InventarioTool::class, ['tipo' => 'sticker'])->assertOk()->assertSee('No hay material de tipo «Sticker»');
        QrServer::tool(InventarioTool::class, ['tipo' => 'tornillos'])->assertHasErrors(['Tipo no válido']);
    }

    public function test_inventario_vacio(): void
    {
        QrServer::tool(InventarioTool::class)->assertOk()->assertSee('Todavía no hay material registrado');
    }

    // ---------- reglas de todo el MCP ----------

    public function test_nunca_devuelve_contrasenas_ni_datos_bancarios_ni_cambia_nada(): void
    {
        $this->client('abc123def4', 'Café Peñón', ['portal_user' => 'cafe', 'portal_pw' => 'enc$SECRETO-PORTAL', 'notes' => 'nota']);
        DB::table('qrs')->insert(['code' => 'Xy12ab', 'name' => 'Tarjeta', 'kind' => 'card', 'client_id' => 'abc123def4', 'edit_pw' => 'SECRETO-EDIT', 'created_at' => 'x',
            'card' => json_encode(['bankCard' => '4111111111111111', 'bankClabe' => '012345678901234567', 'bankAccount' => '9988776655', 'bankHolder' => 'Juan Titular'])]);
        $this->item('it00000001', 'Placa', 'placa', 5, [[20, 'entrada']]);
        $before = $this->snapshot();

        $responses = [
            QrServer::tool(ReporteClienteTool::class, ['cliente' => 'Café Peñón', 'mes' => 'octubre']),
            QrServer::tool(ReporteClienteTool::class, ['cliente' => 'café', 'mes' => 'frutas']),
            QrServer::tool(InventarioTool::class),
        ];
        foreach ($responses as $res) {
            $res->assertDontSee(['SECRETO', 'portal_pw', 'edit_pw', '4111111111111111', '012345678901234567', '9988776655', 'Juan Titular', 'bank', 'session', 'contrasena-del-panel', 'secreto-de-sesion']);
        }
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_todas_las_herramientas_son_de_solo_lectura(): void
    {
        foreach ([ReporteClienteTool::class, InventarioTool::class] as $class) {
            $annotations = (new $class)->toArray()['annotations'] ?? [];
            $this->assertTrue($annotations['readOnlyHint'] ?? false, "{$class} debe ser de solo lectura");
        }
    }

    // ---------- acceso por HTTP con la llave propia ----------

    private function rpc(?string $token, array $body = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
    {
        $headers = ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2025-06-18'];
        if ($token !== null) $headers['Authorization'] = "Bearer {$token}";
        return $this->withServerVariables(['HTTP_HOST' => 'localhost'])->postJson('http://localhost/mcp', $body, $headers);
    }

    public function test_http_con_la_llave_lista_las_herramientas(): void
    {
        $this->rpc(self::MCP_SECRET)->assertOk()
            ->assertJsonPath('result.tools.0.name', 'enlace_reporte_cliente')
            ->assertJsonPath('result.tools.1.name', 'inventario');
    }

    public function test_http_rechaza_sin_llave_o_con_la_contrasena_del_panel(): void
    {
        $this->rpc(null)->assertStatus(401);
        $this->rpc('contrasena-del-panel')->assertStatus(401);
        $this->rpc('secreto-de-sesion-de-prueba')->assertStatus(401);
    }

    public function test_http_bloquea_tras_varios_intentos_fallidos(): void
    {
        for ($i = 0; $i < 10; $i++) $this->rpc('mala')->assertStatus(401);
        $this->rpc(self::MCP_SECRET)->assertStatus(429);
    }

    public function test_cada_consulta_queda_en_el_registro_de_actividad(): void
    {
        $this->client('abc123def4', 'Café Peñón');
        $call = fn (string $name, array $args) => ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $args]];

        $this->rpc(self::MCP_SECRET)->assertOk();   // tools/list: no se anota
        $this->rpc(self::MCP_SECRET, $call('enlace_reporte_cliente', ['cliente' => 'Café Peñón', 'mes' => 'octubre']))->assertOk();
        $this->rpc(self::MCP_SECRET, $call('inventario', []))->assertOk();
        $this->rpc('mala', $call('inventario', []))->assertStatus(401);   // sin llave válida no se anota

        $rows = DB::table('activity')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['mcp', 'mcp'], $rows->pluck('actor')->all());
        $this->assertSame(['consulta', 'consulta'], $rows->pluck('action')->all());
        $this->assertSame('enlace_reporte_cliente · cliente: Café Peñón · mes: octubre', $rows[0]->detail);
        $this->assertSame('inventario', $rows[1]->detail);
    }

    public function test_http_apagado_si_la_llave_es_la_del_panel_o_corta(): void
    {
        config(['qr.mcp_secret' => 'contrasena-del-panel']);
        $this->rpc('contrasena-del-panel')->assertStatus(503);
        config(['qr.mcp_secret' => 'corta']);
        $this->rpc('corta')->assertStatus(503);
        config(['qr.mcp_secret' => '']);
        $this->rpc('')->assertStatus(503);
    }
}
