<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SODetailModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst.'mst_struktur_organisasi_detail';
    }

    /**
     * allow_request_ptk untuk node dari payload change request: nilai yang dikirim, atau default 1 untuk
     * kode_group_tingkat_jabatan E ke atas dan 0 di bawahnya. Dipakai ESS untuk tombol request PTK.
     */
    public static function allowRequestPtk($payload): int
    {
        if (isset($payload->allow_request_ptk)) return (int) (bool) $payload->allow_request_ptk;
        return strcmp(strtoupper((string) ($payload->kode_group_tingkat_jabatan ?? '')), 'E') >= 0 ? 1 : 0;
    }

    public function so(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\SOModel', 'id_so', 'id');
    }

    public function trn_posisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPosisiModel', 'id_trn_posisi', 'id');
    }

    public function child(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\SODetailModel', 'id_so_detail', 'id');
    }
    
    public function parent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\SODetailModel', 'id_so_detail', 'id');
    }

    public function jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPosisiModel', 'id_trn_posisi', 'id');
    }

    public function trn(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnSOModel', 'id_so_detail', 'id');
    }

    public function coordinated(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnCoordinatedModel', 'id_so_detail_parent', 'id');
    }
}

