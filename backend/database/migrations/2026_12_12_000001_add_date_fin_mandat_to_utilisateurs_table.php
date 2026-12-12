<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            $table->dateTime('date_fin_mandat')->nullable()->index()->after('compte_actif');
            $table->index(['role', 'compte_actif']);
        });
    }

    public function down(): void
    {
        Schema::table('utilisateurs', function (Blueprint $table) {
            $table->dropIndex(['role', 'compte_actif']);
            $table->dropIndex(['date_fin_mandat']);
            $table->dropColumn('date_fin_mandat');
        });
    }
};
