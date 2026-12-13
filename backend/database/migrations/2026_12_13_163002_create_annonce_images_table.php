<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('annonce_images', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('annonce_id')
                ->constrained('annonces')
                ->cascadeOnDelete();
            $table->string('image_path', 255);
            $table->string('legende', 255)->nullable();
            $table->unsignedSmallInteger('ordre')->default(0);
            $table->timestamps();

            $table->index(['annonce_id', 'ordre'], 'annonce_images_annonce_ordre_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('annonce_images');
    }
};
