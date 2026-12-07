<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnTunjanganModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_tunjangan";
    }

    ## Search by employee: NIK or name contains the text, several values separated by ;
    ## Values are trimmed and empty ones dropped, so "budi;" does not match every row. No usable value means no filter
    public function scopeSearchKaryawan(Builder $query, mixed $text): Builder
    {
        if (!is_string($text)) {
            return $query;
        }

        $values = array_filter(array_map('trim', explode(";", $text)), fn(string $value): bool => $value !== '');

        if (count($values) === 0) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($values): void {
            foreach ($values as $value) {
                $query->orWhere('nik', 'LIKE', '%' . $value . '%')->orWhereHas('biodata', function (Builder $query) use ($value): void {
                    $query->where('nama', 'LIKE', '%' . $value . '%');
                });
            }
        });
    }

    public function grup_tunjangan():\Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\GrupTunjanganModel', 'id_grup_tunjangan', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function trn_detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnDetailPerusahaanModel', 'id_detail_perusahaan', 'id');
    }

    public function trn_posisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPosisiModel', 'id_trn_posisi', 'id');
    }

    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnTunjanganDetailModel', 'id_trn_tunjangan', 'id');
    }
}
