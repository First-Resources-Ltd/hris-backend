<?php

namespace App\Providers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;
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
        $this->app->bind('user_agent', function ($app) {
            return null; // Default value if user agent is not captured yet
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Schema::defaultStringLength(150);
        config(['app.locale' => 'id']);
        Carbon::setLocale('id');
        date_default_timezone_set('Asia/Jakarta');
        app()->instance('app_env', env('APP_ENV', 'PRODUCTION'));
        app()->instance('token_ability_single', env('TOKEN_ABILITY_SINGLE', ['read', 'write', 'update']));
        app()->instance('token_ability_multiple', env('TOKEN_ABILITY_MULTIPLE', ['read', 'write', 'update']));
        app()->instance('app_token_setting', env('APP_TOKEN_SETTING', 'multiple'));
        app()->instance('app_salt', env('APP_SALT', '-'));
        app()->instance('app_timezone', env('APP_TIMEZONE', 'Asia/Jakarta'));
        app()->instance('default_password', env('DEFAULT_USER_PASS', 'FR123456'));
        app()->instance('company_group', getenv('COMPANY_GROUP'));
        app()->instance('db_prefix', getenv('DB_PREFIX'));
        app()->instance('db_default', getenv('DB_DATABASE'));
        app()->instance('db_hr_master', getenv('DB_HR_MASTER_DATABASE').'.');
        app()->instance('db_hr_transaksi', getenv('DB_HR_TRANSAKSI_DATABASE').'.');
        app()->instance('db_payroll', getenv('DB_PAYROLL_DATABASE').'.');
        app()->instance('db_ess_master', getenv('DB_ESS_MASTER_DATABASE').'.');
        app()->instance('db_ess_transaction', getenv('DB_ESS_TRN_DATABASE').'.');
        app()->instance('db_talent_development', (getenv('DB_TALENT_DEVELOPMENT_DATABASE') ?: 'talent_development').'.');
        app()->instance('db_talent_recruitment', (getenv('DB_TALENT_RECRUITMENT_DATABASE') ?: 'talent_recruitment').'.');
        app()->instance('PUSH_APP_ID', getenv('PUSH_APP_ID'));
        app()->instance('PUSH_TOKEN', getenv('PUSH_TOKEN'));
        app()->instance('PUSH_URL', getenv('PUSH_URL'));
        app()->instance('APP_URL', getenv('APP_URL'));
        app()->instance('cutoff', getenv('CUTOFF_DATE'));
        app()->instance('komponen_pph', getenv('KOMPONEN_PPH'));

    }
}
