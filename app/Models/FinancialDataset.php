<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialDataset extends Model
{
    protected $table = 'financial_datasets';

    protected $fillable = [
        'user_id',
        'title',
        'original_filename',
        'base_currency',
        'sheets_detected',
        'column_mapping',
        'cleaning_stats',
        'available_months',
        'cleaned_rows_json',
        'report_by_period_json',
        'forecast_by_period_json',
    ];

    protected $casts = [
        'sheets_detected' => 'array',
        'column_mapping' => 'array',
        'cleaning_stats' => 'array',
        'available_months' => 'array',
        'cleaned_rows_json' => 'array',
        'report_by_period_json' => 'array',
        'forecast_by_period_json' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
