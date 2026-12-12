<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Tests de concurrence réels multi-processus sur MySQL 8.4 (verrou partagé GET_LOCK('clubmanager_board_roles_lock', 10)
 * + transactions InnoDB + lockForUpdate) sans transaction englobante.
 */
class BoardRolesConcurrencyMysqlTest extends TestCase
{
    /**
     * @return array<string, string>
     */
    private function mysqlProcessEnv(): array
    {
        return array_merge($_ENV, [
            'DB_CONNECTION' => config('database.default'),
            'DB_DATABASE' => config('database.connections.mysql.database'),
            'DB_HOST' => config('database.connections.mysql.host'),
            'DB_PORT' => (string) config('database.connections.mysql.port'),
            'DB_USERNAME' => config('database.connections.mysql.username'),
            'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
            'MAIL_MAILER' => 'log',
        ]);
    }

    public function test_concurrent_presidency_changes_always_leave_strictly_one_active_president_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Test de concurrence multi-processus exécuté uniquement sur MySQL 8.4.');
        }

        $suffix = (string) hrtime(true);
        $ids = [];

        try {
            $pres = Utilisateur::create([
                'nom' => 'ConcPres',
                'prenom' => 'Init',
                'email' => "conc.p0.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::PRESIDENT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'compte_actif' => true,
            ]);
            $ids[] = $pres->id;

            $cand1 = Utilisateur::create([
                'nom' => 'ConcCand',
                'prenom' => 'Un',
                'email' => "conc.c1.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'compte_actif' => true,
            ]);
            $ids[] = $cand1->id;

            $cand2 = Utilisateur::create([
                'nom' => 'ConcCand',
                'prenom' => 'Deux',
                'email' => "conc.c2.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'compte_actif' => true,
            ]);
            $ids[] = $cand2->id;

            $barrier = microtime(true) + 0.4;
            $worker = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$candidateId = (int) $argv[1];
$barrier = (float) $argv[2];

while (microtime(true) < $barrier) {
    usleep(5000);
}

try {
    app(App\Services\AdminService::class)->changePresident($candidateId);
    echo 'OK';
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode . ':' . $e->statusCode;
} catch (Throwable $e) {
    echo 'EXC:' . $e->getMessage();
}
PHP;

            $env = $this->mysqlProcessEnv();
            $p1 = new Process([PHP_BINARY, '-r', $worker, (string) $cand1->id, (string) $barrier], base_path(), $env);
            $p2 = new Process([PHP_BINARY, '-r', $worker, (string) $cand2->id, (string) $barrier], base_path(), $env);
            $p1->start();
            $p2->start();
            $p1->wait();
            $p2->wait();

            $activePresidentsCount = Utilisateur::query()
                ->whereIn('id', $ids)
                ->where('role', Role::PRESIDENT)
                ->where('compte_actif', true)
                ->whereNull('date_fin_mandat')
                ->count();

            $this->assertSame(1, $activePresidentsCount);
            $this->assertFalse($pres->fresh()->isAccountActive());
            $this->assertNotNull($pres->fresh()->date_fin_mandat);
        } finally {
            Utilisateur::query()->whereIn('id', $ids)->delete();
        }
    }

    public function test_same_student_cannot_receive_two_bureau_roles_simultaneously_and_cannot_race_with_revocation_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Test de concurrence multi-processus exécuté uniquement sur MySQL 8.4.');
        }

        $suffix = (string) hrtime(true);
        $ids = [];

        try {
            $pres = Utilisateur::create([
                'nom' => 'ConcBureau',
                'prenom' => 'Pres',
                'email' => "conc.bp.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::PRESIDENT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'compte_actif' => true,
            ]);
            $ids[] = $pres->id;

            $studentDual = Utilisateur::create([
                'nom' => 'ConcBureau',
                'prenom' => 'Dual',
                'email' => "conc.dual.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'compte_actif' => true,
            ]);
            $ids[] = $studentDual->id;

            $studentRace = Utilisateur::create([
                'nom' => 'ConcBureau',
                'prenom' => 'RaceRevoke',
                'email' => "conc.rr.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
                'compte_actif' => true,
            ]);
            $ids[] = $studentRace->id;

            // A. Même étudiant nommé SECRETAIRE et TRESORIER en parallèle -> exactement 1 OK + 1 ERR:CANDIDATE_NOT_STUDENT:422
            $barrierA = microtime(true) + 0.4;
            $assignWorker = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$presId = (int) $argv[1];
$roleName = (string) $argv[2];
$candId = (int) $argv[3];
$barrier = (float) $argv[4];

while (microtime(true) < $barrier) {
    usleep(5000);
}

$pres = App\Models\Utilisateur::findOrFail($presId);
$role = App\Enums\Role::from($roleName);

try {
    app(App\Services\BureauService::class)->assignRole($pres, $role, $candId);
    echo 'OK';
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode . ':' . $e->statusCode;
} catch (Throwable $e) {
    echo 'EXC:' . $e->getMessage();
}
PHP;

            $env = $this->mysqlProcessEnv();
            $pSec = new Process([PHP_BINARY, '-r', $assignWorker, (string) $pres->id, 'SECRETAIRE', (string) $studentDual->id, (string) $barrierA], base_path(), $env);
            $pTres = new Process([PHP_BINARY, '-r', $assignWorker, (string) $pres->id, 'TRESORIER', (string) $studentDual->id, (string) $barrierA], base_path(), $env);
            $pSec->start();
            $pTres->start();
            $pSec->wait();
            $pTres->wait();

            $outputsA = [trim($pSec->getOutput()), trim($pTres->getOutput())];
            sort($outputsA);
            $this->assertSame(['ERR:CANDIDATE_NOT_STUDENT:422', 'OK'], $outputsA);

            // B. Course concurrente entre promotion TRESORIER/SECRETAIRE et MembreService::revoke() sur studentRace
            $barrierB = microtime(true) + 0.4;
            $revokeWorker = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$memberId = (int) $argv[1];
$barrier = (float) $argv[2];

while (microtime(true) < $barrier) {
    usleep(5000);
}

$member = App\Models\Utilisateur::findOrFail($memberId);

try {
    app(App\Services\MembreService::class)->revoke($member, 'Test course concurrente.');
    echo 'OK';
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode . ':' . $e->statusCode;
} catch (Throwable $e) {
    echo 'EXC:' . $e->getMessage();
}
PHP;

            $pPromote = new Process([PHP_BINARY, '-r', $assignWorker, (string) $pres->id, 'SECRETAIRE', (string) $studentRace->id, (string) $barrierB], base_path(), $env);
            $pRevoke = new Process([PHP_BINARY, '-r', $revokeWorker, (string) $studentRace->id, (string) $barrierB], base_path(), $env);
            $pPromote->start();
            $pRevoke->start();
            $pPromote->wait();
            $pRevoke->wait();

            $outPromote = trim($pPromote->getOutput());
            $outRevoke = trim($pRevoke->getOutput());
            $freshRace = $studentRace->fresh();

            // Exactement l'un des deux a réussi et jamais un SECRETAIRE révoqué !
            $this->assertTrue(
                ($outPromote === 'OK' && $outRevoke === 'ERR:BOARD_MEMBER_PROTECTED:403' && $freshRace->role === Role::SECRETAIRE && $freshRace->statut_adhesion === StatutAdhesion::ACTIVE)
                || ($outRevoke === 'OK' && $outPromote === 'ERR:CANDIDATE_MEMBERSHIP_NOT_ACTIVE:409' && $freshRace->role === Role::ETUDIANT && $freshRace->statut_adhesion === StatutAdhesion::REVOQUEE),
                "État concurrent incohérent : promote={$outPromote}, revoke={$outRevoke}, role={$freshRace->role->value}, statut={$freshRace->statut_adhesion->value}"
            );
        } finally {
            Utilisateur::query()->whereIn('id', $ids)->delete();
        }
    }
}
