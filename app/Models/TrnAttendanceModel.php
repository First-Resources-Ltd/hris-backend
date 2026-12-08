<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnAttendanceModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
		$this->table = $this->ess_trn.'trn_attendance';
    }

    /**
     * Waiting on the superior: not yet decided by the superior (HR comes after, so the HR stage is not here), or approved and the
     * employee asked to cancel it with no decision yet.
     */
    public function scopePendingSuperior(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNull('rejected_superior_at')->whereNull('rejected_hrd_at')->whereNull('canceled_at')
            ->where(fn(\Illuminate\Database\Eloquent\Builder $stage) => $stage->whereNull('approved_superior_at')->orWhere(fn(\Illuminate\Database\Eloquent\Builder $cancel) => $cancel->cancelRequested()));
    }

    /** The employee asked to cancel an approved attendance and nobody has decided yet. */
    public function scopeCancelRequested(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->whereNotNull('cancel_requested_at')->whereNull('cancel_approved_at')->whereNull('cancel_rejected_at');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }
}
