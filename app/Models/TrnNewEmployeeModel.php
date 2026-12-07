<?php

namespace App\Models;

class TrnNewEmployeeModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn.'trn_new_employee';
    }

    public function trn_new_employee_family(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeFamilyModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_emergency_contact(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeEmergencyContactModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_contact_information(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeContactInformationModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_bank_account(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeBankAccountModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_identity_card(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeIdentityCardModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_formal_education(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeFormalEducationModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_job_experience(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeJobExperienceModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_poh(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeePOHModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_salary(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeSalaryModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_address(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnNewEmployeeAddressModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_bpjs_kesehatan(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnNewEmployeeBPJSKesehatanModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_bpjs_kes_detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(TrnNewEmployeeBPJSKesDetailModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_bpjs_tk(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnNewEmployeeBPJSTKModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_pph_21_status(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnNewEmployeePPH21StatusModel::class, 'id_trn_new_employee', 'id');
    }

    public function trn_new_employee_last_spt_income(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TrnNewEmployeeLastSPTIncomeModel::class, 'id_trn_new_employee', 'id');
    }
}
