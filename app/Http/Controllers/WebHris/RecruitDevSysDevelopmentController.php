<?php

namespace App\Http\Controllers\WebHris;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Development screens of the new web-hris that have no endpoint yet: People Development Review (talent_development.trn_pdr).
 * The PDR is filled by the leader elsewhere, so this screen only reads it.
 */
class RecruitDevSysDevelopmentController extends RecruitDevSysBaseController
{
    /** GET rds/pdr: every PDR with its scores as "kode:nilai; ..." (trn_pdr_detail). */
    public function pdr(Request $request): void
    {
        $this->respond(function (): array {
            $rows = $this->q('dev', 'trn_pdr', 'p')
                ->select('p.id', 'p.year', 'p.nik_staff', 'p.nama_staff', 'p.jabatan_staff', 'p.nik_leader', 'p.nama_leader', 'p.saran', 'p.predikat', 'p.created_at', 'p.created_by', 'p.updated_at')
                ->selectRaw('(select group_concat(concat(d.kode_kompetensi, \':\', d.nilai) order by d.kode_kompetensi separator \'; \') from '
                    . $this->t('dev', 'trn_pdr_detail') . ' d where d.id_trn_pdr = p.id) as hasil')
                ->orderByDesc('p.year')->orderBy('p.nik_staff')->get()->all();

            return ['message' => 'OK', 'data' => $rows];
        });
    }
}
