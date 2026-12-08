<?php

namespace App\Recruitment\Models;

use App\Recruitment\Enums\CandidateAction;
use App\Recruitment\Enums\DocumentAdministrationStatus;
use App\Recruitment\Enums\DocumentStatus;
use App\Recruitment\Enums\RecruitmentStep;
use App\Recruitment\Support\CandidateHistory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table trn_document_administration in the talent_recruitment database: the documents a candidate uploads, opened from
 * their Administration Form template (TrnCandidateModel::openDocumentAdministration). It passes by itself once every required
 * document is approved, and fails only when HR says so. alasan_gagal is internal.
 */
class TrnDocumentAdministrationModel extends ParentModel
{
	protected $fillable = ['kode_candidate', 'deadline', 'status', 'alasan_gagal', 'closed_at', 'created_by', 'updated_by'];

	protected $casts = [
		'deadline' => 'datetime:Y-m-d H:i:s',
		'closed_at' => 'datetime:Y-m-d H:i:s',
		'status' => DocumentAdministrationStatus::class,
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_document_administration';
	}

	public function isOpen(): bool
	{
		return $this->status === DocumentAdministrationStatus::Open;
	}

	/** Close the request with a final status (passed, failed or cancelled) and recalculate the candidate's summary. */
	public function close(DocumentAdministrationStatus $status, ?string $nik, array $extra = []): void
	{
		$this->update([...$extra, 'status' => $status, 'closed_at' => now(resolve('app_timezone')), 'updated_by' => $nik]);
		CandidateHistory::log($this->candidate, match ($status) {
			DocumentAdministrationStatus::Passed => CandidateAction::DocumentRequestPassed,
			DocumentAdministrationStatus::Failed => CandidateAction::DocumentRequestFailed,
			default => CandidateAction::DocumentRequestCancelled,
		}, RecruitmentStep::DocumentAdministration, ['reference' => $this->id, 'note' => $extra['alasan_gagal'] ?? null]);
		$this->candidate->recalculateRecruitmentStatus($nik);
	}

	/**
	 * Pass the request when every required document is approved and no optional one waits for review. Call inside the transaction of anything that can approve the
	 * last document; the row lock makes two HR users approving the last two documents at once still pass it.
	 */
	public function passIfComplete(?string $nik): void
	{
		$fresh = static::whereKey($this->id)->lockForUpdate()->first();
		if (!$fresh->isOpen()) return;

		// every required document approved, and no optional upload still waiting for HR
		$items = $this->items()->get();
		$required = $items->where('wajib', true);
		$waiting = $items->contains(fn($item) => $item->status === DocumentStatus::Uploaded);
		if ($required->isNotEmpty() && !$waiting && $required->every(fn($item) => $item->status === DocumentStatus::Approved)) {
			$this->close(DocumentAdministrationStatus::Passed, $nik);
		}
	}

	public function items(): HasMany
	{
		return $this->hasMany(TrnDocumentAdministrationItemModel::class, 'id_document_administration', 'id');
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}
}
