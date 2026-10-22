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

        // Configure rate limiting.
        //
        // Convention: every limiter keys by authenticated user ID when the
        // request has a user, otherwise by client IP. This matters for the
        // multi-tenant E2E suite and for real deployments behind shared egress
        // IPs (NAT, cloud runners) — a shared IP must not cause unrelated
        // users to throttle each other.
        //
        // General API rate limit: 300 requests/min per user, 60/min per IP for
        // unauthenticated callers. Applied to the main authenticated route
        // group so dashboard/page-load traffic is not exposed to unbounded
        // hammering.
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(300)->by($request->user()->id)
                : Limit::perMinute(60)->by($request->ip());
        });

        // Login: 5 attempts per minute per (phone, IP) pair. Different accounts
        // get independent buckets so an E2E run that authenticates as many
        // distinct users does not starve one account with another's traffic.
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('phone').'|'.$request->ip());
        });

        // CSV import: heavy network+CPU operation, 10 imports per hour per user.
        RateLimiter::for('import.customers', function (Request $request) {
            return Limit::perHour(10)->by($request->user()?->id ?? $request->ip());
        });

        // Delivery batch generation: 30 per hour per user.
        RateLimiter::for('deliveries.generate', function (Request $request) {
            return Limit::perHour(30)->by($request->user()?->id ?? $request->ip());
        });

        // Monthly invoice generation: 20 per hour per user.
        RateLimiter::for('invoices.generate', function (Request $request) {
            return Limit::perHour(20)->by($request->user()?->id ?? $request->ip());
        });

        // Supplier statement generation: 15 per hour per user for single
        // statements, 5 per hour for the bulk "generate all" endpoint.
        RateLimiter::for('statements.generate', function (Request $request) {
            return Limit::perHour(15)->by($request->user()?->id ?? $request->ip());
        });
        RateLimiter::for('statements.generate-all', function (Request $request) {
            return Limit::perHour(5)->by($request->user()?->id ?? $request->ip());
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
