<?php

// Keep in sync with api-employee-self-service/app/Models/DinasOmAssignmentModel.php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

// The same live organization seat predicate in both APIs; avoids depending on application-specific SO model names.
class DinasOmAssignmentModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_struktur_organisasi';
    }

    public function scopeOfficeManagement(Builder $query, string $nik, string $today): Builder
    {
        return $this->scopeActiveOfficeManagement($query, $today)->where($this->getTable().'.nik', $nik);
    }

    public function scopeActiveOfficeManagement(Builder $query, string $today): Builder
    {
        $table = $this->getTable();

        return $query->join($this->hr_mst.'mst_struktur_organisasi_detail as dinas_so', 'dinas_so.id', '=', $table.'.id_so_detail')
            ->join($this->hr_trn.'trn_posisi as dinas_position', 'dinas_position.id', '=', 'dinas_so.id_trn_posisi')
            ->join($this->hr_mst.'mst_posisi as dinas_title', 'dinas_title.kode', '=', 'dinas_position.kode_posisi')
            ->where($table.'.start_date', '<=', $today)
            ->where(fn ($q) => $q->whereNull($table.'.end_date')->orWhere($table.'.end_date', '>=', $today))
            ->where('dinas_title.nama', 'like', 'OM %')->where('dinas_title.aktif', 1);
    }
}
