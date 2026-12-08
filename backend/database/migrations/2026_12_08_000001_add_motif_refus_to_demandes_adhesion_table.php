<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('demandes_adhesion', function (Blueprint $table) {
            $table->text('motif_refus')->nullable()->after('statut');
        });
    }

    public function down(): void
    {
        Schema::table('demandes_adhesion', function (Blueprint $table) {
            $table->dropColumn('motif_refus');
        });
    }
};
