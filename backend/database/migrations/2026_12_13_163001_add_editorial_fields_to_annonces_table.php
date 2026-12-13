<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('annonces', function (Blueprint $table): void {
            $table->string('type_publication', 30)
                ->default('ANNONCE_COURTE')
                ->after('titre')
                ->index();

            $table->string('resume', 500)
                ->nullable()
                ->after('categorie');
        });

        // Préserver toutes les anciennes annonces et générer un résumé cohérent
        // pour celles déjà enregistrées en base.
        DB::table('annonces')
            ->select(['id', 'contenu', 'resume'])
            ->orderBy('id')
            ->chunkById(100, function ($rows): void {
                foreach ($rows as $row) {
                    if ($row->resume !== null && trim((string) $row->resume) !== '') {
                        continue;
                    }

                    $plain = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $row->contenu)) ?? '');
                    $summary = $plain !== '' ? Str::limit($plain, 240, '…') : null;

                    DB::table('annonces')
                        ->where('id', $row->id)
                        ->update([
                            'type_publication' => 'ANNONCE_COURTE',
                            'resume' => $summary,
                        ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('annonces', function (Blueprint $table): void {
            $table->dropColumn(['resume', 'type_publication']);
        });
    }
};
