<?php

namespace Tests\Feature\Evenement;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Test de concurrence réelle sur MySQL 8.4 (InnoDB SELECT ... FOR UPDATE)
 * sans transaction englobante afin que deux connexions MySQL indépendantes
 * se disputent la dernière place disponible au même instant.
 */
class InscriptionConcurrencyMysqlTest extends TestCase
{
    public function test_two_concurrent_registrations_on_last_seat_never_exceed_capacite_max_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Test de concurrence multi-processus InnoDB exécuté uniquement sur MySQL 8.4.');
        }

        $suffix = (string) hrtime(true);
        $createdUserIds = [];
        $eventId = null;

        try {
            $president = Utilisateur::create([
                'nom' => 'Concurrence',
                'prenom' => 'President',
                'email' => "conc.pres.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'role' => Role::PRESIDENT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]);
            $createdUserIds[] = $president->id;

            $etu1 = Utilisateur::create([
                'nom' => 'Concurrence',
                'prenom' => 'EtudiantUn',
                'email' => "conc.etu1.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => substr('91'.$suffix, 0, 8),
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]);
            $createdUserIds[] = $etu1->id;

            $etu2 = Utilisateur::create([
                'nom' => 'Concurrence',
                'prenom' => 'EtudiantDeux',
                'email' => "conc.etu2.{$suffix}@univ-lyon2.fr",
                'mot_de_passe' => 'AgoraLyon2026',
                'numero_etudiant' => substr('92'.$suffix, 0, 8),
                'role' => Role::ETUDIANT,
                'statut_adhesion' => StatutAdhesion::ACTIVE,
            ]);
            $createdUserIds[] = $etu2->id;

            $evenement = Evenement::create([
                'titre' => "Test Concurrence {$suffix}",
                'description' => 'Une seule place restante.',
                'date_evenement' => now()->addDays(10),
                'lieu' => 'Salle Test',
                'categorie' => 'Atelier',
                'capacite_max' => 1,
                'tarif' => '0.00',
                'statut' => StatutEvenement::A_VENIR,
                'utilisateur_id' => $president->id,
            ]);
            $eventId = $evenement->id;

            $barrier = microtime(true) + 0.4;
            $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$userId = (int) $argv[1];
$eventId = (int) $argv[2];
$barrier = (float) $argv[3];

while (microtime(true) < $barrier) {
    usleep(5000);
}

$user = App\Models\Utilisateur::findOrFail($userId);
$event = App\Models\Evenement::findOrFail($eventId);

try {
    app(App\Services\InscriptionService::class)->register($user, $event);
    echo 'OK';
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode;
} catch (Throwable $e) {
    echo 'EXC:' . $e->getMessage();
}
PHP;

            $env = array_merge($_ENV, [
                'DB_CONNECTION' => config('database.default'),
                'DB_DATABASE' => config('database.connections.mysql.database'),
                'DB_HOST' => config('database.connections.mysql.host'),
                'DB_PORT' => (string) config('database.connections.mysql.port'),
                'DB_USERNAME' => config('database.connections.mysql.username'),
                'DB_PASSWORD' => (string) config('database.connections.mysql.password'),
            ]);

            $p1 = new Process([PHP_BINARY, '-r', $workerCode, (string) $etu1->id, (string) $eventId, (string) $barrier], base_path(), $env);
            $p2 = new Process([PHP_BINARY, '-r', $workerCode, (string) $etu2->id, (string) $eventId, (string) $barrier], base_path(), $env);

            $p1->start();
            $p2->start();
            $p1->wait();
            $p2->wait();

            $outputs = [trim($p1->getOutput()), trim($p2->getOutput())];
            sort($outputs);

            $this->assertSame(['ERR:EVENT_FULL', 'OK'], $outputs);
            $this->assertSame(
                1,
                Inscription::where('evenement_id', $eventId)
                    ->where('statut', StatutInscription::ACTIVE)
                    ->count()
            );
        } finally {
            if ($eventId !== null) {
                Inscription::where('evenement_id', $eventId)->delete();
                Evenement::whereKey($eventId)->delete();
            }
            if (count($createdUserIds) > 0) {
                Utilisateur::whereIn('id', $createdUserIds)->delete();
            }
        }
    }
}
