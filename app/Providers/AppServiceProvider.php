<?php

namespace App\Providers;

use App\Contracts\SmsSender;
use App\Models\Dealer;
use App\Models\Inventory;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Models\Wishlist;
use App\Observers\InventoryObserver;
use App\Observers\ListingModerationObserver;
use App\Observers\WishlistObserver;
use App\Sms\LogSmsSender;
use App\Sms\TwilioSmsSender;
use App\Sms\WebhookSmsSender;
use App\Support\FinanceHrTenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SmsSender::class, function ($app): SmsSender {
            return match ($app['config']->get('sms.driver')) {
                'twilio' => new TwilioSmsSender(
                    accountSid: $app['config']->get('sms.twilio.account_sid'),
                    authToken: $app['config']->get('sms.twilio.auth_token'),
                    from: $app['config']->get('sms.twilio.from'),
                ),
                'webhook' => new WebhookSmsSender(
                    url: $app['config']->get('sms.webhook.url'),
                    timeoutSeconds: $app['config']->get('sms.webhook.timeout'),
                    bearerToken: $app['config']->get('sms.webhook.bearer_token'),
                ),
                default => new LogSmsSender,
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('api-v1', function (Request $request): Limit {
            return Limit::perMinute(480)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth-login', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('auth-register', fn (Request $request): Limit => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('auth-register-verify', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('auth-google', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        Relation::morphMap([
            'dealer' => Dealer::class,
            'listing' => Listing::class,
            'order' => Order::class,
            'user' => User::class,
        ]);

        Inventory::observe(InventoryObserver::class);
        Listing::observe(ListingModerationObserver::class);
        Wishlist::observe(WishlistObserver::class);

        Route::bind('department', fn (string $value) => FinanceHrTenant::resolveDepartment(auth()->user(), $value));
        Route::bind('employee', fn (string $value) => FinanceHrTenant::resolveEmployee(auth()->user(), $value));
        Route::bind('chartOfAccount', fn (string $value) => FinanceHrTenant::resolveChartOfAccount(auth()->user(), $value));
        Route::bind('journalEntry', fn (string $value) => FinanceHrTenant::resolveJournalEntry(auth()->user(), $value));
        Route::bind('expense', fn (string $value) => FinanceHrTenant::resolveExpense(auth()->user(), $value));
        Route::bind('payrollRun', fn (string $value) => FinanceHrTenant::resolvePayrollRun(auth()->user(), $value));
        Route::bind('attendanceLog', fn (string $value) => FinanceHrTenant::resolveAttendanceLog(auth()->user(), $value));
        Route::bind('leaveRequest', fn (string $value) => FinanceHrTenant::resolveLeaveRequest(auth()->user(), $value));
    }
}
