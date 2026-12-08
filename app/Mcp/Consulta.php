<?php

namespace App\Mcp;

use App\Mcp\Tools\ReporteClienteTool;
use App\Support\Billing;
use App\Support\Report;
use App\Support\Util;

/**
 * Piezas comunes de las herramientas de consulta del MCP (y del Asistente): periodos, fechas de México y etiquetas.
 * Nada de aquí escribe en la base.
 */
class Consulta
{
    public const MAX_DAYS = 366;

    /** Fecha de México (AAAA-MM-DD) de un instante ISO en UTC */
    public static function mxDate(?string $iso): ?string
    {
        $ms = Util::parseIso($iso);

        return $ms === null ? null : gmdate('Y-m-d', intdiv($ms, 1000) - 6 * 3600);
    }

    /** Fecha y hora de México legibles: «8 dic 2026, 14:05» */
    public static function mxDateTime(?string $iso): ?string
    {
        $ms = Util::parseIso($iso);
        if ($ms === null) {
            return null;
        }
        $t = intdiv($ms, 1000) - 6 * 3600;

        return Billing::fmtDay(gmdate('Y-m-d', $t)).', '.gmdate('H:i', $t);
    }

    /**
     * Periodo a consultar: un mes («octubre», «el mes pasado», «2026-10») o los últimos N días (30 si no se dice).
     *
     * @return array{from: string, to: string, label: string}|array{error: string}
     */
    public static function period(mixed $month, mixed $days): array
    {
        if (is_string($month) && trim($month) !== '') {
            $m = Report::parseMonth($month);
            if (! $m) {
                return ['error' => "No entendí el mes «{$month}». Escríbelo como «octubre», «el mes pasado» o «2026-10»."];
            }
            [$from, $to] = Report::monthRange($m);

            return ['from' => $from, 'to' => $to, 'label' => Report::monthLabel($m).($m === Report::currentMonth() ? ' (en curso)' : '')];
        }
        $n = is_numeric($days) ? (int) $days : 30;
        if ($n < 1 || $n > self::MAX_DAYS) {
            return ['error' => 'Los días van de 1 a '.self::MAX_DAYS.'.'];
        }

        return ['from' => Util::isoAgo($n), 'to' => Util::now(), 'label' => $n === 1 ? 'últimas 24 horas' : "últimos {$n} días"];
    }

    /** Inicio del día de hoy en México, en ISO UTC (para «hoy») */
    public static function todayStart(): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', Util::todayMx()));

        return Util::now(gmmktime(6, 0, 0, $m, $d, $y));
    }

    public static function kindLabel(?string $kind): string
    {
        return Report::KIND[$kind ?? 'empty'] ?? (string) $kind;
    }

    public static function statusLabel(string $key): string
    {
        return Billing::STATUS[$key] ?? $key;
    }

    /**
     * Un solo cliente por nombre o id, o el texto del error (ninguno / varios).
     *
     * @return object{id: string, name: string}|string
     */
    public static function oneClient(string $query): object|string
    {
        $found = ReporteClienteTool::findClients(trim($query));
        if (! $found) {
            return "No encontré ningún cliente que se llame «{$query}».";
        }
        if (count($found) > 1) {
            return "Hay varios clientes que coinciden con «{$query}»; dime cuál (puedes usar el id):\n"
                .implode("\n", array_map(fn ($c) => "- {$c->name} (id {$c->id})", array_slice($found, 0, 10)));
        }

        return $found[0];
    }

    /** Texto con comodines escapados para LIKE */
    public static function like(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }

    /** Monto mensual equivalente de un plan (los anuales se dividen entre 12) */
    public static function monthly(object $plan): float
    {
        return round((float) $plan->amount / ($plan->period === 'anual' ? 12 : 1), 2);
    }
}
