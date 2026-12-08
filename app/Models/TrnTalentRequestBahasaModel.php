<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Table trn_talent_request_bahasa in the talent_recruitment database: a language the PTK asks for, with the written and
 * spoken level (TrnTalentRequestModel::LANGUAGES / LANGUAGE_LEVELS). One row per language per PTK.
 */
class TrnTalentRequestBahasaModel extends ParentModel
{
    protected $fillable = [
        'kode_talent_request', 'bahasa', 'level_tertulis', 'level_lisan', 'created_by', 'updated_by',
    ];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->table = $this->talent_recruitment . "trn_talent_request_bahasa";
    }

    public function talent_request(): BelongsTo
    {
        return $this->belongsTo(TrnTalentRequestModel::class, 'kode_talent_request', 'kode');
    }
}
