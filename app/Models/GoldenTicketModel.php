<?php

namespace App\Models;

class GoldenTicketModel extends ParentModel
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'for_dinas' => 'boolean', 'for_leave' => 'boolean', 'for_medical' => 'boolean'];

    public function __construct(array $attributes = [])
    {
        parent::__construct();
        $this->table = $this->ess_mst.'mst_golden_ticket';
        $this->fill($attributes);
    }
}
