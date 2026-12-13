<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Utilisateur;
use App\Services\InstitutionalEmailService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Test de concurrence réelle sur MySQL 8.4 (verrou nommé GET_LOCK/RELEASE_LOCK + transaction InnoDB)
 * vérifiant que deux requêtes simultanées de création du compte Présidente initial
 * produisent exactement 1 création et 1 refus 409 PRESIDENT_ALREADY_EXISTS.
 */
class AdminPresidentConcurrencyMysqlTest extends TestCase
{
    public function test_two_concurrent_initial_president_creations_allow_only_one_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Test de concurrence multi-processus exécuté uniquement sur MySQL 8.4.');
        }

        $suffix = (string) hrtime(true);
        $email1 = "conc.pres1.{$suffix}@univ-lyon2.fr";
        $email2 = "conc.pres2.{$suffix}@univ-lyon2.fr";

        // Sauvegarde des éventuels comptes PRESIDENT préexistants dans clubmanager_test (table vide normalement)
        $existingPresidentIds = Utilisateur::query()
            ->where('role', Role::PRESIDENT)
            ->pluck('id')
            ->all();

        $this->assertEmpty(
            $existingPresidentIds,
            'La base de test clubmanager_test ne doit contenir aucun compte PRESIDENT avant ce test.'
        );

        try {
            $barrier = microtime(true) + 0.4;
            $workerCode = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$email = (string) $argv[1];
$barrier = (float) $argv[2];

while (microtime(true) < $barrier) {
    usleep(5000);
}

try {
    app(App\Services\AdminService::class)->createInitialPresident([
        'nom' => 'Concurrence',
        'prenom' => 'Presidente',
        'email' => $email,
    ]);
    echo 'OK';
} catch (App\Exceptions\BusinessRuleException $e) {
    echo 'ERR:' . $e->errorCode . ':' . $e->statusCode;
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
                'DB_PASSWORD' => config('database.connections.mysql.password'),
                'MAIL_MAILER' => 'log',
            ]);

            $p1 = new Process([PHP_BINARY, '-r', $workerCode, $email1, (string) $barrier], base_path(), $env);
            $p2 = new Process([PHP_BINARY, '-r', $workerCode, $email2, (string) $barrier], base_path(), $env);

            $p1->start();
            $p2->start();
            $p1->wait();
            $p2->wait();

            $outputs = [trim($p1->getOutput()), trim($p2->getOutput())];
            sort($outputs);

            $this->assertSame(
                ['ERR:PRESIDENT_ALREADY_EXISTS:409', 'OK'],
                $outputs,
                'Résultats concurrents inattendus : '.json_encode($outputs).' | stderr: '.$p1->getErrorOutput().' / '.$p2->getErrorOutput()
            );

            $presidentEmail = app(InstitutionalEmailService::class)->emailForRole(Role::PRESIDENT);
            $presidents = Utilisateur::query()->where('role', Role::PRESIDENT)->get();
            $this->assertCount(1, $presidents);
            $this->assertSame($presidentEmail, $presidents->first()->email);
            $this->assertContains($presidents->first()->email_personnel, [$email1, $email2]);
        } finally {
            $presidentEmail = app(InstitutionalEmailService::class)->emailForRole(Role::PRESIDENT);
            DB::table('password_reset_tokens')
                ->whereIn('email', [$email1, $email2, $presidentEmail])
                ->delete();
            Utilisateur::query()
                ->whereIn('email', [$email1, $email2])
                ->orWhereIn('email_personnel', [$email1, $email2])
                ->delete();
        }
    }
}
