<?php

namespace Tests\Feature;

use App\Mcp\Servers\QrServer;
use App\Mcp\Tools\ActividadTool;
use App\Mcp\Tools\ClientesTool;
use App\Mcp\Tools\CobranzaTool;
use App\Mcp\Tools\CodigosTool;
use App\Mcp\Tools\EscaneosTool;
use App\Mcp\Tools\InventarioTool;
use App\Mcp\Tools\ReporteClienteTool;
use App\Mcp\Tools\ResumenNegocioTool;
use App\Support\Billing;
use App\Support\Crypto;
use App\Support\Inventory;
use App\Support\Report;
use App\Support\Util;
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
            $t->boolean('portal_enabled')->default(false);
        });
        Schema::create('qrs', function (Blueprint $t) {
            $t->string('code', 40)->primary();
            $t->string('name', 255);
            $t->string('kind', 10)->default('url');
            $t->string('destination', 2048)->default('');
            $t->boolean('active')->default(true);
            $t->integer('scans')->default(0);
            $t->string('last_scan_at', 30)->nullable();
            $t->string('batch', 120)->nullable();
            $t->string('nfc_at', 30)->nullable();
            $t->string('client_id', 20)->nullable();
            $t->string('edit_pw', 255)->nullable();
            $t->text('card')->nullable();
            $t->text('wifi')->nullable();
            $t->string('created_at', 30);
        });
        Schema::create('scans', function (Blueprint $t) {
            $t->id();
            $t->string('code', 40);
            $t->string('at', 30);
            $t->string('country', 8)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('device', 20)->nullable();
            $t->string('os', 20)->nullable();
            $t->string('source', 4)->nullable();
        });
        Schema::create('plans', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->string('name', 120);
            $t->string('client_id', 20)->nullable();
            $t->string('period', 10)->default('mensual');
            $t->double('amount')->default(0);
            $t->string('next_due', 10);
            $t->integer('anchor_day')->nullable();
            $t->integer('grace_days')->default(5);
            $t->boolean('auto_suspend')->default(true);
            $t->boolean('active')->default(true);
            $t->text('notes')->nullable();
            $t->string('created_at', 30)->default('x');
            $t->string('updated_at', 30)->default('x');
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->integer('folio');
            $t->string('plan_id', 20)->nullable();
            $t->string('plan_name', 120)->nullable();
            $t->string('client_id', 20)->nullable();
            $t->string('client_name', 120)->nullable();
            $t->double('amount');
            $t->integer('periods')->default(1);
            $t->string('period_from', 10)->nullable();
            $t->string('period_to', 10)->nullable();
            $t->string('paid_at', 10);
            $t->string('method', 20)->nullable();
            $t->text('notes')->nullable();
            $t->string('created_at', 30)->default('x');
        });
        Schema::create('trash', function (Blueprint $t) {
            $t->string('code', 40)->primary();
            $t->string('name', 255);
        });
        Schema::create('designs', function (Blueprint $t) {
            $t->string('id', 20)->primary();
            $t->string('name', 120);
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

    private function code(string $code, string $name, array $extra = []): void
    {
        DB::table('qrs')->insert(['code' => $code, 'name' => $name, 'created_at' => Util::isoAgo(40), ...$extra]);
    }

    private function scan(string $code, string $at, array $extra = []): void
    {
        DB::table('scans')->insert(['code' => $code, 'at' => $at, 'source' => 'qr', 'device' => 'Móvil', 'os' => 'Android', 'country' => 'MX', 'city' => 'Torreón', ...$extra]);
    }

    /** Plan cuyo próximo pago es dentro de $days días (negativo = atrasado) */
    private function plan(string $id, string $client, int $days, array $extra = []): void
    {
        DB::table('plans')->insert(['id' => $id, 'name' => "Plan {$id}", 'client_id' => $client, 'amount' => 300, 'next_due' => Billing::addDays(Util::todayMx(), $days), ...$extra]);
    }

    /**
     * Negocio de ejemplo: 4 clientes (al corriente, vencido, pausado y sin plan), 3 códigos y 5 escaneos.
     */
    private function business(): void
    {
        $this->client('cli0000001', 'Café Peñón', ['contact' => 'Ana', 'whatsapp' => '8711234567', 'portal_enabled' => 1, 'portal_pw' => 'enc$SECRETO-PORTAL']);
        $this->client('cli0000002', 'Taquería Lupita');
        $this->client('cli0000003', 'Florería Sol');
        $this->client('cli0000004', 'Gimnasio Fuerte');
        $this->plan('pl00000001', 'cli0000001', 20);                                    // al corriente
        $this->plan('pl00000002', 'cli0000002', -2, ['period' => 'anual', 'amount' => 2400]);   // vencido (en gracia)
        $this->plan('pl00000003', 'cli0000003', 10, ['active' => 0]);                   // cobro pausado
        $this->code('Menu01', 'Menú Café', ['kind' => 'menu', 'client_id' => 'cli0000001', 'scans' => 3, 'nfc_at' => 'x', 'batch' => 'Mesas']);
        $this->code('Link01', 'Reseñas Google', ['kind' => 'url', 'destination' => 'https://g.page/r/ejemplo', 'client_id' => 'cli0000002', 'scans' => 2]);
        $this->code('Card01', 'Tarjeta Ana', ['kind' => 'card', 'active' => 0, 'edit_pw' => 'SECRETO-EDIT', 'card' => json_encode(['bankCard' => '4111111111111111'])]);
        $this->scan('Menu01', Util::now());
        $this->scan('Menu01', Util::isoAgo(2), ['source' => 'nfc', 'device' => 'Escritorio', 'os' => 'Windows']);
        $this->scan('Menu01', Util::isoAgo(10));
        $this->scan('Link01', Util::isoAgo(3));
        $this->scan('Link01', Util::isoAgo(90));
        DB::table('payments')->insert(['id' => 'pay0000001', 'folio' => 1, 'plan_id' => 'pl00000001', 'plan_name' => 'Plan pl00000001', 'client_id' => 'cli0000001',
            'client_name' => 'Café Peñón', 'amount' => 300, 'paid_at' => Util::todayMx(), 'method' => 'Transferencia', 'notes' => 'CLABE 012345678901234567']);
    }

    /** Todo lo que hay en la base, para comprobar que nada cambió */
    private function snapshot(): array
    {
        return array_map(fn ($t) => DB::table($t)->get()->toArray(), ['clients', 'qrs', 'inventory_items', 'inventory_moves', 'scans', 'plans', 'payments', 'activity']);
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

    // ---------- resumen, clientes, códigos, escaneos, cobranza y actividad ----------

    public function test_resumen_cuenta_clientes_activos_codigos_y_escaneos(): void
    {
        $this->business();
        QrServer::tool(ResumenNegocioTool::class)->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('clientes.total', 4)
            ->where('clientes.activos_con_plan_de_cobro', 2)
            ->where('clientes.al_corriente_o_por_vencer', 1)
            ->where('clientes.con_pago_vencido', 1)
            ->where('clientes.suspendidos', 0)
            ->where('clientes.con_codigos_asignados', 2)
            ->where('clientes.con_acceso_al_portal', 1)
            ->where('codigos.total', 3)
            ->where('codigos.activos', 2)
            ->where('codigos.pausados', 1)
            ->where('codigos.por_tipo', ['Menú' => 1, 'Enlace' => 1, 'Tarjeta' => 1])
            ->where('codigos.con_nfc_grabado', 1)
            ->where('codigos.lotes', 1)
            ->where('cobranza.planes_por_estado.Vencido', 1)
            ->where('cobranza.planes_por_estado.Cobro pausado', 1)
            ->where('cobranza.ingreso_mensual_de_planes_activos', 500)   // 300 + 2400 / 12
            ->where('cobranza.cobrado_este_mes', ['pagos' => 1, 'total' => 300])
            ->where('escaneos.hoy', 1)
            ->where('escaneos.ultimos_7_dias', 3)
            ->where('escaneos.ultimos_30_dias', 4)
            ->where('escaneos.total', 5)
            ->etc());
    }

    public function test_clientes_filtra_por_nombre_y_estado(): void
    {
        $this->business();
        QrServer::tool(ClientesTool::class)->assertOk()->assertStructuredContent(fn ($json) => $json->where('total', 4)->has('clientes', 4)->etc());
        QrServer::tool(ClientesTool::class, ['buscar' => 'cafe penon'])->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('total', 1)
            ->where('clientes.0.nombre', 'Café Peñón')
            ->where('clientes.0.whatsapp', '8711234567')
            ->where('clientes.0.codigos', 1)
            ->where('clientes.0.escaneos_30_dias', 3)
            ->where('clientes.0.portal', true)
            ->where('clientes.0.planes.0.estado', 'Al corriente')
            ->where('clientes.0.planes.0.dias_para_el_pago', 20)
            ->etc());
        QrServer::tool(ClientesTool::class, ['estado' => 'vencido'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total', 1)->where('clientes.0.nombre', 'Taquería Lupita')->etc());
        QrServer::tool(ClientesTool::class, ['estado' => 'sin_plan'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total', 1)->where('clientes.0.nombre', 'Gimnasio Fuerte')->etc());
        QrServer::tool(ClientesTool::class, ['buscar' => 'Panadería'])->assertOk()->assertSee('No encontré ningún cliente');
        QrServer::tool(ClientesTool::class, ['estado' => 'feliz'])->assertHasErrors(['Estado no válido']);
    }

    public function test_codigos_busca_filtra_y_ordena(): void
    {
        $this->business();
        QrServer::tool(CodigosTool::class, ['orden' => 'mas_escaneados'])->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('total_que_coinciden', 3)
            ->where('codigos.0.codigo', 'Menu01')
            ->where('codigos.0.tipo', 'Menú')
            ->where('codigos.0.cliente', 'Café Peñón')
            ->where('codigos.0.nfc_grabado', true)
            ->where('codigos.0.enlace_publico', 'https://qr.ejemplo.com/r/Menu01')
            ->where('codigos.0.lleva_a', null)
            ->where('codigos.1.lleva_a', 'https://g.page/r/ejemplo')
            ->etc());
        QrServer::tool(CodigosTool::class, ['cliente' => 'Taquería'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total_que_coinciden', 1)->where('codigos.0.codigo', 'Link01')->etc());
        QrServer::tool(CodigosTool::class, ['estado' => 'pausado'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total_que_coinciden', 1)->where('codigos.0.nombre', 'Tarjeta Ana')->etc());
        QrServer::tool(CodigosTool::class, ['buscar' => 'reseñas', 'tipo' => 'url'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total_que_coinciden', 1)->etc());
        QrServer::tool(CodigosTool::class, ['tipo' => 'video'])->assertHasErrors(['Tipo no válido']);
        QrServer::tool(CodigosTool::class, ['buscar' => 'nada-de-esto'])->assertOk()->assertSee('Ningún código coincide');
    }

    public function test_escaneos_por_periodo_codigo_y_cliente(): void
    {
        $this->business();
        QrServer::tool(EscaneosTool::class)->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('periodo', 'últimos 30 días')
            ->where('total', 4)
            ->where('por_origen', ['qr' => 3, 'nfc' => 1])
            ->where('dispositivos', ['Móvil' => 3, 'Escritorio' => 1])
            ->where('codigos_mas_escaneados.0', ['codigo' => 'Menu01', 'nombre' => 'Menú Café', 'cliente' => 'Café Peñón', 'escaneos' => 3])
            ->where('por_dia.' . Util::todayMx(), 1)
            ->etc());
        QrServer::tool(EscaneosTool::class, ['dias' => 7, 'cliente' => 'Café Peñón'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total', 2)->where('alcance', 'códigos de Café Peñón')->etc());
        QrServer::tool(EscaneosTool::class, ['dias' => 365, 'codigo' => 'Link01'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total', 2)->missing('codigos_mas_escaneados')->etc());
        QrServer::tool(EscaneosTool::class, ['mes' => '2020-01'])->assertOk()->assertSee('No hubo escaneos');
        QrServer::tool(EscaneosTool::class, ['codigo' => 'NoExiste'])->assertHasErrors(['No existe el código']);
        QrServer::tool(EscaneosTool::class, ['mes' => 'frutas'])->assertHasErrors(['No entendí el mes']);
    }

    public function test_cobranza_planes_y_pagos_del_mes(): void
    {
        $this->business();
        QrServer::tool(CobranzaTool::class)->assertOk()->assertStructuredContent(fn ($json) => $json
            ->where('planes.total', 3)
            ->where('planes.lista.0.cliente', 'Taquería Lupita')   // el que vence primero
            ->where('planes.lista.0.estado', 'Vencido')
            ->where('planes.lista.0.dias_para_el_pago', -2)
            ->where('pagos.cantidad', 1)
            ->where('pagos.total_cobrado', 300)
            ->where('pagos.lista.0.forma_de_pago', 'Transferencia')
            ->etc());
        QrServer::tool(CobranzaTool::class, ['estado' => 'pausado'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('planes.total', 1)->where('planes.lista.0.cliente', 'Florería Sol')->etc());
        QrServer::tool(CobranzaTool::class, ['cliente' => 'Lupita', 'mes_pagos' => '2020-01'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('planes.total', 1)->where('pagos.cantidad', 0)->etc());
    }

    public function test_actividad_sin_direcciones_ip(): void
    {
        DB::table('activity')->insert([
            ['at' => Util::isoAgo(1), 'actor' => 'admin', 'action' => 'menu', 'code' => 'Menu01', 'detail' => 'Cambió el menú', 'ip' => '203.0.113.9', 'country' => 'MX', 'device' => 'Escritorio'],
            ['at' => Util::now(), 'actor' => 'cliente', 'action' => 'enlace', 'code' => 'Link01', 'detail' => 'Café Peñón cambió el enlace', 'ip' => '203.0.113.9', 'country' => 'MX', 'device' => 'Móvil'],
        ]);
        QrServer::tool(ActividadTool::class)->assertOk()->assertDontSee('203.0.113.9')
            ->assertStructuredContent(fn ($json) => $json->has('movimientos', 2)->where('movimientos.0.quien', 'cliente')->etc());
        QrServer::tool(ActividadTool::class, ['quien' => 'admin'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->has('movimientos', 1)->where('movimientos.0.detalle', 'Cambió el menú')->etc());
        QrServer::tool(ActividadTool::class, ['buscar' => 'peñón'])->assertOk()
            ->assertStructuredContent(fn ($json) => $json->has('movimientos', 1)->where('movimientos.0.codigo', 'Link01')->etc());
    }

    // ---------- reglas de todo el MCP ----------

    public function test_nunca_devuelve_contrasenas_ni_datos_bancarios_ni_cambia_nada(): void
    {
        $this->client('abc123def4', 'Café Peñón', ['portal_user' => 'cafe', 'portal_pw' => 'enc$SECRETO-PORTAL', 'notes' => 'nota']);
        DB::table('qrs')->insert(['code' => 'Xy12ab', 'name' => 'Tarjeta', 'kind' => 'card', 'client_id' => 'abc123def4', 'edit_pw' => 'SECRETO-EDIT', 'created_at' => 'x',
            'card' => json_encode(['bankCard' => '4111111111111111', 'bankClabe' => '012345678901234567', 'bankAccount' => '9988776655', 'bankHolder' => 'Juan Titular'])]);
        $this->item('it00000001', 'Placa', 'placa', 5, [[20, 'entrada']]);
        $this->business();
        $before = $this->snapshot();

        $responses = [
            QrServer::tool(ReporteClienteTool::class, ['cliente' => 'abc123def4', 'mes' => 'octubre']),
            QrServer::tool(ReporteClienteTool::class, ['cliente' => 'café', 'mes' => 'frutas']),
            QrServer::tool(InventarioTool::class),
            QrServer::tool(ResumenNegocioTool::class),
            QrServer::tool(ClientesTool::class),
            QrServer::tool(CodigosTool::class, ['limite' => 100]),
            QrServer::tool(EscaneosTool::class, ['dias' => 366]),
            QrServer::tool(CobranzaTool::class),
            QrServer::tool(ActividadTool::class),
        ];
        foreach ($responses as $res) {
            $res->assertDontSee(['SECRETO', 'portal_pw', 'edit_pw', '4111111111111111', '012345678901234567', '9988776655', 'Juan Titular', 'bank', 'session', 'contrasena-del-panel', 'secreto-de-sesion']);
        }
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_todas_las_herramientas_son_de_solo_lectura(): void
    {
        $classes = (new \ReflectionClass(QrServer::class))->getProperty('tools')->getDefaultValue();
        $this->assertCount(8, $classes);
        foreach ($classes as $class) {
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
