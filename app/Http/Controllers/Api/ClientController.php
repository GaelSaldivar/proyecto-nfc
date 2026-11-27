<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Crypto;
use App\Support\Respond;
use App\Support\Util;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Clientes: ficha de cada negocio y su acceso único (/cliente). */
class ClientController extends Controller
{
    private function fields(array $src): array
    {
        $t = fn ($v, $max) => mb_substr(trim((string) ($v ?? '')), 0, $max);
        $c = ['name' => $t($src['name'] ?? '', 80), 'contact' => $t($src['contact'] ?? '', 80), 'whatsapp' => $t($src['whatsapp'] ?? '', 30),
            'notes' => mb_substr(trim(preg_replace('/\r\n?/', "\n", (string) ($src['notes'] ?? ''))), 0, 2000)];
        if ($c['name'] === '') return ['error' => 'Escribe el nombre del negocio.'];
        if ($c['whatsapp'] !== '' && !preg_match('/^[0-9+()\-.\s]{7,30}$/', $c['whatsapp'])) return ['error' => 'El WhatsApp no parece válido.'];
        return ['c' => $c];
    }

    private function api(object $r): array
    {
        return ['id' => $r->id, 'name' => $r->name, 'contact' => $r->contact ?: '', 'whatsapp' => $r->whatsapp ?: '', 'notes' => $r->notes ?: '', 'createdAt' => $r->created_at, 'updatedAt' => $r->updated_at,
            'portalUser' => $r->portal_user ?: '', 'portalEnabled' => (bool) $r->portal_enabled, 'portalStats' => (bool) $r->portal_stats, 'portalPwChange' => (int) $r->portal_pw_change !== 0,
            'portalPw' => Crypto::openPw($r->portal_pw), 'portalPwCustom' => Crypto::isHashedPw($r->portal_pw)];
    }

    private function find(string $id): ?object { return DB::table('clients')->where('id', $id)->first(); }

    public function index()
    {
        return Respond::json(DB::table('clients')->orderBy('name')->get()->map(fn ($r) => $this->api($r))->all());
    }

    public function store(Request $req)
    {
        $f = $this->fields($this->body($req));
        if (isset($f['error'])) return Respond::error($f['error'], 400);
        $id = Util::randomId(10);
        $t = Util::now();
        DB::table('clients')->insert(['id' => $id, ...$f['c'], 'created_at' => $t, 'updated_at' => $t]);
        Activity::log($req, 'admin', 'cliente', null, "Nuevo cliente: {$f['c']['name']}");
        return Respond::json($this->api($this->find($id)), 201);
    }

    public function update(Request $req, string $id)
    {
        $row = $this->find($id);
        if (!$row) return Respond::error('Ese cliente no existe.', 404);
        $b = $this->body($req);
        $f = $this->fields(array_merge($this->api($row), $b));
        if (isset($f['error'])) return Respond::error($f['error'], 400);
        $c = $f['c'];
        $user = $row->portal_user; $pw = $row->portal_pw; $enabled = (int) $row->portal_enabled; $stats = (int) $row->portal_stats; $pwChange = (int) ($row->portal_pw_change ?? 1);
        $changes = [];
        $taken = fn ($u) => DB::table('clients')->where('portal_user', $u)->where('id', '!=', $row->id)->exists();
        if (array_key_exists('portalUser', $b) && mb_strtolower(trim((string) $b['portalUser'])) !== $user) {
            $user = mb_strtolower(trim((string) $b['portalUser']));
            if (!preg_match('/^[a-z0-9][a-z0-9._-]{2,39}$/', $user)) return Respond::error('El usuario lleva de 3 a 40 letras, números, punto o guion, sin espacios.', 400);
            $changes[] = "usuario «{$user}»";
        }
        if (($b['portalEnabled'] ?? null) === true && !$user) {
            $user = Util::slugify($c['name']);
            while ($taken($user)) $user = substr(Util::slugify($c['name']), 0, 20) . '-' . Util::randomString(3);
        }
        if ($user && $user !== $row->portal_user && $taken($user)) return Respond::error('Ese usuario ya lo tiene otro cliente.', 409);
        if (array_key_exists('portalEnabled', $b)) { $enabled = $b['portalEnabled'] ? 1 : 0; $changes[] = $enabled ? 'acceso activado' : 'acceso desactivado'; }
        if ($enabled && !$pw) $pw = Crypto::sealPw(Util::randomEditPw());
        if (!empty($b['newPortalPw'])) { $pw = Crypto::sealPw(Util::randomEditPw()); $changes[] = 'contraseña nueva'; }
        if (array_key_exists('portalStats', $b)) { $stats = $b['portalStats'] ? 1 : 0; $changes[] = $stats ? 've sus estadísticas' : 'sin estadísticas'; }
        if (array_key_exists('portalPwChange', $b)) { $pwChange = $b['portalPwChange'] ? 1 : 0; $changes[] = $pwChange ? 'puede cambiar su contraseña' : 'no puede cambiar su contraseña'; }
        DB::table('clients')->where('id', $row->id)->update([...$c, 'portal_user' => $user ?: null, 'portal_pw' => $pw ?: null, 'portal_enabled' => $enabled,
            'portal_stats' => $stats, 'portal_pw_change' => $pwChange, 'updated_at' => Util::now()]);
        Activity::log($req, 'admin', 'cliente', null, $changes ? "Acceso de {$c['name']}: " . implode(', ', $changes) : "Editó los datos de {$c['name']}");
        return Respond::json($this->api($this->find($row->id)));
    }

    public function destroy(Request $req, string $id)
    {
        $row = $this->find($id);
        if (!$row) return Respond::error('Ese cliente no existe.', 404);
        DB::transaction(function () use ($row) {
            DB::table('qrs')->where('client_id', $row->id)->update(['client_id' => null]);
            DB::table('trash')->where('client_id', $row->id)->update(['client_id' => null]);
            DB::table('clients')->where('id', $row->id)->delete();
        });
        Activity::log($req, 'admin', 'cliente', null, "Eliminó al cliente {$row->name} (sus códigos se conservan)");
        return Respond::json(['ok' => true]);
    }

    public function assign(Request $req)
    {
        $b = $this->body($req);
        $codes = $this->validCodes($b['codes'] ?? null, PHP_INT_MAX);
        if (!$codes) return Respond::error('No elegiste ningún código.', 400);
        $client = null;
        if (($b['clientId'] ?? null) !== null) {
            $client = is_string($b['clientId']) ? DB::table('clients')->select('id', 'name')->where('id', $b['clientId'])->first() : null;
            if (!$client) return Respond::error('Ese cliente no existe.', 404);
        }
        $n = 0;
        foreach (Util::chunks($codes) as $chunk) $n += DB::table('qrs')->whereIn('code', $chunk)->update(['client_id' => $client?->id]);
        Activity::log($req, 'admin', 'asignar', count($codes) === 1 ? $codes[0] : null, $client ? count($codes) . " código(s) asignados a {$client->name}" : count($codes) . ' código(s) sin cliente');
        return Respond::json(['ok' => true, 'updated' => $n]);
    }
}
