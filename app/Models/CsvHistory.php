<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CsvHistory extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'title',
        'original_filename',
        'original_headers',
        'visible_columns',
        'column_mapping',
        'base_currency',
        'outlier_filtered',
        'recommended_model',
        'recommendation_reason',
        'forecast_results',
        'summary_metrics',
    ];

    protected function casts(): array
    {
        return [
            'original_headers' => 'array',
            'visible_columns' => 'array',
            'column_mapping' => 'array',
            'outlier_filtered' => 'boolean',
            'forecast_results' => 'array',
            'summary_metrics' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }
}
