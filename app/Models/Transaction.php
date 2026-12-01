<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'csv_history_id',
        'user_id',
        'transaction_date',
        'type',
        'original_amount',
        'original_currency',
        'converted_amount',
        'category',
        'description',
        'is_outlier',
        'raw_row',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date:Y-m-d',
            'original_amount' => 'float',
            'converted_amount' => 'float',
            'is_outlier' => 'boolean',
            'raw_row' => 'array',
        ];
    }

    public function csvHistory(): BelongsTo
    {
        return $this->belongsTo(CsvHistory::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
