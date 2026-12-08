<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTechnicalTestResultModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The technical test result files of a candidate (the user's call, 2026-10-28): HR uploads them, then passes or fails the
 * technical test step (POST /candidates/{kode}/steps/technical_test/result). Stored in api-hris's storage under
 * technical_test/{kode_candidate}/.
 */
class TechnicalTestResultController extends BaseController
{
	private const EXTENSIONS = 'pdf,jpg,jpeg,png,zip,rar,doc,docx,xls,xlsx,ppt,pptx';

	/** GET /candidates/{kode}/technical-test-results */
	public function index(TrnCandidateModel $candidate)
	{
		return $this->jsonTrue(['data' => TrnTechnicalTestResultModel::where('kode_candidate', $candidate->kode)->orderBy('id')->get()]);
	}

	/** Why the files can no longer change: the step is not in the process, not open, or already decided. */
	private function locked(TrnCandidateModel $candidate)
	{
		if (!$candidate->isInProcess()) return $this->jsonFalse("A candidate who is {$candidate->status_rekrutmen->value} can no longer change the technical test.", 409);
		if ($response = $this->stepNotOpen($candidate, RecruitmentStep::TechnicalTest)) return $response;
		$row = $candidate->steps()->where('tahapan', RecruitmentStep::TechnicalTest->value)->first();
		if ($row?->hasil !== null) return $this->jsonFalse("The technical test has already been decided ({$row->hasil->value}).", 409);

		return null;
	}

	/** POST /candidates/{kode}/technical-test-results {file} (multipart; PDF, image, ZIP/RAR or Office, max 20 MB) */
	public function store(Request $request, TrnCandidateModel $candidate)
	{
		if ($response = $this->locked($candidate)) return $response;
		$request->validate(['file' => ['required', 'file', 'mimes:' . self::EXTENSIONS, 'max:20480']], [
			'file.mimes' => 'Upload a PDF, image, ZIP/RAR or Office file.',
			'file.max' => 'The file may be at most 20 MB.',
		]);

		$file = $request->file('file');
		$original = $file->getClientOriginalName();
		$path = CandidateFiles::store($file, CandidateFiles::HASIL_TES, $candidate->kode);
		if (!$path) return $this->jsonFalse('The file could not be saved.', 500);

		$nik = $this->nik($request);
		$row = TrnTechnicalTestResultModel::create([
			'kode_candidate' => $candidate->kode,
			'nama_file' => $original,
			'path' => $path,
			'ukuran' => $file->getSize(),
			'mime' => $file->getMimeType(),
			'created_by' => $nik,
			'updated_by' => $nik,
		]);
		$candidate->refreshStage();

		return $this->jsonTrue(['data' => $row, 'message' => 'Technical test result uploaded successfully.']);
	}

	private function find(TrnCandidateModel $candidate, int $id): TrnTechnicalTestResultModel
	{
		return TrnTechnicalTestResultModel::where('kode_candidate', $candidate->kode)->findOrFail($id);
	}

	/** GET /candidates/{kode}/technical-test-results/{id}/file — opened in a new tab (inline) where the browser can. */
	public function file(TrnCandidateModel $candidate, int $id)
	{
		$row = $this->find($candidate, $id);
		$response = $this->downloadFrom(CandidateFiles::diskOf($row->path, TrnTechnicalTestResultModel::DISK), $row->path, 'File not found.', array_filter(['Content-Type' => $row->mime]), $row->nama_file);
		if (method_exists($response, 'setContentDisposition')) $response->setContentDisposition('inline', $row->nama_file, Str::ascii($row->nama_file));

		return $response;
	}

	/** DELETE /candidates/{kode}/technical-test-results/{id} — only while the step is undecided. */
	public function destroy(TrnCandidateModel $candidate, int $id)
	{
		if ($response = $this->locked($candidate)) return $response;
		$row = $this->find($candidate, $id);
		CandidateFiles::delete($row->path, TrnTechnicalTestResultModel::DISK);
		$row->delete();
		$candidate->refreshStage();

		return $this->jsonTrue('Technical test result deleted successfully.');
	}
}
