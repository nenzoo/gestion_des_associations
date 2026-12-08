<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->string('categorie', 50)->nullable()->index()->after('lieu');
            $table->decimal('tarif', 8, 2)->unsigned()->default(0.00)->after('capacite_max');
        });
    }

    public function down(): void
    {
        Schema::table('evenements', function (Blueprint $table) {
            $table->dropIndex(['categorie']);
            $table->dropColumn(['categorie', 'tarif']);
        });
    }
};
