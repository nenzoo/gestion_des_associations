<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inscriptions', function (Blueprint $table) {
            $table->decimal('montant_tarif', 10, 2)->default(0.00)->after('statut');
            $table->dateTime('date_expiration_paiement')->nullable()->after('montant_tarif');
            $table->dateTime('date_confirmation_paiement')->nullable()->after('date_expiration_paiement');
            $table->foreignId('confirme_par_utilisateur_id')
                ->nullable()
                ->after('date_confirmation_paiement')
                ->constrained('utilisateurs')
                ->restrictOnDelete();

            $table->index(
                ['statut', 'date_expiration_paiement'],
                'inscriptions_statut_expiration_index'
            );
        });
    }

    public function down(): void
    {
        Schema::table('inscriptions', function (Blueprint $table) {
            $table->dropIndex('inscriptions_statut_expiration_index');
            $table->dropForeign(['confirme_par_utilisateur_id']);
            $table->dropColumn([
                'montant_tarif',
                'date_expiration_paiement',
                'date_confirmation_paiement',
                'confirme_par_utilisateur_id',
            ]);
        });
    }
};
