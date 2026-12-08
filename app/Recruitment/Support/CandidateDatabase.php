<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\MstSumberKandidatModel;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateDetailModel;
use App\Recruitment\Models\TrnCandidateFamilyModel;
use App\Recruitment\Models\TrnCandidateJobExperienceModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnCandidateReferenceModel;
use App\Recruitment\Models\TrnCandidateTrainingModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Candidate Database (spec 2026-11-21-candidate-database-design.md): one row per person over applicants, picked candidates and
 * the talent pool, recognised by lower-cased email. Merged at query time, nothing is stored.
 */
class CandidateDatabase
{
	public const SOURCE_TYPES = ['job_portal', 'talent_search', 'talent_pool'];

	/** @return array<int, string> the stage names a filter may use */
	public static function stageNames(): array
	{
		return array_values(self::STAGES);
	}

	/** Stage by rank, highest wins: the person is shown in the furthest stage they reached. */
	private const STAGES = [1 => 'talent_pool', 2 => 'applicant', 3 => 'shortlisted', 4 => 'candidate'];

	/**
	 * Every source row as {email, nama_depan, nama_belakang, no_hp, no_identitas, source_type, source_kode, education, created_at, ts, rank, blacklisted}.
	 * ts is the row's last change, a picked candidate's including its detail, families, trainings, job experiences and references.
	 */
	private static function rows(): Builder
	{
		$applied = (new TrnAppliedCandidateModel)->getTable();
		$candidate = (new TrnCandidateModel)->getTable();
		$pool = (new TrnTalentPoolModel)->getTable();
		$old = "'1970-01-01'";

		$child = fn(string $model) => 'COALESCE((SELECT MAX(COALESCE(x.updated_at, x.created_at)) FROM ' . (new $model)->getTable() . " x WHERE x.kode_candidate = c.kode), $old)";
		$candidateTs = 'GREATEST(COALESCE(c.updated_at, c.created_at, ' . $old . '), COALESCE(d.updated_at, d.created_at, ' . $old . '), '
			. implode(', ', array_map($child, [TrnCandidateFamilyModel::class, TrnCandidateTrainingModel::class, TrnCandidateJobExperienceModel::class, TrnCandidateReferenceModel::class])) . ')';

		$a = DB::table("$applied as a")->selectRaw(
			"LOWER(TRIM(a.email)) AS email, a.nama_depan, a.nama_belakang, a.no_hp, NULL AS no_identitas,
			CASE WHEN a.created_by IS NULL THEN 'job_portal' ELSE 'talent_search' END AS source_type, a.kode_sumber_kandidat AS source_kode,
			a.pendidikan_terakhir AS education, a.created_at, COALESCE(a.updated_at, a.created_at) AS ts,
			CASE WHEN a.kode_talent_pool IS NOT NULL THEN 1 WHEN a.status = 'shortlisted' THEN 3 ELSE 2 END AS `rank`, 0 AS blacklisted"
		)->whereNotNull('a.email')->whereRaw("TRIM(a.email) <> ''");

		$c = DB::table("$candidate as c")
			->leftJoin((new TrnCandidateDetailModel)->getTable() . ' as d', 'd.kode_candidate', '=', 'c.kode')
			->selectRaw(
				"LOWER(TRIM(c.email)) AS email, c.nama_depan, c.nama_belakang, c.no_hp, d.no_identitas,
				CASE c.sumber WHEN 'manual_input' THEN 'talent_search' WHEN 'candidate_pool' THEN 'talent_pool' ELSE 'job_portal' END AS source_type,
				c.kode_sumber_kandidat AS source_kode, d.jenjang AS education, c.created_at, $candidateTs AS ts, 4 AS `rank`, 0 AS blacklisted"
			)->whereNotNull('c.email')->whereRaw("TRIM(c.email) <> ''");

		$p = DB::table("$pool as p")->selectRaw(
			"LOWER(TRIM(p.email)) AS email, p.nama AS nama_depan, NULL AS nama_belakang, p.no_hp, p.no_identitas,
			CASE WHEN p.is_manual_input = 1 THEN 'talent_search' ELSE 'job_portal' END AS source_type, NULL AS source_kode,
			NULL AS education, p.created_at, COALESCE(p.updated_at, p.created_at) AS ts, 1 AS `rank`,
		CASE WHEN p.blacklisted_at IS NULL THEN 0 ELSE 1 END AS blacklisted"
		)->where('p.active', 1)->whereRaw("TRIM(p.email) <> ''");

		return $a->unionAll($c)->unionAll($p);
	}

	/**
	 * The people, one row each: {email, rank, application_date, last_updated}, newest change first. $filters: search, source_type,
	 * source_name (mst_sumber_kandidat kode), education, applied_from/applied_to, updated_from/updated_to (Y-m-d), stage (array of STAGES names, any match),
	 * blacklisted (bool, true = on the blacklist). A row filter keeps
	 * the person when any of their source rows matches; the dates are checked on the person's own dates.
	 */
	public static function people(array $filters = []): Builder
	{
		$query = DB::query()->fromSub(self::rows(), 'u');

		$rowFilters = array_filter([$filters['search'] ?? null, $filters['source_type'] ?? null, $filters['source_name'] ?? null, $filters['education'] ?? null], fn($v) => $v !== null && $v !== '');
		if ($rowFilters) {
			$match = DB::query()->fromSub(self::rows(), 'm')->select('m.email')
				->when($filters['search'] ?? null, function ($q, $search) {
					$q->where(fn($q) => $q
						->where('m.nama_depan', 'like', "%$search%")
						->orWhere('m.nama_belakang', 'like', "%$search%")
						->orWhereRaw("CONCAT_WS(' ', m.nama_depan, m.nama_belakang) LIKE ?", ["%$search%"])
						->orWhere('m.email', 'like', "%$search%")
						->orWhere('m.no_hp', 'like', "%$search%")
						->orWhere('m.no_identitas', 'like', "%$search%"));
				})
				->when($filters['source_type'] ?? null, fn($q, $v) => $q->where('m.source_type', $v))
				->when($filters['source_name'] ?? null, fn($q, $v) => $q->where('m.source_kode', $v))
				->when($filters['education'] ?? null, fn($q, $v) => $q->where('m.education', $v));
			$query->whereIn('u.email', $match);
		}

		$query->selectRaw('u.email, MAX(u.`rank`) AS `rank`, MIN(u.created_at) AS application_date, MAX(u.ts) AS last_updated')->groupBy('u.email');
		if ($v = $filters['applied_from'] ?? null) $query->havingRaw('MIN(u.created_at) >= ?', ["$v 00:00:00"]);
		if ($v = $filters['applied_to'] ?? null) $query->havingRaw('MIN(u.created_at) <= ?', ["$v 23:59:59"]);
		if ($v = $filters['updated_from'] ?? null) $query->havingRaw('MAX(u.ts) >= ?', ["$v 00:00:00"]);
		if ($v = $filters['updated_to'] ?? null) $query->havingRaw('MAX(u.ts) <= ?', ["$v 23:59:59"]);

		if ($v = $filters['stage'] ?? null) {
			$ranks = array_keys(array_intersect(self::STAGES, (array) $v));
			$query->havingRaw('MAX(u.`rank`) IN (' . implode(',', $ranks ?: [0]) . ')');
		}
		if (isset($filters['blacklisted'])) $query->havingRaw('MAX(u.blacklisted) = ?', [$filters['blacklisted'] ? 1 : 0]);

		return $query->orderByDesc('last_updated')->orderBy('u.email');
	}

	/**
	 * The people of a page shaped for the screen, in the order given. $full adds the nested detail of the person's freshest
	 * candidate (detail, families, trainings, job_experiences, references).
	 *
	 * @param Collection<int, object> $people rows of people()
	 */
	public static function present(Collection $people, bool $full = false): array
	{
		$emails = $people->pluck('email')->all();
		if (!$emails) return [];

		$lower = DB::raw('LOWER(TRIM(email))');
		$applicants = TrnAppliedCandidateModel::whereIn($lower, $emails)->orderByDesc('updated_at')->get()->groupBy(fn($a) => strtolower(trim($a->email)));
		$pools = TrnTalentPoolModel::whereIn($lower, $emails)->where('active', 1)->orderByDesc('updated_at')->get()->groupBy(fn($p) => strtolower(trim($p->email)));
		$with = ['detail', 'jobExperiences'] + ($full ? [2 => 'families', 3 => 'trainings', 4 => 'references'] : []);
		$candidates = TrnCandidateModel::whereIn($lower, $emails)->with($with)->get()->groupBy(fn($c) => strtolower(trim($c->email)));

		$names = self::names($applicants, $candidates);

		return $people->map(function ($person) use ($applicants, $pools, $candidates, $names, $full) {
			$myCandidates = $candidates->get($person->email, collect());
			$myApplicants = $applicants->get($person->email, collect());
			$myPools = $pools->get($person->email, collect());
			$winner = $myCandidates->sortByDesc(fn($c) => max((string) $c->updated_at, (string) $c->detail?->updated_at))->first();
			$applicant = ($winner ? $myApplicants->firstWhere('kode', $winner->kode_applied_candidate) : null) ?? $myApplicants->first();
			$detail = $winner?->detail;
			$pool = $myPools->first();
			$source = $winner ?? $applicant;

			$experience = $winner?->jobExperiences->sortByDesc(fn($j) => [$j->tanggal_selesai === null ? 1 : 0, (string) $j->tanggal_mulai])->first();
			$domisili = ($winner ?? $applicant)?->kode_domisili;
			$yoe = $winner?->tahun_pengalaman ?? $applicant?->tahun_pengalaman;
			$cvPath = $winner?->cv_url ? "/candidates/{$winner->kode}/cv" : ($applicant?->cv_url ? "/applied-candidates/{$applicant->kode}/cv" : null);

			$row = [
				'email' => $person->email,
				// the candidate whose data is shown (latest change); web-hris edits it from the Candidate PDC
				'kode_candidate' => $winner?->kode,
				'stage' => self::STAGES[(int) $person->rank],
				'blacklisted' => $myPools->contains(fn($p) => $p->blacklisted_at !== null),
				'application_date' => $person->application_date,
				'last_updated' => $person->last_updated,
				'source_type' => self::sourceType($winner, $applicant, $pool),
				'source_name' => $names['sumber'][$source?->kode_sumber_kandidat] ?? null,
				'nama_depan' => $winner?->nama_depan ?? $applicant?->nama_depan ?? $pool?->nama,
				'nama_belakang' => $winner?->nama_belakang ?? $applicant?->nama_belakang,
				'tanggal_lahir' => $detail?->tanggal_lahir?->format('Y-m-d') ?? $applicant?->tanggal_lahir?->format('Y-m-d') ?? $pool?->tanggal_lahir?->format('Y-m-d'),
				'tempat_lahir' => $detail?->tempat_lahir,
				// typed under "Others" (not in the HRIS master), until HR picks a code
				'tempat_lahir_lainnya' => $detail?->tempat_lahir_lainnya,
				'jenis_kelamin' => $detail?->jenis_kelamin?->value,
				'status_pernikahan' => self::pick($detail?->kode_status_pernikahan, $names['pernikahan']),
				'agama' => self::pick($detail?->kode_agama, $names['agama']),
				'kewarganegaraan' => $detail?->kewarganegaraan,
				'no_hp' => $winner?->no_hp ?? $applicant?->no_hp ?? $pool?->no_hp,
				'domisili' => self::pick($domisili, $names['provinsi']),
				'alamat_saat_ini' => CandidateAddress::full($detail, 'saat_ini'),
				'no_identitas' => $detail?->no_identitas ?? $pool?->no_identitas,
				'media_sosial' => $detail?->media_sosial,
				'tinggi_badan' => $detail?->tinggi_badan,
				'berat_badan' => $detail?->berat_badan,
				'pendidikan_terakhir' => $detail?->jenjang || $applicant?->pendidikan_terakhir ? [
					'jenjang' => $detail?->jenjang?->value ?? $applicant?->pendidikan_terakhir,
					'institusi' => $detail?->kode_institusi_pendidikan
						? ($names['institusi'][$detail->kode_institusi_pendidikan] ?? null)
						: ($detail?->institusi_pendidikan_lainnya ? $detail->institusi_pendidikan_lainnya . ' (Others)' : null),
				] : null,
				'pengalaman' => [
					'nama_perusahaan' => $experience?->nama_perusahaan,
					'posisi' => $experience?->posisi_terakhir ?? $applicant?->posisi_pengalaman,
					'tahun_pengalaman' => $yoe,
				],
				'cv_path' => $cvPath,
				'candidates' => $myCandidates->sortByDesc('created_at')->map(fn($c) => [
					'kode' => $c->kode, 'kode_talent_request' => $c->kode_talent_request, 'status_rekrutmen' => $c->status_rekrutmen->value,
				])->values()->all(),
			];

			if ($full) {
				$row += [
					'detail' => $detail,
					'families' => $winner?->families->values() ?? [],
					'trainings' => $winner?->trainings->values() ?? [],
					'job_experiences' => $winner?->jobExperiences->values() ?? [],
					'references' => $winner?->references->values() ?? [],
				];
			}

			return $row;
		})->values()->all();
	}

	private static function sourceType(?TrnCandidateModel $candidate, ?TrnAppliedCandidateModel $applicant, ?TrnTalentPoolModel $pool): string
	{
		if ($candidate) return match ($candidate->sumber) {
			'manual_input' => 'talent_search',
			'candidate_pool' => 'talent_pool',
			default => 'job_portal',
		};
		if ($applicant) return $applicant->created_by === null ? 'job_portal' : 'talent_search';

		return $pool?->is_manual_input ? 'talent_search' : 'job_portal';
	}

	private static function pick(?string $kode, array $names): ?array
	{
		return $kode === null ? null : ['kode' => $kode, 'nama' => $names[$kode] ?? null];
	}

	/** Master names (kode => nama) for the codes on this page, one query per master. */
	private static function names(Collection $applicants, Collection $candidates): array
	{
		$hrMaster = resolve('db_prefix') . resolve('db_hr_master');
		$all = $candidates->flatten(1);
		$lookup = fn(string $table, Collection $kodes) => ($kodes = $kodes->filter()->unique()->values())->isEmpty() ? []
			: DB::table($table)->whereIn('kode', $kodes)->pluck('nama', 'kode')->all();

		$details = $all->pluck('detail')->filter();

		return [
			'sumber' => $lookup((new MstSumberKandidatModel)->getTable(), $all->pluck('kode_sumber_kandidat')->merge($applicants->flatten(1)->pluck('kode_sumber_kandidat'))),
			'agama' => $lookup($hrMaster . 'mst_agama', $details->pluck('kode_agama')),
			'pernikahan' => $lookup($hrMaster . 'mst_status_pernikahan', $details->pluck('kode_status_pernikahan')),
			'institusi' => $lookup($hrMaster . 'mst_institusi_pendidikan', $details->pluck('kode_institusi_pendidikan')),
			'provinsi' => $lookup($hrMaster . 'mst_provinsi', $all->pluck('kode_domisili')->merge($applicants->flatten(1)->pluck('kode_domisili'))),
		];
	}
}
