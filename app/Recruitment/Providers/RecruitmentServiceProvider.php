<?php

namespace App\Recruitment\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * The container values the recruitment code reads with resolve(): the database names (talent_recruitment and the HR
 * databases it joins), the salt and the token settings. Copied from api-portal-recruitment's AppServiceProvider; the
 * portal's Sanctum, audit and destructive-command hooks are not copied (HRIS has its own).
 */
class RecruitmentServiceProvider extends ServiceProvider
{
	public function register(): void
	{
	}

	public function boot(): void
	{
		app()->instance('db_prefix', (string) getenv('DB_PREFIX'));
		app()->instance('db_default', (string) getenv('DB_DATABASE'));
		app()->instance('db_hr_master', getenv('DB_HR_MASTER_DATABASE') . '.');
		app()->instance('db_hr_transaksi', getenv('DB_HR_TRANSAKSI_DATABASE') . '.');
		app()->instance('db_talent_acquisition', getenv('DB_DATABASE') . '.');
		app()->instance('db_psikotes', getenv('DB_PSIKOTES_DATABASE') . '.');
		app()->instance('db_informance', getenv('DB_INFORMANCE_DATABASE') . '.');
		app()->instance('db_ess_mst', getenv('DB_ESS_MASTER_DATABASE') . '.');
		app()->instance('db_ess_trn', getenv('DB_ESS_TRANSACTION_DATABASE') . '.');
		app()->instance('db_talent_development', getenv('DB_TALENT_DEVELOPMENT_DATABASE') . '.');
		app()->instance('db_bsc', getenv('DB_BSC_DATABASE') . '.');
		app()->instance('db_talent_recruitment', getenv('DB_TALENT_RECRUITMENT_DATABASE') . '.');
		app()->instance('db_payroll', getenv('DB_PAYROLL_DATABASE') . '.');
		app()->instance('app_salt', env('APP_SALT', '-'));
		app()->instance('app_env', env('APP_ENV', 'PRODUCTION'));
		app()->instance('app_timezone', env('APP_TIMEZONE', 'Asia/Jakarta'));
		app()->instance('app_token_setting', env('APP_TOKEN_SETTING', 'multiple'));
		app()->instance('token_ability_single', env('TOKEN_ABILITY_SINGLE', ['read', 'write', 'update']));
		app()->instance('token_ability_multiple', env('TOKEN_ABILITY_MULTIPLE', ['read', 'write', 'update']));
	}
}
