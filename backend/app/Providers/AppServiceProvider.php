<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Business;
use App\Models\Customer;
use App\Models\ProductVariant;
use App\Models\User;
use App\Observers\CustomerObserver;
use App\Observers\ProductVariantObserver;
use App\Services\Accounting\LedgerService;
use App\Services\Billing\PriceCalculatorService;
use App\Services\Delivery\AutoAssignmentService;
use App\Services\Delivery\DeliveryGeneratorService;
use App\Services\Inventory\StockMovementService;
use App\Services\Sales\POSService;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register all services as singletons for dependency injection
        $this->app->singleton(PriceCalculatorService::class);
        $this->app->singleton(DeliveryGeneratorService::class);
        $this->app->singleton(AutoAssignmentService::class);
        $this->app->singleton(StockMovementService::class);
        $this->app->singleton(LedgerService::class);
        $this->app->singleton(POSService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Set default timezone for Carbon (IST for Indian businesses)
        // This ensures all Carbon date operations use Asia/Kolkata timezone
        date_default_timezone_set('Asia/Kolkata');
        Carbon::setLocale('en');

        // Register model observers for audit trail
        Customer::observe(CustomerObserver::class);
        ProductVariant::observe(ProductVariantObserver::class);

        // Configure explicit route model binding for Business model with UUID support
        \Illuminate\Support\Facades\Route::model('business', Business::class);

        // Configure rate limiting
        // Authenticated users: 300 requests/min (sufficient for dashboard/page loads)
        // Unauthenticated: 60 requests/min (stricter for security)
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(300)->by($request->user()->id)
                : Limit::perMinute(60)->by($request->ip());
        });

        // Configure login rate limiting
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('phone').'|'.$request->ip());
        });

        // Customize Sanctum to include soft-deleted users during authentication
        // This allows our middleware to properly handle soft-deleted users with 403
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid) {
            if (! $isValid) {
                return null;
            }

            // Retrieve user including soft-deleted ones
            return User::withTrashed()->find($token->tokenable_id);
        });
    }
}
