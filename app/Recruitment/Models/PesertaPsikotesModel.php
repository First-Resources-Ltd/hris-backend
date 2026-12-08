<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Table mst_peserta in the psikotes database: the psikotes account of one person (logs in by email; the user's call, 2026-10-29:
 * the email is the person). The account takes the tests in attempts (trn_psikotes_sesi): each holds the tests, schedule and
 * answers of one psikotes (a PTK, a retest, a batch). id_batch_peserta, kode_candidate, is_* and tanggal_* here are the old
 * single-psikotes columns, read only to make attempt 1 of an account without attempts.
 */
class PesertaPsikotesModel extends ParentModel
{
	/** Test choice key => column; CFIT is the four CFIT subtests together. */
	public const TESTS = ['cfit' => 'is_cfit', 'papi' => 'is_papi', 'kraeplin' => 'is_kraeplin', 'ist_ra' => 'is_ist_ra', 'ist_zr' => 'is_ist_zr'];

	/** Test choice key => the mst_soal kode_test values that count it as done. */
	public const TEST_CODES = [
		'cfit' => ['CFIT1', 'CFIT2', 'CFIT3', 'CFIT4'],
		'papi' => ['PAPI'],
		'kraeplin' => ['KPL'],
		'ist_ra' => ['IST-RA'],
		'ist_zr' => ['IST-ZR'],
	];

	protected $fillable = [
		'email', 'password', 'nama_lengkap', 'id_batch_peserta', 'kode_candidate',
		'is_cfit', 'is_papi', 'is_kraeplin', 'is_ist_ra', 'is_ist_zr', 'tanggal_awal', 'tanggal_akhir', 'login_chances', 'token',
	];

	protected $casts = [
		'tanggal_awal' => 'datetime:Y-m-d H:i:s',
		'tanggal_akhir' => 'datetime:Y-m-d H:i:s',
		'login_at' => 'datetime:Y-m-d H:i:s',
	];

	/** The attempts of this account (trn_psikotes_sesi), oldest first. */
	public function attempts(): HasMany
	{
		return $this->hasMany(PsikotesSesiModel::class, 'id_peserta', 'id')->orderBy('ke');
	}

	/**
	 * The latest attempt; an account made without one (the old batch / register paths) gets attempt 1 first, from its own
	 * columns, with the answers it already has.
	 */
	public function latestAttempt(): PsikotesSesiModel
	{
		if ($latest = PsikotesSesiModel::latestOf($this->id)) return $latest;

		$own = !$this->id_batch_peserta;
		$sesi = PsikotesSesiModel::create([
			'id_peserta' => $this->id,
			'ke' => 1,
			'kode_candidate' => $this->kode_candidate,
			'id_batch_peserta' => $this->id_batch_peserta,
			...($own ? array_merge(
				array_map(fn($column) => $this->{$column}, array_combine(self::TESTS, self::TESTS)),
				['tanggal_awal' => $this->tanggal_awal, 'tanggal_akhir' => $this->tanggal_akhir],
			) : []),
		]);
		foreach ([new TrnPsikotesModel, new TrnPsikotesIsiModel] as $answers) {
			DB::table($answers->getTable())->where('id_peserta', $this->id)->whereNull('id_sesi')->update(['id_sesi' => $sesi->id]);
		}

		return $sesi;
	}

	protected $hidden = [
		'password'
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'mst_peserta';
	}

	public function batch(): BelongsTo
	{
		return $this->belongsTo(BatchPesertaModel::class, 'id_batch_peserta', 'id');
	}

	public function trnPsikotes(): HasMany
	{
		return $this->hasMany(TrnPsikotesModel::class, 'id_peserta', 'id');
	}

	public function trnPsikotesIsi(): HasMany
	{
		return $this->hasMany(TrnPsikotesIsiModel::class, 'id_peserta', 'id');
	}
}
