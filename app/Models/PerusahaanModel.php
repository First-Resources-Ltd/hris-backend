<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PerusahaanModel extends ParentModel
{
    
    protected $primaryKey = 'kode';
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_perusahaan";
    }

    public function grup_bisnis(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\GrupBisnisModel', 'kode_grup_bisnis', 'kode');
    }

    public function detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnDetailPerusahaanModel', 'kode_perusahaan', 'kode');
    }

    /** Setting koreksi kehadiran ESS (ess_master.mst_setting_attendance). */
    public function setting_attendance(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne('App\Models\SettingAttendanceModel', 'kode_perusahaan', 'kode');
    }
}
