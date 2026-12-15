<?php

namespace Tests\Feature\Evenement;

use App\Enums\Role;
use App\Enums\StatutAdhesion;
use App\Enums\StatutEvenement;
use App\Enums\StatutInscription;
use App\Models\Evenement;
use App\Models\Inscription;
use App\Models\OperationFinanciere;
use App\Models\Utilisateur;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PaidEventConcurrencyMysqlTest extends TestCase
{
    public function test_concurrent_paid_registrations_and_confirmations_preserve_capacity_and_single_receipt_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Test de concurrence multi-processus réservé à MySQL.');
        }

        $suffix = (string) hrtime(true);
        $president = Utilisateur::create([
            'nom' => 'Pres',
            'prenom' => 'Conc',
            'email' => "pres.paid.{$suffix}@uiz.ma",
            'mot_de_passe' => 'AgoraLyon2026',
            'role' => Role::PRESIDENT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'compte_actif' => true,
        ]);
        $tresorier = Utilisateur::create([
            'nom' => 'Tres',
            'prenom' => 'Conc',
            'email' => "tres.paid.{$suffix}@uiz.ma",
            'mot_de_passe' => 'AgoraLyon2026',
            'role' => Role::TRESORIER,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'compte_actif' => true,
        ]);
        $e1 = Utilisateur::create([
            'nom' => 'Etu1',
            'prenom' => 'Conc',
            'email' => "e1.paid.{$suffix}@etu.uiz.ma",
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => substr("1{$suffix}", 0, 12),
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'compte_actif' => true,
        ]);
        $e2 = Utilisateur::create([
            'nom' => 'Etu2',
            'prenom' => 'Conc',
            'email' => "e2.paid.{$suffix}@etu.uiz.ma",
            'mot_de_passe' => 'AgoraLyon2026',
            'numero_etudiant' => substr("2{$suffix}", 0, 12),
            'role' => Role::ETUDIANT,
            'statut_adhesion' => StatutAdhesion::ACTIVE,
            'compte_actif' => true,
        ]);

        $event = Evenement::create([
            'titre' => "Concurrence Payante {$suffix}",
            'description' => 'Test concurrence capacité 1.',
            'date_evenement' => now()->addDays(5),
            'lieu' => 'Agadir',
            'categorie' => 'Atelier',
            'capacite_max' => 1,
            'tarif' => '55.00',
            'statut' => StatutEvenement::A_VENIR,
            'utilisateur_id' => $president->id,
        ]);

        try {
            // 1. Deux étudiants demandent simultanément la dernière place payante
            $regScript = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$userId = (int) $argv[1];
$eventId = (int) $argv[2];
$service = $app->make(App\Services\InscriptionService::class);
try {
    $res = $service->register(App\Models\Utilisateur::findOrFail($userId), App\Models\Evenement::findOrFail($eventId));
    echo 'OK:' . $res['inscription']->id . ':' . $res['inscription']->statut->value;
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode . ':' . $e->statusCode;
}
PHP;

            $p1 = new Process(['php', '-r', $regScript, (string) $e1->id, (string) $event->id], base_path());
            $p2 = new Process(['php', '-r', $regScript, (string) $e2->id, (string) $event->id], base_path());
            $p1->start();
            $p2->start();
            $p1->wait();
            $p2->wait();

            $regOutputs = [trim($p1->getOutput()), trim($p2->getOutput())];
            sort($regOutputs);

            $this->assertSame('ERR:EVENT_FULL:409', $regOutputs[0]);
            $this->assertStringStartsWith('OK:', $regOutputs[1]);
            $this->assertStringEndsWith(':EN_ATTENTE_PAIEMENT', $regOutputs[1]);

            $inscriptionId = (int) explode(':', $regOutputs[1])[1];

            $this->assertSame(
                1,
                Inscription::where('evenement_id', $event->id)
                    ->where('statut', StatutInscription::EN_ATTENTE_PAIEMENT->value)
                    ->count()
            );

            // 2. Deux confirmations simultanées par le Trésorier sur la même inscription
            $confirmScript = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$tresorierId = (int) $argv[1];
$inscriptionId = (int) $argv[2];
$service = $app->make(App\Services\InscriptionService::class);
try {
    $res = $service->confirmPayment(App\Models\Utilisateur::findOrFail($tresorierId), App\Models\Inscription::findOrFail($inscriptionId));
    echo 'OK:' . $res['operation']->id;
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode . ':' . $e->statusCode;
}
PHP;

            $c1 = new Process(['php', '-r', $confirmScript, (string) $tresorier->id, (string) $inscriptionId], base_path());
            $c2 = new Process(['php', '-r', $confirmScript, (string) $tresorier->id, (string) $inscriptionId], base_path());
            $c1->start();
            $c2->start();
            $c1->wait();
            $c2->wait();

            $confirmOutputs = [trim($c1->getOutput()), trim($c2->getOutput())];
            sort($confirmOutputs);

            $this->assertSame('ERR:ALREADY_CONFIRMED:409', $confirmOutputs[0]);
            $this->assertStringStartsWith('OK:', $confirmOutputs[1]);

            // Strictement 1 inscription CONFIRME et 1 recette en Trésorerie
            $this->assertSame(
                1,
                Inscription::where('id', $inscriptionId)
                    ->where('statut', StatutInscription::CONFIRME->value)
                    ->count()
            );
            $this->assertSame(
                1,
                OperationFinanciere::where('inscription_id', $inscriptionId)->count()
            );
        } finally {
            $opIds = OperationFinanciere::whereIn(
                'inscription_id',
                Inscription::where('evenement_id', $event->id)->pluck('id')
            )->pluck('id');
            DB::table('operations_financieres_audits')->whereIn('operation_financiere_id', $opIds)->delete();
            OperationFinanciere::whereIn('id', $opIds)->delete();
            Inscription::where('evenement_id', $event->id)->delete();
            $event->delete();
            Utilisateur::whereIn('id', [$president->id, $tresorier->id, $e1->id, $e2->id])->delete();
        }
    }
}
