<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ParentModel extends Model
{

    protected $prefix;
    protected $hr_trn;
    protected $hr_mst;
    protected $ess_mst;
    protected $payroll;
    protected $ess_trn;
    protected $talent_development;
    protected $talent_recruitment;

    // protected $informance;
    public function __construct()
    {
        parent::__construct();

        $prefix = resolve('db_prefix');
        $this->hr_trn = $prefix . resolve('db_hr_transaksi');
        $this->hr_mst = $prefix . resolve('db_hr_master');
        $this->ess_mst = $prefix . resolve('db_ess_master');
        $this->payroll = $prefix . resolve('db_payroll');
        $this->ess_trn = $prefix . resolve('db_ess_transaction');
        $this->talent_development = $prefix . resolve('db_talent_development');
        $this->talent_recruitment = $prefix . resolve('db_talent_recruitment');
        // $this->informance = $prefix.'informance.';
    }

    // Access database (roles of the users), owned by the users API. It has no env name here, so it is the DB_PREFIX plus hr_access
    protected function prefix_access(): string
    {
        return resolve('db_prefix').'hr_access.';
    }

}
