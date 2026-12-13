<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('operations_financieres', function (Blueprint $table): void {
            $table->boolean('est_regularisation')
                ->default(false)
                ->after('justificatif')
                ->index();

            $table->unsignedBigInteger('operation_origine_id')
                ->nullable()
                ->after('est_regularisation')
                ->index();

            $table->text('motif_regularisation')
                ->nullable()
                ->after('operation_origine_id');

            $table->foreign('operation_origine_id')
                ->references('id')
                ->on('operations_financieres')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('operations_financieres', function (Blueprint $table): void {
            $table->dropForeign(['operation_origine_id']);
            $table->dropColumn([
                'motif_regularisation',
                'operation_origine_id',
                'est_regularisation',
            ]);
        });
    }
};
