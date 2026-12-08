<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Enums\ScreeningReviewStatus;
use App\Recruitment\Enums\StepProgress;
use App\Recruitment\Models\MstAlasanModel;
use App\Recruitment\Models\MstRecruitmentCostModel;
use App\Recruitment\Models\TrnCandidateCostModel;
use App\Recruitment\Models\TrnCandidateHistoryModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateScreeningReviewModel;
use App\Recruitment\Models\TrnCandidateStepModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard's other tabs (spec 2026-11-06-recruitment-dashboard-design.md, "Insights"): what needs action now (PTKs near or past
 * their SLA, candidates with no progress), the process (days and drop-off per step, top reasons), the recruiters, and demand and cost
 * by department, location and item. Same filters as RecruitmentDashboard; the action tab is the state today and ignores the period.
 */
class RecruitmentInsights
{
	/** A PTK is at risk from this share of its SLA used. */
	public const AT_RISK_SHARE = 0.75;

	/** A candidate in process with no activity for this many days is stuck. */
	public const STUCK_DAYS = 7;

	private string $from;
	private string $to;

	public function __construct(int $tahun, ?int $bulan, private ?string $department)
	{
		$start = CarbonImmutable::create($tahun, $bulan ?? 1, 1);
		$this->from = $start->toDateString();
		$this->to = ($bulan ? $start->endOfMonth() : $start->endOfYear())->toDateString();
	}

	private function within(?string $date): bool
	{
		return $date !== null && substr($date, 0, 10) >= $this->from && substr($date, 0, 10) <= $this->to;
	}

	/** The steps in process order, as the screens show them. */
	private static function stepOrder(): array
	{
		return array_map(fn(RecruitmentStep $s) => $s->value, RecruitmentStep::templateSteps());
	}

	/** [nik => nama] of the recruiters of these PTK rows. */
	private static function recruiterNames(Collection $ptks): array
	{
		return ScreeningReview::names($ptks->pluck('nik_recruiter')->filter()->unique()->all());
	}

	// ── Action needed ───────────────────────────────────────────────────────────

	/** PTKs in process against their SLA, and the candidates with no progress. The state today. */
	public function action(): array
	{
		$ptks = RecruitmentDashboard::ptkRows($this->department);
		// waiting for OD counts too: the SLA clock runs from the last approval in MSS
		$active = $ptks->filter(fn($p) => in_array($p->status, ['waiting_od', 'approved', 'posted'], true) && $p->approved_at !== null)->values();

		return ['ptk' => $this->ptkRisk($active), 'stuck' => $this->stuck($ptks), 'stuck_days' => self::STUCK_DAYS];
	}

	private function ptkRisk(Collection $active): array
	{
		$today = now(resolve('app_timezone'))->toDateString();
		$passes = RecruitmentDashboard::offeringPasses($active->pluck('kode')->all());
		$order = array_flip(self::stepOrder());
		$candidates = TrnCandidateModel::whereIn('kode_talent_request', $active->pluck('kode')->all())
			->where('status_rekrutmen', RecruitmentStatus::InProcess->value)->get(['kode_talent_request', 'tahap'])->groupBy('kode_talent_request');
		$names = self::recruiterNames($active);

		$rows = $active->map(function ($p) use ($today, $passes, $order, $candidates, $names) {
			$passed = $passes[$p->kode] ?? null;
			$days = WorkingDays::between(substr($p->approved_at, 0, 10), $passed ? substr($passed, 0, 10) : $today, $p->lokasi_kode);
			$sla = RecruitmentDashboard::slaOf($p->lokasi_kode);
			$status = match (true) {
				$passed !== null => $days <= $sla ? 'offer_passed' : 'offer_passed_late',
				$days > $sla => 'overdue',
				$days >= $sla * self::AT_RISK_SHARE => 'at_risk',
				default => 'on_track',
			};
			$own = $candidates->get($p->kode, collect());
			$furthest = $own->map(fn($c) => $c->tahap?->value)->filter(fn($t) => $t !== null && isset($order[$t]))
				->sortByDesc(fn($t) => $order[$t])->first();

			return [
				'kode' => $p->kode,
				'posisi' => $p->posisi_nama,
				'department' => $p->department_nama,
				'lokasi' => $p->lokasi_nama,
				'recruiter' => $p->nik_recruiter ? ($names[$p->nik_recruiter] ?? $p->nik_recruiter) : null,
				'approved_at' => substr($p->approved_at, 0, 10),
				'days' => $days,
				'sla' => $sla,
				'remaining' => $sla - $days,
				'status' => $status,
				'candidates_in_process' => $own->count(),
				'furthest_step' => $furthest,
			];
		});
		$rank = ['overdue' => 0, 'at_risk' => 1, 'on_track' => 2, 'offer_passed_late' => 3, 'offer_passed' => 4];
		$rows = $rows->sortBy([fn($a, $b) => $rank[$a['status']] <=> $rank[$b['status']], fn($a, $b) => $a['remaining'] <=> $b['remaining']])->values();

		return [
			'summary' => [
				'overdue' => $rows->where('status', 'overdue')->count(),
				'at_risk' => $rows->where('status', 'at_risk')->count(),
				'on_track' => $rows->where('status', 'on_track')->count(),
				'offer_passed' => $rows->whereIn('status', ['offer_passed', 'offer_passed_late'])->count(),
			],
			'rows' => $rows->all(),
		];
	}

	/** Candidates in process with no timeline activity for STUCK_DAYS days or more; a pending screening review waits on the PTK's users. */
	private function stuck(Collection $ptks): array
	{
		$byKode = $ptks->keyBy('kode');
		$history = (new TrnCandidateHistoryModel)->getTable();
		$candidates = DB::table((new TrnCandidateModel)->getTable() . ' as c')
			->whereIn('c.kode_talent_request', $ptks->pluck('kode')->all())
			->where('c.status_rekrutmen', RecruitmentStatus::InProcess->value)
			->selectRaw("c.kode, c.nama_depan, c.nama_belakang, c.kode_talent_request, c.tahap,
				GREATEST(c.created_at, COALESCE((SELECT MAX(h.created_at) FROM $history h WHERE h.kode_candidate = c.kode), c.created_at)) AS last_activity")
			->get();
		$reviews = TrnCandidateScreeningReviewModel::whereIn('kode_candidate', $candidates->pluck('kode')->all())
			->where('status', ScreeningReviewStatus::Pending->value)->pluck('created_at', 'kode_candidate');
		$names = self::recruiterNames($ptks);
		$now = now(resolve('app_timezone'));

		$rows = $candidates->map(function ($c) use ($byKode, $reviews, $names, $now) {
			$p = $byKode[$c->kode_talent_request] ?? null;
			$waitingUser = isset($reviews[$c->kode]);

			return [
				'kode' => $c->kode,
				'nama' => trim("{$c->nama_depan} {$c->nama_belakang}"),
				'kode_talent_request' => $c->kode_talent_request,
				'posisi' => $p?->posisi_nama,
				'recruiter' => $p?->nik_recruiter ? ($names[$p->nik_recruiter] ?? $p->nik_recruiter) : null,
				'tahap' => $c->tahap,
				'last_activity' => substr((string) $c->last_activity, 0, 10),
				'idle_days' => (int) CarbonImmutable::parse($c->last_activity)->startOfDay()->diffInDays($now->startOfDay()),
				'waiting_on' => $waitingUser ? 'ptk_user' : 'hr',
			];
		})->filter(fn($r) => $r['idle_days'] >= self::STUCK_DAYS)->sortByDesc('idle_days')->values();

		return [
			'summary' => ['total' => $rows->count(), 'waiting_user' => $rows->where('waiting_on', 'ptk_user')->count()],
			'rows' => $rows->all(),
		];
	}

	// ── Process ─────────────────────────────────────────────────────────────────

	/**
	 * Per step, over the steps decided in the period: average working days (from the end of the previous stage, or the pick, to the
	 * decision), passed, failed and withdrawn (a candidate who withdrew while the step was their next), and the top reasons.
	 */
	public function process(): array
	{
		$ptks = RecruitmentDashboard::ptkRows($this->department)->keyBy('kode');
		$candidates = TrnCandidateModel::whereIn('kode_talent_request', $ptks->keys()->all())
			->get(['kode', 'kode_talent_request', 'status_rekrutmen', 'kode_alasan_withdraw', 'created_at'])->keyBy('kode');
		$steps = TrnCandidateStepModel::whereIn('kode_candidate', $candidates->keys()->all())->orderBy('urutan')->orderBy('id')
			->get(['kode_candidate', 'tahapan', 'urutan', 'hasil', 'kode_alasan', 'diputuskan_at'])->groupBy('kode_candidate');
		$withdrawnAt = TrnCandidateHistoryModel::whereIn('kode_candidate', $candidates->keys()->all())
			->where('aksi', CandidateAction::Withdrawn->value)->pluck('created_at', 'kode_candidate');
		$userRejected = TrnCandidateScreeningReviewModel::whereIn('kode_candidate', $candidates->keys()->all())
			->where('status', ScreeningReviewStatus::Rejected->value)->pluck('kode_candidate')->flip();

		$stat = collect(self::stepOrder())->mapWithKeys(fn($s) => [$s => ['days' => [], 'passed' => 0, 'failed' => 0, 'withdrawn' => 0]])->all();
		$reasons = [];
		foreach ($candidates as $kode => $c) {
			$lokasi = $ptks[$c->kode_talent_request]->lokasi_kode ?? null;
			$start = $c->created_at?->format('Y-m-d H:i:s');
			foreach (($steps[$kode] ?? collect())->groupBy('urutan') as $stage) {
				foreach ($stage as $row) {
					$tahapan = $row->tahapan->value;
					if (!isset($stat[$tahapan]) || $row->hasil === null || !$row->diputuskan_at || !$this->within($row->diputuskan_at->format('Y-m-d'))) continue;
					$passed = $row->hasil === StepProgress::Passed;
					$stat[$tahapan][$passed ? 'passed' : 'failed']++;
					if ($start) $stat[$tahapan]['days'][] = WorkingDays::between(substr($start, 0, 10), $row->diputuskan_at->format('Y-m-d'), $lokasi);
					if (!$passed) {
						$key = $tahapan === 'screening' && isset($userRejected[$kode]) && !$row->kode_alasan ? 'user:rejected' : 'fail:' . ($row->kode_alasan ?? '-');
						$reasons[$key] = ($reasons[$key] ?? 0) + 1;
					}
				}
				// the next stage starts when this one ends; an undecided stage ends the chain
				$ends = $stage->pluck('diputuskan_at')->filter();
				$start = $ends->count() === $stage->count() ? $ends->max()->format('Y-m-d H:i:s') : null;
				if ($start === null) break;
			}
			// a withdrawal in the period counts against the step the candidate was waiting on
			if ($c->status_rekrutmen === RecruitmentStatus::Withdrawn && isset($withdrawnAt[$kode]) && $this->within((string) $withdrawnAt[$kode])) {
				$open = ($steps[$kode] ?? collect())->first(fn($r) => $r->hasil === null);
				$tahapan = $open?->tahapan->value;
				if ($tahapan && isset($stat[$tahapan])) $stat[$tahapan]['withdrawn']++;
				$key = 'withdraw:' . ($c->kode_alasan_withdraw ?? '-');
				$reasons[$key] = ($reasons[$key] ?? 0) + 1;
			}
		}

		$alasan = MstAlasanModel::pluck('nama', 'kode');
		arsort($reasons);
		$top = collect($reasons)->take(8)->map(function ($count, $key) use ($alasan) {
			[$type, $kode] = explode(':', $key, 2);

			return [
				'type' => $type === 'withdraw' ? 'withdrawn' : 'failed',
				'nama' => match (true) {
					$type === 'user' => 'Rejected by the PTK user',
					$kode === '-' => 'No reason recorded',
					default => $alasan[$kode] ?? $kode,
				},
				'count' => $count,
			];
		})->values();

		return [
			'steps' => collect($stat)->map(function ($s, $tahapan) {
				$out = $s['passed'] + $s['failed'] + $s['withdrawn'];

				return [
					'tahapan' => $tahapan,
					'avg_days' => $s['days'] ? round(array_sum($s['days']) / count($s['days']), 1) : null,
					'passed' => $s['passed'],
					'failed' => $s['failed'],
					'withdrawn' => $s['withdrawn'],
					'drop_rate' => RecruitmentDashboard::rate($s['failed'] + $s['withdrawn'], $out),
				];
			})->values()->all(),
			'reasons' => $top->all(),
		];
	}

	// ── Recruiters ──────────────────────────────────────────────────────────────

	/** Per recruiter: PTKs and candidates in process today, PTKs closed in the period, their lead time and SLA. */
	public function recruiters(): array
	{
		$ptks = RecruitmentDashboard::ptkRows($this->department)->filter(fn($p) => $p->approved_at !== null);
		$names = self::recruiterNames($ptks);
		$inProcess = TrnCandidateModel::whereIn('kode_talent_request', $ptks->pluck('kode')->all())
			->where('status_rekrutmen', RecruitmentStatus::InProcess->value)->get(['kode_talent_request'])->countBy('kode_talent_request');
		$closed = $ptks->filter(fn($p) => $p->status === 'closed' && $this->within($p->closed_at));
		$passes = RecruitmentDashboard::offeringPasses($closed->pluck('kode')->all());

		return $ptks->groupBy(fn($p) => (string) $p->nik_recruiter)->map(function (Collection $own, string $nik) use ($names, $inProcess, $closed, $passes) {
			$active = $own->filter(fn($p) => in_array($p->status, ['approved', 'posted'], true));
			$done = $closed->whereIn('kode', $own->pluck('kode')->all())->filter(fn($p) => isset($passes[$p->kode]))->map(function ($p) use ($passes) {
				$days = WorkingDays::between(substr($p->approved_at, 0, 10), substr($passes[$p->kode], 0, 10), $p->lokasi_kode);

				return ['days' => $days, 'ok' => $days <= RecruitmentDashboard::slaOf($p->lokasi_kode)];
			});

			return [
				'nik' => $nik === '' ? null : $nik,
				'nama' => $nik === '' ? null : ($names[$nik] ?? $nik),
				'active_ptk' => $active->count(),
				'candidates_in_process' => $active->sum(fn($p) => $inProcess[$p->kode] ?? 0),
				'closed_ptk' => $closed->whereIn('kode', $own->pluck('kode')->all())->count(),
				'avg_lead_time' => $done->isEmpty() ? null : round($done->avg('days'), 1),
				'sla_achievement' => RecruitmentDashboard::rate($done->where('ok', true)->count(), $done->count()),
			];
		})->filter(fn($r) => $r['active_ptk'] + $r['closed_ptk'] > 0)
			->sortByDesc(fn($r) => [$r['nik'] !== null, $r['active_ptk'] + $r['closed_ptk']])->values()->all();
	}

	// ── Demand & cost ───────────────────────────────────────────────────────────

	/** PTKs approved in the period by department and location (replacement vs new position, replacement reasons); costs by item and department. */
	public function demand(): array
	{
		$ptks = RecruitmentDashboard::ptkRows($this->department)
			->filter(fn($p) => !in_array($p->status, ['rejected', 'rejected_od'], true) && $this->within($p->approved_at))->values();
		$group = fn(string $key, string $label) => $ptks->groupBy(fn($p) => (string) $p->$key)->map(fn(Collection $g) => [
			'nama' => $g->first()->$label ?? '-',
			'total' => $g->count(),
			'replacement' => $g->where('alasan_kebutuhan', 'penggantian')->count(),
			'new_position' => $g->where('alasan_kebutuhan', '!=', 'penggantian')->count(),
		])->sortByDesc('total')->values()->all();

		$candidate = (new TrnCandidateModel)->getTable();
		$allPtks = RecruitmentDashboard::ptkRows($this->department);
		$departmentOf = $allPtks->pluck('department_nama', 'kode');
		$costs = DB::table((new TrnCandidateCostModel)->getTable() . ' as k')->join("$candidate as c", 'c.kode', '=', 'k.kode_candidate')
			->whereIn('c.kode_talent_request', $allPtks->pluck('kode')->all())
			->whereBetween(DB::raw('DATE(k.created_at)'), [$this->from, $this->to])
			->get(['k.kode_recruitment_cost', 'k.tipe', 'k.jumlah', 'c.kode_talent_request']);
		$items = MstRecruitmentCostModel::pluck('nama', 'kode');

		return [
			'by_department' => $group('department_kode', 'department_nama'),
			'by_location' => $group('lokasi_kode', 'lokasi_nama'),
			'replacement_reasons' => $ptks->where('alasan_kebutuhan', 'penggantian')
				->countBy(fn($p) => $p->keterangan_penggantian ?: '-')->sortDesc()
				->map(fn($n, $reason) => ['reason' => $reason, 'count' => $n])->values()->all(),
			'cost_by_item' => $costs->groupBy('kode_recruitment_cost')->map(fn(Collection $g, $kode) => [
				'nama' => $items[$kode] ?? $kode, 'tipe' => $g->first()->tipe, 'total' => (float) $g->sum('jumlah'),
			])->sortByDesc('total')->values()->all(),
			'cost_by_department' => $costs->groupBy(fn($c) => (string) ($departmentOf[$c->kode_talent_request] ?? '-'))
				->map(fn(Collection $g, $nama) => ['nama' => $nama, 'total' => (float) $g->sum('jumlah')])
				->sortByDesc('total')->values()->all(),
		];
	}
}
