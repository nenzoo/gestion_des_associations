<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Exceptions\BusinessRuleException;
use App\Models\Utilisateur;
use App\Notifications\InitialPresidentActivationNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminService
{
    private const INITIAL_PRESIDENT_LOCK_NAME = 'clubmanager_initial_president_create';

    /**
     * @return array{
     *     initialized: bool,
     *     president: ?Utilisateur,
     *     en_attente_activation: bool
     * }
     */
    public function getInitialPresidentStatus(): array
    {
        $president = Utilisateur::query()
            ->where('role', Role::PRESIDENT)
            ->orderBy('id')
            ->first();

        $pendingActivation = $president !== null && $this->hasPendingActivationToken($president->email);

        return [
            'initialized' => $president !== null,
            'president' => $president,
            'en_attente_activation' => $pendingActivation,
        ];
    }

    /**
     * Crée le compte initial unique de la Présidente avec sérialisation réelle sous MySQL 8.4
     * (verrou nommé GET_LOCK/RELEASE_LOCK + transaction InnoDB + lockForUpdate).
     *
     * @param  array<string, mixed>  $data
     * @return array{president: Utilisateur, en_attente_activation: bool}
     */
    public function createInitialPresident(array $data): array
    {
        $isMysql = DB::connection()->getDriverName() === 'mysql';
        $lockAcquired = false;

        if ($isMysql) {
            $row = DB::selectOne('SELECT GET_LOCK(?, 10) AS lck', [self::INITIAL_PRESIDENT_LOCK_NAME]);
            $lockAcquired = ((int) ($row->lck ?? 0)) === 1;

            if (! $lockAcquired) {
                throw new BusinessRuleException(
                    message: 'Une création du compte Présidente initial est déjà en cours. Réessayez dans un instant.',
                    errorCode: 'INITIALIZATION_BUSY',
                    statusCode: 409,
                );
            }
        }

        try {
            $result = DB::transaction(function () use ($data): array {
                $existingPresident = Utilisateur::query()
                    ->where('role', Role::PRESIDENT)
                    ->lockForUpdate()
                    ->first();

                if ($existingPresident !== null) {
                    throw new BusinessRuleException(
                        message: 'Un compte Présidente initial existe déjà.',
                        errorCode: 'PRESIDENT_ALREADY_EXISTS',
                        statusCode: 409,
                    );
                }

                $email = mb_strtolower(trim((string) $data['email']));
                $numeroEtudiant = isset($data['numero_etudiant']) && trim((string) $data['numero_etudiant']) !== ''
                    ? trim((string) $data['numero_etudiant'])
                    : null;

                if (Utilisateur::query()->where('email', $email)->exists()) {
                    throw new BusinessRuleException(
                        message: 'Cette adresse e-mail est déjà associée à un compte existant.',
                        errorCode: 'EMAIL_ALREADY_EXISTS',
                        statusCode: 409,
                        field: 'email',
                    );
                }

                if ($numeroEtudiant !== null && Utilisateur::query()->where('numero_etudiant', $numeroEtudiant)->exists()) {
                    throw new BusinessRuleException(
                        message: 'Ce numéro étudiant est déjà associé à un compte existant.',
                        errorCode: 'STUDENT_NUMBER_ALREADY_EXISTS',
                        statusCode: 409,
                        field: 'numero_etudiant',
                    );
                }

                $president = Utilisateur::query()->create([
                    'nom' => trim((string) $data['nom']),
                    'prenom' => trim((string) $data['prenom']),
                    'email' => $email,
                    'mot_de_passe' => Str::password(32),
                    'telephone' => isset($data['telephone']) && trim((string) $data['telephone']) !== ''
                        ? trim((string) $data['telephone'])
                        : null,
                    'numero_etudiant' => $numeroEtudiant,
                    'role' => Role::PRESIDENT,
                    'statut_adhesion' => StatutAdhesion::ACTIVE,
                    'compte_actif' => true,
                    'demande_adhesion_id' => null,
                ]);

                $activationToken = Password::broker()->createToken($president);

                return [
                    'president' => $president->fresh(),
                    'activation_token' => $activationToken,
                ];
            });
        } finally {
            if ($isMysql && $lockAcquired) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS rel', [self::INITIAL_PRESIDENT_LOCK_NAME]);
            }
        }

        $result['president']->notify(
            new InitialPresidentActivationNotification($result['activation_token'])
        );

        return [
            'president' => $result['president'],
            'en_attente_activation' => true,
        ];
    }

    /**
     * Liste uniquement les comptes du bureau (PRESIDENT, SECRETAIRE, TRESORIER) et leur état.
     *
     * @return array{
     *     comptes: Collection<int, Utilisateur>,
     *     pending_emails: array<string, bool>,
     *     counts: array{active: int, disabled: int, total: int}
     * }
     */
    public function listBoardAccounts(): array
    {
        $roleOrder = [
            Role::PRESIDENT->value => 1,
            Role::SECRETAIRE->value => 2,
            Role::TRESORIER->value => 3,
        ];

        $comptes = Utilisateur::query()
            ->whereIn('role', array_keys($roleOrder))
            ->orderBy('id')
            ->get()
            ->sortBy(fn (Utilisateur $u): array => [$roleOrder[$u->role->value] ?? 99, $u->id])
            ->values();

        $pendingEmails = [];
        if ($comptes->isNotEmpty() && Schema::hasTable('password_reset_tokens')) {
            $emails = $comptes->pluck('email')->all();
            $rows = DB::table('password_reset_tokens')
                ->whereIn('email', $emails)
                ->pluck('email')
                ->all();
            foreach ($rows as $mail) {
                $pendingEmails[mb_strtolower((string) $mail)] = true;
            }
        }

        $activeCount = $comptes->filter(fn (Utilisateur $u): bool => $u->isAccountActive())->count();
        $disabledCount = $comptes->count() - $activeCount;

        return [
            'comptes' => $comptes,
            'pending_emails' => $pendingEmails,
            'counts' => [
                'active' => $activeCount,
                'disabled' => $disabledCount,
                'total' => $comptes->count(),
            ],
        ];
    }

    public function deactivateBoardAccount(Utilisateur $target): Utilisateur
    {
        return DB::transaction(function () use ($target): Utilisateur {
            /** @var Utilisateur $locked */
            $locked = Utilisateur::query()
                ->whereKey($target->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isBoardMember()) {
                throw new BusinessRuleException(
                    message: 'Seuls les comptes du bureau (Présidente, Secrétaire, Trésorier) peuvent être désactivés depuis l’espace Administration.',
                    errorCode: 'TARGET_ROLE_NOT_ALLOWED',
                    statusCode: 403,
                );
            }

            if (! $locked->isAccountActive()) {
                throw new BusinessRuleException(
                    message: 'Ce compte du bureau est déjà désactivé.',
                    errorCode: 'ALREADY_DISABLED',
                    statusCode: 409,
                );
            }

            // Indépendant de statut_adhesion : ne modifie jamais le rôle ni l'historique d'adhésion/révocation
            $locked->forceFill([
                'compte_actif' => false,
                'remember_token' => null,
            ])->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')
                    ->where('user_id', $locked->id)
                    ->delete();
            }

            if (Schema::hasTable('personal_access_tokens')) {
                $locked->tokens()->delete();
            }

            return $locked->fresh();
        });
    }

    public function reactivateBoardAccount(Utilisateur $target): Utilisateur
    {
        return DB::transaction(function () use ($target): Utilisateur {
            /** @var Utilisateur $locked */
            $locked = Utilisateur::query()
                ->whereKey($target->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->isBoardMember()) {
                throw new BusinessRuleException(
                    message: 'Seuls les comptes du bureau (Présidente, Secrétaire, Trésorier) peuvent être réactivés depuis l’espace Administration.',
                    errorCode: 'TARGET_ROLE_NOT_ALLOWED',
                    statusCode: 403,
                );
            }

            if ($locked->isAccountActive()) {
                throw new BusinessRuleException(
                    message: 'Ce compte du bureau est déjà actif.',
                    errorCode: 'ALREADY_ACTIVE',
                    statusCode: 409,
                );
            }

            // Réactivation sans changement de rôle et sans altérer les historiques existants
            $locked->forceFill([
                'compte_actif' => true,
            ])->save();

            return $locked->fresh();
        });
    }

    public function hasPendingActivationToken(string $email): bool
    {
        if (! Schema::hasTable('password_reset_tokens')) {
            return false;
        }

        return DB::table('password_reset_tokens')
            ->where('email', mb_strtolower(trim($email)))
            ->exists();
    }
}
