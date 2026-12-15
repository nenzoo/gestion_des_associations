<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_financieres', function (Blueprint $table) {
            $table->foreignId('inscription_id')
                ->nullable()
                ->after('operation_origine_id')
                ->constrained('inscriptions')
                ->restrictOnDelete();

            $table->unique('inscription_id', 'operations_financieres_inscription_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('operations_financieres', function (Blueprint $table) {
            $table->dropUnique('operations_financieres_inscription_id_unique');
            $table->dropForeign(['inscription_id']);
            $table->dropColumn('inscription_id');
        });
    }
};
