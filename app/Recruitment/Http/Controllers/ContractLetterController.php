<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Models\TrnOnboardingModel;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Contract Letters (web-hris menu, payroll only, 2026-11-30): every PKWT / PKWTT letter that got a number at onboarding, to find one
 * and download it again (GET /onboardings/{id}/letter/pdf). Keys hris_web.recruitment.recruitment_contract_letter.view / .download;
 * recruiters issue the letter but no longer download it.
 */
class ContractLetterController extends BaseController
{
	private const TYPES = ['PKWT', 'PKWTT'];

	/**
	 * GET /contract-letters?search=&jenis=PKWT|PKWTT&kode_perusahaan=&from=&to=&page=&per_page= — the letters, newest letter first.
	 * search = candidate code, name or letter number; from / to = letter date (Y-m-d). `summary` counts every letter (total, pkwtt,
	 * pkwt, this_month) and `perusahaan` lists the companies that have one (the filter), both ignoring the filters. The type, company and
	 * position come from the offer (TrnOnboardingModel::terms()), so the list is built in PHP: letters are few (one per hire).
	 */
	public function index(Request $request)
	{
		$all = $this->rows();

		$search = mb_strtolower(trim((string) $request->query('search', '')));
		$type = in_array($request->query('jenis'), self::TYPES, true) ? $request->query('jenis') : null;
		$company = trim((string) $request->query('kode_perusahaan', ''));
		$from = $this->date($request->query('from'));
		$to = $this->date($request->query('to'));

		$filtered = $all->filter(fn(array $r) => ($search === '' || str_contains(mb_strtolower($r['kode_candidate'] . ' ' . $r['nama'] . ' ' . $r['nomor_surat']), $search))
			&& ($type === null || $r['jenis_kontrak'] === $type)
			&& ($company === '' || ($r['perusahaan']['kode'] ?? null) === $company)
			&& ($from === null || ($r['tanggal_surat'] !== null && $r['tanggal_surat'] >= $from))
			&& ($to === null || ($r['tanggal_surat'] !== null && $r['tanggal_surat'] <= $to)))->values();

		$perPage = $this->perPage($request);
		$page = max((int) $request->query('page', 1), 1);
		$paginator = new LengthAwarePaginator($filtered->forPage($page, $perPage)->values(), $filtered->count(), $perPage, $page);
		$month = now(resolve('app_timezone'))->format('Y-m');

		return $this->jsonTrue([
			'data' => $paginator->items(),
			'meta' => ['current_page' => $paginator->currentPage(), 'per_page' => $paginator->perPage(), 'total' => $paginator->total(), 'last_page' => $paginator->lastPage()],
			'summary' => [
				'total' => $all->count(),
				'pkwtt' => $all->where('jenis_kontrak', 'PKWTT')->count(),
				'pkwt' => $all->where('jenis_kontrak', 'PKWT')->count(),
				'this_month' => $all->filter(fn($r) => str_starts_with((string) $r['tanggal_surat'], $month))->count(),
			],
			'perusahaan' => $all->pluck('perusahaan')->filter()->unique('kode')->sortBy('nama')->values(),
		]);
	}

	/** Every onboarding with a letter number, as list rows. */
	private function rows(): Collection
	{
		$onboardings = TrnOnboardingModel::with(['candidate', 'offering'])->whereNotNull('nomor_surat')
			->orderByDesc('tanggal_surat')->orderByDesc('id')->get();
		$terms = $onboardings->mapWithKeys(fn(TrnOnboardingModel $o) => [$o->id => $o->terms()]);

		$prefix = resolve('db_prefix') . resolve('db_hr_master');
		$names = fn(string $table, string $field) => DB::table($prefix . $table)
			->whereIn('kode', $terms->pluck($field)->filter()->unique()->values())->pluck('nama', 'kode');
		$companies = $names('mst_perusahaan', 'kode_perusahaan');
		$positions = $names('mst_posisi', 'kode_posisi');
		$levels = $names('mst_tingkat_jabatan', 'kode_tingkat_jabatan');

		return $onboardings->map(function (TrnOnboardingModel $o) use ($terms, $companies, $positions, $levels) {
			$t = $terms[$o->id];
			$type = $t->kode_tipe_karyawan ?? null;

			return [
				'id' => $o->id,
				'nomor_surat' => $o->nomor_surat,
				'tanggal_surat' => $o->tanggal_surat?->format('Y-m-d'),
				'revisi_surat' => (int) $o->revisi_surat,
				'jenis_kontrak' => $type ? (TrnOnboardingModel::isFixedTerm($type) ? 'PKWT' : 'PKWTT') : null,
				'durasi_kontrak_bulan' => $type && TrnOnboardingModel::isFixedTerm($type) ? ($t->durasi_kontrak_bulan ?? null) : null,
				'kode_candidate' => $o->kode_candidate,
				'nama' => $o->candidate?->fullName() ?? '',
				'kode_talent_request' => $o->candidate?->kode_talent_request,
				'posisi' => ($t->kode_posisi ?? null) ? ['kode' => $t->kode_posisi, 'nama' => $positions[$t->kode_posisi] ?? null] : null,
				'tingkat_jabatan' => ($t->kode_tingkat_jabatan ?? null) ? ($levels[$t->kode_tingkat_jabatan] ?? $t->kode_tingkat_jabatan) : null,
				'perusahaan' => ($t->kode_perusahaan ?? null) ? ['kode' => $t->kode_perusahaan, 'nama' => $companies[$t->kode_perusahaan] ?? $t->kode_perusahaan] : null,
				'tanggal_bergabung' => $o->tanggal_bergabung?->format('Y-m-d'),
				'tanggal_mulai' => $o->startDate()?->format('Y-m-d'),
				'status' => $o->status,
			];
		});
	}

	private function date(mixed $value): ?string
	{
		if (!is_string($value) || $value === '') return null;
		try {
			return Carbon::createFromFormat('Y-m-d', $value)->format('Y-m-d');
		} catch (\Throwable) {
			return null;
		}
	}
}
