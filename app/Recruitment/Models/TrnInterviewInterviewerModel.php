<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\InterviewerRole;
use App\Recruitment\Enums\InterviewRecommendation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Table trn_interview_interviewer in the talent_recruitment database.
 * The primary key is (kode_interview, nik); Eloquent has no composite keys, so saving is scoped by both columns.
 */
class TrnInterviewInterviewerModel extends ParentModel
{
	protected $primaryKey = null;
	public $incrementing = false;

	/** The written part of the report: conclusion, extra information, remarks, additional notes. */
	public const REPORT_FIELDS = ['kesimpulan_penilaian', 'informasi_tambahan', 'remarks', 'catatan_tambahan'];

	protected $fillable = [
		'kode_interview', 'nik', 'peran', 'pengisi_form', 'penyetuju', 'skor_min', 'skor_max', 'aturan', 'rekomendasi', 'catatan_rekomendasi', ...self::REPORT_FIELDS,
		'form_token_hash', 'form_token', 'form_submitted_at', 'form_submit_ip', 'form_submit_ua',
		'review_token_hash', 'review_token', 'review_status', 'review_alasan', 'reviewed_at', 'reviewed_by',
		'created_by', 'updated_by',
	];

	/** The token columns never leave the API; HR gets the link itself (form_link) and its expiry. */
	protected $hidden = ['form_token_hash', 'form_token', 'form_submit_ip', 'form_submit_ua', 'review_token_hash', 'review_token'];

	/** review_status of the user form (on the form filler's row); null = waiting for the reviewer. */
	public const REVIEW_APPROVED = 'approved';
	public const REVIEW_REJECTED = 'rejected';

	/** The user form link works until this many days after the interview starts. */
	public const FORM_LINK_DAYS = 7;

	protected $casts = [
		'peran' => InterviewerRole::class,
		// fills the interview form of their side (the recruiter for HR, one chosen user); the others are only invited
		'pengisi_form' => 'boolean',
		// approves or rejects the user form (one invited user, not the form filler; the user's call, 2026-11-02)
		'penyetuju' => 'boolean',
		'rekomendasi' => InterviewRecommendation::class,
		'skor_min' => 'integer',
		'skor_max' => 'integer',
		'aturan' => 'array',
		'form_submitted_at' => 'datetime:Y-m-d H:i:s',
		'reviewed_at' => 'datetime:Y-m-d H:i:s',
	];

	/** The weighted average and the recommendation the rules give for it, for the screens. */
	protected $appends = ['rata_rata', 'rekomendasi_aturan', 'form_link_expires_at', 'form_link', 'review_link'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_interview_interviewer';
	}

	/** sha256 of a form token: the value stored and looked up. */
	public static function hashFormToken(string $token): string
	{
		return hash('sha256', $token);
	}

	/** The interviewer behind a user form link, or null. */
	public static function findByFormToken(string $token): ?self
	{
		return strlen($token) < 32 ? null : self::where('form_token_hash', self::hashFormToken($token))->first();
	}

	/**
	 * A new user form link for this form filler (the old one stops working). Returns the token; only its hash and an encrypted
	 * copy (for the email) are stored.
	 */
	public function issueFormToken(?string $nik): string
	{
		$token = Str::random(48);
		$this->update([
			'form_token_hash' => self::hashFormToken($token),
			'form_token' => Crypt::encryptString($token),
			'updated_by' => $nik,
		]);

		return $token;
	}

	/** The current link token (decrypted), or null. */
	public function formToken(): ?string
	{
		try {
			return $this->form_token ? Crypt::decryptString($this->form_token) : null;
		} catch (\Throwable) {
			return null;
		}
	}

	/** The user form link in the email (config recruitment.interview_form_url + token), or null without a token or URL. */
	public function formLink(): ?string
	{
		$base = rtrim((string) config('recruitment.interview_form_url'), '/');
		$token = $this->formToken();

		return $base !== '' && $token ? "$base/$token" : null;
	}

	/** The reviewer behind a review link, or null. */
	public static function findByReviewToken(string $token): ?self
	{
		return strlen($token) < 32 ? null : self::where('review_token_hash', self::hashFormToken($token))->first();
	}

	/** A new review link for this reviewer (the old one stops working); only its hash and an encrypted copy are stored. */
	public function issueReviewToken(?string $nik): string
	{
		$token = Str::random(48);
		$this->update([
			'review_token_hash' => self::hashFormToken($token),
			'review_token' => Crypt::encryptString($token),
			'updated_by' => $nik,
		]);

		return $token;
	}

	/** The review link (config recruitment.interview_review_url + token), or null without a token or URL. */
	public function reviewLink(): ?string
	{
		$base = rtrim((string) config('recruitment.interview_review_url'), '/');
		try {
			$token = $this->review_token ? Crypt::decryptString($this->review_token) : null;
		} catch (\Throwable) {
			$token = null;
		}

		return $base !== '' && $token ? "$base/$token" : null;
	}

	/** The review link of the user form's reviewer, for HR to copy and send; null for anyone else. */
	public function getReviewLinkAttribute(): ?string
	{
		if ($this->peran !== InterviewerRole::User || !$this->penyetuju) return null;

		return $this->reviewLink();
	}

	/** Until when the link works: the interview's start + FORM_LINK_DAYS, end of that day. */
	public function formLinkExpiresAt(?TrnInterviewModel $interview = null): ?Carbon
	{
		$start = ($interview ?? $this->interview)?->waktu_mulai;

		return $start ? Carbon::parse($start)->addDays(self::FORM_LINK_DAYS)->endOfDay() : null;
	}

	/** Update and delete only this interviewer of this interview (composite key). */
	protected function setKeysForSaveQuery($query): Builder
	{
		return $query
			->where('kode_interview', $this->getOriginal('kode_interview') ?? $this->kode_interview)
			->where('nik', $this->getOriginal('nik') ?? $this->nik);
	}

	/**
	 * The interviewer's average: their filled scores weighted by bobot (a score without a weight counts 1, so with no weights
	 * at all it is the plain average). Null before any score.
	 */
	public function average(): ?float
	{
		$scores = TrnInterviewScoreModel::where('kode_interview', $this->kode_interview)->where('nik', $this->nik)->whereNotNull('skor')
			->get(['skor', 'bobot']);
		$weight = $scores->sum(fn($score) => $score->bobot ?? 1);
		if ($scores->isEmpty() || $weight <= 0) return null;

		return round($scores->sum(fn($score) => $score->skor * ($score->bobot ?? 1)) / $weight, 2);
	}

	/** The recommendation the interviewer's rules give for their average, or null. */
	public function ruleRecommendation(): ?InterviewRecommendation
	{
		return MstInterviewTemplateModel::recommendationFor($this->average(), $this->aturan ?? []);
	}

	public function getRataRataAttribute(): ?float
	{
		return $this->average();
	}

	/** Until when the user form link works, for the user form filler who has one; null otherwise. */
	public function getFormLinkExpiresAtAttribute(): ?string
	{
		if (!$this->form_token_hash || $this->peran !== InterviewerRole::User) return null;

		return $this->formLinkExpiresAt()?->format('Y-m-d H:i:s');
	}

	/**
	 * The user form link, for HR to copy and send (HRIS only reads interviewers behind the HR login); null once submitted or
	 * for anyone but the user form filler.
	 */
	public function getFormLinkAttribute(): ?string
	{
		if ($this->form_submitted_at || $this->peran !== InterviewerRole::User || !$this->pengisi_form) return null;

		return $this->formLink();
	}

	public function getRekomendasiAturanAttribute(): ?string
	{
		return $this->ruleRecommendation()?->value;
	}

	public function interview(): BelongsTo
	{
		return $this->belongsTo(TrnInterviewModel::class, 'kode_interview', 'id');
	}

	public function biodata(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'nik', 'nik');
	}
}
