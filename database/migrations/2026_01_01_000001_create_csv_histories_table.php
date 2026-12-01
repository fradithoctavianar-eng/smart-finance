<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('csv_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->string('original_filename');
            $table->json('original_headers');
            $table->json('visible_columns');
            $table->json('column_mapping');
            $table->string('base_currency', 10)->default('IDR');
            $table->boolean('outlier_filtered')->default(false);
            $table->string('recommended_model')->nullable();
            $table->text('recommendation_reason')->nullable();
            $table->json('forecast_results')->nullable();
            $table->json('summary_metrics')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('csv_histories');
    }
};
