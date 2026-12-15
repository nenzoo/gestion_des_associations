<?php

namespace App\Services;

use App\Enums\ActionAuditTresorerie;
use App\Enums\TypeOperation;
use App\Exceptions\BusinessRuleException;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\OperationFinanciere;
use App\Models\OperationFinanciereAudit;
use App\Models\Utilisateur;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class TresorerieService
{
    /**
     * Limite maximale SQL DECIMAL(10,2) exprimée en centimes entiers (99 999 999,99 DH).
     */
    public const MAX_AMOUNT_CENTS = 9_999_999_999;

    /**
     * Limite maximale d'entrées retournées par le journal d'audit.
     */
    public const MAX_AUDIT_LIMIT = 200;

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
     * Fuseau horaire comptable de référence (Maroc).
     */
    public static function accountingTimezone(): string
    {
        return (string) config('elite.treasury_timezone', 'Africa/Casablanca');
    }

    /**
     * Date comptable courante (YYYY-MM-DD) calculée côté serveur en heure Africa/Casablanca.
     */
    public static function todayAccountingDate(): string
    {
        return Carbon::now(self::accountingTimezone())->format('Y-m-d');
    }

    /**
     * Date locale d'enregistrement (YYYY-MM-DD en Africa/Casablanca) issue de created_at.
     */
    public static function recordingDateOf(OperationFinanciere $operation): string
    {
        if ($operation->created_at !== null) {
            return $operation->created_at
                ->copy()
                ->timezone(self::accountingTimezone())
                ->format('Y-m-d');
        }

        return $operation->date_operation?->format('Y-m-d') ?? self::todayAccountingDate();
    }

    /**
     * Détermine automatiquement si une opération financière est définitivement verrouillée.
     *
     * Règle métier : une opération n'est modifiable / supprimable que pendant sa journée
     * d'enregistrement en heure locale Africa/Casablanca (00:00 -> 23:59:59).
     * Dès le lendemain 00:00:00, ou si sa date comptable ne correspond plus à la journée
     * courante, elle est automatiquement verrouillée sans intervention manuelle.
     */
    public static function isOperationLocked(OperationFinanciere $operation): bool
    {
        $today = self::todayAccountingDate();
        $recordingDate = self::recordingDateOf($operation);
        $accountingDate = $operation->date_operation?->format('Y-m-d');

        return $recordingDate !== $today || $accountingDate !== $today;
    }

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
     *     filtered_count: int,
     *     date_comptable_courante: string,
     *     fuseau_horaire: string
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
            ->with(['utilisateur', 'operationOrigine'])
            ->withCount('regularisations')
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
                    ->orWhere('motif_regularisation', 'like', $like)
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
            'date_comptable_courante' => self::todayAccountingDate(),
            'fuseau_horaire' => self::accountingTimezone(),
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
     * Crée une nouvelle opération financière pour la journée comptable courante
     * et inscrit une trace immuable dans le journal d'audit.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Utilisateur $author, array $data): OperationFinanciere
    {
        $today = self::todayAccountingDate();
        $requestedDate = (string) ($data['date_operation'] ?? $today);

        if ($requestedDate !== $today) {
            throw new BusinessRuleException(
                message: "La date de l’opération doit correspondre à la journée comptable en cours ({$today}, Africa/Casablanca).",
                errorCode: 'INVALID_ACCOUNTING_DATE',
                statusCode: 422,
            );
        }

        $cents = self::decimalStringToCents((string) $data['montant']);
        $normalizedAmount = self::centsToDecimalString($cents);

        return DB::transaction(function () use ($author, $data, $normalizedAmount, $today): OperationFinanciere {
            $operation = OperationFinanciere::query()->create([
                'type_operation' => TypeOperation::from((string) $data['type_operation']),
                'description' => trim((string) $data['description']),
                'categorie' => trim((string) $data['categorie']),
                'montant' => $normalizedAmount,
                'date_operation' => $today,
                'note' => isset($data['note']) && trim((string) $data['note']) !== ''
                    ? trim((string) $data['note'])
                    : null,
                'justificatif' => isset($data['justificatif']) && trim((string) $data['justificatif']) !== ''
                    ? trim((string) $data['justificatif'])
                    : null,
                'est_regularisation' => false,
                'operation_origine_id' => null,
                'motif_regularisation' => null,
                'utilisateur_id' => $author->id,
            ]);

            $this->recordAudit(
                operationId: $operation->id,
                actor: $author,
                action: ActionAuditTresorerie::CREATION,
                oldValues: null,
                newValues: $operation->toAuditSnapshot(),
            );

            return $operation->load(['utilisateur', 'operationOrigine'])->loadCount('regularisations');
        });
    }

    /**
     * Crée automatiquement une recette comptable liée à une inscription payante confirmée.
     * DOIT être exécutée dans la transaction SQL de confirmation du paiement afin de garantir
     * l'atomicité complète (confirmation + recette + audit).
     */
    public function createForConfirmedInscription(
        Utilisateur $tresorier,
        Inscription $inscription,
        Evenement $evenement,
    ): OperationFinanciere {
        $cents = $inscription->tarifCents();
        if ($cents <= 0) {
            throw new BusinessRuleException(
                message: 'Impossible d’enregistrer une recette pour un montant nul ou invalide.',
                errorCode: 'INVALID_PAYMENT_AMOUNT',
                statusCode: 422,
            );
        }

        if (OperationFinanciere::query()->where('inscription_id', $inscription->id)->exists()) {
            throw new BusinessRuleException(
                message: 'Une recette existe déjà en trésorerie pour cette inscription.',
                errorCode: 'RECEIPT_ALREADY_EXISTS',
                statusCode: 409,
            );
        }

        $inscription->loadMissing('utilisateur');
        $etudiant = $inscription->utilisateur;
        $studentName = $etudiant !== null
            ? trim($etudiant->prenom.' '.$etudiant->nom)
            : "Étudiant #{$inscription->utilisateur_id}";
        $studentEmail = $etudiant?->email ?? '';

        $today = self::todayAccountingDate();
        $normalizedAmount = self::centsToDecimalString($cents);
        $rawDescription = "Inscription événement : {$evenement->titre} — {$studentName}";
        $description = mb_substr($rawDescription, 0, 255);

        $operation = OperationFinanciere::query()->create([
            'type_operation' => TypeOperation::RECETTE,
            'description' => $description,
            'categorie' => 'Billetterie',
            'montant' => $normalizedAmount,
            'date_operation' => $today,
            'note' => trim("Paiement physique confirmé pour l’inscription #{$inscription->id}".($studentEmail !== '' ? " ({$studentEmail})" : '')),
            'justificatif' => "INS-{$inscription->id}",
            'est_regularisation' => false,
            'operation_origine_id' => null,
            'inscription_id' => $inscription->id,
            'motif_regularisation' => null,
            'utilisateur_id' => $tresorier->id,
        ]);

        $this->recordAudit(
            operationId: $operation->id,
            actor: $tresorier,
            action: ActionAuditTresorerie::CREATION,
            oldValues: null,
            newValues: $operation->toAuditSnapshot(),
        );

        return $operation->load(['utilisateur', 'operationOrigine'])->loadCount('regularisations');
    }

    /**
     * Modifie une opération financière UNIQUEMENT si elle appartient à la journée en cours
     * (Africa/Casablanca), interdit toute modification de date, et journalise l'audit.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Utilisateur $actor, OperationFinanciere $operation, array $data): OperationFinanciere
    {
        $cents = self::decimalStringToCents((string) $data['montant']);
        $normalizedAmount = self::centsToDecimalString($cents);

        return DB::transaction(function () use ($actor, $operation, $data, $normalizedAmount): OperationFinanciere {
            /** @var OperationFinanciere $locked */
            $locked = OperationFinanciere::query()
                ->whereKey($operation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->inscription_id !== null) {
                throw new BusinessRuleException(
                    message: 'Cette recette est liée à un paiement d’inscription confirmé et ne peut pas être modifiée directement.',
                    errorCode: 'INSCRIPTION_RECEIPT_IMMUTABLE',
                    statusCode: 403,
                );
            }

            if (self::isOperationLocked($locked)) {
                throw new BusinessRuleException(
                    message: 'Cette opération est définitivement verrouillée depuis le jour suivant son enregistrement. Utilisez une écriture de régularisation pour corriger une erreur.',
                    errorCode: 'OPERATION_LOCKED',
                    statusCode: 403,
                );
            }

            $today = self::todayAccountingDate();
            $requestedDate = (string) ($data['date_operation'] ?? $today);
            if ($requestedDate !== $today) {
                throw new BusinessRuleException(
                    message: "Impossible de modifier la date d’une opération : elle doit rester fixée à la journée comptable en cours ({$today}, Africa/Casablanca).",
                    errorCode: 'OPERATION_DATE_IMMUTABLE',
                    statusCode: 422,
                );
            }

            $beforeSnapshot = $locked->toAuditSnapshot();

            // utilisateur_id, date_operation, est_regularisation et operation_origine_id restent strictement immuables
            $locked->fill([
                'type_operation' => TypeOperation::from((string) $data['type_operation']),
                'description' => trim((string) $data['description']),
                'categorie' => trim((string) $data['categorie']),
                'montant' => $normalizedAmount,
                'note' => isset($data['note']) && trim((string) $data['note']) !== ''
                    ? trim((string) $data['note'])
                    : null,
                'justificatif' => isset($data['justificatif']) && trim((string) $data['justificatif']) !== ''
                    ? trim((string) $data['justificatif'])
                    : null,
            ]);
            $locked->save();

            $afterSnapshot = $locked->toAuditSnapshot();

            $this->recordAudit(
                operationId: $locked->id,
                actor: $actor,
                action: ActionAuditTresorerie::MODIFICATION,
                oldValues: $beforeSnapshot,
                newValues: $afterSnapshot,
            );

            return $locked->fresh(['utilisateur', 'operationOrigine'])->loadCount('regularisations');
        });
    }

    /**
     * Supprime une opération financière UNIQUEMENT si elle appartient à la journée en cours
     * et n'est référencée par aucune écriture de régularisation, en laissant une trace d'audit.
     */
    public function delete(Utilisateur $actor, OperationFinanciere $operation): void
    {
        DB::transaction(function () use ($actor, $operation): void {
            /** @var OperationFinanciere $locked */
            $locked = OperationFinanciere::query()
                ->whereKey($operation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->inscription_id !== null) {
                throw new BusinessRuleException(
                    message: 'Cette recette est liée à un paiement d’inscription confirmé et ne peut pas être supprimée.',
                    errorCode: 'INSCRIPTION_RECEIPT_IMMUTABLE',
                    statusCode: 403,
                );
            }

            if (self::isOperationLocked($locked)) {
                throw new BusinessRuleException(
                    message: 'Cette opération est définitivement verrouillée depuis le jour suivant son enregistrement et ne peut plus être supprimée. Créez une écriture de régularisation si nécessaire.',
                    errorCode: 'OPERATION_LOCKED',
                    statusCode: 403,
                );
            }

            if ($locked->regularisations()->exists()) {
                throw new BusinessRuleException(
                    message: 'Cette opération est liée à une écriture de régularisation et ne peut pas être supprimée.',
                    errorCode: 'OPERATION_HAS_REGULARIZATIONS',
                    statusCode: 409,
                );
            }

            $deletedId = $locked->id;
            $beforeSnapshot = $locked->toAuditSnapshot();

            $locked->delete();

            $this->recordAudit(
                operationId: $deletedId,
                actor: $actor,
                action: ActionAuditTresorerie::SUPPRESSION,
                oldValues: $beforeSnapshot,
                newValues: null,
            );
        });
    }

    /**
     * Crée une nouvelle écriture financière de régularisation liée à une opération verrouillée,
     * sans jamais modifier l'opération d'origine.
     *
     * @param  array<string, mixed>  $data
     */
    public function regularize(
        Utilisateur $author,
        OperationFinanciere $originOperation,
        array $data,
    ): OperationFinanciere {
        $cents = self::decimalStringToCents((string) $data['montant']);
        $normalizedAmount = self::centsToDecimalString($cents);
        $today = self::todayAccountingDate();
        $motif = trim((string) $data['motif_regularisation']);

        return DB::transaction(function () use ($author, $originOperation, $data, $normalizedAmount, $today, $motif): OperationFinanciere {
            /** @var OperationFinanciere $lockedOrigin */
            $lockedOrigin = OperationFinanciere::query()
                ->whereKey($originOperation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! self::isOperationLocked($lockedOrigin)) {
                throw new BusinessRuleException(
                    message: 'Cette opération appartient encore à la journée en cours : modifiez-la ou supprimez-la directement sans créer de régularisation.',
                    errorCode: 'OPERATION_NOT_LOCKED',
                    statusCode: 409,
                );
            }

            $originSnapshot = $lockedOrigin->toAuditSnapshot();

            $regularization = OperationFinanciere::query()->create([
                'type_operation' => TypeOperation::from((string) $data['type_operation']),
                'description' => trim((string) $data['description']),
                'categorie' => trim((string) $data['categorie']),
                'montant' => $normalizedAmount,
                'date_operation' => $today,
                'note' => isset($data['note']) && trim((string) $data['note']) !== ''
                    ? trim((string) $data['note'])
                    : null,
                'justificatif' => isset($data['justificatif']) && trim((string) $data['justificatif']) !== ''
                    ? trim((string) $data['justificatif'])
                    : null,
                'est_regularisation' => true,
                'operation_origine_id' => $lockedOrigin->id,
                'motif_regularisation' => $motif,
                'utilisateur_id' => $author->id,
            ]);

            $this->recordAudit(
                operationId: $regularization->id,
                actor: $author,
                action: ActionAuditTresorerie::REGULARISATION,
                oldValues: [
                    'operation_origine_id' => $lockedOrigin->id,
                    'operation_origine' => $originSnapshot,
                ],
                newValues: $regularization->toAuditSnapshot(),
            );

            return $regularization->load(['utilisateur', 'operationOrigine'])->loadCount('regularisations');
        });
    }

    /**
     * Consulte le journal d'audit immuable (ordre antéchronologique).
     *
     * @return Collection<int, OperationFinanciereAudit>
     */
    public function listAuditLogs(?int $operationId = null, int $limit = 50): Collection
    {
        $safeLimit = min(max($limit, 1), self::MAX_AUDIT_LIMIT);

        $query = OperationFinanciereAudit::query()
            ->with('utilisateur')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($safeLimit);

        if ($operationId !== null && $operationId > 0) {
            $query->where('operation_financiere_id', $operationId);
        }

        return $query->get();
    }

    /**
     * Enregistre une ligne immuable dans le journal d'audit.
     *
     * @param  array<string, mixed>|null  $oldValues
     * @param  array<string, mixed>|null  $newValues
     */
    private function recordAudit(
        int $operationId,
        Utilisateur $actor,
        ActionAuditTresorerie $action,
        ?array $oldValues,
        ?array $newValues,
    ): OperationFinanciereAudit {
        return OperationFinanciereAudit::query()->create([
            'operation_financiere_id' => $operationId,
            'utilisateur_id' => $actor->id,
            'action' => $action,
            'anciennes_valeurs' => $oldValues,
            'nouvelles_valeurs' => $newValues,
            'created_at' => Carbon::now(),
        ]);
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
