<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('csv_history_id')->constrained('csv_histories')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('transaction_date');
            $table->enum('type', ['income', 'expense'])->default('expense');
            $table->decimal('original_amount', 18, 2);
            $table->string('original_currency', 10)->default('IDR');
            $table->decimal('converted_amount', 18, 2);
            $table->string('category')->default('Umum');
            $table->string('description')->nullable();
            $table->boolean('is_outlier')->default(false);
            $table->json('raw_row')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'csv_history_id', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
