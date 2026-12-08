<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Support\CandidateDatabase;
use App\Recruitment\Support\RecruiterScope;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The Candidate Database menu: one row per person over applicants, candidates and the talent pool (read only). */
class CandidateDatabaseController extends BaseController
{
	/**
	 * GET /candidate-database?search=&source_type=&source_name=&education=&stage=&blacklisted=&applied_from=&applied_to=&updated_from=&updated_to=&per_page=
	 * One row per person (email), newest change first. See CandidateDatabase::people() for how the filters work.
	 */
	public function index(Request $request, RecruiterScope $scope)
	{
		// the database spans every PTK, so a recruiter has no part of it: an empty page, not an error (the screen has other tabs)
		if (!$this->seesAll($request, $scope)) {
			return $this->jsonTrue(['data' => [], 'meta' => ['current_page' => 1, 'per_page' => $this->perPage($request), 'total' => 0, 'last_page' => 1]]);
		}

		$filters = $this->filters($request);

		$page = CandidateDatabase::people($filters)->paginate($this->perPage($request));

		return $this->jsonTrue([
			'data' => CandidateDatabase::present($page->getCollection()),
			'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
		]);
	}

	/**
	 * GET /candidate-database/export?(same filters as the list) — every matching person in one answer, no paging; the front end
	 * builds the file. Same row shape as the list.
	 */
	public function export(Request $request, RecruiterScope $scope)
	{
		if (!$this->seesAll($request, $scope)) return $this->jsonTrue(['data' => []]);

		$rows = [];
		foreach (CandidateDatabase::people($this->filters($request))->get()->chunk(500) as $chunk) {
			array_push($rows, ...CandidateDatabase::present($chunk));
		}

		return $this->jsonTrue(['data' => $rows]);
	}

	/** Both menus read this data: the Candidate Database and the Candidate Personal Data Center (each has its own view_all key). */
	private function seesAll(Request $request, RecruiterScope $scope): bool
	{
		return $scope->seesAll($request, 'recruitment_candidate_database') || $scope->seesAll($request, 'recruitment_candidate_personal_data_center');
	}

	/** @return array<string, mixed> the validated list filters (shared by the list and the export) */
	private function filters(Request $request): array
	{
		// stage takes one or several names: ?stage=candidate,shortlisted (or stage[]=...)
		if (is_string($request->query('stage'))) $request->merge(['stage' => array_values(array_filter(array_map('trim', explode(',', $request->query('stage')))))]);

		return $request->validate([
			'stage' => ['nullable', 'array'],
			'stage.*' => ['string', Rule::in(CandidateDatabase::stageNames())],
			'blacklisted' => ['nullable', 'boolean'],
			'search' => ['nullable', 'string', 'max:100'],
			'source_type' => ['nullable', Rule::in(CandidateDatabase::SOURCE_TYPES)],
			'source_name' => ['nullable', 'string', 'max:10'],
			'education' => ['nullable', 'string', 'max:10'],
			'applied_from' => ['nullable', 'date_format:Y-m-d'],
			'applied_to' => ['nullable', 'date_format:Y-m-d'],
			'updated_from' => ['nullable', 'date_format:Y-m-d'],
			'updated_to' => ['nullable', 'date_format:Y-m-d'],
		]);
	}

	/** GET /candidate-database/{email} — one person with the nested detail of their freshest candidate. 404 when the email is unknown. */
	public function show(Request $request, RecruiterScope $scope, string $email)
	{
		if (!$this->seesAll($request, $scope)) return $this->jsonFalse('The candidate database is not open to a recruiter.', 403);

		$email = strtolower(trim($email)); // Laravel already decoded it: a second urldecode would turn a "+" into a space
		$person = CandidateDatabase::people()->where('u.email', $email)->first();
		if (!$person) return $this->jsonFalse('Candidate not found.', 404);

		return $this->jsonTrue(['data' => CandidateDatabase::present(collect([$person]), true)[0]]);
	}
}
