<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\UserAccounts;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
    public function boot(Request $request): void
    {
        Paginator::useBootstrapFive();

        View::composer('layouts.navbar', function ($view) {
            $pendingRegistrantsCount = UserAccounts::where('application_status', 'pending')->count();
            $pendingAccountLinksCount = \App\Models\ConcessionerAccountLink::where('status', 'pending')->count();

            $openTicketCount = 0;
            if (Auth::guard('admins')->check()) {
                $openTicketCount = \App\Models\SupportTicket::where('status', 'open')->count();
            } elseif (Auth::guard('web')->check()) {
                $openTicketCount = \App\Models\SupportTicket::where('status', 'open')
                    ->where('user_id', Auth::guard('web')->id())
                    ->count();
            }

            $view->with([
                'pendingRegistrantsCount' => $pendingRegistrantsCount,
                'pendingAccountLinksCount' => $pendingAccountLinksCount,
                'pendingRegistrationTotal' => $pendingRegistrantsCount + $pendingAccountLinksCount,
                'openTicketCount' => $openTicketCount,
            ]);
        });

        View::composer('account-overview.partials.portal-navigation', function ($view) {
            $openTicketCount = 0;
            if (Auth::guard('web')->check()) {
                $openTicketCount = \App\Models\SupportTicket::where('status', 'open')
                    ->where('user_id', Auth::guard('web')->id())
                    ->count();
            }

            $view->with('openTicketCount', $openTicketCount);
        });

        if(Request::is('admin/*')) {

            Auth::shouldUse('admins');

            Gate::define('superadmin', function ($user) {
                return $user->user_type === 'superadmin';
            });

            Gate::define('admin', function ($user) {
                return in_array($user->user_type, ['admin', 'superadmin']);
            });

            Gate::define('technician', function ($user) {
                return $user->user_type === 'technician';
            });

            Gate::define('cashier', function ($user) {
                return $user->user_type === 'cashier';
            });

            Gate::define('inspector', function ($user) {
                return $user->user_type === 'inspector';
            });

        }

        if(Request::is('concessionaire/*')) {
            Auth::shouldUse('web');

            Gate::define('concessionaire', function ($user) {
                return true;
            });



        }



    }
}
