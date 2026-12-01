<?php

namespace App\Providers;

use App\Models\CsvHistory;
use App\Policies\CsvHistoryPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Gate::policy(CsvHistory::class, CsvHistoryPolicy::class);
    }
}
