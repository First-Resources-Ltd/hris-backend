<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Model;

class ParentModel extends Model
{

	protected $prefix;
	protected $hr_trn;
	protected $hr_mst;
	protected $talent_acquisition;
	protected $informance;
	protected $psikotes;
	protected $ess_mst;
	protected $ess_trn;
	protected $talent_development;
	protected $bsc;
	protected $talent_recruitment;

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);

		$prefix = resolve('db_prefix');
		$this->talent_acquisition = $prefix . resolve('db_talent_acquisition');
		$this->hr_trn = $prefix . resolve('db_hr_transaksi');
		$this->hr_mst = $prefix . resolve('db_hr_master');
		$this->psikotes = $prefix . resolve('db_psikotes');
		$this->informance = $prefix . resolve('db_informance');
		$this->ess_mst = $prefix . resolve('db_ess_mst');
		$this->ess_trn = $prefix . resolve('db_ess_trn');
		$this->talent_development = $prefix . resolve('db_talent_development');
		$this->bsc = $prefix . resolve('db_bsc');
		$this->talent_recruitment = $prefix . resolve('db_talent_recruitment');
	}

}
