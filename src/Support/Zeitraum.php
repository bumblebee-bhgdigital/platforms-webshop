<?php

namespace Platform\Webshop\Support;

/**
 * Die Zeiträume der Auswertungen – dieselben wie in PausePlus (Kopie, damit
 * der Webshop für sich steht). Wer zwischen den Modulen wechselt, findet
 * dieselbe Leiste.
 *
 * „Alles“ liegt nicht hier: Das beantwortet jede Seite selbst.
 */
final class Zeitraum
{
    /**
     * Die Zeiträume, die jede Auswertung anbieten kann.
     *
     * Reihenfolge = Reihenfolge in der Leiste, von kurz nach lang.
     *
     * @return array<string, string>
     */
    public static function beschriftungen(): array
    {
        return [
            'last_week'  => 'Letzte Woche',
            'month'      => 'Dieser Monat',
            'last_month' => 'Letzter Monat',
            'quarter'    => 'Dieses Quartal',
            'year'       => 'Dieses Jahr',
            'last_year'  => 'Letztes Jahr',
        ];
    }

    /**
     * Von–bis für einen Zeitraum, oder null für einen, den es hier nicht gibt.
     *
     * Null statt eines Ersatzwerts: Wer „Alles" oder etwas Eigenes meint,
     * soll es selbst beantworten und nicht stillschweigend „dieses Jahr"
     * bekommen.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function spanne(string $preset): ?array
    {
        return match ($preset) {
            'last_week'  => [
                now()->subWeek()->startOfWeek()->toDateString(),
                now()->subWeek()->endOfWeek()->toDateString(),
            ],
            'month'      => [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()],
            'last_month' => [
                now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                now()->subMonthNoOverflow()->endOfMonth()->toDateString(),
            ],
            'quarter'    => [now()->startOfQuarter()->toDateString(), now()->endOfQuarter()->toDateString()],
            'year'       => [now()->startOfYear()->toDateString(), now()->endOfYear()->toDateString()],
            'last_year'  => [
                now()->subYear()->startOfYear()->toDateString(),
                now()->subYear()->endOfYear()->toDateString(),
            ],
            default      => null,
        };
    }
}
