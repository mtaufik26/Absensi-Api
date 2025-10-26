<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\DB;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot()
    {
        // Set timezone PostgreSQL ke Asia/Jakarta
        if (DB::connection() instanceof \Illuminate\Database\PostgresConnection) {
            DB::statement("SET timezone = 'Asia/Jakarta'");
        }
    }
}
