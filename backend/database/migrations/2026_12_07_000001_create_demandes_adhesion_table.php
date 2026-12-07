<?php

use App\Enums\StatutDemande;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('demandes_adhesion', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('email', 255)->index();
            $table->string('numero_etudiant', 20)->index();
            $table->dateTime('date_demande')->useCurrent();
            $table->string('statut', 30)->default(StatutDemande::EN_ATTENTE->value)->index();
            $table->timestamps();

            $table->index(['email', 'statut'], 'demandes_adhesion_email_statut_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_adhesion');
    }
};
