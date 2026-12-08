<?php

namespace App\Recruitment\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Table trn_psikotes_sesi in the psikotes database: one attempt of a psikotes account (the user's call, 2026-10-29). A recruitment
 * attempt (kode_candidate, kode_ptk) holds the tests given (is_*) and the schedule itself; a batch attempt (id_batch_peserta)
 * reads them from its batch. The answers carry id_sesi; api-psikotes logs in on, and saves to, the account's latest attempt.
 */
class PsikotesSesiModel extends ParentModel
{
	protected $fillable = [
		'id_peserta', 'ke', 'kode_candidate', 'kode_ptk', 'id_batch_peserta',
		'is_cfit', 'is_papi', 'is_kraeplin', 'is_ist_ra', 'is_ist_zr', 'tanggal_awal', 'tanggal_akhir', 'created_by',
	];

	protected $casts = [
		'tanggal_awal' => 'datetime:Y-m-d H:i:s',
		'tanggal_akhir' => 'datetime:Y-m-d H:i:s',
		'created_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->psikotes . 'trn_psikotes_sesi';
	}

	public function peserta(): BelongsTo
	{
		return $this->belongsTo(PesertaPsikotesModel::class, 'id_peserta', 'id');
	}

	public function batch(): BelongsTo
	{
		return $this->belongsTo(BatchPesertaModel::class, 'id_batch_peserta', 'id');
	}

	/** Where the tests given and the schedule are read: the batch, or this attempt. */
	public function setting(): ParentModel
	{
		return $this->id_batch_peserta && $this->batch ? $this->batch : $this;
	}

	/** The tests given in this attempt (keys of PesertaPsikotesModel::TESTS). */
	public function givenTests(): array
	{
		$source = $this->setting();

		return array_keys(array_filter(PesertaPsikotesModel::TESTS, fn($column) => (bool) ($source->{$column} ?? false)));
	}

	public function start(): ?Carbon
	{
		$value = $this->setting()->tanggal_awal;

		return $value ? Carbon::parse($value) : null;
	}

	public function end(): ?Carbon
	{
		$value = $this->setting()->tanggal_akhir;

		return $value ? Carbon::parse($value) : null;
	}

	/** Test choice key => done, for the tests given; a test is done once every one of its parts has answers in this attempt. */
	public function testProgress(): array
	{
		$codes = array_keys($this->answeredAt());
		$progress = [];
		foreach ($this->givenTests() as $test) {
			$progress[$test] = !array_diff(PesertaPsikotesModel::TEST_CODES[$test], $codes);
		}

		return $progress;
	}

	/** mst_soal kode_test => when it was last answered in this attempt (straight from the answer tables). */
	public function answeredAt(): array
	{
		if (array_key_exists('answered_at', $this->relations)) return $this->relations['answered_at'];
		$soal = (new SoalPsikotesModel)->getTable();
		$answered = [];
		foreach ([new TrnPsikotesModel, new TrnPsikotesIsiModel] as $answers) {
			$table = $answers->getTable();
			$rows = DB::table($table)->join($soal, "$soal.id", '=', "$table.id_soal")->where("$table.id_sesi", $this->id)
				->groupBy("$soal.kode_test")->selectRaw("$soal.kode_test as kode, MAX($table.created_at) as at")->get();
			foreach ($rows as $row) $answered[$row->kode] = $row->at;
		}
		$this->setRelation('answered_at', $answered);

		return $answered;
	}

	public function complete(): bool
	{
		$progress = $this->testProgress();

		return $progress && !in_array(false, $progress, true);
	}

	/** Still running: its schedule has not ended and not every test is done (a new attempt would take over its answers). */
	public function running(): bool
	{
		$end = $this->end();

		return (!$end || $end->isFuture()) && !$this->complete();
	}

	/** When the tests were taken: the last answer, else the test date of the data diri. */
	public function testedAt(): ?string
	{
		$last = $this->answeredAt() ? max($this->answeredAt()) : null;

		return $last ?: $this->tanggal_tes;
	}

	/**
	 * The folder of this attempt's camera photos under api-hris's storage psikotes_foto/ (one sub-folder per test code), the
	 * same path api-psikotes saves to: ptk/{kode_ptk}/{kode_candidate}/attempt-{ke}, or batch/{id_batch}/{id_peserta}/attempt-{ke}.
	 */
	public function photoFolder(): string
	{
		$safe = fn($value) => preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $value);
		$base = $this->id_batch_peserta
			? 'batch/' . $safe($this->id_batch_peserta) . '/' . $safe($this->id_peserta)
			: 'ptk/' . $safe($this->kode_ptk ?: 'no-ptk') . '/' . $safe($this->kode_candidate ?: $this->id_peserta);

		return "$base/attempt-" . (int) $this->ke;
	}

	/** The latest attempt of the account, or null. */
	public static function latestOf(int $idPeserta): ?self
	{
		return self::where('id_peserta', $idPeserta)->orderByDesc('ke')->first();
	}

	/** The next attempt of the account: ke = the latest + 1. */
	public static function nextKe(int $idPeserta): int
	{
		return ((int) self::where('id_peserta', $idPeserta)->max('ke')) + 1;
	}
}
