<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\OnboardingStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\MstRecruitmentSlaModel;
use App\Recruitment\Models\TrnCandidateCostModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Models\TrnCandidateStepModel;
use App\Recruitment\Models\TrnInterviewModel;
use App\Recruitment\Models\TrnOnboardingModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The recruitment dashboard (spec 2026-11-06-recruitment-dashboard-design.md), for a year, optionally one month and one department.
 * Each card filters by its own date: the PTKs (and what is counted on them) by their approval, the costs by the day they were
 * entered, the hires by their onboarding's Posting, the probations by their end. Rates are percentages, null when nothing to divide.
 */
class RecruitmentDashboard
{
	/** Groups of tingkat jabatan that are non staff (the user's call): A and B. Above them is staff. */
	public const NON_STAFF_GROUPS = ['A', 'B'];

	private string $from;
	private string $to;

	public function __construct(private int $tahun, private ?int $bulan, private ?string $department)
	{
		$start = CarbonImmutable::create($tahun, $bulan ?? 1, 1);
		$this->from = $start->toDateString();
		$this->to = ($bulan ? $start->endOfMonth() : $start->endOfYear())->toDateString();
	}

	public function build(): array
	{
		$ptks = $this->ptks();
		$inPeriod = $ptks->filter(fn($p) => $p->approved_at !== null && $this->within(substr($p->approved_at, 0, 10))
			&& in_array($p->status, ['waiting_od', 'approved', 'posted', 'closed'], true));
		$active = $inPeriod->filter(fn($p) => in_array($p->status, ['waiting_od', 'approved', 'posted'], true));
		$closed = $inPeriod->where('status', 'closed');

		return [
			'filter' => ['tahun' => $this->tahun, 'bulan' => $this->bulan, 'department' => $this->department],
			'productivity' => [
				'fulfillment_rate' => self::rate($closed->count(), $active->count() + $closed->count()),
				'active_ptk' => self::split($active),
				'closed_ptk' => self::split($closed),
			],
			'quality' => [...$this->cvToHire($closed), 'probation' => $this->probation($ptks)],
			'cost' => $this->cost($ptks),
			'lead_time' => $this->leadTime($inPeriod),
			'trend' => $this->trend($ptks),
		];
	}

	/**
	 * The 12 months of the year (the month filter is ignored, the department filter kept), for the charts: PTKs approved and closed
	 * in each month, and the costs entered in each month by type.
	 */
	private function trend(Collection $ptks): array
	{
		$months = array_fill(1, 12, null);
		$byMonth = fn(Collection $dates) => $dates->filter(fn($d) => $d !== null && (int) substr($d, 0, 4) === $this->tahun)
			->countBy(fn($d) => (int) substr($d, 5, 2));
		$approved = $byMonth($ptks->filter(fn($p) => in_array($p->status, ['waiting_od', 'approved', 'posted', 'closed'], true))->pluck('approved_at'));
		$closed = $byMonth($ptks->where('status', 'closed')->pluck('closed_at'));

		$candidate = (new TrnCandidateModel)->getTable();
		$costs = DB::table((new TrnCandidateCostModel)->getTable() . ' as k')->join("$candidate as c", 'c.kode', '=', 'k.kode_candidate')
			->whereIn('c.kode_talent_request', $ptks->pluck('kode')->all())
			->whereYear('k.created_at', $this->tahun)
			->groupBy(DB::raw('MONTH(k.created_at)'), 'k.tipe')
			->selectRaw('MONTH(k.created_at) AS bulan, k.tipe, SUM(k.jumlah) AS total')->get();

		return array_map(fn($m) => [
			'bulan' => $m,
			'ptk_approved' => (int) ($approved[$m] ?? 0),
			'ptk_closed' => (int) ($closed[$m] ?? 0),
			'cost_alat_kerja' => (float) ($costs->first(fn($c) => (int) $c->bulan === $m && $c->tipe === 'alat_kerja')?->total ?? 0),
			'cost_kandidat' => (float) ($costs->first(fn($c) => (int) $c->bulan === $m && $c->tipe === 'kandidat')?->total ?? 0),
		], array_keys($months));
	}

	/** The filter options: the departments of the PTKs and the years PTKs were approved in (this year always). */
	public static function options(): array
	{
		$ptks = (new self((int) now(resolve('app_timezone'))->year, null, null))->ptks(false);
		$years = $ptks->pluck('approved_at')->filter()->map(fn($d) => (int) substr($d, 0, 4))
			->push((int) now(resolve('app_timezone'))->year)->unique()->sortDesc()->values();

		return [
			'tahun' => $years->all(),
			'departments' => $ptks->filter(fn($p) => $p->department_kode !== null)
				->map(fn($p) => ['kode' => $p->department_kode, 'nama' => $p->department_nama])->unique('kode')->sortBy('nama')->values()->all(),
		];
	}

	/** Every PTK (the department filter applied unless $filtered is false) with its status, approval moment and tingkat jabatan group. */
	private function ptks(bool $filtered = true): Collection
	{
		return self::ptkRows($filtered ? $this->department : null);
	}

	/** Every PTK of the department (null: all) as TalentRequest::row reads it, plus approved_at (the latest approval) and grup. */
	public static function ptkRows(?string $department): Collection
	{
		$approver = TalentRequest::table() . '_approver';

		return TalentRequest::select(TalentRequest::query())
			->selectRaw("(SELECT MAX(ax.approved_at) FROM $approver ax WHERE ax.kode_talent_request = r.kode) AS approved_at, d.kode_group_tingkat_jabatan AS grup")
			->when($department, fn($q) => $q->where('md.kode', $department))
			->get();
	}

	/** [kode PTK => the first offering Pass among its candidates (Y-m-d H:i:s)]. */
	public static function offeringPasses(array $kodes): Collection
	{
		if (!$kodes) return collect();
		$candidate = (new TrnCandidateModel)->getTable();

		return DB::table((new TrnCandidateStepModel)->getTable() . ' as s')->join("$candidate as c", 'c.kode', '=', 's.kode_candidate')
			->where('s.tahapan', RecruitmentStep::Offering->value)->where('s.hasil', StepProgress::Passed->value)->whereNotNull('s.diputuskan_at')
			->whereIn('c.kode_talent_request', $kodes)
			->groupBy('c.kode_talent_request')->selectRaw('c.kode_talent_request AS kode, MIN(s.diputuskan_at) AS lulus')->pluck('lulus', 'kode');
	}

	/** The SLA (working days) of each location: mst_recruitment_sla, else the seed's rule. */
	public static function slaOf(?string $lokasi): int
	{
		static $sla = null;
		$sla ??= MstRecruitmentSlaModel::pluck('lead_time_ptk', 'lokasi');

		return (int) ($sla[$lokasi] ?? MstRecruitmentSlaModel::defaultFor((string) $lokasi));
	}

	private function within(?string $date): bool
	{
		return $date !== null && $date >= $this->from && $date <= $this->to;
	}

	public static function rate(int|float $part, int|float $whole): ?float
	{
		return $whole > 0 ? round($part / $whole * 100, 2) : null;
	}

	/** {total, staff, non_staff}: non staff = tingkat jabatan group A or B of the PTK's slot. */
	private static function split(Collection $ptks): array
	{
		$nonStaff = $ptks->filter(fn($p) => in_array(strtoupper((string) $p->grup), self::NON_STAFF_GROUPS, true))->count();

		return ['total' => $ptks->count(), 'staff' => $ptks->count() - $nonStaff, 'non_staff' => $nonStaff];
	}

	/** CV to hire over the closed PTKs: one hire each, divided by the CVs HR passed at screening (sent to the PTK's users). */
	private function cvToHire(Collection $closed): array
	{
		$kodes = $closed->pluck('kode')->all();
		$sent = $kodes ? TrnCandidateScreeningReviewModel::whereIn('kode_talent_request', $kodes)->whereNotNull('released_at')->distinct()->count('kode_candidate') : 0;
		$interviewed = $kodes ? TrnInterviewModel::whereIn('kode_talent_request', $kodes)->distinct()->count('kode_candidate') : 0;

		return ['cv_to_hire_ratio' => self::rate(count($kodes), $sent), 'cv_sent' => $sent, 'interview' => $interviewed];
	}

	/**
	 * Probation pass rate of the employees who came from recruitment: the NIKs of posted onboardings, whose PRB ended in the period
	 * (end) and became PMN after it (passed). Null while no onboarding has a NIK: the NIK comes back from HRIS once the Pass sends
	 * the candidate there (not built yet).
	 */
	private function probation(Collection $ptks): ?array
	{
		$o = (new TrnOnboardingModel)->getTable();
		$niks = DB::table("$o as o")->join((new TrnCandidateModel)->getTable() . ' as c', 'c.kode', '=', 'o.kode_candidate')
			->where('o.status', OnboardingStatus::Posted->value)->whereNotNull('o.nik')
			->whereIn('c.kode_talent_request', $ptks->pluck('kode')->all())
			->pluck('o.nik')->unique()->values()->all();
		if (!$niks) return null;

		$riwayat = resolve('db_prefix') . resolve('db_hr_transaksi') . 'trn_riwayat_tipe_karyawan';
		$today = now(resolve('app_timezone'))->toDateString();
		$ended = DB::table("$riwayat as p")->whereIn('p.nik', $niks)->where('p.kode_tipe_karyawan', 'PRB')
			->whereBetween('p.tanggal_akhir', [$this->from, min($this->to, $today)])
			->select(['p.nik', 'p.tanggal_awal'])
			->selectRaw("EXISTS (SELECT 1 FROM $riwayat n WHERE n.nik = p.nik AND n.kode_tipe_karyawan = 'PMN' AND n.tanggal_awal > p.tanggal_awal) AS lulus")
			->get();
		$passed = $ended->where('lulus', 1)->count();

		return ['rate' => self::rate($passed, $ended->count()), 'end' => $ended->count(), 'passed' => $passed];
	}

	/** Costs entered in the period by type; the average per hire is the costs of the candidates posted in the period, per candidate. */
	private function cost(Collection $ptks): array
	{
		$candidate = (new TrnCandidateModel)->getTable();
		$kodes = $ptks->pluck('kode')->all();
		$byType = DB::table((new TrnCandidateCostModel)->getTable() . ' as k')->join("$candidate as c", 'c.kode', '=', 'k.kode_candidate')
			->whereIn('c.kode_talent_request', $kodes)
			->whereBetween(DB::raw('DATE(k.created_at)'), [$this->from, $this->to])
			->groupBy('k.tipe')->selectRaw('k.tipe, SUM(k.jumlah) AS total')->pluck('total', 'tipe');

		$hires = DB::table((new TrnOnboardingModel)->getTable() . ' as o')->join("$candidate as c", 'c.kode', '=', 'o.kode_candidate')
			->where('o.status', OnboardingStatus::Posted->value)->whereIn('c.kode_talent_request', $kodes)
			->whereBetween(DB::raw('DATE(o.posted_at)'), [$this->from, $this->to])
			->distinct()->pluck('o.kode_candidate');
		$hireCost = $hires->isEmpty() ? 0 : (float) TrnCandidateCostModel::whereIn('kode_candidate', $hires->all())->sum('jumlah');

		return [
			'avg_per_hire' => $hires->isEmpty() ? null : round($hireCost / $hires->count(), 2),
			'hires' => $hires->count(),
			'alat_kerja' => (float) ($byType['alat_kerja'] ?? 0),
			'kandidat' => (float) ($byType['kandidat'] ?? 0),
		];
	}

	/**
	 * Lead time: working days from the PTK's approval to the first offering Pass of its candidates (PTKs without one are left out).
	 * SLA achievement over the closed ones: lead time at most the location's mst_recruitment_sla.lead_time_ptk.
	 */
	private function leadTime(Collection $ptks): array
	{
		$passes = self::offeringPasses($ptks->pluck('kode')->all());
		$rows = $ptks->filter(fn($p) => isset($passes[$p->kode]))->map(fn($p) => [
			'status' => $p->status,
			'days' => WorkingDays::between(substr($p->approved_at, 0, 10), substr($passes[$p->kode], 0, 10), $p->lokasi_kode),
			'sla' => self::slaOf($p->lokasi_kode),
		]);
		$closed = $rows->where('status', 'closed');
		$met = $closed->filter(fn($r) => $r['days'] <= $r['sla'])->count();

		return [
			'average_days' => $rows->isEmpty() ? null : round($rows->avg('days'), 1),
			'ptk_count' => $rows->count(),
			'sla_achievement' => self::rate($met, $closed->count()),
			'sla_met' => $met,
			'sla_total' => $closed->count(),
		];
	}
}
