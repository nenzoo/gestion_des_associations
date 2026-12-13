<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_financieres_audits', function (Blueprint $table): void {
            $table->id();
            // Intentionnellement sans ON DELETE CASCADE afin de conserver la trace d'audit
            // même après suppression d'une opération durant sa journée d'enregistrement.
            $table->unsignedBigInteger('operation_financiere_id')->index();
            $table->foreignId('utilisateur_id')
                ->constrained('utilisateurs')
                ->restrictOnDelete();
            $table->string('action', 30)->index();
            $table->json('anciennes_valeurs')->nullable();
            $table->json('nouvelles_valeurs')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['operation_financiere_id', 'created_at'], 'ofa_operation_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_financieres_audits');
    }
};
