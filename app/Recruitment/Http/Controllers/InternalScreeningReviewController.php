<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Support\CandidateEmails;
use App\Recruitment\Support\ScreeningReview;
use App\Recruitment\Support\TalentRequest;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The screening approvals of one employee, for MSS (spec 2026-11-04-screening-user-approval-design.md), called by
 * api-employee-self-service through /internal/* (InternalKey: the key header + the employee's `nik`). Plain JSON. Only the
 * review's users (the PTK creator and its approvers, stored at HR's Pass) see or decide it (403 otherwise).
 */
class InternalScreeningReviewController extends BaseController
{
	/**
	 * GET /internal/screening-reviews?nik=&status=pending|decided&page=&limit= — newest first; `counts` {pending, decided}.
	 * decided = approved, rejected or cancelled.
	 */
	public function index(Request $request): mixed
	{
		$nik = $this->nik($request);
		$data = $request->validate([
			'status' => ['nullable', 'in:pending,decided'],
			'page' => ['nullable', 'integer', 'min:1'],
			'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
		]);
		$limit = (int) ($data['limit'] ?? 20);
		$page = (int) ($data['page'] ?? 1);

		$mine = fn() => TrnCandidateScreeningReviewModel::whereHas('reviewers', fn($q) => $q->where('nik', $nik));
		$query = $mine();
		($data['status'] ?? 'pending') === 'pending'
			? $query->where('status', ScreeningReviewStatus::Pending->value)
			: $query->where('status', '!=', ScreeningReviewStatus::Pending->value);
		$total = (clone $query)->count();
		$reviews = $query->with('candidate')->orderByDesc('id')->forPage($page, $limit)->get();
		$pending = $mine()->where('status', ScreeningReviewStatus::Pending->value)->count();

		return $this->jsonTrue([
			'data' => $reviews->map(fn($review) => $this->listItem($review, $nik))->values(),
			'counts' => ['pending' => $pending, 'decided' => $mine()->count() - $pending],
			'current_page' => $page,
			'total_page' => (int) max(1, ceil($total / $limit)),
			'total' => $total,
			'is_encrypt' => false,
		]);
	}

	/** GET /internal/screening-reviews/{id}?nik= — the list fields, the candidate's summary and `can_decide`. */
	public function show(Request $request, int $id): mixed
	{
		$review = $this->mine($request, $id);
		$candidate = $review->candidate;
		$detail = $candidate->detail;
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$name = fn(string $table, ?string $kode) => $kode ? DB::table($hrMaster . $table)->where('kode', $kode)->value('nama') : null;
		// The profile form the candidate filled in when applying (trn_applied_candidate). trn_candidate holds the fields HR or a
		// resubmit can change, so those win; the rest only lives on the application. HR-sourced candidates have no application.
		$applied = $candidate->appliedCandidate;
		$birthDate = $applied?->tanggal_lahir ?? ($detail?->tanggal_lahir ? Carbon::parse($detail->tanggal_lahir) : null);

		return $this->jsonTrue(['data' => [
			...$this->listItem($review, $this->nik($request)),
			'review' => ScreeningReview::present($review),
			'candidate' => [
				'nama' => $candidate->fullName(),
				'jenis_kelamin' => $detail?->jenis_kelamin,
				'usia' => $birthDate?->age,
				// Profile form (2026-11-24): everything the candidate filled in, for the MSS candidate approval.
				'email' => $candidate->email ?? $applied?->email,
				'no_hp' => $candidate->no_hp ?? $applied?->no_hp,
				'tanggal_lahir' => $birthDate?->format('Y-m-d'),
				'domisili' => $name('mst_provinsi', $candidate->kode_domisili),
				'pendidikan_terakhir' => $applied?->pendidikan_terakhir,
				'is_fresh_graduate' => (bool) $candidate->is_fresh_graduate,
				'tahun_pengalaman' => $candidate->tahun_pengalaman,
				'posisi_pengalaman' => $applied?->posisi_pengalaman,
				'has_cv' => (bool) $candidate->cv_url,
			],
			'pendidikan' => $detail ? [
				'jenjang' => $detail->jenjang,
				'institusi' => $name('mst_institusi_pendidikan', $detail->kode_institusi_pendidikan),
				'jurusan' => $name('mst_jurusan_pendidikan', $detail->kode_jurusan_pendidikan),
				'fakultas' => $detail->fakultas,
				'ipk' => $detail->ipk !== null ? (float) $detail->ipk : null,
				'tahun_mulai' => $detail->tahun_mulai,
				'tahun_selesai' => $detail->tahun_selesai,
			] : null,
			'pengalaman_kerja' => $candidate->jobExperiences()->orderByDesc('tanggal_mulai')->get()->map(fn($row) => [
				'nama_perusahaan' => $row->nama_perusahaan,
				'posisi' => $row->posisi_terakhir,
				'lokasi' => $row->lokasi_kerja,
				'tanggal_mulai' => $row->tanggal_mulai ? Carbon::parse($row->tanggal_mulai)->format('Y-m') : null,
				'tanggal_selesai' => $row->tanggal_selesai ? Carbon::parse($row->tanggal_selesai)->format('Y-m') : null,
				'tanggung_jawab' => $row->tanggung_jawab,
			])->values(),
			'gaji' => [
				'saat_ini' => $detail?->gaji_saat_ini !== null ? (float) $detail->gaji_saat_ini : null,
				'diharapkan' => $detail?->gaji_diharapkan !== null ? (float) $detail->gaji_diharapkan : null,
			],
		], 'is_encrypt' => false]);
	}

	/** GET /internal/screening-reviews/{id}/cv?nik= — the candidate's CV (PDF), 404 when there is none. */
	public function cv(Request $request, int $id): mixed
	{
		return $this->downloadCv($this->mine($request, $id)->candidate->cv_url);
	}

	/** POST /internal/screening-reviews/{id}/approve {nik} — screening passes; the next stage opens. */
	public function approve(Request $request, int $id): mixed
	{
		return $this->decide($request, $id, true, null);
	}

	/** POST /internal/screening-reviews/{id}/reject {nik, alasan: 5–1000 chars} — the candidate fails (not emailed). */
	public function reject(Request $request, int $id): mixed
	{
		$validator = validator($request->all(), ['alasan' => ['required', 'string', 'min:5', 'max:1000']], [
			'alasan.required' => 'Please type the reason for rejecting.', 'alasan.min' => 'The reason must be at least 5 characters.',
		]);
		if ($validator->fails()) {
			return $this->jsonFalse(['message' => $validator->errors()->first(), 'data' => ['reason' => 'alasan_invalid', 'errors' => $validator->errors()->getMessages()]], 400);
		}

		return $this->decide($request, $id, false, $request->input('alasan'));
	}

	private function decide(Request $request, int $id, bool $approve, ?string $alasan): mixed
	{
		$error = ScreeningReview::decide($id, $this->nik($request), $approve, $alasan);
		if ($error) {
			[$code, $message, $data] = $error;
			return $this->jsonFalse(['message' => $message, 'data' => $data], $code);
		}

		$review = TrnCandidateScreeningReviewModel::find($id);
		$waiting = $approve && $review?->isPending(); // approval 1 only: approval 2 still has to decide

		return $this->jsonTrue([
			'data' => ScreeningReview::present($review),
			'message' => $waiting ? 'Your approval was recorded. Waiting for approval 2.' : ($approve ? 'The candidate was approved.' : 'The candidate was rejected.'),
			'is_encrypt' => false,
		]);
	}

	/** The review when this employee is one of its users: 404 unknown, 403 someone else's. */
	private function mine(Request $request, int $id): TrnCandidateScreeningReviewModel
	{
		$review = TrnCandidateScreeningReviewModel::with('candidate')->find($id);
		if (!$review || !$review->candidate) $this->jsonFalse(['message' => 'This candidate approval does not exist.', 'data' => ['reason' => 'not_found']], 404);
		if (!$review->hasReviewer($this->nik($request))) {
			$this->jsonFalse(['message' => 'You are not one of the users of this candidate approval.', 'data' => ['reason' => 'not_reviewer']], 403);
		}

		return $review;
	}

	private function listItem(TrnCandidateScreeningReviewModel $review, string $nik): array
	{
		$candidate = $review->candidate;
		$ptk = TalentRequest::find($review->kode_talent_request);
		$names = $review->diputuskan_by ? ScreeningReview::names([$review->diputuskan_by]) : [];
		$mine = $review->reviewers()->where('nik', $nik)->first();
		$inProcess = (bool) $candidate?->isInProcess();
		$waitState = match (true) {
			!$review->isPending() => null,
			!$inProcess => 'candidate_closed',
			$mine?->keputusan !== null => 'decided_by_me',
			default => null,
		};

		return [
			'id' => $review->id,
			'status' => $review->status->value,
			'kode_candidate' => $candidate?->kode,
			'nama_kandidat' => $candidate?->fullName(),
			'kode_talent_request' => $review->kode_talent_request,
			'posisi' => $ptk?->posisi_nama ?? CandidateEmails::position($candidate),
			'department' => $ptk?->department_nama,
			'lokasi' => $ptk?->lokasi_nama,
			'sent_at' => $review->created_at?->format('Y-m-d H:i:s'),
			'peran' => $mine?->peran,
			'level' => $mine ? (int) $mine->level : null,
			'label' => $mine?->levelLabel(),
			'my_keputusan' => $mine?->keputusan,
			'my_diputuskan_at' => $mine?->diputuskan_at?->format('Y-m-d H:i:s'),
			'wait_state' => $waitState,
			'can_decide' => $review->isPending() && $inProcess && $mine?->keputusan === null,
			'diputuskan_by' => $review->diputuskan_by,
			'diputuskan_by_nama' => $names[$review->diputuskan_by] ?? null,
			'diputuskan_at' => $review->diputuskan_at?->format('Y-m-d H:i:s'),
		];
	}
}
