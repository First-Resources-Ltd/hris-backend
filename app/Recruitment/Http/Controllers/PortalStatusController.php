<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\CnbComponent;
use App\Recruitment\Enums\EducationLevel;
use App\Recruitment\Enums\Gender;
use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Models\MstHubunganModel;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Support\CandidateHistory;
use App\Recruitment\Support\TalentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Portal 2 (/portal, candidate token): the summary web-career's portal header and home read, the candidate's notifications,
 * withdrawing, and the option lists of the application and C&B forms. Spec 2026-10-22-portal-candidate-endpoints-design.md.
 */
class PortalStatusController extends BaseController
{
	/** Timeline actions the candidate is told about; every other action (VP HR versions, scores, blacklist, ...) stays internal. */
	public const NOTIFIED = [
		CandidateAction::InterviewScheduled, CandidateAction::InterviewRescheduled, CandidateAction::InterviewCancelled, CandidateAction::ConfirmedByUser,
		CandidateAction::TechnicalTestAssigned, CandidateAction::TechnicalTestAssessed, CandidateAction::TechnicalTestCancelled,
		CandidateAction::DocumentRequestOpened, CandidateAction::DocumentApproved, CandidateAction::DocumentRejected, CandidateAction::DocumentRequestCancelled,
		CandidateAction::OfferingCancelled,
		CandidateAction::FormConfirmed, CandidateAction::FormRejected, CandidateAction::StepResultRecorded,
		CandidateAction::OfferingOpened, CandidateAction::CnbFormReopened, CandidateAction::OfferLetterUploaded,
		CandidateAction::SignedLetterApproved, CandidateAction::SignedLetterRejected,
		CandidateAction::McuScheduled, CandidateAction::McuRescheduled, CandidateAction::McuCancelled,
		CandidateAction::McuLetterIssued, CandidateAction::McuLetterReissued,
		CandidateAction::OnboardingPosted, CandidateAction::StatusChanged, CandidateAction::Withdrawn,
	];

	/**
	 * GET /portal/status — {kode, nama_depan, nama_belakang, email, status_rekrutmen, tahap, applied_at, portal_submitted_at,
	 * account_expired_at, lowongan, steps: [{tahapan, urutan, progress}], stages (as GET /portal/process), interviews, onboarding}.
	 */
	public function show(TrnCandidateModel $candidate)
	{
		$onboarding = $candidate->onboardings()->where('status', '!=', OnboardingStatus::Cancelled->value)->orderByDesc('id')->first();

		return $this->jsonTrue(['data' => [
			'kode' => $candidate->kode,
			'nama_depan' => $candidate->nama_depan,
			'nama_belakang' => $candidate->nama_belakang,
			'email' => $candidate->email,
			'status_rekrutmen' => $candidate->status_rekrutmen,
			'tahap' => $candidate->tahap,
			'applied_at' => $candidate->appliedCandidate?->created_at?->format('Y-m-d H:i:s'),
			'portal_submitted_at' => $candidate->portal_submitted_at?->format('Y-m-d H:i:s'),
			'account_expired_at' => $candidate->account?->expired_at?->format('Y-m-d H:i:s'),
			'lowongan' => $this->lowongan($candidate->kode_talent_request),
			'steps' => array_map(fn($row) => ['tahapan' => $row['tahapan'], 'urutan' => $row['urutan'], 'progress' => $row['progress']], $candidate->stepsWithProgress()),
			'stages' => PortalProcessController::portalStages($candidate),
			'interviews' => $candidate->interviews()->orderByDesc('waktu_mulai')->orderByDesc('id')->get()->map(fn($interview) => [
				'id' => $interview->id,
				'waktu_mulai' => $interview->waktu_mulai?->format('Y-m-d H:i:s'),
				'waktu_selesai' => $interview->waktu_selesai?->format('Y-m-d H:i:s'),
				'mode' => $interview->metode,
				'lokasi' => $interview->lokasi,
				'link' => $interview->link,
				'status' => $interview->status,
			])->values(),
			'onboarding' => $onboarding ? ['tanggal_bergabung' => $onboarding->tanggal_bergabung?->format('Y-m-d')] : null,
		]]);
	}

	/** The vacancy side of the candidate's PTK, or null without one. */
	private function lowongan(?string $kode): ?array
	{
		$ptk = $kode ? TalentRequest::find($kode) : null;
		if (!$ptk) return null;

		$pick = fn($kode, $nama) => $kode === null ? null : ['kode' => $kode, 'nama' => $nama];
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$kota = $ptk->lokasi_kode ? DB::table($hrMaster . 'mst_lokasi as l')->leftJoin($hrMaster . 'mst_kota as k', 'k.kode', '=', 'l.kode_kota')
			->where('l.kode', $ptk->lokasi_kode)->value('k.nama') : null;

		return [
			'job_id' => $ptk->job_id,
			'kode_talent_request' => $ptk->kode,
			'posisi' => $pick($ptk->posisi_kode, $ptk->posisi_nama),
			'department' => $pick($ptk->department_kode, $ptk->department_nama),
			'lokasi' => $ptk->lokasi_kode === null ? null : ['kode' => $ptk->lokasi_kode, 'nama' => $ptk->lokasi_nama, 'kota' => $kota],
			'perusahaan' => $pick($ptk->kode_perusahaan, $ptk->perusahaan_nama),
			'tipe_karyawan' => $pick($ptk->kode_tipe_karyawan, $ptk->tipe_karyawan_nama),
		];
	}

	/** GET /portal/notifications — the timeline entries the candidate is told about, newest first: [{id, at, aksi, tahapan, ke}]. */
	public function notifications(TrnCandidateModel $candidate)
	{
		$rows = TrnCandidateHistoryModel::where('kode_candidate', $candidate->kode)
			->whereIn('aksi', array_map(fn(CandidateAction $action) => $action->value, self::NOTIFIED))
			->orderByDesc('created_at')->orderByDesc('id')
			->get();

		return $this->jsonTrue(['data' => $rows->map(fn($row) => [
			'id' => $row->id,
			'at' => $row->created_at?->format('Y-m-d H:i:s'),
			'aksi' => $row->aksi,
			'tahapan' => $row->tahapan,
			'ke' => $row->ke,
			// we also emailed the candidate about it: sent | failed | null
			'email_status' => $row->email_status,
		])->values()]);
	}

	/**
	 * POST /portal/withdraw {alasan} — the candidate pulls out: only while in process, final. The text is the timeline note (by
	 * the candidate); kode_alasan_withdraw stays empty. The account's deletion countdown starts, as with HR's withdraw.
	 */
	public function withdraw(Request $request, TrnCandidateModel $candidate)
	{
		$validator = validator($request->all(), ['alasan' => ['required', 'string', 'max:500']]);
		if ($validator->fails()) return $this->jsonFalse(['message' => 'Withdraw validation failed.', 'data' => $validator->errors()->getMessages()]);
		if (!$candidate->isInProcess()) return $this->jsonFalse("Your application is {$candidate->status_rekrutmen->value} and can no longer be withdrawn.", 409);

		DB::transaction(function () use ($candidate, $validator) {
			$candidate->update(['status_rekrutmen' => RecruitmentStatus::Withdrawn]);
			CandidateHistory::log($candidate, CandidateAction::Withdrawn, null, [
				'from' => RecruitmentStatus::InProcess, 'to' => RecruitmentStatus::Withdrawn, 'note' => $validator->validated()['alasan'],
			]);
		});

		return $this->jsonTrue(['data' => ['status_rekrutmen' => $candidate->refresh()->status_rekrutmen], 'message' => 'Your application has been withdrawn.']);
	}

	/**
	 * GET /portal/masters — the option lists of the application and C&B forms, active rows only: jenis_kelamin, jenjang, agama,
	 * status_pernikahan, negara, hubungan, jurusan (codes E...), tipe_ptkp ([{kode, nama}]) and cnb_komponen ([{kode, seksi, tipe,
	 * kolom}]). The city and school lists are large: GET /portal/masters/{kota|institusi}.
	 */
	public function masters()
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$list = fn(string $table, ?string $prefix = null) => DB::table($hrMaster . $table)->where('aktif', 1)
			->when($prefix, fn($q) => $q->where('kode', 'like', "$prefix%"))->orderBy('nama')->get(['kode', 'nama']);

		return $this->jsonTrue(['data' => [
			'jenis_kelamin' => [['kode' => Gender::LakiLaki->value, 'nama' => 'Laki-laki'], ['kode' => Gender::Perempuan->value, 'nama' => 'Perempuan']],
			'jenjang' => array_map(fn(EducationLevel $level) => ['kode' => $level->value, 'nama' => $level->value], EducationLevel::cases()),
			'agama' => $list('mst_agama'),
			'status_pernikahan' => $list('mst_status_pernikahan'),
			'negara' => $list('mst_negara'),
			// the provinces of Indonesia, for the address parts (CandidateAddress); a kota is picked by its province
			'provinsi' => DB::table($hrMaster . 'mst_provinsi')->where('aktif', 1)->where('kode_negara', \App\Recruitment\Support\CandidateAddress::INDONESIA)
				->orderBy('nama')->get(['kode', 'nama']),
			'hubungan' => MstHubunganModel::where('aktif', true)->orderBy('nama')->get(['kode', 'nama']),
			'hubungan_darurat' => MstHubunganModel::where('aktif', true)->whereIn('kode', \App\Recruitment\Support\HrisTransfer::emergencyRelationCodes())->orderBy('nama')->get(['kode', 'nama']),
			'jurusan' => $list('mst_jurusan_pendidikan', 'E'),
			'tipe_ptkp' => $list('mst_tipe_ptkp'),
			'bank' => $list('mst_bank'),
			'cnb_komponen' => array_map(fn(CnbComponent $component) => [
				'kode' => $component->value, 'seksi' => $component->section(), 'tipe' => $component->type()->value, 'kolom' => $component->columns(),
				'maks_baris' => $component->maxLines(), 'basis_default' => $component->defaultBasis(),
			], CnbComponent::cases()),
		]]);
	}

	/**
	 * GET /portal/masters/{kota|institusi}?search=&limit=&kode= — [{kode, nama}]: active rows whose name contains `search`, by name,
	 * at most `limit` (20 by default, 50 at most); `kode` gives that one row (also an inactive one: the form accepts it).
	 * kota?provinsi= — every active city of that province that has kecamatan (an address part, see CandidateAddress; the cities
	 * made for business-trip airports and ports have none); kecamatan?kota= — every active kecamatan of that city. `search` still
	 * applies; kecamatan needs `kota` (or `kode`).
	 */
	public function search(Request $request, TrnCandidateModel $candidate, string $list)
	{
		$master = resolve('db_prefix') . resolve('db_hr_master');
		$table = ['kota' => 'mst_kota', 'institusi' => 'mst_institusi_pendidikan', 'kecamatan' => 'mst_kecamatan'][$list] ?? null;
		if (!$table) return $this->jsonFalse('Unknown list: use kota, kecamatan or institusi.', 404);

		$query = DB::table($master . $table);
		$kode = trim((string) $request->query('kode'));
		if ($kode !== '') return $this->jsonTrue(['data' => $query->where('kode', $kode)->get(['kode', 'nama'])]);

		$search = trim((string) $request->query('search'));
		$limit = min(max((int) $request->query('limit', 20), 1), 50);
		$provinsi = $list === 'kota' ? trim((string) $request->query('provinsi')) : '';
		$kota = $list === 'kecamatan' ? trim((string) $request->query('kota')) : '';
		if ($list === 'kecamatan' && $kota === '') return $this->jsonFalse('Pick the city first: kecamatan?kota=.', 400);
		$parent = $provinsi !== '' || $kota !== '';

		return $this->jsonTrue(['data' => $query->where('aktif', 1)
			->when($provinsi !== '', fn($q) => $q->where('kode_provinsi', $provinsi)
				->whereExists(fn($e) => $e->from($master . 'mst_kecamatan as kc')->whereColumn('kc.kode_kota', $master . 'mst_kota.kode')->where('kc.aktif', 1)))
			->when($kota !== '', fn($q) => $q->where('kode_kota', $kota))
			->when($search !== '', fn($q) => $q->where('nama', 'like', "%$search%"))
			->orderBy('nama')->when(!$parent, fn($q) => $q->limit($limit))->get(['kode', 'nama'])]);
	}
}
