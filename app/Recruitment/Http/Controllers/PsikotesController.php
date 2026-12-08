<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Http\Requests\BatchPsikotesRequest;
use App\Recruitment\Jobs\SendPsikotesInvitation;
use App\Recruitment\Models\BatchPesertaModel;
use App\Recruitment\Models\PesertaPsikotesModel;
use App\Recruitment\Models\PsikotesSesiModel;
use App\Recruitment\Models\SoalPsikotesModel;
use App\Recruitment\Models\TrnPsikotesIsiModel;
use App\Recruitment\Models\TrnPsikotesModel;
use App\Recruitment\Support\AfterResponse;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class PsikotesController extends BaseController
{
	/** POST /psikotes/batches: creates the batch and registers each email as its participant (an email can be in one batch only). */
	public function batchPsikotest(BatchPsikotesRequest $request)
	{
		$emails = $request->validated('email');

		$registered = PesertaPsikotesModel::whereIn('email', $emails)->pluck('email');
		if ($registered->isNotEmpty()) {
			return $this->jsonFalse(['message' => $registered->implode(', ') . ' is already registered']);
		}

		$batch = DB::transaction(function () use ($request, $emails) {
			$batch = BatchPesertaModel::create($request->batchAttributes());
			$this->addParticipants($batch, $emails);

			return $batch;
		});

		return $this->jsonTrue(['message' => 'New batch has been saved', 'data' => $batch]);
	}

	/**
	 * Registers each email as a participant of the batch, with a generated psikotes password (sent later by the invitation), and its
	 * attempt in this batch (the tests and the schedule are read from the batch).
	 */
	private function addParticipants(BatchPesertaModel $batch, iterable $emails): void
	{
		foreach ($emails as $email) {
			$peserta = $batch->peserta()->create([
				'email' => $email,
				'password' => Crypt::encryptString($this->generateRandomStrings(10)),
			]);
			PsikotesSesiModel::create(['id_peserta' => $peserta->id, 'ke' => 1, 'id_batch_peserta' => $batch->id]);
		}
	}

	/**
	 * PATCH /psikotes/batches/{batch}: changes the fields sent (a missing or null field keeps its value) and registers the emails
	 * that have no psikotes account yet; emails that already have one, in this batch or another, are skipped.
	 */
	public function updateBatch(Request $request, $id)
	{
		$input = $request->all();

		$batch_peserta = BatchPesertaModel::find($id);

		if (!$batch_peserta) {
			return $this->jsonFalse(['message' => "Batch not found " . $id]);
		}

		// no email list = no participants to add (the old code failed with "Error update batch")
		$emails = array_unique((array)($input["email"] ?? []));
		$registered = PesertaPsikotesModel::whereIn('email', $emails)->pluck('email')->all();

		try {
			DB::transaction(function () use ($input, $batch_peserta, $emails, $registered) {
				$batch_peserta->fill(array_filter(Arr::only($input, $batch_peserta->getFillable()), fn($value) => $value !== null));
				$batch_peserta->touch();

				$this->addParticipants($batch_peserta, array_diff($emails, $registered));
			});
		} catch (Exception $e) {
			return $this->jsonFalse(['message' => "Error update batch"]);
		}

		return $this->jsonTrue(['message' => "Batch has been updated", 'data' => $batch_peserta]);
	}

	/** GET /psikotes/batches?text=&limit=&page=: the batches, newest first; text searches nama, limit (default 10) is kept between 1 and 100. */
	public function getAllBatchPsikotest(Request $request)
	{
		$text = $request->input('text');
		$limit = min(max((int)$request->input('limit', 10), 1), 100);

		$batches = BatchPesertaModel::when(isset($text), fn($query) => $query->where('nama', 'LIKE', '%' . $text . '%'))
			->orderBy('id', 'desc')
			->paginate($limit);

		return $this->jsonTrue([
			"data" => $batches->items(),
			"total_page" => $batches->lastPage(),
			"current_page" => $batches->currentPage(),
		]);
	}

	/**
	 * The tests a batch can include, as shown per participant: the batch's flag, where the answers are stored (trn_psikotes or
	 * trn_psikotes_isi) and the soal kode_test values that all must have answers for the test to count as done.
	 */
	private const BATCH_TESTS = [
		'cfit' => ['is_cfit', 'trn_psikotes', ['CFIT1', 'CFIT2', 'CFIT3', 'CFIT4']],
		'papi' => ['is_papi', 'trn_psikotes', ['PAPI']],
		'kraeplin' => ['is_kraeplin', 'trn_psikotes_isi', ['KPL']],
		'ist_ra' => ['is_ist_ra', 'trn_psikotes_isi', ['IST-RA']],
		'ist_zr' => ['is_ist_zr', 'trn_psikotes_isi', ['IST-ZR']],
	];

	/**
	 * GET /psikotes/batches/{batch}: the batch and, per participant, each test as true (done), false (not done) or null (not in
	 * the batch), and a status: Completed, In Progress (logged in), Not Started, or Ended (no login chances left).
	 */
	public function getPesertaByBatch($id)
	{
		$batch = BatchPesertaModel::find($id);

		if (!$batch) {
			return $this->jsonFalse(['message' => "Batch not found " . $id]);
		}

		$participants = $batch->peserta()->orderBy('id')->get(['id', 'email', 'token', 'login_chances']);
		$answered = [
			'trn_psikotes' => $this->answeredTests(TrnPsikotesModel::class, $batch),
			'trn_psikotes_isi' => $this->answeredTests(TrnPsikotesIsiModel::class, $batch),
		];

		$result = [];

		foreach ($participants as $p) {
			$row = ["email" => $p->email];

			foreach (self::BATCH_TESTS as $key => [$flag, $source, $kode_tests]) {
				$done = !array_diff($kode_tests, $answered[$source][$p->id] ?? []);
				$row[$key] = $batch->$flag == 1 && $done ? true : ($batch->$flag == 0 ? null : false);
			}

			$row["status"] = !in_array(false, $row, true) ? "Completed"
				: ($p->token != null ? "In Progress" : ($p->login_chances > 0 ? "Not Started" : "Ended"));

			$result[] = $row;
		}

		return $this->jsonTrue(["data" => [
			"deskripsi" => $batch->deskripsi,
			"nama" => $batch->nama,
			"is_cfit" => $batch->is_cfit,
			"is_papi" => $batch->is_papi,
			"is_kraeplin" => $batch->is_kraeplin,
			"is_ist_ra" => $batch->is_ist_ra,
			"is_ist_zr" => $batch->is_ist_zr,
			"tanggal_awal" => $batch->tanggal_awal,
			"tanggal_akhir" => $batch->tanggal_akhir,
			"peserta" => $result
		]]);
	}

	/**
	 * The soal kode_test values each participant has at least one answer for in the given answer table, in its attempts of this
	 * batch: [id_peserta => [kode_test, ...]].
	 */
	private function answeredTests(string $answerModel, BatchPesertaModel $batch): array
	{
		return $answerModel::query()
			->from((new $answerModel)->getTable() . ' as t')
			->join((new SoalPsikotesModel)->getTable() . ' as s', 's.id', '=', 't.id_soal')
			->join((new PsikotesSesiModel)->getTable() . ' as a', 'a.id', '=', 't.id_sesi')
			->where('a.id_batch_peserta', $batch->id)
			->distinct()
			->get(['t.id_peserta', 's.kode_test'])
			->groupBy('id_peserta')
			->map(fn($rows) => $rows->pluck('kode_test')->all())
			->all();
	}

	/**
	 * POST /psikotes/invitations {email[]}: queues the psikotes invitation with their login for each participant (any batch;
	 * SendPsikotesInvitation, spec 2026-10-26-email-queue-design.md). An email without a psikotes account, a password that can't be
	 * decrypted or a send that failed every try is logged and skipped; the answer is the same.
	 */
	public function sendEmailPsikotest(Request $request)
	{
		foreach ((array)$request->input('email', []) as $email) {
			SendPsikotesInvitation::dispatch((string)$email);
		}
		AfterResponse::workQueue();

		return $this->jsonTrue(['message' => 'The invitations are being sent.']);
	}
}
