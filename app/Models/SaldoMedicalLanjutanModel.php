<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaldoMedicalLanjutanModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . 'trn_saldo_medical_lanjutan';
    }

    public function saldo_lama(): BelongsTo
    {
        return $this->belongsTo(SaldoMedicalModel::class, 'id_saldo_lama', 'id');
    }

    public function saldo_baru(): BelongsTo
    {
        return $this->belongsTo(SaldoMedicalModel::class, 'id_saldo_baru', 'id');
    }

    ## Ids of every balance $ids follow from (their predecessors, the predecessors of those, ...), $ids included, one query per level
    public static function leluhur($ids)
    {
        return self::closure($ids, 'id_saldo_baru', 'id_saldo_lama');
    }

    ## Ids of every balance that follows $ids (their successors, the successors of those, ...), $ids not included, one query per level
    ## A balance updated in place (id_saldo_baru = id_saldo_lama) and a closed one without successor (id_saldo_baru = 0) are not successors
    public static function turunan($ids)
    {
        return array_values(array_diff(self::closure($ids, 'id_saldo_lama', 'id_saldo_baru'), array_map('intval', (array)$ids)));
    }

    private static function closure($ids, $dari, $ke)
    {
        $hasil = array_fill_keys(array_map('intval', (array)$ids), true);
        $level = array_keys($hasil);

        while (!empty($level)) {
            $berikut = self::whereIn($dari, $level)->where('id_saldo_baru', '!=', 0)
                ->whereColumn('id_saldo_baru', '!=', 'id_saldo_lama')->pluck($ke)->all();

            $level = [];
            foreach ($berikut as $id) {
                if (!isset($hasil[(int)$id])) {
                    $hasil[(int)$id] = true;
                    $level[] = (int)$id;
                }
            }
        }

        return array_keys($hasil);
    }
}
