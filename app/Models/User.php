<?php

namespace App\Models;

use App\Traits\HasRolesCare;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class User extends Authenticatable
{
    // protected $connection = 'hr_master_2024';

    use HasApiTokens, HasFactory, Notifiable, HasRolesCare;

    protected $hidden = [
        'password',
        'remember_token',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = resolve('db_prefix') . resolve('db_hr_master') . 'users';
    }

    public function biodata(): BelongsTo
    {
        return $this->belongsTo(BiodataModel::class, 'nik', 'nik');
    }
}
