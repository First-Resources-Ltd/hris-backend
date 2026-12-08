<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCnbProposalModel;
use App\Recruitment\Support\CnbProposalSheet;
use App\Recruitment\Support\RecruiterScope;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * VP HR's approval of C&B proposals (spec docs/superpowers/specs/2026-11-20-cnb-approval-design.md): the versions payroll sent, with
 * what VP HR needs to decide, and the decision: approve, or ask for a revision with a note. The holders of
 * recruitment_cnb_approval.approve decide (RecruiterScope::decidesCnb, the VP HR APPROVER role), not the VP HR slot of the structure.
 */
class CnbApprovalController extends BaseController
{
	private const STATUSES = [TrnCnbProposalModel::STATUS_SUBMITTED, TrnCnbProposalModel::STATUS_APPROVED, TrnCnbProposalModel::STATUS_REVISION];

	/**
	 * GET /cnb-approvals?status=submitted|approved|revision_requested&search= — the sent versions, newest sent first, with the candidate,
	 * position, company, join date and take home pay; `jumlah` counts each status (the tabs).
	 */
	public function index(Request $request)
	{
		$status = in_array($request->query('status'), self::STATUSES, true) ? $request->query('status') : TrnCnbProposalModel::STATUS_SUBMITTED;
		$search = trim((string) $request->query('search', ''));
		$table = (new TrnCnbProposalModel)->getTable();
		$candidates = (new TrnCandidateModel)->getTable();

		$rows = TrnCnbProposalModel::query()
			->from($table . ' as p')
			->join($candidates . ' as c', 'c.kode', '=', 'p.kode_candidate')
			->where('p.status', $status)
			->when($search !== '', fn($q) => $q->where(fn($q) => $q->where('c.kode', 'like', "%$search%")
				->orWhereRaw("concat_ws(' ', c.nama_depan, c.nama_belakang) like ?", ["%$search%"])))
			->orderByDesc($status === TrnCnbProposalModel::STATUS_SUBMITTED ? 'p.submitted_at' : 'p.decided_at')
			->limit(200)
			->get(['p.*'])
			->map(fn(TrnCnbProposalModel $p) => self::row($p))
			->all();

		$counts = TrnCnbProposalModel::query()->whereIn('status', self::STATUSES)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');

		return $this->jsonTrue(['data' => $rows, 'jumlah' => array_map(fn($s) => (int) ($counts[$s] ?? 0), array_combine(self::STATUSES, self::STATUSES)),
			'boleh_memutuskan' => resolve(RecruiterScope::class)->decidesCnb($request)]);
	}

	/**
	 * GET /cnb-approvals/{id} — one sent version as payroll's screen reads it (lines, sheet, approval), with the candidate's summary
	 * (`kandidat`), the approval steps (`riwayat`) and whether the caller may decide.
	 */
	public function show(Request $request, int $id)
	{
		$proposal = TrnCnbProposalModel::query()->whereKey($id)->whereIn('status', self::STATUSES)->first();
		if (!$proposal) return $this->jsonFalse('C&B proposal not found.', 404);

		return $this->jsonTrue(['data' => [
			...CnbProposalSheet::present($proposal),
			'kandidat' => self::candidate($proposal),
			'riwayat' => self::history($proposal),
			'boleh_memutuskan' => $proposal->status === TrnCnbProposalModel::STATUS_SUBMITTED && resolve(RecruiterScope::class)->decidesCnb($request),
		]]);
	}

	/** POST /cnb-approvals/{id}/approve {catatan?} — VP HR approves a waiting version. */
	public function approve(Request $request, int $id)
	{
		$data = $request->validate(['catatan' => ['nullable', 'string', 'max:2000']]);

		return $this->decide($request, $id, TrnCnbProposalModel::STATUS_APPROVED, 'setujui', $data['catatan'] ?? null, 'approved');
	}

	/** POST /cnb-approvals/{id}/revise {catatan} — VP HR sends a waiting version back to payroll; the note is required. */
	public function revise(Request $request, int $id)
	{
		$data = $request->validate(['catatan' => ['required', 'string', 'max:2000']], ['catatan.required' => 'Write what payroll should change.']);

		return $this->decide($request, $id, TrnCnbProposalModel::STATUS_REVISION, 'minta_revisi', $data['catatan'], 'sent back to payroll');
	}

	private function decide(Request $request, int $id, string $status, string $aksi, ?string $catatan, string $done)
	{
		$nik = $this->nik($request);
		if (!resolve(RecruiterScope::class)->decidesCnb($request)) return $this->jsonFalse('Only a C&B approver (C&B Approval: Approve) can decide on a C&B proposal.', 403);
		$proposal = TrnCnbProposalModel::query()->whereKey($id)->first();
		if (!$proposal) return $this->jsonFalse('C&B proposal not found.', 404);
		if ($proposal->status !== TrnCnbProposalModel::STATUS_SUBMITTED) {
			return $this->jsonFalse("Version {$proposal->versi} is {$proposal->status}, not waiting for a decision.", 409);
		}

		DB::transaction(function () use ($proposal, $status, $aksi, $catatan, $nik) {
			$now = now(resolve('app_timezone'));
			$proposal->update(['status' => $status, 'decided_at' => $now, 'decided_by' => $nik, 'catatan_keputusan' => $catatan, 'updated_by' => $nik]);
			$proposal->history()->create(['aksi' => $aksi, 'catatan' => $catatan, 'nik' => $nik, 'created_at' => $now]);
		});

		return $this->jsonTrue(['data' => CnbProposalSheet::present($proposal->refresh()), 'message' => "Version {$proposal->versi} $done."]);
	}

	/** A list row: the version, the candidate, where they would work, the money that matters, and the approval. */
	private static function row(TrnCnbProposalModel $p): array
	{
		$c = self::candidate($p);
		$hasil = $p->hasil ?? [];

		return [
			'id' => $p->id,
			'versi' => $p->versi,
			'kode_candidate' => $p->kode_candidate,
			'nama' => $c['nama'],
			'posisi' => $c['posisi'],
			'perusahaan' => $c['perusahaan'],
			'tanggal_berlaku' => $p->tanggal_berlaku?->format('Y-m-d'),
			'thp_current' => $hasil['current']['total']['nett_bulanan_setelah_tunjangan_nett'] ?? null,
			'thp_proposal' => $hasil['proposal']['total']['nett_bulanan_setelah_tunjangan_nett'] ?? null,
			'thp_diharapkan' => $c['thp_diharapkan'],
			...CnbProposalSheet::approval($p),
		];
	}

	/**
	 * The candidate behind a version, for the approver: name, contact, the PTK slot (position, department, physical location, employee
	 * type), the offering inputs (company, payroll location, job level) and what the C&B form says they earn and expect.
	 */
	private static function candidate(TrnCnbProposalModel $p): array
	{
		$candidate = $p->candidate;
		if (!$candidate) return ['nama' => null, 'posisi' => null, 'perusahaan' => null, 'thp_diharapkan' => null];
		$ptk = CnbProposalSheet::ptkInfo($candidate);
		$prefix = resolve('db_prefix');
		$hrMaster = $prefix . resolve('db_hr_master');
		$name = fn(string $table, ?string $kode) => $kode ? DB::table($hrMaster . $table)->where('kode', $kode)->value('nama') : null;
		$form = $candidate->cnb;

		return [
			'kode' => $candidate->kode,
			'nama' => $candidate->fullName(),
			'email' => $candidate->email,
			'no_hp' => $candidate->no_hp,
			'kode_talent_request' => $candidate->kode_talent_request,
			'posisi' => $ptk['posisi']['nama'] ?? $ptk['posisi']['kode'] ?? null,
			'department' => $ptk['department']['nama'] ?? null,
			'lokasi_fisik' => $ptk['lokasi_fisik']['nama'] ?? null,
			'tipe_karyawan' => $ptk['tipe_karyawan']['nama'] ?? null,
			'perusahaan' => $name('mst_perusahaan', $candidate->kode_perusahaan),
			'lokasi_payroll' => $candidate->kode_lokasi_payroll,
			'tingkat_jabatan' => $name('mst_tingkat_jabatan', $candidate->kode_tingkat_jabatan),
			'posisi_saat_ini' => $form?->posisi_saat_ini,
			'perusahaan_saat_ini' => $form?->perusahaan_saat_ini,
			'thp_saat_ini' => $form?->thp_saat_ini === null ? null : (float) $form->thp_saat_ini,
			'thp_diharapkan' => $form?->thp_diharapkan === null ? null : (float) $form->thp_diharapkan,
			'has_cv' => filled($candidate->cv_url),
		];
	}

	/** The approval steps with the person's name, oldest first. */
	private static function history(TrnCnbProposalModel $p): array
	{
		$biodata = resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata';

		return $p->history->map(fn($h) => [
			'aksi' => $h->aksi,
			'catatan' => $h->catatan,
			'nik' => $h->nik,
			'nama' => $h->nik ? DB::table($biodata)->where('nik', $h->nik)->value('nama') : null,
			'created_at' => $h->created_at?->format('Y-m-d H:i:s'),
		])->all();
	}
}
