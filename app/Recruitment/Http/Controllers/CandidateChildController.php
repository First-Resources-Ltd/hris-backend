<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\ApiRequest;
use App\Recruitment\Models\TrnCandidateModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * CRUD for the repeating groups of a candidate's details (family, training, job experience, references).
 * Each subclass names its model, form request and label; every query is scoped to the candidate in the URL,
 * so a row of another candidate answers 404.
 */
abstract class CandidateChildController extends BaseController
{
	/** @return class-string<Model> */
	abstract protected function model(): string;

	/** @return class-string<ApiRequest> */
	abstract protected function request(): string;

	abstract protected function label(): string;

	/** Resolving the form request from the container runs its validation, like a type-hinted parameter would. */
	protected function validated(): array
	{
		return app($this->request())->validated();
	}

	protected function find(TrnCandidateModel $candidate, int $id): Model
	{
		return $this->model()::where('kode_candidate', $candidate->kode)->findOrFail($id);
	}

	/** GET /candidates/{kode}/{group} */
	public function index(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => $this->model()::where('kode_candidate', $candidate->kode)->orderBy('id')->get()]);
	}

	/** GET /candidates/{kode}/{group}/{id} */
	public function show(TrnCandidateModel $candidate, int $id)
	{
		return $this->jsonTrue(['data' => $this->find($candidate, $id)]);
	}

	/** POST /candidates/{kode}/{group} */
	public function store(Request $request, TrnCandidateModel $candidate)
	{
		$nik = $this->nik($request);
		$row = $this->model()::create([
			...$this->validated(),
			'kode_candidate' => $candidate->kode,
			'created_by' => $nik,
			'updated_by' => $nik,
		]);

		return $this->jsonTrue(['data' => $row->refresh(), 'message' => "{$this->label()} created successfully."]);
	}

	/** PUT/PATCH /candidates/{kode}/{group}/{id} */
	public function update(Request $request, TrnCandidateModel $candidate, int $id)
	{
		$row = $this->find($candidate, $id);
		$row->update([...$this->validated(), 'updated_by' => $this->nik($request)]);

		return $this->jsonTrue(['data' => $row->refresh(), 'message' => "{$this->label()} updated successfully."]);
	}

	/** DELETE /candidates/{kode}/{group}/{id} */
	public function destroy(TrnCandidateModel $candidate, int $id)
	{
		return $this->deleteOrConflict($this->find($candidate, $id), $this->label());
	}
}
