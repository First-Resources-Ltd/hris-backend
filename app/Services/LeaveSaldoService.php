<?php

namespace App\Services;

use App\Models\ActivityModel;
use App\Models\ApprovalCutiPotongGajiModel;
use App\Models\BiodataModel;
use App\Models\PlafonCutiModel;
use App\Models\SettingCutiModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiModel;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Saldo cuti tahunan karyawan. Tidak ada angka "used" yang disimpan: sisa selalu dihitung dari trn_cuti_detail
 * (satu baris per hari) milik pengajuan yang tidak ditolak / dibatalkan, jadi pembatalan dan penolakan otomatis
 * mengembalikan saldo.
 *
 * trn_cuti_detail.tipe:
 * - plafon       memakai plafon id_plafon
 * - pinjam       hutang cuti; id_plafon kosong sampai dilunasi oleh generate plafon tahun berikutnya
 *                (generate mengisi amount penuh, loan_amount = hutang, lalu mengisi id_plafon hari pinjam)
 * - potong_gaji  cuti tidak dibayar (activity is_cuti_tidak_dibayar), tidak mengurangi saldo
 *
 * Pembagian hari: plafon yang paling dulu hangus -> pinjam (batas per perusahaan, mst_setting_cuti) -> potong gaji.
 */
class LeaveSaldoService
{
	/** Activity cuti yang hari pinjamnya dihitung sebagai hutang dan dilunasi oleh generate plafon (HRIS generate_cuti). */
	const KODE_ACTIVITY_PINJAM = 'ACT004';

	/**
	 * Plafon aktif hari ini, urut dari yang paling dulu hangus. Tiap item: id, date, exp_date, amount, loan_amount,
	 * used (approved final), pending, remainder. [lock] mengunci baris plafon (panggil di dalam DB transaction).
	 */
	public function periods(string $nik, bool $lock = false): Collection
	{
		$query = PlafonCutiModel::where('nik', $nik)->where('exp_date', '>=', Carbon::today()->format('Y-m-d'))->orderBy('exp_date')->orderBy('id');
		if ($lock) {
			$query->lockForUpdate();
		}

		return $this->build($nik, $query->get());
	}

	/**
	 * Plafon [years] tahun terakhir (tahun `date` >= tahun ini - [years] + 1) termasuk yang sudah hangus, ditambah plafon
	 * yang masih aktif; urut dari yang paling dulu hangus. Item sama dengan periods() ditambah:
	 * - borrowed  hari pinjam cuti selama periode ini, dibayar dari plafon berikutnya. Plafon terbaru: hutang aktif.
	 * (loan_amount = hari pinjam periode sebelumnya yang dipotong dari plafon ini.)
	 */
	public function history(string $nik, int $years = 3): Collection
	{
		$all = PlafonCutiModel::where('nik', $nik)->get();
		if ($all->isEmpty()) {
			return collect();
		}

		$today = Carbon::today();
		$plafon = $all->filter(fn($p) => Carbon::parse($p->exp_date)->gte($today) || (isset($p->date) && Carbon::parse($p->date)->year >= $today->year - $years + 1))
			->sortBy(fn($p) => [Carbon::parse($p->exp_date)->format('Y-m-d'), (int)$p->id])->values();

		// plafon berikutnya = tanggal mulai setelahnya; hari pinjam yang sudah dilunasi menunjuk ke plafon itu (id_plafon)
		$by_date = $all->sortBy(fn($p) => [isset($p->date) ? Carbon::parse($p->date)->format('Y-m-d') : '', (int)$p->id])->values();
		$next = [];
		foreach ($by_date as $i => $p) {
			$next[$p->id] = $by_date[$i + 1]->id ?? null;
		}

		$pinjam = $this->details($nik)->where('tipe', 'pinjam')->whereNotNull('id_plafon');
		$debt = $this->debt($nik)->count();

		return $this->build($nik, $plafon)->map(function ($item) use ($next, $pinjam, $debt) {
			$next_id = $next[$item["id"]] ?? null;
			$item["borrowed"] = isset($next_id) ? $pinjam->where('id_plafon', $next_id)->count() : $debt;
			return $item;
		})->values();
	}

	/** Item periode untuk [plafon]: lihat periods(). */
	private function build(string $nik, Collection $plafon): Collection
	{
		$details = $plafon->isEmpty() ? collect() : $this->details($nik)->whereIn('id_plafon', $plafon->pluck('id')->all());

		// jatah cuti tiap periode dari regulasi trn_batas_plafon_cuti
		$plafon_amount = app(CutiPlafonService::class)->amounts($nik, $plafon);

		return $plafon->map(function ($item) use ($details, $plafon_amount) {
			$own = $details->where('id_plafon', $item->id);
			$used = $own->filter(fn($d) => isset($d->cuti?->approved_final_at))->count();
			$pending = $own->count() - $used;

			return [
				"id" => (string)$item->id,
				"date" => isset($item->date) ? Carbon::parse($item->date)->format('Y-m-d') : null,
				"exp_date" => Carbon::parse($item->exp_date)->format('Y-m-d'),
				"amount" => $plafon_amount[$item->id],
				"loan_amount" => (int)($item->loan_amount ?? 0),
				"used" => $used,
				"pending" => $pending,
				"remainder" => $plafon_amount[$item->id] - $used - $pending,
				// sudah hangus: sisa (remainder) tidak bisa dipakai lagi
				"is_expired" => Carbon::parse($item->exp_date)->lt(Carbon::today())
			];
		})->values();
	}

	/** Hari pinjam yang belum dilunasi: tipe pinjam, activity cuti (ACT004), id_plafon masih kosong. */
	public function debt(string $nik): Collection
	{
		return $this->details($nik)->where('tipe', 'pinjam')->where('kode_activity', self::KODE_ACTIVITY_PINJAM)->whereNull('id_plafon')->values();
	}

	/** Batas pinjam cuti perusahaan karyawan; tidak ada setting = tidak boleh pinjam. */
	public function borrowLimit(string $nik): int
	{
		$kode_perusahaan = $this->workplace($nik)?->kode_perusahaan;

		if (!isset($kode_perusahaan)) {
			return 0;
		}

		return (int)(SettingCutiModel::where('kode_perusahaan', $kode_perusahaan)->value('max_pinjam_cuti') ?? 0);
	}

	/**
	 * Penyetuju final cuti potong gaji untuk karyawan (mst_approval_cuti_potong_gaji): baris perusahaan + lokasi
	 * karyawan, kalau tidak ada baris perusahaan dengan lokasi kosong. null = belum di-setting, potong gaji tidak boleh.
	 */
	public function potongGajiApprover(string $nik): ?string
	{
		$workplace = $this->workplace($nik);
		if (!isset($workplace?->kode_perusahaan)) {
			return null;
		}

		return ApprovalCutiPotongGajiModel::where('kode_perusahaan', $workplace->kode_perusahaan)
			->where(fn($q) => $q->where('kode_lokasi', $workplace->kode_lokasi)->orWhereNull('kode_lokasi'))
			->orderByRaw('kode_lokasi IS NULL')
			->value('nik_approval');
	}

	/**
	 * Permintaan pembatalan cuti / izin yang sudah di-approve dan masih menunggu keputusan atasan
	 * (cancel_requested_at terisi, belum cancel_approved_at / cancel_rejected_at).
	 */
	public static function cancelPending($trn): bool
	{
		return isset($trn->cancel_requested_at) && !isset($trn->cancel_approved_at) && !isset($trn->cancel_rejected_at) && !isset($trn->canceled_at);
	}

	/** Pengajuan berisi hari potong gaji, jadi setelah atasan masih perlu approval final. */
	public function needsFinalApproval(TrnCutiModel $trn): bool
	{
		return $trn->cuti_detail->contains(fn($d) => $d->tipe == 'potong_gaji');
	}

	/**
	 * Status pengajuan cuti: Canceled, Rejected, Approved (final), Approved Leader (atasan sudah approve, menunggu
	 * penyetuju potong gaji), Pending.
	 */
	public static function status($trn): string
	{
		if (isset($trn->canceled_at)) {
			return "Canceled";
		}
		if (isset($trn->rejected_at)) {
			return "Rejected";
		}
		if (isset($trn->approved_final_at)) {
			return "Approved";
		}
		if (isset($trn->approved_at)) {
			return "Approved Leader";
		}

		return "Pending";
	}

	/**
	 * Ringkasan untuk dashboard dan form: amount, used, pending, debt, borrow_left, remainder (sisa plafon - hutang),
	 * available (sisa plafon yang bisa dipakai), periods.
	 */
	public function summary(string $nik): array
	{
		$periods = $this->periods($nik);
		$debt = $this->debt($nik);
		$debt_used = $debt->filter(fn($d) => isset($d->cuti?->approved_final_at))->count();
		$available = (int)$periods->sum('remainder');

		return [
			"amount" => (int)$periods->sum('amount'),
			"used" => (int)$periods->sum('used') + $debt_used,
			"pending" => (int)$periods->sum('pending') + ($debt->count() - $debt_used),
			"debt" => $debt->count(),
			"borrow_left" => max($this->borrowLimit($nik) - $debt->count(), 0),
			"available" => $available,
			"remainder" => $available - $debt->count(),
			"periods" => $periods
		];
	}

	/**
	 * Membagi [dates] menjadi plafon / pinjam / potong_gaji. Mengunci plafon karyawan, jadi panggil di dalam
	 * DB transaction yang juga menyimpan trn_cuti_detail-nya. Hasil per tanggal (urut tanggal):
	 * date, tipe, id_plafon, kode_activity ([kode_activity] untuk plafon/pinjam, activity potong gaji untuk potong_gaji).
	 * Return null kalau karyawan belum punya plafon aktif sama sekali.
	 */
	public function allocate(string $nik, array $dates, string $kode_activity): ?array
	{
		$periods = $this->periods($nik, true);
		if ($periods->isEmpty()) {
			return null;
		}

		$left = $periods->pluck('remainder', 'id')->all();
		$borrow_left = max($this->borrowLimit($nik) - $this->debt($nik)->count(), 0);
		$kode_potong_gaji = null;

		sort($dates);
		$result = [];
		foreach ($dates as $date) {
			$plafon = $periods->first(fn($p) => $left[$p["id"]] > 0 && Carbon::parse($date)->lte(Carbon::parse($p["exp_date"])));

			if (isset($plafon)) {
				$left[$plafon["id"]] -= 1;
				$result[] = ["date" => $date, "tipe" => "plafon", "id_plafon" => $plafon["id"], "kode_activity" => $kode_activity];
			} else if ($borrow_left > 0) {
				$borrow_left -= 1;
				$result[] = ["date" => $date, "tipe" => "pinjam", "id_plafon" => null, "kode_activity" => $kode_activity];
			} else {
				$kode_potong_gaji = $kode_potong_gaji ?? $this->potongGajiActivity()?->kode;
				$result[] = ["date" => $date, "tipe" => "potong_gaji", "id_plafon" => null, "kode_activity" => $kode_potong_gaji];
			}
		}

		return $result;
	}

	/**
	 * Hari pinjam (hutang cuti, id_plafon kosong) dipindah ke plafon yang kosong lagi, mis. karena pengajuan lain dibatalkan /
	 * ditolak. Tanpa ini hari pinjam tetap jadi hutang padahal plafon masih bersisa: available tampak ada, hutang ikut terhitung,
	 * dan generate plafon tahun berikutnya memotongnya. Urut tanggal cuti, ke plafon yang paling dulu hangus dan masih berlaku
	 * pada tanggal itu (sama dengan allocate). Mengunci plafon karyawan. Hasil: jumlah hari yang dipindah.
	 */
	public function rebalance(string $nik): int
	{
		$periods = $this->periods($nik, true);
		$left = $periods->pluck('remainder', 'id')->map(fn($v) => (int)$v)->all();
		if ($periods->isEmpty() || max($left) <= 0) {
			return 0;
		}

		$moved = 0;
		foreach ($this->debt($nik)->sortBy(fn($d) => [Carbon::parse($d->date)->format('Y-m-d'), (int)$d->id]) as $day) {
			$plafon = $periods->first(fn($p) => $left[$p["id"]] > 0 && Carbon::parse($day->date)->lte(Carbon::parse($p["exp_date"])));
			if (!isset($plafon)) {
				continue;
			}

			$left[$plafon["id"]] -= 1;
			$day->tipe = 'plafon';
			$day->id_plafon = $plafon["id"];
			$day->save();
			$moved++;
		}

		return $moved;
	}

	public function potongGajiActivity(): ?ActivityModel
	{
		return ActivityModel::where('is_cuti_tidak_dibayar', 1)->where(fn($q) => $q->where('is_plafon_cuti', 0)->orWhereNull('is_plafon_cuti'))->first();
	}

	/** tipe untuk cuti yang tidak memakai plafon (jenis cuti khusus): potong_gaji untuk cuti tidak dibayar, selain itu null. */
	public function tipeFor(ActivityModel $activity): ?string
	{
		return $activity->is_cuti_tidak_dibayar == 1 ? 'potong_gaji' : null;
	}

	/** Perusahaan dan lokasi karyawan saat ini (trn_detail_perusahaan dari riwayat terakhir). */
	private function workplace(string $nik)
	{
		return BiodataModel::with('riwayat_detail_perusahaan.detail_perusahaan')->where('nik', $nik)->first()
			?->riwayat_detail_perusahaan?->detail_perusahaan;
	}

	/** Hari plafon & pinjam milik pengajuan karyawan yang tidak ditolak / dibatalkan. */
	private function details(string $nik): Collection
	{
		return TrnCutiDetailModel::with('cuti')->whereIn('tipe', ['plafon', 'pinjam'])->whereHas('cuti', function ($query) use ($nik) {
			$query->where('nik', $nik)->whereNull('rejected_at')->whereNull('canceled_at');
		})->get();
	}
}
