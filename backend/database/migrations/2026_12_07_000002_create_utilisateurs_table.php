<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('utilisateurs', function (Blueprint $table) {
            $table->id();
            $table->string('nom', 100);
            $table->string('prenom', 100);
            $table->string('email', 255)->unique();
            $table->string('mot_de_passe');
            $table->string('telephone', 30)->nullable();
            $table->string('numero_etudiant', 20)->nullable()->unique();
            $table->string('role', 30)->index();
            $table->string('statut_adhesion', 30)->nullable()->index();
            $table->text('motif_revocation')->nullable();
            $table->dateTime('date_revocation')->nullable();
            $table->foreignId('demande_adhesion_id')
                ->nullable()
                ->unique()
                ->constrained('demandes_adhesion')
                ->restrictOnDelete();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('utilisateurs');
    }
};
