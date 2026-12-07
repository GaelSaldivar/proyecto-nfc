<?php

namespace Tests\Unit;

use App\Support\Menu;
use App\Support\MenuDraft;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Limpieza del borrador de «Menú desde foto» (#9) */
class MenuDraftTest extends TestCase
{
    public static function prices(): array
    {
        return [
            [120, 120], [89.5, 89.5], ['120', 120], ['$120.00', 120], ['$ 120 MXN', 120], ['120 pesos', 120],
            ['120,50', 120.5], ['120.5', 120.5], ['1,500', 1500], ['1.500', 1500], ['$12,500.00', null],
            ['', null], ['consultar', null], ['-5', null], [null, null], [-3, null], ['45 / 70', null],
        ];
    }

    #[DataProvider('prices')]
    public function test_price_normalization(mixed $in, int|float|null $out): void
    {
        $this->assertSame($out, MenuDraft::price($in));
    }

    private static function item(string $name, mixed $price = null, array $extra = []): array
    {
        return ['name' => $name, 'description' => '', 'price' => $price, 'variants' => [], 'tags' => [], ...$extra];
    }

    public function test_merges_sections_and_dedupes_items(): void
    {
        $r = MenuDraft::clean(['sections' => [
            ['name' => 'Tacos', 'description' => '', 'items' => [self::item('Taco de Pastor'), self::item('Taco de suadero', '25')]],
            ['name' => 'Vacía', 'description' => '', 'items' => []],
            ['name' => 'TACOS', 'description' => 'Hechos a mano', 'items' => [self::item('taco de pastor', '$22'), self::item('Gringa', 60)]],
            ['name' => '', 'description' => '', 'items' => [self::item('Sin sección', 10)]],
        ]]);

        $this->assertSame(['Tacos', 'Platillos'], array_column($r['sections'], 'name'));
        $tacos = $r['sections'][0]['items'];
        $this->assertSame(['Taco de Pastor', 'Taco de suadero', 'Gringa'], array_column($tacos, 'name'));
        $this->assertSame(22, $tacos[0]['price']);   // el repetido completó el precio que faltaba
        $this->assertSame(4, $r['count']);
    }

    public function test_variants_need_a_price_and_split_sizes(): void
    {
        $r = MenuDraft::clean(['sections' => [['name' => 'Bebidas', 'description' => '', 'items' => [
            self::item('Agua', null, ['variants' => [['label' => 'Chica', 'price' => '20'], ['label' => 'Grande', 'price' => null]]]),
            self::item('Café', '30 / 45', ['description' => 'Chico / Grande']),
            self::item('Refresco', null, ['tags' => ['vegano', 'inventada', 'vegano']]),
        ]]]]);

        [$agua, $cafe, $ref] = $r['sections'][0]['items'];
        $this->assertSame([['label' => 'Chica', 'price' => 20]], $agua['variants']);
        $this->assertContains('No se leyó el precio de «Agua · Grande».', $r['warnings']);
        $this->assertSame([['label' => 'Chico', 'price' => 30], ['label' => 'Grande', 'price' => 45]], $cafe['variants']);
        $this->assertNull($cafe['price']);
        $this->assertSame(['vegano'], $ref['tags']);
        $this->assertNull($ref['price']);
    }

    public function test_truncates_long_texts(): void
    {
        $r = MenuDraft::clean(['sections' => [['name' => str_repeat('S', 90), 'description' => str_repeat('d', 300), 'items' => [
            self::item(str_repeat('N', 120), 10, ['description' => str_repeat('x', 600)]),
        ]]]]);
        $s = $r['sections'][0];
        $this->assertSame(60, mb_strlen($s['name']));
        $this->assertSame(80, mb_strlen($s['items'][0]['name']));
        $this->assertLessThanOrEqual(400, mb_strlen($s['items'][0]['description']));
    }

    public function test_enforces_menu_limits_with_warning(): void
    {
        $L = Menu::LIMITS;
        $big = array_map(fn ($i) => self::item("Platillo {$i}", 10), range(1, $L['items'] + 20));
        $r = MenuDraft::clean(['sections' => [['name' => 'Todo', 'description' => '', 'items' => $big]]]);
        $this->assertCount($L['items'], $r['sections'][0]['items']);
        $this->assertStringContainsString('se dejaron fuera 20', implode(' ', $r['warnings']));

        $sections = array_map(fn ($i) => ['name' => "Sección {$i}", 'description' => '', 'items' => [self::item('Uno', 1)]], range(1, $L['sections'] + 5));
        $this->assertCount($L['sections'], MenuDraft::clean(['sections' => $sections])['sections']);
    }

    public function test_empty_or_not_a_menu_is_an_error(): void
    {
        $this->assertArrayHasKey('error', MenuDraft::clean(['sections' => []]));
        $this->assertArrayHasKey('error', MenuDraft::clean(['sections' => [['name' => 'X', 'items' => [['name' => '  ']]]]]));
        $this->assertStringContainsString('productos', MenuDraft::clean([], 'catalogo')['error']);
    }
}
