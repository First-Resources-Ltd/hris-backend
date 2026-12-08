<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\InterviewKriteriaRequest;
use App\Recruitment\Models\MstInterviewKriteriaModel;
use Illuminate\Http\Request;

/**
 * Shared library of interview criteria (mst_interview_kriteria). Interviewers pick from it and may add new ones.
 * Once a criterion has been scored its text is locked; deactivate it and add a new one to change the wording.
 */
class InterviewKriteriaController extends BaseController
{
	/** Fields that make up what was asked; locked once the criterion is used. */
	private const TEXT_FIELDS = ['header', 'subheader', 'deskripsi'];

	/** GET /interview-kriteria?aktif=0|1&search=&per_page= — the master-data screen. */
	public function index(Request $request)
	{
		$query = MstInterviewKriteriaModel::query()
			->when($request->has('aktif'), fn($q) => $q->where('aktif', $request->boolean('aktif')))
			->when($request->query('search'), fn($q, $search) => $this->search($q, $search))
			->orderBy('header')
			->orderBy('subheader');

		return $this->jsonPaginated($query->paginate($this->perPage($request)));
	}

	/** GET /interview-kriteria/dropdown?search= — active criteria only, not paginated, it feeds the picker. */
	public function dropdown(Request $request)
	{
		$rows = MstInterviewKriteriaModel::query()
			->select(['id', 'header', 'subheader', 'deskripsi'])
			->where('aktif', true)
			->when($request->query('search'), fn($q, $search) => $this->search($q, $search))
			->orderBy('header')
			->orderBy('subheader')
			->get();

		return $this->jsonTrue(['data' => $rows]);
	}

	private function search($query, string $search)
	{
		return $query->where(fn($q) => $q
			->where('header', 'like', "%$search%")
			->orWhere('subheader', 'like', "%$search%"));
	}

	/** GET /interview-kriteria/{id} */
	public function show(MstInterviewKriteriaModel $kriteria)
	{
		return $this->jsonTrue(['data' => $kriteria]);
	}

	/** POST /interview-kriteria */
	public function store(InterviewKriteriaRequest $request)
	{
		$nik = $this->nik($request);
		$kriteria = MstInterviewKriteriaModel::create([...$request->validated(), 'created_by' => $nik, 'updated_by' => $nik]);

		return $this->jsonTrue(['data' => $kriteria->refresh(), 'message' => 'Interview kriteria created successfully.']);
	}

	/** PUT/PATCH /interview-kriteria/{id} — only aktif can change once the criterion has been scored. */
	public function update(InterviewKriteriaRequest $request, MstInterviewKriteriaModel $kriteria)
	{
		$data = $request->validated();

		$kriteria->fill($data);
		if ($kriteria->isDirty(self::TEXT_FIELDS) && $kriteria->isUsed()) {
			return $this->jsonFalse('This criterion has been used in a score, so its text cannot change. Deactivate it and add a new one.', 409);
		}

		$kriteria->updated_by = $this->nik($request);
		$kriteria->save();

		return $this->jsonTrue(['data' => $kriteria->refresh(), 'message' => 'Interview kriteria updated successfully.']);
	}

	/**
	 * DELETE /interview-kriteria/{id} — refused once scored; deactivate it instead. A criterion that is only in
	 * templates can be deleted: it drops out of them (FK cascade).
	 */
	public function destroy(MstInterviewKriteriaModel $kriteria)
	{
		return $this->deleteOrConflict($kriteria, 'Interview kriteria');
	}
}
