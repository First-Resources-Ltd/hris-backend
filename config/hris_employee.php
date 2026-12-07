<?php

// Fields of an employee that are changed directly. Company, organization, job, level, type, location, salary, contract and
// resignation only change through a transaction (PCN, SK, termination …), so they are not in this list.
$phone = ['type' => 'text', 'max' => 30, 'pattern' => '/^\+?[0-9][0-9 ().-]{4,28}$/', 'message' => 'Use digits only, with an optional + at the start.'];
$year = ['type' => 'text', 'pattern' => '/^(19|20)\d\d$/', 'message' => 'Use a year of 4 digits.'];
$yesNo = ['type' => 'bool'];
$relation = ['type' => 'sel', 'options_from' => '/family_relation'];
$education = ['type' => 'sel', 'options_from' => '/jenjang_pendidikan'];

return [
    'menu' => '/personal_data_center',
    'salary_menu' => '/current_salary',

    'fields' => [
        'full_name' => ['type' => 'text', 'required' => true],
        'gender' => ['type' => 'sel', 'options' => ['Male', 'Female'], 'required' => true],
        'birth_date' => ['type' => 'date', 'required' => true, 'past' => true],
        'birth_place' => ['type' => 'text'],
        'marital_status_code' => ['type' => 'ref', 'ref' => '/status_pernikahan', 'required' => true],
        'religion_code' => ['type' => 'ref', 'ref' => '/agama', 'required' => true],
        'ethnicity_code' => ['type' => 'ref', 'ref' => '/etnis'],
        'nationality_code' => ['type' => 'ref', 'ref' => '/negara'],
        'blood_type' => ['type' => 'sel', 'options' => ['A', 'B', 'AB', 'O']],
        'is_foreign_worker' => $yesNo + ['required' => true],
        'previous_employee_no' => ['type' => 'text', 'max' => 30],
        'work_email' => ['type' => 'email'],
        'personal_email' => ['type' => 'email'],
        'phone_1' => $phone,
        'phone_2' => $phone,
        'home_phone' => $phone,
        'id_card_address' => ['type' => 'area'],
        'domicile_address' => ['type' => 'area'],
        'postal_code' => ['type' => 'text', 'max' => 10],
        'tax_number' => ['type' => 'text', 'secret' => true, 'pattern' => '/^(?:[ .-]*[0-9]){15,16}[ .-]*$/', 'message' => 'Use 15 or 16 digits.'],
    ],

    // name, type, from, to = the field that is also kept in its own column; number = the protected number;
    // single = only one active row may have this value
    'sections' => [
        'family' => ['name' => 'nama', 'type' => 'rel', 'fields' => [
            'rel' => $relation + ['required' => true],
            'nama' => ['type' => 'text', 'required' => true],
            'jk' => ['type' => 'sel', 'options' => ['Male', 'Female']],
            'tmp' => ['type' => 'text'],
            'tgl' => ['type' => 'date', 'past' => true],
            'hidup' => $yesNo,
            'tgl_wafat' => ['type' => 'date', 'past' => true],
            'kawin' => ['type' => 'sel', 'options' => ['Single', 'Married', 'Widowed']],
            'kerja' => ['type' => 'text'],
            'pek' => ['type' => 'text'],
            'pers' => ['type' => 'text'],
            'pend' => $education,
            'siswa' => $yesNo,
            'telp' => $phone,
            'tanggungan' => $yesNo,
            'kes' => $yesNo,
        ]],
        'education' => ['name' => 'inst', 'type' => 'jenjang', 'single' => ['terakhir', 'Yes'], 'fields' => [
            'tipe' => ['type' => 'sel', 'options' => ['Formal', 'Non Formal'], 'required' => true],
            'jenjang' => $education + ['required' => true],
            'jurusan' => ['type' => 'text'],
            'inst' => ['type' => 'text', 'required' => true],
            'kota' => ['type' => 'text'],
            'mulai_th' => $year,
            'lulus' => $year,
            'ipk' => ['type' => 'text', 'max' => 20],
            'ijazah' => ['type' => 'text'],
            'hasil' => ['type' => 'text', 'max' => 50],
            'gelar_depan' => ['type' => 'text', 'max' => 50],
            'gelar_belakang' => ['type' => 'text', 'max' => 50],
            'terakhir' => $yesNo,
        ]],
        'id_card' => ['type' => 'tipe', 'from' => 'terbit', 'to' => 'exp', 'number' => 'no', 'fields' => [
            'tipe' => ['type' => 'sel', 'options_from' => '/id_card_type', 'required' => true],
            'no' => ['type' => 'text', 'max' => 50, 'secret' => true, 'required' => true],
            'penerbit' => ['type' => 'text'],
            'terbit' => ['type' => 'date', 'past' => true],
            'seumur' => $yesNo,
            'exp' => ['type' => 'date'],
        ]],
        'emergency' => ['name' => 'nama', 'type' => 'rel', 'fields' => [
            'nama' => ['type' => 'text', 'required' => true],
            'rel' => $relation + ['required' => true],
            'telp' => $phone + ['required' => true],
        ]],
        'job_experience' => ['name' => 'pers', 'from' => 'mulai', 'to' => 'akhir', 'fields' => [
            'pers' => ['type' => 'text', 'required' => true],
            'jab' => ['type' => 'text'],
            'mulai' => ['type' => 'date'],
            'akhir' => ['type' => 'date'],
            'alasan' => ['type' => 'text'],
        ]],
    ],

    // a family card is shared by a family; every other card number belongs to one employee
    'shared_card' => '/keluarga|family card|^KK$/i',
];
