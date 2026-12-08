<?php

namespace App\Services;

use App\Enums\TypeOperation;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;

class TresorerieService
{
    /**
     * Limite maximale SQL DECIMAL(10,2) exprimée en centimes entiers (99 999 999,99 €).
     */
    public const MAX_AMOUNT_CENTS = 9_999_999_999;

    /**
     * @var array<int, string>
     */
    private const FRENCH_SHORT_MONTHS = [
        1 => 'Janv.',
        2 => 'Févr.',
        3 => 'Mars',
        4 => 'Avr.',
        5 => 'Mai',
        6 => 'Juin',
        7 => 'Juil.',
        8 => 'Août',
        9 => 'Sept.',
        10 => 'Oct.',
        11 => 'Nov.',
        12 => 'Déc.',
    ];

    /**
     * @var array<int, string>
     */
    private const FRENCH_FULL_MONTHS = [
        1 => 'Janvier',
        2 => 'Février',
        3 => 'Mars',
        4 => 'Avril',
        5 => 'Mai',
        6 => 'Juin',
        7 => 'Juillet',
        8 => 'Août',
        9 => 'Septembre',
        10 => 'Octobre',
        11 => 'Novembre',
        12 => 'Décembre',
    ];

    /**
     * Normalise une entrée brute de montant en chaîne décimale sans multiplication par float.
     */
    public static function normalizeAmountInput(mixed $raw): mixed
    {
        if (is_int($raw)) {
            return (string) $raw;
        }

        if (is_string($raw)) {
            $cleaned = trim(str_replace(["\u{00A0}", "\u{202F}", ' '], '', $raw));

            return str_replace(',', '.', $cleaned);
        }

        if (is_float($raw) && is_finite($raw)) {
            $formatted = rtrim(rtrim(sprintf('%.10F', $raw), '0'), '.');

            return $formatted === '-0' ? '0' : $formatted;
        }

        return $raw;
    }

    /**
     * Convertit une chaîne décimale exacte (ex: "123.45", "-150.75") en centimes entiers PHP.
     * Aucun calcul en virgule flottante n'est utilisé.
     */
    public static function decimalStringToCents(string $value): int
    {
        $trimmed = trim($value);
        $negative = false;

        if (str_starts_with($trimmed, '-')) {
            $negative = true;
            $trimmed = substr($trimmed, 1);
        } elseif (str_starts_with($trimmed, '+')) {
            $trimmed = substr($trimmed, 1);
        }

        if (! preg_match('/^(\d+)(?:\.(\d{1,2}))?$/', $trimmed, $matches)) {
            throw new \InvalidArgumentException("Format décimal invalide : {$value}");
        }

        $unitsStr = ltrim($matches[1], '0');
        $unitsInt = $unitsStr === '' ? 0 : (int) $unitsStr;
        $fractionRaw = $matches[2] ?? '';
        $fractionPadded = str_pad($fractionRaw, 2, '0', STR_PAD_RIGHT);
        $cents = ($unitsInt * 100) + (int) $fractionPadded;

        return $negative ? -$cents : $cents;
    }

    /**
     * Formate un entier en centimes vers une chaîne décimale exacte à 2 décimales ("0.30", "-150.75").
     */
    public static function centsToDecimalString(int $cents): string
    {
        $negative = $cents < 0;
        $abs = $negative ? -$cents : $cents;
        $units = intdiv($abs, 100);
        $remainder = $abs % 100;

        return ($negative ? '-' : '').$units.'.'.str_pad((string) $remainder, 2, '0', STR_PAD_LEFT);
    }

    /**
     * Extrait les centimes entiers d'une opération sans calcul float.
     * Sous MySQL 8.4, getRawOriginal('montant') retourne la chaîne DECIMAL(10,2) exacte.
     */
    public static function extractOperationCents(OperationFinanciere $operation): int
    {
        $raw = $operation->getRawOriginal('montant');

        if (is_string($raw) && preg_match('/^\d+(?:\.\d{1,2})?$/', trim($raw))) {
            return self::decimalStringToCents($raw);
        }

        if (is_int($raw)) {
            return $raw * 100;
        }

        $normalized = self::normalizeAmountInput($operation->montant);

        return self::decimalStringToCents((string) $normalized);
    }

    /**
     * Retourne la liste filtrée ainsi que la synthèse globale exacte, les agrégats mensuels et les périodes.
     *
     * @return array{
     *     operations: Collection<int, OperationFinanciere>,
     *     synthese: array<string, mixed>,
     *     mensuel: list<array<string, mixed>>,
     *     periodes: list<array<string, string>>,
     *     filtered_count: int
     * }
     */
    public function overview(
        ?string $search = null,
        ?string $type = null,
        ?string $period = null,
    ): array {
        $allOperations = OperationFinanciere::query()
            ->orderByDesc('date_operation')
            ->orderByDesc('id')
            ->get();

        $aggregates = $this->computeAggregatesFromCollection($allOperations);

        $filteredQuery = OperationFinanciere::query()
            ->with('utilisateur')
            ->orderByDesc('date_operation')
            ->orderByDesc('id');

        $cleanType = mb_strtoupper(trim((string) ($type ?? '')));
        if (in_array($cleanType, [TypeOperation::RECETTE->value, TypeOperation::DEPENSE->value], true)) {
            $filteredQuery->where('type_operation', $cleanType);
        }

        $cleanPeriod = trim((string) ($period ?? ''));
        if ($cleanPeriod !== '' && preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $cleanPeriod, $matches)) {
            $startOfMonth = Carbon::createFromDate((int) $matches[1], (int) $matches[2], 1)->format('Y-m-d');
            $endOfMonth = Carbon::createFromDate((int) $matches[1], (int) $matches[2], 1)->endOfMonth()->format('Y-m-d');
            $filteredQuery->whereBetween('date_operation', [$startOfMonth, $endOfMonth]);
        }

        $cleanSearch = trim((string) ($search ?? ''));
        if ($cleanSearch !== '') {
            $like = '%'.$cleanSearch.'%';
            $filteredQuery->where(function ($subQuery) use ($like): void {
                $subQuery
                    ->where('description', 'like', $like)
                    ->orWhere('categorie', 'like', $like)
                    ->orWhere('note', 'like', $like)
                    ->orWhere('justificatif', 'like', $like)
                    ->orWhere('type_operation', 'like', $like);
            });
        }

        $filteredOperations = $filteredQuery->get();

        return [
            'operations' => $filteredOperations,
            'synthese' => $aggregates['synthese'],
            'mensuel' => $aggregates['mensuel'],
            'periodes' => $aggregates['periodes'],
            'filtered_count' => $filteredOperations->count(),
        ];
    }

    /**
     * Calcule la synthèse globale, les agrégats mensuels et les périodes sur toutes les opérations en base.
     *
     * @return array{
     *     synthese: array<string, mixed>,
     *     mensuel: list<array<string, mixed>>,
     *     periodes: list<array<string, string>>
     * }
     */
    public function computeGlobalAggregates(): array
    {
        $allOperations = OperationFinanciere::query()
            ->orderByDesc('date_operation')
            ->orderByDesc('id')
            ->get();

        return $this->computeAggregatesFromCollection($allOperations);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Utilisateur $author, array $data): OperationFinanciere
    {
        $cents = self::decimalStringToCents((string) $data['montant']);
        $normalizedAmount = self::centsToDecimalString($cents);

        $operation = OperationFinanciere::query()->create([
            'type_operation' => TypeOperation::from((string) $data['type_operation']),
            'description' => trim((string) $data['description']),
            'categorie' => trim((string) $data['categorie']),
            'montant' => $normalizedAmount,
            'date_operation' => (string) $data['date_operation'],
            'note' => isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null,
            'justificatif' => isset($data['justificatif']) && trim((string) $data['justificatif']) !== ''
                ? trim((string) $data['justificatif'])
                : null,
            'utilisateur_id' => $author->id,
        ]);

        return $operation->load('utilisateur');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(OperationFinanciere $operation, array $data): OperationFinanciere
    {
        $cents = self::decimalStringToCents((string) $data['montant']);
        $normalizedAmount = self::centsToDecimalString($cents);

        // utilisateur_id est strictement immuable après création
        $operation->fill([
            'type_operation' => TypeOperation::from((string) $data['type_operation']),
            'description' => trim((string) $data['description']),
            'categorie' => trim((string) $data['categorie']),
            'montant' => $normalizedAmount,
            'date_operation' => (string) $data['date_operation'],
            'note' => isset($data['note']) && trim((string) $data['note']) !== ''
                ? trim((string) $data['note'])
                : null,
            'justificatif' => isset($data['justificatif']) && trim((string) $data['justificatif']) !== ''
                ? trim((string) $data['justificatif'])
                : null,
        ]);
        $operation->save();

        return $operation->fresh(['utilisateur']);
    }

    public function delete(OperationFinanciere $operation): void
    {
        $operation->delete();
    }

    /**
     * @param  Collection<int, OperationFinanciere>  $allOperations
     * @return array{
     *     synthese: array<string, mixed>,
     *     mensuel: list<array<string, mixed>>,
     *     periodes: list<array<string, string>>
     * }
     */
    private function computeAggregatesFromCollection(Collection $allOperations): array
    {
        $totalRecettesCents = 0;
        $totalDepensesCents = 0;
        $recettesCount = 0;
        $depensesCount = 0;

        $premiereDate = null;
        $derniereDate = null;

        /** @var array<string, array{recettes: int, depenses: int}> $monthlyBuckets */
        $monthlyBuckets = [];
        /** @var array<string, bool> $yearsSeen */
        $yearsSeen = [];

        foreach ($allOperations as $operation) {
            $cents = self::extractOperationCents($operation);
            $dateIso = $operation->date_operation?->format('Y-m-d');
            $monthKey = $dateIso !== null ? substr($dateIso, 0, 7) : null;

            if ($dateIso !== null) {
                if ($premiereDate === null || $dateIso < $premiereDate) {
                    $premiereDate = $dateIso;
                }
                if ($derniereDate === null || $dateIso > $derniereDate) {
                    $derniereDate = $dateIso;
                }
            }

            if ($monthKey !== null) {
                $yearsSeen[substr($monthKey, 0, 4)] = true;
                if (! isset($monthlyBuckets[$monthKey])) {
                    $monthlyBuckets[$monthKey] = [
                        'recettes' => 0,
                        'depenses' => 0,
                    ];
                }
            }

            if ($operation->type_operation === TypeOperation::RECETTE) {
                $totalRecettesCents += $cents;
                $recettesCount++;
                if ($monthKey !== null) {
                    $monthlyBuckets[$monthKey]['recettes'] += $cents;
                }
            } else {
                $totalDepensesCents += $cents;
                $depensesCount++;
                if ($monthKey !== null) {
                    $monthlyBuckets[$monthKey]['depenses'] += $cents;
                }
            }
        }

        $soldeCents = $totalRecettesCents - $totalDepensesCents;

        ksort($monthlyBuckets);
        $multipleYears = count($yearsSeen) > 1;

        $mensuel = [];
        foreach ($monthlyBuckets as $monthKey => $bucket) {
            [$yearStr, $monthStr] = explode('-', $monthKey);
            $monthNum = (int) $monthStr;
            $shortLabel = self::FRENCH_SHORT_MONTHS[$monthNum] ?? $monthKey;
            $label = $multipleYears ? "{$shortLabel} {$yearStr}" : $shortLabel;
            $monthSoldeCents = $bucket['recettes'] - $bucket['depenses'];

            $mensuel[] = [
                'mois' => $monthKey,
                'label' => $label,
                'recettes' => self::centsToDecimalString($bucket['recettes']),
                'depenses' => self::centsToDecimalString($bucket['depenses']),
                'solde' => self::centsToDecimalString($monthSoldeCents),
                'recettes_centimes' => $bucket['recettes'],
                'depenses_centimes' => $bucket['depenses'],
                'solde_centimes' => $monthSoldeCents,
            ];
        }

        $periodKeys = array_keys($monthlyBuckets);
        rsort($periodKeys);

        $periodes = [];
        foreach ($periodKeys as $monthKey) {
            [$yearStr, $monthStr] = explode('-', $monthKey);
            $monthNum = (int) $monthStr;
            $fullLabel = self::FRENCH_FULL_MONTHS[$monthNum] ?? $monthStr;
            $periodes[] = [
                'value' => $monthKey,
                'label' => "{$fullLabel} {$yearStr}",
            ];
        }

        return [
            'synthese' => [
                'total_recettes' => self::centsToDecimalString($totalRecettesCents),
                'total_depenses' => self::centsToDecimalString($totalDepensesCents),
                'solde' => self::centsToDecimalString($soldeCents),
                'total_recettes_centimes' => $totalRecettesCents,
                'total_depenses_centimes' => $totalDepensesCents,
                'solde_centimes' => $soldeCents,
                'recettes_count' => $recettesCount,
                'depenses_count' => $depensesCount,
                'operations_count' => $recettesCount + $depensesCount,
                'premiere_date_operation' => $premiereDate,
                'derniere_date_operation' => $derniereDate,
            ],
            'mensuel' => $mensuel,
            'periodes' => $periodes,
        ];
    }
}
