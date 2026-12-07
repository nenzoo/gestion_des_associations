<?php

use App\Enums\StatutInscription;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inscriptions', function (Blueprint $table) {
            $table->id();
            $table->dateTime('date_inscription')->useCurrent();
            $table->string('statut', 30)->default(StatutInscription::ACTIVE->value)->index();
            $table->foreignId('utilisateur_id')
                ->constrained('utilisateurs')
                ->restrictOnDelete();
            $table->foreignId('evenement_id')
                ->constrained('evenements')
                ->restrictOnDelete();
            $table->timestamps();

            $table->unique(['utilisateur_id', 'evenement_id'], 'inscriptions_utilisateur_evenement_unique');
            $table->index(['evenement_id', 'statut'], 'inscriptions_evenement_statut_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inscriptions');
    }
};
