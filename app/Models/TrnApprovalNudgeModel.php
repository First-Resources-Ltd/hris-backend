<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// One row per "Remind my superior" press: the unique key (request_type, request_id, nudge_date) is the one-per-day limit.
// Lives in ess_transaction next to trn_cuti / trn_izin / trn_medical. See docs/sql/2026-11-13-approval-nudge.sql.
class TrnApprovalNudgeModel extends Model
{
    const UPDATED_AT = null;

    protected $connection = 'ess_transaction';
    protected $table = 'trn_approval_nudge';
    protected $guarded = [];

    protected $casts = [
        'sent_push' => 'boolean',
        'sent_email' => 'boolean',
    ];
}
