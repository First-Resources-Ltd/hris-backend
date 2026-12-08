<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Cuti and izin: what is waiting on the employee's superior. The approval inbox (GeneralController::get_trn_approval) and
 * the daily pending-approval reminder both use pendingSuperior(), so the reminder's count is what the inbox shows.
 */
trait HasPendingSuperiorStage
{
	/** A new request, or the request to cancel one that was already approved (cancel_requested_at set, no decision yet). */
	public function scopePendingSuperior(Builder $query): Builder
	{
		return $query->whereNull('rejected_at')->whereNull('canceled_at')
			->where(fn(Builder $stage) => $stage->whereNull('approved_at')->orWhere(fn(Builder $cancel) => $cancel->cancelRequested()));
	}

	/** The employee asked to cancel an approved request and nobody has decided yet. */
	public function scopeCancelRequested(Builder $query): Builder
	{
		return $query->whereNotNull('cancel_requested_at')->whereNull('cancel_approved_at')->whereNull('cancel_rejected_at');
	}
}
