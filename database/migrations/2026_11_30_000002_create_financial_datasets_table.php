<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('financial_datasets')) {
            Schema::create('financial_datasets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('title');
                $table->string('original_filename');
                $table->string('base_currency', 10)->default('IDR');
                $table->json('sheets_detected')->nullable();
                $table->json('column_mapping')->nullable();
                $table->json('cleaning_stats')->nullable();
                $table->json('available_months')->nullable();
                $table->longText('cleaned_rows_json')->nullable();
                $table->longText('report_by_period_json')->nullable();
                $table->longText('forecast_by_period_json')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_datasets');
    }
};
