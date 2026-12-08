<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Support\CandidateFiles;
use App\Recruitment\Enums\DocumentAdministrationStatus;
use App\Recruitment\Enums\DocumentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Http\Requests\DocumentUploadRequest;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnDocumentAdministrationItemModel;
use App\Recruitment\Models\TrnDocumentAdministrationModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\DocumentData;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * Portal 2 (/portal/document-administrations): the candidate sees the documents of their Administration
 * Form and uploads each one (an optional one may stay empty). These routes ignore the profile form's submit lock. Cancelled requests, who reviewed, and HR's fail
 * reason are never shown.
 */
class PortalDocumentAdministrationController extends BaseController
{
	/** Request and document fields the candidate sees. */
	private const VISIBLE = ['id', 'deadline', 'status'];
	private const VISIBLE_DOCUMENT = ['id', 'kode_dokumen', 'wajib', 'status', 'nama_file', 'data', 'uploaded_at', 'alasan_ditolak', 'has_file'];

	/**
	 * GET /portal/document-administrations — newest first, cancelled ones left out. Opens the documents from the Administration
	 * Form template first when the step is open and there are none yet.
	 */
	public function index(TrnCandidateModel $candidate)
	{
		$candidate->openDocumentAdministration(null);

		$requests = $this->requests($candidate)->with('items.dokumen')->orderByDesc('id')->get()
			->map(fn($documentAdministration) => $this->present($documentAdministration));

		return $this->jsonTrue(['data' => $requests]);
	}

	/**
	 * POST /portal/document-administrations/{id}/documents/{item}/upload (multipart, file, data) — while the request
	 * is open and the document not approved. Replaces the earlier file. data (JSON) is required for a document that has
	 * fields (DocumentData), read from the file in the browser and checked by the candidate. The deadline is not checked.
	 */
	public function upload(DocumentUploadRequest $request, TrnCandidateModel $candidate, int $id, int $item)
	{
		[$documentAdministration, $document] = $this->find($candidate, $id, $item);
		if (!$candidate->isInProcess() || !$documentAdministration->isOpen()) {
			return $this->jsonFalse('These documents can no longer be uploaded.', 409);
		}
		if (!$document->status->acceptsUpload()) {
			return $this->jsonFalse('This document has already been approved.', 409);
		}
		[$data, $errors] = DocumentData::validate($document->kode_dokumen, DocumentData::fromRequest($request->input('data')), $candidate);
		if ($errors) return $this->jsonFalse(['message' => 'Please check the data of this document.', 'data' => $errors], 400);

		$document->replaceFile($request->file('file'), function (array $file) use ($document, $documentAdministration, $candidate, $data) {
			$document->update([
				...$file,
				'data' => $data,
				'status' => DocumentStatus::Uploaded,
				'uploaded_by' => null,
				'alasan_ditolak' => null,
				'reviewed_at' => null,
				'reviewed_by' => null,
			]);
			CandidateHistory::log($candidate, CandidateAction::DocumentUploaded, RecruitmentStep::DocumentAdministration, [
				'reference' => $documentAdministration->id, 'note' => $document->dokumen?->nama ?? "Document #{$document->id}",
			]);
		});

		return $this->jsonTrue([
			'data' => $this->present($documentAdministration->refresh()->load('items.dokumen')),
			'message' => 'Your document has been uploaded.',
		]);
	}

	/**
	 * PUT /portal/document-administrations/{id}/documents/{item}/data {data} — corrects the data of an uploaded document without a new
	 * file, while the request is open and the document not approved. A rejected document goes back to HR's review.
	 */
	public function saveData(Request $request, TrnCandidateModel $candidate, int $id, int $item)
	{
		[$documentAdministration, $document] = $this->find($candidate, $id, $item);
		if (!$candidate->isInProcess() || !$documentAdministration->isOpen()) {
			return $this->jsonFalse('These documents can no longer be changed.', 409);
		}
		if (!DocumentData::has($document->kode_dokumen)) return $this->jsonFalse('This document has no data to fill in.', 400);
		if (!$document->status->acceptsUpload()) return $this->jsonFalse('This document has already been approved.', 409);
		if (!$document->file_url) return $this->jsonFalse('Upload the document first.', 409);
		[$data, $errors] = DocumentData::validate($document->kode_dokumen, DocumentData::fromRequest($request->input('data')), $candidate);
		if ($errors) return $this->jsonFalse(['message' => 'Please check the data of this document.', 'data' => $errors], 400);

		$document->update([
			'data' => $data,
			'status' => DocumentStatus::Uploaded,
			'alasan_ditolak' => null,
			'reviewed_at' => null,
			'reviewed_by' => null,
		]);
		CandidateHistory::log($candidate, CandidateAction::DocumentUploaded, RecruitmentStep::DocumentAdministration, [
			'reference' => $documentAdministration->id, 'note' => ($document->dokumen?->nama ?? "Document #{$document->id}") . ', data corrected',
		]);

		return $this->jsonTrue([
			'data' => $this->present($documentAdministration->refresh()->load('items.dokumen')),
			'message' => 'Your document data has been saved.',
		]);
	}

	/** GET /portal/document-administrations/{id}/documents/{item}/file — the candidate's own file. */
	public function file(TrnCandidateModel $candidate, int $id, int $item)
	{
		[, $document] = $this->find($candidate, $id, $item);

		return $this->downloadFrom(CandidateFiles::diskOf($document->file_url, TrnDocumentAdministrationItemModel::DISK), $document->file_url, 'Document not found.', [], $document->nama_file);
	}

	private function requests(TrnCandidateModel $candidate)
	{
		return $candidate->documentAdministrations()->where('status', '!=', DocumentAdministrationStatus::Cancelled->value);
	}

	/** The candidate's own request and document; anything else answers 404. */
	private function find(TrnCandidateModel $candidate, int $id, int $item): array
	{
		$documentAdministration = $this->requests($candidate)->findOrFail($id);

		return [$documentAdministration, $documentAdministration->items()->findOrFail($item)];
	}

	private function present(TrnDocumentAdministrationModel $documentAdministration): array
	{
		return [
			...Arr::only($documentAdministration->toArray(), self::VISIBLE),
			'documents' => $documentAdministration->items->map(fn($document) => [
				...Arr::only($document->toArray(), self::VISIBLE_DOCUMENT),
				'nama' => $document->dokumen->nama,
				'deskripsi' => $document->dokumen->deskripsi,
			])->values(),
		];
	}
}
