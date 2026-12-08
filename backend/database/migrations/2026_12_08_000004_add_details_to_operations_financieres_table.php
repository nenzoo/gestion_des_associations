<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_financieres', function (Blueprint $table) {
            $table->string('categorie', 50)->nullable()->index()->after('description');
            $table->text('note')->nullable()->after('type_operation');
            $table->string('justificatif', 255)->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('operations_financieres', function (Blueprint $table) {
            $table->dropIndex(['categorie']);
            $table->dropColumn(['categorie', 'note', 'justificatif']);
        });
    }
};
