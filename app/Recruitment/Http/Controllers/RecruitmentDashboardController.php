<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\RecruitmentDashboard;
use App\Recruitment\Support\RecruitmentInsights;
use Illuminate\Http\Request;

/** The recruitment dashboard (App\Recruitment\Support\RecruitmentDashboard). Spec 2026-11-06-recruitment-dashboard-design.md. */
class RecruitmentDashboardController extends BaseController
{
	/** GET /recruitment-dashboard?tahun=&bulan=&department= — tahun defaults to this year; no bulan = the whole year. */
	public function index(Request $request): mixed
	{
		if ($error = $this->invalid($request)) return $error;
		[$tahun, $bulan, $department] = $this->filters($request);

		return $this->jsonTrue(['data' => (new RecruitmentDashboard($tahun, $bulan, $department))->build()]);
	}

	/**
	 * GET /recruitment-dashboard/{tab}?tahun=&bulan=&department= — the other tabs (RecruitmentInsights): action (today, the period
	 * ignored), process, recruiters, demand.
	 */
	public function insights(Request $request, string $tab): mixed
	{
		if ($error = $this->invalid($request)) return $error;
		$insights = new RecruitmentInsights(...$this->filters($request));

		return $this->jsonTrue(['data' => match ($tab) {
			'action' => $insights->action(),
			'process' => $insights->process(),
			'recruiters' => $insights->recruiters(),
			'demand' => $insights->demand(),
		}]);
	}

	/** [tahun, bulan|null, department|null] */
	private function filters(Request $request): array
	{
		return [
			(int) $request->query('tahun', now(resolve('app_timezone'))->year),
			$request->filled('bulan') ? (int) $request->query('bulan') : null,
			$request->filled('department') ? (string) $request->query('department') : null,
		];
	}

	private function invalid(Request $request): mixed
	{
		$validator = validator($request->query(), [
			'tahun' => ['sometimes', 'integer', 'min:2000', 'max:2100'],
			'bulan' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:12'],
			'department' => ['sometimes', 'nullable', 'string', 'max:20'],
		]);
		if ($validator->fails()) {
			return $this->jsonFalse(['message' => 'Dashboard filter validation failed.', 'data' => $validator->errors()->getMessages()], 400);
		}

		return null;
	}

	/** GET /recruitment-dashboard/options — the years and departments to filter by. */
	public function options(): mixed
	{
		return $this->jsonTrue(['data' => RecruitmentDashboard::options()]);
	}
}
