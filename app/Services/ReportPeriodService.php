<?php

namespace App\Services;

use App\Models\Transaction;
use Carbon\Carbon;

/**
 * Choix des deux périodes du rapport hebdomadaire : semaine, mois, trimestre, année ou dates libres.
 * Une période « prête » est désignée par une clé dans l'adresse :
 * semaine 2026-12-19 (son samedi), mois 2026-12, trimestre 2026-T4, année 2026.
 */
class ReportPeriodService
{
    public const TYPES = [
        'week' => 'Semaine',
        'month' => 'Mois',
        'quarter' => 'Trimestre',
        'year' => 'Année',
        'custom' => 'Personnalisé',
    ];

    private const MONTHS = [
        1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin',
        'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre',
    ];

    /** Clé => libellé de chaque période proposée, de la plus récente à la plus ancienne. */
    public function options(): array
    {
        $first = Transaction::query()->orderBy('id')->value('created_at');
        $first = $first ? Carbon::parse($first) : now();

        $options = [];
        foreach (['week', 'month', 'quarter', 'year'] as $type) {
            // Une période de plus que les données, pour que la première ait toujours une référence.
            $oldest = $this->previousStart($type, $this->startOf($type, $first));
            for ($start = $this->startOf($type, now()); $start->gte($oldest); $start = $this->previousStart($type, $start)) {
                $options[$type][$this->key($type, $start)] = $this->label($type, $start);
            }
        }

        return $options;
    }

    /**
     * Périodes demandées dans l'adresse. Une clé absente ou inconnue prend la valeur par défaut :
     * la dernière semaine terminée (ou le mois, trimestre, année en cours), comparée à la précédente.
     */
    public function resolve(array $query, array $options): array
    {
        $hasDates = ! empty($query['start_date']) && ! empty($query['end_date']);
        $type = $query['type'] ?? null;
        if (! isset(self::TYPES[$type])) {
            // Anciens liens : seulement start_date et end_date.
            $type = $hasDates ? 'custom' : 'week';
        }

        if ($type === 'custom' && $hasDates) {
            $start = Carbon::parse($query['start_date'])->startOfDay();
            $end = Carbon::parse($query['end_date'])->endOfDay();
            $hasCompare = ! empty($query['compare_start_date']) && ! empty($query['compare_end_date']);

            return [
                'type' => 'custom',
                'period' => null,
                'compare' => null,
                'start' => $start,
                'end' => $end,
                'compare_start' => $hasCompare ? Carbon::parse($query['compare_start_date'])->startOfDay() : null,
                'compare_end' => $hasCompare ? Carbon::parse($query['compare_end_date'])->endOfDay() : null,
                'name' => null,
                'compare_name' => null,
            ];
        }

        if ($type === 'custom') {
            $type = 'week';
        }

        $keys = array_map('strval', array_keys($options[$type]));
        $period = (string) ($query['period'] ?? '');
        if (! in_array($period, $keys, true)) {
            $period = $type === 'week'
                ? now()->previous(Carbon::FRIDAY)->subDays(6)->toDateString()
                : $keys[0];
        }
        $compare = (string) ($query['compare'] ?? '');
        if (! in_array($compare, $keys, true)) {
            $compare = $this->key($type, $this->previousStart($type, $this->fromKey($type, $period)));
        }

        $start = $this->fromKey($type, $period);
        $compareStart = $this->fromKey($type, $compare);

        return [
            'type' => $type,
            'period' => $period,
            'compare' => $compare,
            'start' => $start,
            'end' => $this->endOf($type, $start),
            'compare_start' => $compareStart,
            'compare_end' => $this->endOf($type, $compareStart),
            'name' => $this->name($type, $start),
            'compare_name' => $this->name($type, $compareStart),
        ];
    }

    /** La semaine de gestion va du samedi au vendredi. */
    private function startOf(string $type, Carbon $date): Carbon
    {
        return match ($type) {
            'week' => $date->copy()->startOfWeek(Carbon::SATURDAY),
            'month' => $date->copy()->startOfMonth(),
            'quarter' => $date->copy()->startOfQuarter(),
            'year' => $date->copy()->startOfYear(),
        };
    }

    private function endOf(string $type, Carbon $start): Carbon
    {
        return match ($type) {
            'week' => $start->copy()->addDays(6)->endOfDay(),
            'month' => $start->copy()->endOfMonth(),
            'quarter' => $start->copy()->endOfQuarter(),
            'year' => $start->copy()->endOfYear(),
        };
    }

    private function previousStart(string $type, Carbon $start): Carbon
    {
        return match ($type) {
            'week' => $start->copy()->subDays(7),
            'month' => $start->copy()->subMonth(),
            'quarter' => $start->copy()->subMonths(3),
            'year' => $start->copy()->subYear(),
        };
    }

    private function key(string $type, Carbon $start): string
    {
        return match ($type) {
            'week' => $start->toDateString(),
            'month' => $start->format('Y-m'),
            'quarter' => $start->year . '-T' . $start->quarter,
            'year' => (string) $start->year,
        };
    }

    private function fromKey(string $type, string $key): Carbon
    {
        return match ($type) {
            'week' => Carbon::parse($key)->startOfDay(),
            'month' => Carbon::parse($key . '-01')->startOfDay(),
            'quarter' => Carbon::create((int) substr($key, 0, 4), ((int) substr($key, -1) - 1) * 3 + 1, 1)->startOfDay(),
            'year' => Carbon::create((int) $key, 1, 1)->startOfDay(),
        };
    }

    /** Nom court affiché devant les dates (la semaine n'a que ses dates). */
    private function name(string $type, Carbon $start): ?string
    {
        return match ($type) {
            'week' => null,
            'month' => self::MONTHS[$start->month] . ' ' . $start->year,
            'quarter' => 'Trimestre ' . $start->quarter . ' ' . $start->year,
            'year' => 'Année ' . $start->year,
        };
    }

    private function label(string $type, Carbon $start): string
    {
        $label = $this->name($type, $start)
            ?? 'Du ' . $start->format('d/m/Y') . ' au ' . $this->endOf($type, $start)->format('d/m/Y');

        return $this->endOf($type, $start)->isFuture() ? $label . ' (en cours)' : $label;
    }
}
