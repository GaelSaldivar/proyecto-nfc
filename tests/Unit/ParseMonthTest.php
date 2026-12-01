<?php

namespace Tests\Unit;

use App\Support\Report;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ParseMonthTest extends TestCase
{
    /** Hoy es diciembre de 2026 en todos los casos */
    private const NOW = '2026-12';

    public static function validos(): array
    {
        return [
            'nombre' => ['octubre', '2026-10'],
            'mayúsculas y espacios' => ['  OCTUBRE ', '2026-10'],
            'abreviado' => ['oct', '2026-10'],
            'con año' => ['octubre de 2025', '2025-10'],
            'con año sin «de»' => ['octubre 2025', '2025-10'],
            'año pasado' => ['octubre del año pasado', '2025-10'],
            'mes de' => ['el mes de octubre', '2026-10'],
            'setiembre' => ['setiembre', '2026-09'],
            'acentos raros' => ['Septiémbre', '2026-09'],
            'mes en curso' => ['diciembre', '2026-12'],
            'diciembre pasado' => ['diciembre pasado', '2025-12'],
            'este mes' => ['este mes', '2026-12'],
            'mes pasado' => ['el mes pasado', '2026-11'],
            'mes anterior' => ['mes anterior', '2026-11'],
            'antepasado' => ['el mes antepasado', '2026-10'],
            'hace 3 meses' => ['hace 3 meses', '2026-09'],
            'hace dos meses' => ['hace dos meses', '2026-10'],
            'AAAA-MM' => ['2026-10', '2026-10'],
            'AAAA-M' => ['2026-3', '2026-03'],
            'MM/AAAA' => ['10/2025', '2025-10'],
        ];
    }

    #[DataProvider('validos')]
    public function test_mes_valido(string $texto, string $esperado): void
    {
        $this->assertSame($esperado, Report::parseMonth($texto, self::NOW));
    }

    public function test_enero_pasa_al_anio_anterior(): void
    {
        $this->assertSame('2025-12', Report::parseMonth('el mes pasado', '2026-01'));
        $this->assertSame('2025-10', Report::parseMonth('octubre', '2026-01'));
    }

    public static function invalidos(): array
    {
        return [[''], ['   '], ['frutas'], ['octubrisimo'], ['ma'], ['2026-13'], ['2026-00'], ['13/2026'], ['1999-10'], ['octubre de 1999'], ['octubre 20255'], ['el mes que viene'], [str_repeat('octubre ', 20)]];
    }

    #[DataProvider('invalidos')]
    public function test_mes_no_valido(string $texto): void
    {
        $this->assertNull(Report::parseMonth($texto, self::NOW));
    }
}
