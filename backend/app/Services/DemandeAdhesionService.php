<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutDemande;
use App\Exceptions\BusinessRuleException;
use App\Models\DemandeAdhesion;
use App\Models\Utilisateur;
use App\Notifications\AccountActivationNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class DemandeAdhesionService
{
    public function __construct(
        private readonly InstitutionalEmailService $institutionalEmailService,
    ) {}

    /**
     * @param  array{nom: string, prenom: string, email: string, numero_etudiant: string}  $data
     */
    public function submit(array $data): DemandeAdhesion
    {
        $nom = trim($data['nom']);
        $prenom = trim($data['prenom']);
        $email = mb_strtolower(trim($data['email']));
        $numeroEtudiant = trim($data['numero_etudiant']);

        if ($this->institutionalEmailService->isReservedInstitutionalEmail($email)) {
            throw new BusinessRuleException(
                message: 'Les adresses institutionnelles @uiz.ma sont réservées aux responsables du bureau. Utilise ton adresse e-mail personnelle.',
                errorCode: 'RESERVED_INSTITUTIONAL_EMAIL',
                statusCode: 422,
                field: 'email',
            );
        }

        $existingUser = Utilisateur::query()
            ->where('email', $email)
            ->orWhere('email_personnel', $email)
            ->orWhere('numero_etudiant', $numeroEtudiant)
            ->first();

        if ($existingUser !== null) {
            if ($existingUser->isRevoked()) {
                throw new BusinessRuleException(
                    message: 'Ton accès membre a été révoqué par le bureau. Tu ne peux pas déposer une nouvelle demande d’adhésion.',
                    errorCode: 'REVOKED_MEMBER',
                    statusCode: 409,
                );
            }

            throw new BusinessRuleException(
                message: 'Un compte membre actif existe déjà avec cette adresse e-mail ou ce numéro étudiant. Connecte-toi depuis la page de connexion.',
                errorCode: 'ALREADY_ACTIVE_MEMBER',
                statusCode: 409,
            );
        }

        $pendingRequest = DemandeAdhesion::query()
            ->where('statut', StatutDemande::EN_ATTENTE)
            ->where(function ($query) use ($email, $numeroEtudiant): void {
                $query->where('email', $email)
                    ->orWhere('numero_etudiant', $numeroEtudiant);
            })
            ->first();

        if ($pendingRequest !== null) {
            throw new BusinessRuleException(
                message: 'Une demande d’adhésion est déjà en cours d’examen pour cette adresse e-mail ou ce numéro étudiant.',
                errorCode: 'ALREADY_PENDING',
                statusCode: 409,
            );
        }

        return DemandeAdhesion::create([
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'numero_etudiant' => $numeroEtudiant,
            'date_demande' => now(),
            'statut' => StatutDemande::EN_ATTENTE,
        ]);
    }

    /**
     * @return array{
     *     demandes: Collection<int, DemandeAdhesion>,
     *     recent_decisions: Collection<int, DemandeAdhesion>,
     *     counts: array{pending: int, accepted: int, refused: int}
     * }
     */
    public function list(?string $statut = null, ?string $search = null, string $sort = 'oldest'): array
    {
        $query = DemandeAdhesion::query()->with('utilisateur');

        if ($statut !== null && $statut !== '' && $statut !== 'ALL') {
            $parsedStatut = StatutDemande::tryFrom($statut);
            if ($parsedStatut === null) {
                throw new BusinessRuleException(
                    message: 'Le statut de filtre demandé est invalide.',
                    errorCode: 'INVALID_STATUS_FILTER',
                    statusCode: 422,
                    field: 'statut',
                );
            }
            $query->where('statut', $parsedStatut);
        }

        $cleanSearch = trim((string) $search);
        if ($cleanSearch !== '') {
            $like = '%'.mb_strtolower($cleanSearch).'%';
            $query->where(function ($subQuery) use ($like): void {
                $subQuery->whereRaw('LOWER(nom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(prenom) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(numero_etudiant) LIKE ?', [$like]);
            });
        }

        $direction = $sort === 'newest' ? 'desc' : 'asc';
        $demandes = $query
            ->orderBy('date_demande', $direction)
            ->orderBy('id', $direction)
            ->get();

        $recentDecisions = DemandeAdhesion::query()
            ->with('utilisateur')
            ->whereIn('statut', [StatutDemande::ACCEPTEE, StatutDemande::REFUSEE])
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->limit(10)
            ->get();

        $counts = [
            'pending' => DemandeAdhesion::query()->where('statut', StatutDemande::EN_ATTENTE)->count(),
            'accepted' => DemandeAdhesion::query()->where('statut', StatutDemande::ACCEPTEE)->count(),
            'refused' => DemandeAdhesion::query()->where('statut', StatutDemande::REFUSEE)->count(),
        ];

        return [
            'demandes' => $demandes,
            'recent_decisions' => $recentDecisions,
            'counts' => $counts,
        ];
    }

    /**
     * @return array{demande: DemandeAdhesion, utilisateur: Utilisateur}
     */
    public function accept(DemandeAdhesion $demande, ?string $initialPassword = null): array
    {
        $result = DB::transaction(function () use ($demande, $initialPassword): array {
            /** @var DemandeAdhesion $lockedDemande */
            $lockedDemande = DemandeAdhesion::query()
                ->whereKey($demande->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDemande->statut !== StatutDemande::EN_ATTENTE) {
                throw new BusinessRuleException(
                    message: 'Cette demande a déjà été traitée.',
                    errorCode: 'ALREADY_PROCESSED',
                    statusCode: 409,
                );
            }

            $existingUser = Utilisateur::query()
                ->where('demande_adhesion_id', $lockedDemande->id)
                ->orWhere('email', $lockedDemande->email)
                ->orWhere('email_personnel', $lockedDemande->email)
                ->orWhere('numero_etudiant', $lockedDemande->numero_etudiant)
                ->first();

            if ($existingUser !== null) {
                throw new BusinessRuleException(
                    message: 'Un compte utilisateur existe déjà pour cette demande, cette adresse e-mail ou ce numéro étudiant.',
                    errorCode: 'USER_ALREADY_EXISTS',
                    statusCode: 409,
                );
            }

            $lockedDemande->update([
                'statut' => StatutDemande::ACCEPTEE,
            ]);

            $utilisateur = Utilisateur::create([
                'nom' => $lockedDemande->nom,
                'prenom' => $lockedDemande->prenom,
                'email' => $lockedDemande->email,
                'mot_de_passe' => $initialPassword !== null && $initialPassword !== ''
                    ? $initialPassword
                    : Str::password(32),
                'numero_etudiant' => $lockedDemande->numero_etudiant,
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'demande_adhesion_id' => $lockedDemande->id,
            ]);

            $activationToken = Password::broker()->createToken($utilisateur);

            return [
                'demande' => $lockedDemande->fresh('utilisateur'),
                'utilisateur' => $utilisateur,
                'activation_token' => $activationToken,
            ];
        });

        $result['utilisateur']->notify(
            new AccountActivationNotification($result['activation_token'])
        );

        return [
            'demande' => $result['demande'],
            'utilisateur' => $result['utilisateur'],
        ];
    }

    public function refuse(DemandeAdhesion $demande, string $motif): DemandeAdhesion
    {
        $cleanMotif = trim($motif);
        if ($cleanMotif === '') {
            throw new BusinessRuleException(
                message: 'Le motif du refus est obligatoire.',
                errorCode: 'MISSING_REFUSAL_REASON',
                statusCode: 422,
                field: 'motif',
            );
        }

        return DB::transaction(function () use ($demande, $cleanMotif): DemandeAdhesion {
            /** @var DemandeAdhesion $lockedDemande */
            $lockedDemande = DemandeAdhesion::query()
                ->whereKey($demande->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedDemande->statut !== StatutDemande::EN_ATTENTE) {
                throw new BusinessRuleException(
                    message: 'Cette demande a déjà été traitée.',
                    errorCode: 'ALREADY_PROCESSED',
                    statusCode: 409,
                );
            }

            $lockedDemande->update([
                'statut' => StatutDemande::REFUSEE,
                'motif_refus' => $cleanMotif,
            ]);

            return $lockedDemande->fresh();
        });
    }
}
