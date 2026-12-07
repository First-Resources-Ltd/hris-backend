<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentPeriodModel extends ParentModel
{
    
    
    public function __construct()
    {
        parent::__construct();
		$this->table = 'trn_payment_period';
    }
}
