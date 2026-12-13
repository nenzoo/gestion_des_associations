<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table): void {
            $table->string('email_personnel', 255)
                ->nullable()
                ->unique()
                ->after('email');
        });

        // Reprise non destructive des comptes responsables existants :
        // conserve leur adresse personnelle dans email_personnel et bascule leur identifiant
        // de connexion (email) vers l'adresse institutionnelle officielle @uiz.ma.
        $officeMapping = [
            'ADMINISTRATEUR' => 'admin@uiz.ma',
            'PRESIDENT' => 'president@uiz.ma',
            'SECRETAIRE' => 'secretaire@uiz.ma',
            'TRESORIER' => 'tresorier@uiz.ma',
        ];

        foreach ($officeMapping as $role => $institutionalEmail) {
            $alreadyAssigned = DB::table('utilisateurs')
                ->whereRaw('LOWER(email) = ?', [$institutionalEmail])
                ->exists();

            if ($alreadyAssigned) {
                continue;
            }

            $query = DB::table('utilisateurs')->where('role', $role);

            if ($role === 'ADMINISTRATEUR') {
                $holder = $query->orderBy('id')->first();
            } else {
                $holder = $query
                    ->whereNull('date_fin_mandat')
                    ->orderByDesc('compte_actif')
                    ->orderByDesc('id')
                    ->first();
            }

            if ($holder === null) {
                continue;
            }

            $currentEmail = mb_strtolower(trim((string) $holder->email));
            $personalEmail = $holder->email_personnel !== null && trim((string) $holder->email_personnel) !== ''
                ? mb_strtolower(trim((string) $holder->email_personnel))
                : $currentEmail;

            DB::table('utilisateurs')
                ->where('id', $holder->id)
                ->update([
                    'email_personnel' => $personalEmail,
                    'email' => $institutionalEmail,
                    'updated_at' => now(),
                ]);
        }
    }

    public function down(): void
    {
        $officeEmails = [
            'admin@uiz.ma',
            'president@uiz.ma',
            'secretaire@uiz.ma',
            'tresorier@uiz.ma',
        ];

        $holders = DB::table('utilisateurs')
            ->whereIn('email', $officeEmails)
            ->whereNotNull('email_personnel')
            ->get();

        foreach ($holders as $holder) {
            $personalEmail = mb_strtolower(trim((string) $holder->email_personnel));
            if ($personalEmail === '') {
                continue;
            }

            $conflict = DB::table('utilisateurs')
                ->where('email', $personalEmail)
                ->where('id', '!=', $holder->id)
                ->exists();

            if (! $conflict) {
                DB::table('utilisateurs')
                    ->where('id', $holder->id)
                    ->update([
                        'email' => $personalEmail,
                        'updated_at' => now(),
                    ]);
            }
        }

        Schema::table('utilisateurs', function (Blueprint $table): void {
            $table->dropUnique(['email_personnel']);
            $table->dropColumn('email_personnel');
        });
    }
};
