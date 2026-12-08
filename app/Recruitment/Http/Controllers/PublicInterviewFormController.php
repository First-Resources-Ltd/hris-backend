<?php

namespace App\Recruitment\Http\Controllers;

use App\Recruitment\Enums\InterviewRecommendation;
use App\Recruitment\Models\MstInterviewTemplateModel;
use App\Recruitment\Models\TrnInterviewInterviewerModel;
use App\Recruitment\Models\TrnInterviewModel;
use App\Recruitment\Support\CandidateEmails;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The user interview form behind a link, without login (web-career /interview-form/{token}; the user's call, 2026-10-28). The
 * token finds the user form filler; the page asks their NIK before it shows anything about the candidate. The form is submitted
 * once while the session is scheduled or done and until FORM_LINK_DAYS after the interview starts; then the reviewer approves or
 * rejects it (PublicInterviewReviewController). A rejected form is reopened by HR with a new link: the filler sees the reason,
 * edits and submits again, and it waits for the review again. Plain JSON (the career site has no APP_SALT for these pages).
 */
class PublicInterviewFormController extends BaseController
{
	/** @return array{0: ?TrnInterviewInterviewerModel, 1: ?TrnInterviewModel} */
	private function find(string $token): array
	{
		$filler = TrnInterviewInterviewerModel::findByFormToken($token);
		$interview = $filler ? TrnInterviewModel::with('candidate')->find($filler->kode_interview) : null;

		return $filler && $interview && $filler->pengisi_form ? [$filler, $interview] : [null, null];
	}

	/** Shortest note per criterion (UAT 2026-11-30), for the user and HR forms and the approver's edit. */
	public const NOTE_MIN = 30;

	/**
	 * A submitted report its filler may still change (UAT 2026-11-30): until the approver approves it, while the session takes
	 * forms and the link is in time. Sending it again puts it back to waiting for the approval.
	 */
	private function editable(TrnInterviewInterviewerModel $filler, TrnInterviewModel $interview): bool
	{
		return $filler->form_submitted_at !== null && $filler->review_status !== TrnInterviewInterviewerModel::REVIEW_APPROVED
			&& $interview->acceptsForm() && $interview->formLinkOpen($filler);
	}

	/** open, submitted (see can_edit), expired (past the deadline) or closed (the session was moved or ended). */
	private function state(TrnInterviewInterviewerModel $filler, TrnInterviewModel $interview): string
	{
		if ($filler->form_submitted_at) return 'submitted';
		if (!$interview->acceptsForm()) return 'closed';

		return $interview->formLinkOpen($filler) ? 'open' : 'expired';
	}

	private function plain(array $body, int $code = 200)
	{
		return $this->exit($body, $code, false);
	}

	private function notFound()
	{
		return $this->plain(['success' => false, 'message' => 'Link tidak ditemukan atau sudah tidak berlaku.'], 404);
	}

	/** GET /interview-form/{token} — {state, submitted_at, expires_at}; nothing about the candidate before the NIK. */
	public function show(string $token)
	{
		[$filler, $interview] = $this->find($token);
		if (!$filler) return $this->notFound();

		return $this->plain(['success' => true, 'data' => [
			'state' => $this->state($filler, $interview),
			// a submitted report can be changed again until it is approved
			'can_edit' => $this->editable($filler, $interview),
			'review_status' => $filler->review_status,
			'submitted_at' => $filler->form_submitted_at?->format('Y-m-d H:i:s'),
			'expires_at' => $filler->formLinkExpiresAt($interview)?->format('Y-m-d H:i:s'),
		]]);
	}

	/** The NIK must be the form filler's (422 otherwise). */
	private function checkNik(Request $request, TrnInterviewInterviewerModel $filler)
	{
		$nik = trim((string) $request->input('nik'));
		if ($nik === '' || !hash_equals((string) $filler->nik, $nik)) {
			return $this->plain(['success' => false, 'message' => 'NIK tidak sesuai dengan penerima link ini.', 'data' => ['nik' => ['NIK tidak sesuai dengan penerima link ini.']]], 422);
		}

		return null;
	}

	/**
	 * POST /interview-form/{token}/open {nik} — the form: candidate, position, schedule, interviewer, scale, guide, rules and the
	 * criteria (score row id, header, subheader, deskripsi). Weights are not sent.
	 */
	public function open(Request $request, string $token)
	{
		[$filler, $interview] = $this->find($token);
		if (!$filler) return $this->notFound();
		if ($response = $this->checkNik($request, $filler)) return $response;

		$candidate = $interview->candidate;
		$rules = $filler->aturan ?? [];
		$name = DB::table(resolve('db_prefix') . resolve('db_hr_master') . 'mst_biodata')->where('nik', $filler->nik)->value('nama');

		return $this->plain(['success' => true, 'data' => [
			'state' => $this->state($filler, $interview),
			'submitted_at' => $filler->form_submitted_at?->format('Y-m-d H:i:s'),
			'expires_at' => $filler->formLinkExpiresAt($interview)?->format('Y-m-d H:i:s'),
			'kandidat' => $candidate?->fullName(),
			'posisi' => $candidate ? CandidateEmails::position($candidate) : null,
			'waktu_mulai' => $interview->waktu_mulai?->format('Y-m-d H:i:s'),
			'waktu_selesai' => $interview->waktu_selesai?->format('Y-m-d H:i:s'),
			'lokasi' => $interview->lokasi,
			'link' => $interview->link,
			'interviewer' => ['nik' => $filler->nik, 'nama' => $name],
			'skor_min' => $filler->skor_min,
			'skor_max' => $filler->skor_max,
			'panduan_skor' => $rules['panduan_skor'] ?? [],
			'batas_lanjut' => $rules['batas_lanjut'] ?? null,
			'batas_pertimbangkan' => $rules['batas_pertimbangkan'] ?? null,
			'min_karakter_catatan' => (int) ($rules['min_karakter_catatan'] ?? 0),
			// the shortest evaluation note per criterion (UAT 2026-11-30)
			'min_catatan_kriteria' => self::NOTE_MIN,
			'kriteria' => $interview->scores()->with('kriteria')->where('nik', $filler->nik)->orderBy('id')->get()
				->map(fn($score) => [
					'id' => $score->id,
					'header' => $score->kriteria?->header,
					'subheader' => $score->kriteria?->subheader,
					'deskripsi' => $score->kriteria?->deskripsi,
					'skor' => $score->skor,
					'catatan' => $score->catatan,
				])->values(),
			'rekomendasi' => $filler->rekomendasi?->value,
			'catatan_rekomendasi' => $filler->catatan_rekomendasi,
			// why the reviewer rejected it, shown while the filler edits it again
			'review_alasan' => $filler->review_status === TrnInterviewInterviewerModel::REVIEW_REJECTED ? $filler->review_alasan : null,
		]]);
	}

	/**
	 * POST /interview-form/{token}/submit {nik, scores: [{id, skor, catatan?}], rekomendasi, catatan_rekomendasi?} — final.
	 * Every criterion needs a score in the scale; a recommendation that differs from the rules' one for the weighted average
	 * needs a note of at least min_karakter_catatan characters (422). 409 when already submitted, expired or closed.
	 */
	public function submit(Request $request, string $token)
	{
		[$filler, $interview] = $this->find($token);
		if (!$filler) return $this->notFound();
		if ($response = $this->checkNik($request, $filler)) return $response;

		$state = $this->state($filler, $interview);
		if ($state !== 'open' && !($state === 'submitted' && $this->editable($filler, $interview))) {
			return $this->plain(['success' => false, 'message' => match ($state) {
				'submitted' => 'Form ini sudah disetujui penyetuju dan tidak bisa diubah lagi.',
				'expired' => 'Link form ini sudah melewati batas waktu.',
				default => 'Interview ini sudah tidak menerima penilaian.',
			}], 409);
		}

		$rows = $interview->scores()->where('nik', $filler->nik)->get()->keyBy('id');
		[$data, $error] = self::validateReport($request->all(), $filler, $rows);
		if ($error) return $this->plain(['success' => false, 'message' => $error[0], 'data' => $error[1]], 422);
		$note = trim((string) ($data['catatan_rekomendasi'] ?? ''));

		$submittedAt = now(resolve('app_timezone'));
		DB::transaction(function () use ($request, $interview, $filler, $rows, $data, $note, $submittedAt) {
			self::saveReport($filler, $rows, $data, $filler->nik);
			$filler->update([
				'form_submitted_at' => $submittedAt,
				'form_submit_ip' => $request->ip(),
				'form_submit_ua' => mb_substr((string) $request->userAgent(), 0, 255),
				// (again) waiting for the reviewer
				'review_status' => null,
				'review_alasan' => null,
				'reviewed_at' => null,
				'reviewed_by' => null,
				'updated_by' => $filler->nik,
			]);
			$interview->confirmCandidateIfUserApproved($filler->nik);
		});

		return $this->plain(['success' => true, 'message' => 'Form penilaian berhasil dikirim dan menunggu persetujuan. Terima kasih.', 'data' => [
			'state' => 'submitted',
			// not refresh(): the composite key makes it read another row
			'submitted_at' => $submittedAt->format('Y-m-d H:i:s'),
		]]);
	}

	/**
	 * Checks a user interview report (the filler's submit and the approver's edit): every criterion scored in the scale, a note of
	 * at least NOTE_MIN characters per criterion (UAT 2026-11-30), a recommendation, and a note of min_karakter_catatan characters
	 * when the recommendation differs from the rules' one for the weighted average. Returns [data, null] or [null, [message, errors]].
	 */
	public static function validateReport(array $input, TrnInterviewInterviewerModel $filler, \Illuminate\Support\Collection $rows): array
	{
		$min = self::NOTE_MIN;
		$validator = validator($input, [
			'scores' => ['required', 'array', 'size:' . $rows->count()],
			'scores.*.id' => ['required', 'integer', 'distinct', Rule::in($rows->keys()->all())],
			'scores.*.skor' => ['required', 'integer', 'between:' . $filler->skor_min . ',' . $filler->skor_max],
			'scores.*.catatan' => ['required', 'string', "min:$min", 'max:5000'],
			'rekomendasi' => ['required', Rule::enum(InterviewRecommendation::class)],
			'catatan_rekomendasi' => ['nullable', 'string', 'max:5000'],
		], [
			'scores.required' => 'Semua kriteria wajib diberi skor.',
			'scores.size' => 'Semua kriteria wajib diberi skor.',
			'scores.*.skor.required' => 'Semua kriteria wajib diberi skor.',
			'scores.*.skor.between' => "Skor harus antara {$filler->skor_min} dan {$filler->skor_max}.",
			'scores.*.catatan.required' => "Catatan evaluasi setiap kriteria wajib diisi, minimal $min karakter.",
			'scores.*.catatan.min' => "Catatan evaluasi setiap kriteria minimal $min karakter.",
			'rekomendasi.required' => 'Pilih rekomendasi.',
		]);
		// a note of spaces only does not count
		$validator->after(function ($validator) use ($input, $min) {
			foreach ((array) ($input['scores'] ?? []) as $i => $score) {
				if (is_array($score) && is_string($score['catatan'] ?? null) && mb_strlen(trim($score['catatan'])) < $min
					&& !$validator->errors()->has("scores.$i.catatan")) {
					$validator->errors()->add("scores.$i.catatan", "Catatan evaluasi setiap kriteria minimal $min karakter.");
				}
			}
		});
		if ($validator->fails()) return [null, [$validator->errors()->first(), $validator->errors()->toArray()]];
		$data = $validator->validated();

		// the rules' recommendation for the weighted average of what was sent (a score without a weight counts 1)
		$weight = 0.0; $sum = 0.0;
		foreach ($data['scores'] as $score) {
			$bobot = (float) ($rows[$score['id']]->bobot ?? 1);
			$weight += $bobot;
			$sum += $bobot * $score['skor'];
		}
		$rules = $filler->aturan ?? [];
		$rule = MstInterviewTemplateModel::recommendationFor($weight > 0 ? $sum / $weight : null, $rules);
		$note = trim((string) ($data['catatan_rekomendasi'] ?? ''));
		$minNote = max(1, (int) ($rules['min_karakter_catatan'] ?? 0));
		if ($rule && $rule->value !== $data['rekomendasi'] && mb_strlen($note) < $minNote) {
			$error = "Rekomendasi berbeda dari saran skor: jelaskan alasannya di catatan, minimal $minNote karakter.";
			return [null, [$error, ['catatan_rekomendasi' => [$error]]]];
		}

		return [$data, null];
	}

	/** Writes a checked report (validateReport) to the score rows and the filler's recommendation, by $nik. */
	public static function saveReport(TrnInterviewInterviewerModel $filler, \Illuminate\Support\Collection $rows, array $data, string $nik): void
	{
		foreach ($data['scores'] as $score) {
			$rows[$score['id']]->update(['skor' => $score['skor'], 'catatan' => trim($score['catatan']), 'updated_by' => $nik]);
		}
		$note = trim((string) ($data['catatan_rekomendasi'] ?? ''));
		$filler->update(['rekomendasi' => $data['rekomendasi'], 'catatan_rekomendasi' => $note === '' ? null : $note, 'updated_by' => $nik]);
	}

}
