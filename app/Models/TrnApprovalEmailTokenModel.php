<?php

namespace App\Models;

// One row per email button (approve / reject). Only the SHA-256 of the token is stored; the raw token lives in the email.
// Lives in hr_master_2026 (default connection, like notification), NOT in ess_transaction, so a write here is never in the same
// transaction as the trip. See docs/sql/approval_email_token.sql.
class TrnApprovalEmailTokenModel extends ParentModel
{
    const UPDATED_AT = null;

    protected $casts = [
        'revision' => 'integer',
        'expires_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct();
        $this->fill($attributes);
        $this->table = $this->hr_mst.'approval_email_token';
    }

    public static function hash_token(string $token): string
    {
        return hash('sha256', $token);
    }
}
