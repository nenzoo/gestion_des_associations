<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Exceptions\BusinessRuleException;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BoardRoleLockService
{
    public const LOCK_NAME = 'clubmanager_board_roles_lock';

    public const LOCK_TIMEOUT_SECONDS = 10;

    /**
     * Sérialise toute transition de rôle ou d'état sensible sur les comptes via
     * un verrou nommé MySQL partagé (libéré systématiquement en finally).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runWithLock(callable $callback): mixed
    {
        $isMysql = DB::connection()->getDriverName() === 'mysql';
        $lockAcquired = false;

        if ($isMysql) {
            $row = DB::selectOne(
                'SELECT GET_LOCK(?, ?) AS lck',
                [self::LOCK_NAME, self::LOCK_TIMEOUT_SECONDS]
            );
            $lockAcquired = ((int) ($row->lck ?? 0)) === 1;

            if (! $lockAcquired) {
                throw new BusinessRuleException(
                    message: 'Une opération sur les rôles ou accès du bureau est déjà en cours. Réessayez dans un instant.',
                    errorCode: 'BOARD_ROLE_LOCK_BUSY',
                    statusCode: 409,
                );
            }
        }

        try {
            return $callback();
        } finally {
            if ($isMysql && $lockAcquired) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS rel', [self::LOCK_NAME]);
            }
        }
    }

    /**
     * Invalide immédiatement toutes les sessions DB, tokens Sanctum et remember_token d'un utilisateur.
     */
    public function invalidateUserSessions(Utilisateur $utilisateur): void
    {
        if ($utilisateur->remember_token !== null) {
            $utilisateur->forceFill(['remember_token' => null])->save();
        }

        if (Schema::hasTable('sessions')) {
            DB::table('sessions')
                ->where('user_id', $utilisateur->id)
                ->delete();
        }

        if (Schema::hasTable('personal_access_tokens')) {
            $utilisateur->tokens()->delete();
        }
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

    /**
     * Vérifie strictement qu'un utilisateur verrouillé est un étudiant actif, compte actif et déjà activé.
     */
    public function assertEligibleStudentCandidate(Utilisateur $lockedCandidate): void
    {
        if ($lockedCandidate->role !== Role::ETUDIANT) {
            throw new BusinessRuleException(
                message: 'Seul un membre étudiant actif peut être promu à ce poste du bureau.',
                errorCode: 'CANDIDATE_NOT_STUDENT',
                statusCode: 422,
                field: 'utilisateur_id',
            );
        }

        if ($lockedCandidate->statut_adhesion !== StatutAdhesion::ACTIVE) {
            throw new BusinessRuleException(
                message: 'Le membre sélectionné doit disposer d’une adhésion active.',
                errorCode: 'CANDIDATE_MEMBERSHIP_NOT_ACTIVE',
                statusCode: 409,
                field: 'utilisateur_id',
            );
        }

        if (! $lockedCandidate->isAccountActive() || $lockedCandidate->hasEndedMandate()) {
            throw new BusinessRuleException(
                message: 'Le compte du membre sélectionné est désactivé.',
                errorCode: 'CANDIDATE_ACCOUNT_DISABLED',
                statusCode: 409,
                field: 'utilisateur_id',
            );
        }

        if ($this->hasPendingActivationToken($lockedCandidate->email)) {
            throw new BusinessRuleException(
                message: 'Le compte de ce membre est encore en attente d’activation de mot de passe.',
                errorCode: 'CANDIDATE_PENDING_ACTIVATION',
                statusCode: 409,
                field: 'utilisateur_id',
            );
        }
    }
}
