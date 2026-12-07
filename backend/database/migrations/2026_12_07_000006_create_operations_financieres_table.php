<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_financieres', function (Blueprint $table) {
            $table->id();
            $table->string('description', 255);
            $table->decimal('montant', 10, 2);
            $table->date('date_operation')->index();
            $table->string('type_operation', 30)->index();
            $table->foreignId('utilisateur_id')
                ->constrained('utilisateurs')
                ->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_financieres');
    }
};
