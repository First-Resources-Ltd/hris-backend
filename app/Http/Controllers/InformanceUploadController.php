<?php

namespace App\Http\Controllers;

use App\Models\TrnIDPActualFileModel;
use App\Models\TrnIDPActualModel;
use App\Models\TrnIDPActualReviewModel;
use App\Models\TrnIDPModel;
use App\Models\TrnIDPTargetModel;
use App\Models\TrnPenilaianModel;
use App\Models\TrnTalentDevelopmentActualFileModel;
use App\Models\TrnTalentDevelopmentActualModel;
use App\Models\TrnTalentDevelopmentActualReviewModel;
use App\Models\TrnTalentDevelopmentModel;
use App\Models\TrnTalentDevelopmentTargetModel;
use Carbon\Carbon;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Upload from the ESS app: the Upload queue sends the changes saved on the phone one by one.
 * Ported from informance V1: POST idp_actual, idp_actual_review, talent_development_actual,
 * talent_development_actual_review, penilaian/{id}; plus PUT for reviews.
 *
 * Every save endpoint:
 * - takes `client_id`, the phone's local id: the same request sent twice (connection lost after the server
 *   saved it) gets the first saved row back instead of a duplicate;
 * - answers `data` = the saved object, in the same shape as its GET endpoint;
 * - rejects with success false and a `message` of one sentence for the user. HTTP 4xx = rejected (the user
 *   has to fix it), 5xx = server error (the phone tries again).
 *
 * The creator (created_by, reviewer, rater) always comes from the token, never from the body.
 */
class InformanceUploadController extends BaseController
{
	/** Quality texts of a review; null or "Empty" = comment only (stored as "Empty"). */
	private const REVIEWS = ['Sangat Memuaskan', 'Memuaskan', 'Kurang Memuaskan', 'Sangat Tidak Memuaskan'];

	/** How long a client_id is remembered. */
	private const CLIENT_ID_DAYS = 30;

	/**
	 * POST /idp_actual {client_id, idp_target_id, actual_date (Y-m-d), keterangan_actual, file_actual_base64[]}
	 * Only when the target allows the user's role (allow_mentee / allow_mentor / allow_pic) and the IDP is running.
	 * The old app sends `id` (a UUID) instead of client_id; it is used as the entry id like before.
	 */
	public function idp_actual(Request $request)
	{
		$input = $this->validated($request, [
			'client_id' => 'nullable|string|max:100',
			'id' => 'nullable|string|max:50',
			'idp_target_id' => 'required|string',
			'actual_date' => 'required|date_format:Y-m-d',
			'keterangan_actual' => 'present|nullable|string',
			'file_actual_base64' => 'required|array|min:1',
		]);
		$user_nik = (string)$this->getNik($request->bearerToken());

		$target = TrnIDPTargetModel::find($input['idp_target_id']);
		$idp = $target ? TrnIDPModel::find($target->idp_id) : null;
		if (!$idp) return $this->jsonFalse(__('domain.target_idp_tidak_ditemukan_92878f'), 404);
		if ($idp->canceled_at) return $this->jsonFalse(__('domain.program_idp_sudah_dibatalkan_461e01'), 422);
		if (Carbon::today()->gt(Carbon::parse($idp->tgl_selesai))) return $this->jsonFalse(__('domain.program_idp_sudah_berakhir_32da88'), 422);
		if (Carbon::today()->lt(Carbon::parse($idp->tgl_mulai))) return $this->jsonFalse(__('domain.program_idp_belum_dimulai_c69147'), 422);
		if (!$this->canWriteIdpEntry($idp, $target, $user_nik)) return $this->jsonFalse(__('domain.anda_tidak_bisa_mencatat_progres_untuk_target_ini_112aaa'), 403);

		$header = [
			'idp_target_id' => $target->id,
			'actual_date' => $input['actual_date'],
			'actual_value' => 1,
			'keterangan_actual' => (string)($input['keterangan_actual'] ?? ''),
			'created_by' => $user_nik,
		];

		$actual = $this->once('idp_actual', $user_nik, $input['client_id'] ?? null, fn($id) => TrnIDPActualModel::find($id), function () use ($input, $header) {
			// Same id (old app) or same content → the existing row.
			$exists = (!empty($input['id']) ? TrnIDPActualModel::find($input['id']) : null) ?? TrnIDPActualModel::where($header)->first();
			if ($exists) return $exists;

			$actual = new TrnIDPActualModel();
			$actual->forceFill($header + [
				'id' => !empty($input['id']) ? $input['id'] : (string)Str::uuid(),
				'created_at' => now(),
				'last_ip_address' => request()->ip(),
			])->save();

			foreach ($input['file_actual_base64'] as $file) {
				TrnIDPActualFileModel::create([
					'idp_actual_id' => $actual->id,
					'file_path' => $this->validate_upload_path(is_object($file) ? (array)$file : $file, $header['idp_target_id'], 'idp_actual'),
				]);
			}
			return $actual;
		});

		return $this->jsonTrue(['data' => (new IDPActualController())->entry($actual), 'message' => __('domain.entri_idp_tersimpan_939860')]);
	}

	/**
	 * POST /idp_actual_review {client_id, idp_actual_id, review, people_comment}
	 * PUT /idp_actual_review/{id} {idp_actual_id, review, people_comment} — only by the review's creator.
	 * Anyone who may see the entry (IDPActualController::can_view_idp: mentee, mentor or PIC of any target of
	 * the IDP, or its mentee is a subordinate in the user's branch).
	 */
	public function idp_actual_review(Request $request, ?string $id = null)
	{
		return $this->review($request, $id, TrnIDPActualReviewModel::class, 'idp_actual_id', function (string $actual_id, string $user_nik) {
			$actual = TrnIDPActualModel::with('idpTarget')->find($actual_id);
			if (!$actual || !$actual->idpTarget) $this->jsonFalse(__('domain.entri_idp_tidak_ditemukan_a223d6'), 404);
			if (!(new IDPActualController())->can_view_idp($user_nik, $actual->idpTarget->idp_id)) {
				$this->jsonFalse(__('domain.anda_tidak_bisa_mengomentari_entri_ini_9d9995'), 403);
			}
			return $actual;
		});
	}

	/**
	 * POST /talent_development_actual {client_id, talent_development_target_id, actual_date (Y-m-d), deskripsi, file_actual_base64[]}
	 * Mentee (staff) or mentor (leader) of the talent development; its targets have no allow_* flags.
	 * The old app's `id` works as for /idp_actual.
	 */
	public function talent_development_actual(Request $request)
	{
		$input = $this->validated($request, [
			'client_id' => 'nullable|string|max:100',
			'id' => 'nullable|string|max:50',
			'talent_development_target_id' => 'required|string',
			'actual_date' => 'required|date_format:Y-m-d',
			'deskripsi' => 'present|nullable|string',
			'file_actual_base64' => 'required|array|min:1',
		]);
		$user_nik = (string)$this->getNik($request->bearerToken());

		$target = TrnTalentDevelopmentTargetModel::find($input['talent_development_target_id']);
		$td = $target ? TrnTalentDevelopmentModel::find($target->talent_development_id) : null;
		if (!$td) return $this->jsonFalse(__('domain.target_talent_development_tidak_ditemukan_3c824b'), 404);
		if ($td->canceled_at) return $this->jsonFalse(__('domain.program_talent_development_sudah_dibatalkan_78a824'), 422);
		if (!in_array($user_nik, [(string)$td->nik_staff, (string)$td->nik_leader], true)) {
			return $this->jsonFalse(__('domain.anda_tidak_bisa_mencatat_progres_untuk_target_ini_112aaa'), 403);
		}

		$header = [
			'talent_development_target_id' => $target->id,
			'actual_date' => $input['actual_date'],
			'deskripsi' => (string)($input['deskripsi'] ?? ''),
			'created_by' => $user_nik,
		];

		$actual = $this->once('talent_development_actual', $user_nik, $input['client_id'] ?? null, fn($id) => TrnTalentDevelopmentActualModel::find($id), function () use ($input, $header, $user_nik) {
			$exists = (!empty($input['id']) ? TrnTalentDevelopmentActualModel::find($input['id']) : null) ?? TrnTalentDevelopmentActualModel::where($header)->first();
			if ($exists) return $exists;

			$actual = new TrnTalentDevelopmentActualModel();
			$actual->forceFill($header + [
				'id' => !empty($input['id']) ? $input['id'] : (string)Str::uuid(),
				'created_at' => now(),
				'updated_by' => $user_nik,
				'updated_at' => now(),
			])->save();

			foreach ($input['file_actual_base64'] as $file) {
				$row = new TrnTalentDevelopmentActualFileModel();
				$row->timestamps = false;
				$row->forceFill([
					'talent_development_actual_id' => $actual->id,
					'file_path' => $this->validate_upload_path(is_object($file) ? (array)$file : $file, $header['talent_development_target_id'], 'talent_development_actual'),
				])->save();
			}
			return $actual;
		});

		return $this->jsonTrue(['data' => (new TalentDevelopmentActualController())->entry($actual), 'message' => __('domain.entri_talent_development_tersimpan_5c80a7')]);
	}

	/**
	 * POST /talent_development_actual_review {client_id, talent_development_actual_id, review, people_comment}
	 * PUT /talent_development_actual_review/{id} — only by the review's creator.
	 * Anyone who may see the entry (TalentDevelopmentActualController::can_view_td: mentee or mentor, or its
	 * mentee is a subordinate in the user's branch).
	 */
	public function talent_development_actual_review(Request $request, ?string $id = null)
	{
		return $this->review($request, $id, TrnTalentDevelopmentActualReviewModel::class, 'talent_development_actual_id', function (string $actual_id, string $user_nik) {
			$actual = TrnTalentDevelopmentActualModel::with('tdTargets')->find($actual_id);
			if (!$actual || !$actual->tdTargets) $this->jsonFalse(__('domain.entri_talent_development_tidak_ditemukan_235de8'), 404);
			if (!(new TalentDevelopmentActualController())->can_view_td($user_nik, $actual->tdTargets->talent_development_id)) {
				$this->jsonFalse(__('domain.anda_tidak_bisa_mengomentari_entri_ini_9d9995'), 403);
			}
			return $actual;
		});
	}

	/**
	 * POST /penilaian/{id} {client_id, nilai (1-5), deskripsi?, actual_date?} — rating of one talent development,
	 * only by its leader. The rater (creator_nik / name / position) comes from the token; the old app also
	 * sends them, they are ignored.
	 */
	public function penilaian(Request $request, $id)
	{
		$input = $this->validated($request, [
			'client_id' => 'nullable|string|max:100',
			'nilai' => 'required|integer|between:1,5',
			'deskripsi' => 'nullable|string',
			'actual_date' => 'nullable|date',
		]);
		$user_nik = (string)$this->getNik($request->bearerToken());

		$td = TrnTalentDevelopmentModel::find($id);
		if (!$td) return $this->jsonFalse(__('domain.program_talent_development_tidak_ditemukan_c7f417'), 404);
		if ($td->canceled_at) return $this->jsonFalse(__('domain.program_talent_development_sudah_dibatalkan_78a824'), 422);
		if ((string)$td->nik_leader !== $user_nik) return $this->jsonFalse(__('domain.hanya_mentor_program_yang_bisa_memberi_nilai_06e944'), 403);

		[$name, $position] = $this->person($user_nik);
		$row = [
			'talent_development_id' => $td->id,
			'nilai' => (int)$input['nilai'],
			'deskripsi' => (string)($input['deskripsi'] ?? ''),
			'actual_date' => !empty($input['actual_date']) ? Carbon::parse($input['actual_date'])->toDateString() : Carbon::today()->toDateString(),
			'creator_nik' => $user_nik,
			'creator_name' => $name,
			'creator_position' => $position,
		];

		$penilaian = $this->once('penilaian', $user_nik, $input['client_id'] ?? null, fn($id) => TrnPenilaianModel::find($id), function () use ($row) {
			$exists = TrnPenilaianModel::where($row)->first();
			if ($exists) return $exists;

			$p = new TrnPenilaianModel();
			$p->forceFill($row + ['created_at' => now(), 'updated_at' => now()])->save();
			return $p;
		});

		return $this->jsonTrue(['data' => (new TalentDevelopmentActualController())->penilaian_row($penilaian), 'message' => __('domain.penilaian_tersimpan_d69bcc')]);
	}

	// ---- helpers ----

	/**
	 * Saves a new review ($id null) or changes one ($id). Rules: review is one of REVIEWS, or null / "Empty"
	 * for a comment only, which only the entry's writer may send (everyone else picks a quality); a comment
	 * only needs a text. $findActual answers the entry, or rejects when it is missing or not the user's.
	 */
	private function review(Request $request, ?string $id, string $class, string $actual_key, \Closure $findActual)
	{
		$input = $this->validated($request, [
			'client_id' => 'nullable|string|max:100',
			$actual_key => $id === null ? 'required|string' : 'nullable|string',
			'review' => 'nullable|string',
			'people_comment' => 'nullable|string',
		]);
		$user_nik = (string)$this->getNik($request->bearerToken());

		$existing = null;
		if ($id !== null) {
			$existing = $class::find($id);
			if (!$existing) return $this->jsonFalse(__('domain.komentar_tidak_ditemukan_e31fa5'), 404);
			if ((string)$existing->created_by !== $user_nik) return $this->jsonFalse(__('domain.hanya_pembuat_komentar_yang_bisa_mengubahnya_cae3d0'), 403);
		}
		$actual = $findActual($existing ? (string)$existing->$actual_key : $input[$actual_key], $user_nik);

		$review = $this->review_value($input['review'] ?? null);
		if ($review === null) return $this->jsonFalse(__('domain.kualitas_harus_salah_satu_dari_value_89ec39', ['arg1' => (implode(', ', self::REVIEWS))]), 422);
		$comment = trim((string)($input['people_comment'] ?? ''));
		if ($review === 'Empty' && $comment === '') return $this->jsonFalse(__('domain.isi_komentar_atau_pilih_kualitas_503122'), 422);
		if ($review === 'Empty' && (string)$actual->created_by !== $user_nik) return $this->jsonFalse(__('domain.pilih_kualitas_untuk_entri_ini_c033e5'), 422);

		$values = ['review' => $review, 'people_comment' => $comment === '' ? null : $comment];

		if ($existing) {
			$saved = $this->once($actual_key . '_review', $user_nik, null, fn($id) => null, function () use ($existing, $values, $user_nik) {
				$existing->forceFill($values + ['updated_by' => $user_nik, 'updated_at' => now(), 'last_ip_address' => request()->ip()])->save();
				return $existing;
			});
		} else {
			$row = [$actual_key => (string)$actual->id, 'created_by' => $user_nik] + $values;
			$saved = $this->once($actual_key . '_review', $user_nik, $input['client_id'] ?? null, fn($id) => $class::find($id), function () use ($class, $row) {
				$exists = $class::where($row)->first();
				if ($exists) return $exists;

				$review = new $class();
				$review->forceFill($row + ['created_at' => now(), 'updated_at' => now(), 'last_ip_address' => request()->ip()])->save();
				return $review;
			});
		}

		$saved->load('created_nik');
		return $this->jsonTrue(['data' => $this->actual_review_row($saved), 'message' => __('domain.komentar_tersimpan_c6891f')]);
	}

	/** The stored review text: one of REVIEWS (any letter case), "Empty" for a comment only, null when unknown. */
	private function review_value($value): ?string
	{
		$value = trim((string)$value);
		if ($value === '' || strcasecmp($value, 'Empty') === 0) return 'Empty';
		foreach (self::REVIEWS as $review) {
			if (strcasecmp($value, $review) === 0) return $review;
		}
		return null;
	}

	/** The target allows entries from the user's role: mentee (staff), mentor (leader) or PIC. */
	private function canWriteIdpEntry($idp, $target, string $user_nik): bool
	{
		return ($target->allow_mentee == 1 && $user_nik === (string)$idp->nik_staff)
			|| ($target->allow_mentor == 1 && $user_nik === (string)$idp->nik_leader)
			|| ($target->allow_pic == 1 && $user_nik === (string)$target->nik_pic);
	}

	/**
	 * Runs $save once per client_id: when the phone sends the same request again, the row saved the first
	 * time is answered ($find loads it by id). Remembered in the cache for CLIENT_ID_DAYS; without client_id
	 * (old app) only the content check inside $save prevents duplicates.
	 */
	private function once(string $what, string $user_nik, ?string $client_id, callable $find, callable $save)
	{
		// jsonFalse exits without running finally blocks, so failures are thrown up to here and answered
		// only after the transaction is rolled back and the lock is released.
		try {
			if (!$client_id) return $this->transaction($save);

			$key = "client_id:$what:$user_nik:" . sha1($client_id);
			return Cache::lock("$key:lock", 60)->block(15, function () use ($key, $find, $save) {
				$id = Cache::get($key);
				$row = $id !== null ? $find($id) : null;
				if ($row) return $row;

				$row = $this->transaction($save);
				Cache::put($key, (string)$row->getKey(), now()->addDays(self::CLIENT_ID_DAYS));
				return $row;
			});
		} catch (LockTimeoutException $e) {
			return $this->jsonFalse(__('domain.server_sedang_sibuk_silakan_coba_lagi_96e31b'), 503);
		} catch (\Throwable $th) {
			Log::error("Failed save $what. " . $th->getMessage());
			return $this->jsonFalse(__('domain.gagal_menyimpan_di_server_silakan_coba_lagi_57c838'), 500);
		}
	}

	/** Runs $save in a transaction and returns its row; rolls back and rethrows on failure. */
	private function transaction(callable $save)
	{
		DB::beginTransaction();
		try {
			$row = $save();
			DB::commit();
			return $row;
		} catch (\Throwable $th) {
			DB::rollBack();
			throw $th;
		}
	}

	/** Validates or answers 422 with the first message, in Indonesian. */
	private function validated(Request $request, array $rules): array
	{
		$validator = Validator::make($request->all(), $rules, [
			'required' => __('request_messages.attribute_wajib_diisi_ea4430'),
			'present' => __('request_messages.attribute_wajib_dikirim_530ece'),
			'string' => __('request_messages.attribute_harus_berupa_teks_68f073'),
			'array' => __('request_messages.attribute_harus_berupa_daftar_a53f02'),
			'integer' => __('request_messages.attribute_harus_berupa_angka_cd1d5e'),
			'date' => __('request_messages.attribute_bukan_tanggal_yang_valid_771cac'),
			'date_format' => __('request_messages.format_attribute_harus_format_0b0a11'),
			'min' => __('request_messages.attribute_minimal_min_9503d3'),
			'max' => __('request_messages.attribute_maksimal_max_karakter_1c83e5'),
			'between' => __('request_messages.attribute_harus_antara_min_dan_max_8a403b'),
		], [
			'client_id' => __('attributes.client_id_659042'),
			'id' => __('attributes.id_a56145'),
			'idp_target_id' => __('attributes.target_978354'),
			'talent_development_target_id' => __('attributes.target_978354'),
			'idp_actual_id' => __('attributes.entri_e012d7'),
			'talent_development_actual_id' => __('attributes.entri_e012d7'),
			'actual_date' => __('attributes.tanggal_17115b'),
			'keterangan_actual' => __('attributes.keterangan_f10ab8'),
			'deskripsi' => __('attributes.deskripsi_1f05f0'),
			'file_actual_base64' => __('attributes.foto_494e08'),
			'review' => __('attributes.kualitas_791a37'),
			'people_comment' => __('attributes.komentar_b1076c'),
			'nilai' => __('attributes.nilai_f06e5e'),
		]);
		if ($validator->fails()) $this->jsonFalse($validator->messages()->first(), 422);
		return $validator->validated();
	}

	/** [name, current position] of the user, for ratings. */
	private function person($nik): array
	{
		$hr_mst = resolve('db_prefix') . resolve('db_hr_master');
		$hr_trn = resolve('db_prefix') . resolve('db_hr_transaksi');
		$row = DB::selectOne("SELECT bio.nama, COALESCE(NULLIF(TRIM((
                SELECT d.alias FROM {$hr_trn}trn_struktur_organisasi so
                JOIN {$hr_mst}mst_struktur_organisasi_detail d ON d.id = so.id_so_detail
                WHERE so.nik = bio.nik AND d.id_trn_posisi = tp.id
                AND so.start_date <= CURDATE() AND (so.end_date IS NULL OR so.end_date > CURDATE())
                ORDER BY so.start_date DESC, so.id DESC LIMIT 1
            )), ''), mp.nama) AS jabatan
            FROM {$hr_mst}mst_biodata bio
            LEFT JOIN {$hr_trn}trn_riwayat_posisi rp ON rp.id = (
                SELECT x.id FROM {$hr_trn}trn_riwayat_posisi x
                WHERE x.nik = bio.nik AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir = '0000-00-00' OR x.tanggal_akhir >= NOW())
                ORDER BY x.tanggal_awal DESC, x.id DESC LIMIT 1
            )
            LEFT JOIN {$hr_trn}trn_posisi tp ON tp.id = rp.id_posisi
            LEFT JOIN {$hr_mst}mst_posisi mp ON mp.kode = tp.kode_posisi
            WHERE bio.nik = ? LIMIT 1", [$nik]);
		return [(string)($row->nama ?? ''), (string)($row->jabatan ?? '')];
	}
}
