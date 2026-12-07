<?php

// The old HRIS databases that the apps of the other team read (recruitment portal, ESS): HRIS fills them with its own data
// (the user, 04-12-2026). Off unless HRIS_LEGACY=on. The databases are on the same database server as HRIS.
return [
    'enabled' => env('HRIS_LEGACY', 'off') === 'on',
    // an account that can read HRIS and write the two databases below
    'connection' => env('HRIS_LEGACY_CONNECTION', 'hris_owner'),
    'hr_master' => env('HRIS_LEGACY_HR_MASTER', 'hr_master_2026'),
    'hr_transaksi' => env('HRIS_LEGACY_HR_TRANSAKSI', 'hr_transaksi_2026'),
    // the payslips of ESS (trn_gaji_final), copied from the posted salaries of HRIS, and the cut-off dates and salary components
    'payroll' => env('HRIS_LEGACY_PAYROLL', 'payroll_2026'),
    'talent_recruitment' => env('HRIS_LEGACY_TALENT', 'talent_recruitment'),
];
