<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\Request;

class TrnCNBDiaryModel extends ParentModel
{
    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_cnb_diary";
    }

    public function biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'nik', 'nik');
    }

    public static function insert_trn_cnb_diary($nik, $model, $before_value, $after_value, $deskripsi)
    {
        if ($nik === '' || $model === '' || $before_value === '' || $after_value === '' || $deskripsi === '') {
            return false;
        }

        $trn_cnb_diary = new TrnCNBDiaryModel();
        $trn_cnb_diary->nik = $nik;
        $trn_cnb_diary->setAttribute('model', $model);
        $trn_cnb_diary->before_value = $before_value;
        $trn_cnb_diary->after_value = $after_value;
        $trn_cnb_diary->deskripsi = $deskripsi;
        $trn_cnb_diary->save();

        return true;
    }
}
