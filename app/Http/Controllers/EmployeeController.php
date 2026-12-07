<?php

namespace App\Http\Controllers;

use App\Exceptions\PenomoranException;
use App\Models\AgamaModel;
use App\Models\BankModel;
use App\Models\BiodataModel;
use App\Models\AccessRoleModel;
use App\Models\ShiftModel;
use App\Models\TrnShiftModel;
use App\Models\TrnUserRoleModel;
use App\Models\User;
use App\Models\BPJSKesehatanDetailModel;
use App\Models\BPJSKesehatanModel;
use App\Models\BPJSTKDetailModel;
use App\Models\BPJSTKFormulaModel;
use App\Models\BPJSTKModel;
use App\Models\DepartmentModel;
use App\Models\InstitusiPendidikanModel;
use App\Models\JurusanPendidikanModel;
use App\Models\KomponenGajiModel;
use App\Models\KotaBpjsMapModel;
use App\Models\KotaModel;
use App\Models\KPPModel;
use App\Models\KriteriaGajiModel;
use App\Models\LastSPTModel;
use App\Models\LokasiModel;
use App\Models\NegaraBpjsMapModel;
use App\Models\NegaraModel;
use App\Models\NPPBPJSKesDetailModel;
use App\Models\NPPBPJSKesModel;
use App\Models\NPPBPJSTKDetailModel;
use App\Models\NPPBPJSTKModel;
use App\Models\PelanggaranModel;
use App\Models\PerusahaanModel;
use App\Models\PosisiModel;
use App\Models\PPHTemplateDetailKriteriaModel;
use App\Models\PPHTemplateModel;
use App\Models\ProvinsiModel;
use App\Models\SaldoMedicalLanjutanModel;
use App\Models\SaldoMedicalModel;
use App\Models\SaldoMedicalUsageModel;
use App\Models\SODetailModel;
use App\Models\StatusPernikahanModel;
use App\Models\TemplateGajiDetailModel;
use App\Models\TemplateGajiModel;
use App\Models\TemplateMedicalModel;
use App\Models\TerminasiBpjsMapModel;
use App\Models\TerminasiModel;
use App\Models\TingkatJabatanModel;
use App\Models\TingkatPeringatanDetailModel;
use App\Models\TingkatPeringatanGrupBisnisModel;
use App\Models\TingkatPeringatanModel;
use App\Models\TipeAkunBankModel;
use App\Models\TipeKaryawanModel;
use App\Models\TipePinjamanModel;
use App\Models\TipePTKPModel;
use App\Models\TrnBankKaryawanModel;
use App\Models\TrnBankPerusahaanModel;
use App\Models\TrnBPJSKesDetailModel;
use App\Models\TrnBPJSKesModel;
use App\Models\TrnBPJSTKModel;
use App\Models\TrnCNBDiaryModel;
use App\Models\TrnBatasPlafonCutiModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiModel;
use App\Models\TrnCutoffDateModel;
use App\Models\TrnDepartmentModel;
use App\Models\TrnDetailPerusahaanModel;
use App\Models\TrnEmergencyContactModel;
use App\Models\TrnGajiFinalModel;
use App\Models\TrnJadwalGajiModel;
use App\Models\TrnKartuTandaPengenalModel;
use App\Models\TrnKeluargaModel;
use App\Models\TrnKomponenGajiModel;
use App\Models\TrnKPPModel;
use App\Models\TrnMedicalModel;
use App\Models\TrnNewEmployeeAddressModel;
use App\Models\TrnNewEmployeeBankAccountModel;
use App\Models\TrnNewEmployeeBPJSKesDetailModel;
use App\Models\TrnNewEmployeeBPJSKesehatanModel;
use App\Models\TrnNewEmployeeBPJSTKModel;
use App\Models\TrnNewEmployeeContactInformationModel;
use App\Models\TrnNewEmployeeEmergencyContactModel;
use App\Models\TrnNewEmployeeFamilyModel;
use App\Models\TrnNewEmployeeFormalEducationModel;
use App\Models\TrnNewEmployeeIdentityCardModel;
use App\Models\TrnNewEmployeeJobExperienceModel;
use App\Models\TrnNewEmployeeLastSPTIncomeModel;
use App\Models\TrnNewEmployeeModel;
use App\Models\TrnNewEmployeePOHModel;
use App\Models\TrnNewEmployeePPH21StatusModel;
use App\Models\TrnNewEmployeeSalaryModel;
use App\Models\TrnNPPBPJSKesModel;
use App\Models\TrnNPPBPJSTKModel;
use App\Models\TrnPCNDetailModel;
use App\Models\TrnPCNModel;
use App\Models\TrnPelanggaranModel;
use App\Models\TrnPendidikanModel;
use App\Models\TrnPengalamanKerjaModel;
use App\Models\TrnPinjamanDetailModel;
use App\Models\TrnPinjamanModel;
use App\Models\TrnPlafonCutiModel;
use App\Models\TrnPOHModel;
use App\Models\TrnPosisiModel;
use App\Models\TrnPPHStatusModel;
use App\Models\TrnPPHTemplateModel;
use App\Models\TrnPTKPModel;
use App\Models\TrnRiwayatDetailPerusahaanModel;
use App\Models\TrnRiwayatPosisiModel;
use App\Models\TrnRiwayatTingkatJabatanModel;
use App\Models\TrnRiwayatTipeKaryawanModel;
use App\Models\TrnSOModel;
use App\Models\TrnTabunganKaryawanModel;
use App\Models\TrnTemplateGajiModel;
use App\Models\TrnTerminasiModel;
use App\Models\TrnUpdateGajiDetailModel;
use App\Models\TrnUpdateGajiModel;
use App\Models\UMRModel;
use App\Support\BpjsTkBaruExport;
use App\Support\BpjsTkLanjutanExport;
use App\Support\BpjsTkNaExport;
use Carbon\Carbon;
use DateTime;
use Error;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use SebastianBergmann\Template\Template;
use RuntimeException;
use Throwable;

class EmployeeController extends BaseController
{
    ## New employee identity card without an expiry date (e.g. KTP seumur hidup) is saved with this date
    private const KADALUARSA_KARTU_DEFAULT = "2999-12-31";

    ## yes/no and enum-like columns of new employee sections, compared in lowercase
    private const KOMPONEN_GAJI_POKOK = 'I01';

    //# Role every new employee gets in the access database when the draft is approved, looked up by name (hr_access.mst_role)
    private const ROLE_ESS_BARU = 'ESS Super Admin';

    //# Code fields of a new employee draft (profile and sections) => master table that holds the name.
    //# get_new_employee and get_new_employee_by_id add a nama_* next to each of them, same as personal_data_center (kode_x + nama_x).
    //# The nama_* key is the field without its kode_ / id_ prefix: kode_agama => nama_agama, id_pph_template => nama_template_pph.
    //# Not listed: kode_bpjs of bpjs_tk, mst_bpjs_tk has no name, its code is the name
    private const NEW_EMPLOYEE_NAMA_FIELDS = [
        'profile' => [
            'kode_status_pernikahan' => 'mst_status_pernikahan',
            'kode_kota' => 'mst_kota',
            'kode_agama' => 'mst_agama',
            'kode_negara' => 'mst_negara',
            'kode_etnis' => 'mst_etnis',
            'kode_perusahaan' => 'mst_perusahaan',
            'kode_lokasi_payroll' => 'mst_lokasi',
            'kode_lokasi_fisik' => 'mst_lokasi',
            'kode_department' => 'mst_department',
            'kode_posisi' => 'mst_posisi',
            'kode_tingkat_jabatan' => 'mst_tingkat_jabatan',
            'kode_tipe_karyawan' => 'mst_tipe_karyawan',
        ],
        'family' => ['kode_status_pernikahan' => 'mst_status_pernikahan'],
        'formal_education' => ['kode_institusi' => 'mst_institusi_pendidikan', 'kode_jurusan_pendidikan' => 'mst_jurusan_pendidikan'],
        'poh' => ['kode_provinsi' => 'mst_provinsi'],
        'bank_account' => ['kode_bank' => 'mst_bank', 'tipe_akun' => 'mst_tipe_akun_bank'],
        'pph_status' => ['kode_kpp' => 'mst_kpp', 'id_pph_template' => 'mst_template_pph', 'kode_ptkp' => 'mst_tipe_ptkp'],
        'salary' => ['kode_template_gaji' => 'mst_template_gaji', 'kode_komponen_gaji' => 'mst_komponen_gaji'],
        'bpjs_tk' => ['kode_npp' => 'mst_npp_bpjs_tk'],
        'bpjs_kes' => ['kode_npp' => 'mst_npp_bpjs_kes', 'kode_bpjs' => 'mst_bpjs_kes'],
    ];

    //# Salary component types a new employee may be given an upah for, the same types /template_gaji_komponen returns
    private const NEW_EMPLOYEE_KOMPONEN_GAJI_TYPES = ['Individual', 'Editable', 'Tunjangan Prestasi'];

    //# Additional family of one BPJS Kesehatan membership at new employee (the Excel has the same number of columns)
    private const MAX_BPJS_KES_ADDITIONAL_FAMILY = 5;

    private const NEW_EMPLOYEE_LOWERCASE_FIELDS = [
        'contact_information' => ['tipe', 'primary'],
        'address' => ['domisili'],
        'family' => ['masih_hidup'],
        'formal_education' => ['edukasi_terakhir'],
        'pph_status' => ['ktp_as_npwp', 'link_to_payroll'],
        'salary' => ['prorate'],
    ];

    //# Empty cell ('' or only spaces) = null, yes/no and enum-like columns of the section in lowercase
    private function normalize_import_row(array $row, ?string $section = null): array
    {
        foreach ($row as $field => $value) {
            if (is_string($value) && trim($value) === '') {
                $row[$field] = null;
            }
        }

        foreach (self::NEW_EMPLOYEE_LOWERCASE_FIELDS[$section] ?? [] as $field) {
            if (isset($row[$field]) && is_string($row[$field])) {
                $row[$field] = strtolower(trim($row[$field]));
            }
        }

        return $row;
    }

    //# Active KPP mapped to the company, payroll location and job level
    private function find_kpp_by_mapping($kode_perusahaan, $kode_lokasi, $kode_tingkat_jabatan)
    {
        return KPPModel::with('detail')->where('aktif', 1)->whereHas('detail', function ($query) use ($kode_perusahaan, $kode_lokasi, $kode_tingkat_jabatan) {
            $query->where('aktif', 1)->where('kode_perusahaan', $kode_perusahaan)->where('kode_lokasi', $kode_lokasi)
                ->where('kode_tingkat_jabatan', $kode_tingkat_jabatan);
        })->first();
    }

    //# PPH template kriteria for the company, payroll location and employee type, whose template is aktif and valid on $tanggal
    //# (template tanggal_awal - tanggal_akhir). $tanggal that is not Y-m-d falls back to today
    private function find_pph_template_by_mapping(mixed $kode_perusahaan, mixed $kode_lokasi, mixed $kode_tipe_karyawan, mixed $tanggal): ?PPHTemplateDetailKriteriaModel
    {
        $tanggal = $this->is_valid_date($tanggal) ? $tanggal : Carbon::now()->format('Y-m-d');

        return PPHTemplateDetailKriteriaModel::where('kode_perusahaan', $kode_perusahaan)
            ->where('kode_lokasi', $kode_lokasi)
            ->where('kode_tipe_karyawan', $kode_tipe_karyawan)
            ->whereHas('pph_template', function ($query) use ($tanggal) {
                $query->where('aktif', 1)->berlaku($tanggal);
            })->first();
    }

    //# PPH template chosen by hand: must exist, be aktif and valid on $tanggal. Returns the error message or null
    private function pph_template_error(mixed $id_pph_template, mixed $tanggal): ?string
    {
        $pph_template = PPHTemplateModel::where('id', $id_pph_template)->first();
        if (! isset($pph_template)) {
            return 'PPH Template not found';
        }

        $tanggal = $this->is_valid_date($tanggal) ? $tanggal : Carbon::now()->format('Y-m-d');
        if ($pph_template->aktif != 1 || ! $pph_template->isBerlaku($tanggal)) {
            return 'PPH Template is not active on '.$tanggal;
        }

        return null;
    }

    //# Basic salary (I01) must not be below the UMR of the kota of the physical location, on the date the salary takes effect.
    //# Returns the error message or null. Nothing to compare (not I01, no physical location, no kota, no UMR on that date, salary not a number) is not an error
    private function umr_error(mixed $kode_komponen_gaji, mixed $kode_lokasi_fisik, mixed $tanggal, mixed $upah): ?string
    {
        if ($kode_komponen_gaji !== self::KOMPONEN_GAJI_POKOK || ! is_numeric($upah) || ! $this->is_valid_date($tanggal)) {
            return null;
        }

        /** @var ?LokasiModel $lokasi */
        $lokasi = is_string($kode_lokasi_fisik) ? LokasiModel::where('kode', $kode_lokasi_fisik)->first() : null;
        /** @var ?UMRModel $umr */
        $umr = UMRModel::on_date($lokasi?->kode_kota, $tanggal);

        if (isset($umr) && $upah < $umr->upah) {
            return 'Basic salary (I01) is less than UMR of '.$lokasi->kode_kota.' ('.$umr->upah.')';
        }

        return null;
    }

    //# Same as umr_error, for an existing employee: the physical location is the one of the position the employee holds on $tanggal
    private function umr_error_by_nik(mixed $kode_komponen_gaji, mixed $nik, mixed $tanggal, mixed $upah): ?string
    {
        if ($kode_komponen_gaji !== self::KOMPONEN_GAJI_POKOK || ! is_string($nik) || ! $this->is_valid_date($tanggal)) {
            return null;
        }

        /** @var ?TrnRiwayatPosisiModel $riwayat */
        $riwayat = TrnRiwayatPosisiModel::with('trn_posisi.trn_department')->where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $tanggal)
            ->where(function ($query) use ($tanggal) {
                $query->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $tanggal);
            })
            ->orderBy('tanggal_awal', 'desc')->orderBy('id', 'desc')->first();

        return $this->umr_error($kode_komponen_gaji, $riwayat?->trn_posisi?->trn_department?->kode_lokasi, $tanggal, $upah);
    }

    //# A salary update is refused for an employee who has resigned (approved, not canceled termination), same rule as employee movement
    private function salary_resigned_error(mixed $nik): ?string
    {
        if (is_string($nik) && $nik !== '' && $this->pcn_employee_resigned($nik)) {
            return 'Employee has resigned, salary update is not allowed';
        }

        return null;
    }

    //# The kode_template_gaji column of the upload: the code of an active template in mst_template_gaji, and it must be the template
    //# the employee has on the effective date (the upload changes pay, it never switches the template)
    private function template_gaji_error(mixed $nik, mixed $tanggal, mixed $kode): ?string
    {
        if (! is_string($kode) || trim($kode) === '') {
            return 'Salary template code must be inputted';
        }

        $kode = trim($kode);

        /** @var ?TemplateGajiModel $template */
        $template = TemplateGajiModel::where('kode', $kode)->where('aktif', 1)->first();

        if (! isset($template)) {
            return 'Salary template code '.$kode.' is not found';
        }

        if (! is_string($nik) || $nik === '' || ! $this->is_valid_date($tanggal)) {
            return null;
        }

        $current = $this->current_salary_snapshot($nik, $tanggal)['template'];

        //# Compare against the stored code, the lookup above ignores case so "tg001" still finds TG001
        if (isset($current) && strcasecmp((string) $current->kode_template_gaji, $template->kode) !== 0) {
            return 'Salary template of the employee is not '.$template->kode;
        }

        return null;
    }

    public function new_employee_return(Request $request)
    {
        $input = $request->all();
        $filedata = base64_decode($input['file']);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet1 = $spreadsheet->getSheetByName('Employee Profile');
        if (! isset($sheet1)) {
            $res['message'] = 'Employee Profile sheet is not available';
            $this->jsonFalse($res);
        }

        $id_to_data = [];
        $candidate_position_by_id = [];

        //### Employee Profile ####

        $data = $sheet1->toArray();
        $data = array_slice($data, 6);
        $headers = array_shift($data);

        $candidate_nik_id = [];

        $ep_header = [
            'id',
            'tipe_rekrut',
            'nik_manual',
            'nik_rehire',
            'nama',
            'tanggal_bergabung',
            'jekel',
            'kode_status_pernikahan',
            'tanggal_lahir',
            'kode_kota',
            'kode_agama',
            'kode_negara',
            'kode_perusahaan',
            'kode_lokasi_payroll',
            'kode_lokasi_fisik',
            'kode_department',
            'kode_posisi',
            'kode_tingkat_jabatan',
            'kode_tipe_karyawan',
            'tanggal_awal',
            'tanggal_akhir',
        ];

        $res['data']['employee_profile'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $ep_header) {
            $res['data']['employee_profile']['error'] = 'Employee profile template is not valid';
        } else {
            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'employee_profile');
            }

            $candidate_nik_id = array_column($result, 'id');

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inserted';
                }

                if ($row['tipe_rekrut'] != 'new_hire' && $row['tipe_rekrut'] != 'rehire') {
                    $message[] = 'Recruit type between new_hire and rehire';
                }

                if ($row['tipe_rekrut'] == 'rehire' && ! isset($row['nik_rehire'])) {
                    $message[] = 'Recruit type of rehire must have rehire NIK';
                }

                if ($row['tipe_rekrut'] == 'new_hire') {
                    if ($row['jekel'] != 'L' && $row['jekel'] != 'P') {
                        $message[] = 'Gender must be betweeen L and P';
                    }

                    if (isset($row['tanggal_bergabung'])) {
                        $d = $this->normalizeDate($row['tanggal_bergabung'], $date_reason);
                        if ($d === false) {
                            $message[] = 'Join date has wrong format: '.$date_reason;
                        } else {
                            $row['tanggal_bergabung'] = $d;
                        }
                    } else {
                        $message[] = 'Join date must be inputted';
                    }

                    if (isset($row['nik_manual'])) {
                        $biodata_check = BiodataModel::where('nik', $row['nik_manual'])->first();

                        if (isset($biodata_check)) {
                            $message[] = 'Biodata has existed';
                        }
                    }

                    if (isset($row['kode_status_pernikahan'])) {
                        $status_pernikahan = StatusPernikahanModel::where('kode', $row['kode_status_pernikahan'])->first();
                        if (! isset($status_pernikahan)) {
                            $message[] = 'Marriage status not found';
                        }
                    } else {
                        $message[] = 'Marriage status must be inputted';
                    }

                    if (isset($row['tanggal_lahir'])) {
                        $d = $this->normalizeDate($row['tanggal_lahir'], $date_reason);
                        if ($d === false) {
                            $message[] = 'Birth date has wrong format: '.$date_reason;
                        } else {
                            $row['tanggal_lahir'] = $d;
                        }
                    } else {
                        $message[] = 'Birth date must be inputted';
                    }

                    if (isset($row['kode_kota'])) {
                        $kota = KotaModel::where('kode', $row['kode_kota'])->first();
                        if (! isset($kota)) {
                            $message[] = 'City not found';
                        }
                    } else {
                        $message[] = 'City must be inputted';
                    }

                    if (isset($row['kode_agama'])) {
                        $agama = AgamaModel::where('kode', $row['kode_agama'])->first();
                        if (! isset($agama)) {
                            $message[] = 'Religion not found';
                        }
                    } else {
                        $message[] = 'Religion must be inputted';
                    }

                    if (isset($row['kode_negara'])) {
                        $negara = NegaraModel::where('kode', $row['kode_negara'])->first();
                        if (! isset($negara)) {
                            $message[] = 'Country not found';
                        }
                    } else {
                        $message[] = 'Country must be inputted';
                    }

                    if (isset($row['kode_perusahaan'])) {
                        $perusahaan = PerusahaanModel::where('kode', $row['kode_perusahaan'])->first();
                        if (! isset($perusahaan)) {
                            $message[] = 'Company not found';
                        }
                    } else {
                        $message[] = 'Company must be inputted';
                    }

                    if (isset($row['kode_lokasi_payroll'])) {
                        $lokasi_payroll = LokasiModel::where('kode', $row['kode_lokasi_payroll'])->first();
                        if (! isset($lokasi_payroll)) {
                            $message[] = 'Payroll Location not found';
                        }
                    } else {
                        $message[] = 'Payroll Location must be inputted';
                    }

                    if (isset($row['kode_lokasi_payroll']) && isset($row['kode_perusahaan'])) {
                        $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $row['kode_perusahaan'])->where('kode_lokasi', $row['kode_lokasi_payroll'])->first();
                        if (! isset($detail_perusahaan)) {
                            $message[] = 'Company detail not found';
                        }
                    } else {
                        $message[] = 'Company detail not found';
                    }

                    if (isset($row['kode_lokasi_fisik'])) {
                        $lokasi_fisik = LokasiModel::where('kode', $row['kode_lokasi_fisik'])->first();
                        if (! isset($lokasi_fisik)) {
                            $message[] = 'Effective location not found';
                        }
                    } else {
                        $message[] = 'Effective location must be inputted';
                    }

                    if (isset($row['kode_department'])) {
                        $department = DepartmentModel::where('kode', $row['kode_department'])->first();
                        if (! isset($department)) {
                            $message[] = 'Department not found';
                        }
                    } else {
                        $message[] = 'Department must be inputted';
                    }

                    if (isset($row['kode_department']) && isset($row['kode_lokasi_fisik'])) {
                        $department_detail = TrnDepartmentModel::where('kode_department', $row['kode_department'])->where('kode_lokasi', $row['kode_lokasi_fisik'])->first();
                        if (! isset($department_detail)) {
                            $message[] = 'Department detail not found';
                        }
                    } else {
                        $message[] = 'Department detail not found';
                    }

                    if (isset($row['kode_posisi'])) {
                        $posisi = PosisiModel::where('kode', $row['kode_posisi'])->first();
                        if (! isset($posisi)) {
                            $message[] = 'Position not found';
                        }
                    } else {
                        $message[] = 'Position must be inputted';
                    }

                    if (isset($row['kode_department']) && isset($row['kode_lokasi_fisik']) && isset($row['kode_posisi']) && isset($department_detail)) {
                        $posisi_detail = TrnPosisiModel::where('id_trn_department', $department_detail->id)->where('kode_posisi', $row['kode_posisi'])->first();
                        if (! isset($posisi_detail)) {
                            $message[] = 'Position detail not found';
                        }
                    } else {
                        $message[] = 'Position detail not found';
                    }

                    if (isset($row['kode_tingkat_jabatan'])) {
                        $tingkat_jabatan = TingkatJabatanModel::where('kode', $row['kode_tingkat_jabatan'])->first();
                        if (! isset($tingkat_jabatan)) {
                            $message[] = 'Job level not found';
                        }
                    } else {
                        $message[] = 'Job level must be inputted';
                    }

                    if (isset($row['kode_tipe_karyawan'])) {
                        $tipe_karyawan = TipeKaryawanModel::where('kode', $row['kode_tipe_karyawan'])->first();
                        if (! isset($tipe_karyawan)) {
                            $message[] = 'Staff type not found';
                        }
                    } else {
                        $message[] = 'Staff type must be inputted';
                    }

                    if (isset($row['tanggal_awal']) && $row['tanggal_awal'] != '') {
                        $d = $this->normalizeDate($row['tanggal_awal'], $date_reason);
                        if ($d === false) {
                            $message[] = 'Start date has wrong format: '.$date_reason;
                        } else {
                            $row['tanggal_awal'] = $d;
                        }
                    } else {
                        $message[] = 'Start date must be inputted';
                    }

                    $start_date_error = $this->start_date_before_join_error($row['tanggal_bergabung'] ?? null, $row['tanggal_awal'] ?? null);
                    if (isset($start_date_error)) {
                        $message[] = $start_date_error;
                    }

                    if ((! isset($row['tanggal_akhir']) || $row['tanggal_akhir'] == '') && $row['kode_tipe_karyawan'] == 'CON') {
                        $message[] = 'End date must be inputted';
                    } elseif ((isset($row['tanggal_akhir']) || $row['tanggal_akhir'] == '') && $row['kode_tipe_karyawan'] == 'CON') {
                        $d = $this->normalizeDate($row['tanggal_akhir'], $date_reason);
                        if ($d === false) {
                            $message[] = 'End date has wrong format: '.$date_reason;
                        } else {
                            $row['tanggal_akhir'] = $d;
                        }
                    }

                    if (isset($row['id'])) {
                        $candidate_position_by_id[$row['id']] = [
                            'kode_tingkat_jabatan' => isset($tingkat_jabatan) ? $tingkat_jabatan->kode : null,
                            'kode_lokasi_fisik' => isset($lokasi_fisik) ? $lokasi_fisik->kode : null,
                            'kode_tipe_karyawan' => isset($tipe_karyawan) ? $tipe_karyawan->kode : null,
                        ];
                    }

                    $id_to_data[$row['id']] = [
                        'tanggal_bergabung' => $row['tanggal_bergabung'],
                        'kode_perusahaan' => $row['kode_perusahaan'],
                        'kode_lokasi_payroll' => $row['kode_lokasi_payroll'],
                        'kode_lokasi_fisik' => $row['kode_lokasi_fisik'],
                        'kode_department' => $row['kode_department'],
                        'kode_posisi' => $row['kode_posisi'],
                        'kode_tingkat_jabatan' => $row['kode_tingkat_jabatan'],
                        'kode_tipe_karyawan' => $row['kode_tipe_karyawan'],
                        'tanggal_awal' => $row['tanggal_awal'],
                        'alamat_domisili' => null,
                        'alamat_ktp' => null,
                    ];

                } elseif ($row['tipe_rekrut'] == 'rehire' && isset($row['nik_rehire'])) {
                    $biodata = BiodataModel::with([
                        'riwayat_detail_perusahaan.detail_perusahaan' => function ($query) {
                            $query->with([
                                'perusahaan',
                            ]);
                        },
                        'riwayat_posisi' => function ($query) {
                            $query->with([
                                'trn_posisi' => function ($query) {
                                    $query->with([
                                        'posisi',
                                        'trn_department' => function ($query) {
                                            $query->with([
                                                'department',
                                                'lokasi',
                                            ]);
                                        },
                                    ]);
                                },
                            ]);
                        },
                        'riwayat_tingkat_jabatan.tingkat_jabatan',
                        'riwayat_tipe_karyawan.tipe_karyawan',
                    ])->where('nik', $row['nik_rehire'])
                        ->first();

                    if (! isset($biodata)) {
                        $message[] = 'Rehiring biodata not found';

                        $id_to_data[$row['id']] = [
                            'tanggal_bergabung' => null,
                            'kode_perusahaan' => null,
                            'kode_lokasi_payroll' => null,
                            'kode_lokasi_fisik' => null,
                            'kode_department' => null,
                            'kode_posisi' => null,
                            'kode_tingkat_jabatan' => null,
                            'kode_tipe_karyawan' => null,
                            'tanggal_awal' => null,
                            'alamat_domisili' => null,
                            'alamat_ktp' => null,
                        ];
                    } else {
                        $row['jekel'] = $biodata->jenis_kelamin;
                        $row['kode_status_pernikahan'] = $biodata->kode_status_pernikahan;
                        $row['tanggal_lahir'] = $biodata->tanggal_lahir;
                        $row['kode_kota'] = $biodata->tempat_lahir;
                        $row['kode_agama'] = $biodata->kode_agama;
                        $row['kode_negara'] = $biodata->kewarganegaraan;
                        if (! isset($row['kode_perusahaan'])) {
                            $row['kode_perusahaan'] = $biodata->riwayat_detail_perusahaan->detail_perusahaan->kode_perusahaan;
                        }
                        if (! isset($row['kode_lokasi_payroll'])) {
                            $row['kode_lokasi_payroll'] = $biodata->riwayat_detail_perusahaan->detail_perusahaan->kode_lokasi;
                        }
                        if (! isset($row['kode_posisi'])) {
                            $row['kode_posisi'] = $biodata->riwayat_posisi->trn_posisi->kode_posisi;
                        }
                        if (! isset($row['kode_department'])) {
                            $row['kode_department'] = $biodata->riwayat_posisi->trn_posisi->trn_department->kode_department;
                        }
                        if (! isset($row['kode_lokasi_fisik'])) {
                            $row['kode_lokasi_fisik'] = $biodata->riwayat_posisi->trn_posisi->trn_department->kode_lokasi;
                        }
                        if (! isset($row['kode_tingkat_jabatan'])) {
                            $row['kode_tingkat_jabatan'] = $biodata->riwayat_tingkat_jabatan->tingkat_jabatan->kode;
                        }
                        if (! isset($row['kode_tipe_karyawan'])) {
                            $row['kode_tipe_karyawan'] = $biodata->riwayat_tipe_karyawan->tipe_karyawan->kode;
                        }

                        if (isset($row['id'])) {
                            $candidate_position_by_id[$row['id']] = [
                                'kode_tingkat_jabatan' => $row['kode_tingkat_jabatan'] ?? '',
                                'kode_lokasi_fisik' => $row['kode_lokasi_fisik'] ?? '',
                                'kode_tipe_karyawan' => $row['kode_tipe_karyawan'] ?? '',
                            ];
                        }

                        $id_to_data[$row['id']] = [
                            'tanggal_bergabung' => $row['tanggal_bergabung'],
                            'kode_perusahaan' => $row['kode_perusahaan'],
                            'kode_lokasi_payroll' => $row['kode_lokasi_payroll'],
                            'kode_lokasi_fisik' => $row['kode_lokasi_fisik'],
                            'kode_department' => $row['kode_department'],
                            'kode_posisi' => $row['kode_posisi'],
                            'kode_tingkat_jabatan' => $row['kode_tingkat_jabatan'],
                            'kode_tipe_karyawan' => $row['kode_tipe_karyawan'],
                            'tanggal_awal' => $row['tanggal_awal'],
                            'alamat_domisili' => null,
                            'alamat_ktp' => null,
                        ];
                    }
                } elseif ($row['tipe_rekrut'] == 'rehire' && ! isset($row['nik_rehire'])) {
                    $message[] = 'NIK not inputted';
                }

                //# Same SO check as approve_employee, so a draft that can never be approved is shown here already.
                //# Why: a new employee takes one slot of an SO detail (budget) for the position, department and physical location on the start date.
                //# Preview only, nothing is saved. A rehire passes nik_rehire so the old NIK does not count as an occupied slot
                //# TEMP: SO slot check disabled, new employee can be created without an SO
                // $so_error = $this->new_employee_so_error($row['kode_department'] ?? null, $row['kode_lokasi_fisik'] ?? null, $row['kode_posisi'] ?? null,
                //     $row['tanggal_awal'] ?? null, ($row['tipe_rekrut'] ?? null) == 'rehire' ? ($row['nik_rehire'] ?? null) : null);
                // if (isset($so_error)) {
                //     $message[] = $so_error;
                // }

                $row['error'] = $message;
                $res['data']['employee_profile']['data'][] = $row;
            }
        }

        //### Employee Profile ####

        //### Contact Information ####

        $sheet2 = $spreadsheet->getSheetByName('Contact Information');
        if (! isset($sheet2)) {
            $res['message'] = 'Contact Information sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet2->toArray();
        $data = array_slice($data, 6);
        $headers = array_shift($data);

        $ci_header = [
            'id',
            'tipe_kontak',
            'tipe',
            'kontak',
            'primary',
        ];

        $res['data']['contact_information'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $ci_header) {
            $res['data']['contact_information']['error'] = 'Contact information template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'contact_information');
            }

            //# Only 1 contact per tipe_kontak + tipe for each candidate (1 telepon pribadi, 1 telepon kerja, 1 email pribadi, 1 email kerja)
            /** @var array<string, bool> $ci_used */
            $ci_used = [];

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inserted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['tipe_kontak'])) {
                    if ($row['tipe_kontak'] != 'telepon' && $row['tipe_kontak'] != 'email') {
                        $message[] = 'Contact type must be telepon/email';
                    }
                } else {
                    $message[] = 'Contact type must be inputted';
                }

                if (isset($row['tipe'])) {
                    if ($row['tipe'] != 'kerja' && $row['tipe'] != 'pribadi') {
                        $message[] = 'Type must be between kerja/pribadi';
                    }
                } else {
                    $message[] = 'Type must be inputted';
                }

                if (! isset($row['kontak'])) {
                    $message[] = 'Contact must be inputted';
                }

                if (isset($row['primary'])) {
                    if ($row['primary'] != 'yes' && $row['primary'] != 'no') {
                        $message[] = 'Primary type must be between yes/no';
                    }
                } else {
                    $message[] = 'Primary type must be inputted';
                }

                if (isset($row['id']) && in_array($row['tipe_kontak'] ?? null, ['telepon', 'email']) && in_array($row['tipe'] ?? null, ['kerja', 'pribadi'])) {
                    $ci_key = $row['id'].'|'.$row['tipe_kontak'].'|'.$row['tipe'];
                    if (isset($ci_used[$ci_key])) {
                        $message[] = 'Contact '.$row['tipe_kontak'].' '.$row['tipe'].' can only be inputted once';
                    }
                    $ci_used[$ci_key] = true;
                }

                $row['error'] = $message;
                $res['data']['contact_information']['data'][] = $row;
            }
        }

        //### Contact Information ####

        //### Address ####

        $sheet3 = $spreadsheet->getSheetByName('Address');
        if (! isset($sheet3)) {
            $res['message'] = 'Address sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet3->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $a_header = [
            'id',
            'alamat_domisili',
            'alamat_ktp',
            'domisili',
        ];

        $res['data']['address'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $a_header) {
            $res['data']['address']['error'] = 'Address template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'address');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inserted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['domisili'])) {
                    if ($row['domisili'] != 'yes' && $row['domisili'] != 'no') {
                        $message[] = 'Domicile must be between yes/no';
                    }
                } else {
                    $message[] = 'Domicile must be inputted';
                }

                if (! isset($row['alamat_ktp']) && $row['domisili'] == 'no') {
                    $message[] = 'Registered address must be inserted';
                }

                if (! isset($row['alamat_domisili'])) {
                    if ($row['domisili'] == 'yes') {
                        $row['alamat_domisili'] = $row['alamat_ktp'];
                    } else {
                        $error[] = 'Domicile address must be inputted';
                    }
                }

                if (isset($row['id'])) {
                    $id_to_data[$row['id']]['alamat_ktp'] = $row['domisili'] == 'yes' ? $row['alamat_domisili'] : $row['alamat_ktp'];
                    $id_to_data[$row['id']]['alamat_domisili'] = $row['alamat_domisili'];
                }

                $row['error'] = $message;
                $res['data']['address']['data'][] = $row;
            }
        }

        //### Address ####

        //### Family ####

        $sheet4 = $spreadsheet->getSheetByName('Family');
        if (! isset($sheet4)) {
            $res['message'] = 'Family sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet4->toArray();
        $data = array_slice($data, 5);
        $headers = array_shift($data);

        $f_header = [
            'id',
            'relasi',
            'nama',
            'tanggal_lahir',
            'tanggal_nikah',
            'kode_status_pernikahan',
            'masih_hidup',
            'jekel',
            'nik_karyawan',
        ];

        $res['data']['family'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $f_header) {
            $res['data']['family']['error'] = 'Family template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'family');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inserted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['relasi'])) {
                    if ($row['relasi'] != 'ayah' && $row['relasi'] != 'ibu' && $row['relasi'] != 'suami' && $row['relasi'] != 'istri' && $row['relasi'] != 'anak') {
                        $message[] = 'Relation must be between ayah/ibu/suami/istri/anak';
                    }
                } else {
                    $message[] = 'Relation must be inserted';
                }

                if (! isset($row['nama'])) {
                    $message[] = 'Name must be inserted';
                }

                if (isset($row['tanggal_lahir'])) {
                    $d = $this->normalizeDate($row['tanggal_lahir'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Birth date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_lahir'] = $d;
                    }
                } else {
                    $message[] = 'Birth date must be inserted';
                }

                if (isset($row['kode_status_pernikahan'])) {
                    $status_pernikahan = StatusPernikahanModel::where('kode', $row['kode_status_pernikahan'])->first();
                    if (! isset($status_pernikahan)) {
                        $message[] = 'Marriage status not found';
                    }
                } else {
                    $message[] = 'Marriage status must be inputted';
                }

                if (isset($row['masih_hidup'])) {
                    if ($row['masih_hidup'] != 'yes' && $row['masih_hidup'] != 'no') {
                        $message[] = 'Alive status must be between yes/no';
                    }
                } else {
                    $message[] = 'Alive status must be inserted';
                }

                if (isset($row['jekel'])) {
                    if ($row['jekel'] != 'L' && $row['jekel'] != 'P') {
                        $message[] = 'Gender must be between L/P';
                    }
                } else {
                    $message[] = 'Gender must be inserted';
                }

                if (isset($row['nik_karyawan'])) {
                    $biodata = BiodataModel::where('nik', $row['nik_karyawan'])->first();
                    if (! isset($biodata)) {
                        $message[] = "Family biodata doesn't exists";
                    }
                }

                $row['error'] = $message;
                $res['data']['family']['data'][] = $row;
            }
        }

        //### Family ####

        //### Formal Education ####

        $sheet5 = $spreadsheet->getSheetByName('Formal Education');
        if (! isset($sheet5)) {
            $res['message'] = 'Formal Education sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet5->toArray();
        $data = array_slice($data, 7);
        $headers = array_shift($data);

        $fe_header = [
            'id',
            'edukasi_terakhir',
            'kode_institusi',
            'kode_jurusan_pendidikan',
            'tingkat_edukasi',
            'nama_fakultas',
            'gpa_score',
            'tahun_mulai',
            'tahun_akhir',
        ];

        $res['data']['formal_education'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $fe_header) {
            $res['data']['formal_education']['error'] = 'Formal education template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'formal_education');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inserted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['edukasi_terakhir'])) {
                    if ($row['edukasi_terakhir'] != 'yes' && $row['edukasi_terakhir'] != 'no') {
                        $message[] = 'Last education must be between yes/no';
                    }
                } else {
                    $message[] = 'Last education must be inputted';
                }

                if (isset($row['kode_institusi'])) {
                    $institusi = InstitusiPendidikanModel::where('kode', $row['kode_institusi'])->first();
                    if (! isset($institusi)) {
                        $message[] = 'Education institute not found';
                    }
                } else {
                    $message[] = 'Education institute must be inputted';
                }

                if (isset($row['kode_jurusan_pendidikan'])) {
                    $jurusan_pendidikan = JurusanPendidikanModel::where('kode', $row['kode_jurusan_pendidikan'])->first();
                    if (! isset($jurusan_pendidikan)) {
                        $message[] = 'Education major not found';
                    }
                } else {
                    $message[] = 'Education major must be inputted';
                }

                if (isset($row['tingkat_edukasi'])) {
                    if ($row['tingkat_edukasi'] != 'BACHELOR' && $row['tingkat_edukasi'] != 'CERTIFICATION' && $row['tingkat_edukasi'] != 'DIPLOMA' && $row['tingkat_edukasi'] != 'DOCTORAL' && $row['tingkat_edukasi'] != 'JUNIOR HIGH SCHOOL' && $row['tingkat_edukasi'] != 'MASTER' && $row['tingkat_edukasi'] != 'PRIMARY SCHOOL' && $row['tingkat_edukasi'] != 'SENIOR HIGH SCHOOL') {
                        $message[] = 'Education level must be between BACHELOR, CERTIFICATION, DIPLOMA, DOCTORAL, JUNIOR HIGH SCHOOL, MASTER, PRIMARY SCHOOL, SENIOR HIGH SCHOOL';
                    }
                } else {
                    $message[] = 'Education level must be inputted';
                }

                if (! isset($row['tahun_mulai'])) {
                    $message[] = 'Start year must be inputted';
                }

                if (! isset($row['tahun_akhir'])) {
                    $message[] = 'End year must be inputted';
                }

                $row['error'] = $message;
                $res['data']['formal_education']['data'][] = $row;
            }
        }

        //### Formal Education ####

        //### Identity Card ####

        $sheet6 = $spreadsheet->getSheetByName('Identity Card');
        if (! isset($sheet6)) {
            $res['message'] = 'Identity Card sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet6->toArray();
        $data = array_slice($data, 4);
        $headers = array_shift($data);

        $ic_header = [
            'id',
            'tipe_kartu',
            'nomor_kartu',
            'tanggal_kadaluarsa',
            'file',
        ];

        $res['data']['identity_card'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $ic_header) {
            $res['data']['identity_card']['error'] = 'Identity card template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'identity_card');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['tipe_kartu'])) {
                    if ($row['tipe_kartu'] != 'Kartu Keluarga' && $row['tipe_kartu'] != 'KIM/KIMS' && $row['tipe_kartu'] != 'KITAS' && $row['tipe_kartu'] != 'KTP' && $row['tipe_kartu'] != 'Master Card' && $row['tipe_kartu'] != 'Paspor' && $row['tipe_kartu'] != 'SIM') {
                        $message[] = 'Card type must be between Kartu Keluarga/KIM/KIMS/KITAS/KTP/Master Card/Paspor/SIM';
                    }
                } else {
                    $message[] = 'Card type must be inputted';
                }

                if (! isset($row['nomor_kartu'])) {
                    $message[] = 'Card number must be inputted';
                }

                    if (isset($row["tanggal_kadaluarsa"])) {
                        $d = $this->normalizeDate($row["tanggal_kadaluarsa"], $date_reason);
                        if ($d === false) {
                            $message[] = "Expired date has wrong format: " . $date_reason;
                        } else {
                            $row["tanggal_kadaluarsa"] = $d;
                        }
                    } else {
                         ## Not inputted -> no expiry, the preview shows the date that will be saved
                        $row["tanggal_kadaluarsa"] = self::KADALUARSA_KARTU_DEFAULT;
                        $message[] = "Expired date must be inputted";
                    }

                $row['error'] = $message;
                $res['data']['identity_card']['data'][] = $row;
            }
        }

        //### Identity Card ####

        //### Job Experience ####

        $sheet7 = $spreadsheet->getSheetByName('Job Experience');
        if (! isset($sheet7)) {
            $res['message'] = 'Job Experience sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet7->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $je_header = [
            'id',
            'nama_jabatan',
            'nama_perusahaan',
            'tanggal_awal',
            'tanggal_akhir',
        ];

        $res['data']['job_experience'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $je_header) {
            $res['data']['job_experience']['error'] = 'Job experience template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'job_experience');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (! isset($row['nama_jabatan'])) {
                    $message[] = 'Job title must be inputted';
                }

                if (! isset($row['nama_perusahaan'])) {
                    $message[] = 'Company name must be inputted';
                }

                if (isset($row['tanggal_awal'])) {
                    $d = $this->normalizeDate($row['tanggal_awal'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Start date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_awal'] = $d;
                    }
                } else {
                    $message[] = 'Start date must be inputted';
                }

                if (isset($row['tanggal_akhir'])) {
                    $d = $this->normalizeDate($row['tanggal_akhir'], $date_reason);
                    if ($d === false) {
                        $message[] = 'End date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_akhir'] = $d;
                    }
                } else {
                    $message[] = 'End date must be inputted';
                }

                $row['error'] = $message;
                $res['data']['job_experience']['data'][] = $row;
            }
        }

        //### Job Experience ####

        //### Emergency Contact ####

        $sheet8 = $spreadsheet->getSheetByName('Emergency Contact');
        if (! isset($sheet8)) {
            $res['message'] = 'Emergency Contact sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet8->toArray();
        $data = array_slice($data, 2);
        $headers = array_shift($data);

        $ec_header = [
            'id',
            'nama_kontak',
            'relasi_kontak',
            'nomor_kontak',
        ];

        $res['data']['emergency_contact'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $ec_header) {
            $res['data']['emergency_contact']['error'] = 'Emergency contact template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'emergency_contact');
            }

            foreach ($result as $row) {
                $message = [];
                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (! isset($row['nama_kontak'])) {
                    $message[] = 'Contact name must be inputted';
                }

                if (! isset($row['relasi_kontak'])) {
                    $message[] = 'Contact relation must be inputted';
                }

                if (! isset($row['nomor_kontak'])) {
                    $message[] = 'Contact number must be inputted';
                }

                $row['error'] = $message;
                $res['data']['emergency_contact']['data'][] = $row;
            }
        }

        //### Emergency Contact ####

        //### POH ####

        $sheet9 = $spreadsheet->getSheetByName('POH');
        if (! isset($sheet9)) {
            $res['message'] = 'POH sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet9->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $poh_header = [
            'id',
            'kode_provinsi',
            'tanggal_efektif',
            'deskripsi',
        ];

        $res['data']['poh'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $poh_header) {
            $res['data']['poh']['error'] = 'Point of hire template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'poh');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['kode_provinsi'])) {
                    $provinsi = ProvinsiModel::where('kode', $row['kode_provinsi'])->first();
                    if (! isset($provinsi)) {
                        $message[] = 'Province not found';
                    }
                } else {
                    $message[] = 'Province must be inputted';
                }

                if (isset($row['tanggal_efektif'])) {
                    $d = $this->normalizeDate($row['tanggal_efektif'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Effective date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_efektif'] = $d;
                    }
                } else {
                    $message[] = 'Effective date must be inputted';
                }

                if (isset($row['tanggal_inaktif'])) {
                    $d = $this->normalizeDate($row['tanggal_inaktif'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Inactive date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_inaktif'] = $d;
                    }
                }

                $row['error'] = $message;
                $res['data']['poh']['data'][] = $row;
            }
        }

        //### POH ####

        //### Bank Account ####

        $sheet10 = $spreadsheet->getSheetByName('Bank Account');
        if (! isset($sheet10)) {
            $res['message'] = 'Bank Account sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet10->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $ba_header = [
            'id',
            'kode_bank',
            'nomor_akun',
            'atas_nama',
            'tipe_akun',
            'nomor_akun_bank',
        ];

        $res['data']['bank_account'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $ba_header) {
            $res['data']['bank_account']['error'] = 'Bank account template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'bank_account');
            }

            foreach ($result as $row) {

                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                $message = array_merge($message, $this->validasi_bank_account($row));

                if (isset($row['nomor_akun_bank'])) {
                    if (isset($row['id'])) {
                        $trn_bank_perusahaan = TrnBankPerusahaanModel::where('kode_perusahaan', $id_to_data[$row['id']]['kode_perusahaan'])->where('nomor_akun', $row['nomor_akun_bank'])->first();
                        if (isset($trn_bank_perusahaan)) {
                            $row['id_trn_bank_perusahaan'] = $trn_bank_perusahaan->id;
                        } else {
                            $message[] = 'Company bank not found';
                        }
                    }
                } elseif (isset($row['tipe_akun']) && $row['tipe_akun'] != 'CASH') {
                    $message[] = 'Company bank must be inputted';
                }

                $row['error'] = $message;
                $res['data']['bank_account']['data'][] = $row;
            }
        }

        //### Bank Account ####

        //### PPH 21 Status ####

        $sheet11 = $spreadsheet->getSheetByName('PPH-21 Status');
        if (! isset($sheet11)) {
            $res['message'] = 'PPH-21 Status sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet11->toArray();
        $data = array_slice($data, 4);
        $headers = array_shift($data);

        $pph_header = [
            'id',
            'kode_kpp',
            'id_pph_template',
            'kode_ptkp',
            'tanggal_awal',
            'ktp_as_npwp',
            'nomor_npwp',
            'alamat_npwp',
            'link_to_payroll',
        ];

        $res['data']['pph_status'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $pph_header) {
            $res['data']['pph_status']['error'] = 'PPH template is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'pph_status');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                $kpp = null;
                if (isset($row['kode_kpp'])) {
                    $kpp = KPPModel::with('detail')->where('kode', $row['kode_kpp'])->where('aktif', 1)->first();
                    if (! isset($kpp)) {
                        $message[] = 'KPP not found';
                    }
                } elseif (isset($row['id']) && isset($id_to_data[$row['id']]['kode_perusahaan'])) {
                    $kpp = $this->find_kpp_by_mapping($id_to_data[$row['id']]['kode_perusahaan'], $id_to_data[$row['id']]['kode_lokasi_payroll'], $id_to_data[$row['id']]['kode_tingkat_jabatan']);
                    if (isset($kpp)) {
                        $row['kode_kpp'] = $kpp->kode;
                    } else {
                        $message[] = "KPP mapping doesn't exists";
                    }
                } elseif (isset($row['id'])) {
                    $message[] = "Company code not found, KPP can't be generated";
                }

                if (isset($row['id']) && isset($row['kode_kpp'])) {
                    if (! isset($id_to_data[$row['id']]['kode_perusahaan'])) {
                        $message[] = 'Company code not found';
                    } elseif (isset($kpp)) {
                        $kpp_detail = $kpp->detail->where('kode_perusahaan', $id_to_data[$row['id']]['kode_perusahaan'])->where('kode_lokasi', $id_to_data[$row['id']]['kode_lokasi_payroll'])
                            ->where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])->first();
                        if (! isset($kpp_detail)) {
                            $message[] = "KPP doesn't match with either company code, location code, or job level code";
                        }
                    }
                }

                //# PPH template must be aktif and valid on the row's tanggal_awal
                if (isset($row['id_pph_template'])) {
                    $pph_template_error = $this->pph_template_error($row['id_pph_template'], $row['tanggal_awal'] ?? null);
                    if (isset($pph_template_error)) {
                        $message[] = $pph_template_error;
                    }
                } else {
                    if (isset($row['id'])) {
                        $pph_template = $this->find_pph_template_by_mapping($id_to_data[$row['id']]['kode_perusahaan'], $id_to_data[$row['id']]['kode_lokasi_payroll'],
                            $id_to_data[$row['id']]['kode_tipe_karyawan'], $row['tanggal_awal'] ?? null);

                        if (isset($pph_template)) {
                            //# id_template_pph of the kriteria row, not the kriteria id
                            $row['id_pph_template'] = $pph_template->id_template_pph;
                        } else {
                            $error[] = 'PPH Template criteria not found';
                        }
                    }
                }

                if (isset($row['kode_ptkp'])) {
                    $ptkp = TipePTKPModel::where('kode', $row['kode_ptkp'])->first();
                    if (! isset($ptkp)) {
                        $message[] = 'PTKP not found';
                    }
                } else {
                    $message[] = 'PTKP must be inputted';
                }

                if (isset($row['tanggal_awal']) && $row['tanggal_awal'] !== '') {
                    $d = $this->normalizeDate($row['tanggal_awal'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Start date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_awal'] = $d;
                    }
                } else {
                    //# Not filled: from the employee's start date and the cutoff of that month
                    $row['tanggal_awal'] = $this->start_date_by_cutoff($id_to_data[$row['id'] ?? null]['tanggal_awal'] ?? null, $cutoff_error);
                    if (! isset($row['tanggal_awal'])) {
                        $message[] = 'Start date: '.$cutoff_error;
                    }
                }

                if (isset($row['ktp_as_npwp'])) {
                    if ($row['ktp_as_npwp'] != 'yes' && $row['ktp_as_npwp'] != 'no') {
                        $message[] = 'KTP as NPWP must be between yes/no';
                    }
                } else {
                    $message[] = 'KTP as NPWP must be inputted';
                }

                if (! isset($row['nomor_npwp']) && isset($row['ktp_as_npwp']) && $row['ktp_as_npwp'] == 'no') {
                    $message[] = 'NPWP code must be inputted';
                }

                if (isset($row['ktp_as_npwp']) == 'yes' && isset($row['id'])) {
                    $row['alamat_npwp'] = $id_to_data[$row['id']]['alamat_ktp'];
                }

                //# ini otomatisasi jadi kalau diisi sekalipun gpp
                $row['alamat_npwp'] = $id_to_data[$row['id']]['alamat_ktp'];
                if (! isset($row['alamat_npwp'])) {
                    $message[] = 'NPWP address must be inputted';
                }

                if (isset($row['link_to_payroll'])) {
                    if ($row['link_to_payroll'] != 'yes' && $row['link_to_payroll'] != 'no') {
                        $message[] = 'Link to payroll must be between yes/no';
                    }
                } else {
                    $message[] = 'Link to payroll must be inputted';
                }

                $row['error'] = $message;
                $res['data']['pph_status']['data'][] = $row;
            }
        }

        //### PPH 21 Status ####

        $salary_criteria = [];
        //### Salary ####

        $sheet12 = $spreadsheet->getSheetByName('Salary');
        if (! isset($sheet12)) {
            $res['message'] = 'Salary sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet12->toArray();
        $data = array_slice($data, 4);
        $headers = array_shift($data);

        $s_header = [
            'id',
            'nomor_surat',
            'kode_template_gaji',
            'kode_komponen_gaji',
            'prorate',
            'deskripsi',
            'upah',
        ];

        $res['data']['salary'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $s_header) {
            $res['data']['salary']['error'] = 'Salary is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'salary');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['kode_template_gaji'])) {
                    $template_gaji = TemplateGajiModel::with('detail')->where('kode', $row['kode_template_gaji'])->first();
                    if (! isset($template_gaji)) {
                        $message[] = 'Salary template not found';
                    }
                } else {
                    $message[] = 'Salary template must be inputted';
                }

                if (isset($row['kode_komponen_gaji'])) {
                    $row['kode_komponen_gaji'] = strtoupper($row['kode_komponen_gaji']);
                    $komponen_gaji = KomponenGajiModel::where('kode', $row['kode_komponen_gaji'])->first();
                    if (! isset($komponen_gaji)) {
                        $message[] = 'Salary component not found';
                    }

                    if (isset($komponen_gaji)) {
                        if (! in_array($komponen_gaji->type, self::NEW_EMPLOYEE_KOMPONEN_GAJI_TYPES, true)) {
                            $message[] = 'Salary component type only between Individual, Editable or Tunjangan Prestasi';
                        }
                    }
                } else {
                    $message[] = 'Salary component must be inputted';
                }

                if (isset($row['kode_template_gaji']) && isset($row['kode_komponen_gaji'])) {
                    $template_detail = TemplateGajiDetailModel::where('kode_template_gaji', $row['kode_template_gaji'])->where('kode_komponen_gaji', $row['kode_komponen_gaji'])->first();

                    if (! isset($template_detail)) {
                        $message[] = 'Salary template detail not found';
                    }
                }

                if (isset($row['prorate'])) {
                    if ($row['prorate'] != 'yes' && $row['prorate'] != 'no') {
                        $message[] = 'Prorate must be between yes/no';
                    }
                } else {
                    $message[] = 'Prorate must be inputted';
                }

                $tanggal_efektif_check = true;
                if (isset($row['id'])) {
                    $row['tanggal_efektif'] = $id_to_data[$row['id']]['tanggal_awal'] ?? null;
                } else {
                    $row['tanggal_efektif'] = null;
                }

                if (isset($row['tanggal_efektif'])) {
                    $d = DateTime::createFromFormat('Y-m-d', $row['tanggal_efektif']);
                    if ($row['tanggal_efektif'] == '') {
                        $message[] = 'Effective Date has an error';
                    } elseif (! isset($d) || $d->format('Y-m-d') != $row['tanggal_efektif']) {
                        $message[] = 'Effective date has wrong format';
                    }

                } else {
                    $message[] = 'Effective date must be inputted';
                }

                if (! isset($row['upah'])) {
                    $message[] = 'Salary must be inputted';
                } elseif (isset($row['id'])) {
                    $umr_error = $this->umr_error($row['kode_komponen_gaji'] ?? null, $id_to_data[$row['id']]['kode_lokasi_fisik'] ?? null, $row['tanggal_efektif'], $row['upah']);
                    if (isset($umr_error)) {
                        $message[] = $umr_error;
                    }
                }

                if ($row['tanggal_efektif'] != '') {
                    if (isset($row['id']) && isset($d) && $d->format('Y-m-d') == $row['tanggal_efektif']) {
                        $tanggal_efektif = Carbon::parse($row['tanggal_efektif']);
                        $tanggal_awal = Carbon::parse($id_to_data[$row['id']]['tanggal_awal']);

                        if ($tanggal_efektif->lt($tanggal_awal)) {
                            $message[] = 'Effective date is less than start date.';
                            $tanggal_efektif_check = false;
                        }
                    }
                }

                $row['error'] = $message;
                $res['data']['salary']['data'][] = $row;

                if (isset($row['id']) && in_array($row['id'], $candidate_nik_id) && ! isset($salary_criteria[$row['id']]) && isset($template_gaji)) {

                    //# Candidate data is matched by the key of each header's input_referensi, e.g. kode_lokasi_fisik, kode_tingkat_jabatan
                    $kode_komponen_gaji = $template_gaji->detail->pluck('kode_komponen_gaji')->toArray();
                    $upah_by_kriteria = KriteriaGajiModel::upah_by_kriteria($kode_komponen_gaji, $id_to_data[$row['id']] ?? [], $row['tanggal_efektif']);

                    foreach ($upah_by_kriteria as $kriteria) {
                        $res['data']['salary']['data'][] = [
                            'id' => $row['id'],
                            'nomor_surat' => $row['nomor_surat'],
                            'kode_template_gaji' => $row['kode_template_gaji'],
                            'kode_komponen_gaji' => $kriteria['kode_komponen_gaji'],
                            'prorate' => 'yes',
                            'tanggal_efektif' => $row['tanggal_efektif'],
                            'deskripsi' => 'Generated by System',
                            'upah' => (string) $kriteria['upah'],
                            'error' => $tanggal_efektif_check ? [] : ['Please check one of the effective date'],
                        ];
                    }

                    $salary_criteria[$row['id']] = true;
                }
            }
        }

        //### Salary ####

        //### BPJS TK ####

        $sheet13 = $spreadsheet->getSheetByName('BPJS TK');
        if (! isset($sheet13)) {
            $res['message'] = 'BPJS TK sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet13->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $bpjstk_header = [
            'id',
            'kode_npp',
            'nomor_member',
            'kode_bpjs',
            'tanggal_membership',
        ];

        $res['data']['bpjs_tk'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $bpjstk_header) {
            $res['data']['bpjs_tk']['error'] = 'BPJS TK is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'bpjs_tk');
            }

            foreach ($result as $row) {
                $message = [];
                $npp = null;

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['kode_npp'])) {
                    $npp = NPPBPJSTKModel::with('detail')->where('kode', $row['kode_npp'])->where('aktif', 1)->first();
                    if (! isset($npp)) {
                        $message[] = 'BPJS TK NPP not found';
                    } else {
                        $npp_detail = $npp->detail->where('kode_lokasi', $id_to_data[$row['id']]['kode_lokasi_payroll'])->where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])
                            ->where('kode_npp_bpjs_tk', $npp->kode)->first();
                        if (! isset($npp_detail)) {
                            $message[] = 'BPJS TK NPP Mapping not found';
                        }
                    }
                } else {
                    if (isset($row['id'])) {
                        $kode_perusahaan = $id_to_data[$row['id']]['kode_perusahaan'] ?? null;
                        $npp_detail = NPPBPJSTKDetailModel::with('npp_bpjs_tk.detail')->where('kode_lokasi', $id_to_data[$row['id']]['kode_lokasi_payroll'])
                            ->where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])
                            ->whereHas('npp_bpjs_tk', function ($query) use ($kode_perusahaan) {
                                $query->where('aktif', 1)->where('kode_perusahaan', $kode_perusahaan);
                            })->first();

                        if (isset($npp_detail)) {
                            $npp = $npp_detail->npp_bpjs_tk;
                            $row['kode_npp'] = $npp->kode;
                        } else {
                            $message[] = 'BPJS TK NPP Mapping not found';
                        }
                    }
                }

                //# BPJS TK must be valid on the employee's start date, today when the start date is invalid
                $tanggal_bpjs_tk = $this->normalizeDate($id_to_data[$row['id'] ?? null]['tanggal_awal'] ?? null) ?: Carbon::now()->format('Y-m-d');

                if (isset($row['kode_bpjs'])) {
                    $bpjs = BPJSTKModel::with('bpjs_tk_detail')->where('kode', $row['kode_bpjs'])->first();
                    if (! isset($bpjs)) {
                        $message[] = 'BPJS TK not found';
                    } else {
                        if (! $bpjs->isBerlaku($tanggal_bpjs_tk)) {
                            $message[] = 'BPJS TK is not valid on '.$tanggal_bpjs_tk;
                        }

                        $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $id_to_data[$row['id']]['kode_perusahaan'])->where('kode_lokasi', $id_to_data[$row['id']]['kode_lokasi_payroll'])->first();
                        if (isset($detail_perusahaan)) {
                            $bpjs_detail = $bpjs->bpjs_tk_detail->where('id_detail_perusahaan', $detail_perusahaan->id)->where('kode_tipe_karyawan', $id_to_data[$row['id']]['kode_tipe_karyawan'])->where('kode_bpjs_tk', $bpjs->kode)->first();
                            if (! isset($bpjs_detail)) {
                                $message[] = 'BPJS TK Mapping not found';
                            }
                        }
                    }
                } else {
                    if (isset($row['id'])) {
                        if (isset($id_to_data[$row['id']]['kode_perusahaan']) && isset($id_to_data[$row['id']]['kode_lokasi_payroll'])) {
                            $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $id_to_data[$row['id']]['kode_perusahaan'])
                                ->where('kode_lokasi', $id_to_data[$row['id']]['kode_lokasi_payroll'])->first();

                            if (isset($detail_perusahaan)) {
                                $bpjs_tk = BPJSTKDetailModel::where('id_detail_perusahaan', $detail_perusahaan->id)
                                    ->where('kode_tipe_karyawan', $id_to_data[$row['id']]['kode_tipe_karyawan'])->whereHas('bpjs_tk', function ($query) use ($tanggal_bpjs_tk) {
                                        $query->where('aktif', 1)->berlaku($tanggal_bpjs_tk);
                                    })->first();

                                if (isset($bpjs_tk)) {
                                    $row['kode_bpjs'] = $bpjs_tk->kode_bpjs_tk;
                                } else {
                                    $message[] = 'BPJS TK Mapping not found';
                                }
                            }
                        }
                    }
                }

                if (isset($row['tanggal_membership']) && $row['tanggal_membership'] !== '') {
                    $d = $this->normalizeDate($row['tanggal_membership'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Membership date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_membership'] = $d;
                    }
                } else {
                    //# Not filled: from the employee's start date and the cutoff of that month
                    $row['tanggal_membership'] = $this->start_date_by_cutoff($id_to_data[$row['id'] ?? null]['tanggal_awal'] ?? null, $cutoff_error);
                    if (! isset($row['tanggal_membership'])) {
                        $message[] = 'Membership date: '.$cutoff_error;
                    }
                }

                if (isset($row['id']) && isset($id_to_data[$row['id']]) && isset($npp)) {
                    if ($npp->kode_perusahaan != $id_to_data[$row['id']]['kode_perusahaan']) {
                        $message[] = 'NPP BPJS TK company code mapping is not correct';
                    }

                    $npp_detail = $npp->detail->where('kode_lokasi', $id_to_data[$row['id']]['kode_lokasi_payroll'])->where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])->first();
                    if (! isset($npp_detail)) {
                        $message[] = 'NPP BPJS TK location and job level code mapping is not correct';
                    }
                }

                $row['error'] = $message;
                $res['data']['bpjs_tk']['data'][] = $row;
            }

        }

        //### BPJS TK ####

        //### BPJS Kes ####

        $sheet14 = $spreadsheet->getSheetByName('BPJS Kesehatan');
        if (! isset($sheet14)) {
            $res['message'] = 'BPJS Kesehatan sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet14->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $bpjskes_header = [
            'id',
            'kode_npp',
            'nomor_member',
            'kode_bpjs',
            'tanggal_membership',
        ];
        $bpjskes_additional_header = ['additional_family_1', 'additional_family_2', 'additional_family_3', 'additional_family_4', 'additional_family_5'];

        $res['data']['bpjs_kes'] = [
            'data' => [],
            'error' => null,
        ];

        //# The template without the additional family columns is still accepted
        if ($headers != $bpjskes_header && $headers != array_merge($bpjskes_header, $bpjskes_additional_header)) {
            $res['data']['bpjs_kes']['error'] = 'BPJS Kes is not valid';
        } else {
            //# Family names of every candidate in the Family sheet, additional family is matched against them
            /** @var array<string, array<int, string>> $family_names */
            $family_names = [];
            foreach ($res['data']['family']['data'] as $family_row) {
                if (isset($family_row['id']) && isset($family_row['nama'])) {
                    $family_names[$family_row['id']][] = mb_strtolower(trim((string) $family_row['nama']));
                }
            }

            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'bpjs_kes');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['kode_npp'])) {
                    $npp = NPPBPJSKesModel::with('detail')->where('kode', $row['kode_npp'])->where('aktif', 1)->first();
                    if (! isset($npp)) {
                        $message[] = 'BPJS Kes NPP not found';
                    } else {
                        $npp_detail = $npp->detail->where('kode_npp_bpjs_kes', $npp->kode)->where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])->first();
                        if (! isset($npp_detail)) {
                            $message[] = 'BPJS Kes NPP Mapping not found';
                        }
                    }
                } else {
                    $npp_bpjs = NPPBPJSKesDetailModel::where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])->first();

                    if (isset($npp_bpjs)) {
                        $row['kode_npp'] = $npp_bpjs->kode_npp_bpjs_kes;
                    } else {
                        $message[] = 'BPJS Kes NPP Mapping not found';
                    }
                }

                if (isset($row['kode_bpjs'])) {
                    $bpjs = BPJSKesehatanModel::with('bpjs_kes_detail')->where('kode', $row['kode_bpjs'])->first();
                    if (! isset($bpjs)) {
                        $message[] = 'BPJS Kesehatan not found';
                    } else {
                        $bpjs_detail = $bpjs->bpjs_kes_detail->where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])->where('kode_bpjs_kes', $bpjs->kode)->first();
                        if (! isset($bpjs_detail)) {

                            $message[] = 'BPJS Kesehatan Mapping not found';
                        }
                    }
                } else {
                    $bpjs = BPJSKesehatanDetailModel::where('kode_tingkat_jabatan', $id_to_data[$row['id']]['kode_tingkat_jabatan'])->whereHas('bpjs_kes', function ($query) {
                        $query->where('aktif', 1);
                    })->first();

                    if (isset($bpjs)) {
                        $row['kode_bpjs'] = $bpjs->kode_bpjs_kes;
                    } else {
                        $message[] = 'BPJS Kes not found';
                    }
                }

                if (isset($row['id']) && isset($id_to_data[$row['id']]) && isset($id_to_data[$row['id']]['tanggal_awal'])) {
                    $start_date = $id_to_data[$row['id']]['tanggal_awal'];
                    if (! isset($start_date)) {
                        $row['tanggal_membership'] = null;
                    } else {
                        $start_date = Carbon::parse($start_date);
                        $cutoff = TrnCutoffDateModel::whereMonth('date', $start_date->month)->whereYear('date', $start_date->year)->first();

                        if (! isset($cutoff)) {
                            $message[] = 'Cutoff not set for start date '.$start_date->format('Y-m-d');
                            $row['tanggal_membership'] = null;
                        }

                        if (isset($cutoff)) {
                            $cutoff_date = Carbon::parse($cutoff->date);
                            if ($start_date->lte($cutoff_date)) {
                                $row['tanggal_membership'] = $start_date->format('Y-m-d');
                            } else {
                                $row['tanggal_membership'] = $start_date->addMonth(1)->firstOfMonth()->format('Y-m-d');
                            }
                        }
                    }
                } else {
                    $row['tanggal_membership'] = null;
                }
                if (isset($row['tanggal_membership'])) {
                    $d = $this->normalizeDate($row['tanggal_membership'], $date_reason);
                    if ($d === false) {
                        $message[] = 'Membership date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_membership'] = $d;
                    }
                } else {
                    $message[] = 'Membership date must be inputted';
                }

                //# Additional family: the name must be a family member of the same candidate in the Family sheet, once per row
                /** @var array<int, bool> $used_family */
                $used_family = [];
                foreach ($bpjskes_additional_header as $field) {
                    if (! isset($row[$field])) {
                        $row[$field] = null;

                        continue;
                    }

                    $name = trim((string) $row[$field]);
                    $matches = isset($row['id']) ? array_keys($family_names[$row['id']] ?? [], mb_strtolower($name)) : [];

                    if (count($matches) === 0) {
                        $message[] = "Additional family $field \"$name\" not found in Family sheet";
                    } elseif (count($matches) > 1) {
                        $message[] = "Additional family $field \"$name\" matches more than one family member in Family sheet";
                    } elseif (isset($used_family[$matches[0]])) {
                        $message[] = "Additional family $field \"$name\" is duplicated";
                    } else {
                        $used_family[$matches[0]] = true;
                    }
                }

                $row['error'] = $message;
                $res['data']['bpjs_kes']['data'][] = $row;
            }

        }

        //### BPJS Kes ####

        //### Last SPT Income ####

        $sheet15 = $spreadsheet->getSheetByName('Last SPT Income');
        if (! isset($sheet15)) {
            $res['message'] = 'Last SPT Income sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet15->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $lastspt_header = [
            'id',
            'spt_process',
            'spt13',
            'spt18',
        ];

        $res['data']['last_spt'] = [
            'data' => [],
            'error' => null,
        ];

        if ($headers != $lastspt_header) {
            $res['data']['last_spt']['error'] = 'Last SPT is not valid';
        } else {
            $result = [];

            foreach ($data as $row) {
                $result[] = $this->normalize_import_row(array_combine((array) $headers, $row), 'last_spt');
            }

            foreach ($result as $row) {
                $message = [];

                if (! isset($row['id'])) {
                    $message[] = 'Candidate id must be inputted';
                } elseif (! in_array($row['id'], $candidate_nik_id)) {
                    $message[] = "Employee profile doesn't exists";
                }

                if (isset($row['spt_process'])) {
                    $d = $this->normalizeDate($row['spt_process'], $date_reason);
                    if ($d === false) {
                        $message[] = 'SPT Process date has wrong format: '.$date_reason;
                    } else {
                        $row['spt_process'] = $d;
                    }
                } else {
                    $message[] = 'SPT Process date must be inputted';
                }

                if (! isset($row['spt13'])) {
                    $message[] = 'SPT 13 must be inputted';
                }

                if (! isset($row['spt18'])) {
                    $message[] = 'sPT 18 must be inputted';
                }

                $row['error'] = $message;
                $res['data']['last_spt']['data'][] = $row;
            }
        }

        //### Last SPT Income ####

        $this->jsonTrue($res);

    }

    public function new_employee_template()
    {
        $spreadsheet = new Spreadsheet();

        //### Employee Profile #####

        $sheet1 = $spreadsheet->getActiveSheet();
        $sheet1->setTitle('Employee Profile');

        $sheet1->setCellValue('A1', 'Catatan :');
        $sheet1->setCellValue('A2', 'tipe_rekrut diisi new_hire/rehire');
        $sheet1->setCellValue('A3', 'kode_kota untuk tempat lahir');
        $sheet1->setCellValue('A4', 'kode_negara untuk warga negara');
        $sheet1->setCellValue('A5', 'tanggal_lahir, tanggal_bergabung, tanggal_awal, dan tanggal_akhir harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet1->getStyle('A1:A5')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row1 = [
            'id',
            'tipe_rekrut',
            'nik_manual',
            'nik_rehire',
            'nama',
            'tanggal_bergabung',
            'jekel',
            'kode_status_pernikahan',
            'tanggal_lahir',
            'kode_kota',
            'kode_agama',
            'kode_negara',
            'kode_perusahaan',
            'kode_lokasi_payroll',
            'kode_lokasi_fisik',
            'kode_department',
            'kode_posisi',
            'kode_tingkat_jabatan',
            'kode_tipe_karyawan',
            'tanggal_awal',
            'tanggal_akhir',
        ];

        $col = 'A';

        foreach ($row1 as $row) {
            $sheet1->setCellValue($col.'7', $row);
            $sheet1->getStyle($col.'7')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Employee Profile #####

        //### Contact Information ####

        $sheet2 = new Worksheet($spreadsheet, 'Contact Information');
        $spreadsheet->addSheet($sheet2);
        $spreadsheet->setActiveSheetIndexByName('Contact Information');

        $sheet2->setCellValue('A1', 'Catatan :');
        $sheet2->setCellValue('A2', 'tipe_kontak (telepon/email)');
        $sheet2->setCellValue('A3', 'tipe (pribadi/kerja)');
        $sheet2->setCellValue('A4', 'kontak dapat diganti menjadi nomor telepon atau email bila diperlukan');
        $sheet2->setCellValue('A5', 'primary yes/no');
        $sheet2->setCellValue('A6', 'setiap karyawan hanya boleh 1 telepon pribadi, 1 telepon kerja, 1 email pribadi, dan 1 email kerja');

        $sheet2->getStyle('A1:A6')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row2 = [
            'id',
            'tipe_kontak',
            'tipe',
            'kontak',
            'primary',
        ];

        $col = 'A';

        foreach ($row2 as $row) {
            $sheet2->setCellValue($col.'7', $row);
            $sheet2->getStyle($col.'7')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Contact Information ####

        //### Address ####

        $sheet3 = new Worksheet($spreadsheet, 'Address');
        $spreadsheet->addSheet($sheet3);
        $spreadsheet->setActiveSheetIndexByName('Address');

        $sheet3->setCellValue('A1', 'Catatan :');
        $sheet3->setCellValue('A2', 'domisili diisi yes bila alamat domisili dan alamat ktp sama, lainnya isi no');

        $sheet3->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row3 = [
            'id',
            'alamat_domisili',
            'alamat_ktp',
            'domisili',
        ];

        $col = 'A';

        foreach ($row3 as $row) {
            $sheet3->setCellValue($col.'4', $row);
            $sheet3->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Address ####

        //### Family ####

        $sheet4 = new Worksheet($spreadsheet, 'Family');
        $spreadsheet->addSheet($sheet4);
        $spreadsheet->setActiveSheetIndexByName('Family');

        $sheet4->setCellValue('A1', 'Catatan :');
        $sheet4->setCellValue('A2', 'relasi diisi ayah, ibu, istri, anak, dan suami');
        $sheet4->setCellValue('A3', 'masih_hidup diisi yes/no');
        $sheet4->setCellValue('A4', 'tanggal_lahir harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet4->getStyle('A1:A4')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row4 = [
            'id',
            'relasi',
            'nama',
            'tanggal_lahir',
            'tanggal_nikah',
            'kode_status_pernikahan',
            'masih_hidup',
            'jekel',
            'nik_karyawan',
        ];

        $col = 'A';

        foreach ($row4 as $row) {
            $sheet4->setCellValue($col.'6', $row);
            $sheet4->getStyle($col.'6')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Family ####

        //### Formal Education ####

        $sheet5 = new Worksheet($spreadsheet, 'Formal Education');
        $spreadsheet->addSheet($sheet5);
        $spreadsheet->setActiveSheetIndexByName('Formal Education');

        $sheet5->setCellValue('A1', 'Catatan :');
        $sheet5->setCellValue('A2', 'edukasi_terakhir diisi dengan yes/no');
        $sheet5->setCellValue('A3', 'nilai diisi lulus/tidak lulus');
        $sheet5->setCellValue('A4', 'tingkat_edukasi diisi SD, SMP, SMA/SMK, D3, S1/D4, S2, S3');
        $sheet5->setCellValue('A5', 'gpa harus diganti ke text dan memakai . bukan ,');
        $sheet5->setCellValue('A6', 'tanggal_mulai dan tanggal_akhir harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet5->getStyle('A1:A6')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row5 = [
            'id',
            'edukasi_terakhir',
            'kode_institusi',
            'kode_jurusan_pendidikan',
            'tingkat_edukasi',
            'nama_fakultas',
            'gpa_score',
            'tahun_mulai',
            'tahun_akhir',
        ];

        $col = 'A';

        foreach ($row5 as $row) {
            $sheet5->setCellValue($col.'8', $row);
            $sheet5->getStyle($col.'8')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Formal Education ####

        //### Identity Card ####

        $sheet6 = new Worksheet($spreadsheet, 'Identity Card');
        $spreadsheet->addSheet($sheet6);
        $spreadsheet->setActiveSheetIndexByName('Identity Card');

            $sheet6->setCellValue('A1', 'Catatan :');
            $sheet6->setCellValue('A2', 'tipe_kartu diisi KTP/SIM/KK/Paspor');
            $sheet6->setCellValue('A3', 'tanggal_kadaluarsa diisi dengan format YYYY-MM-DD dengan tipe cell text, kosongkan bila tidak ada masa berlaku (otomatis 2999-12-31)');

        $sheet6->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row6 = [
            'id',
            'tipe_kartu',
            'nomor_kartu',
            'tanggal_kadaluarsa',
            'file',
        ];

        $col = 'A';

        foreach ($row6 as $row) {
            $sheet6->setCellValue($col.'5', $row);
            $sheet6->getStyle($col.'5')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Identity Card ####

        //### Job Experience ####

        $sheet7 = new Worksheet($spreadsheet, 'Job Experience');
        $spreadsheet->addSheet($sheet7);
        $spreadsheet->setActiveSheetIndexByName('Job Experience');

        $sheet7->setCellValue('A1', 'Catatan :');
        $sheet7->setCellValue('A2', 'tanggal_mulai dan tanggal_akhir harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet7->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row7 = [
            'id',
            'nama_jabatan',
            'nama_perusahaan',
            'tanggal_awal',
            'tanggal_akhir',
        ];

        $col = 'A';

        foreach ($row7 as $row) {
            $sheet7->setCellValue($col.'4', $row);
            $sheet7->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Job Experience ####

        //### Emergency Contact ####

        $sheet8 = new Worksheet($spreadsheet, 'Emergency Contact');
        $spreadsheet->addSheet($sheet8);
        $spreadsheet->setActiveSheetIndexByName('Emergency Contact');

        $row8 = [
            'id',
            'nama_kontak',
            'relasi_kontak',
            'nomor_kontak',
        ];

        $col = 'A';

        foreach ($row8 as $row) {
            $sheet8->setCellValue($col.'3', $row);
            $sheet8->getStyle($col.'3')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Emergency Contact ####

        //### POH ####

        $sheet9 = new Worksheet($spreadsheet, 'POH');
        $spreadsheet->addSheet($sheet9);
        $spreadsheet->setActiveSheetIndexByName('POH');

        $sheet9->setCellValue('A1', 'Catatan :');
        $sheet9->setCellValue('A2', 'tanggal_efektif dan tanggal_inaktif harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet9->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row9 = [
            'id',
            'kode_provinsi',
            'tanggal_efektif',
            'deskripsi',
        ];

        $col = 'A';

        foreach ($row9 as $row) {
            $sheet9->setCellValue($col.'4', $row);
            $sheet9->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### POH ####

        //### Bank Account ####

        $sheet10 = new Worksheet($spreadsheet, 'Bank Account');
        $spreadsheet->addSheet($sheet10);
        $spreadsheet->setActiveSheetIndexByName('Bank Account');

        $sheet10->setCellValue('A1', 'Catatan :');
        $sheet10->setCellValue('A2', 'tipe_akun TAB/CASH');

        $sheet10->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row10 = [
            'id',
            'kode_bank',
            'nomor_akun',
            'atas_nama',
            'tipe_akun',
            'nomor_akun_bank',
        ];

        $col = 'A';

        foreach ($row10 as $row) {
            $sheet10->setCellValue($col.'4', $row);
            $sheet10->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Bank Account ####

        //### PPH-21 Status ####

        $sheet11 = new Worksheet($spreadsheet, 'PPH-21 Status');
        $spreadsheet->addSheet($sheet11);
        $spreadsheet->setActiveSheetIndexByName('PPH-21 Status');

        $sheet11->setCellValue('A1', 'Catatan :');
        $sheet11->setCellValue('A2', 'tanggal_awal harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet11->setCellValue('A3', 'ktp_as_npwp dan link_to_payroll diisi yes/no');

        $sheet11->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row11 = [
            'id',
            'kode_kpp',
            'id_pph_template',
            'kode_ptkp',
            'tanggal_awal',
            'ktp_as_npwp',
            'nomor_npwp',
            'alamat_npwp',
            'link_to_payroll',
        ];

        $col = 'A';

        foreach ($row11 as $row) {
            $sheet11->setCellValue($col.'5', $row);
            $sheet11->getStyle($col.'5')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### PPH-21 Status ####

        //### Salary ####

        $sheet12 = new Worksheet($spreadsheet, 'Salary');
        $spreadsheet->addSheet($sheet12);
        $spreadsheet->setActiveSheetIndexByName('Salary');

        $sheet12->setCellValue('A1', 'Catatan :');
        $sheet12->setCellValue('A2', 'tanggal_inaktif harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet12->setCellValue('A3', 'is_bpjs_tk dan is_bpjs_kes diisi dengan yes/no sesuai dengan keterlibatan komponen gaji pada pengurangan bpjs');

        $sheet12->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row12 = [
            'id',
            'nomor_surat',
            'kode_template_gaji',
            'kode_komponen_gaji',
            'prorate',
            'deskripsi',
            'upah',
        ];

        $col = 'A';

        foreach ($row12 as $row) {
            $sheet12->setCellValue($col.'5', $row);
            $sheet12->getStyle($col.'5')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Salary ####

        //### BPJS TK ####

        $sheet13 = new Worksheet($spreadsheet, 'BPJS TK');
        $spreadsheet->addSheet($sheet13);
        $spreadsheet->setActiveSheetIndexByName('BPJS TK');

        $sheet13->setCellValue('A1', 'Catatan :');
        $sheet13->setCellValue('A2', 'tanggal_membership harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet13->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row13 = [
            'id',
            'kode_npp',
            'nomor_member',
            'kode_bpjs',
            'tanggal_membership',
        ];

        $col = 'A';

        foreach ($row13 as $row) {
            $sheet13->setCellValue($col.'4', $row);
            $sheet13->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### BPJS TK ####

        //### BPJS Kesehatan ####

        $sheet14 = new Worksheet($spreadsheet, 'BPJS Kesehatan');
        $spreadsheet->addSheet($sheet14);
        $spreadsheet->setActiveSheetIndexByName('BPJS Kesehatan');

        $sheet14->setCellValue('A1', 'Catatan :');
        $sheet14->setCellValue('A2', 'tanggal_membership harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet14->setCellValue('A3', 'additional_family_1 sampai additional_family_5 (opsional) diisi dengan nama lengkap anggota keluarga yang sama dengan kolom nama di sheet Family');

        $sheet14->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row14 = [
            'id',
            'kode_npp',
            'nomor_member',
            'kode_bpjs',
            'tanggal_membership',
            'additional_family_1',
            'additional_family_2',
            'additional_family_3',
            'additional_family_4',
            'additional_family_5',
        ];

        $col = 'A';

        foreach ($row14 as $row) {
            $sheet14->setCellValue($col.'4', $row);
            $sheet14->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### BPJS Kesehatan ####

        //### Last SPT Income ####
        $sheet15 = new Worksheet($spreadsheet, 'Last SPT Income');

        $spreadsheet->addSheet($sheet15);
        $spreadsheet->setActiveSheetIndexByName('Last SPT Income');

        $sheet15->setCellValue('A1', 'Catatan :');
        $sheet15->setCellValue('A2', 'spt_process harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet15->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row15 = [
            'id',
            'spt_process',
            'spt13',
            'spt18',
        ];

        $col = 'A';

        foreach ($row15 as $row) {
            $sheet15->setCellValue($col.'4', $row);
            $sheet15->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        //### Last SPT Income ####

        $spreadsheet->setActiveSheetIndexByName('Employee Profile');

        $writer = new Xlsx($spreadsheet);
        ob_start();
        // Storage::disk('public')->path('test.xlsx') untuk save di local dulu
        // php://output untuk dikirim ke api
        $writer->save('php://output');
        $excelContent = ob_get_clean();
        $base64ExcelContent = base64_encode($excelContent);

        $res['file'] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    //# Same SO check as approve_employee, for the import preview and form stage 1: the position (department + physical location + posisi)
    //# must have an SO detail with a free slot on the start date. Result: the error message, null when it has a slot or the position / start date
    //# is not complete or not valid yet (those have their own errors). $nik_rehire is the old NIK of a rehire, not counted as filling a slot
    private function new_employee_so_error(mixed $kode_department, mixed $kode_lokasi_fisik, mixed $kode_posisi, mixed $tanggal_awal, mixed $nik_rehire = null): ?string
    {
        foreach ([$kode_department, $kode_lokasi_fisik, $kode_posisi, $tanggal_awal] as $value) {
            if (! is_scalar($value) || trim((string) $value) === '') {
                return null;
            }
        }

        $tanggal = $this->normalizeDate($tanggal_awal);
        if (! $tanggal) {
            return null;
        }

        $trn_department = TrnDepartmentModel::where('kode_department', $kode_department)->where('kode_lokasi', $kode_lokasi_fisik)->first();
        $trn_posisi = isset($trn_department) ? TrnPosisiModel::where('id_trn_department', $trn_department->id)->where('kode_posisi', $kode_posisi)->first() : null;
        if (! isset($trn_posisi)) {
            return null;
        }

        $nik_rehire = is_scalar($nik_rehire) && (string) $nik_rehire !== '' ? (string) $nik_rehire : null;
        if ($this->so_detail_tersedia($trn_posisi->id, $tanggal, $nik_rehire) === null) {
            return 'SO is not available for position '.$kode_posisi.' on '.$tanggal;
        }

        return null;
    }

    //# SO detail dengan posisi tersebut yang aktif di $tanggal dan masih ada slot (karyawan aktif < budget), null kalau tidak ada
    //# $nik_dikecualikan tidak dihitung sebagai pengisi slot (NIK lama rehire / karyawan yang pindah posisi)
    private function so_detail_tersedia($id_trn_posisi, $tanggal, $nik_dikecualikan = null)
    {
        return SODetailModel::where('id_trn_posisi', $id_trn_posisi)
            ->where('start_date', '<=', $tanggal)
            ->where(function ($query) use ($tanggal) {
                $query->whereNull('end_date')->orWhere('end_date', '>=', $tanggal);
            })
            ->withCount(['trn as terisi' => function ($query) use ($tanggal, $nik_dikecualikan) {
                $query->where(function ($query) use ($tanggal) {
                    $query->whereNull('end_date')->orWhere('end_date', '>=', $tanggal);
                })->when(isset($nik_dikecualikan), function ($query) use ($nik_dikecualikan) {
                    $query->where('nik', '!=', $nik_dikecualikan);
                });
            }])
            ->orderBy('id')
            ->get()
            ->first(fn ($item) => $item->terisi < $item->budget);
    }

    //# The mappings approve_pcn needs for a PCN, checked ahead so HR hears about a gap when the PCN is saved, not on approve
    //# Same conditions and messages as approve_pcn: SO only when the position changes, BPJS / NPP / KPP / PPH only when the payroll company changes
    //# $tanggal_so = tanggal lokasi fisik (the SO move date). Returns [field => [messages]], in approve_pcn's order, empty when nothing is missing
    private function pcn_mapping_check(TrnDetailPerusahaanModel $detail_perusahaan, TrnPosisiModel $posisi_detail, mixed $kode_tingkat_jabatan, mixed $kode_tipe_karyawan,
        mixed $tanggal_efektif, mixed $tanggal_so, mixed $nik, mixed $current_id_detail_perusahaan, mixed $current_id_posisi): array
    {
        /** @var array<string, list<string>> $errors */
        $errors = [];

        if ($posisi_detail->id != $current_id_posisi && $this->so_detail_tersedia($posisi_detail->id, $tanggal_so, $nik) === null) {
            $errors['kode_posisi'][] = 'PCN cannot be approved because SO is not available for this position';
        }

        if ($detail_perusahaan->id == $current_id_detail_perusahaan) {
            return $errors;
        }

        $kode_perusahaan = $detail_perusahaan->kode_perusahaan;
        $kode_lokasi = $detail_perusahaan->kode_lokasi;

        $npp_bpjs_kes = NPPBPJSKesModel::where('aktif', 1)->where('kode_perusahaan', $kode_perusahaan)->whereHas('detail', function ($query) use ($kode_tingkat_jabatan) {
            $query->where('kode_tingkat_jabatan', $kode_tingkat_jabatan);
        })->first();
        if (! isset($npp_bpjs_kes)) {
            $errors['kode_tingkat_jabatan'][] = 'NPP BPJS Kesehatan not found';
        }

        $bpjs_kes = BPJSKesehatanDetailModel::where('kode_tingkat_jabatan', $kode_tingkat_jabatan)->whereHas('bpjs_kes', function ($query) {
            $query->where('aktif', 1);
        })->first();
        if (! isset($bpjs_kes)) {
            $errors['kode_tingkat_jabatan'][] = "BPJS Kesehatan mapping doesn't exists";
        }

        $npp_bpjs_tk = NPPBPJSTKModel::where('aktif', 1)->where('kode_perusahaan', $kode_perusahaan)->whereHas('detail', function ($query) use ($kode_tingkat_jabatan) {
            $query->where('kode_tingkat_jabatan', $kode_tingkat_jabatan);
        })->first();
        if (! isset($npp_bpjs_tk)) {
            $errors['kode_tingkat_jabatan'][] = 'NPP BPJS TK not found';
        }

        //# Only a BPJS TK valid on the PCN's effective date is picked
        $tanggal_bpjs_tk = $this->normalizeDate($tanggal_efektif) ?: Carbon::now()->format('Y-m-d');
        $bpjs_tk = BPJSTKDetailModel::where('id_detail_perusahaan', $detail_perusahaan->id)->where('kode_tipe_karyawan', $kode_tipe_karyawan)->whereHas('bpjs_tk', function ($query) use ($tanggal_bpjs_tk) {
            $query->where('aktif', 1)->berlaku($tanggal_bpjs_tk);
        })->first();
        if (! isset($bpjs_tk)) {
            $errors['kode_tingkat_jabatan'][] = "BPJS TK mapping doesn't exists";
        }

        if ($this->find_kpp_by_mapping($kode_perusahaan, $kode_lokasi, $kode_tingkat_jabatan) === null) {
            $errors['kode_tingkat_jabatan'][] = "KPP mapping doesn't exists";
        }

        //# The NPP BPJS Kesehatan mapping check of approve_pcn repeats the query above, so it is not run twice
        //# NPP BPJS TK is checked again with the payroll location, which the first check leaves out
        if (isset($npp_bpjs_tk) && ! NPPBPJSTKModel::where('aktif', 1)->where('kode_perusahaan', $kode_perusahaan)->whereHas('detail', function ($query) use ($kode_lokasi, $kode_tingkat_jabatan) {
            $query->where('kode_lokasi', $kode_lokasi)->where('kode_tingkat_jabatan', $kode_tingkat_jabatan);
        })->exists()) {
            $errors['kode_tingkat_jabatan'][] = "NPP BPJS TK mapping doesn't exists";
        }

        if ($this->find_pph_template_by_mapping($kode_perusahaan, $kode_lokasi, $kode_tipe_karyawan, $this->normalizeDate($tanggal_efektif) ?: null) === null) {
            $errors['kode_tipe_karyawan'][] = "Template PPH mapping doesn't exists";
        }

        return $errors;
    }

    public function delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete,
        $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete,
        $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete,
        $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete, $trn_so_delete = [], $trn_so_reset = [])
    {

        //# SO dihapus duluan karena trn_struktur_organisasi refer ke biodata
        if (! empty($trn_so_delete)) {
            TrnSOModel::whereIn('id', $trn_so_delete)->delete();
        }

        //# $trn_so_reset = [id => end_date sebelumnya], SO NIK lama rehire dikembalikan seperti semula
        foreach ($trn_so_reset as $id_so_lama => $end_date_lama) {
            TrnSOModel::where('id', $id_so_lama)->update(['end_date' => $end_date_lama]);
        }

        if (! empty($riwayat_detail_perusahaan_delete)) {
            TrnRiwayatDetailPerusahaanModel::whereIn('id', $riwayat_detail_perusahaan_delete)->delete();
        }

        if (! empty($riwayat_posisi_delete)) {
            TrnRiwayatPosisiModel::whereIn('id', $riwayat_posisi_delete)->delete();
        }

        if (! empty($riwayat_tingkat_jabatan_delete)) {
            TrnRiwayatTingkatJabatanModel::whereIn('id', $riwayat_tingkat_jabatan_delete)->delete();
        }

        if (! empty($riwayat_tipe_karyawan_delete)) {
            TrnRiwayatTipeKaryawanModel::whereIn('id', $riwayat_tipe_karyawan_delete)->delete();
        }

        if (! empty($riwayat_keluarga_delete)) {
            TrnKeluargaModel::whereIn('id', $riwayat_keluarga_delete)->delete();
        }

        if (! empty($riwayat_edukasi_delete)) {
            TrnPendidikanModel::whereIn('id', $riwayat_edukasi_delete)->delete();
        }

        if (! empty($riwayat_identitas_delete)) {
            TrnKartuTandaPengenalModel::whereIn('id', $riwayat_identitas_delete)->delete();
        }

        if (! empty($riwayat_pengalaman_delete)) {
            TrnPengalamanKerjaModel::whereIn('id', $riwayat_pengalaman_delete)->delete();
        }

        if (! empty($emergency_contact_delete)) {
            TrnEmergencyContactModel::whereIn('id', $emergency_contact_delete)->delete();
        }

        if (! empty($riwayat_poh_delete)) {
            TrnPOHModel::whereIn('id', $riwayat_poh_delete)->delete();
        }

        if (! empty($bank_karyawan_delete)) {
            TrnTabunganKaryawanModel::whereIn('id', $bank_karyawan_delete)->delete();
        }

        if (! empty($riwayat_detail_perusahaan_reset)) {
            TrnRiwayatDetailPerusahaanModel::whereIn('id', $riwayat_detail_perusahaan_reset)
                ->update(['tanggal_akhir' => '2999-12-31']);
        }

        if (! empty($riwayat_posisi_reset)) {
            TrnRiwayatPosisiModel::whereIn('id', $riwayat_posisi_reset)
                ->update(['tanggal_akhir' => '2999-12-31']);
        }

        if (! empty($riwayat_tingkat_jabatan_reset)) {
            TrnRiwayatTingkatJabatanModel::whereIn('id', $riwayat_tingkat_jabatan_reset)
                ->update(['tanggal_akhir' => '2999-12-31']);
        }

        if (! empty($riwayat_tipe_karyawan_reset)) {
            TrnRiwayatTipeKaryawanModel::whereIn('id', $riwayat_tipe_karyawan_reset)
                ->update(['tanggal_akhir' => '2999-12-31']);
        }

        if (! empty($pph_template_delete)) {
            TrnPPHTemplateModel::whereIn('id', $pph_template_delete)->delete();
        }

        if (! empty($trn_kpp_delete)) {
            TrnKPPModel::whereIn('id', $trn_kpp_delete)->delete();
        }

        if (! empty($trn_ptkp_delete)) {
            TrnPTKPModel::whereIn('id', $trn_ptkp_delete)->delete();
        }

        if (! empty($pph_status_delete)) {
            TrnPPHStatusModel::whereIn('id', $pph_status_delete)->delete();
        }

        if (! empty($salary_delete)) {
            TrnKomponenGajiModel::whereIn('id', $salary_delete)->delete();
        }

        if (! empty($salary_template_delete)) {
            TrnTemplateGajiModel::whereIn('id', $salary_template_delete)->delete();
        }

        if (! empty($bpjs_tk_delete)) {
            TrnBPJSTKModel::whereIn('id', $bpjs_tk_delete)->delete();
        }

        if (! empty($trn_bpjs_tk_delete)) {
            TrnNPPBPJSTKModel::whereIn('id', $trn_bpjs_tk_delete)->delete();
        }

        if (! empty($bpjs_kes_delete)) {
            //# Additional family points to trn_bpjs_kes (foreign key), so it goes first
            TrnBPJSKesDetailModel::whereIn('id_bpjs_kes', $bpjs_kes_delete)->delete();
            TrnBPJSKesModel::whereIn('id', $bpjs_kes_delete)->delete();
        }

        if (! empty($trn_bpjs_kes_delete)) {
            TrnNPPBPJSKesModel::whereIn('id', $trn_bpjs_kes_delete)->delete();
        }

        if (! empty($last_spt_delete)) {
            LastSPTModel::whereIn('id', $last_spt_delete)->delete();
        }

        if (! empty($biodata_delete)) {
            BiodataModel::whereIn('nik', $biodata_delete)->delete();
        }

        if (! empty($biodata_reset)) {
            BiodataModel::whereIn('nik', $biodata_reset)
                ->update([
                    'tanggal_resign' => null,
                ]);
        }
    }

    // public function new_employee(Request $request)
    // {
    //     $input = $request->all();
    //     $token = $request->bearerToken();
    //     $nik = $this->getNik($token);

    //     $nik_to_candidate_id = [];
    //     $nik_to_data = [];
    //     $perusahanan_to_data = [];

    //     $biodata_delete = [];
    //     $riwayat_detail_perusahaan_delete = [];
    //     $riwayat_posisi_delete = [];
    //     $riwayat_tingkat_jabatan_delete = [];
    //     $riwayat_tipe_karyawan_delete = [];
    //     $riwayat_keluarga_delete = [];
    //     $riwayat_edukasi_delete = [];
    //     $riwayat_identitas_delete = [];
    //     $riwayat_pengalaman_delete = [];
    //     $emergency_contact_delete = [];
    //     $riwayat_poh_delete = [];
    //     $bank_karyawan_delete = [];
    //     $pph_template_delete = [];
    //     $pph_status_delete = [];
    //     $trn_kpp_delete = [];
    //     $trn_ptkp_delete = [];
    //     $salary_delete = [];
    //     $salary_template_delete = [];
    //     $bpjs_tk_delete = [];
    //     $trn_bpjs_tk_delete = [];
    //     $bpjs_kes_delete = [];
    //     $trn_bpjs_kes_delete = [];
    //     $last_spt_delete = [];

    //     $biodata_reset = [];
    //     $riwayat_detail_perusahaan_reset = [];
    //     $riwayat_posisi_reset = [];
    //     $riwayat_tingkat_jabatan_reset = [];
    //     $riwayat_tipe_karyawan_reset = [];

    //     #### Employee Profile ####

    //     try {

    //         $employee_profile = $input["data"]["employee_profile"];
    //         foreach ($employee_profile["data"] as $index => $ep) {

    //             ## Begin Transaction for HR Master
    //             DB::connection('hr_master_2026')->beginTransaction();

    //             if (count($ep["error"]) > 0) {
    //                 DB::connection('hr_master_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "New employee with id " . $ep["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             ## Biodata ##
    //             if (isset($ep["nik_manual"])) {
    //                 $generate_nik = [
    //                     (object)[
    //                         "nik" => $ep["nik_manual"]
    //                     ]
    //                 ];
    //             } else {
    //                 $generate_nik = DB::connection('hr_master_2026')->select("SELECT generate_nik() as nik");
    //                 if (count($generate_nik) !== 1 || !$generate_nik[0]->nik) {
    //                     DB::connection('hr_master_2026')->rollBack();
    //                     $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                     $res["message"] = "Fail generate NIK. Please contract HRIS for more information";
    //                     return $this->jsonFalse($res);
    //                 }
    //             }

    //             if ($ep["tipe_rekrut"] == "rehire") {
    //                 $biodata = BiodataModel::where('nik', $ep["nik_rehire"])->first();
    //                 if (!isset($biodata)) {
    //                     DB::connection('hr_master_2026')->rollback();
    //                     $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                     $res["message"] = "Biodata for " . $ep["nik_rehire"] . " not found";
    //                     return $this->jsonFalse($res);
    //                 }
    //                 $biodata->tanggal_resign = Carbon::now()->addDays(-1)->format('Y-m-d');
    //                 $biodata->save();
    //                 $biodata_reset[] = $biodata->nik;

    //             }
    //             $biodata = new BiodataModel();
    //             $biodata->nik = $generate_nik[0]->nik;
    //             $biodata->nama = $ep["nama"];
    //             $biodata->tanggal_bergabung = $ep["tanggal_bergabung"];
    //             $biodata->tanggal_lahir = $ep["tanggal_lahir"];
    //             $biodata->tempat_lahir = $ep["kode_kota"];
    //             $biodata->tanggal_bergabung = $ep["tanggal_bergabung"];
    //             $biodata->jenis_kelamin = $ep["jekel"];
    //             $biodata->kode_status_pernikahan = $ep["kode_status_pernikahan"];
    //             $biodata->kode_agama = $ep["kode_agama"];
    //             $biodata->kode_etnis = $ep["kode_etnis"];
    //             $biodata->kewarganegaraan = $ep["kode_negara"];
    //             $biodata->created_by = $nik;
    //             $biodata->updated_by = $nik;
    //             $biodata->save();
    //             $biodata_delete[] = $biodata->nik;

    //             DB::connection('hr_master_2026')->commit();

    //             $nik_to_candidate_id[$ep["id"]]["nik"] = $biodata->nik;
    //             $nik_to_candidate_id[$ep["id"]]["tipe_rekrut"] = $ep["tipe_rekrut"];
    //             $nik_to_candidate_id[$ep["id"]]["nik_rehire"] = $ep["nik_rehire"];

    //             $tipe_karyawan = TipeKaryawanModel::where('kode', $ep["kode_tipe_karyawan"])->first();

    //             ## Begin Transaction for HR Transaction
    //             DB::connection('hr_transaksi_2026')->beginTransaction();
    //             ## Riwayat Detail Perusahaan ##
    //             if ($ep["tipe_rekrut"] == "rehire") {
    //                 $riwayat_detail_perusahaan = TrnRiwayatDetailPerusahaanModel::where('nik', $ep["nik_rehire"])->where(function ($query) use ($ep) {
    //                     $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
    //                 })->orderBy('id', 'desc')->first();
    //                 if (!isset($riwayat_detail_perusahaan)) {
    //                     DB::connection('hr_transaksi_2026')->rollback();
    //                     $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                     $res["message"] = "Detail company history for " . $ep["nik_rehire"] . " not found";
    //                     return $this->jsonFalse($res);
    //                 }
    //                 $riwayat_detail_perusahaan->tanggal_akhir = Carbon::parse($ep["tanggal_awal"])->addDays(-1)->format('Y-m-d');
    //                 $riwayat_detail_perusahaan->save();
    //                 $riwayat_detail_perusahaan_reset[] = $riwayat_detail_perusahaan->id;
    //             }
    //             $riwayat_detail_perusahaan = new TrnRiwayatDetailPerusahaanModel();
    //             $riwayat_detail_perusahaan->nik = $biodata->nik;
    //             $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $ep["kode_perusahaan"])->where('kode_lokasi', $ep["kode_lokasi_payroll"])->first();
    //             $riwayat_detail_perusahaan->id_detail_perusahaan = $detail_perusahaan->id;
    //             $riwayat_detail_perusahaan->tanggal_awal = $ep["tanggal_awal"];
    //             $riwayat_detail_perusahaan->tanggal_akhir = "2999-12-31";
    //             // $riwayat_detail_perusahaan->tanggal_akhir_kontrak = isset($ep["tanggal_akhir"]) && $tipe_karyawan->bulan > 0 ? $ep["tanggal_akhir"] : null;
    //             $riwayat_detail_perusahaan->created_by = $nik;
    //             $riwayat_detail_perusahaan->updated_by = $nik;
    //             $riwayat_detail_perusahaan->save();
    //             $riwayat_detail_perusahaan_delete[] = $riwayat_detail_perusahaan->id;

    //             ## Riwayat Posisi
    //             if ($ep["tipe_rekrut"] == "rehire") {
    //                 $riwayat_posisi = TrnRiwayatPosisiModel::where('nik', $ep["nik_rehire"])->where(function ($query) {
    //                     $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
    //                 })->orderBy('id', 'desc')->first();
    //                 if (!isset($riwayat_posisi)) {
    //                     DB::connection('hr_transaksi_2026')->rollback();
    //                     $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                     $res["message"] = "Position history for " . $ep["nik_rehire"] . " not found";
    //                     return $this->jsonFalse($res);
    //                 }
    //                 $riwayat_posisi->tanggal_akhir = Carbon::parse($ep["tanggal_awal"])->addDays(-1)->format('Y-m-d');
    //                 $riwayat_posisi->save();
    //                 $riwayat_posisi_reset[] = $riwayat_posisi->id;
    //             }
    //             $riwayat_posisi = new TrnRiwayatPosisiModel();
    //             $riwayat_posisi->nik = $biodata->nik;
    //             $trn_department = TrnDepartmentModel::where('kode_department', $ep["kode_department"])->where('kode_lokasi', $ep["kode_lokasi_fisik"])->first();
    //             $trn_posisi = TrnPosisiModel::where('id_trn_department', $trn_department->id)->where('kode_posisi', $ep["kode_posisi"])->first();
    //             $riwayat_posisi->id_posisi = $trn_posisi->id;
    //             $riwayat_posisi->tanggal_awal = $ep["tanggal_awal"];
    //             $riwayat_posisi->tanggal_akhir = "2999-12-31";
    //             // $riwayat_posisi->tanggal_akhir_kontrak = isset($ep["tanggal_akhir"]) && $tipe_karyawan->bulan > 0 ? $ep["tanggal_akhir"] : null;
    //             $riwayat_posisi->created_by = $nik;
    //             $riwayat_posisi->updated_by = $nik;
    //             $riwayat_posisi->save();
    //             $riwayat_posisi_delete[] = $riwayat_posisi->id;

    //             ## Riwayat Tingkat Jabatan
    //             if ($ep["tipe_rekrut"] == "rehire") {
    //                 $riwayat_tingkat_jabatan = TrnRiwayatTingkatJabatanModel::where('nik', $ep["nik_rehire"])->where(function ($query) {
    //                     $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
    //                 })->orderBy('id', 'desc')->first();
    //                 if (!isset($riwayat_tingkat_jabatan)) {
    //                     DB::connection('hr_transaksi_2026')->rollback();
    //                     $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                     $res["message"] = "Job level history for " . $ep["nik_rehire"] . " not found";
    //                     return $this->jsonFalse($res);
    //                 }
    //                 $riwayat_tingkat_jabatan->tanggal_akhir = Carbon::parse($ep["tanggal_awal"])->addDays(-1)->format('Y-m-d');
    //                 $riwayat_tingkat_jabatan->save();
    //                 $riwayat_tingkat_jabatan_reset[] = $riwayat_tingkat_jabatan->id;
    //             }
    //             $riwayat_tingkat_jabatan = new TrnRiwayatTingkatJabatanModel();
    //             $riwayat_tingkat_jabatan->nik = $biodata->nik;
    //             $tingkat_jabatan = TingkatJabatanModel::where('kode', $ep["kode_tingkat_jabatan"])->first();
    //             $riwayat_tingkat_jabatan->kode_tingkat_jabatan = $tingkat_jabatan->kode;
    //             $riwayat_tingkat_jabatan->tanggal_awal = $ep["tanggal_awal"];
    //             $riwayat_tingkat_jabatan->tanggal_akhir = "2999-12-31";
    //             // $riwayat_tingkat_jabatan->tanggal_akhir_kontrak = isset($ep["tanggal_akhir"]) && $tipe_karyawan->bulan > 0 ? $ep["tanggal_akhir"] : null;
    //             $riwayat_tingkat_jabatan->created_by = $nik;
    //             $riwayat_tingkat_jabatan->updated_by = $nik;
    //             $riwayat_tingkat_jabatan->save();
    //             $riwayat_tingkat_jabatan_delete[] = $riwayat_tingkat_jabatan->id;

    //             ## Riwayat Tipe Karyawan
    //             if ($ep["tipe_rekrut"] == "rehire") {
    //                 $riwayat_tipe_karyawan = TrnRiwayatTipeKaryawanModel::where('nik', $ep["nik_rehire"])->where(function ($query) {
    //                     $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
    //                 })->orderBy('id', 'desc')->first();
    //                 if (!isset($riwayat_tipe_karyawan)) {
    //                     DB::connection('hr_transaksi_2026')->rollback();
    //                     $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                     $res["message"] = "Employee type history for " . $ep["nik_rehire"] . " not found";
    //                     return $this->jsonFalse($res);
    //                 }
    //                 $riwayat_tipe_karyawan->tanggal_akhir = Carbon::parse($ep["tanggal_awal"])->addDays(-1)->format('Y-m-d');
    //                 $riwayat_tipe_karyawan->save();
    //                 $riwayat_tipe_karyawan_reset[] = $riwayat_tipe_karyawan->id;
    //             }
    //             $riwayat_tipe_karyawan = new TrnRiwayatTipeKaryawanModel();
    //             $riwayat_tipe_karyawan->nik = $biodata->nik;
    //             $tipe_karyawan = TipeKaryawanModel::where('kode', $ep["kode_tipe_karyawan"])->first();
    //             $riwayat_tipe_karyawan->kode_tipe_karyawan = $tipe_karyawan->kode;
    //             $riwayat_tipe_karyawan->tanggal_awal = $ep["tanggal_awal"];
    //             $riwayat_tipe_karyawan->tanggal_akhir = "2999-12-31";
    //             $riwayat_tipe_karyawan->tanggal_akhir_kontrak = isset($ep["tanggal_akhir"]) && $tipe_karyawan->bulan > 0 ? $ep["tanggal_akhir"] : null;
    //             $riwayat_tipe_karyawan->created_by = $nik;
    //             $riwayat_tipe_karyawan->updated_by = $nik;
    //             $riwayat_tipe_karyawan->save();
    //             $riwayat_tipe_karyawan_delete[] = $riwayat_tipe_karyawan->id;

    //             $perusahaan = PerusahaanModel::where('kode', $ep["kode_perusahaan"])->first();

    //             $nik_to_data[$biodata->nik] = [
    //                 "inisial_perusahaan" => $perusahaan->inisial,
    //                 "nomor_surat" => null,
    //             ];

    //             DB::connection('hr_transaksi_2026')->commit();
    //         }

    //         $contact_information = $input["data"]["contact_information"];
    //         foreach ($contact_information["data"] as $index => $ci) {

    //             DB::connection('hr_master_2026')->beginTransaction();

    //             if (count($ci["error"]) > 0) {
    //                 DB::connection('hr_master_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Contact information with id " . $ci["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$ci["id"]]["nik"])->first();

    //             if ($ci["tipe_kontak"] == "telepon") {
    //                 if ($ci["primary"] == "yes") {
    //                     if (isset($biodata->no_telp_01)) {
    //                         $biodata->no_telp_02 = $biodata->no_telp_01;
    //                         $biodata->no_telp_01 = $ci["kontak"];
    //                     } else {
    //                         $biodata->no_telp_01 = $ci["kontak"];
    //                     }
    //                 } else {
    //                     if (!isset($biodata->no_telp_01)) {
    //                         $biodata->no_telp_01 = $ci["kontak"];
    //                     } else if (!isset($biodata->no_telp_02)) {
    //                         $biodata->no_telp_02 = $ci["kontak"];
    //                     }
    //                 }
    //             } else if ($ci["tipe_kontak"] == "email") {
    //                 if ($ci["tipe"] == "kerja") {
    //                     if ($ci["primary"] == "yes") {
    //                         $biodata->email_kantor = $ci["kontak"];
    //                     } else {
    //                         if (!isset($biodata->email_kantor)) {
    //                             $biodata->email_kantor = $ci["kontak"];
    //                         }
    //                     }
    //                 } else if ($ci["tipe"] == "pribadi") {
    //                     if ($ci["primary"] == "no") {
    //                         $biodata->email_pribadi = $ci["kontak"];
    //                     } else {
    //                         if (!isset($biodata->email_pribadi)) {
    //                             $biodata->email_pribadi = $ci["kontak"];
    //                         }
    //                     }
    //                 }
    //             }

    //             $biodata->updated_at = Carbon::now()->format('Y-m-d');
    //             $biodata->updated_by = $nik;
    //             $biodata->save();

    //             DB::connection('hr_master_2026')->commit();
    //         }

    //         ## Alamat
    //         $address = $input["data"]["address"];
    //         foreach ($address["data"] as $index => $a) {
    //             DB::connection('hr_master_2026')->beginTransaction();

    //             if (count($a["error"]) > 0) {
    //                 DB::connection('hr_master_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Address with id " . $a["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$a["id"]]["nik"])->first();

    //             if ($a["domisili"] == "yes") {
    //                 $biodata->alamat_ktp = $a["alamat_ktp"];
    //                 $biodata->alamat_domisili = $a["alamat_ktp"];
    //             } else {
    //                 $biodata->alamat_ktp = $a["alamat_ktp"];
    //                 $biodata->alamat_domisili = $a["alamat_domisili"];
    //             }
    //             $biodata->updated_at = Carbon::now()->format("Y-m-d");
    //             $biodata->updated_by = $nik;
    //             $biodata->save();

    //             DB::connection('hr_master_2026')->commit();
    //         }

    //         ## Keluarga
    //         $family = $input["data"]["family"];
    //         foreach ($family["data"] as $index => $f) {
    //             DB::connection('hr_transaksi_2026')->beginTransaction();

    //             if (count($f["error"]) > 0) {
    //                 DB::connection('hr_transaksi_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Family relations with id " . $f["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$a["id"]]["nik"])->first();

    //             $relasi_keluarga = new TrnKeluargaModel();
    //             $relasi_keluarga->nik = $nik_to_candidate_id[$f["id"]]["nik"];
    //             $relasi_keluarga->relasi = $f["relasi"];
    //             $relasi_keluarga->nama_keluarga = $f["nama"];
    //             $relasi_keluarga->tanggal_lahir = $f["tanggal_lahir"];
    //             $relasi_keluarga->tanggal_nikah = $f["tanggal_nikah"];
    //             $relasi_keluarga->kode_status_pernikahan = $f["kode_status_pernikahan"];
    //             $relasi_keluarga->hidup = $f["masih_hidup"] == "yes" ? 1 : 0;
    //             $relasi_keluarga->jenis_kelamin = $f["jekel"];
    //             $relasi_keluarga->nik_karyawan = $f["nik_karyawan"];
    //             $relasi_keluarga->created_by = $nik;
    //             $relasi_keluarga->updated_by = $nik;
    //             $relasi_keluarga->save();
    //             $riwayat_keluarga_delete[] = $relasi_keluarga->id;

    //             DB::connection('hr_transaksi_2026')->commit();

    //         }

    //         ## Pendidikan Formal
    //         $education = $input["data"]["formal_education"];
    //         foreach ($education["data"] as $index => $e) {
    //             DB::connection('hr_transaksi_2026')->beginTransaction();

    //             if (count($e["error"]) > 0) {
    //                 DB::connection('hr_transaksi_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Education history with id " . $e["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$e["id"]]["nik"])->first();

    //             $pendidikan_formal = new TrnPendidikanModel();
    //             $pendidikan_formal->nik = $nik_to_candidate_id[$e["id"]]["nik"];
    //             $pendidikan_formal->kode_institusi = $e["kode_institusi"];
    //             $pendidikan_formal->kode_jurusan_pendidikan = $e["kode_jurusan_pendidikan"];
    //             $pendidikan_formal->tingkat_pendidikan = $e["tingkat_edukasi"];
    //             $pendidikan_formal->nama_fakultas = $e["nama_fakultas"];
    //             $pendidikan_formal->gpa_score = $e["gpa_score"];
    //             $pendidikan_formal->tahun_mulai = $e["tahun_mulai"];
    //             $pendidikan_formal->tahun_akhir = $e["tahun_akhir"];
    //             $pendidikan_formal->is_last_education = $e["edukasi_terakhir"] == "yes" ? 1 : 0;
    //             $pendidikan_formal->created_by = $nik;
    //             $pendidikan_formal->updated_by = $nik;
    //             $pendidikan_formal->save();
    //             $riwayat_edukasi_delete[] = $pendidikan_formal->id;

    //             DB::connection('hr_transaksi_2026')->commit();
    //         }

    //         ## Identity Card
    //         $identity_card = $input["data"]["identity_card"];
    //         foreach ($identity_card["data"] as $index => $ic) {
    //             DB::connection('hr_transaksi_2026')->beginTransaction();

    //             if (count($ic["error"]) > 0) {
    //                 DB::connection('hr_transaksi_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Identity card with id " . $ic["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$ic["id"]]["nik"])->first();

    //             $kartu_identitas = new TrnKartuTandaPengenalModel();
    //             $kartu_identitas->nik = $nik_to_candidate_id[$ic["id"]]["nik"];
    //             $kartu_identitas->tipe_kartu = $ic["tipe_kartu"];
    //             $kartu_identitas->nomor_kartu = $ic["nomor_kartu"];
    //             $kartu_identitas->tanggal_kadaluarsa = $ic["tanggal_kadaluarsa"];
    //             $kartu_identitas->created_by = $nik;
    //             $kartu_identitas->updated_by = $nik;
    //             $kartu_identitas->save();
    //             $riwayat_identitas_delete[] = $kartu_identitas->id;

    //             DB::connection('hr_transaksi_2026')->commit();
    //         }

    //         ## Job Experience
    //         $job_experience = $input["data"]["job_experience"];
    //         foreach ($job_experience["data"] as $index => $je) {
    //             DB::connection('hr_transaksi_2026')->beginTransaction();

    //             if (count($je["error"]) > 0) {
    //                 DB::connection('hr_transaksi_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Job experience with id " . $je["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$ic["id"]]["nik"])->first();

    //             $pengalaman_kerja = new TrnPengalamanKerjaModel();
    //             $pengalaman_kerja->nik = $nik_to_candidate_id[$je["id"]]["nik"];
    //             $pengalaman_kerja->nama_jabatan = $je["nama_jabatan"];
    //             $pengalaman_kerja->nama_perusahaan = $je["nama_perusahaan"];
    //             $pengalaman_kerja->tanggal_awal = $je["tanggal_awal"];
    //             $pengalaman_kerja->tanggal_akhir = $je["tanggal_akhir"];
    //             $pengalaman_kerja->created_by = $nik;
    //             $pengalaman_kerja->updated_by = $nik;
    //             $pengalaman_kerja->save();
    //             $riwayat_pengalaman_delete[] = $pengalaman_kerja->id;

    //             DB::connection('hr_transaksi_2026')->commit();
    //         }

    //         ## Emergency Contact
    //         $emergency_contact = $input["data"]["emergency_contact"];
    //         foreach ($emergency_contact["data"] as $index => $ec) {

    //             DB::connection('hr_master_2026')->beginTransaction();

    //             if (count($ci["error"]) > 0) {
    //                 DB::connection('hr_master_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Emergency contact with id " . $ci["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $emergency_contact = new TrnEmergencyContactModel();
    //             $emergency_contact->nik = $nik_to_candidate_id[$a["id"]]["nik"];
    //             $emergency_contact->nama = $ec["nama_kontak"];
    //             $emergency_contact->nomor = $ec["nomor_kontak"];
    //             $emergency_contact->relasi = $ec["relasi_kontak"];
    //             $emergency_contact->created_by = $nik;
    //             $emergency_contact->updated_by = $nik;
    //             $emergency_contact->save();
    //             $emergency_contact_delete[] = $emergency_contact->id;

    //             DB::connection('hr_master_2026')->commit();
    //         }

    //         ## POH
    //         $poh = $input["data"]["poh"];
    //         foreach ($poh["data"] as $index => $p) {
    //             DB::connection('hr_transaksi_2026')->beginTransaction();

    //             if (count($p["error"]) > 0) {
    //                 DB::connection('hr_transaksi_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "POH with id " . $p["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $trn_poh = new TrnPOHModel();
    //             $trn_poh->nik = $nik_to_candidate_id[$p["id"]]["nik"];
    //             $trn_poh->kode_provinsi = $p["kode_provinsi"];
    //             $trn_poh->tanggal_efektif = $p["tanggal_efektif"];
    //             $trn_poh->deskripsi = $p["deskripsi"];
    //             $trn_poh->created_by = $nik;
    //             $trn_poh->updated_by = $nik;
    //             $trn_poh->save();
    //             $riwayat_poh_delete[] = $trn_poh->id;

    //             DB::connection('hr_transaksi_2026')->commit();
    //         }

    //         ## Tabungan
    //         $tabungan = $input["data"]["bank_account"];
    //         foreach ($tabungan["data"] as $index => $tb) {
    //             DB::connection('hr_transaksi_2026')->beginTransaction();

    //             if (count($tb["error"]) > 0) {
    //                 DB::connection('hr_transaksi_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Bank account with id " . $tb["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $trn_bank_karyawan = new TrnTabunganKaryawanModel();
    //             $trn_bank_karyawan->nik = $nik_to_candidate_id[$tb["id"]]["nik"];
    //             $trn_bank_karyawan->kode_bank = $tb["kode_bank"];
    //             $trn_bank_karyawan->nomor_akun = $tb["nomor_akun"];
    //             $trn_bank_karyawan->atas_nama = $tb["atas_nama"];
    //             $trn_bank_karyawan->tipe_akun = $tb["tipe_akun"];
    //             $trn_bank_karyawan->id_bank_perusahaan = $tb["id_trn_bank_perusahaan"];
    //             $trn_bank_karyawan->created_by = $nik;
    //             $trn_bank_karyawan->updated_by = $nik;
    //             $trn_bank_karyawan->save();
    //             $bank_karyawan_delete[] = $trn_bank_karyawan->id;

    //             DB::connection('hr_transaksi_2026')->commit();
    //         }

    //         ## PPH-21 Status
    //         $pph_status = $input["data"]["pph_status"];
    //         foreach ($pph_status["data"] as $index => $ps) {
    //             DB::connection('payroll_2026')->beginTransaction();

    //             if (count($ps["error"]) > 0) {
    //                 DB::connection('payroll_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "PPH Status with id " . $ps["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $trn_template_pph = new TrnPPHTemplateModel();
    //             $trn_template_pph->nik = $nik_to_candidate_id[$ps["id"]]["nik"];
    //             $trn_template_pph->id_template_pph = $ps["id_pph_template"];
    //             $trn_template_pph->tanggal_efektif = $ps["tanggal_awal"];
    //             $trn_template_pph->created_by = $nik;
    //             $trn_template_pph->updated_by = $nik;
    //             $trn_template_pph->save();
    //             $pph_template_delete[] = $trn_template_pph->id;

    //             $status_pph = new TrnPPHStatusModel();
    //             $status_pph->nik = $nik_to_candidate_id[$ps["id"]]["nik"];
    //             // $status_pph->kode_kpp = $ps["kode_kpp"];
    //             $status_pph->id_pph_template = $ps["id_pph_template"];
    //             $status_pph->tanggal_awal = $ps["tanggal_awal"];
    //             $status_pph->tanggal_akhir = "2999-12-31";
    //             $status_pph->ktp_as_npwp = $ps["ktp_as_npwp"] == "yes" ? 1 : 0;
    //             $status_pph->link_to_payroll = $ps["link_to_payroll"] == "yes" ? 1 : 0;
    //             $status_pph->created_by = $nik;
    //             $status_pph->updated_by = $nik;
    //             $status_pph->save();
    //             $pph_status_delete[] = $status_pph->id;

    //             $trn_kpp = new TrnKPPModel();
    //             $trn_kpp->nik = $nik_to_candidate_id[$ps["id"]]["nik"];
    //             $trn_kpp->kode_kpp = $ps["kode_kpp"];
    //             $trn_kpp->tanggal_awal = $ps["tanggal_awal"];
    //             $trn_kpp->created_by = $nik;
    //             $trn_kpp->updated_by = $nik;
    //             $trn_kpp->save();
    //             $trn_kpp_delete[] = $trn_kpp->id;

    //             $trn_ptkp = new TrnPTKPModel();
    //             $trn_ptkp->nik = $nik_to_candidate_id[$ps["id"]]["nik"];
    //             $trn_ptkp->kode_tipe_ptkp = $ps["kode_ptkp"];
    //             $trn_ptkp->tanggal_awal = $ps["tanggal_awal"];
    //             $trn_ptkp->created_by = $nik;
    //             $trn_ptkp->updated_by = $nik;
    //             $trn_ptkp->save();
    //             $trn_ptkp_delete[] = $trn_ptkp->id;

    //             DB::connection('payroll_2026')->commit();

    //             DB::connection('hr_master_2026')->beginTransaction();

    //             $biodata = BiodataModel::where('nik', $nik_to_candidate_id[$ps["id"]]["nik"])->first();
    //             if (!isset($biodata)) {
    //                 DB::connection('hr_master_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "PPH Status NPWP with id " . $ps["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $biodata->nomor_npwp = $ps["nomor_npwp"];
    //             $biodata->alamat_npwp = $ps["alamat_npwp"];
    //             $biodata->updated_at = Carbon::now()->format('Y-m-d');
    //             $biodata->updated_by = $nik;
    //             $biodata->save();

    //             DB::connection('hr_master_2026')->commit();
    //         }

    //         $salary_template_checker = [];

    //         ## Salary
    //         $salary = $input["data"]["salary"];
    //         foreach ($salary["data"] as $index => $sl) {
    //             DB::connection('payroll_2026')->beginTransaction();

    //             if (count($sl["error"]) > 0) {
    //                 DB::connection('payroll_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Bank account with id " . $sl["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $template_detail = TemplateGajiDetailModel::where('kode_template_gaji', $sl["kode_template_gaji"])->where('kode_komponen_gaji', $sl["kode_komponen_gaji"])->first();

    //             $insert_salary_checker = false;
    //             if (!isset($salary_template_checker[$nik_to_candidate_id[$sl["id"]]["nik"]])) {
    //                 $trn_template_gaji = new TrnTemplateGajiModel();
    //                 $trn_template_gaji->nik = $nik_to_candidate_id[$sl["id"]]["nik"];
    //                 $trn_template_gaji->kode_template_gaji = $sl["kode_template_gaji"];
    //                 $trn_template_gaji->tanggal_efektif = $sl["tanggal_efektif"];
    //                 $trn_template_gaji->created_by = $nik;
    //                 $trn_template_gaji->updated_by = $nik;
    //                 $trn_template_gaji->save();
    //                 $salary_template_delete[] = $trn_template_gaji->id;
    //                 $salary_template_checker[$nik_to_candidate_id[$sl["id"]]["nik"]] = $trn_template_gaji;
    //                 $insert_salary_checker = true;
    //             } else {
    //                 $trn_template_gaji = $salary_template_checker[$nik_to_candidate_id[$sl["id"]]["nik"]];
    //             }

    //             if (!isset($nomor_surat)) {
    //                 $curr_date = Carbon::now();

    //                 if (isset($perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]]) && isset($perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year]) && isset($perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month])) {
    //                     $nomor_surat = str_pad(((int)$perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month]) + 1, 6, '0', STR_PAD_LEFT);
    //                     $perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month] = $nomor_surat;
    //                     $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["nomor_surat"] = $nomor_surat;
    //                 } else {
    //                     $nomor_surat = $this->generate_nomor_surat($curr_date->year . "/" . str_pad($curr_date->month, 2, '0', STR_PAD_LEFT) . "/" . $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"] . "/", [new TrnKomponenGajiModel()]);
    //                     $perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month] = $nomor_surat;
    //                     $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["nomor_surat"] = $nomor_surat;
    //                 }
    //             }

    //             // if ($insert_salary_checker) {
    //             //     $trn_template_gaji_insert = TemplateGajiModel::with('detail')->where('kode', $trn_template_gaji->kode_template_gaji)->first();

    //             //     foreach ($trn_template_gaji_insert->detail as $indexx => $detail) {

    //             //         $nomor_surat = $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["nomor_surat"];

    //             //         if (!isset($nomor_surat)) {
    //             //             $curr_date = Carbon::now();

    //             //             if (isset($perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]]) && isset($perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year]) && isset($perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month])) {
    //             //                 $nomor_surat = str_pad(((int) $perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month]) + 1, 6, '0', STR_PAD_LEFT);
    //             //                 $perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month] = $nomor_surat;
    //             //                 $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["nomor_surat"] = $nomor_surat;
    //             //             }
    //             //             else {
    //             //                 $nomor_surat = $this->generate_nomor_surat($curr_date->year."/".str_pad($curr_date->month, 2, '0', STR_PAD_LEFT)."/".$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]."/", [new TrnKomponenGajiModel()]);
    //             //                 $perusahanan_to_data[$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]][$curr_date->year][$curr_date->month] = $nomor_surat;
    //             //                 $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["nomor_surat"] = $nomor_surat;
    //             //             }
    //             //         }

    //             //         $trn_gaji = new TrnKomponenGajiModel();
    //             //         $trn_gaji->id_trn_template_gaji = $trn_template_gaji->id;
    //             //         $trn_gaji->nomor_surat = $curr_date->year."/".str_pad($curr_date->month, 2, '0', STR_PAD_LEFT)."/".$nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"]."/".$nomor_surat;
    //             //         $trn_gaji->kode_komponen_gaji = $detail->kode_komponen_gaji;
    //             //         $trn_gaji->prorate = 1;
    //             //         $trn_gaji->tanggal_efektif = $sl["tanggal_efektif"];
    //             //         $trn_gaji->deskripsi = $sl["deskripsi"];
    //             //         $trn_gaji->upah = 0;
    //             //         $trn_gaji->sk_gaji = 0;
    //             //         $trn_gaji->created_by = $nik;
    //             //         $trn_gaji->updated_by = $nik;
    //             //         $trn_gaji->save();
    //             //         $salary_delete[] = $trn_gaji->id;
    //             //     }
    //             // }

    //             // $trn_gaji = TrnKomponenGajiModel::with('trn_template_gaji')->whereHas('trn_template_gaji', function ($query) use ($trn_template_gaji, $nik_to_candidate_id, $sl) {
    //             //     $query->where('id', $trn_template_gaji->id)->where('nik', $nik_to_candidate_id[$sl["id"]]["nik"]);
    //             // })->where('kode_komponen_gaji', $sl["kode_komponen_gaji"])->first();

    //             $trn_gaji = new TrnKomponenGajiModel();
    //             $trn_gaji->id_trn_template_gaji = $trn_template_gaji->id;
    //             $trn_gaji->nomor_surat = $curr_date->year . "/" . str_pad($curr_date->month, 2, '0', STR_PAD_LEFT) . "/" . $nik_to_data[$nik_to_candidate_id[$sl["id"]]["nik"]]["inisial_perusahaan"] . "/" . $nomor_surat;
    //             $trn_gaji->kode_komponen_gaji = $sl["kode_komponen_gaji"];
    //             $trn_gaji->prorate = $sl["prorate"] == "yes" ? 1 : 0;
    //             $trn_gaji->tanggal_efektif = $sl["tanggal_efektif"];
    //             $trn_gaji->deskripsi = $sl["deskripsi"];
    //             $trn_gaji->upah = $sl["upah"];
    //             $trn_gaji->sk_gaji = 1;
    //             $trn_gaji->updated_at = Carbon::now()->format('Y-m-d H:i:s');
    //             $trn_gaji->updated_by = $nik;
    //             $trn_gaji->save();

    //             DB::connection('payroll_2026')->commit();
    //         }

    //         ## BPJS TK
    //         $bpjs_tk = $input["data"]["bpjs_tk"];
    //         foreach ($bpjs_tk["data"] as $index => $bpjs) {
    //             DB::connection('payroll_2026')->beginTransaction();

    //             if (count($bpjs["error"]) > 0) {
    //                 DB::connection('payroll_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "BPJS TK with id " . $bpjs["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $trn_bpjs_tk = new TrnBPJSTKModel();
    //             $trn_bpjs_tk->nik = $nik_to_candidate_id[$bpjs["id"]]["nik"];
    //             $trn_bpjs_tk->nomor_member = $bpjs["nomor_member"];
    //             $trn_bpjs_tk->tanggal_membership = $bpjs["tanggal_membership"];
    //             $trn_bpjs_tk->tanggal_akhir = "2999-12-31";
    //             $trn_bpjs_tk->created_by = $nik;
    //             $trn_bpjs_tk->updated_by = $nik;
    //             $trn_bpjs_tk->save();
    //             $bpjs_tk_delete[] = $trn_bpjs_tk->id;

    //             $trn_npp_bpjs_tk = new TrnNPPBPJSTKModel();
    //             $trn_npp_bpjs_tk->nik = $nik_to_candidate_id[$bpjs["id"]]["nik"];
    //             $trn_npp_bpjs_tk->kode_bpjs = $bpjs["kode_bpjs"];
    //             $trn_npp_bpjs_tk->kode_npp = $bpjs["kode_npp"];
    //             $trn_npp_bpjs_tk->tanggal_awal = $bpjs["tanggal_membership"];
    //             $trn_npp_bpjs_tk->tanggal_akhir = "2999-12-31";
    //             $trn_npp_bpjs_tk->created_by = $nik;
    //             $trn_npp_bpjs_tk->updated_by = $nik;
    //             $trn_npp_bpjs_tk->save();
    //             $trn_bpjs_tk_delete[] = $trn_npp_bpjs_tk->id;

    //             DB::connection('payroll_2026')->commit();
    //         }

    //         ## BPJS Kes
    //         $bpjs_kes = $input["data"]["bpjs_kes"];
    //         foreach ($bpjs_kes["data"] as $index => $bpjs) {
    //             DB::connection('payroll_2026')->beginTransaction();

    //             if (count($bpjs["error"]) > 0) {
    //                 DB::connection('payroll_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Bank account with id " . $bpjs["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $trn_bpjs_kes = new TrnBPJSKesModel();
    //             $trn_bpjs_kes->nik = $nik_to_candidate_id[$bpjs["id"]]["nik"];
    //             $trn_bpjs_kes->nomor_member = $bpjs["nomor_member"];
    //             $trn_bpjs_kes->tanggal_membership = $bpjs["tanggal_membership"];
    //             $trn_bpjs_kes->tanggal_akhir = "2999-12-31";
    //             $trn_bpjs_kes->created_by = $nik;
    //             $trn_bpjs_kes->updated_by = $nik;
    //             $trn_bpjs_kes->save();
    //             $bpjs_kes_delete[] = $trn_bpjs_kes->id;

    //             $trn_npp_bpjs_kes = new TrnNPPBPJSKesModel();
    //             $trn_npp_bpjs_kes->nik = $nik_to_candidate_id[$bpjs["id"]]["nik"];
    //             $trn_npp_bpjs_kes->kode_npp = $bpjs["kode_npp"];
    //             $trn_npp_bpjs_kes->kode_bpjs = $bpjs["kode_bpjs"];
    //             $trn_npp_bpjs_kes->tanggal_awal = $bpjs["tanggal_membership"];
    //             $trn_npp_bpjs_kes->tanggal_akhir = "2999-12-31";
    //             $trn_npp_bpjs_kes->created_by = $nik;
    //             $trn_npp_bpjs_kes->updated_by = $nik;
    //             $trn_npp_bpjs_kes->save();
    //             $trn_bpjs_kes_delete[] = $trn_npp_bpjs_kes->id;

    //             DB::connection('payroll_2026')->commit();
    //         }

    //         ## Last SPT
    //         $last_spt = $input["data"]["last_spt"];
    //         foreach ($last_spt["data"] as $index => $spt) {
    //             DB::connection('payroll_2026')->beginTransaction();

    //             if (count($spt["error"]) > 0) {
    //                 DB::connection('payroll_2026')->rollBack();
    //                 $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //                 $res["message"] = "Bank account with id " . $spt["id"] . " is in error state";
    //                 return $this->jsonFalse($res);
    //             }

    //             $lastspt = new LastSPTModel();
    //             $lastspt->nik = $nik_to_candidate_id[$spt["id"]]["nik"];
    //             $lastspt->spt_process = $spt["spt_process"];
    //             $lastspt->spt13 = $spt["spt13"];
    //             $lastspt->spt18 = $spt["spt18"];
    //             $lastspt->created_by = $nik;
    //             $lastspt->updated_by = $nik;
    //             $lastspt->save();
    //             $last_spt_delete[] = $lastspt->id;

    //             DB::connection('payroll_2026')->commit();
    //         }

    //         DB::commit();
    //     } catch (Throwable $e) {
    //         Log::error($e);
    //         DB::connection('hr_master_2026')->rollback();
    //         DB::connection('hr_transaksi_2026')->rollback();
    //         DB::connection('payroll_2026')->rollback();
    //         $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete);
    //         $res["message"] = "There is an error inputting new employee";
    //         $this->jsonFalse($res);
    //     }

    //     $res["message"] = "Save new employee successful";
    //     $this->jsonTrue($res);

    //     #### Employee Profile ####
    // }

    //# $with_row_id: keep the id of a saved row as row_id (the edit uses it), the validation stages do not ask for it so their rows stay the same
    private function normalize_new_employee_form($input, $template, bool $with_row_id = false)
    {
        $form = [];
        foreach ($template as $key => $headers) {
            $rows = isset($input[$key]) && is_array($input[$key]) ? $input[$key] : [];
            if (! empty($rows) && ! array_is_list($rows)) {
                $rows = [$rows];
            }

            $form[$key] = [];
            foreach ($rows as $row) {
                $normalized = [];
                foreach ($headers as $header) {
                    $normalized[$header] = is_array($row) && isset($row[$header]) ? $row[$header] : null;
                }
                $normalized = $this->normalize_import_row($normalized, $key);
                //# The id of the saved row (from GET /new_employee/{id}), only the edit uses it to find the row to update. It is not a template column
                if ($with_row_id) {
                    $normalized['row_id'] = is_array($row) && isset($row['id']) && $row['id'] !== '' ? $row['id'] : null;
                }
                $form[$key][] = $normalized;
            }
        }

        return $form;
    }

    //# Rehire takes biodata from the old employee, company/position/job level/staff type too when not inputted
    private function fill_new_employee_profile($ep)
    {
        if ($ep['tipe_rekrut'] != 'rehire' || ! isset($ep['nik_rehire'])) {
            return $ep;
        }

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
            'riwayat_posisi.trn_posisi.trn_department',
            'riwayat_tingkat_jabatan.tingkat_jabatan',
            'riwayat_tipe_karyawan.tipe_karyawan',
        ])->where('nik', $ep['nik_rehire'])->first();

        if (! isset($biodata)) {
            return $ep;
        }

        $ep['nama'] = $ep['nama'] ?? $biodata->nama;
        $ep['jekel'] = $biodata->jenis_kelamin;
        $ep['kode_status_pernikahan'] = $biodata->kode_status_pernikahan;
        $ep['tanggal_lahir'] = $biodata->tanggal_lahir;
        $ep['kode_kota'] = $biodata->tempat_lahir;
        $ep['kode_agama'] = $biodata->kode_agama;
        $ep['kode_negara'] = $biodata->kewarganegaraan;
        $ep['kode_perusahaan'] = $ep['kode_perusahaan'] ?? $biodata->riwayat_detail_perusahaan?->detail_perusahaan?->kode_perusahaan;
        $ep['kode_lokasi_payroll'] = $ep['kode_lokasi_payroll'] ?? $biodata->riwayat_detail_perusahaan?->detail_perusahaan?->kode_lokasi;
        $ep['kode_posisi'] = $ep['kode_posisi'] ?? $biodata->riwayat_posisi?->trn_posisi?->kode_posisi;
        $ep['kode_department'] = $ep['kode_department'] ?? $biodata->riwayat_posisi?->trn_posisi?->trn_department?->kode_department;
        $ep['kode_lokasi_fisik'] = $ep['kode_lokasi_fisik'] ?? $biodata->riwayat_posisi?->trn_posisi?->trn_department?->kode_lokasi;
        $ep['kode_tingkat_jabatan'] = $ep['kode_tingkat_jabatan'] ?? $biodata->riwayat_tingkat_jabatan?->tingkat_jabatan?->kode;
        $ep['kode_tipe_karyawan'] = $ep['kode_tipe_karyawan'] ?? $biodata->riwayat_tipe_karyawan?->tipe_karyawan?->kode;

        return $ep;
    }

    public function new_employee_form_validation_stage_1(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        //# Body columns follow new_employee_template sheets, without "id" because only 1 person is inputted
        //# employee_profile is an object, other sections can be an object or a list of objects
        $template = [
            'employee_profile' => ['tipe_rekrut', 'nik_manual', 'nik_rehire', 'nama', 'tanggal_bergabung', 'jekel', 'kode_status_pernikahan', 'tanggal_lahir', 'kode_kota', 'kode_agama', 'kode_negara', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_lokasi_fisik', 'kode_department', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_tipe_karyawan', 'tanggal_awal', 'tanggal_akhir'],
            'contact_information' => ['tipe_kontak', 'tipe', 'kontak', 'primary'],
            'address' => ['alamat_domisili', 'alamat_ktp', 'domisili'],
            'family' => ['relasi', 'nama', 'tanggal_lahir', 'tanggal_nikah', 'kode_status_pernikahan', 'masih_hidup', 'jekel', 'nik_karyawan'],
            'identity_card' => ['tipe_kartu', 'nomor_kartu', 'tanggal_kadaluarsa', 'file'],
            'emergency_contact' => ['nama_kontak', 'relasi_kontak', 'nomor_kontak'],
        ];

        if (! isset($input['employee_profile']) || ! is_array($input['employee_profile']) || (array_is_list($input['employee_profile']) && count($input['employee_profile']) != 1)) {
            $res['message'] = 'Employee profile must be inputted for 1 person';
            $this->jsonFalse($res);
        }

        //# Normalize every section into a list of rows with all template columns (empty value = null, same as empty excel cell)
        $form = $this->normalize_new_employee_form($input, $template);

        $is_date = function ($value) {
            $d = DateTime::createFromFormat('Y-m-d', (string) $value);

            return $d !== false && $d->format('Y-m-d') == $value;
        };

        //# Errors are keyed by section, then row index, only rows that have error are returned
        $errors = [];

        //### Validation ####

        //# Employee Profile
        $ep = $form['employee_profile'][0];
        $message = [];

        if ($ep['tipe_rekrut'] != 'new_hire' && $ep['tipe_rekrut'] != 'rehire') {
            $message[] = 'Recruit type between new_hire and rehire';
        }

        if ($ep['tipe_rekrut'] == 'rehire' && ! isset($ep['nik_rehire'])) {
            $message[] = 'Recruit type of rehire must have rehire NIK';
        }

        if ($ep['tipe_rekrut'] == 'new_hire') {
            if (! isset($ep['nama'])) {
                $message[] = 'Name must be inputted';
            }

            if ($ep['jekel'] != 'L' && $ep['jekel'] != 'P') {
                $message[] = 'Gender must be betweeen L and P';
            }

            if (isset($ep['tanggal_bergabung'])) {
                if (! $is_date($ep['tanggal_bergabung'])) {
                    $message[] = 'Join date has wrong format';
                }
            } else {
                $message[] = 'Join date must be inputted';
            }

            if (isset($ep['nik_manual'])) {
                $biodata_check = BiodataModel::where('nik', $ep['nik_manual'])->first();
                if (isset($biodata_check)) {
                    $message[] = 'Biodata has existed';
                }
            }

            if (isset($ep['kode_status_pernikahan'])) {
                $status_pernikahan = StatusPernikahanModel::where('kode', $ep['kode_status_pernikahan'])->first();
                if (! isset($status_pernikahan)) {
                    $message[] = 'Marriage status not found';
                }
            } else {
                $message[] = 'Marriage status must be inputted';
            }

            if (isset($ep['tanggal_lahir'])) {
                if (! $is_date($ep['tanggal_lahir'])) {
                    $message[] = 'Birth date has wrong format';
                }
            } else {
                $message[] = 'Birth date must be inputted';
            }

            if (isset($ep['kode_kota'])) {
                $kota = KotaModel::where('kode', $ep['kode_kota'])->first();
                if (! isset($kota)) {
                    $message[] = 'City not found';
                }
            } else {
                $message[] = 'City must be inputted';
            }

            if (isset($ep['kode_agama'])) {
                $agama = AgamaModel::where('kode', $ep['kode_agama'])->first();
                if (! isset($agama)) {
                    $message[] = 'Religion not found';
                }
            } else {
                $message[] = 'Religion must be inputted';
            }

            if (isset($ep['kode_negara'])) {
                $negara = NegaraModel::where('kode', $ep['kode_negara'])->first();
                if (! isset($negara)) {
                    $message[] = 'Country not found';
                }
            } else {
                $message[] = 'Country must be inputted';
            }

            if (isset($ep['kode_perusahaan'])) {
                $perusahaan = PerusahaanModel::where('kode', $ep['kode_perusahaan'])->first();
                if (! isset($perusahaan)) {
                    $message[] = 'Company not found';
                }
            } else {
                $message[] = 'Company must be inputted';
            }

            if (isset($ep['kode_lokasi_payroll'])) {
                $lokasi_payroll = LokasiModel::where('kode', $ep['kode_lokasi_payroll'])->first();
                if (! isset($lokasi_payroll)) {
                    $message[] = 'Payroll Location not found';
                }
            } else {
                $message[] = 'Payroll Location must be inputted';
            }

            if (isset($ep['kode_lokasi_payroll']) && isset($ep['kode_perusahaan'])) {
                $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $ep['kode_perusahaan'])->where('kode_lokasi', $ep['kode_lokasi_payroll'])->first();
                if (! isset($detail_perusahaan)) {
                    $message[] = 'Company detail not found';
                }
            } else {
                $message[] = 'Company detail not found';
            }

            if (isset($ep['kode_lokasi_fisik'])) {
                $lokasi_fisik = LokasiModel::where('kode', $ep['kode_lokasi_fisik'])->first();
                if (! isset($lokasi_fisik)) {
                    $message[] = 'Effective location not found';
                }
            } else {
                $message[] = 'Effective location must be inputted';
            }

            if (isset($ep['kode_department'])) {
                $department = DepartmentModel::where('kode', $ep['kode_department'])->first();
                if (! isset($department)) {
                    $message[] = 'Department not found';
                }
            } else {
                $message[] = 'Department must be inputted';
            }

            $department_detail = null;
            if (isset($ep['kode_department']) && isset($ep['kode_lokasi_fisik'])) {
                $department_detail = TrnDepartmentModel::where('kode_department', $ep['kode_department'])->where('kode_lokasi', $ep['kode_lokasi_fisik'])->first();
                if (! isset($department_detail)) {
                    $message[] = 'Department detail not found';
                }
            } else {
                $message[] = 'Department detail not found';
            }

            if (isset($ep['kode_posisi'])) {
                $posisi = PosisiModel::where('kode', $ep['kode_posisi'])->first();
                if (! isset($posisi)) {
                    $message[] = 'Position not found';
                }
            } else {
                $message[] = 'Position must be inputted';
            }

            if (isset($ep['kode_posisi']) && isset($department_detail)) {
                $posisi_detail = TrnPosisiModel::where('id_trn_department', $department_detail->id)->where('kode_posisi', $ep['kode_posisi'])->first();
                if (! isset($posisi_detail)) {
                    $message[] = 'Position detail not found';
                }
            } else {
                $message[] = 'Position detail not found';
            }

            if (isset($ep['kode_tingkat_jabatan'])) {
                $tingkat_jabatan = TingkatJabatanModel::where('kode', $ep['kode_tingkat_jabatan'])->first();
                if (! isset($tingkat_jabatan)) {
                    $message[] = 'Job level not found';
                }
            } else {
                $message[] = 'Job level must be inputted';
            }

            if (isset($ep['kode_tipe_karyawan'])) {
                $tipe_karyawan = TipeKaryawanModel::where('kode', $ep['kode_tipe_karyawan'])->first();
                if (! isset($tipe_karyawan)) {
                    $message[] = 'Staff type not found';
                }
            } else {
                $message[] = 'Staff type must be inputted';
            }

            if (! isset($ep['tanggal_akhir']) && $ep['kode_tipe_karyawan'] == 'CON') {
                $message[] = 'End date must be inputted';
            } elseif (isset($ep['tanggal_akhir']) && $ep['kode_tipe_karyawan'] == 'CON' && ! $is_date($ep['tanggal_akhir'])) {
                $message[] = 'End date has wrong format';
            }
        } elseif ($ep['tipe_rekrut'] == 'rehire' && isset($ep['nik_rehire'])) {
            $biodata = BiodataModel::where('nik', $ep['nik_rehire'])->first();
            if (! isset($biodata)) {
                $message[] = 'Rehiring biodata not found';
            }
        }

        if (isset($ep['tanggal_awal'])) {
            if (! $is_date($ep['tanggal_awal'])) {
                $message[] = 'Start date has wrong format';
            }
        } else {
            $message[] = 'Start date must be inputted';
        }

        if ($ep['tipe_rekrut'] == 'new_hire') {
            $start_date_error = $this->start_date_before_join_error($ep['tanggal_bergabung'] ?? null, $ep['tanggal_awal'] ?? null);
            if (isset($start_date_error)) {
                $message[] = $start_date_error;
            }
        }

        //# Same SO check as approve_employee, so a draft that can never be approved is refused here already.
        //# Why: stage 1 holds the position, department, location and start date, which are exactly what the SO slot lookup needs.
        //# It adds a message only when those fields are complete and no slot is free; incomplete fields already have their own messages above
        //# TEMP: SO slot check disabled, new employee can be created without an SO
        // $so_error = $this->new_employee_so_error($ep['kode_department'] ?? null, $ep['kode_lokasi_fisik'] ?? null, $ep['kode_posisi'] ?? null,
        //     $ep['tanggal_awal'] ?? null, ($ep['tipe_rekrut'] ?? null) == 'rehire' ? ($ep['nik_rehire'] ?? null) : null);
        // if (isset($so_error)) {
        //     $message[] = $so_error;
        // }

        if (count($message) > 0) {
            $errors['employee_profile'] = $message;
        }

        //# Contact Information
        //# Only 1 contact per tipe_kontak + tipe (1 telepon pribadi, 1 telepon kerja, 1 email pribadi, 1 email kerja)
        /** @var array<string, bool> $ci_used */
        $ci_used = [];
        foreach ($form['contact_information'] as $index => $row) {
            $message = [];

            if (isset($row['tipe_kontak'])) {
                if ($row['tipe_kontak'] != 'telepon' && $row['tipe_kontak'] != 'email') {
                    $message[] = 'Contact type must be telepon/email';
                }
            } else {
                $message[] = 'Contact type must be inputted';
            }

            if (isset($row['tipe'])) {
                if ($row['tipe'] != 'kerja' && $row['tipe'] != 'pribadi') {
                    $message[] = 'Type must be between kerja/pribadi';
                }
            } else {
                $message[] = 'Type must be inputted';
            }

            if (! isset($row['kontak'])) {
                $message[] = 'Contact must be inputted';
            }

            if (isset($row['primary'])) {
                if ($row['primary'] != 'yes' && $row['primary'] != 'no') {
                    $message[] = 'Primary type must be between yes/no';
                }
            } else {
                $message[] = 'Primary type must be inputted';
            }

            if (in_array($row['tipe_kontak'] ?? null, ['telepon', 'email']) && in_array($row['tipe'] ?? null, ['kerja', 'pribadi'])) {
                $ci_key = $row['tipe_kontak'].'|'.$row['tipe'];
                if (isset($ci_used[$ci_key])) {
                    $message[] = 'Contact '.$row['tipe_kontak'].' '.$row['tipe'].' can only be inputted once';
                }
                $ci_used[$ci_key] = true;
            }

            if (count($message) > 0) {
                $errors['contact_information'][$index] = $message;
            }
        }

        //# Address
        foreach ($form['address'] as $index => $row) {
            $message = [];

            if (isset($row['domisili'])) {
                if ($row['domisili'] != 'yes' && $row['domisili'] != 'no') {
                    $message[] = 'Domicile must be between yes/no';
                }
            } else {
                $message[] = 'Domicile must be inputted';
            }

            if (! isset($row['alamat_ktp']) && $row['domisili'] == 'no') {
                $message[] = 'Registered address must be inserted';
            }

            //# Domicile address of domisili = yes is filled from registered address in new_employee_form
            if (! isset($row['alamat_domisili']) && $row['domisili'] != 'yes') {
                $message[] = 'Domicile address must be inputted';
            }

            if (count($message) > 0) {
                $errors['address'][$index] = $message;
            }
        }

        //# Family
        foreach ($form['family'] as $index => $row) {
            $message = [];

            if (isset($row['relasi'])) {
                if (! in_array($row['relasi'], ['ayah', 'ibu', 'suami', 'istri', 'anak'])) {
                    $message[] = 'Relation must be between ayah/ibu/suami/istri/anak';
                }
            } else {
                $message[] = 'Relation must be inserted';
            }

            if (! isset($row['nama'])) {
                $message[] = 'Name must be inserted';
            }

            if (isset($row['tanggal_lahir'])) {
                if (! $is_date($row['tanggal_lahir'])) {
                    $message[] = 'Birth date has wrong format';
                }
            } else {
                $message[] = 'Birth date must be inserted';
            }

            if (isset($row['kode_status_pernikahan'])) {
                $status_pernikahan = StatusPernikahanModel::where('kode', $row['kode_status_pernikahan'])->first();
                if (! isset($status_pernikahan)) {
                    $message[] = 'Marriage status not found';
                }
            } else {
                $message[] = 'Marriage status must be inputted';
            }

            if (isset($row['masih_hidup'])) {
                if ($row['masih_hidup'] != 'yes' && $row['masih_hidup'] != 'no') {
                    $message[] = 'Alive status must be between yes/no';
                }
            } else {
                $message[] = 'Alive status must be inserted';
            }

            if (isset($row['jekel'])) {
                if ($row['jekel'] != 'L' && $row['jekel'] != 'P') {
                    $message[] = 'Gender must be between L/P';
                }
            } else {
                $message[] = 'Gender must be inserted';
            }

            if (isset($row['nik_karyawan'])) {
                $biodata_keluarga = BiodataModel::where('nik', $row['nik_karyawan'])->first();
                if (! isset($biodata_keluarga)) {
                    $message[] = "Family biodata doesn't exists";
                }
            }

            if (count($message) > 0) {
                $errors['family'][$index] = $message;
            }
        }

        //# Identity Card
        foreach ($form['identity_card'] as $index => $row) {
            $message = [];

            if (isset($row['tipe_kartu'])) {
                if (! in_array($row['tipe_kartu'], ['Kartu Keluarga', 'KIM/KIMS', 'KITAS', 'KTP', 'Master Card', 'Paspor', 'SIM'])) {
                    $message[] = 'Card type must be between Kartu Keluarga/KIM/KIMS/KITAS/KTP/Master Card/Paspor/SIM';
                }
            } else {
                $message[] = 'Card type must be inputted';
            }

            if (! isset($row['nomor_kartu'])) {
                $message[] = 'Card number must be inputted';
            }

            ## Optional: not inputted is saved as 2999-12-31 (insert_new_employee_draft); a typed one must be a date
            if (isset($row['tanggal_kadaluarsa']) && $row['tanggal_kadaluarsa'] !== '' && ! $is_date($row['tanggal_kadaluarsa'])) {
                $message[] = 'Expired date has wrong format';
            }

            if (count($message) > 0) {
                $errors['identity_card'][$index] = $message;
            }
        }

        //# Emergency Contact
        foreach ($form['emergency_contact'] as $index => $row) {
            $message = [];

            if (! isset($row['nama_kontak'])) {
                $message[] = 'Contact name must be inputted';
            }

            if (! isset($row['relasi_kontak'])) {
                $message[] = 'Contact relation must be inputted';
            }

            if (! isset($row['nomor_kontak'])) {
                $message[] = 'Contact number must be inputted';
            }

            if (count($message) > 0) {
                $errors['emergency_contact'][$index] = $message;
            }
        }

        if (count($errors) > 0) {
            $res['message'] = 'Stage 1 data is not valid';
            $res['errors'] = $errors;

            return $this->jsonFalse($res);
        }

        $res['message'] = 'Stage 1 data is valid';

        return $this->jsonTrue($res);
    }

    public function new_employee_form_validation_stage_2(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        //# Body columns follow new_employee_template sheets, without "id" because only 1 person is inputted
        //# employee_profile is an object, other sections can be an object or a list of objects
        $template = [
            'formal_education' => ['edukasi_terakhir', 'kode_institusi', 'kode_jurusan_pendidikan', 'tingkat_edukasi', 'nama_fakultas', 'gpa_score', 'tahun_mulai', 'tahun_akhir'],
            'job_experience' => ['nama_jabatan', 'nama_perusahaan', 'tanggal_awal', 'tanggal_akhir'],
        ];

        //# Normalize every section into a list of rows with all template columns (empty value = null, same as empty excel cell)
        $form = $this->normalize_new_employee_form($input, $template);

        $is_date = function ($value) {
            $d = DateTime::createFromFormat('Y-m-d', (string) $value);

            return $d !== false && $d->format('Y-m-d') == $value;
        };

        //# Errors are keyed by section, then row index, only rows that have error are returned
        $errors = [];

        //### Validation ####

        //# Formal Education
        foreach ($form['formal_education'] as $index => $row) {
            $message = [];

            if (isset($row['edukasi_terakhir'])) {
                if ($row['edukasi_terakhir'] != 'yes' && $row['edukasi_terakhir'] != 'no') {
                    $message[] = 'Last education must be between yes/no';
                }
            } else {
                $message[] = 'Last education must be inputted';
            }

            if (isset($row['kode_institusi'])) {
                $institusi = InstitusiPendidikanModel::where('kode', $row['kode_institusi'])->first();
                if (! isset($institusi)) {
                    $message[] = 'Education institute not found';
                }
            } else {
                $message[] = 'Education institute must be inputted';
            }

            if (isset($row['kode_jurusan_pendidikan'])) {
                $jurusan_pendidikan = JurusanPendidikanModel::where('kode', $row['kode_jurusan_pendidikan'])->first();
                if (! isset($jurusan_pendidikan)) {
                    $message[] = 'Education major not found';
                }
            } else {
                $message[] = 'Education major must be inputted';
            }

            if (isset($row['tingkat_edukasi'])) {
                if (! in_array($row['tingkat_edukasi'], ['BACHELOR', 'CERTIFICATION', 'DIPLOMA', 'DOCTORAL', 'JUNIOR HIGH SCHOOL', 'MASTER', 'PRIMARY SCHOOL', 'SENIOR HIGH SCHOOL'])) {
                    $message[] = 'Education level must be between BACHELOR, CERTIFICATION, DIPLOMA, DOCTORAL, JUNIOR HIGH SCHOOL, MASTER, PRIMARY SCHOOL, SENIOR HIGH SCHOOL';
                }
            } else {
                $message[] = 'Education level must be inputted';
            }

            if (! isset($row['tahun_mulai'])) {
                $message[] = 'Start year must be inputted';
            }

            if (! isset($row['tahun_akhir'])) {
                $message[] = 'End year must be inputted';
            }

            if (count($message) > 0) {
                $errors['formal_education'][$index] = $message;
            }
        }

        //# Job Experience
        foreach ($form['job_experience'] as $index => $row) {
            $message = [];

            if (! isset($row['nama_jabatan'])) {
                $message[] = 'Job title must be inputted';
            }

            if (! isset($row['nama_perusahaan'])) {
                $message[] = 'Company name must be inputted';
            }

            if (isset($row['tanggal_awal'])) {
                if (! $is_date($row['tanggal_awal'])) {
                    $message[] = 'Start date has wrong format';
                }
            } else {
                $message[] = 'Start date must be inputted';
            }

            if (isset($row['tanggal_akhir'])) {
                if (! $is_date($row['tanggal_akhir'])) {
                    $message[] = 'End date has wrong format';
                }
            } else {
                $message[] = 'End date must be inputted';
            }

            if (count($message) > 0) {
                $errors['job_experience'][$index] = $message;
            }
        }

        if (count($errors) > 0) {
            $res['message'] = 'Stage 2 data is not valid';
            $res['errors'] = $errors;

            return $this->jsonFalse($res);
        }

        $res['message'] = 'Stage 2 data is valid';

        return $this->jsonTrue($res);
    }

    public function new_employee_form_validation_stage_3(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        //# Body columns follow new_employee_template sheets, without "id" because only 1 person is inputted
        //# employee_profile is an object, other sections can be an object or a list of objects
        $template = [
            'poh' => ['kode_provinsi', 'tanggal_efektif', 'deskripsi'],
            'bank_account' => ['kode_bank', 'nomor_akun', 'atas_nama', 'tipe_akun', 'nomor_akun_bank'],
            'pph_status' => ['kode_kpp', 'id_pph_template', 'kode_ptkp', 'tanggal_awal', 'ktp_as_npwp', 'nomor_npwp', 'alamat_npwp', 'link_to_payroll'],
            'salary' => ['nomor_surat', 'kode_template_gaji', 'kode_komponen_gaji', 'prorate', 'deskripsi', 'upah'],
            'bpjs_tk' => ['kode_npp', 'nomor_member', 'kode_bpjs', 'tanggal_membership'],
            'bpjs_kes' => ['kode_npp', 'nomor_member', 'kode_bpjs', 'tanggal_membership', 'additional_employee', 'additional_family'],
            'last_spt' => ['spt_process', 'spt13', 'spt18'],
        ];

        //# Stage 3 checks depend on employee profile (company, location, job level, staff type, start date) and address (NPWP address),
        //# so both must be sent in the body too
        if (! isset($input['employee_profile']) || ! is_array($input['employee_profile']) || (array_is_list($input['employee_profile']) && count($input['employee_profile']) != 1)) {
            $res['message'] = 'Employee profile must be inputted for 1 person';
            $this->jsonFalse($res);
        }

        //# Normalize every section into a list of rows with all template columns (empty value = null, same as empty excel cell)
        $form = $this->normalize_new_employee_form($input, $template);
        $profile = $this->normalize_new_employee_form($input, [
            'employee_profile' => ['tipe_rekrut', 'nik_manual', 'nik_rehire', 'nama', 'tanggal_bergabung', 'jekel', 'kode_status_pernikahan', 'tanggal_lahir', 'kode_kota', 'kode_agama', 'kode_negara', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_lokasi_fisik', 'kode_department', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_tipe_karyawan', 'tanggal_awal', 'tanggal_akhir'],
            'address' => ['alamat_domisili', 'alamat_ktp', 'domisili'],
        ]);

        $ep = $this->fill_new_employee_profile($profile['employee_profile'][0]);

        $alamat_ktp = null;
        foreach ($profile['address'] as $row) {
            $alamat_ktp = $row['domisili'] == 'yes' ? ($row['alamat_domisili'] ?? $row['alamat_ktp']) : $row['alamat_ktp'];
        }

        $is_date = function ($value) {
            $d = DateTime::createFromFormat('Y-m-d', (string) $value);

            return $d !== false && $d->format('Y-m-d') == $value;
        };

        //# Errors are keyed by section, then row index, only rows that have error are returned
        $errors = [];

        //### Validation ####

        //# POH
        foreach ($form['poh'] as $index => $row) {
            $message = [];

            if (isset($row['kode_provinsi'])) {
                $provinsi = ProvinsiModel::where('kode', $row['kode_provinsi'])->first();
                if (! isset($provinsi)) {
                    $message[] = 'Province not found';
                }
            } else {
                $message[] = 'Province must be inputted';
            }

            if (isset($row['tanggal_efektif'])) {
                if (! $is_date($row['tanggal_efektif'])) {
                    $message[] = 'Effective date has wrong format';
                }
            } else {
                $message[] = 'Effective date must be inputted';
            }

            if (count($message) > 0) {
                $errors['poh'][$index] = $message;
            }
        }

        //# Bank Account
        foreach ($form['bank_account'] as $index => $row) {
            $message = [];

            $message = $this->validasi_bank_account($row);

            if (isset($row['nomor_akun_bank'])) {
                $trn_bank_perusahaan = TrnBankPerusahaanModel::where('kode_perusahaan', $ep['kode_perusahaan'])->where('nomor_akun', $row['nomor_akun_bank'])->first();
                if (! isset($trn_bank_perusahaan)) {
                    $message[] = 'Company bank not found';
                }
            } elseif (isset($row['tipe_akun']) && $row['tipe_akun'] != 'CASH') {
                $message[] = 'Company bank must be inputted';
            }

            if (count($message) > 0) {
                $errors['bank_account'][$index] = $message;
            }
        }

        //# PPH 21 Status
        foreach ($form['pph_status'] as $index => $row) {
            $message = [];

            if (isset($row['kode_kpp'])) {
                $kpp = KPPModel::with('detail')->where('kode', $row['kode_kpp'])->where('aktif', 1)->first();
                if (! isset($kpp)) {
                    $message[] = 'KPP not found';
                } elseif (! isset($ep['kode_perusahaan'])) {
                    $message[] = 'Company code not found';
                } else {
                    $kpp_detail = $kpp->detail->where('kode_perusahaan', $ep['kode_perusahaan'])->where('kode_lokasi', $ep['kode_lokasi_payroll'])
                        ->where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->first();
                    if (! isset($kpp_detail)) {
                        $message[] = "KPP doesn't match with either company code, location code, or job level code";
                    }
                }
            } elseif (! isset($ep['kode_perusahaan'])) {
                $message[] = "Company code not found, KPP can't be generated";
            } elseif ($this->find_kpp_by_mapping($ep['kode_perusahaan'], $ep['kode_lokasi_payroll'], $ep['kode_tingkat_jabatan']) === null) {
                $message[] = "KPP mapping doesn't exists";
            }

            //# PPH template must be aktif and valid on the start date (filled, or from the employee's start date and cutoff)
            $tanggal_pph = ! empty($row['tanggal_awal']) ? $row['tanggal_awal'] : $this->start_date_by_cutoff($ep['tanggal_awal'] ?? null);
            if (isset($row['id_pph_template'])) {
                $pph_template_error = $this->pph_template_error($row['id_pph_template'], $tanggal_pph);
                if (isset($pph_template_error)) {
                    $message[] = $pph_template_error;
                }
            } else {
                $pph_template = $this->find_pph_template_by_mapping($ep['kode_perusahaan'], $ep['kode_lokasi_payroll'], $ep['kode_tipe_karyawan'], $tanggal_pph);

                if (! isset($pph_template)) {
                    $message[] = 'PPH Template criteria not found';
                }
            }

            if (isset($row['kode_ptkp'])) {
                $ptkp = TipePTKPModel::where('kode', $row['kode_ptkp'])->first();
                if (! isset($ptkp)) {
                    $message[] = 'PTKP not found';
                }
            } else {
                $message[] = 'PTKP must be inputted';
            }

            if (isset($row['tanggal_awal']) && $row['tanggal_awal'] !== '') {
                if (! $is_date($row['tanggal_awal'])) {
                    $message[] = 'Start date has wrong format';
                }
            } elseif ($this->start_date_by_cutoff($ep['tanggal_awal'] ?? null, $cutoff_error) === null) {
                //# Not filled is fine when new_employee_form can take it from the employee's start date and the cutoff
                $message[] = 'Start date: '.$cutoff_error;
            }

            if (isset($row['ktp_as_npwp'])) {
                if ($row['ktp_as_npwp'] != 'yes' && $row['ktp_as_npwp'] != 'no') {
                    $message[] = 'KTP as NPWP must be between yes/no';
                }
            } else {
                $message[] = 'KTP as NPWP must be inputted';
            }

            if (! isset($row['nomor_npwp']) && isset($row['ktp_as_npwp']) && $row['ktp_as_npwp'] == 'no') {
                $message[] = 'NPWP code must be inputted';
            }

            //# NPWP address is filled from registered address in new_employee_form
            if (! isset($alamat_ktp)) {
                $message[] = 'NPWP address must be inputted';
            }

            if (isset($row['link_to_payroll'])) {
                if ($row['link_to_payroll'] != 'yes' && $row['link_to_payroll'] != 'no') {
                    $message[] = 'Link to payroll must be between yes/no';
                }
            } else {
                $message[] = 'Link to payroll must be inputted';
            }

            if (count($message) > 0) {
                $errors['pph_status'][$index] = $message;
            }
        }

        //# Salary
        //# Salary by criteria components are accepted whatever their type, new_employee_form replaces their upah with the criteria upah
        $kode_kriteria = KriteriaGajiModel::kode_berlaku(
            array_map('strtoupper', array_filter(array_column($form['salary'], 'kode_komponen_gaji'), 'is_string')),
            is_string($ep['tanggal_awal'] ?? null) ? $ep['tanggal_awal'] : null
        );
        foreach ($form['salary'] as $index => $row) {
            $message = [];

            if (isset($row['kode_template_gaji'])) {
                $template_gaji = TemplateGajiModel::where('kode', $row['kode_template_gaji'])->first();
                if (! isset($template_gaji)) {
                    $message[] = 'Salary template not found';
                }
            } else {
                $message[] = 'Salary template must be inputted';
            }

            if (isset($row['kode_komponen_gaji'])) {
                $row['kode_komponen_gaji'] = strtoupper($row['kode_komponen_gaji']);
                $komponen_gaji = KomponenGajiModel::where('kode', $row['kode_komponen_gaji'])->first();
                if (! isset($komponen_gaji)) {
                    $message[] = 'Salary component not found';
                }

                if (isset($komponen_gaji)) {
                    if (! in_array($komponen_gaji->type, self::NEW_EMPLOYEE_KOMPONEN_GAJI_TYPES, true) && ! in_array($row['kode_komponen_gaji'], $kode_kriteria, true)) {
                        $message[] = 'Salary component type only between Individual, Editable, Tunjangan Prestasi or salary by criteria';
                    }
                }
            } else {
                $message[] = 'Salary component must be inputted';
            }

            if (isset($row['kode_template_gaji']) && isset($row['kode_komponen_gaji'])) {
                $template_detail = TemplateGajiDetailModel::where('kode_template_gaji', $row['kode_template_gaji'])->where('kode_komponen_gaji', $row['kode_komponen_gaji'])->first();
                if (! isset($template_detail)) {
                    $message[] = 'Salary template detail not found';
                }
            }

            if (isset($row['prorate'])) {
                if ($row['prorate'] != 'yes' && $row['prorate'] != 'no') {
                    $message[] = 'Prorate must be between yes/no';
                }
            } else {
                $message[] = 'Prorate must be inputted';
            }

            //# Effective date follow start date of employee profile
            if (! isset($ep['tanggal_awal'])) {
                $message[] = 'Effective date must be inputted';
            } elseif (! $is_date($ep['tanggal_awal'])) {
                $message[] = 'Effective date has wrong format';
            }

            if (! isset($row['upah'])) {
                $message[] = 'Salary must be inputted';
            } else {
                $umr_error = $this->umr_error($row['kode_komponen_gaji'] ?? null, $ep['kode_lokasi_fisik'] ?? null, $ep['tanggal_awal'] ?? null, $row['upah']);
                if (isset($umr_error)) {
                    $message[] = $umr_error;
                }
            }

            if (count($message) > 0) {
                $errors['salary'][$index] = $message;
            }
        }

        //# BPJS TK
        foreach ($form['bpjs_tk'] as $index => $row) {
            $message = [];
            $npp = null;

            if (isset($row['kode_npp'])) {
                $npp = NPPBPJSTKModel::with('detail')->where('kode', $row['kode_npp'])->where('aktif', 1)->first();
                if (! isset($npp)) {
                    $message[] = 'BPJS TK NPP not found';
                }
            } else {
                $npp_detail = NPPBPJSTKDetailModel::with('npp_bpjs_tk.detail')->where('kode_lokasi', $ep['kode_lokasi_payroll'])
                    ->where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])
                    ->whereHas('npp_bpjs_tk', function ($query) use ($ep) {
                        $query->where('aktif', 1)->where('kode_perusahaan', $ep['kode_perusahaan']);
                    })->first();

                if (isset($npp_detail)) {
                    $npp = $npp_detail->npp_bpjs_tk;
                } else {
                    $message[] = 'BPJS TK NPP Mapping not found';
                }
            }

            if (isset($npp)) {
                if ($npp->kode_perusahaan != $ep['kode_perusahaan']) {
                    $message[] = 'NPP BPJS TK company code mapping is not correct';
                }

                $npp_detail = $npp->detail->where('kode_lokasi', $ep['kode_lokasi_payroll'])->where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->first();
                if (! isset($npp_detail)) {
                    $message[] = 'NPP BPJS TK location and job level code mapping is not correct';
                }
            }

            $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $ep['kode_perusahaan'])->where('kode_lokasi', $ep['kode_lokasi_payroll'])->first();

            //# BPJS TK must be valid on the employee's start date, today when the start date is invalid
            $tanggal_bpjs_tk = $this->normalizeDate($ep['tanggal_awal'] ?? null) ?: Carbon::now()->format('Y-m-d');

            if (isset($row['kode_bpjs'])) {
                $bpjs = BPJSTKModel::with('bpjs_tk_detail')->where('kode', $row['kode_bpjs'])->first();
                if (! isset($bpjs)) {
                    $message[] = 'BPJS TK not found';
                } else {
                    if (! $bpjs->isBerlaku($tanggal_bpjs_tk)) {
                        $message[] = 'BPJS TK is not valid on '.$tanggal_bpjs_tk;
                    }

                    if (isset($detail_perusahaan)) {
                        $bpjs_detail = $bpjs->bpjs_tk_detail->where('id_detail_perusahaan', $detail_perusahaan->id)->where('kode_tipe_karyawan', $ep['kode_tipe_karyawan'])->first();
                        if (! isset($bpjs_detail)) {
                            $message[] = 'BPJS TK Mapping not found';
                        }
                    }
                }
            } else {
                $bpjs_detail = isset($detail_perusahaan) ? BPJSTKDetailModel::where('id_detail_perusahaan', $detail_perusahaan->id)
                    ->where('kode_tipe_karyawan', $ep['kode_tipe_karyawan'])->whereHas('bpjs_tk', function ($query) use ($tanggal_bpjs_tk) {
                        $query->where('aktif', 1)->berlaku($tanggal_bpjs_tk);
                    })->first() : null;

                if (! isset($bpjs_detail)) {
                    $message[] = 'BPJS TK Mapping not found';
                }
            }

            if (isset($row['tanggal_membership']) && $row['tanggal_membership'] !== '') {
                if (! $is_date($row['tanggal_membership'])) {
                    $message[] = 'Membership date has wrong format';
                }
            } elseif ($this->start_date_by_cutoff($ep['tanggal_awal'] ?? null, $cutoff_error) === null) {
                //# Not filled is fine when new_employee_form can take it from the employee's start date and the cutoff
                $message[] = 'Membership date: '.$cutoff_error;
            }

            if (count($message) > 0) {
                $errors['bpjs_tk'][$index] = $message;
            }
        }

        //# BPJS Kes
        foreach ($form['bpjs_kes'] as $index => $row) {
            $message = [];

            if (isset($row['kode_npp'])) {
                $npp = NPPBPJSKesModel::with('detail')->where('kode', $row['kode_npp'])->where('aktif', 1)->first();
                if (! isset($npp)) {
                    $message[] = 'BPJS Kes NPP not found';
                } else {
                    $npp_detail = $npp->detail->where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->first();
                    if (! isset($npp_detail)) {
                        $message[] = 'BPJS Kes NPP Mapping not found';
                    }
                }
            } else {
                $npp_bpjs = NPPBPJSKesDetailModel::where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->first();
                if (! isset($npp_bpjs)) {
                    $message[] = 'BPJS Kes NPP Mapping not found';
                }
            }

            if (isset($row['kode_bpjs'])) {
                $bpjs = BPJSKesehatanModel::with('bpjs_kes_detail')->where('kode', $row['kode_bpjs'])->first();
                if (! isset($bpjs)) {
                    $message[] = 'BPJS Kesehatan not found';
                } else {
                    $bpjs_detail = $bpjs->bpjs_kes_detail->where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->first();
                    if (! isset($bpjs_detail)) {
                        $message[] = 'BPJS Kesehatan Mapping not found';
                    }
                }
            } else {
                $bpjs_detail = BPJSKesehatanDetailModel::where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->whereHas('bpjs_kes', function ($query) {
                    $query->where('aktif', 1);
                })->first();
                if (! isset($bpjs_detail)) {
                    $message[] = 'BPJS Kes not found';
                }
            }

            //# Membership date follow cutoff of start date
            if (isset($ep['tanggal_awal']) && $is_date($ep['tanggal_awal'])) {
                $start_date = Carbon::parse($ep['tanggal_awal']);
                $cutoff = TrnCutoffDateModel::whereMonth('date', $start_date->month)->whereYear('date', $start_date->year)->first();

                if (! isset($cutoff)) {
                    $message[] = 'Cutoff not set for start date '.$start_date->format('Y-m-d');
                }
            } else {
                $message[] = 'Membership date must be inputted';
            }

            //# The family list is not part of stage 3, the range of the positions is checked when the form is saved (new_employee_form)
            $message = array_merge($message, $this->new_employee_additional_family_errors($row, null));

            if (count($message) > 0) {
                $errors['bpjs_kes'][$index] = $message;
            }
        }

        //# Last SPT Income
        foreach ($form['last_spt'] as $index => $row) {
            $message = [];

            if (isset($row['spt_process'])) {
                if (! $is_date($row['spt_process'])) {
                    $message[] = 'SPT Process date has wrong format';
                }
            } else {
                $message[] = 'SPT Process date must be inputted';
            }

            if (! isset($row['spt13'])) {
                $message[] = 'SPT 13 must be inputted';
            }

            if (! isset($row['spt18'])) {
                $message[] = 'SPT 18 must be inputted';
            }

            if (count($message) > 0) {
                $errors['last_spt'][$index] = $message;
            }
        }

        if (count($errors) > 0) {
            $res['message'] = 'Stage 3 data is not valid';
            $res['errors'] = $errors;

            return $this->jsonFalse($res);
        }

        $res['message'] = 'Stage 3 data is valid';

        return $this->jsonTrue($res);
    }

    public function new_employee_form(Request $request)
    {
        return $this->simpan_new_employee_form($request, null);
    }

    //# Edit a draft that is still open (not approved, not canceled). Same body as new_employee_form plus "id": the profile and every section are replaced by what is sent
    public function update_new_employee_form(Request $request): void
    {
        $id = $request->input('id');

        if (! is_numeric($id)) {
            $res['message'] = 'Id is required!';
            $this->jsonFalse($res);

            return;
        }

        $draft = TrnNewEmployeeModel::where('id', (int) $id)->first();

        if (! isset($draft)) {
            $res['message'] = 'New employee not found';
            $this->jsonFalse($res);

            return;
        }

        if (isset($draft->approved_at)) {
            $res['message'] = 'New employee has been approved, cannot be edited';
            $this->jsonFalse($res);

            return;
        }

        if (isset($draft->canceled_at)) {
            $res['message'] = 'New employee has been canceled, cannot be edited';
            $this->jsonFalse($res);

            return;
        }

        $this->simpan_new_employee_form($request, (int) $draft->id);
    }

    //# Deletes drafts from the database (the child rows go with them, foreign key ON DELETE CASCADE). An approved draft is refused, it has to be unposted first.
    //# A pending or a canceled draft can be deleted. "id" is one id or a list, each draft is handled on its own (batch, like approve_employee): data.deleted and data.failed say what happened
    public function delete_new_employee(Request $request): void
    {
        $ids = $request->input('id', []);
        $ids = array_values(array_unique(array_filter(is_array($ids) ? $ids : [$ids], function ($id) {
            return $id !== null && $id !== '';
        })));

        if (count($ids) === 0) {
            $res['message'] = 'Id is required!';
            $this->jsonFalse($res);

            return;
        }

        //# Every draft is deleted on its own, one that cannot be deleted is reported and the others still go
        /** @var array<int, mixed> $deleted */
        $deleted = [];
        /** @var array<int, array{id: mixed, message: string}> $failed */
        $failed = [];

        foreach ($ids as $id) {
            DB::beginTransaction();
            try {
                //# Locked and read inside the transaction, another user may have approved it a moment ago
                $draft = TrnNewEmployeeModel::where('id', $id)->lockForUpdate()->first();

                if (! isset($draft)) {
                    throw new Exception('New employee '.$id.' not found', 1);
                }

                if (isset($draft->approved_at)) {
                    throw new Exception('New employee '.$id.' has been approved, unposting it is needed before deleting', 1);
                }

                $draft->delete();
                DB::commit();
                $deleted[] = $id;
            } catch (Throwable $e) {
                DB::rollBack();

                if ($e instanceof Exception && $e->getCode() === 1) {
                    $failed[] = ['id' => $id, 'message' => $e->getMessage()];
                } else {
                    Log::error($e);
                    $failed[] = ['id' => $id, 'message' => 'There is an error deleting new employee '.$id];
                }
            }
        }

        $res['data'] = ['deleted' => $deleted, 'failed' => $failed];

        if (count($deleted) === 0) {
            $res['message'] = $failed[0]['message'];
            $this->jsonFalse($res);

            return;
        }

        $res['message'] = count($failed) === 0 ? 'New employee deleted successfully' : count($deleted).' of '.count($ids).' new employee deleted, see data.failed';
        $this->jsonTrue($res);
    }

    //# Shared by new_employee_form (create, $id_draft null) and update_new_employee_form (replace the draft $id_draft)
    private function simpan_new_employee_form(Request $request, ?int $id_draft): mixed
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        //# Body columns follow new_employee_template sheets, without "id" because only 1 person is inputted
        //# employee_profile is an object, other sections can be an object or a list of objects
        $template = [
            'employee_profile' => ['tipe_rekrut', 'nik_manual', 'nik_rehire', 'nama', 'tanggal_bergabung', 'jekel', 'kode_status_pernikahan', 'tanggal_lahir', 'kode_kota', 'kode_agama', 'kode_negara', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_lokasi_fisik', 'kode_department', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_tipe_karyawan', 'tanggal_awal', 'tanggal_akhir'],
            'contact_information' => ['tipe_kontak', 'tipe', 'kontak', 'primary'],
            'address' => ['alamat_domisili', 'alamat_ktp', 'domisili'],
            'family' => ['relasi', 'nama', 'tanggal_lahir', 'tanggal_nikah', 'kode_status_pernikahan', 'masih_hidup', 'jekel', 'nik_karyawan'],
            'formal_education' => ['edukasi_terakhir', 'kode_institusi', 'kode_jurusan_pendidikan', 'tingkat_edukasi', 'nama_fakultas', 'gpa_score', 'tahun_mulai', 'tahun_akhir'],
            'identity_card' => ['tipe_kartu', 'nomor_kartu', 'tanggal_kadaluarsa', 'file'],
            'job_experience' => ['nama_jabatan', 'nama_perusahaan', 'tanggal_awal', 'tanggal_akhir'],
            'emergency_contact' => ['nama_kontak', 'relasi_kontak', 'nomor_kontak'],
            'poh' => ['kode_provinsi', 'tanggal_efektif', 'deskripsi'],
            'bank_account' => ['kode_bank', 'nomor_akun', 'atas_nama', 'tipe_akun', 'nomor_akun_bank'],
            'pph_status' => ['kode_kpp', 'id_pph_template', 'kode_ptkp', 'tanggal_awal', 'ktp_as_npwp', 'nomor_npwp', 'alamat_npwp', 'link_to_payroll'],
            'salary' => ['nomor_surat', 'kode_template_gaji', 'kode_komponen_gaji', 'prorate', 'deskripsi', 'upah'],
            'bpjs_tk' => ['kode_npp', 'nomor_member', 'kode_bpjs', 'tanggal_membership'],
            'bpjs_kes' => ['kode_npp', 'nomor_member', 'kode_bpjs', 'tanggal_membership', 'additional_employee', 'additional_family'],
            'last_spt' => ['spt_process', 'spt13', 'spt18'],
        ];

        if (! isset($input['employee_profile']) || ! is_array($input['employee_profile']) || (array_is_list($input['employee_profile']) && count($input['employee_profile']) != 1)) {
            $res['message'] = 'Employee profile must be inputted for 1 person';
            $this->jsonFalse($res);
        }

        //# Normalize every section into a list of rows with all template columns (empty value = null, same as empty excel cell)
        $form = $this->normalize_new_employee_form($input, $template, true);

        //# Same rule as new_employee_form_validation_stage_1, repeated here so a client that skips the stage call cannot save 2 phones of the same usage
        /** @var array<string, bool> $ci_used */
        $ci_used = [];
        foreach ($form['contact_information'] as $row) {
            if (in_array($row['tipe_kontak'] ?? null, ['telepon', 'email']) && in_array($row['tipe'] ?? null, ['kerja', 'pribadi'])) {
                $ci_key = $row['tipe_kontak'].'|'.$row['tipe'];
                if (isset($ci_used[$ci_key])) {
                    $res['message'] = 'Contact '.$row['tipe_kontak'].' '.$row['tipe'].' can only be inputted once';
                    $this->jsonFalse($res);
                }
                $ci_used[$ci_key] = true;
            }
        }

        $is_date = function ($value) {
            $d = DateTime::createFromFormat('Y-m-d', (string) $value);

            return $d !== false && $d->format('Y-m-d') == $value;
        };

        //### Auto Fill ####
        //# Validation is done in new_employee_form_validation_stage_1/2/3, here only values that are not inputted are filled

        //# Employee Profile
        $ep = $this->fill_new_employee_profile($form['employee_profile'][0]);

        //# Address
        $alamat_ktp = null;
        foreach ($form['address'] as $index => $row) {
            if (! isset($row['alamat_domisili']) && $row['domisili'] == 'yes') {
                $row['alamat_domisili'] = $row['alamat_ktp'];
                $form['address'][$index] = $row;
            }

            $alamat_ktp = $row['domisili'] == 'yes' ? $row['alamat_domisili'] : $row['alamat_ktp'];
        }

        //# PPH 21 Status
        foreach ($form['pph_status'] as $index => $row) {
            //# Start date not filled: from the employee's start date and the cutoff of that month (stage 3 already refused when it cannot be made)
            //# Filled first, the PPH template below is picked by this date
            if (! isset($row['tanggal_awal']) || $row['tanggal_awal'] === '') {
                $row['tanggal_awal'] = $this->start_date_by_cutoff($ep['tanggal_awal'] ?? null);
            }

            if (! isset($row['id_pph_template'])) {
                $pph_template = $this->find_pph_template_by_mapping($ep['kode_perusahaan'], $ep['kode_lokasi_payroll'], $ep['kode_tipe_karyawan'], $row['tanggal_awal']);
                $row['id_pph_template'] = $pph_template?->id_template_pph;
            }

            if (! isset($row['kode_kpp']) && isset($ep['kode_perusahaan'])) {
                $row['kode_kpp'] = $this->find_kpp_by_mapping($ep['kode_perusahaan'], $ep['kode_lokasi_payroll'], $ep['kode_tingkat_jabatan'])?->kode;
            }

            ## NPWP address defaults to registered address
            if (empty($row["alamat_npwp"])) {
                $row["alamat_npwp"] = $alamat_ktp;
            }

            $form["pph_status"][$index] = $row;
        }

        //# Salary
        $salary = [];
        $salary_criteria = [];
        $salary_criteria_added = false;
        foreach ($form['salary'] as $row) {
            if (isset($row['kode_komponen_gaji'])) {
                $row['kode_komponen_gaji'] = strtoupper($row['kode_komponen_gaji']);
            }
            $salary[] = $row;

            //# Salary component generated from salary criteria, only once
            $template_gaji = ! $salary_criteria_added && isset($row['kode_template_gaji']) ? TemplateGajiModel::with('detail')->where('kode', $row['kode_template_gaji'])->first() : null;
            if (isset($template_gaji)) {
                //# Employee profile is matched by the key of each header's input_referensi, e.g. kode_lokasi_fisik, kode_tingkat_jabatan
                $kode_komponen_gaji = $template_gaji->detail->pluck('kode_komponen_gaji')->toArray();
                $upah_by_kriteria = KriteriaGajiModel::upah_by_kriteria($kode_komponen_gaji, $ep, $ep['tanggal_awal'] ?? null);

                foreach ($upah_by_kriteria as $kriteria) {
                    $salary_criteria[] = [
                        'nomor_surat' => $row['nomor_surat'],
                        'kode_template_gaji' => $row['kode_template_gaji'],
                        'kode_komponen_gaji' => $kriteria['kode_komponen_gaji'],
                        'prorate' => 'yes',
                        'deskripsi' => 'Generated by System',
                        'upah' => (string) $kriteria['upah'],
                    ];
                }

                $salary_criteria_added = true;
            }
        }

        //# The criteria upah wins: a component the form sent that is also generated from salary criteria is dropped, so it is saved once
        $kode_criteria = array_column($salary_criteria, 'kode_komponen_gaji');
        $salary = array_filter($salary, function (mixed $row) use ($kode_criteria): bool {
            return ! in_array($row['kode_komponen_gaji'] ?? null, $kode_criteria, true);
        });
        //# A salary of 0 is not saved, whatever the component, whether the user typed it or it was generated from salary criteria
        $form['salary'] = array_values(array_filter(array_merge(array_values($salary), $salary_criteria), function (mixed $row): bool {
            return ! (is_array($row) && isset($row['upah']) && is_numeric($row['upah']) && (float) $row['upah'] == 0);
        }));

        //# BPJS TK
        $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $ep['kode_perusahaan'])->where('kode_lokasi', $ep['kode_lokasi_payroll'])->first();
        foreach ($form['bpjs_tk'] as $index => $row) {
            if (! isset($row['kode_npp'])) {
                $npp_detail = NPPBPJSTKDetailModel::with('npp_bpjs_tk')->where('kode_lokasi', $ep['kode_lokasi_payroll'])
                    ->where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])
                    ->whereHas('npp_bpjs_tk', function ($query) use ($ep) {
                        $query->where('aktif', 1)->where('kode_perusahaan', $ep['kode_perusahaan']);
                    })->first();
                $row['kode_npp'] = $npp_detail?->npp_bpjs_tk?->kode;
            }

            if (! isset($row['kode_bpjs']) && isset($detail_perusahaan)) {
                //# Only a BPJS TK valid on the employee's start date is picked
                $tanggal_bpjs_tk = $this->normalizeDate($ep['tanggal_awal'] ?? null) ?: Carbon::now()->format('Y-m-d');
                $bpjs_detail = BPJSTKDetailModel::where('id_detail_perusahaan', $detail_perusahaan->id)
                    ->where('kode_tipe_karyawan', $ep['kode_tipe_karyawan'])->whereHas('bpjs_tk', function ($query) use ($tanggal_bpjs_tk) {
                        $query->where('aktif', 1)->berlaku($tanggal_bpjs_tk);
                    })->first();
                $row['kode_bpjs'] = $bpjs_detail?->kode_bpjs_tk;
            }

            //# Membership date not filled: from the employee's start date and the cutoff of that month (stage 3 already refused when it cannot be made)
            if (! isset($row['tanggal_membership']) || $row['tanggal_membership'] === '') {
                $row['tanggal_membership'] = $this->start_date_by_cutoff($ep['tanggal_awal'] ?? null);
            }

            $form['bpjs_tk'][$index] = $row;
        }

        //# BPJS Kes
        //# Membership date follow cutoff of start date
        $tanggal_membership = null;
        if (isset($ep['tanggal_awal']) && $is_date($ep['tanggal_awal'])) {
            $start_date = Carbon::parse($ep['tanggal_awal']);
            $cutoff = TrnCutoffDateModel::whereMonth('date', $start_date->month)->whereYear('date', $start_date->year)->first();

            if (isset($cutoff)) {
                $tanggal_membership = $start_date->lte(Carbon::parse($cutoff->date)) ? $start_date->format('Y-m-d') : $start_date->addMonth(1)->firstOfMonth()->format('Y-m-d');
            }
        }

        foreach ($form['bpjs_kes'] as $index => $row) {
            if (! isset($row['kode_npp'])) {
                $npp_bpjs = NPPBPJSKesDetailModel::where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->first();
                $row['kode_npp'] = $npp_bpjs?->kode_npp_bpjs_kes;
            }

            if (! isset($row['kode_bpjs'])) {
                $bpjs_detail = BPJSKesehatanDetailModel::where('kode_tingkat_jabatan', $ep['kode_tingkat_jabatan'])->whereHas('bpjs_kes', function ($query) {
                    $query->where('aktif', 1);
                })->first();
                $row['kode_bpjs'] = $bpjs_detail?->kode_bpjs_kes;
            }

            $row['tanggal_membership'] = $tanggal_membership;
            $form['bpjs_kes'][$index] = $row;
        }

        //### Insert ####

        $employee_profile = $ep;

        $errors = [];
        $add_error = function ($error_key, $error_message) use (&$errors) {
            if (! isset($errors[$error_key])) {
                $errors[$error_key] = $error_message;
            }

            return null;
        };

        //# An edit does not clash with the draft itself
        if ($this->pending_new_employee_draft_exists($employee_profile, $id_draft)) {
            $add_error('employee_profile.0.nik', 'There is a pending new employee draft for this NIK');
        }

        //# is_fresh_graduate is decided here, not taken from the request, and saved in the same trn_new_employee row as the profile.
        //# No job experience: not set, the column default 0 stays. Job experience inputted: 1
        if (count($form['job_experience']) > 0) {
            $employee_profile['is_fresh_graduate'] = 1;
        }

        //# Additional family is a list of 0-based positions in the family list of this request, kept as whole numbers for the draft save
        foreach ($form['bpjs_kes'] as $index => $row) {
            foreach ($this->new_employee_additional_family_errors($row, count($form['family'])) as $message) {
                $add_error("bpjs_kes.$index.additional_family", $message);
            }

            if (is_array($row['additional_family'] ?? null)) {
                $form['bpjs_kes'][$index]['additional_family'] = array_map('intval', array_values($row['additional_family']));
            }
        }

        $enum_fields = [
            'formal_education' => 'tingkat_edukasi',
            'identity_card' => 'tipe_kartu',
        ];
        $rows_by_section = [];
        foreach (array_keys($this->new_employee_draft_sections()) as $section) {
            foreach ($form[$section] as $row_index => $row) {
                if (isset($enum_fields[$section]) && isset($row[$enum_fields[$section]])) {
                    $field = $enum_fields[$section];
                    $row[$field] = $this->new_employee_draft_enum($field, $row[$field], "$section.$row_index.$field", $add_error);
                }
                $rows_by_section[$section][] = $row;
            }
        }

        if (count($errors) > 0) {
            $res['message'] = 'New employee data is not valid';
            $res['errors'] = $errors;

            return $this->jsonFalse($res);
        }

        DB::beginTransaction();
        try {
            if (isset($id_draft)) {
                //# Update in place: the draft is locked and checked again (approved or canceled by someone else since the check in update_new_employee_form),
                //# then insert_new_employee_draft updates the profile and syncs every section by row id on the same draft id
                $draft = TrnNewEmployeeModel::where('id', $id_draft)->lockForUpdate()->first();
                if (! isset($draft) || isset($draft->approved_at) || isset($draft->canceled_at)) {
                    throw new Exception('New employee cannot be edited anymore', 1);
                }

                $draft_id = $this->insert_new_employee_draft($employee_profile, $rows_by_section, $nik, $draft);
            } else {
                $draft_id = $this->insert_new_employee_draft($employee_profile, $rows_by_section, $nik);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res = [];
            $res['message'] = $e instanceof Exception && $e->getCode() === 1 ? $e->getMessage() : 'There is an error inputting new employee draft';

            return $this->jsonFalse($res);
        }

        $res['message'] = isset($id_draft) ? 'Update new employee successful' : 'Save new employee successful';
        $res['data']['id'] = $draft_id;

        return $this->jsonTrue($res);
    }

    public function new_employee(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $created_by_nik = $this->getNik($token);

        $errors = [];
        //# Every key holds a list of messages, same as the row 'error' list of new_employee_return
        $add_error = function ($error_key, $error_message) use (&$errors) {
            foreach ((array) $error_message as $message) {
                $errors[$error_key][] = $message;
            }

            return null;
        };

        $section_definitions = $this->new_employee_draft_sections();
        $enum_fields = [
            'formal_education' => 'tingkat_edukasi',
            'identity_card' => 'tipe_kartu',
        ];
        $return_data = $input['data'] ?? [];

        if (! isset($return_data['employee_profile']['data']) || ! is_array($return_data['employee_profile']['data']) || count($return_data['employee_profile']['data']) === 0) {
            $res['message'] = 'Employee profile must be inputted';

            return $this->jsonFalse($res);
        }

        //### Validation (rows come from new_employee_return) ####

        //# Template errors
        foreach (array_merge(['employee_profile'], array_keys($section_definitions)) as $section) {
            if (! empty($return_data[$section]['error'])) {
                $add_error($section, $return_data[$section]['error']);
            }
        }

        //# Employee Profile
        $profiles_by_candidate = [];
        foreach ($return_data['employee_profile']['data'] as $row_index => $employee_profile) {
            if (! isset($employee_profile['id'])) {
                $add_error("employee_profile.$row_index.id", 'Candidate id must be inputted');

                continue;
            }

            if (isset($profiles_by_candidate[$employee_profile['id']])) {
                $add_error("employee_profile.$row_index.id", 'Candidate id '.$employee_profile['id'].' is duplicated');

                continue;
            }

            if (! empty($employee_profile['error'])) {
                $add_error("employee_profile.$row_index", $employee_profile['error']);
            }

            if ($this->pending_new_employee_draft_exists($employee_profile)) {
                $add_error("employee_profile.$row_index.nik", 'There is a pending new employee draft for this NIK');
            }

            $profiles_by_candidate[$employee_profile['id']] = $employee_profile;
        }

        //# Other sections
        $rows_by_candidate = [];
        //# Same rule as new_employee_return, repeated here because the error lists come from the client
        /** @var array<string, bool> $ci_used */
        $ci_used = [];
        foreach (array_keys($section_definitions) as $section) {
            foreach ($return_data[$section]['data'] ?? [] as $row_index => $row) {
                $error_prefix = "$section.$row_index.";

                if (! isset($row['id']) || ! isset($profiles_by_candidate[$row['id']])) {
                    $add_error($error_prefix.'id', 'Candidate id must refer to an employee profile');

                    continue;
                }

                if (! empty($row['error'])) {
                    $add_error("$section.$row_index", $row['error']);

                    continue;
                }

                if ($section == 'contact_information' && in_array($row['tipe_kontak'] ?? null, ['telepon', 'email']) && in_array($row['tipe'] ?? null, ['kerja', 'pribadi'])) {
                    $ci_key = $row['id'].'|'.$row['tipe_kontak'].'|'.$row['tipe'];
                    if (isset($ci_used[$ci_key])) {
                        $add_error("$section.$row_index", 'Contact '.$row['tipe_kontak'].' '.$row['tipe'].' can only be inputted once');

                        continue;
                    }
                    $ci_used[$ci_key] = true;
                }

                if (isset($enum_fields[$section]) && isset($row[$enum_fields[$section]])) {
                    $field = $enum_fields[$section];
                    $row[$field] = $this->new_employee_draft_enum($field, $row[$field], $error_prefix.$field, $add_error);
                }

                $rows_by_candidate[$row['id']][$section][] = $row;
            }
        }

        if (count($errors) > 0) {
            $res['message'] = 'New employee data is not valid';
            $res['errors'] = $errors;

            return $this->jsonFalse($res);
        }

        //### Insert ####

        DB::beginTransaction();
        try {
            $draft_ids = [];
            foreach ($profiles_by_candidate as $candidate_id => $employee_profile) {
                $draft_ids[$candidate_id] = $this->insert_new_employee_draft($employee_profile, $rows_by_candidate[$candidate_id] ?? [], $created_by_nik);
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res = [];
            $res['message'] = 'There is an error inputting new employee draft';

            return $this->jsonFalse($res);
        }

        $res = [];
        $res['message'] = 'New employee draft created successfully';
        $res['data']['ids'] = $draft_ids;

        return $this->jsonTrue($res);
    }

    //# Converts the validated value into the enum of trn_new_employee_* tables, default records the error
    private function new_employee_draft_enum($field, $value, $key, $add)
    {
        return match ($field) {
            'tingkat_edukasi' => match ($value) {
                'PRIMARY SCHOOL' => 'SD',
                'JUNIOR HIGH SCHOOL' => 'SMP',
                'SENIOR HIGH SCHOOL' => 'SMA/SMK',
                'DIPLOMA' => 'D3',
                'BACHELOR' => 'S1/D4',
                'MASTER' => 'S2',
                'DOCTORAL' => 'S3',
                default => $add($key, 'Education level '.$value.' is not supported for new employee draft')
            },
            'tipe_kartu' => match ($value) {
                'Kartu Keluarga' => 'KK',
                'KTP' => 'KTP',
                'SIM' => 'SIM',
                'Paspor' => 'Paspor',
                default => $add($key, 'Card type '.$value.' is not supported for new employee draft')
            },
            default => $value
        };
    }

    //# $kecuali_id: the draft being edited, it is not counted against itself
    private function pending_new_employee_draft_exists($ep, ?int $kecuali_id = null)
    {
        $niks = array_values(array_filter([$ep['nik_manual'] ?? null, $ep['nik_rehire'] ?? null], function ($value) {
            return isset($value) && $value !== '';
        }));

        if (count($niks) === 0) {
            return false;
        }

        return TrnNewEmployeeModel::whereNull('approved_at')->whereNull('canceled_at')->where(function ($query) use ($niks) {
            $query->whereIn('nik_manual', $niks)->orWhereIn('nik_rehire', $niks);
        })->when(isset($kecuali_id), function ($query) use ($kecuali_id) {
            $query->where('id', '!=', $kecuali_id);
        })->exists();
    }

    //# Only template columns are copied, validation adds helper keys (error, id, tanggal_efektif, ...) that are not columns
    //# $existing: the draft being edited, its profile columns are all set again (empty = null, is_fresh_graduate 0) and created_at / created_by stay
    private function insert_new_employee_draft($ep, $rows, $nik, ?TrnNewEmployeeModel $existing = null)
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');

        $draft = $existing ?? new TrnNewEmployeeModel();
        foreach (['tipe_rekrut', 'nik_manual', 'nik_rehire', 'nama', 'tanggal_bergabung', 'jekel', 'kode_status_pernikahan', 'tanggal_lahir', 'kode_kota', 'kode_agama', 'kode_negara', 'kode_perusahaan', 'kode_lokasi_payroll', 'kode_lokasi_fisik', 'kode_department', 'kode_posisi', 'kode_tingkat_jabatan', 'kode_tipe_karyawan', 'tanggal_awal', 'tanggal_akhir', 'is_fresh_graduate'] as $column) {
            if (isset($ep[$column]) && $ep[$column] !== '') {
                $draft->{$column} = $ep[$column];
            } elseif (isset($existing)) {
                $draft->{$column} = $column === 'is_fresh_graduate' ? 0 : null;
            }
        }
        if (! isset($existing)) {
            $draft->created_at = $now;
            $draft->created_by = $nik;
        }
        $draft->updated_at = $now;
        $draft->updated_by = $nik;
        $draft->save();

        //# Edit: the additional family of the BPJS Kesehatan is saved again below (it points at family rows by position), the other sections are synced row by row
        if (isset($existing)) {
            TrnNewEmployeeBPJSKesDetailModel::where('id_trn_new_employee', $draft->id)->delete();
        }

        //# Saved family rows in the order they were sent, the additional family of the BPJS Kesehatan row points to them
        /** @var array<int, TrnNewEmployeeFamilyModel> $family_models */
        $family_models = [];

        foreach ($this->new_employee_draft_sections() as $section => [$model_class, $columns]) {
            //# Edit: the rows the draft has now, by id. A row sent with its id is updated, a row without an id is added, a row that is no longer sent is deleted
            /** @var \Illuminate\Support\Collection<int, mixed> $current */
            $current = isset($existing) ? $model_class::where('id_trn_new_employee', $draft->id)->orderBy('id')->get()->keyBy('id') : collect();
            /** @var array<int, bool> $kept */
            $kept = [];

            foreach ($rows[$section] ?? [] as $row) {
                # Company bank (payroll transfer) is filled when not inputted, both form and excel save come here
                if ($section === 'bank_account' && is_array($row) && $this->perlu_bank_perusahaan($row)) {
                    $row['nomor_akun_bank'] = $this->bank_perusahaan_default($ep['kode_perusahaan'] ?? null, $row['kode_bank'] ?? null)?->nomor_akun;
                }

                ## Identity card without an expiry date: no expiry
                if ($section === "identity_card" && is_array($row) && (!isset($row["tanggal_kadaluarsa"]) || $row["tanggal_kadaluarsa"] === "")) {
                    $row["tanggal_kadaluarsa"] = self::KADALUARSA_KARTU_DEFAULT;
                }

                ## Identity card without an expiry date: no expiry
                if ($section === "identity_card" && is_array($row) && (!isset($row["tanggal_kadaluarsa"]) || $row["tanggal_kadaluarsa"] === "")) {
                    $row["tanggal_kadaluarsa"] = self::KADALUARSA_KARTU_DEFAULT;
                }

                //# Edit: the row this one replaces. A section of at most one row (address, PPh, BPJS, last SPT) takes the row it has, whatever id is sent
                $model = null;
                if (isset($existing)) {
                    if (in_array($section, self::DRAFT_SINGLE_ROW_SECTIONS, true)) {
                        $model = $current->first(fn ($item): bool => ! isset($kept[$item->id]));
                    } elseif (isset($row['row_id']) && $row['row_id'] !== '') {
                        $model = $current->get((int) $row['row_id']);
                        if (! isset($model) || isset($kept[$model->id])) {
                            throw new Exception('Row '.$row['row_id'].' of '.$section.' does not belong to this new employee', 1);
                        }
                    }
                }

                $is_new = ! isset($model);
                $model = $model ?? new $model_class();
                if ($is_new) {
                    $model->id_trn_new_employee = $draft->id;
                }
                $defaults = $this->new_employee_draft_column_defaults();
                foreach ($columns as $column) {
                    if (! isset($row[$column]) || $row[$column] === '') {
                        //# A value that was emptied on an existing row goes back to the column default (NOT NULL columns) or null
                        if (! $is_new) {
                            $model->{$column} = $defaults[$column] ?? null;
                        }

                        continue;
                    }
                    $model->{$column} = $column === 'prorate' ? (in_array($row[$column], ['yes', 1, '1', true], true) ? 1 : 0) : $row[$column];
                }

                if ($is_new) {
                    $model->created_at = $now;
                    $model->created_by = $nik;
                }
                //# An existing row that did not change is left as it is, updated_at stays
                if ($is_new || $model->isDirty()) {
                    $model->updated_at = $now;
                    $model->updated_by = $nik;
                    $model->save();
                }
                $kept[$model->id] = true;

                if ($section === 'family') {
                    $family_models[] = $model;
                }

                if ($section === 'bpjs_kes') {
                    $this->insert_new_employee_bpjs_kes_detail($draft, (array) $row, $family_models, $now, $nik);
                }
            }

            //# Edit: rows that are not sent anymore are deleted (a family row takes its BPJS additional family with it, foreign key cascade)
            if (isset($existing)) {
                $model_class::where('id_trn_new_employee', $draft->id)->whereNotIn('id', array_keys($kept))->delete();
            }
        }

        return $draft->id;
    }

    //# Sections that hold at most one row, the edit updates the row the draft has instead of matching on an id
    private const DRAFT_SINGLE_ROW_SECTIONS = ['address', 'pph_status', 'bpjs_tk', 'bpjs_kes', 'last_spt'];

    //# Table defaults of the NOT NULL draft columns that have one, an emptied value on an edited row goes back to it
    /** @return array<string, mixed> */
    private function new_employee_draft_column_defaults(): array
    {
        return ['domisili' => 'no', 'primary' => 'no', 'masih_hidup' => 'yes', 'edukasi_terakhir' => 'no', 'spt13' => 0, 'spt18' => 0, 'ktp_as_npwp' => 'no', 'link_to_payroll' => 'no', 'prorate' => 0, 'upah' => 0];
    }

    //# Messages for additional_employee and additional_family (list of 0-based positions in the family list) of a BPJS Kesehatan form row.
    //# [$family_count] is null when the family list is not part of the request, the range of the positions is then not checked
    /** @return array<int, string> */
    private function new_employee_additional_family_errors(array $row, ?int $family_count): array
    {
        $messages = [];
        $additional_employee = isset($row['additional_employee']) ? mb_strtolower(trim((string) $row['additional_employee'])) : null;
        $positions = $row['additional_family'] ?? null;

        if (isset($additional_employee) && $additional_employee !== '' && ! in_array($additional_employee, ['yes', 'no'], true)) {
            $messages[] = 'Additional employee must be between yes/no';
        }

        if (isset($positions) && ! is_array($positions)) {
            $messages[] = 'Additional family must be a list of positions in the family list';

            return $messages;
        }

        $positions = array_values((array) $positions);

        if ($additional_employee === 'yes' && count($positions) === 0) {
            $messages[] = 'Additional family must be inputted when additional employee is yes';
        } elseif ($additional_employee === 'no' && count($positions) > 0) {
            $messages[] = 'Additional family must be empty when additional employee is no';
        }

        if (count($positions) > self::MAX_BPJS_KES_ADDITIONAL_FAMILY) {
            $messages[] = 'Additional family can have at most '.self::MAX_BPJS_KES_ADDITIONAL_FAMILY.' members';
        }

        /** @var array<int, bool> $used */
        $used = [];
        foreach ($positions as $value) {
            $position = is_scalar($value) ? filter_var($value, FILTER_VALIDATE_INT) : false;

            if ($position === false || $position < 0 || (isset($family_count) && $position >= $family_count)) {
                $messages[] = 'Additional family '.(is_scalar($value) ? $value : '?').' is not a position in the family list';
            } elseif (isset($used[$position])) {
                $messages[] = "Additional family position $position is duplicated";
            } else {
                $used[$position] = true;
            }
        }

        return $messages;
    }

    //# Additional family of the BPJS Kesehatan row, saved as draft rows pointing to the draft family rows.
    //# Excel: additional_family_1..5 are family names. Form: additional_family is a list of 0-based positions in the family list.
    //# Validation checks both before the draft is saved, a value that still finds no family member stops the whole draft
    /** @param array<int, TrnNewEmployeeFamilyModel> $family_models */
    private function insert_new_employee_bpjs_kes_detail(TrnNewEmployeeModel $draft, array $row, array $family_models, string $now, mixed $nik): void
    {
        //# A string is a family name (Excel), an int is a position (form)
        /** @var array<int, string|int> $references */
        $references = [];
        foreach (range(1, 5) as $number) {
            $value = $row['additional_family_'.$number] ?? null;
            if ($value !== null && $value !== '') {
                $references[] = (string) $value;
            }
        }
        foreach ((array) ($row['additional_family'] ?? []) as $position) {
            $references[] = (int) $position;
        }

        /** @var array<int, bool> $saved */
        $saved = [];

        foreach ($references as $index => $reference) {
            if (is_int($reference)) {
                $family = $family_models[$reference] ?? null;
            } else {
                $name = mb_strtolower(trim($reference));
                $matches = array_values(array_filter($family_models, fn (TrnNewEmployeeFamilyModel $family_model): bool => mb_strtolower(trim((string) $family_model->nama)) === $name));
                $family = count($matches) === 1 ? $matches[0] : null;
            }

            if (! isset($family) || isset($saved[$family->id])) {
                throw new RuntimeException('Additional family '.($index + 1).' cannot be matched to a family member');
            }
            $saved[$family->id] = true;

            $detail = new TrnNewEmployeeBPJSKesDetailModel();
            $detail->id_trn_new_employee = $draft->id;
            $detail->id_trn_new_employee_family = $family->id;
            $detail->created_at = $now;
            $detail->created_by = $nik;
            $detail->updated_at = $now;
            $detail->updated_by = $nik;
            $detail->save();
        }
    }

    //# A new hire's start date (tanggal_awal) can't be earlier than the join date (tanggal_bergabung), same rule for the Excel import and the form.
    //# Null when it is fine, or when either date is missing or not Y-m-d (those already have their own message)
    private function start_date_before_join_error(mixed $tanggal_bergabung, mixed $tanggal_awal): ?string
    {
        if (! $this->is_valid_date($tanggal_bergabung) || ! $this->is_valid_date($tanggal_awal)) {
            return null;
        }

        return $tanggal_awal < $tanggal_bergabung ? "Start date can't be earlier than join date" : null;
    }

    //# Bank account checks shared by the Excel import and the form. A CASH account has no bank, account number or account name,
    //# so those three are not checked (and not required) for it. The company bank check stays with the caller.
    /**
     * @param array<string, mixed> $row
     * @return array<int, string>
     */
    private function validasi_bank_account(array $row): array
    {
        $message = [];

        $cash = isset($row['tipe_akun']) && $row['tipe_akun'] === 'CASH';

        if (! $cash) {
            if (isset($row['kode_bank'])) {
                $bank = BankModel::where('kode', $row['kode_bank'])->first();
                if (! isset($bank)) {
                    $message[] = 'Bank not found';
                }
            } else {
                $message[] = 'Bank must be inputted';
            }

            if (! isset($row['nomor_akun'])) {
                $message[] = 'Account number must be inputted';
            }

            if (! isset($row['atas_nama'])) {
                $message[] = 'Undername must be inputted';
            }
        }

        if (isset($row['tipe_akun'])) {
            $tipe_bank = TipeAkunBankModel::where('kode', $row['tipe_akun'])->first();
            if (! isset($tipe_bank)) {
                $message[] = 'Account type not found';
            }
        } else {
            $message[] = 'Account type must be inputted';
        }

        return $message;
    }

    //# A bank account row needs a company bank (the account the salary is transferred from) unless it is paid in cash
    private function perlu_bank_perusahaan(array $row): bool
    {
        return (! isset($row['nomor_akun_bank']) || $row['nomor_akun_bank'] === '')
            && isset($row['tipe_akun']) && $row['tipe_akun'] !== 'CASH';
    }

    //# Default company bank of [kode_perusahaan]: the account at the same bank as the employee, otherwise the company's only account.
    //# Null when the company has no account, or several accounts and none at the employee's bank (HR has to choose)
    private function bank_perusahaan_default(?string $kode_perusahaan, ?string $kode_bank): ?TrnBankPerusahaanModel
    {
        if (! isset($kode_perusahaan) || $kode_perusahaan === '') {
            return null;
        }

        $akun = TrnBankPerusahaanModel::where('kode_perusahaan', $kode_perusahaan)->orderBy('id')->get();

        return $akun->firstWhere('kode_bank', $kode_bank) ?? ($akun->count() === 1 ? $akun->first() : null);
    }

    private function new_employee_draft_sections()
    {
        return [
            'contact_information' => [TrnNewEmployeeContactInformationModel::class, ['tipe_kontak', 'tipe', 'kontak', 'primary']],
            'address' => [TrnNewEmployeeAddressModel::class, ['alamat_domisili', 'alamat_ktp', 'domisili']],
            'family' => [TrnNewEmployeeFamilyModel::class, ['relasi', 'nama', 'tanggal_lahir', 'tanggal_nikah', 'kode_status_pernikahan', 'masih_hidup', 'jekel', 'nik_karyawan']],
            'formal_education' => [TrnNewEmployeeFormalEducationModel::class, ['edukasi_terakhir', 'kode_institusi', 'kode_jurusan_pendidikan', 'tingkat_edukasi', 'nama_fakultas', 'gpa_score', 'tahun_mulai', 'tahun_akhir']],
            'identity_card' => [TrnNewEmployeeIdentityCardModel::class, ['tipe_kartu', 'nomor_kartu', 'tanggal_kadaluarsa', 'file']],
            'job_experience' => [TrnNewEmployeeJobExperienceModel::class, ['nama_jabatan', 'nama_perusahaan', 'tanggal_awal', 'tanggal_akhir']],
            'emergency_contact' => [TrnNewEmployeeEmergencyContactModel::class, ['nama_kontak', 'relasi_kontak', 'nomor_kontak']],
            'poh' => [TrnNewEmployeePOHModel::class, ['kode_provinsi', 'tanggal_efektif', 'deskripsi']],
            'bank_account' => [TrnNewEmployeeBankAccountModel::class, ['kode_bank', 'nomor_akun', 'atas_nama', 'tipe_akun', 'nomor_akun_bank']],
            'pph_status' => [TrnNewEmployeePPH21StatusModel::class, ['kode_kpp', 'id_pph_template', 'kode_ptkp', 'tanggal_awal', 'ktp_as_npwp', 'nomor_npwp', 'alamat_npwp', 'link_to_payroll']],
            'salary' => [TrnNewEmployeeSalaryModel::class, ['nomor_surat', 'kode_template_gaji', 'kode_komponen_gaji', 'prorate', 'deskripsi', 'upah']],
            'bpjs_tk' => [TrnNewEmployeeBPJSTKModel::class, ['kode_npp', 'nomor_member', 'kode_bpjs', 'tanggal_membership']],
            'bpjs_kes' => [TrnNewEmployeeBPJSKesehatanModel::class, ['kode_npp', 'nomor_member', 'kode_bpjs', 'tanggal_membership']],
            'last_spt' => [TrnNewEmployeeLastSPTIncomeModel::class, ['spt_process', 'spt13', 'spt18']],
        ];
    }

    //# Start date of PPh status / BPJS membership from the employee's start date (tanggal_awal) and the cutoff of that month:
    //# start date on or before the cutoff -> the start date itself, after the cutoff -> the 1st of the next month.
    //# null when the start date is not a date or the month has no cutoff, $error then says why
    private function start_date_by_cutoff(mixed $tanggal_awal, ?string &$error = null): ?string
    {
        $error = null;

        $start = is_scalar($tanggal_awal) && (string) $tanggal_awal !== '' ? $this->normalizeDate($tanggal_awal) : false;
        if ($start === false || $start === null) {
            $error = 'Employee start date must be inputted';

            return null;
        }

        $start_date = Carbon::parse($start);
        $cutoff = TrnCutoffDateModel::whereMonth('date', $start_date->month)->whereYear('date', $start_date->year)->first();
        if (! isset($cutoff)) {
            $error = 'Cutoff not set for start date '.$start_date->format('Y-m-d');

            return null;
        }

        return $start_date->lte(Carbon::parse($cutoff->date))
            ? $start_date->format('Y-m-d')
            : $start_date->copy()->addMonthNoOverflow()->firstOfMonth()->format('Y-m-d');
    }

    public function approve_employee(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $approver_nik = $this->getNik($token);

        if (! isset($approver_nik)) {
            $res['message'] = 'Approver NIK not found';

            return $this->jsonFalse($res);
        }

        $ids = $input['id'] ?? [];
        $ids = array_values(array_unique(array_filter(is_array($ids) ? $ids : [$ids], function ($id) {
            return $id !== null && $id !== '';
        })));

        if (count($ids) === 0) {
            $res['message'] = 'Id is required!';

            return $this->jsonFalse($res);
        }

        //### Check every draft before committing anything ####
        //# The additional family of BPJS Kesehatan is loaded here only, it is not a section of the draft detail response
        $drafts = TrnNewEmployeeModel::with(array_merge(array_values($this->new_employee_draft_relations()), ['trn_new_employee_bpjs_kes_detail']))->whereIn('id', $ids)->get()->keyBy('id');

        $missing_ids = array_values(array_diff($ids, $drafts->keys()->all()));
        if (count($missing_ids) > 0) {
            $res['message'] = 'New employee not found: '.implode(', ', $missing_ids);

            return $this->jsonFalse($res);
        }

        $canceled_ids = $drafts->whereNotNull('canceled_at')->keys()->all();
        if (count($canceled_ids) > 0) {
            $res['message'] = 'New employee has been canceled: '.implode(', ', $canceled_ids);

            return $this->jsonFalse($res);
        }

        //### Approve one by one, stop at the first failure ####
        $approved = [];
        $skipped = [];

        foreach ($ids as $position => $id) {
            $draft = $drafts[$id];

            if (isset($draft->approved_at)) {
                $skipped[] = $draft->id;

                continue;
            }

            //# Insert logic follows the old new_employee (commented above), $ep and $data[section]["data"] have the same shape
            [$ep, $data] = $this->new_employee_draft_to_commit_data($draft);

            //# Shift (from the physical location of the position, mst_shift.kode_lokasi) and the ESS role are only read here, before anything is written,
            //# so a missing one stops this draft with nothing to undo. They are saved after the employee is committed (see below)
            $kode_shift_baru = ShiftModel::where('kode_lokasi', $ep['kode_lokasi_fisik'] ?? '')->orderBy('kode')->pluck('kode')->all();
            if (count($kode_shift_baru) !== 1) {
                $res['message'] = count($kode_shift_baru) === 0 ? 'Shift not found for location '.($ep['kode_lokasi_fisik'] ?? '') : 'More than one shift found for location '.$ep['kode_lokasi_fisik'];
                $res['data'] = [
                    'approved' => $approved,
                    'skipped' => $skipped,
                    'failed' => ['id' => $draft->id, 'message' => $res['message']],
                    'not_processed' => array_values(array_slice($ids, $position + 1)),
                    'medical_generate' => $medical_generate ?? [],
                ];

                return $this->jsonFalse($res);
            }
            $kode_shift_baru = $kode_shift_baru[0];

            /** @var ?AccessRoleModel $role_baru */
            $role_baru = AccessRoleModel::where('nama', self::ROLE_ESS_BARU)->first();
            if (! isset($role_baru)) {
                $res['message'] = 'Role '.self::ROLE_ESS_BARU.' not found';
                $res['data'] = [
                    'approved' => $approved,
                    'skipped' => $skipped,
                    'failed' => ['id' => $draft->id, 'message' => $res['message']],
                    'not_processed' => array_values(array_slice($ids, $position + 1)),
                    'medical_generate' => $medical_generate ?? [],
                ];

                return $this->jsonFalse($res);
            }

            //# Karyawan baru masuk ke struktur organisasi, harus ada SO detail dengan posisi yang sama dan masih ada slot (budget) di tanggal awal.
            //# Checked again at approval, not only in the form: creating the draft (new_employee) reserves no slot, so the slot may have been taken
            //# by someone else between the draft and the approval. Failing here writes nothing for this draft and stops the batch: drafts already approved stay approved, the rest come back as not_processed
            //# TEMP: SO slot check disabled, new employee can be approved without an SO (the trn_so insert below is disabled too)
            // $tanggal_awal_so = Carbon::parse($ep['tanggal_awal'])->format('Y-m-d');
            // $nik_rehire_so = $ep['tipe_rekrut'] == 'rehire' ? $ep['nik_rehire'] : null;
            //
            // $trn_department_so = TrnDepartmentModel::where('kode_department', $ep['kode_department'])->where('kode_lokasi', $ep['kode_lokasi_fisik'])->first();
            // $trn_posisi_so = isset($trn_department_so) ? TrnPosisiModel::where('id_trn_department', $trn_department_so->id)->where('kode_posisi', $ep['kode_posisi'])->first() : null;
            //
            // //# NIK lama rehire akan dikeluarkan dari SO, jadi tidak dihitung
            // $so_detail = isset($trn_posisi_so) ? $this->so_detail_tersedia($trn_posisi_so->id, $tanggal_awal_so, $nik_rehire_so) : null;
            //
            // if (! isset($so_detail)) {
            //     $res['message'] = 'New employee cannot be approved because SO is not available for this position';
            //     $res['data'] = [
            //         'approved' => $approved,
            //         'skipped' => $skipped,
            //         'failed' => ['id' => $draft->id, 'message' => $res['message']],
            //         'not_processed' => array_values(array_slice($ids, $position + 1)),
            //         'medical_generate' => $medical_generate ?? [],
            //     ];
            //
            //     return $this->jsonFalse($res);
            // }
            $trn_so_delete = [];
            $trn_so_reset = [];

            //# Records inserted / changed for this draft, removed or reset by delete_data when the draft fails
            $biodata_delete = [];
            $riwayat_detail_perusahaan_delete = [];
            $riwayat_posisi_delete = [];
            $riwayat_tingkat_jabatan_delete = [];
            $riwayat_tipe_karyawan_delete = [];
            $riwayat_keluarga_delete = [];
            $riwayat_edukasi_delete = [];
            $riwayat_identitas_delete = [];
            $riwayat_pengalaman_delete = [];
            $emergency_contact_delete = [];
            $riwayat_poh_delete = [];
            $bank_karyawan_delete = [];
            $pph_template_delete = [];
            $pph_status_delete = [];
            $trn_kpp_delete = [];
            $trn_ptkp_delete = [];
            $salary_delete = [];
            $salary_template_delete = [];
            $bpjs_tk_delete = [];
            $trn_bpjs_tk_delete = [];
            $bpjs_kes_delete = [];
            $trn_bpjs_kes_delete = [];
            $last_spt_delete = [];

            $biodata_reset = [];
            $riwayat_detail_perusahaan_reset = [];
            $riwayat_posisi_reset = [];
            $riwayat_tingkat_jabatan_reset = [];
            $riwayat_tipe_karyawan_reset = [];

            try {
                //# Begin Transaction for HR Master
                DB::connection('hr_master_2026')->beginTransaction();

                //# Biodata ##
                if (isset($ep['nik_manual'])) {
                    $new_nik = $ep['nik_manual'];
                } else {
                    $generate_nik = DB::connection('hr_master_2026')->select('SELECT generate_nik() as nik');
                    if (count($generate_nik) !== 1 || ! $generate_nik[0]->nik) {
                        throw new Exception('Fail generate NIK. Please contract HRIS for more information', 1);
                    }
                    $new_nik = $generate_nik[0]->nik;
                }

                if ($ep['tipe_rekrut'] == 'rehire') {
                    $biodata = BiodataModel::where('nik', $ep['nik_rehire'])->first();
                    if (! isset($biodata)) {
                        throw new Exception('Biodata for '.$ep['nik_rehire'].' not found', 1);
                    }
                    $biodata->tanggal_resign = Carbon::now()->addDays(-1)->format('Y-m-d');
                    $biodata->save();
                    $biodata_reset[] = $biodata->nik;
                }

                $biodata = new BiodataModel();
                $biodata->nik = $new_nik;
                $biodata->nama = $ep['nama'];
                $biodata->tanggal_bergabung = $ep['tanggal_bergabung'];
                $biodata->tanggal_lahir = $ep['tanggal_lahir'];
                $biodata->tempat_lahir = $ep['kode_kota'];
                $biodata->jenis_kelamin = $ep['jekel'];
                $biodata->kode_status_pernikahan = $ep['kode_status_pernikahan'];
                $biodata->kode_agama = $ep['kode_agama'];
                $biodata->kewarganegaraan = $ep['kode_negara'];
                $biodata->created_by = $approver_nik;
                $biodata->updated_by = $approver_nik;
                $biodata->save();
                $biodata_delete[] = $biodata->nik;

                DB::connection('hr_master_2026')->commit();

                //# Begin Transaction for HR Transaction
                DB::connection('hr_transaksi_2026')->beginTransaction();

                //# Riwayat Detail Perusahaan ##
                if ($ep['tipe_rekrut'] == 'rehire') {
                    $riwayat_detail_perusahaan = TrnRiwayatDetailPerusahaanModel::where('nik', $ep['nik_rehire'])->where(function ($query) {
                        $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
                    })->orderBy('id', 'desc')->first();
                    if (! isset($riwayat_detail_perusahaan)) {
                        throw new Exception('Detail company history for '.$ep['nik_rehire'].' not found', 1);
                    }
                    $riwayat_detail_perusahaan->tanggal_akhir = Carbon::parse($ep['tanggal_awal'])->addDays(-1)->format('Y-m-d');
                    $riwayat_detail_perusahaan->save();
                    $riwayat_detail_perusahaan_reset[] = $riwayat_detail_perusahaan->id;
                }
                $riwayat_detail_perusahaan = new TrnRiwayatDetailPerusahaanModel();
                $riwayat_detail_perusahaan->nik = $biodata->nik;
                $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $ep['kode_perusahaan'])->where('kode_lokasi', $ep['kode_lokasi_payroll'])->first();
                $riwayat_detail_perusahaan->id_detail_perusahaan = $detail_perusahaan->id;
                $riwayat_detail_perusahaan->tanggal_awal = $ep['tanggal_awal'];
                $riwayat_detail_perusahaan->tanggal_akhir = '2999-12-31';
                $riwayat_detail_perusahaan->created_by = $approver_nik;
                $riwayat_detail_perusahaan->updated_by = $approver_nik;
                $riwayat_detail_perusahaan->save();
                $riwayat_detail_perusahaan_delete[] = $riwayat_detail_perusahaan->id;

                //# Riwayat Posisi
                if ($ep['tipe_rekrut'] == 'rehire') {
                    $riwayat_posisi = TrnRiwayatPosisiModel::where('nik', $ep['nik_rehire'])->where(function ($query) {
                        $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
                    })->orderBy('id', 'desc')->first();
                    if (! isset($riwayat_posisi)) {
                        throw new Exception('Position history for '.$ep['nik_rehire'].' not found', 1);
                    }
                    $riwayat_posisi->tanggal_akhir = Carbon::parse($ep['tanggal_awal'])->addDays(-1)->format('Y-m-d');
                    $riwayat_posisi->save();
                    $riwayat_posisi_reset[] = $riwayat_posisi->id;
                }
                $riwayat_posisi = new TrnRiwayatPosisiModel();
                $riwayat_posisi->nik = $biodata->nik;
                $trn_department = TrnDepartmentModel::where('kode_department', $ep['kode_department'])->where('kode_lokasi', $ep['kode_lokasi_fisik'])->first();
                $trn_posisi = TrnPosisiModel::where('id_trn_department', $trn_department->id)->where('kode_posisi', $ep['kode_posisi'])->first();
                $riwayat_posisi->id_posisi = $trn_posisi->id;
                $riwayat_posisi->tanggal_awal = $ep['tanggal_awal'];
                $riwayat_posisi->tanggal_akhir = '2999-12-31';
                $riwayat_posisi->created_by = $approver_nik;
                $riwayat_posisi->updated_by = $approver_nik;
                $riwayat_posisi->save();
                $riwayat_posisi_delete[] = $riwayat_posisi->id;

                //# Struktur Organisasi
                //# Rehire: the old NIK leaves the SO first so the position is not filled twice. Its previous end_date is kept in $trn_so_reset,
                //# and the new SO row id in $trn_so_delete, so delete_data can undo both if a later step fails
                //# TEMP: disabled together with the SO slot check above, there is no $so_detail to link the new employee to
                // if (isset($nik_rehire_so)) {
                //     //# NIK lama dikeluarkan dari SO sehari sebelum tanggal awal, sama seperti riwayat lainnya
                //     $trn_so_lama = TrnSOModel::where('nik', $nik_rehire_so)->where(function ($query) use ($tanggal_awal_so) {
                //         $query->whereNull('end_date')->orWhere('end_date', '>=', $tanggal_awal_so);
                //     })->get();
                //     foreach ($trn_so_lama as $so_lama) {
                //         $trn_so_reset[$so_lama->id] = $so_lama->getRawOriginal('end_date');
                //         $so_lama->end_date = Carbon::parse($tanggal_awal_so)->addDays(-1)->format('Y-m-d');
                //         $so_lama->updated_by = $approver_nik;
                //         $so_lama->save();
                //     }
                // }
                // $trn_so = new TrnSOModel();
                // $trn_so->id_so_detail = $so_detail->id;
                // $trn_so->nik = $biodata->nik;
                // $trn_so->start_date = $tanggal_awal_so;
                // $trn_so->created_by = $approver_nik;
                // $trn_so->updated_by = $approver_nik;
                // $trn_so->save();
                // $trn_so_delete[] = $trn_so->id;

                //# Riwayat Tingkat Jabatan
                if ($ep['tipe_rekrut'] == 'rehire') {
                    $riwayat_tingkat_jabatan = TrnRiwayatTingkatJabatanModel::where('nik', $ep['nik_rehire'])->where(function ($query) {
                        $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
                    })->orderBy('id', 'desc')->first();
                    if (! isset($riwayat_tingkat_jabatan)) {
                        throw new Exception('Job level history for '.$ep['nik_rehire'].' not found', 1);
                    }
                    $riwayat_tingkat_jabatan->tanggal_akhir = Carbon::parse($ep['tanggal_awal'])->addDays(-1)->format('Y-m-d');
                    $riwayat_tingkat_jabatan->save();
                    $riwayat_tingkat_jabatan_reset[] = $riwayat_tingkat_jabatan->id;
                }
                $riwayat_tingkat_jabatan = new TrnRiwayatTingkatJabatanModel();
                $riwayat_tingkat_jabatan->nik = $biodata->nik;
                $tingkat_jabatan = TingkatJabatanModel::where('kode', $ep['kode_tingkat_jabatan'])->first();
                $riwayat_tingkat_jabatan->kode_tingkat_jabatan = $tingkat_jabatan->kode;
                $riwayat_tingkat_jabatan->tanggal_awal = $ep['tanggal_awal'];
                $riwayat_tingkat_jabatan->tanggal_akhir = '2999-12-31';
                $riwayat_tingkat_jabatan->created_by = $approver_nik;
                $riwayat_tingkat_jabatan->updated_by = $approver_nik;
                $riwayat_tingkat_jabatan->save();
                $riwayat_tingkat_jabatan_delete[] = $riwayat_tingkat_jabatan->id;

                //# Riwayat Tipe Karyawan
                if ($ep['tipe_rekrut'] == 'rehire') {
                    $riwayat_tipe_karyawan = TrnRiwayatTipeKaryawanModel::where('nik', $ep['nik_rehire'])->where(function ($query) {
                        $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', Carbon::now()->format('Y-m-d'));
                    })->orderBy('id', 'desc')->first();
                    if (! isset($riwayat_tipe_karyawan)) {
                        throw new Exception('Employee type history for '.$ep['nik_rehire'].' not found', 1);
                    }
                    $riwayat_tipe_karyawan->tanggal_akhir = Carbon::parse($ep['tanggal_awal'])->addDays(-1)->format('Y-m-d');
                    $riwayat_tipe_karyawan->save();
                    $riwayat_tipe_karyawan_reset[] = $riwayat_tipe_karyawan->id;
                }
                $riwayat_tipe_karyawan = new TrnRiwayatTipeKaryawanModel();
                $riwayat_tipe_karyawan->nik = $biodata->nik;
                $tipe_karyawan = TipeKaryawanModel::where('kode', $ep['kode_tipe_karyawan'])->first();
                $riwayat_tipe_karyawan->kode_tipe_karyawan = $tipe_karyawan->kode;
                $riwayat_tipe_karyawan->tanggal_awal = $ep['tanggal_awal'];
                $riwayat_tipe_karyawan->tanggal_akhir = '2999-12-31';
                $riwayat_tipe_karyawan->tanggal_akhir_kontrak = isset($ep['tanggal_akhir']) && $tipe_karyawan->bulan > 0 ? $ep['tanggal_akhir'] : null;
                $riwayat_tipe_karyawan->created_by = $approver_nik;
                $riwayat_tipe_karyawan->updated_by = $approver_nik;
                $riwayat_tipe_karyawan->save();
                $riwayat_tipe_karyawan_delete[] = $riwayat_tipe_karyawan->id;

                $perusahaan = PerusahaanModel::where('kode', $ep['kode_perusahaan'])->first();

                DB::connection('hr_transaksi_2026')->commit();

                //# Contact Information
                foreach ($data['contact_information']['data'] as $ci) {
                    DB::connection('hr_master_2026')->beginTransaction();

                    if ($ci['tipe_kontak'] == 'telepon') {
                        if ($ci['primary'] == 'yes') {
                            if (isset($biodata->no_telp_01)) {
                                $biodata->no_telp_02 = $biodata->no_telp_01;
                                $biodata->no_telp_01 = $ci['kontak'];
                            } else {
                                $biodata->no_telp_01 = $ci['kontak'];
                            }
                        } else {
                            if (! isset($biodata->no_telp_01)) {
                                $biodata->no_telp_01 = $ci['kontak'];
                            } elseif (! isset($biodata->no_telp_02)) {
                                $biodata->no_telp_02 = $ci['kontak'];
                            }
                        }
                    } elseif ($ci['tipe_kontak'] == 'email') {
                        if ($ci['tipe'] == 'kerja') {
                            if ($ci['primary'] == 'yes') {
                                $biodata->email_kantor = $ci['kontak'];
                            } else {
                                if (! isset($biodata->email_kantor)) {
                                    $biodata->email_kantor = $ci['kontak'];
                                }
                            }
                        } elseif ($ci['tipe'] == 'pribadi') {
                            if ($ci['primary'] == 'no') {
                                $biodata->email_pribadi = $ci['kontak'];
                            } else {
                                if (! isset($biodata->email_pribadi)) {
                                    $biodata->email_pribadi = $ci['kontak'];
                                }
                            }
                        }
                    }

                    $biodata->updated_by = $approver_nik;
                    $biodata->save();

                    DB::connection('hr_master_2026')->commit();
                }

                //# Alamat
                foreach ($data['address']['data'] as $a) {
                    DB::connection('hr_master_2026')->beginTransaction();

                    if ($a['domisili'] == 'yes') {
                        $biodata->alamat_ktp = $a['alamat_ktp'];
                        $biodata->alamat_domisili = $a['alamat_ktp'];
                    } else {
                        $biodata->alamat_ktp = $a['alamat_ktp'];
                        $biodata->alamat_domisili = $a['alamat_domisili'];
                    }
                    $biodata->updated_by = $approver_nik;
                    $biodata->save();

                    DB::connection('hr_master_2026')->commit();
                }

                //# Keluarga
                //# Draft family id => new trn_keluarga id, the additional family of BPJS Kesehatan is copied with it
                /** @var array<int, int> $keluarga_by_draft_family */
                $keluarga_by_draft_family = [];
                foreach ($data['family']['data'] as $f) {
                    DB::connection('hr_transaksi_2026')->beginTransaction();

                    $relasi_keluarga = new TrnKeluargaModel();
                    $relasi_keluarga->nik = $biodata->nik;
                    $relasi_keluarga->relasi = $f['relasi'];
                    $relasi_keluarga->nama_keluarga = $f['nama'];
                    $relasi_keluarga->tanggal_lahir = $f['tanggal_lahir'];
                    $relasi_keluarga->tanggal_nikah = $f['tanggal_nikah'];
                    $relasi_keluarga->kode_status_pernikahan = $f['kode_status_pernikahan'];
                    $relasi_keluarga->hidup = $f['masih_hidup'] == 'yes' ? 1 : 0;
                    $relasi_keluarga->jenis_kelamin = $f['jekel'];
                    $relasi_keluarga->nik_karyawan = $f['nik_karyawan'];
                    $relasi_keluarga->created_by = $approver_nik;
                    $relasi_keluarga->updated_by = $approver_nik;
                    $relasi_keluarga->save();
                    $riwayat_keluarga_delete[] = $relasi_keluarga->id;
                    $keluarga_by_draft_family[$f['id']] = $relasi_keluarga->id;

                    DB::connection('hr_transaksi_2026')->commit();
                }

                //# Pendidikan Formal
                foreach ($data['formal_education']['data'] as $e) {
                    DB::connection('hr_transaksi_2026')->beginTransaction();

                    $pendidikan_formal = new TrnPendidikanModel();
                    $pendidikan_formal->nik = $biodata->nik;
                    $pendidikan_formal->kode_institusi = $e['kode_institusi'];
                    $pendidikan_formal->kode_jurusan_pendidikan = $e['kode_jurusan_pendidikan'];
                    $pendidikan_formal->tingkat_pendidikan = $e['tingkat_edukasi'];
                    $pendidikan_formal->nama_fakultas = $e['nama_fakultas'];
                    $pendidikan_formal->gpa_score = $e['gpa_score'];
                    $pendidikan_formal->tahun_mulai = $e['tahun_mulai'];
                    $pendidikan_formal->tahun_akhir = $e['tahun_akhir'];
                    $pendidikan_formal->is_last_education = $e['edukasi_terakhir'] == 'yes' ? 1 : 0;
                    $pendidikan_formal->created_by = $approver_nik;
                    $pendidikan_formal->updated_by = $approver_nik;
                    $pendidikan_formal->save();
                    $riwayat_edukasi_delete[] = $pendidikan_formal->id;

                    DB::connection('hr_transaksi_2026')->commit();
                }

                //# Identity Card
                foreach ($data['identity_card']['data'] as $ic) {
                    DB::connection('hr_transaksi_2026')->beginTransaction();

                    $kartu_identitas = new TrnKartuTandaPengenalModel();
                    $kartu_identitas->nik = $biodata->nik;
                    $kartu_identitas->tipe_kartu = $ic["tipe_kartu"];
                    $kartu_identitas->nomor_kartu = $ic["nomor_kartu"];
                    ## Drafts saved before the default existed can still have no expiry date
                    $kartu_identitas->tanggal_kadaluarsa = isset($ic["tanggal_kadaluarsa"]) && $ic["tanggal_kadaluarsa"] !== "" ? $ic["tanggal_kadaluarsa"] : self::KADALUARSA_KARTU_DEFAULT;
                    $kartu_identitas->created_by = $approver_nik;
                    $kartu_identitas->updated_by = $approver_nik;
                    $kartu_identitas->save();
                    $riwayat_identitas_delete[] = $kartu_identitas->id;

                    DB::connection('hr_transaksi_2026')->commit();
                }

                //# Job Experience
                foreach ($data['job_experience']['data'] as $je) {
                    DB::connection('hr_transaksi_2026')->beginTransaction();

                    $pengalaman_kerja = new TrnPengalamanKerjaModel();
                    $pengalaman_kerja->nik = $biodata->nik;
                    $pengalaman_kerja->nama_jabatan = $je['nama_jabatan'];
                    $pengalaman_kerja->nama_perusahaan = $je['nama_perusahaan'];
                    $pengalaman_kerja->tanggal_awal = $je['tanggal_awal'];
                    $pengalaman_kerja->tanggal_akhir = $je['tanggal_akhir'];
                    $pengalaman_kerja->created_by = $approver_nik;
                    $pengalaman_kerja->updated_by = $approver_nik;
                    $pengalaman_kerja->save();
                    $riwayat_pengalaman_delete[] = $pengalaman_kerja->id;

                    DB::connection('hr_transaksi_2026')->commit();
                }

                //# Emergency Contact
                foreach ($data['emergency_contact']['data'] as $ec) {
                    DB::connection('hr_master_2026')->beginTransaction();

                    $emergency_contact = new TrnEmergencyContactModel();
                    $emergency_contact->nik = $biodata->nik;
                    $emergency_contact->nama = $ec['nama_kontak'];
                    $emergency_contact->nomor = $ec['nomor_kontak'];
                    $emergency_contact->relasi = $ec['relasi_kontak'];
                    $emergency_contact->created_by = $approver_nik;
                    $emergency_contact->updated_by = $approver_nik;
                    $emergency_contact->save();
                    $emergency_contact_delete[] = $emergency_contact->id;

                    DB::connection('hr_master_2026')->commit();
                }

                //# POH
                foreach ($data['poh']['data'] as $p) {
                    DB::connection('hr_transaksi_2026')->beginTransaction();

                    $trn_poh = new TrnPOHModel();
                    $trn_poh->nik = $biodata->nik;
                    $trn_poh->kode_provinsi = $p['kode_provinsi'];
                    $trn_poh->tanggal_efektif = $p['tanggal_efektif'];
                    $trn_poh->deskripsi = $p['deskripsi'];
                    $trn_poh->created_by = $approver_nik;
                    $trn_poh->updated_by = $approver_nik;
                    $trn_poh->save();
                    $riwayat_poh_delete[] = $trn_poh->id;

                    DB::connection('hr_transaksi_2026')->commit();
                }

                //# Tabungan
                foreach ($data['bank_account']['data'] as $tb) {
                    DB::connection('hr_transaksi_2026')->beginTransaction();

                    $trn_bank_karyawan = new TrnTabunganKaryawanModel();
                    $trn_bank_karyawan->nik = $biodata->nik;
                    $trn_bank_karyawan->kode_bank = $tb['kode_bank'];
                    $trn_bank_karyawan->nomor_akun = $tb['nomor_akun'];
                    $trn_bank_karyawan->atas_nama = $tb['atas_nama'];
                    $trn_bank_karyawan->tipe_akun = $tb['tipe_akun'];
                    $trn_bank_karyawan->id_bank_perusahaan = $tb['id_trn_bank_perusahaan'];
                    $trn_bank_karyawan->created_by = $approver_nik;
                    $trn_bank_karyawan->updated_by = $approver_nik;
                    $trn_bank_karyawan->save();
                    $bank_karyawan_delete[] = $trn_bank_karyawan->id;

                    DB::connection('hr_transaksi_2026')->commit();
                }

                //# PPH-21 Status
                foreach ($data['pph_status']['data'] as $ps) {
                    DB::connection('payroll_2026')->beginTransaction();

                    $trn_template_pph = new TrnPPHTemplateModel();
                    $trn_template_pph->nik = $biodata->nik;
                    $trn_template_pph->id_template_pph = $ps['id_pph_template'];
                    $trn_template_pph->tanggal_efektif = $ps['tanggal_awal'];
                    $trn_template_pph->created_by = $approver_nik;
                    $trn_template_pph->updated_by = $approver_nik;
                    $trn_template_pph->save();
                    $pph_template_delete[] = $trn_template_pph->id;

                    $status_pph = new TrnPPHStatusModel();
                    $status_pph->nik = $biodata->nik;
                    $status_pph->id_pph_template = $ps['id_pph_template'];
                    $status_pph->tanggal_awal = $ps['tanggal_awal'];
                    $status_pph->tanggal_akhir = '2999-12-31';
                    $status_pph->ktp_as_npwp = $ps['ktp_as_npwp'] == 'yes' ? 1 : 0;
                    $status_pph->link_to_payroll = $ps['link_to_payroll'] == 'yes' ? 1 : 0;
                    $status_pph->created_by = $approver_nik;
                    $status_pph->updated_by = $approver_nik;
                    $status_pph->save();
                    $pph_status_delete[] = $status_pph->id;

                    $trn_kpp = new TrnKPPModel();
                    $trn_kpp->nik = $biodata->nik;
                    $trn_kpp->kode_kpp = $ps['kode_kpp'];
                    $trn_kpp->tanggal_awal = $ps['tanggal_awal'];
                    $trn_kpp->created_by = $approver_nik;
                    $trn_kpp->updated_by = $approver_nik;
                    $trn_kpp->save();
                    $trn_kpp_delete[] = $trn_kpp->id;

                    $trn_ptkp = new TrnPTKPModel();
                    $trn_ptkp->nik = $biodata->nik;
                    $trn_ptkp->kode_tipe_ptkp = $ps['kode_ptkp'];
                    $trn_ptkp->tanggal_awal = $ps['tanggal_awal'];
                    $trn_ptkp->created_by = $approver_nik;
                    $trn_ptkp->updated_by = $approver_nik;
                    $trn_ptkp->save();
                    $trn_ptkp_delete[] = $trn_ptkp->id;

                    DB::connection('payroll_2026')->commit();

                    DB::connection('hr_master_2026')->beginTransaction();

                    $biodata->nomor_npwp = $ps['nomor_npwp'];
                    $biodata->alamat_npwp = $ps['alamat_npwp'];
                    $biodata->updated_by = $approver_nik;
                    $biodata->save();

                    DB::connection('hr_master_2026')->commit();
                }

                //# Salary, 1 salary template and 1 nomor surat per employee
                $trn_template_gaji = null;
                $nomor_surat = null;
                foreach ($data['salary']['data'] as $sl) {
                    DB::connection('payroll_2026')->beginTransaction();

                    if (! isset($trn_template_gaji)) {
                        $trn_template_gaji = new TrnTemplateGajiModel();
                        $trn_template_gaji->nik = $biodata->nik;
                        $trn_template_gaji->kode_template_gaji = $sl['kode_template_gaji'];
                        $trn_template_gaji->tanggal_efektif = $sl['tanggal_efektif'];
                        $trn_template_gaji->created_by = $approver_nik;
                        $trn_template_gaji->updated_by = $approver_nik;
                        $trn_template_gaji->save();
                        $salary_template_delete[] = $trn_template_gaji->id;
                    }

                    if (! isset($nomor_surat)) {
                        $curr_date = Carbon::now();
                        $header_surat = $curr_date->year.'/'.str_pad($curr_date->month, 2, '0', STR_PAD_LEFT).'/'.$perusahaan->inisial.'/';
                        $nomor_surat = $this->generate_nomor_surat($header_surat, [new TrnKomponenGajiModel()]);
                    }

                    $trn_gaji = new TrnKomponenGajiModel();
                    $trn_gaji->id_trn_template_gaji = $trn_template_gaji->id;
                    $trn_gaji->nomor_surat = $header_surat.$nomor_surat;
                    $trn_gaji->kode_komponen_gaji = $sl['kode_komponen_gaji'];
                    $trn_gaji->prorate = $sl['prorate'] == 'yes' ? 1 : 0;
                    $trn_gaji->tanggal_efektif = $sl['tanggal_efektif'];
                    $trn_gaji->deskripsi = $sl['deskripsi'];
                    $trn_gaji->upah = $sl['upah'];
                    $trn_gaji->sk_gaji = 1;
                    $trn_gaji->created_by = $approver_nik;
                    $trn_gaji->updated_by = $approver_nik;
                    $trn_gaji->save();
                    $salary_delete[] = $trn_gaji->id;

                    DB::connection('payroll_2026')->commit();
                }

                //# BPJS TK
                foreach ($data['bpjs_tk']['data'] as $bpjs) {
                    DB::connection('payroll_2026')->beginTransaction();

                    $trn_bpjs_tk = new TrnBPJSTKModel();
                    $trn_bpjs_tk->nik = $biodata->nik;
                    $trn_bpjs_tk->nomor_member = $bpjs['nomor_member'];
                    $trn_bpjs_tk->tanggal_membership = $bpjs['tanggal_membership'];
                    $trn_bpjs_tk->tanggal_akhir = '2999-12-31';
                    $trn_bpjs_tk->created_by = $approver_nik;
                    $trn_bpjs_tk->updated_by = $approver_nik;
                    $trn_bpjs_tk->save();
                    $bpjs_tk_delete[] = $trn_bpjs_tk->id;

                    $trn_npp_bpjs_tk = new TrnNPPBPJSTKModel();
                    $trn_npp_bpjs_tk->nik = $biodata->nik;
                    $trn_npp_bpjs_tk->kode_bpjs = $bpjs['kode_bpjs'];
                    $trn_npp_bpjs_tk->kode_npp = $bpjs['kode_npp'];
                    $trn_npp_bpjs_tk->tanggal_awal = $bpjs['tanggal_membership'];
                    $trn_npp_bpjs_tk->tanggal_akhir = '2999-12-31';
                    $trn_npp_bpjs_tk->created_by = $approver_nik;
                    $trn_npp_bpjs_tk->updated_by = $approver_nik;
                    $trn_npp_bpjs_tk->save();
                    $trn_bpjs_tk_delete[] = $trn_npp_bpjs_tk->id;

                    DB::connection('payroll_2026')->commit();
                }

                //# BPJS Kes
                foreach ($data['bpjs_kes']['data'] as $bpjs) {
                    DB::connection('payroll_2026')->beginTransaction();

                    $trn_bpjs_kes = new TrnBPJSKesModel();
                    $trn_bpjs_kes->nik = $biodata->nik;
                    $trn_bpjs_kes->nomor_member = $bpjs['nomor_member'];
                    $trn_bpjs_kes->tanggal_membership = $bpjs['tanggal_membership'];
                    $trn_bpjs_kes->tanggal_akhir = '2999-12-31';
                    $trn_bpjs_kes->created_by = $approver_nik;
                    $trn_bpjs_kes->updated_by = $approver_nik;
                    $trn_bpjs_kes->save();
                    $bpjs_kes_delete[] = $trn_bpjs_kes->id;

                    $trn_npp_bpjs_kes = new TrnNPPBPJSKesModel();
                    $trn_npp_bpjs_kes->nik = $biodata->nik;
                    $trn_npp_bpjs_kes->kode_npp = $bpjs['kode_npp'];
                    $trn_npp_bpjs_kes->kode_bpjs = $bpjs['kode_bpjs'];
                    $trn_npp_bpjs_kes->tanggal_awal = $bpjs['tanggal_membership'];
                    $trn_npp_bpjs_kes->tanggal_akhir = '2999-12-31';
                    $trn_npp_bpjs_kes->created_by = $approver_nik;
                    $trn_npp_bpjs_kes->updated_by = $approver_nik;
                    $trn_npp_bpjs_kes->save();
                    $trn_bpjs_kes_delete[] = $trn_npp_bpjs_kes->id;

                    //# Additional family: each one is an active BPJS Kesehatan Addition. Removed by delete_data together with $bpjs_kes_delete
                    foreach ($draft->trn_new_employee_bpjs_kes_detail as $draft_detail) {
                        if (! isset($keluarga_by_draft_family[$draft_detail->id_trn_new_employee_family])) {
                            throw new RuntimeException('Additional family of BPJS Kesehatan is not in the family of this employee');
                        }

                        $trn_bpjs_kes_detail = new TrnBPJSKesDetailModel();
                        $trn_bpjs_kes_detail->id_bpjs_kes = $trn_bpjs_kes->id;
                        $trn_bpjs_kes_detail->id_keluarga = $keluarga_by_draft_family[$draft_detail->id_trn_new_employee_family];
                        $trn_bpjs_kes_detail->active = 1;
                        $trn_bpjs_kes_detail->created_by = $approver_nik;
                        $trn_bpjs_kes_detail->updated_by = $approver_nik;
                        $trn_bpjs_kes_detail->save();
                    }

                    DB::connection('payroll_2026')->commit();
                }

                //# Last SPT
                foreach ($data['last_spt']['data'] as $spt) {
                    DB::connection('payroll_2026')->beginTransaction();

                    $lastspt = new LastSPTModel();
                    $lastspt->nik = $biodata->nik;
                    $lastspt->spt_process = $spt['spt_process'];
                    $lastspt->spt13 = $spt['spt13'];
                    $lastspt->spt18 = $spt['spt18'];
                    $lastspt->created_by = $approver_nik;
                    $lastspt->updated_by = $approver_nik;
                    // The draft was approved by a person, so its Last SPT rows arrive approved instead of waiting for a second approval
                    $lastspt->approved_by = $approver_nik;
                    $lastspt->approved_at = Carbon::now()->format('Y-m-d H:i:s');
                    $lastspt->save();
                    $last_spt_delete[] = $lastspt->id;

                    DB::connection('payroll_2026')->commit();
                }

                //# Approved stamp of the draft
                DB::connection('hr_transaksi_2026')->beginTransaction();

                $now = Carbon::now()->format('Y-m-d H:i:s');
                $draft->approved_at = $now;
                $draft->approved_by = $approver_nik;
                $draft->updated_at = $now;
                $draft->updated_by = $approver_nik;
                $draft->save();

                DB::connection('hr_transaksi_2026')->commit();
            } catch (Throwable $e) {
                Log::error($e);
                DB::connection('hr_master_2026')->rollback();
                DB::connection('hr_transaksi_2026')->rollback();
                DB::connection('payroll_2026')->rollback();
                $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete, $trn_so_delete, $trn_so_reset);

                $res['message'] = $e instanceof Exception && $e->getCode() === 1 ? $e->getMessage() : 'There is an error approving new employee';
                $res['data'] = [
                    'approved' => $approved,
                    'skipped' => $skipped,
                    'failed' => ['id' => $draft->id, 'message' => $res['message']],
                    'not_processed' => array_values(array_slice($ids, $position + 1)),
                    'medical_generate' => $medical_generate ?? [],
                ];

                return $this->jsonFalse($res);
            }

            //# After the employee is committed: shift, ESS role, medical and cuti. Any failure here blocks the approval: the new rows and the employee are removed again
            //# (ess_transaction and hr_access are other connections, so they can't be rolled back with the employee), the draft goes back to not approved,
            //# and the response says which step failed
            $langkah = 'shift';
            try {
                $now_ess = Carbon::now()->format('Y-m-d H:i:s');

                $trn_shift = new TrnShiftModel();
                $trn_shift->nik = $biodata->nik;
                $trn_shift->kode_shift = $kode_shift_baru;
                $trn_shift->tanggal_awal = Carbon::parse($ep['tanggal_awal'])->format('Y-m-d');
                $trn_shift->tanggal_akhir = '2999-12-31';
                $trn_shift->created_at = $now_ess;
                $trn_shift->created_by = $approver_nik;
                $trn_shift->updated_at = $now_ess;
                $trn_shift->updated_by = $approver_nik;
                $trn_shift->save();

                $langkah = 'role';
                TrnUserRoleModel::insert(['nik' => $biodata->nik, 'role_id' => $role_baru->id, 'created_at' => $now_ess, 'created_by' => $approver_nik]);

                $langkah = 'medical';
                //# ESS (medical): saldo medical karyawan baru (juga rehire, dihitung sebagai karyawan baru tanpa saldo NIK lama) dibuat dari template medical yang cocok
                //# (lokasi dari posisi, jenis kelamin, status nikah, grup tingkat jabatan, tipe karyawan). Masa kerja, gaji pokok (I01) dan template dibaca pada tanggal bergabung,
                //# atau hari ini kalau tanggal bergabung sudah lewat. Periodenya tahun tanggal itu, jadi yang approve telat hanya dapat periode berjalan
                //# - baris yang syarat masa kerjanya belum terpenuhi tidak dibuat dan dikembalikan di response (pending + tanggal_berhak), HR menjalankan generate_medical (nik) setelah tanggal itu
                //# - tidak ada template yang cocok: approve gagal dengan pesan "Medical template not found" (alasannya ada di data.failed.detail), karyawan dihapus lagi
                //# - gagal membuat saldo: approve gagal, karyawan dihapus lagi
                //# Unposting karyawan baru menghapus saldo ini (diblokir kalau sudah ada pemakaian)
                //# Rehire: saldo medical NIK lama yang masih berlaku disalin ke NIK baru (amount = amount - used), tidak membuat saldo dari template (lihat salin_saldo_medical_rehire)
                if ($ep['tipe_rekrut'] == 'rehire') {
                    $medical_carryover[$draft->id] = $this->salin_saldo_medical_rehire($ep['nik_rehire'], $biodata->nik, $this->tanggal_mulai_saldo_rehire($ep['tanggal_bergabung']), $approver_nik);
                } else {
                    $medical_generate[$draft->id] = TemplateMedicalModel::generate_karyawan($biodata->nik, Carbon::parse($ep['tanggal_bergabung'])->format('Y-m-d'), null, $approver_nik, 'employee:'.$draft->id);

                    if (($medical_generate[$draft->id]['status'] ?? null) === 'failed') {
                        throw new Exception($medical_generate[$draft->id]['reason'] ?? 'Failed to generate medical', 1);
                    }
                    if (! empty($medical_generate[$draft->id]['no_template'])) {
                        throw new Exception('Medical template not found', 1);
                    }
                }

                $langkah = 'cuti';
                //# ESS (cuti): karyawan baru dapat plafon cuti 0 mulai 1 Januari tahun bergabung supaya bisa pinjam cuti, hari pinjam tetap tanpa id_plafon dan dilunasi generate_cuti berikutnya.
                //# Rehire: semua plafon NIK lama disalin persis, amount dikurangi pemakaiannya, error kalau NIK lama tidak punya plafon (lihat buat_plafon_cuti)
                $this->buat_plafon_cuti($biodata->nik, $ep['tipe_rekrut'] == 'rehire' ? $ep['nik_rehire'] : null, $ep['tanggal_bergabung'], $ep['kode_perusahaan'], $approver_nik);

                $langkah = 'akun';
                //# Login account (hr_master.users): only nik, created_by and updated_by are set, the other columns use the table defaults (default password, ESS mobile on, HRIS web off, active).
                //# A rehire gets a new account for the new NIK, the account of the old NIK is not changed
                $akun = new User();
                $akun->nik = $biodata->nik;
                $akun->created_by = $approver_nik;
                $akun->updated_by = $approver_nik;
                $akun->save();
            } catch (Throwable $e) {
                Log::error($e);

                $message = $e instanceof Exception && $e->getCode() === 1
                    ? $e->getMessage()
                    : ['shift' => 'Failed to create shift', 'role' => 'Failed to assign ESS role', 'medical' => $ep['tipe_rekrut'] == 'rehire' ? 'Failed to carry over medical' : 'Failed to generate medical', 'cuti' => 'Failed to create cuti plafon', 'akun' => 'Failed to create user account'][$langkah];

                //# Undo: ESS rows first (committed at once, they point at the employee), then the same cleanup as a failed approval, then the draft is open again
                try {
                    $this->hapus_ess_karyawan($biodata->nik);
                    $this->delete_data($biodata_delete, $riwayat_detail_perusahaan_delete, $riwayat_posisi_delete, $riwayat_tingkat_jabatan_delete, $riwayat_tipe_karyawan_delete, $biodata_reset, $riwayat_detail_perusahaan_reset, $riwayat_posisi_reset, $riwayat_tingkat_jabatan_reset, $riwayat_tipe_karyawan_reset, $riwayat_keluarga_delete, $riwayat_edukasi_delete, $riwayat_identitas_delete, $riwayat_pengalaman_delete, $emergency_contact_delete, $riwayat_poh_delete, $bank_karyawan_delete, $pph_template_delete, $pph_status_delete, $trn_kpp_delete, $trn_ptkp_delete, $salary_template_delete, $salary_delete, $bpjs_tk_delete, $trn_bpjs_tk_delete, $bpjs_kes_delete, $trn_bpjs_kes_delete, $last_spt_delete, $trn_so_delete, $trn_so_reset);
                    TrnNewEmployeeModel::where('id', $draft->id)->update(['approved_at' => null, 'approved_by' => null]);
                } catch (Throwable $undo) {
                    Log::error($undo);
                    $message .= ' (the new employee could not be removed completely, please contact HRIS)';
                }

                $res['message'] = $message;
                $res['data'] = [
                    'approved' => $approved,
                    'skipped' => $skipped,
                    'failed' => ['id' => $draft->id, 'message' => $message, 'detail' => $medical_generate[$draft->id]['reason'] ?? null],
                    'not_processed' => array_values(array_slice($ids, $position + 1)),
                    'medical_generate' => $medical_generate ?? [],
                ];

                return $this->jsonFalse($res);
            }

            $approved[$draft->id] = $biodata->nik;
        }

        $res['message'] = 'New employee approved successfully';
        $res['data'] = [
            'approved' => $approved,
            'skipped' => $skipped,
            'medical_generate' => $medical_generate ?? [],
            'medical_carryover' => $medical_carryover ?? [],
        ];

        return $this->jsonTrue($res);
    }

    //# Rehire: saldo is carried over from the old NIK, so it must still be valid on the new start date. The join date, or today when the join date has already passed (same as generate_karyawan)
    private function tanggal_mulai_saldo_rehire(string $tanggal_bergabung): string
    {
        return max(Carbon::parse($tanggal_bergabung)->format('Y-m-d'), Carbon::today()->format('Y-m-d'));
    }

    //# Rehire: copies the old NIK's saldo medical that is still valid on $mulai to the new NIK, amount = amount - used and used = 0, so the new NIK has the old remaining.
    //# The old rows are not changed. A saldo of a family member (id_keluarga) is moved to the same person in the new NIK's trn_keluarga (relasi + nama + tanggal lahir),
    //# a person who is not in the new family is skipped and returned. One transaction on ess_transaction, a failure rolls back and throws.
    //# Returns ['copied' => int, 'skipped_family' => [['kode_medical', 'id_keluarga', 'start_date', 'reason']]]
    private function salin_saldo_medical_rehire(string $nik_lama, string $nik_baru, string $mulai, string $by): array
    {
        $kunci = function (TrnKeluargaModel $keluarga): string {
            return implode('|', [$keluarga->relasi, mb_strtolower(trim((string) $keluarga->nama_keluarga)), isset($keluarga->tanggal_lahir) ? Carbon::parse($keluarga->tanggal_lahir)->format('Y-m-d') : '']);
        };

        /** @var array<int, int> $keluarga_baru old trn_keluarga id => new trn_keluarga id */
        $keluarga_baru = [];
        $baru_by_kunci = TrnKeluargaModel::where('nik', $nik_baru)->get()->keyBy($kunci);
        foreach (TrnKeluargaModel::where('nik', $nik_lama)->get() as $keluarga_lama) {
            $padanan = $baru_by_kunci->get($kunci($keluarga_lama));
            if (isset($padanan)) {
                $keluarga_baru[$keluarga_lama->id] = $padanan->id;
            }
        }

        $result = ['copied' => 0, 'skipped_family' => []];
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $ess = DB::connection('ess_transaction');

        try {
            $ess->beginTransaction();

            foreach (SaldoMedicalModel::where('nik', $nik_lama)->where('exp_date', '>=', $mulai)->orderBy('id')->get() as $lama) {
                if (isset($lama->id_keluarga) && ! isset($keluarga_baru[$lama->id_keluarga])) {
                    $result['skipped_family'][] = ['kode_medical' => $lama->kode_medical, 'id_keluarga' => $lama->id_keluarga, 'start_date' => $lama->start_date, 'reason' => 'Family member not found in the new employee'];

                    continue;
                }

                $saldo = new SaldoMedicalModel();
                $saldo->nik = $nik_baru;
                $saldo->kode_medical = $lama->kode_medical;
                $saldo->id_medical_plafon = $lama->id_medical_plafon;
                $saldo->id_template_medical = $lama->id_template_medical;
                $saldo->id_template_medical_detail = $lama->id_template_medical_detail;
                $saldo->id_keluarga = isset($lama->id_keluarga) ? $keluarga_baru[$lama->id_keluarga] : null;
                $saldo->sumber = 'generate';
                $saldo->level = $lama->level;
                $saldo->amount = $lama->amount - $lama->used;
                $saldo->plafon_proporsional = $lama->plafon_proporsional;
                $saldo->used = 0;
                $saldo->start_date = $lama->start_date;
                $saldo->exp_date = $lama->exp_date;
                $saldo->created_at = $now;
                $saldo->created_by = $by;
                $saldo->updated_at = $now;
                $saldo->updated_by = $by;
                $saldo->save();
                $result['copied']++;
            }

            $ess->commit();
        } catch (Throwable $e) {
            if ($ess->transactionLevel() > 0) {
                $ess->rollBack();
            }

            throw $e;
        }

        return $result;
    }

    //# New employee: one plafon cuti of 0 days from 1 January of the join year, valid for the company regulation's durasi_berlaku (months, like generate_cuti), 31 December of that year without a regulation.
    //# The employee can then borrow leave in ESS, the borrowed days keep an empty id_plafon and are settled by the next generate_cuti.
    //# Rehire ($nik_lama set): every plafon of the old NIK is copied as it is (date, exp_date) with amount = amount - its usage, the old rows are not changed.
    //# Usage is counted like get_plafon_cuti: trn_cuti_detail of the plafon whose trn_cuti is not canceled or rejected. An old NIK without any plafon is an error.
    //# One transaction (the default connection reaches ess_transaction by table name), a failure rolls back and throws
    private function buat_plafon_cuti(string $nik, ?string $nik_lama, string $tanggal_bergabung, string $kode_perusahaan, string $by): void
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $rows = [];

        if (isset($nik_lama)) {
            $plafon_lama = TrnPlafonCutiModel::with('detail.trn_cuti')->where('nik', $nik_lama)->orderBy('date')->get();
            if ($plafon_lama->isEmpty()) {
                throw new Exception('Leave balance of the old NIK '.$nik_lama.' not found', 1);
            }

            foreach ($plafon_lama as $lama) {
                $terpakai = $lama->detail->filter(function ($detail) {
                    return isset($detail->trn_cuti) && ! isset($detail->trn_cuti->canceled_at) && ! isset($detail->trn_cuti->rejected_at);
                })->count();

                $rows[] = ['date' => $lama->date, 'exp_date' => $lama->exp_date, 'amount' => $lama->amount - $terpakai];
            }
        } else {
            $tahun = Carbon::parse($tanggal_bergabung)->year;
            $date = Carbon::create($tahun, 1, 1)->startOfDay();

            //# Regulation in force on $date, the latest created, same as generate_cuti
            $regulasi = TrnBatasPlafonCutiModel::where('kode_perusahaan', $kode_perusahaan)->whereDate('tanggal_awal', '<=', $date->format('Y-m-d'))->orderByDesc('id')->first();
            $exp_date = isset($regulasi)
                ? $date->copy()->addMonthsNoOverflow((int) $regulasi->durasi_berlaku)->addDays(-1)
                : Carbon::create($tahun, 12, 31);

            $rows[] = ['date' => $date->format('Y-m-d'), 'exp_date' => $exp_date->format('Y-m-d'), 'amount' => 0];
        }

        try {
            DB::beginTransaction();

            foreach ($rows as $row) {
                $model = new TrnPlafonCutiModel();
                $model->nik = $nik;
                $model->date = $row['date'];
                $model->amount = $row['amount'];
                $model->exp_date = $row['exp_date'];
                $model->created_at = $now;
                $model->created_by = $by;
                $model->updated_at = $now;
                $model->updated_by = $by;
                $model->save();
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    //# Removes what approve created outside hr_master for a new employee: saldo medical (ess_transaction), plafon cuti (ess_transaction), shift (ess_transaction) and role (hr_access).
    //# Saldo medical points at mst_biodata (foreign key) but is another connection than the employee delete, so it must be deleted and COMMITTED before the
    //# employee is deleted: a delete still pending in its own transaction is not seen by the employee delete, which then fails with error 1451.
    //# Used by unposting and by a failed approval. A usage check (leave / medical) is the caller's job
    private function hapus_ess_karyawan(string $nik): void
    {
        $ess = DB::connection('ess_transaction');
        $id_saldo_medical = SaldoMedicalModel::where('nik', $nik)->pluck('id')->all();

        try {
            $ess->beginTransaction();
            SaldoMedicalLanjutanModel::whereIn('id_saldo_baru', $id_saldo_medical)->delete();
            SaldoMedicalModel::whereIn('id', $id_saldo_medical)->delete();
            TrnShiftModel::where('nik', $nik)->delete();
            $ess->commit();
        } catch (Throwable $e) {
            if ($ess->transactionLevel() > 0) {
                $ess->rollBack();
            }

            throw $e;
        }

        //# Plafon cuti points at mst_biodata (foreign key) too, so it goes before the employee delete. The caller has checked that no leave uses it
        TrnPlafonCutiModel::where('nik', $nik)->delete();

        //# Login account (hr_master.users) points at mst_biodata (foreign key, no cascade) too, so it goes before the employee delete
        User::where('nik', $nik)->delete();

        TrnUserRoleModel::where('nik', $nik)->delete();
    }

    public function unposting_employee(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (($input['id'] ?? '') === '') {
            $res['message'] = 'Id is required!';

            return $this->jsonFalse($res);
        }

        $draft = TrnNewEmployeeModel::where('id', $input['id'])->first();

        if (! isset($draft)) {
            $res['message'] = 'New employee not found';

            return $this->jsonFalse($res);
        }

        if (! isset($draft->approved_at)) {
            $res['message'] = 'New employee has not been approved';

            return $this->jsonFalse($res);
        }

        //# Nilai asli tanggal_resign dan riwayat karyawan lama sudah ditimpa saat approve, jadi tidak bisa dipulihkan
        if ($draft->tipe_rekrut == 'rehire') {
            $res['message'] = 'Rehire cannot be unposted';

            return $this->jsonFalse($res);
        }

        //# NIK hasil approve tidak disimpan di draft
        if (! empty($draft->nik_manual)) {
            $biodata = BiodataModel::where('nik', $draft->nik_manual)->first();
        } else {
            $kandidat = BiodataModel::where('nama', $draft->nama)
                ->where('tanggal_lahir', $draft->tanggal_lahir)
                ->where('tanggal_bergabung', $draft->tanggal_bergabung)
                ->where('created_by', $draft->approved_by)
                ->get();
            $biodata = $kandidat->count() === 1 ? $kandidat->first() : null;
        }

        if (! isset($biodata)) {
            $res['message'] = 'Employee created from this draft cannot be identified';

            return $this->jsonFalse($res);
        }

        $target_nik = $biodata->nik;

        //# Karyawan dihapus permanen, jadi tidak boleh ada data lain di luar yang dibuat oleh approve
        $ada_transaksi = TrnPCNModel::where('nik', $target_nik)->exists()
            || TrnTerminasiModel::where('nik', $target_nik)->exists()
            || TrnPelanggaranModel::where('nik', $target_nik)->exists()
            || TrnGajiFinalModel::where('nik', $target_nik)->exists()
            || TrnPinjamanModel::where('nik', $target_nik)->exists()
            || TrnJadwalGajiModel::where('nik', $target_nik)->exists();

        foreach ([TrnRiwayatDetailPerusahaanModel::class, TrnRiwayatPosisiModel::class, TrnRiwayatTingkatJabatanModel::class, TrnRiwayatTipeKaryawanModel::class, TrnSOModel::class] as $model) {
            if ($model::where('nik', $target_nik)->count() > 1) {
                $ada_transaksi = true;
            }
        }

        if ($ada_transaksi) {
            $res['message'] = 'Employee already has other transactions, cannot be unposted';

            return $this->jsonFalse($res);
        }

        //# Saldo cuti / medical yang dibuat otomatis diabaikan, hanya pemakaiannya yang memblokir
        $id_plafon_cuti = TrnPlafonCutiModel::where('nik', $target_nik)->pluck('id')->all();
        $id_saldo_medical = SaldoMedicalModel::where('nik', $target_nik)->pluck('id')->all();

        if (TrnCutiDetailModel::whereIn('id_plafon', $id_plafon_cuti)->exists() || SaldoMedicalUsageModel::whereIn('id_saldo_medical', $id_saldo_medical)->exists()) {
            $res['message'] = 'Employee already has leave or medical usage, cannot be unposted';

            return $this->jsonFalse($res);
        }

        //# Hari pinjam cuti tidak punya id_plafon (hutang sampai generate_cuti), jadi tidak terlihat di atas. trn_cuti.nik punya foreign key ke mst_biodata tanpa cascade,
        //# jadi karyawan dengan pengajuan cuti apa pun (juga yang ditolak / dibatalkan) tidak bisa dihapus
        if (TrnCutiModel::where('nik', $target_nik)->exists()) {
            $res['message'] = 'Employee already has leave requests, cannot be unposted';

            return $this->jsonFalse($res);
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');

        //# Same as approve: the failed step is named in the message ('ess' = shift, role and medical, 'employee' = the employee and the rest)
        $langkah = 'ess';
        try {
            //# Saldo medical, shift dan role yang dibuat saat approve ikut dihapus, pemakaiannya sudah dicek di atas.
            //# Ini koneksi lain (ess_transaction, hr_access) dan harus sudah commit sebelum karyawan dihapus, kalau tidak hapus karyawan gagal (foreign key trn_saldo_medical).
            //# Konsekuensinya: kalau penghapusan di bawah gagal, saldo medical sudah hilang dan bisa dibuat lagi lewat generate_medical (nik)
            $this->hapus_ess_karyawan($target_nik);

            $langkah = 'employee';
            //# Semua model lain memakai koneksi default hr_master_2026 (nama tabel lintas database), jadi transaksi ini yang berlaku
            DB::connection('hr_master_2026')->beginTransaction();

            //# Payroll
            $id_template_gaji = TrnTemplateGajiModel::where('nik', $target_nik)->pluck('id')->all();
            TrnKomponenGajiModel::whereIn('id_trn_template_gaji', $id_template_gaji)->delete();
            TrnTemplateGajiModel::where('nik', $target_nik)->delete();

            //# Additional family points to trn_bpjs_kes (foreign key), so it goes before the memberships
            TrnBPJSKesDetailModel::whereIn('id_bpjs_kes', TrnBPJSKesModel::where('nik', $target_nik)->select('id'))->delete();

            foreach ([TrnPPHTemplateModel::class, TrnPPHStatusModel::class, TrnKPPModel::class, TrnPTKPModel::class, TrnBPJSTKModel::class, TrnNPPBPJSTKModel::class, TrnBPJSKesModel::class, TrnNPPBPJSKesModel::class, LastSPTModel::class] as $model) {
                $model::where('nik', $target_nik)->delete();
            }

            //# HR Transaksi
            foreach ([TrnSOModel::class, TrnRiwayatDetailPerusahaanModel::class, TrnRiwayatPosisiModel::class, TrnRiwayatTingkatJabatanModel::class, TrnRiwayatTipeKaryawanModel::class, TrnKeluargaModel::class, TrnPendidikanModel::class, TrnKartuTandaPengenalModel::class, TrnPengalamanKerjaModel::class, TrnPOHModel::class, TrnTabunganKaryawanModel::class] as $model) {
                $model::where('nik', $target_nik)->delete();
            }

            //# HR Master
            TrnEmergencyContactModel::where('nik', $target_nik)->delete();
            BiodataModel::where('nik', $target_nik)->delete();

            $draft->approved_at = null;
            $draft->approved_by = null;
            $draft->updated_at = $now;
            $draft->updated_by = $nik;
            $draft->save();

            DB::connection('hr_master_2026')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            if (DB::connection('hr_master_2026')->transactionLevel() > 0) {
                DB::connection('hr_master_2026')->rollBack();
            }

            //# ess_removed: the employee step failed after shift, role and medical were already removed (they can't be rolled back), medical can be made again with generate_medical (nik)
            $res['message'] = $langkah === 'ess' ? 'Failed to remove shift, role and medical' : 'New employee unposting failed';
            $res['data'] = ['nik' => $target_nik, 'failed_step' => $langkah, 'ess_removed' => $langkah === 'employee'];

            return $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully unposted new employee';
        $res['data'] = ['nik' => $target_nik];

        return $this->jsonTrue($res);
    }

    public function cancel_employee(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $canceler_nik = $this->getNik($token);

        if (! isset($canceler_nik)) {
            $res['message'] = 'Canceler NIK not found';

            return $this->jsonFalse($res);
        }

        $ids = $input['id'] ?? [];
        $ids = array_values(array_unique(array_filter(is_array($ids) ? $ids : [$ids], function ($id) {
            return $id !== null && $id !== '';
        })));

        if (count($ids) === 0) {
            $res['message'] = 'Id is required!';

            return $this->jsonFalse($res);
        }

        $drafts = TrnNewEmployeeModel::whereIn('id', $ids)->get()->keyBy('id');

        foreach ($ids as $id) {
            if (! isset($drafts[$id])) {
                $res['message'] = 'New employee '.$id.' not found';

                return $this->jsonFalse($res);
            }

            if (isset($drafts[$id]->canceled_at)) {
                $res['message'] = 'New employee '.$id.' has been canceled';

                return $this->jsonFalse($res);
            }
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');
        $canceled = [
            'canceled_at' => $now,
            'canceled_by' => $canceler_nik,
            'updated_at' => $now,
            'updated_by' => $canceler_nik,
        ];

        if (isset($input['canceled_reason']) && $input['canceled_reason'] !== '') {
            $canceled['canceled_reason'] = $input['canceled_reason'];
        }

        TrnNewEmployeeModel::whereIn('id', $ids)->update($canceled);

        $res['message'] = 'New employee canceled successfully';

        return $this->jsonTrue($res);
    }

    //# Section key used by the commit => relation on TrnNewEmployeeModel
    private function new_employee_draft_relations()
    {
        return [
            'contact_information' => 'trn_new_employee_contact_information',
            'address' => 'trn_new_employee_address',
            'family' => 'trn_new_employee_family',
            'formal_education' => 'trn_new_employee_formal_education',
            'identity_card' => 'trn_new_employee_identity_card',
            'job_experience' => 'trn_new_employee_job_experience',
            'emergency_contact' => 'trn_new_employee_emergency_contact',
            'poh' => 'trn_new_employee_poh',
            'bank_account' => 'trn_new_employee_bank_account',
            'pph_status' => 'trn_new_employee_pph_21_status',
            'salary' => 'trn_new_employee_salary',
            'bpjs_tk' => 'trn_new_employee_bpjs_tk',
            'bpjs_kes' => 'trn_new_employee_bpjs_kesehatan',
            'last_spt' => 'trn_new_employee_last_spt_income',
        ];
    }

    //# Builds the same shape the old new_employee received from new_employee_return: employee profile + $data[section]["data"]
    private function new_employee_draft_to_commit_data($draft)
    {
        $employee_profile = $draft->getAttributes();

        $data = [];
        foreach ($this->new_employee_draft_relations() as $section => $relation) {
            $related = $draft->{$relation};
            $models = $related instanceof \Illuminate\Database\Eloquent\Collection ? $related->all() : array_filter([$related]);

            $data[$section]['data'] = [];
            foreach ($models as $model) {
                $row = $model->getAttributes();

                //# Draft enums back to the values the live tables use
                if ($section === 'formal_education') {
                    $row['tingkat_edukasi'] = match ($row['tingkat_edukasi']) {
                        'SD' => 'PRIMARY SCHOOL',
                        'SMP' => 'JUNIOR HIGH SCHOOL',
                        'SMA/SMK' => 'SENIOR HIGH SCHOOL',
                        'D3' => 'DIPLOMA',
                        'S1/D4' => 'BACHELOR',
                        'S2' => 'MASTER',
                        'S3' => 'DOCTORAL',
                        default => $row['tingkat_edukasi']
                    };
                }

                if ($section === 'identity_card') {
                    $row['tipe_kartu'] = match ($row['tipe_kartu']) {
                        'KK' => 'Kartu Keluarga',
                        default => $row['tipe_kartu']
                    };
                }

                //# Values the validation adds that are not stored in the draft
                if ($section === 'salary') {
                    $row['prorate'] = (int) $row['prorate'] === 1 ? 'yes' : 'no';
                    $row['tanggal_efektif'] = $employee_profile['tanggal_awal'];
                }

                if ($section === 'bank_account') {
                    $row['id_trn_bank_perusahaan'] = isset($row['nomor_akun_bank']) && $row['nomor_akun_bank'] !== ''
                        ? TrnBankPerusahaanModel::where('kode_perusahaan', $employee_profile['kode_perusahaan'])->where('nomor_akun', $row['nomor_akun_bank'])->value('id')
                        : null;

                    //# Drafts saved before the company bank was filled automatically: same default as insert_new_employee_draft
                    if (! isset($row['id_trn_bank_perusahaan']) && $this->perlu_bank_perusahaan($row)) {
                        $row['id_trn_bank_perusahaan'] = $this->bank_perusahaan_default($employee_profile['kode_perusahaan'] ?? null, $row['kode_bank'] ?? null)?->id;
                    }
                }

                $data[$section]['data'][] = $row;
            }
        }

        return [$employee_profile, $data];
    }

    public function violation_template()
    {

        $spreadsheet = new Spreadsheet();

        //### Employee Profile #####
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Violations');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'tanggal_peringatan dan tanggal_mulai harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet->setCellValue('A3', 'periode_potongan (opsional) diisi dengan format YYYY-MM dengan tipe cell text, bulan mulai potongan Tunjangan Prestasi');

        $sheet->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row = [
            'nik',
            'tanggal_peringatan',
            'tanggal_mulai',
            'catatan',
            'kode_pelanggaran',
            'kode_tingkat_peringatan',
            'periode_potongan',
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col.'4', $r);
            $sheet->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        // Storage::disk('public')->path('test.xlsx') untuk save di local dulu
        // php://output untuk dikirim ke api
        $writer->save('php://output');
        $excelContent = ob_get_clean();
        $base64ExcelContent = base64_encode($excelContent);

        $res['file'] = $base64ExcelContent;
        $this->jsonTrue($res);

    }

    public function violation_return(Request $request)
    {
        $input = $request->all();
        $filedata = base64_decode($input['file']);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Violations');

        $data = $sheet->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $template = [
            'nik',
            'tanggal_peringatan',
            'tanggal_mulai',
            'catatan',
            'kode_pelanggaran',
            'kode_tingkat_peringatan',
        ];

        ## The old 6-column file (without periode_potongan) is still accepted
        $template_lama = array_slice($template, 0, 6);
        $headers = (array) $headers;

        if ($headers != $template && $headers != $template_lama) {
            $res['message'] = 'Template is not valid';
            $this->jsonFalse($res);
        } else {

            foreach ($data as $index => $row) {
                $row = array_combine($headers, $row);
                $error = [];

                if (isset($row['nik'])) {
                    $biodata = BiodataModel::with([
                        'riwayat_detail_perusahaan.detail_perusahaan.perusahaan.grup_bisnis',
                    ])->where('nik', $row['nik'])->first();
                    if (! isset($biodata)) {
                        $error[] = 'Biodata is not valid';
                    }
                } else {
                    $error[] = 'NIK must be inputted';
                }

                if (isset($row['tanggal_peringatan'])) {
                    $d = $this->normalizeDate($row['tanggal_peringatan'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Warning date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_peringatan'] = $d;
                    }
                } else {
                    $error[] = 'Warning date must be inputted';
                }

                if (isset($row['tanggal_mulai'])) {
                    $d = $this->normalizeDate($row['tanggal_mulai'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Start date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_mulai'] = $d;
                    }
                } else {
                    $error[] = 'Start date must be inputted';
                }

                ## No violation dated after the resign date (only dates that passed the format check above are strings)
                if (isset($biodata)) {
                    $error = array_merge($error, TrnPelanggaranModel::setelahResignError($biodata->tanggal_resign, [
                        'Warning date' => is_string($row['tanggal_peringatan'] ?? null) ? $row['tanggal_peringatan'] : null,
                        'Start date' => is_string($row['tanggal_mulai'] ?? null) ? $row['tanggal_mulai'] : null,
                    ]));
                }

                if (isset($row['kode_pelanggaran'])) {
                    $pelanggaran = PelanggaranModel::where('kode', $row['kode_pelanggaran'])->first();
                    if (! isset($pelanggaran)) {
                        $error[] = 'Violation is not valid';
                    }
                } else {
                    $error[] = 'Violation must be inputted';
                }

                if (isset($row['kode_tingkat_peringatan']) && $row['kode_pelanggaran']) {
                    $tingkat_peringatan = TingkatPeringatanModel::where('kode', $row['kode_tingkat_peringatan'])->first();
                    if (! isset($tingkat_peringatan)) {
                        $error[] = 'Warning level is not valid';
                    }
                } else {
                    $error[] = 'Violation must be inputted';
                }

                if (isset($row['kode_tingkat_peringatan']) && isset($row['kode_pelanggaran'])) {
                    $tingkat_peringatan_detail = TingkatPeringatanDetailModel::where('kode_tingkat_peringatan', $row['kode_tingkat_peringatan'])->where('kode_pelanggaran', $row['kode_pelanggaran'])->first();
                    if (! isset($tingkat_peringatan_detail)) {
                        $error[] = 'Warning level mapping not found';
                    }
                }

                if (isset($row['kode_tingkat_peringatan']) && isset($row['kode_pelanggaran']) && $row['nik']) {
                    $tingkat_pelanggaran = TingkatPeringatanGrupBisnisModel::where('kode_grup_bisnis', $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->grup_bisnis->kode)->where('id_tingkat_peringatan_detail', $tingkat_peringatan_detail->id)->first();
                    if (! isset($tingkat_pelanggaran)) {
                        $error[] = 'Violation level is not valid';
                    }
                }

                if (isset($row['kode_tingkat_peringatan']) && isset($tingkat_peringatan) && isset($row['nik']) && isset($row['tanggal_mulai'])) {
                    ## Highest level still active on the start date (Open and Approved, not canceled or rejected)
                    $aktif = TrnPelanggaranModel::tingkatAktifTertinggi($row['nik'], $row['tanggal_mulai']);
                    if (isset($aktif) && $aktif['tingkat_peringatan']->level >= $tingkat_peringatan->level) {
                        $error[] = 'Warning level must be higher than '.$aktif['tingkat_peringatan']->nama.' (level '.$aktif['tingkat_peringatan']->level.'), which is still active until '.$aktif['tanggal_akhir'];
                    }

                    // DI DATA PROD LEVEL SP (4,5,6), LEVEL TEGURAN (1,2,3)
                    $terakhir = TrnPelanggaranModel::terakhir($row['nik']);
                    if (isset($terakhir) && ($terakhir->tingkat_peringatan_detail->tingkat_peringatan->level ?? 0) >= 6) {
                        $error[] = 'Warning level has reached its limit. Termination is at suggestion';
                    }
                }

                if (isset($biodata)) {
                    if (isset($row['tanggal_mulai']) && isset($tingkat_pelanggaran)) {
                        $tanggal_awal = Carbon::parse($row['tanggal_mulai']);
                        $trn_gaji_final = $biodata->trn_gaji_final()->latest('tanggal_periode')->first();

                        if (isset($trn_gaji_final)) {
                            $trn_gaji_final_periode = Carbon::parse($trn_gaji_final->tanggal_periode);

                            // if ($trn_gaji_final_periode->gte($tanggal_awal)) {
                            //     $error[] = "Salary has been posted with the last posting in ".$trn_gaji_final_periode->format('Y-m-d');
                            // }
                        }
                    }
                }

                //# Deduction start (optional, YYYY-MM): empty cell means null. The level is fetched fresh here because
                //# $tingkat_peringatan above can still hold the value of the previous row.
                $periode_potongan = trim((string) ($row['periode_potongan'] ?? ''));
                $row['periode_potongan'] = $periode_potongan === '' ? null : $periode_potongan;

                if (isset($row['periode_potongan'])) {
                    $tingkat_periode = isset($row['kode_tingkat_peringatan']) ? TingkatPeringatanModel::where('kode', $row['kode_tingkat_peringatan'])->first() : null;

                    if (! isset($tingkat_periode) || ! isset($row['nik'])) {
                        $error[] = 'Deduction start cannot be checked, NIK and warning level must be valid';
                    } else {
                        $error_periode_potongan = $this->violation_periode_potongan_error($row['periode_potongan'], (string) $row['nik'], $tingkat_periode);
                        if (isset($error_periode_potongan)) {
                            $error[] = $error_periode_potongan;
                        }
                    }
                }

                $row['id_tingkat_peringatan_detail'] = isset($tingkat_peringatan_detail) ? $tingkat_peringatan_detail->id : null;
                $row['error'] = $error;

                $res['data'][] = $row;

            }

        }
        $this->jsonTrue($res);
    }

    public function save_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $violation = $input['data'];

        //# Deduction start (optional, YYYY-MM) is checked again here: a posting can happen between the preview (violation_return) and this save.
        //# One bad row refuses the whole request, nothing is saved.
        $error = [];
        foreach ($violation as $row) {
            ## No violation dated after the resign date, checked again here because the preview can be skipped
            $biodata_resign = BiodataModel::where('nik', $row['nik'] ?? '')->first();
            if (isset($biodata_resign)) {
                foreach (TrnPelanggaranModel::setelahResignError($biodata_resign->tanggal_resign, [
                    'Warning date' => $row['tanggal_peringatan'] ?? null,
                    'Start date' => $row['tanggal_mulai'] ?? null,
                ]) as $pesan) {
                    $error[] = 'NIK '.$row['nik'].': '.$pesan;
                }
            }

            $periode_potongan = $row['periode_potongan'] ?? null;
            if (! isset($periode_potongan) || $periode_potongan === '') {
                continue;
            }

            $detail = TingkatPeringatanDetailModel::with('tingkat_peringatan')->where('id', $row['id_tingkat_peringatan_detail'] ?? null)->first();
            if (! isset($detail->tingkat_peringatan)) {
                $error[] = 'NIK '.($row['nik'] ?? '').': Warning level mapping not found';

                continue;
            }

            $error_periode_potongan = $this->violation_periode_potongan_error($periode_potongan, (string) ($row['nik'] ?? ''), $detail->tingkat_peringatan);
            if (isset($error_periode_potongan)) {
                $error[] = 'NIK '.($row['nik'] ?? '').': '.$error_periode_potongan;
            }
        }

        if (count($error) > 0) {
            $res['message'] = 'Violation data is not valid';
            $res['error'] = $error;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $created = [];

            foreach ($violation as $row) {
                $biodata = BiodataModel::with([
                    'riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
                ])->where('nik', $row['nik'])->first();
                $inisial = $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->inisial ?? null;

                //# Number from the trn_pelanggaran policy in mst_penomoran (today's month, not the warning date, + company initial)
                try {
                    $nomor_pelanggaran = $this->generate_nomor('trn_pelanggaran', Carbon::now(), $inisial, $nik);
                } catch (PenomoranException $e) {
                    throw new PenomoranException('NIK '.$row['nik'].': '.$e->getMessage(), 0, $e);
                }

                $trn_pelanggaran = new TrnPelanggaranModel();
                $trn_pelanggaran->nomor_pelanggaran = $nomor_pelanggaran;
                $created[] = ['nik' => $row['nik'], 'nomor_pelanggaran' => $nomor_pelanggaran, 'status' => 'Pending'];
                $trn_pelanggaran->nik = $row['nik'];
                $trn_pelanggaran->tanggal_peringatan = $row['tanggal_peringatan'];
                $trn_pelanggaran->tanggal_mulai = $row['tanggal_mulai'];
                $trn_pelanggaran->periode_potongan = isset($row['periode_potongan']) && $row['periode_potongan'] !== '' ? TrnPelanggaranModel::periodePotonganTanggal((string) $row['periode_potongan']) : null;
                $trn_pelanggaran->catatan = $row['catatan'];
                $trn_pelanggaran->id_tingkat_peringatan_detail = $row['id_tingkat_peringatan_detail'];
                $trn_pelanggaran->created_by = $nik;
                $trn_pelanggaran->updated_by = $nik;
                $trn_pelanggaran->save();
            }

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res['message'] = $e instanceof PenomoranException ? $e->getMessage() : 'Failed insert violation';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully insert violation';
        $res['data'] = $created;
        $this->jsonTrue($res);
    }

    public function save_violation_form(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        //### Validation (from violation_return) ####

        $error = [];
        $biodata = null;
        $tingkat_peringatan = null;
        $tingkat_peringatan_detail = null;
        $tingkat_pelanggaran = null;

        if (isset($input['nik'])) {
            $biodata = BiodataModel::with([
                'riwayat_detail_perusahaan.detail_perusahaan.perusahaan.grup_bisnis',
            ])->where('nik', $input['nik'])->first();
            if (! isset($biodata)) {
                $error[] = 'Biodata is not valid';
            }
        } else {
            $error[] = 'NIK must be inputted';
        }

        if (isset($input['tanggal_peringatan'])) {
            $d = DateTime::createFromFormat('Y-m-d', $input['tanggal_peringatan']);
            if ($d === false || $d->format('Y-m-d') != $input['tanggal_peringatan']) {
                $error[] = 'Warning date has wrong format';
            }
        } else {
            $error[] = 'Warning date must be inputted';
        }

        if (isset($input['tanggal_mulai'])) {
            $d = DateTime::createFromFormat('Y-m-d', $input['tanggal_mulai']);
            if ($d === false || $d->format('Y-m-d') != $input['tanggal_mulai']) {
                $error[] = 'Start date has wrong format';
            }
        } else {
            $error[] = 'Start date must be inputted';
        }

        ## No violation dated after the resign date
        if (isset($biodata)) {
            $error = array_merge($error, TrnPelanggaranModel::setelahResignError($biodata->tanggal_resign, [
                'Warning date' => is_string($input['tanggal_peringatan'] ?? null) ? $input['tanggal_peringatan'] : null,
                'Start date' => is_string($input['tanggal_mulai'] ?? null) ? $input['tanggal_mulai'] : null,
            ]));
        }

        if (isset($input['kode_pelanggaran'])) {
            $pelanggaran = PelanggaranModel::where('kode', $input['kode_pelanggaran'])->first();
            if (! isset($pelanggaran)) {
                $error[] = 'Violation is not valid';
            }
        } else {
            $error[] = 'Violation must be inputted';
        }

        if (isset($input['kode_tingkat_peringatan'])) {
            $tingkat_peringatan = TingkatPeringatanModel::where('kode', $input['kode_tingkat_peringatan'])->first();
            if (! isset($tingkat_peringatan)) {
                $error[] = 'Warning level is not valid';
            }
        } else {
            $error[] = 'Warning level must be inputted';
        }

        if (isset($input['kode_tingkat_peringatan']) && isset($input['kode_pelanggaran'])) {
            $tingkat_peringatan_detail = TingkatPeringatanDetailModel::where('kode_tingkat_peringatan', $input['kode_tingkat_peringatan'])->where('kode_pelanggaran', $input['kode_pelanggaran'])->first();
            if (! isset($tingkat_peringatan_detail)) {
                $error[] = 'Warning level mapping not found';
            }
        }

        if (isset($tingkat_peringatan_detail) && isset($biodata)) {
            $grup_bisnis = $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->grup_bisnis ?? null;
            if (isset($grup_bisnis)) {
                $tingkat_pelanggaran = TingkatPeringatanGrupBisnisModel::where('kode_grup_bisnis', $grup_bisnis->kode)->where('id_tingkat_peringatan_detail', $tingkat_peringatan_detail->id)->first();
            }
            if (! isset($tingkat_pelanggaran)) {
                $error[] = 'Violation level is not valid';
            }
        }

        if (isset($tingkat_peringatan) && isset($biodata) && isset($input['tanggal_mulai']) && ! in_array('Start date has wrong format', $error)) {
            ## Highest level still active on the start date (Open and Approved, not canceled or rejected)
            $aktif = TrnPelanggaranModel::tingkatAktifTertinggi($input['nik'], $input['tanggal_mulai']);
            if (isset($aktif) && $aktif['tingkat_peringatan']->level >= $tingkat_peringatan->level) {
                $error[] = 'Warning level must be higher than '.$aktif['tingkat_peringatan']->nama.' (level '.$aktif['tingkat_peringatan']->level.'), which is still active until '.$aktif['tanggal_akhir'];
            }

            // DI DATA PROD LEVEL SP (4,5,6), LEVEL TEGURAN (1,2,3)
            $terakhir = TrnPelanggaranModel::terakhir($input['nik']);
            if (isset($terakhir) && ($terakhir->tingkat_peringatan_detail->tingkat_peringatan->level ?? 0) >= 6) {
                $error[] = 'Warning level has reached its limit. Termination is at suggestion';
            }
        }

        if (isset($biodata)) {
            if (isset($input['tanggal_mulai']) && isset($tingkat_pelanggaran)) {
                $tanggal_awal = Carbon::parse($input['tanggal_mulai']);
                $trn_gaji_final = $biodata->trn_gaji_final()->latest('tanggal_periode')->first();

                if (isset($trn_gaji_final)) {
                    $trn_gaji_final_periode = Carbon::parse($trn_gaji_final->tanggal_periode);

                    // if ($trn_gaji_final_periode->gte($tanggal_awal)) {
                    //     $error[] = "Salary has been posted with the last posting in ".$trn_gaji_final_periode->format('Y-m-d');
                    // }
                }
            }
        }

        //# Deduction start (optional): the month the Tunjangan Prestasi deduction starts
        if (isset($tingkat_peringatan) && isset($biodata)) {
            $error_periode_potongan = $this->violation_periode_potongan_error($input['periode_potongan'] ?? null, (string) $input['nik'], $tingkat_peringatan);
            if (isset($error_periode_potongan)) {
                $error[] = $error_periode_potongan;
            }
        }

        //# A missing company initial is refused by generate_nomor, only when the numbering policy uses {INISIAL}
        $inisial = $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->inisial ?? null;

        if (count($error) > 0) {
            $res['message'] = 'Violation data is not valid';
            $res['error'] = $error;
            $this->jsonFalse($res);
        }

        //### Validation (from violation_return) ####

        try {
            DB::beginTransaction();

            //# Number from the trn_pelanggaran policy in mst_penomoran (today's month, not the warning date, + company initial)
            $nomor_pelanggaran = $this->generate_nomor('trn_pelanggaran', Carbon::now(), $inisial, $nik);

            $trn_pelanggaran = new TrnPelanggaranModel();
            $trn_pelanggaran->nomor_pelanggaran = $nomor_pelanggaran;
            $trn_pelanggaran->nik = $input['nik'];
            $trn_pelanggaran->tanggal_peringatan = $input['tanggal_peringatan'];
            $trn_pelanggaran->tanggal_mulai = $input['tanggal_mulai'];
            $trn_pelanggaran->periode_potongan = isset($input['periode_potongan']) && $input['periode_potongan'] !== '' ? TrnPelanggaranModel::periodePotonganTanggal((string) $input['periode_potongan']) : null;
            $trn_pelanggaran->catatan = $input['catatan'] ?? null;
            $trn_pelanggaran->id_tingkat_peringatan_detail = $tingkat_peringatan_detail->id;
            $trn_pelanggaran->created_by = $nik;
            $trn_pelanggaran->updated_by = $nik;
            $trn_pelanggaran->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res['message'] = $e instanceof PenomoranException ? $e->getMessage() : 'Failed insert violation';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully insert violation';
        $res['nomor_pelanggaran'] = $nomor_pelanggaran;
        $res['status'] = 'Pending';
        $this->jsonTrue($res);
    }

    // Error text of the deduction start (periode_potongan, YYYY-MM) of a violation, null when it is not inputted or it may be saved
    private function violation_periode_potongan_error(mixed $periode, string $nik, TingkatPeringatanModel $tingkat_peringatan): ?string
    {
        if (! isset($periode) || $periode === '') {
            return null;
        }

        if (! is_string($periode)) {
            return 'Deduction start has wrong format, use YYYY-MM';
        }

        return TrnPelanggaranModel::periodePotonganError(
            $periode,
            (int) $tingkat_peringatan->level,
            TrnPelanggaranModel::punyaTunjanganPrestasi($nik),
            Carbon::now(),
            fn (string $tanggal): bool => TrnGajiFinalModel::sudahDiposting($nik, $tanggal)
        );
    }

    // True when the employee has a posted salary from the start month of the violation onward (posting gaji). One rule for edit, unposting and the list flag
    private function violation_sudah_diposting(TrnPelanggaranModel $violation): bool
    {
        return TrnGajiFinalModel::sudahDiposting((string) $violation->nik, (string) $violation->tanggal_mulai);
    }

    // True when payroll is processed (posted or not) from the start month of the violation onward. Used by unposting_violation and the list flag gaji_diproses
    private function violation_gaji_diproses(TrnPelanggaranModel $violation): bool
    {
        return TrnGajiFinalModel::sudahDiproses((string) $violation->nik, (string) $violation->tanggal_mulai);
    }

    // 1 when the violation is posted in posting gaji, so update_violation and unposting_violation refuse it
    private function violation_periode_terkunci(TrnPelanggaranModel $violation): int
    {
        return $this->violation_sudah_diposting($violation) ? 1 : 0;
    }

    // Preview for the add violation form: end date from the start date and the warning level
    public function get_violation_end_date(Request $request)
    {
        $input = $request->all();
        $tanggal_mulai = $input['tanggal_mulai'] ?? '';
        $kode_tingkat_peringatan = $input['kode_tingkat_peringatan'] ?? '';

        if ($tanggal_mulai === '' || $kode_tingkat_peringatan === '') {
            $res['message'] = 'Start date and warning level is required!';

            return $this->jsonFalse($res);
        }

        $d = DateTime::createFromFormat('Y-m-d', $tanggal_mulai);
        if ($d === false || $d->format('Y-m-d') != $tanggal_mulai) {
            $res['message'] = 'Start date has wrong format';

            return $this->jsonFalse($res);
        }

        $tingkat_peringatan = TingkatPeringatanModel::where('kode', $kode_tingkat_peringatan)->first();
        if (! isset($tingkat_peringatan)) {
            $res['message'] = 'Warning level not found';

            return $this->jsonFalse($res);
        }

        $res['tanggal_akhir'] = TrnPelanggaranModel::tanggalAkhir($tanggal_mulai, (int) $tingkat_peringatan->period_month);

        return $this->jsonTrue($res);
    }

    // Violation types for the add violation form: only the active types that have a warning level mapped for the business group of the employee
    public function get_violation_pelanggaran(Request $request): void
    {
        $nik = (string) ($request->input('nik') ?? '');

        if ($nik === '') {
            $res['message'] = 'NIK must be inputted';
            $this->jsonFalse($res);
        }

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan.detail_perusahaan.perusahaan.grup_bisnis',
        ])->where('nik', $nik)->first();

        if (! isset($biodata)) {
            $res['message'] = 'Biodata not found';
            $this->jsonFalse($res);
        }

        $kode_grup_bisnis = $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->grup_bisnis->kode ?? null;

        if (! isset($kode_grup_bisnis)) {
            $res['message'] = 'Business group of the employee not found';
            $this->jsonFalse($res);
        }

        $kode_mapped = TingkatPeringatanDetailModel::whereIn('id', TingkatPeringatanGrupBisnisModel::where('kode_grup_bisnis', $kode_grup_bisnis)->select('id_tingkat_peringatan_detail'))
            ->pluck('kode_pelanggaran');

        $data = PelanggaranModel::whereIn('kode', $kode_mapped)->where('aktif', 1)->orderBy('kode')->get()->map(function ($item) {
            return [
                'kode' => $item->kode,
                'nama' => $item->nama,
                'deskripsi' => $item->deskripsi,
            ];
        });

        $res['data'] = $data;
        $this->jsonTrue($res);
    }

    public function get_violation(Request $request)
    {
        $input = $request->all();
        $periode = $input['periode'] ?? '';

        // status is one value or several separated by comma, e.g. "Approved,Rejected,Canceled"
        $status_raw = is_scalar($input['status'] ?? '') ? trim((string) ($input['status'] ?? '')) : null;
        /** @var array<int, string> $statuses */
        $statuses = [];
        if ($status_raw === null) {
            $statuses = [''];
        } elseif ($status_raw !== '') {
            $statuses = array_values(array_unique(array_map('trim', explode(',', $status_raw))));
        }

        foreach ($statuses as $status) {
            if (! in_array($status, ['Pending', 'Approved', 'Rejected', 'Canceled'], true)) {
                $res['message'] = 'Status is not valid';

                return $this->jsonFalse($res);
            }
        }

        // periode is YYYY-MM and filters on tanggal_peringatan
        if ($periode !== '') {
            $d = DateTime::createFromFormat('!Y-m', $periode);
            if ($d === false || $d->format('Y-m') != $periode) {
                $res['message'] = 'Periode has wrong format';

                return $this->jsonFalse($res);
            }
        }

        $data = TrnPelanggaranModel::with([
            'biodata',
            'tingkat_peringatan_detail' => function ($query) {
                $query->with([
                    'tingkat_peringatan',
                    'pelanggaran',
                ]);
            },
        ])->when(count($statuses) > 0, function ($query) use ($statuses) {
            // OR between statuses, each with the same precedence as the status label below: canceled, rejected, approved, else pending
            $query->where(function ($query) use ($statuses) {
                foreach ($statuses as $status) {
                    $query->orWhere(function ($query) use ($status) {
                        match ($status) {
                            'Canceled' => $query->whereNotNull('canceled_at'),
                            'Rejected' => $query->whereNull('canceled_at')->whereNotNull('rejected_at'),
                            'Approved' => $query->whereNull('canceled_at')->whereNull('rejected_at')->whereNotNull('approved_at'),
                            'Pending' => $query->whereNull('canceled_at')->whereNull('rejected_at')->whereNull('approved_at'),
                        };
                    });
                }
            });
        })->when($periode !== '', function ($query) use ($periode) {
            $query->whereBetween('tanggal_peringatan', [$periode.'-01', Carbon::parse($periode.'-01')->endOfMonth()->format('Y-m-d')]);
        })->when(isset($input['text']), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nik', 'LIKE', '%'.$input['text'].'%')->orWhereHas('tingkat_peringatan_detail', function ($query) use ($input) {
                    $query->whereHas('tingkat_peringatan', function ($query) use ($input) {
                        $query->where('kode', 'LIKE', '%'.$input['text'].'%')->orWhere('nama', 'LIKE', '%'.$input['text'].'%');
                    })->orWhereHas('pelanggaran', function ($query) use ($input) {
                        $query->where('kode', 'LIKE', '%'.$input['text'].'%')->orWhere('nama', 'LIKE', '%'.$input['text'].'%');
                    });
                });
            });
        })->orderBy('created_at', 'desc')->paginate($input['limit'] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                $status = match (true) {
                    (bool) $item->canceled_at => 'Canceled',
                    (bool) $item->rejected_at => 'Rejected',
                    (bool) $item->approved_at => 'Approved',
                    default => 'Pending',
                };

                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_lengkap' => $item->biodata->nama ?? null,
                    'nomor_pelanggaran' => $item->nomor_pelanggaran,
                    'tanggal_peringatan' => $item->tanggal_peringatan,
                    'tanggal_mulai' => $item->tanggal_mulai,
                    'periode_potongan' => isset($item->periode_potongan) ? substr((string) $item->periode_potongan, 0, 7) : null,
                    'periode_terkunci' => $this->violation_periode_terkunci($item),
                    'gaji_diproses' => $this->violation_gaji_diproses($item) ? 1 : 0,
                    'tanggal_akhir' => isset($item->tingkat_peringatan_detail->tingkat_peringatan) ? TrnPelanggaranModel::tanggalAkhir($item->tanggal_mulai, (int) $item->tingkat_peringatan_detail->tingkat_peringatan->period_month) : null,
                    'catatan' => $item->catatan,
                    'kode_pelanggaran' => $item->tingkat_peringatan_detail->pelanggaran->kode ?? null,
                    'nama_pelanggaran' => $item->tingkat_peringatan_detail->pelanggaran->nama ?? null,
                    'kode_tingkat_peringatan' => $item->tingkat_peringatan_detail->tingkat_peringatan->kode ?? null,
                    'nama_tingkat_peringatan' => $item->tingkat_peringatan_detail->tingkat_peringatan->nama ?? null,
                    'status' => $status,
                    'approved_at' => $item->approved_at,
                    'approved_by' => $item->approved_by,
                    'rejected_at' => $item->rejected_at,
                    'rejected_by' => $item->rejected_by,
                    'rejected_reason' => $item->rejected_reason,
                    'canceled_at' => $item->canceled_at,
                    'canceled_by' => $item->canceled_by,
                    'canceled_reason' => $item->canceled_reason,
                    'deskripsi' => $item->deskripsi,
                    'created_at' => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    'updated_at' => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res['data'] = $data->items();
        $res['current_page'] = $data->currentPage();
        $res['total_page'] = $data->lastPage();
        $this->jsonTrue($res);

    }

    //# Ids of approve_violation / reject_violation. Every id must be an open (pending) violation, checked before any is changed.
    //# Stops the request with the error message (jsonFalse exits) when one id is missing or already canceled, rejected or approved
    private function pending_violation_ids(mixed $id): void
    {
        $ids = is_array($id) ? $id : [$id];
        $ids = array_values(array_filter($ids, fn ($value): bool => is_scalar($value) && trim((string) $value) !== ''));

        if (count($ids) === 0) {
            $this->jsonFalse(['message' => 'Id is required!']);
        }

        /** @var EloquentCollection<int, TrnPelanggaranModel> $violations */
        $violations = TrnPelanggaranModel::whereIn('id', $ids)->get();

        if ($violations->count() !== count(array_unique($ids))) {
            $this->jsonFalse(['message' => 'Violation not found']);
        }

        foreach ($violations as $violation) {
            if (isset($violation->canceled_at)) {
                $this->jsonFalse(['message' => 'Violation has been canceled']);
            } elseif (isset($violation->rejected_at)) {
                $this->jsonFalse(['message' => 'Violation has been rejected']);
            } elseif (isset($violation->approved_at)) {
                $this->jsonFalse(['message' => 'Violation has been approved']);
            }
        }
    }

    public function approve_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $this->pending_violation_ids($input['id'] ?? null);
        $ids = (array) $input['id'];

        TrnPelanggaranModel::whereIn('id', $ids)->update([
            'approved_at' => Carbon::now(),
            'approved_by' => $nik,
            'updated_at' => Carbon::now(),
            'updated_by' => $nik,
        ]);

        $res['message'] = 'Successfully approved violation';

        return $this->jsonTrue($res);
    }

    public function reject_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $reason = is_scalar($input['reason'] ?? null) ? trim((string) $input['reason']) : '';
        if ($reason === '') {
            return $this->jsonFalse(['message' => 'Reason is required']);
        }

        $this->pending_violation_ids($input['id'] ?? null);
        $ids = (array) $input['id'];

        TrnPelanggaranModel::whereIn('id', $ids)->update([
            'rejected_at' => Carbon::now(),
            'rejected_by' => $nik,
            'rejected_reason' => $reason,
            'updated_at' => Carbon::now(),
            'updated_by' => $nik,
        ]);

        $res['message'] = 'Successfully reject violation';

        return $this->jsonTrue($res);
    }

    public function update_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $violation = TrnPelanggaranModel::where('id', $input['id'])->first();

        if (! isset($violation)) {
            $res['message'] = 'Violation not found';
            $this->jsonFalse($res);
        }

        if (isset($violation->canceled_at)) {
            $res['message'] = 'Violation has been canceled';
            $this->jsonFalse($res);
        } elseif (isset($violation->rejected_at)) {
            $res['message'] = 'Violation has been rejected';
            $this->jsonFalse($res);
        } elseif (isset($violation->approved_at)) {
            $res['message'] = 'Violation has been approved';
            $this->jsonFalse($res);
        }

        if (! isset($input['kode_tingkat_peringatan'])) {
            $res['message'] = 'Warning level must be inputted';
            $this->jsonFalse($res);
        }

        $tingkat_peringatan_detail = TingkatPeringatanDetailModel::where('kode_pelanggaran', $input['kode_pelanggaran'] ?? '')->where('kode_tingkat_peringatan', $input['kode_tingkat_peringatan'])->first();

        if (! isset($tingkat_peringatan_detail)) {
            $res['message'] = 'Warning level mapping not found';
            $this->jsonFalse($res);
        }

        ## Saved values, read before they are overwritten below
        $periode_lama = isset($violation->periode_potongan) ? substr((string) $violation->periode_potongan, 0, 7) : null;
        $periode_dikirim = array_key_exists('periode_potongan', $input);
        ## Deduction start after this edit: sent empty = cleared, not sent = stays as saved
        $periode_baru = $periode_dikirim ? (isset($input['periode_potongan']) && $input['periode_potongan'] !== '' ? $input['periode_potongan'] : null) : $periode_lama;

        ## No violation dated after the resign date
        $biodata_resign = BiodataModel::where('nik', $violation->nik)->first();
        if (isset($biodata_resign)) {
            $error_resign = TrnPelanggaranModel::setelahResignError($biodata_resign->tanggal_resign, [
                'Warning date' => is_string($input['tanggal_peringatan'] ?? null) ? $input['tanggal_peringatan'] : null,
                'Start date' => is_string($input['tanggal_mulai'] ?? null) ? $input['tanggal_mulai'] : null,
            ]);
            if (count($error_resign) > 0) {
                $res['message'] = $error_resign[0];
                $this->jsonFalse($res);
            }
        }

        ## A violation that is already posted in posting gaji cannot be edited at all, whatever its warning level
        if ($this->violation_sudah_diposting($violation)) {
            $res['message'] = 'Salary of '.substr((string) $violation->tanggal_mulai, 0, 7).' has been posted, violation cannot be edited';
            $this->jsonFalse($res);
        }

        $violation->tanggal_peringatan = $input['tanggal_peringatan'];
        $violation->tanggal_mulai = $input['tanggal_mulai'];
        $violation->id_tingkat_peringatan_detail = $tingkat_peringatan_detail->id;
        $violation->catatan = $input['catatan'];

        $tingkat_peringatan = $tingkat_peringatan_detail->tingkat_peringatan;

        if (isset($tingkat_peringatan)) {
            ## Highest level still active on the start date, without the violation being edited
            $aktif = TrnPelanggaranModel::tingkatAktifTertinggi($violation->nik, $input['tanggal_mulai'], (int) $violation->id);
            if (isset($aktif) && $aktif['tingkat_peringatan']->level >= $tingkat_peringatan->level) {
                $res['message'] = 'Warning level must be higher than '.$aktif['tingkat_peringatan']->nama.' (level '.$aktif['tingkat_peringatan']->level.'), which is still active until '.$aktif['tanggal_akhir'];
                $this->jsonFalse($res);
            }

            // DI DATA PROD LEVEL SP (4,5,6), LEVEL TEGURAN (1,2,3)
            $terakhir = TrnPelanggaranModel::terakhir($violation->nik, (int) $violation->id);
            if (isset($terakhir) && ($terakhir->tingkat_peringatan_detail->tingkat_peringatan->level ?? 0) >= 6) {
                $res['message'] = 'Warning level has reached its limit. Termination is at suggestion';
                $this->jsonFalse($res);
            }

            ## End date (optional, checked only, never saved): not earlier than start date + warning period
            $tanggal_akhir_minimum = TrnPelanggaranModel::tanggalAkhirMinimum((string) $input['tanggal_mulai'], (int) $tingkat_peringatan->period_month);
            $tanggal_akhir_dikirim = isset($input['tanggal_akhir']) && is_string($input['tanggal_akhir']) ? $input['tanggal_akhir'] : '';
            if ($tanggal_akhir_dikirim !== '') {
                $d = DateTime::createFromFormat('Y-m-d', $tanggal_akhir_dikirim);
                if ($d === false || $d->format('Y-m-d') !== $tanggal_akhir_dikirim) {
                    $res['message'] = 'End date has wrong format';
                    $this->jsonFalse($res);
                }
                if ($tanggal_akhir_dikirim < $tanggal_akhir_minimum) {
                    $res['message'] = 'End date must not be earlier than '.$tanggal_akhir_minimum;
                    $this->jsonFalse($res);
                }
            }

            ## A warning letter cuts nothing, so it cannot keep a deduction start. This includes the saved one when the level is lowered
            if (isset($periode_baru) && (int) $tingkat_peringatan->level < TrnPelanggaranModel::LEVEL_POTONG_TUNJANGAN_PRESTASI) {
                $res['message'] = 'Deduction start cannot be inputted for a warning letter, it does not cut Tunjangan Prestasi';
                $this->jsonFalse($res);
            }

            ## Deduction start (optional). Sent empty it is cleared, not sent it stays as it was.
            ## A value equal to the saved one is not checked again: the current / next month window would refuse an old row sent back unchanged
            if ($periode_dikirim) {
                if ($periode_baru !== $periode_lama) {
                    $error_periode_potongan = $this->violation_periode_potongan_error($periode_baru, (string) $violation->nik, $tingkat_peringatan);
                    if (isset($error_periode_potongan)) {
                        $res['message'] = $error_periode_potongan;
                        $this->jsonFalse($res);
                    }
                }

                $violation->periode_potongan = isset($periode_baru) ? TrnPelanggaranModel::periodePotonganTanggal((string) $periode_baru) : null;
            }
        }

        $violation->save();

        $res['message'] = 'Successfully update violation';
        if (isset($tingkat_peringatan)) {
            $res['tanggal_akhir'] = TrnPelanggaranModel::tanggalAkhir((string) $violation->tanggal_mulai, (int) $tingkat_peringatan->period_month);
            $res['tanggal_akhir_minimum'] = $tanggal_akhir_minimum;
        }
        $this->jsonTrue($res);
    }

    public function delete_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $this->pending_violation_ids($input['id'] ?? null);
        $ids = (array) $input['id'];

        TrnPelanggaranModel::whereIn('id', $ids)->delete();

        $res['message'] = 'Violation successfully deleted';

        return $this->jsonTrue($res);
    }

    public function cancel_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id'] ?? '') ? $input['id'] : [$input['id'] ?? ''];

        foreach ($ids as $id) {
            $terminasi = TrnPelanggaranModel::where('id', $id)->first();
            if (! isset($terminasi)) {
                $res['message'] = 'Violation not found';
                $this->jsonFalse($res);
            }

            if (isset($terminasi->canceled_at)) {
                $res['message'] = 'Violation has been canceled';
                $this->jsonFalse($res);
            }

            if (isset($terminasi->approved_at)) {
                $res['message'] = 'Violation has been approved';
                $this->jsonFalse($res);
            }
        }

        TrnPelanggaranModel::whereIn('id', $ids)->update([
            'canceled_at' => Carbon::now(),
            'canceled_by' => $nik,
            'canceled_reason' => $input['canceled_reason'] ?? '',
            'updated_at' => Carbon::now(),
            'updated_by' => $nik,
        ]);

        $res['message'] = 'Violation has been successfully canceled';
        $this->jsonTrue($res);
    }

    public function unposting_violation(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (($input['id'] ?? '') === '') {
            $res['message'] = 'Id is required!';

            return $this->jsonFalse($res);
        }

        $violation = TrnPelanggaranModel::where('id', $input['id'])->first();

        if (! isset($violation)) {
            $res['message'] = 'Violation not found';

            return $this->jsonFalse($res);
        }

        if (! isset($violation->approved_at)) {
            $res['message'] = 'Violation has not been approved';

            return $this->jsonFalse($res);
        }

        //# Dampak pelanggaran dihitung saat payroll berjalan, jadi gaji final yang sudah diproses (diposting atau belum) tidak ikut berubah
        if ($this->violation_gaji_diproses($violation)) {
            $res['message'] = 'Salary has been processed, please cancel the payroll process first';

            return $this->jsonFalse($res);
        }

        $violation->approved_at = null;
        $violation->approved_by = null;
        $violation->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $violation->updated_by = $nik;
        $violation->save();

        $res['message'] = 'Successfully unposted violation';

        return $this->jsonTrue($res);
    }

    public function termination_template()
    {
        $spreadsheet = new Spreadsheet();

        //### Termination #####
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Termination');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'tanggal_efektif harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet->setCellValue('A3', 'proposional_payroll harus diisi dengan yes/no');

        $sheet->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row = [
            'nik',
            'tanggal_efektif',
            'proporsional_payroll',
            'kode_terminasi',
            'deskripsi',
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col.'5', $r);
            $sheet->getStyle($col.'5')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        // Storage::disk('public')->path('test.xlsx') untuk save di local dulu
        // php://output untuk dikirim ke api
        $writer->save('php://output');
        $excelContent = ob_get_clean();
        $base64ExcelContent = base64_encode($excelContent);

        $res['file'] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    public function termination(Request $request)
    {
        $input = $request->all();

        $filedata = base64_decode($input['file']);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Termination');
        if (! isset($sheet)) {
            $res['message'] = 'Termination sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet->toArray();
        $data = array_slice($data, 4);
        $headers = array_shift($data);

        $template = [
            'nik',
            'tanggal_efektif',
            'proporsional_payroll',
            'kode_terminasi',
            'deskripsi',
        ];

        $results = [];

        if ($headers != $template) {
            $res['message'] = 'Template is not valid';
            $this->jsonFalse($res);
        } else {

            foreach ($data as $index => $row) {

                $row = array_combine((array) $headers, $row);

                $error = [];

                if (isset($row['nik'])) {
                    $biodata = BiodataModel::with([
                        //# Same rule as save_termination: only Pending and Approved block, Rejected and Canceled may be terminated again
                        'trn_terminasi' => function ($query) {
                            $query->whereNull('rejected_at')->whereNull('canceled_at');
                        },
                        'riwayat_detail_perusahaan.detail_perusahaan',
                    ])->where('nik', $row['nik'])->first();
                    if (! isset($biodata)) {
                        $error[] = 'Biodata is not valid';
                    } else {
                        if (isset($biodata->trn_terminasi)) {
                            $error[] = 'Biodata has been terminated';
                        }
                    }
                } else {
                    $error[] = 'NIK must be inputted';
                }

                if (isset($row['tanggal_efektif'])) {
                    $d = $this->normalizeDate($row['tanggal_efektif'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Effective date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_efektif'] = $d;
                    }
                    if ($d !== false && isset($biodata)) {
                        if (Carbon::parse($row['tanggal_efektif'])->lte(Carbon::parse($biodata->tanggal_bergabung))) {
                            $error[] = 'Termination date entry is before join date';
                        }
                    }
                } else {
                    $error[] = 'Effective date must be inputted';
                }

                if (isset($row['proporsional_payroll'])) {
                    if ($row['proporsional_payroll'] != 'yes' && $row['proporsional_payroll'] != 'no') {
                        $error[] = 'Proposional payroll must be between yes/no';
                    }
                } else {
                    $error[] = 'Proposional payroll must be inputted';
                }

                if (isset($row['kode_terminasi'])) {
                    $terminasi = TerminasiModel::where('kode', $row['kode_terminasi'])->first();
                    if (! isset($terminasi)) {
                        $error[] = 'Termination is not valid';
                    }
                } else {
                    $error[] = 'Termination code must be inputted';
                }

                if (isset($biodata)) {
                    if (isset($row['tanggal_efektif'])) {
                        $tanggal_awal = Carbon::parse($row['tanggal_efektif']);
                        $trn_gaji_final = TrnGajiFinalModel::whereNotNull('tanggal_posting')->max('tanggal_posting');

                        // if (!isset($trn_gaji_final) || isset($trn_gaji_final) && $tanggal_awal->lte(Carbon::parse($trn_gaji_final))) {
                        //     $error[] = "Salary has been posted this month, please unpost first";
                        // }
                    }
                }

                $results[] = [
                    'nik' => $row['nik'],
                    'tanggal_efektif' => $row['tanggal_efektif'],
                    'proporsional_payroll' => $row['proporsional_payroll'] == 'yes' ? 1 : 0,
                    'kode_terminasi' => $row['kode_terminasi'],
                    'deskripsi' => $row['deskripsi'],
                    'error' => $error,
                ];
            }
        }

        $res['data'] = $results;
        //# Same existed_loan / warning as save_termination, so the preview already shows who still has a loan
        $this->add_termination_loan_warning($res, array_values(array_filter(array_column($results, 'nik'), fn ($nik): bool => is_scalar($nik) && (string) $nik !== '')));
        $this->jsonTrue($res);
    }

    public function get_termination_open(Request $request)
    {
        $input = $request->all();

        $data = TrnTerminasiModel::with([
            'biodata',
            'terminasi',
            'created_biodata',
            'updated_biodata',
        ])->when(isset($input['text']), function ($query) use ($input) {
            $query->where('nik', 'LIKE', '%'.$input['text'].'%');
        })->whereNull('rejected_at')->whereNull('approved_at')->whereNull('canceled_at')->orderBy('created_at', 'desc')->paginate($input['limit'] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                $status = match (true) {
                    (bool) $item->canceled_at => 'Canceled',
                    (bool) $item->rejected_at => 'Rejected',
                    (bool) $item->approved_at => 'Approved',
                    default => 'Pending',
                };

                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_lengkap' => $item->biodata->nama,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'proporsional_payroll' => (int) $item->proporsional_payroll,
                    'kode_terminasi' => $item->terminasi->kode,
                    'nama_terminasi' => $item->terminasi->nama,
                    'deskripsi' => $item->deskripsi,
                    'status' => $status,
                    'approved_at' => $item->approved_at,
                    'approved_by' => $item->approved_by,
                    'rejected_at' => $item->rejected_at,
                    'rejected_by' => $item->rejected_by,
                    'rejected_reason' => $item->rejected_reason,
                    'canceled_at' => $item->canceled_at,
                    'canceled_by' => $item->canceled_by,
                    'canceled_reason' => $item->canceled_reason,
                    'created_at' => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    'created_by' => isset($item->created_biodata) ? ucwords(strtolower($item->created_biodata->nama)) : null,
                    'updated_at' => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                    'updated_by' => isset($item->updated_biodata) ? ucwords(strtolower($item->updated_biodata->nama)) : null,
                ];
            })
        );

        $res['data'] = $data->items();
        $res['current_page'] = $data->currentPage();
        $res['total_page'] = $data->lastPage();
        $this->jsonTrue($res);
    }

    public function get_termination_history(Request $request)
    {
        $input = $request->all();

        $data = TrnTerminasiModel::with([
            'biodata',
            'terminasi',
        ])->when(isset($input['text']), function ($query) use ($input) {
            $query->where('nik', 'LIKE', '%'.$input['text'].'%');
        })->where(function ($query) {
            $query->whereNotNull('rejected_at')->orWhereNotNull('approved_at')->orWhereNotNull('canceled_at');
        })->orderBy('created_at', 'desc')->paginate($input['limit'] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                $status = match (true) {
                    (bool) $item->canceled_at => 'Canceled',
                    (bool) $item->rejected_at => 'Rejected',
                    (bool) $item->approved_at => 'Approved',
                    default => 'Pending',
                };

                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_lengkap' => $item->biodata->nama,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'proporsional_payroll' => (int) $item->proporsional_payroll,
                    'kode_terminasi' => $item->terminasi->kode,
                    'nama_terminasi' => $item->terminasi->nama,
                    'deskripsi' => $item->deskripsi,
                    'status' => $status,
                    'approved_at' => $item->approved_at,
                    'approved_by' => $item->approved_by,
                    'rejected_at' => $item->rejected_at,
                    'rejected_by' => $item->rejected_by,
                    'rejected_reason' => $item->rejected_reason,
                    'canceled_at' => $item->canceled_at,
                    'canceled_by' => $item->canceled_by,
                    'canceled_reason' => $item->canceled_reason,
                    'created_at' => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    'updated_at' => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res['data'] = $data->items();
        $res['current_page'] = $data->currentPage();
        $res['total_page'] = $data->lastPage();
        $this->jsonTrue($res);
    }

    public function update_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $terminasi = TrnTerminasiModel::where('id', $input['id'])->first();

        if (! isset($terminasi)) {
            $res['message'] = 'Termination not found';
            $this->jsonFalse($res);
        }

        if (isset($terminasi->approved_at)) {
            $res['message'] = 'Termination has been approved';
            $this->jsonFalse($res);
        }

        $terminasi->tanggal_efektif = $input['tanggal_efektif'];
        $terminasi->proporsional_payroll = $input['proporsional_payroll'];
        $terminasi->kode_terminasi = $input['kode_terminasi'];
        $terminasi->deskripsi = $input['deskripsi'];
        $terminasi->updated_at = Carbon::now()->format('Y-m-d');
        $terminasi->updated_by = $nik;
        $terminasi->save();

        $res['message'] = 'Sucessfully updated termination';
        $this->jsonTrue($res);
    }

    public function delete_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id']) ? $input['id'] : [$input['id']];

        $terminasi = TrnTerminasiModel::whereIn('id', $ids)->get();

        if ($terminasi->isEmpty()) {
            $res['message'] = 'Termination not found';
            $this->jsonFalse($res);
        }

        if ($terminasi->whereNotNull('approved_at')->isNotEmpty()) {
            $res['message'] = 'Termination has been approved';
            $this->jsonFalse($res);
        }

        TrnTerminasiModel::whereIn('id', $ids)->delete();

        $res['message'] = 'Sucessfully deleted termination';
        $this->jsonTrue($res);
    }

    public function save_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $rows = $input['data'] ?? null;
        if (! is_array($rows) || empty($rows)) {
            $res['message'] = 'Termination data must be inputted';
            $this->jsonFalse($res);
        }

        //# Same checks as save_termination_form for every row, plus the same NIK twice in one import. Nothing is saved when one row fails
        $error = [];
        $seen = [];
        foreach ($rows as $index => $data) {
            $data = is_array($data) ? $data : [];
            $label = 'Row '.($index + 1).(is_scalar($data['nik'] ?? null) ? ' (NIK '.$data['nik'].')' : '');

            foreach ($this->validate_termination($data) as $message) {
                $error[] = $label.': '.$message;
            }

            if (is_scalar($data['nik'] ?? null)) {
                if (isset($seen[(string) $data['nik']])) {
                    $error[] = $label.': NIK is inputted more than once';
                }
                $seen[(string) $data['nik']] = true;
            }
        }

        if (count($error) > 0) {
            $res['message'] = 'Termination data is not valid';
            $res['error'] = $error;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            foreach ($rows as $data) {
                $terminasi = new TrnTerminasiModel();
                $terminasi->nik = $data['nik'];
                $terminasi->tanggal_efektif = $data['tanggal_efektif'];
                $terminasi->proporsional_payroll = $data['proporsional_payroll'];
                $terminasi->kode_terminasi = $data['kode_terminasi'];
                $terminasi->deskripsi = $data['deskripsi'] ?? null;
                $terminasi->created_by = $nik;
                $terminasi->updated_by = $nik;
                $terminasi->save();
            }

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res['message'] = 'Something wrong saving termination';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Termination has been saved';
        $this->add_termination_loan_warning($res, array_column($rows, 'nik'));
        $this->jsonTrue($res);
    }

    public function save_termination_form(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $error = $this->validate_termination($input);
        if (count($error) > 0) {
            $res['message'] = 'Termination data is not valid';
            $res['error'] = $error;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $terminasi = new TrnTerminasiModel();
            $terminasi->nik = $input['nik'];
            $terminasi->tanggal_efektif = $input['tanggal_efektif'];
            $terminasi->proporsional_payroll = $input['proporsional_payroll'];
            $terminasi->kode_terminasi = $input['kode_terminasi'];
            $terminasi->deskripsi = $input['deskripsi'] ?? null;
            $terminasi->created_by = $nik;
            $terminasi->updated_by = $nik;
            $terminasi->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res['message'] = 'Something wrong saving termination';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Termination has been saved';
        $this->add_termination_loan_warning($res, [$input['nik']]);
        $this->jsonTrue($res);
    }

    //# Checks of one termination for save_termination_form and every row of save_termination (rows the import preview returned).
    //# Result: the error messages, empty when the row can be saved
    private function validate_termination(array $input): array
    {
        $error = [];
        $biodata = null;

        if (is_scalar($input['nik'] ?? null) && (string) $input['nik'] !== '') {
            /** @var ?BiodataModel $biodata */
            $biodata = BiodataModel::where('nik', $input['nik'])->first();
            if (! isset($biodata)) {
                $error[] = 'Biodata is not valid';
            } else {
                //# Hanya status Pending dan Approved yang menghalangi, Rejected dan Canceled boleh insert baru
                $terminasi_aktif = TrnTerminasiModel::where('nik', $biodata->nik)->whereNull('rejected_at')->whereNull('canceled_at')->first();
                if (isset($terminasi_aktif)) {
                    $error[] = isset($terminasi_aktif->approved_at)
                        ? 'Biodata has been terminated'
                        : 'Biodata still has a pending termination. Please approve or cancel current termination';
                }
            }
        } else {
            $error[] = 'NIK must be inputted';
        }

        if (is_scalar($input['tanggal_efektif'] ?? null) && (string) $input['tanggal_efektif'] !== '') {
            $d = DateTime::createFromFormat('Y-m-d', (string) $input['tanggal_efektif']);
            if ($d === false || $d->format('Y-m-d') != $input['tanggal_efektif']) {
                $error[] = 'Effective date has wrong format';
            } elseif (isset($biodata)) {
                if (Carbon::parse($input['tanggal_efektif'])->lte(Carbon::parse($biodata->tanggal_bergabung))) {
                    $error[] = 'Termination date entry is before join date';
                }
            }
        } else {
            $error[] = 'Effective date must be inputted';
        }

        if (is_scalar($input['proporsional_payroll'] ?? null) && (string) $input['proporsional_payroll'] !== '') {
            if ((string) $input['proporsional_payroll'] != '1' && (string) $input['proporsional_payroll'] != '0') {
                $error[] = 'Proposional payroll must be between 1/0';
            }
        } else {
            $error[] = 'Proposional payroll must be inputted';
        }

        if (is_scalar($input['kode_terminasi'] ?? null) && (string) $input['kode_terminasi'] !== '') {
            if (! TerminasiModel::where('kode', $input['kode_terminasi'])->exists()) {
                $error[] = 'Termination is not valid';
            }
        } else {
            $error[] = 'Termination code must be inputted';
        }

        //# The "Salary has been posted this month, please unpost first" check stays off here, approve_termination checks posted salary

        return $error;
    }

    //# Outstanding loans per employee: approved, not rejected / eliminated loans that still have an unpaid installment (tanggal_bayar empty).
    //# Result: [nik => ["jumlah_pinjaman" => loans, "sisa_cicilan" => unpaid installments, "sisa_pinjaman" => unpaid amount]], only NIK that have one
    private function outstanding_loan(array $niks): array
    {
        $result = [];
        foreach ($this->outstanding_loan_query($niks)->with('detail')->get() as $item) {
            $belum_bayar = $item->detail->filter(fn ($detail): bool => $this->installment_unpaid($detail));
            if ($belum_bayar->isEmpty()) {
                continue;
            }

            $result[$item->nik] ??= ['jumlah_pinjaman' => 0, 'sisa_cicilan' => 0, 'sisa_pinjaman' => 0];
            $result[$item->nik]['jumlah_pinjaman'] += 1;
            $result[$item->nik]['sisa_cicilan'] += $belum_bayar->count();
            $result[$item->nik]['sisa_pinjaman'] += (int) $belum_bayar->sum('harga');
        }

        return $result;
    }

    //# Loans that block a termination: approved, not rejected / canceled / eliminated. Whether one still has an unpaid installment is checked after loading
    private function outstanding_loan_query(array $niks): Builder
    {
        return TrnPinjamanModel::whereIn('nik', array_values(array_unique($niks)))
            ->whereNotNull('approved_at')
            ->whereNull('rejected_at')
            ->whereNull('canceled_at')
            ->whereNull('eliminated_at');
    }

    private function installment_unpaid(TrnPinjamanDetailModel $detail): bool
    {
        $bayar = $detail->getRawOriginal('tanggal_bayar');

        return empty($bayar) || $bayar == '0000-00-00';
    }

    //# The outstanding loans of one employee, each row shaped like PayrollController::get_loan_sub_header (status is always Ongoing here),
    //# so approve_termination can show them and the page can eliminate them by id
    private function existed_loan(string $nik): array
    {
        $loans = $this->outstanding_loan_query([$nik])->with([
            'biodata',
            'detail' => function ($query) {
                $query->orderBy('periode_pembayaran', 'asc')->with([
                    'detail_perusahaan.perusahaan',
                    'trn_posisi.posisi',
                    'tipe_karyawan',
                ]);
            },
            'tipe_pinjaman',
            'trn_detail_perusahaan.perusahaan',
            'trn_posisi.posisi',
            'tipe_karyawan',
        ])->orderBy('created_at', 'desc')->get();

        $result = [];
        foreach ($loans as $item) {
            /** @var EloquentCollection $detail_not_paid */
            $detail_not_paid = $item->detail->filter(fn ($detail): bool => $this->installment_unpaid($detail));
            if ($detail_not_paid->isEmpty()) {
                continue;
            }

            /** @var ?TipePinjamanModel $tipe_pinjaman */
            $tipe_pinjaman = $item->tipe_pinjaman;
            $detail_rows = $item->detail->map(function ($detail) use ($tipe_pinjaman): array {
                $share = $this->loan_share_split((int) $detail->harga, $tipe_pinjaman);

                return [
                    'id' => $detail->id,
                    'periode_bayar' => $detail->periode_pembayaran,
                    'harga' => $detail->harga,
                    'kode_perusahaan' => $detail->detail_perusahaan?->perusahaan?->kode,
                    'nama_perusahaan' => $detail->detail_perusahaan?->perusahaan?->nama,
                    'kode_posisi' => $detail->trn_posisi?->posisi?->kode,
                    'nama_posisi' => $detail->trn_posisi?->posisi?->nama,
                    'kode_tingkat_jabatan' => $detail->kode_tingkat_jabatan,
                    'nama_tipe_karyawan' => $detail->tipe_karyawan?->nama,
                    'status' => $this->installment_unpaid($detail) ? 'Unpaid' : 'Paid',
                    'harga_karyawan' => $share['karyawan'],
                    'harga_perusahaan' => $share['perusahaan'],
                ];
            });

            $result[] = [
                'id' => $item->id,
                'nomor_pinjaman' => $item->nomor_pinjaman,
                'nik' => $item->nik,
                'nama_lengkap' => $item->biodata?->nama,
                'tanggal_diserahkan' => $item->tanggal_diserahkan,
                'kode_tipe_pinjaman' => $tipe_pinjaman?->kode,
                'nama_tipe_pinjaman' => $tipe_pinjaman?->nama,
                'harga' => $item->harga,
                'tenor' => $item->tenor,
                'tanggal_efektif' => $item->tanggal_efektif,
                'kode_perusahaan' => $item->trn_detail_perusahaan?->perusahaan?->kode,
                'nama_perusahaan' => $item->trn_detail_perusahaan?->perusahaan?->nama,
                'kode_posisi' => $item->trn_posisi?->posisi?->kode,
                'nama_posisi' => $item->trn_posisi?->posisi?->nama,
                'kode_tingkat_jabatan' => $item->kode_tingkat_jabatan,
                'nama_tipe_karyawan' => $item->tipe_karyawan?->nama,
                'status' => 'Ongoing',
                'tanggal_eliminasi' => $item->tanggal_eliminasi,
                'total_eliminasi' => (int) $detail_not_paid->sum('harga'),
                'eliminated_reason' => $item->eliminated_reason,
                'canceled_at' => $item->canceled_at,
                'canceled_reason' => $item->canceled_reason,
                'porsi_karyawan' => $tipe_pinjaman?->porsi_karyawan,
                'subsidi_perusahaan' => $tipe_pinjaman?->subsidi_perusahaan,
                'total_harga_karyawan' => $detail_rows->sum('harga_karyawan'),
                'total_harga_perusahaan' => $detail_rows->sum('harga_perusahaan'),
                'is_preview' => false,
                'detail' => $detail_rows->values()->all(),
                'created_at' => Carbon::parse($item->created_at)->format('Y-m-d H:i:s'),
                'updated_at' => Carbon::parse($item->updated_at)->format('Y-m-d H:i:s'),
                'created_by' => $item->created_by,
                'updated_by' => $item->updated_by,
            ];
        }

        return $result;
    }

    //# Same split as PayrollController::loan_share: employee share by porsi_karyawan : subsidi_perusahaan, the company gets the rest
    private function loan_share_split(int $harga, ?TipePinjamanModel $tipe_pinjaman): array
    {
        $porsi_karyawan = (float) ($tipe_pinjaman?->porsi_karyawan ?? 0);
        $total_porsi = $porsi_karyawan + (float) ($tipe_pinjaman?->subsidi_perusahaan ?? 0);

        $karyawan = $total_porsi > 0 ? (int) round($harga * $porsi_karyawan / $total_porsi) : $harga;

        return [
            'karyawan' => $karyawan,
            'perusahaan' => $harga - $karyawan,
        ];
    }

    //# Termination is saved anyway, the outstanding loan is only a notice here. approve_termination still refuses until it is settled or eliminated.
    //# existed_loan is always in the response ([] when there is none), warning only when there is a loan
    private function add_termination_loan_warning(array &$res, array $niks): void
    {
        $res['existed_loan'] = [];

        $loan = $this->outstanding_loan($niks);
        if (empty($loan)) {
            return;
        }

        $res['warning'] = [];
        foreach ($loan as $nik_loan => $item) {
            $res['warning'][] = 'NIK '.$nik_loan.' still has '.$item['sisa_cicilan'].' unpaid loan installment(s) of Rp '.number_format($item['sisa_pinjaman'], 0, ',', '.')
                .'. Please settle or eliminate it before the termination is approved';
            $res['existed_loan'][] = ['nik' => (string) $nik_loan] + $item;
        }
    }

    ## The BPJS TK "tenaga kerja NA" upload file (template_tk_na.xlsx: Petunjuk Pengisian, data_tk_na, SEBAB NA) for the given employees.
    ## Request: data = [{nik, kode_na?, tgl_kejadian?, keterangan?}]. kode_na (A1..A10) is the SEBAB NA. When it is left out it comes from
    ## the employee's latest approved termination through mst_terminasi_bpjs_map; sending it overrides that. tgl_kejadian (Y-m-d) is required for A6.
    ## KPJ is the nomor_member of the latest trn_bpjs_tk row. The xlsx comes back as base64 in "file", like the report exports.
    ## On a problem nothing is built: "message" is the first one and "errors" lists them all (one text per problem).
    public function export_bpjs_tk_na(Request $request): void
    {
        $input = $request->all();
        $items = $input['data'] ?? null;
        if (! is_array($items) || count($items) === 0) {
            $this->jsonFalse('data is required');
        }

        $errors = [];
        $wanted = [];
        foreach ($items as $item) {
            $nik = is_array($item) && is_string($item['nik'] ?? null) ? trim($item['nik']) : '';
            if ($nik === '') {
                $errors[] = 'nik is required';
            } elseif (isset($wanted[$nik])) {
                $errors[] = "$nik: listed more than once";
            } else {
                $wanted[$nik] = [
                    'kode_na' => is_string($item['kode_na'] ?? null) && trim($item['kode_na']) !== '' ? trim($item['kode_na']) : null,
                    'tgl_kejadian' => is_string($item['tgl_kejadian'] ?? null) && trim($item['tgl_kejadian']) !== '' ? trim($item['tgl_kejadian']) : null,
                    'keterangan' => is_string($item['keterangan'] ?? null) ? trim($item['keterangan']) : null,
                ];
            }
        }
        $niks = array_keys($wanted);

        $mapRows = TerminasiBpjsMapModel::ordered();
        $sebabNa = $mapRows->unique('kode_na')->map(fn ($row) => ['kode_na' => $row->kode_na, 'sebab_na' => $row->sebab_na])->values()->all();
        $kodeNaByTerminasi = $mapRows->whereNotNull('kode_terminasi')->pluck('kode_na', 'kode_terminasi');

        $biodata = BiodataModel::whereIn('nik', $niks)->get()->keyBy('nik');
        $kpj = TrnBPJSTKModel::whereIn('nik', $niks)->orderByDesc('tanggal_membership')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $needsTermination = array_keys(array_filter($wanted, fn ($w) => $w['kode_na'] === null));
        $terminasi = TrnTerminasiModel::whereIn('nik', $needsTermination)
            ->whereNotNull('approved_at')->whereNull('canceled_at')->whereNull('rejected_at')
            ->orderByDesc('tanggal_efektif')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');

        $rows = [];
        foreach ($wanted as $nik => $w) {
            $problems = count($errors);

            /** @var ?BiodataModel $bio */
            $bio = $biodata->get($nik);
            if ($bio === null) {
                $errors[] = "$nik: employee not found";
                continue;
            }
            $tanggalLahir = $bio->getRawOriginal('tanggal_lahir');
            if (! $tanggalLahir || $tanggalLahir === '0000-00-00') {
                $errors[] = "$nik: birth date is empty";
            }

            $nomorKpj = $kpj->get($nik)?->nomor_member;
            if (! $nomorKpj) {
                $errors[] = "$nik: no BPJS TK number (KPJ)";
            }

            $kodeNa = $w['kode_na'];
            if ($kodeNa !== null) {
                if (! in_array($kodeNa, array_column($sebabNa, 'kode_na'), true)) {
                    $errors[] = "$nik: unknown BPJS NA code $kodeNa";
                    $kodeNa = null;
                }
            } else {
                $kodeTerminasi = $terminasi->get($nik)?->kode_terminasi;
                if ($kodeTerminasi === null) {
                    $errors[] = "$nik: no approved termination, send kode_na";
                } elseif (! $kodeNaByTerminasi->has($kodeTerminasi)) {
                    $errors[] = "$nik: termination type $kodeTerminasi has no BPJS NA code, send kode_na";
                } else {
                    $kodeNa = $kodeNaByTerminasi->get($kodeTerminasi);
                }
            }

            if ($w['tgl_kejadian'] !== null && ! Carbon::hasFormat($w['tgl_kejadian'], 'Y-m-d')) {
                $errors[] = "$nik: tgl_kejadian must be Y-m-d";
            } elseif ($kodeNa === 'A6' && $w['tgl_kejadian'] === null) {
                $errors[] = "$nik: tgl_kejadian is required for A6 (Meninggal Dunia)";
            }

            if (count($errors) === $problems) {
                $rows[] = [
                    'kpj' => $nomorKpj,
                    'nama' => $bio->nama,
                    'tgl_lahir' => $tanggalLahir,
                    'kode_na' => $kodeNa,
                    'tgl_kejadian' => $w['tgl_kejadian'],
                    'keterangan' => $w['keterangan'],
                ];
            }
        }

        if (count($errors) > 0) {
            $res['message'] = $errors[0] . (count($errors) > 1 ? ' (and ' . (count($errors) - 1) . ' more)' : '');
            $res['errors'] = $errors;
            $this->jsonFalse($res);
        }

        $res['filename'] = 'template_tk_na_' . Carbon::now()->format('YmdHis') . '.xlsx';
        $res['file'] = base64_encode(BpjsTkNaExport::build($rows, $sebabNa));
        $this->jsonTrue($res);
    }

    ## Employee types that have a period (mst_tipe_karyawan.bulan > 0) but are still STATUS_PEGAWAI "T" in the BPJS TK lanjutan file: acting and probation.
    private const BPJS_TK_LANJUTAN_TIPE_T = ['ACT', 'PRB'];

    ## The BPJS TK "tenaga kerja lanjutan" upload file (template_tk_lanjutan.xlsx: Petunjuk Pengisian, data_tk_lanjutan, Lokasi Pekerjaan) for the given employees.
    ## Request: data = [{nik}]. The xlsx comes back as base64 in "file", like export_bpjs_tk_na. One row per employee, from:
    ##   NOMOR_IDENTITAS the KTP number, KPJ the nomor_member of the latest trn_bpjs_tk row, NO_PEGAWAI the nik
    ##   UPAH the wage base: the BPJS TK plan of the employee (trn_npp_tk) gives a formula for the employee's salary template (mst_bpjs_tk_formula),
    ##        summed from the current upah of those salary components. No UMP or minimum applied, that is the payroll's job.
    ##   LOKASI_PEKERJAAN the BPJS code of the city of the employee's position location (mst_kota_bpjs_map)
    ##   STATUS_PEGAWAI Y for an employee type with a period (bulan > 0) except acting and probation, otherwise T. TGL_AKHIR_KONTRAK is only filled for Y.
    ##   TGL_AWAL_BEKERJA the join date, or the 1st of the next month when it is after the cutoff of its month (start_date_by_cutoff).
    ##        A month without a cutoff row keeps the join date as it is.
    ## On a problem nothing is built: "message" is the first one and "errors" lists them all (one text per problem).
    public function export_bpjs_tk_lanjutan(Request $request): void
    {
        $input = $request->all();
        $items = $input['data'] ?? null;
        if (! is_array($items) || count($items) === 0) {
            $this->jsonFalse('data is required');
        }

        $errors = [];
        $wanted = [];
        foreach ($items as $item) {
            $nik = is_array($item) && is_string($item['nik'] ?? null) ? trim($item['nik']) : '';
            if ($nik === '') {
                $errors[] = 'nik is required';
            } elseif (isset($wanted[$nik])) {
                $errors[] = "$nik: listed more than once";
            } else {
                $wanted[$nik] = true;
            }
        }
        $niks = array_keys($wanted);
        $today = Carbon::today()->format('Y-m-d');

        $biodata = BiodataModel::whereIn('nik', $niks)->get()->keyBy('nik');
        $ktp = TrnKartuTandaPengenalModel::whereIn('nik', $niks)->where('tipe_kartu', 'KTP')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $kpj = TrnBPJSTKModel::whereIn('nik', $niks)->orderByDesc('tanggal_membership')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $tipe = TrnRiwayatTipeKaryawanModel::with('tipe_karyawan')->whereIn('nik', $niks)->where('tanggal_awal', '<=', $today)
            ->orderByDesc('tanggal_awal')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $posisi = TrnRiwayatPosisiModel::with('trn_posisi.trn_department.lokasi')->whereIn('nik', $niks)->where('tanggal_awal', '<=', $today)
            ->orderByDesc('tanggal_awal')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $npp = TrnNPPBPJSTKModel::whereIn('nik', $niks)->where('tanggal_awal', '<=', $today)->orderByDesc('tanggal_awal')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $template = TrnTemplateGajiModel::whereIn('nik', $niks)->where('tanggal_efektif', '<=', $today)->orderByDesc('tanggal_efektif')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $komponen = TrnKomponenGajiModel::whereIn('id_trn_template_gaji', $template->pluck('id'))->where('tanggal_efektif', '<=', $today)
            ->orderByDesc('tanggal_efektif')->orderByDesc('id')->get()->groupBy('id_trn_template_gaji');
        $formula = BPJSTKFormulaModel::whereIn('kode_bpjs_tk', $npp->pluck('kode_bpjs')->unique())->get()
            ->keyBy(fn ($row) => $row->kode_bpjs_tk.'|'.$row->kode_template_gaji);
        $kodeLokasiByKota = KotaBpjsMapModel::whereNotNull('kode_kota')->pluck('kode_lokasi', 'kode_kota');

        $rows = [];
        foreach ($niks as $nik) {
            $problems = count($errors);

            /** @var ?BiodataModel $bio */
            $bio = $biodata->get($nik);
            if ($bio === null) {
                $errors[] = "$nik: employee not found";
                continue;
            }

            $nomorKtp = $ktp->get($nik)?->nomor_kartu;
            if (! $nomorKtp) {
                $errors[] = "$nik: no KTP number";
            }

            $nomorKpj = $kpj->get($nik)?->nomor_member;
            if (! $nomorKpj) {
                $errors[] = "$nik: no BPJS TK number (KPJ)";
            }

            $tanggalLahir = $bio->getRawOriginal('tanggal_lahir');
            if (! $tanggalLahir || $tanggalLahir === '0000-00-00') {
                $tanggalLahir = null;
            }

            $status = null;
            $tanggalAkhirKontrak = null;
            $riwayatTipe = $tipe->get($nik);
            if ($riwayatTipe === null || $riwayatTipe->tipe_karyawan === null) {
                $errors[] = "$nik: no employee type";
            } else {
                $status = $riwayatTipe->tipe_karyawan->bulan > 0 && ! in_array($riwayatTipe->kode_tipe_karyawan, self::BPJS_TK_LANJUTAN_TIPE_T, true) ? 'Y' : 'T';
                if ($status === 'Y') {
                    $tanggalAkhirKontrak = $riwayatTipe->getRawOriginal('tanggal_akhir_kontrak');
                    if (! $tanggalAkhirKontrak || $tanggalAkhirKontrak === '0000-00-00') {
                        $tanggalAkhirKontrak = null;
                        $errors[] = "$nik: contract end date is empty (status Y)";
                    }
                }
            }

            $tanggalBergabung = $bio->getRawOriginal('tanggal_bergabung');
            $tanggalAwal = $this->start_date_by_cutoff($tanggalBergabung, $cutoffError);
            if ($tanggalAwal === null && $tanggalBergabung && $tanggalBergabung !== '0000-00-00') {
                ## The month has no cutoff row (old join dates): the join date itself
                $tanggalAwal = Carbon::parse($tanggalBergabung)->format('Y-m-d');
            } elseif ($tanggalAwal === null) {
                $errors[] = "$nik: $cutoffError";
            }

            $kota = $posisi->get($nik)?->trn_posisi?->trn_department?->lokasi?->kode_kota;
            $kodeLokasi = null;
            if ($kota === null) {
                $errors[] = "$nik: no work location";
            } elseif (! $kodeLokasiByKota->has($kota)) {
                $errors[] = "$nik: city $kota has no BPJS location code (map it in mst_kota_bpjs_map)";
            } else {
                $kodeLokasi = $kodeLokasiByKota->get($kota);
            }

            $upah = null;
            $kodeBpjs = $npp->get($nik)?->kode_bpjs;
            $kodeTemplate = $template->get($nik)?->kode_template_gaji;
            if ($kodeBpjs === null) {
                $errors[] = "$nik: no BPJS TK plan";
            } elseif ($kodeTemplate === null) {
                $errors[] = "$nik: no salary template";
            } elseif (! $formula->has($kodeBpjs.'|'.$kodeTemplate)) {
                $errors[] = "$nik: BPJS TK plan $kodeBpjs has no formula for salary template $kodeTemplate";
            } else {
                ## Newest first, so the first row of each component is its current upah
                $upahByKode = [];
                foreach ($komponen->get($template->get($nik)->id, []) as $row) {
                    $upahByKode[$row->kode_komponen_gaji] ??= $row->upah;
                }
                $upah = BpjsTkLanjutanExport::wage($formula->get($kodeBpjs.'|'.$kodeTemplate)->formula, $upahByKode);
                if ($upah <= 0) {
                    $errors[] = "$nik: wage is 0 (formula {$formula->get($kodeBpjs.'|'.$kodeTemplate)->formula} of plan $kodeBpjs)";
                }
            }

            if (count($errors) === $problems) {
                $rows[] = [
                    'nomor_identitas' => $nomorKtp,
                    'kpj' => $nomorKpj,
                    'no_pegawai' => $nik,
                    'nama' => $bio->nama,
                    'tgl_lahir' => $tanggalLahir,
                    'upah' => $upah,
                    'lokasi_pekerjaan' => $kodeLokasi,
                    'status_pegawai' => $status,
                    'tgl_awal_bekerja' => $tanggalAwal,
                    'tgl_akhir_kontrak' => $tanggalAkhirKontrak,
                ];
            }
        }

        if (count($errors) > 0) {
            $res['message'] = $errors[0] . (count($errors) > 1 ? ' (and ' . (count($errors) - 1) . ' more)' : '');
            $res['errors'] = $errors;
            $this->jsonFalse($res);
        }

        $res['filename'] = 'template_tk_lanjutan_' . Carbon::now()->format('YmdHis') . '.xlsx';
        $res['file'] = base64_encode(BpjsTkLanjutanExport::build($rows));
        $this->jsonTrue($res);
    }

    ## mst_status_pernikahan.kode as the BPJS STATUS_KAWIN: Y married, T not married. A widow or widower was married, so Y.
    private const BPJS_TK_BARU_STATUS_KAWIN = ['SP001' => 'Y', 'SP002' => 'T', 'SP003' => 'Y', 'SP004' => 'Y'];

    ## The BPJS TK "tenaga kerja baru" upload file (template_tk_baru.xlsx: Petunjuk Pengisian, data_tk_baru, Lokasi Pekerjaan) for the given employees.
    ## Request: data = [{nik}]. The xlsx comes back as base64 in "file", like export_bpjs_tk_lanjutan. One row per employee. The wage, work location,
    ## STATUS_PEGAWAI and the dates follow export_bpjs_tk_lanjutan (TANGGAL_KEPESERTAAN is the same date as TGL_AWAL_BEKERJA). The rest, from:
    ##   JENIS_IDENTITAS / NOMOR_IDENTITAS the KTP number, else the passport number (PASSPORT). Neither: an error (a KITAS does not count)
    ##   KODE_NEGARA the ISO code of the nationality (mst_biodata.kewarganegaraan) through mst_negara_bpjs_map
    ##   NAMA_IBU_KANDUNG the "Ibu" row of trn_keluarga. TEMPAT_LAHIR, TANGGAL_LAHIR, JENIS_KELAMIN and ALAMAT (alamat_ktp) from mst_biodata
    ##   STATUS_KAWIN from kode_status_pernikahan (BPJS_TK_BARU_STATUS_KAWIN). NPWP is the NPWP number, or the identity number when there is none
    ## A field BPJS needs that the employee has no value for is an error. On a problem nothing is built: "message" is the first one and
    ## "errors" lists them all (one text per problem).
    public function export_bpjs_tk_baru(Request $request): void
    {
        $input = $request->all();
        $items = $input['data'] ?? null;
        if (! is_array($items) || count($items) === 0) {
            $this->jsonFalse('data is required');
        }

        $errors = [];
        $wanted = [];
        foreach ($items as $item) {
            $nik = is_array($item) && is_string($item['nik'] ?? null) ? trim($item['nik']) : '';
            if ($nik === '') {
                $errors[] = 'nik is required';
            } elseif (isset($wanted[$nik])) {
                $errors[] = "$nik: listed more than once";
            } else {
                $wanted[$nik] = true;
            }
        }
        $niks = array_keys($wanted);
        $today = Carbon::today()->format('Y-m-d');

        $biodata = BiodataModel::whereIn('nik', $niks)->get()->keyBy('nik');
        $ktp = TrnKartuTandaPengenalModel::whereIn('nik', $niks)->where('tipe_kartu', 'KTP')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $paspor = TrnKartuTandaPengenalModel::whereIn('nik', $niks)->where('tipe_kartu', 'Paspor')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $ibu = TrnKeluargaModel::whereIn('nik', $niks)->where('relasi', 'Ibu')->orderBy('id')->get()->unique('nik')->keyBy('nik');
        $tipe = TrnRiwayatTipeKaryawanModel::with('tipe_karyawan')->whereIn('nik', $niks)->where('tanggal_awal', '<=', $today)
            ->orderByDesc('tanggal_awal')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $posisi = TrnRiwayatPosisiModel::with('trn_posisi.trn_department.lokasi')->whereIn('nik', $niks)->where('tanggal_awal', '<=', $today)
            ->orderByDesc('tanggal_awal')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $npp = TrnNPPBPJSTKModel::whereIn('nik', $niks)->where('tanggal_awal', '<=', $today)->orderByDesc('tanggal_awal')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $template = TrnTemplateGajiModel::whereIn('nik', $niks)->where('tanggal_efektif', '<=', $today)->orderByDesc('tanggal_efektif')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');
        $komponen = TrnKomponenGajiModel::whereIn('id_trn_template_gaji', $template->pluck('id'))->where('tanggal_efektif', '<=', $today)
            ->orderByDesc('tanggal_efektif')->orderByDesc('id')->get()->groupBy('id_trn_template_gaji');
        $formula = BPJSTKFormulaModel::whereIn('kode_bpjs_tk', $npp->pluck('kode_bpjs')->unique())->get()
            ->keyBy(fn ($row) => $row->kode_bpjs_tk.'|'.$row->kode_template_gaji);
        $kodeLokasiByKota = KotaBpjsMapModel::whereNotNull('kode_kota')->pluck('kode_lokasi', 'kode_kota');
        $kodeBpjsByNegara = NegaraBpjsMapModel::pluck('kode_bpjs', 'kode_negara');

        $rows = [];
        foreach ($niks as $nik) {
            $problems = count($errors);

            /** @var ?BiodataModel $bio */
            $bio = $biodata->get($nik);
            if ($bio === null) {
                $errors[] = "$nik: employee not found";
                continue;
            }

            $jenisIdentitas = null;
            $nomorIdentitas = $ktp->get($nik)?->nomor_kartu;
            if ($nomorIdentitas) {
                $jenisIdentitas = 'KTP';
            } elseif ($paspor->get($nik)?->nomor_kartu) {
                $jenisIdentitas = 'PASSPORT';
                $nomorIdentitas = $paspor->get($nik)->nomor_kartu;
            } else {
                $errors[] = "$nik: no KTP or passport number";
            }

            $tempatLahir = trim((string) $bio->tempat_lahir);
            if ($tempatLahir === '') {
                $errors[] = "$nik: no place of birth";
            }

            $tanggalLahir = $bio->getRawOriginal('tanggal_lahir');
            if (! $tanggalLahir || $tanggalLahir === '0000-00-00') {
                $tanggalLahir = null;
                $errors[] = "$nik: no date of birth";
            }

            $namaIbu = trim((string) $ibu->get($nik)?->nama_keluarga);
            if ($namaIbu === '') {
                $errors[] = "$nik: no mother's name (trn_keluarga relasi Ibu)";
            }

            $jenisKelamin = $bio->jenis_kelamin;
            if (! in_array($jenisKelamin, ['L', 'P'], true)) {
                $errors[] = "$nik: no gender";
            }

            $statusKawin = self::BPJS_TK_BARU_STATUS_KAWIN[$bio->kode_status_pernikahan] ?? null;
            if ($statusKawin === null) {
                $errors[] = "$nik: no marital status";
            }

            $alamat = trim((string) $bio->alamat_ktp);
            if ($alamat === '') {
                $errors[] = "$nik: no KTP address";
            }

            $npwp = trim((string) $bio->nomor_npwp) !== '' ? trim($bio->nomor_npwp) : $nomorIdentitas;

            $kodeNegara = null;
            if (! $bio->kewarganegaraan) {
                $errors[] = "$nik: no nationality";
            } elseif (! $kodeBpjsByNegara->has($bio->kewarganegaraan)) {
                $errors[] = "$nik: country {$bio->kewarganegaraan} has no BPJS country code (map it in mst_negara_bpjs_map)";
            } else {
                $kodeNegara = $kodeBpjsByNegara->get($bio->kewarganegaraan);
            }

            $status = null;
            $tanggalAkhirKontrak = null;
            $riwayatTipe = $tipe->get($nik);
            if ($riwayatTipe === null || $riwayatTipe->tipe_karyawan === null) {
                $errors[] = "$nik: no employee type";
            } else {
                $status = $riwayatTipe->tipe_karyawan->bulan > 0 && ! in_array($riwayatTipe->kode_tipe_karyawan, self::BPJS_TK_LANJUTAN_TIPE_T, true) ? 'Y' : 'T';
                if ($status === 'Y') {
                    $tanggalAkhirKontrak = $riwayatTipe->getRawOriginal('tanggal_akhir_kontrak');
                    if (! $tanggalAkhirKontrak || $tanggalAkhirKontrak === '0000-00-00') {
                        $tanggalAkhirKontrak = null;
                        $errors[] = "$nik: contract end date is empty (status Y)";
                    }
                }
            }

            $tanggalBergabung = $bio->getRawOriginal('tanggal_bergabung');
            $tanggalAwal = $this->start_date_by_cutoff($tanggalBergabung, $cutoffError);
            if ($tanggalAwal === null && $tanggalBergabung && $tanggalBergabung !== '0000-00-00') {
                ## The month has no cutoff row (old join dates): the join date itself
                $tanggalAwal = Carbon::parse($tanggalBergabung)->format('Y-m-d');
            } elseif ($tanggalAwal === null) {
                $errors[] = "$nik: $cutoffError";
            }

            $kota = $posisi->get($nik)?->trn_posisi?->trn_department?->lokasi?->kode_kota;
            $kodeLokasi = null;
            if ($kota === null) {
                $errors[] = "$nik: no work location";
            } elseif (! $kodeLokasiByKota->has($kota)) {
                $errors[] = "$nik: city $kota has no BPJS location code (map it in mst_kota_bpjs_map)";
            } else {
                $kodeLokasi = $kodeLokasiByKota->get($kota);
            }

            $upah = null;
            $kodeBpjs = $npp->get($nik)?->kode_bpjs;
            $kodeTemplate = $template->get($nik)?->kode_template_gaji;
            if ($kodeBpjs === null) {
                $errors[] = "$nik: no BPJS TK plan";
            } elseif ($kodeTemplate === null) {
                $errors[] = "$nik: no salary template";
            } elseif (! $formula->has($kodeBpjs.'|'.$kodeTemplate)) {
                $errors[] = "$nik: BPJS TK plan $kodeBpjs has no formula for salary template $kodeTemplate";
            } else {
                ## Newest first, so the first row of each component is its current upah
                $upahByKode = [];
                foreach ($komponen->get($template->get($nik)->id, []) as $row) {
                    $upahByKode[$row->kode_komponen_gaji] ??= $row->upah;
                }
                $upah = BpjsTkLanjutanExport::wage($formula->get($kodeBpjs.'|'.$kodeTemplate)->formula, $upahByKode);
                if ($upah <= 0) {
                    $errors[] = "$nik: wage is 0 (formula {$formula->get($kodeBpjs.'|'.$kodeTemplate)->formula} of plan $kodeBpjs)";
                }
            }

            if (count($errors) === $problems) {
                $rows[] = [
                    'no_pegawai' => $nik,
                    'nama' => $bio->nama,
                    'tempat_lahir' => $tempatLahir,
                    'tgl_lahir' => $tanggalLahir,
                    'nama_ibu' => $namaIbu,
                    'jenis_identitas' => $jenisIdentitas,
                    'nomor_identitas' => $nomorIdentitas,
                    'jenis_kelamin' => $jenisKelamin,
                    'status_kawin' => $statusKawin,
                    'npwp' => $npwp,
                    'kode_negara' => $kodeNegara,
                    'upah' => $upah,
                    'alamat' => $alamat,
                    'lokasi_pekerjaan' => $kodeLokasi,
                    'status_pegawai' => $status,
                    'tgl_awal_bekerja' => $tanggalAwal,
                    'tgl_akhir_kontrak' => $tanggalAkhirKontrak,
                ];
            }
        }

        if (count($errors) > 0) {
            $res['message'] = $errors[0] . (count($errors) > 1 ? ' (and ' . (count($errors) - 1) . ' more)' : '');
            $res['errors'] = $errors;
            $this->jsonFalse($res);
        }

        $res['filename'] = 'template_tk_baru_' . Carbon::now()->format('YmdHis') . '.xlsx';
        $res['file'] = base64_encode(BpjsTkBaruExport::build($rows));
        $this->jsonTrue($res);
    }

    public function reject_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id']) ? $input['id'] : [$input['id']];

        $terminasi = TrnTerminasiModel::whereIn('id', $ids)->get();
        if ($terminasi->isEmpty()) {
            $res['message'] = 'Termination not found';
            $this->jsonFalse($res);
        }

        TrnTerminasiModel::whereIn('id', $ids)->update([
            'rejected_at' => Carbon::now(),
            'rejected_by' => $nik,
            'rejected_reason' => $input['reason'],
            'updated_at' => Carbon::now(),
            'updated_by' => $nik,
        ]);

        $res['message'] = 'Termination has been successfully rejected';
        $this->jsonTrue($res);
    }

    public function approve_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id']) ? $input['id'] : [$input['id']];

        foreach ($ids as $id) {
            $terminasi = TrnTerminasiModel::where('id', $id)->first();
            if (! isset($terminasi)) {
                $res['message'] = 'Termination not found';
                $this->jsonFalse($res);
            }

            //# Only a Pending termination (not approved, rejected or canceled yet) can be approved
            if (isset($terminasi->approved_at) || isset($terminasi->rejected_at) || isset($terminasi->canceled_at)) {
                $status = isset($terminasi->canceled_at) ? 'canceled' : (isset($terminasi->rejected_at) ? 'rejected' : 'approved');
                $res['message'] = 'Termination of NIK '.$terminasi->nik.' has already been '.$status.', only a pending termination can be approved';
                $this->jsonFalse($res);
            }

            // if (Carbon::parse($terminasi->tanggal_efektif)->lt(Carbon::now())) {
            //     $res["message"] = "Current date has passed the effective date, please change the effective date of the termination";
            //     $this->jsonFalse($res);
            // }

            $biodata = BiodataModel::with([
                'riwayat_detail_perusahaan',
                'riwayat_posisi',
                'riwayat_tingkat_jabatan',
                'riwayat_tipe_karyawan',
                'pph_status_last',
                'trn_bpjs_kes',
                'trn_npp_bpjs_kes',
                'trn_bpjs_tk',
                'trn_npp_bpjs_tk',
            ])->where('nik', $terminasi->nik)->first();

            if (! isset($biodata)) {
                $res['message'] = 'Biodata not found';
                $this->jsonFalse($res);
            }

            $jadwal_gaji_aktif = TrnJadwalGajiModel::where('nik', $biodata->nik)
                ->whereNotNull('approved_at')
                ->whereNull('rejected_at')
                ->whereNull('eliminated_at')
                ->where('tanggal_akhir', '>=', Carbon::parse($terminasi->tanggal_efektif)->format('Y-m-d'))
                ->exists();
            if ($jadwal_gaji_aktif) {
                $res['message'] = 'NIK '.$biodata->nik.' still has an active salary schedule (trn_jadwal_gaji), please eliminate it first';
                $this->jsonFalse($res);
            }

            //# same rule as the notice on save (outstanding_loan), here it blocks the approval.
            //# existed_loan lists those loans like loan_sub_header, so the page can eliminate them (eliminate_loan by id)
            $existed_loan = $this->existed_loan((string) $biodata->nik);
            if (count($existed_loan) > 0) {
                $res['message'] = 'NIK '.$biodata->nik.' still has an outstanding loan, please settle or eliminate it first';
                $res['existed_loan'] = $existed_loan;
                $this->jsonFalse($res);
            }

            $poh = TrnPOHModel::where('nik', $biodata->nik)->whereNull('tanggal_inaktif')->get();
            if (count($poh) <= 0) {
                $res['message'] = 'POH Not found';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_detail_perusahaan)) {
                $riwayat_detail_perusahaan = TrnRiwayatDetailPerusahaanModel::where('id', $biodata->riwayat_detail_perusahaan->id)->first();
                if (! isset($riwayat_detail_perusahaan)) {
                    $res['message'] = 'Detail company history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Detail company history is not available';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_posisi)) {
                $riwayat_posisi = TrnRiwayatPosisiModel::where('id', $biodata->riwayat_posisi->id)->first();
                if (! isset($riwayat_posisi)) {
                    $res['message'] = 'Position history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Position history is not available';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_tingkat_jabatan)) {
                $riwayat_tingkat_jabatan = TrnRiwayatTingkatJabatanModel::where('id', $biodata->riwayat_tingkat_jabatan->id)->first();
                if (! isset($riwayat_tingkat_jabatan)) {
                    $res['message'] = 'Job level history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Job level history is not available';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_tipe_karyawan)) {
                $riwayat_tipe_karyawan = TrnRiwayatTipeKaryawanModel::where('id', $biodata->riwayat_tipe_karyawan->id)->first();
                if (! isset($riwayat_tipe_karyawan)) {
                    $res['message'] = 'Staff type history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Staff type history is not available';
                $this->jsonFalse($res);
            }

            try {
                DB::connection('payroll_2026')->beginTransaction();
                $models = [
                    TrnPPHStatusModel::class => 'tanggal_awal',
                    TrnBPJSKesModel::class => 'tanggal_membership',
                    TrnNPPBPJSKesModel::class => 'tanggal_awal',
                    TrnBPJSTKModel::class => 'tanggal_membership',
                    TrnNPPBPJSTKModel::class => 'tanggal_awal',
                ];

                foreach ($models as $model => $orderColumn) {
                    $last = $model::where('nik', $biodata->nik)
                        ->orderBy($orderColumn, 'desc')
                        ->orderBy('id', 'desc')
                        ->first();

                    if ($last) {
                        $last->tanggal_akhir = $terminasi->tanggal_efektif;
                        $last->updated_at = Carbon::now()->format('Y-m-d H:i:s');
                        $last->updated_by = $nik;
                        $last->save();
                    }
                }

                DB::connection('payroll_2026')->commit();

                DB::connection('hr_master_2026')->beginTransaction();
                $biodata->tanggal_resign = $terminasi->tanggal_efektif;
                $biodata->save();
                DB::connection('hr_master_2026')->commit();

                DB::connection('hr_transaksi_2026')->beginTransaction();
                $terminasi->approved_at = Carbon::now();
                $terminasi->approved_by = $nik;
                $terminasi->updated_at = Carbon::now();
                $terminasi->updated_by = $nik;
                $terminasi->save();

                foreach ($poh as $data) {
                    $data->tanggal_inaktif = $terminasi->tanggal_efektif;
                    $data->save();
                }

                $riwayat_detail_perusahaan->tanggal_akhir = $terminasi->tanggal_efektif;
                $riwayat_detail_perusahaan->updated_at = Carbon::now();
                $riwayat_detail_perusahaan->updated_by = $nik;
                $riwayat_detail_perusahaan->save();

                $riwayat_posisi->tanggal_akhir = $terminasi->tanggal_efektif;
                $riwayat_posisi->updated_at = Carbon::now();
                $riwayat_posisi->updated_by = $nik;
                $riwayat_posisi->save();

                $riwayat_tingkat_jabatan->tanggal_akhir = $terminasi->tanggal_efektif;
                $riwayat_tingkat_jabatan->updated_at = Carbon::now();
                $riwayat_tingkat_jabatan->updated_by = $nik;
                $riwayat_tingkat_jabatan->save();

                $riwayat_tipe_karyawan->tanggal_akhir = $terminasi->tanggal_efektif;
                $riwayat_tipe_karyawan->updated_at = Carbon::now();
                $riwayat_tipe_karyawan->updated_by = $nik;
                $riwayat_tipe_karyawan->save();

                DB::connection('hr_transaksi_2026')->commit();

            } catch (Exception $e) {
                Log::error($e);

                TrnPPHStatusModel::where('nik', $biodata->nik)->update([
                    'tanggal_akhir' => '2999-12-31',
                    'updated_at' => Carbon::now()->format('Y-m-d H:i:s'),
                    'updated_by' => $nik,
                ]);

                TrnBPJSKesModel::where('nik', $biodata->nik)->update([
                    'tanggal_akhir' => '2999-12-31',
                    'updated_at' => Carbon::now()->format('Y-m-d H:i:s'),
                    'updated_by' => $nik,
                ]);
                TrnNPPBPJSKesModel::where('nik', $biodata->nik)->update([
                    'tanggal_akhir' => '2999-12-31',
                    'updated_at' => Carbon::now()->format('Y-m-d H:i:s'),
                    'updated_by' => $nik,
                ]);

                TrnBPJSTKModel::where('nik', $biodata->nik)->update([
                    'tanggal_akhir' => '2999-12-31',
                    'updated_at' => Carbon::now()->format('Y-m-d H:i:s'),
                    'updated_by' => $nik,
                ]);
                TrnNPPBPJSTKModel::where('nik', $biodata->nik)->update([
                    'tanggal_akhir' => '2999-12-31',
                    'updated_at' => Carbon::now()->format('Y-m-d H:i:s'),
                    'updated_by' => $nik,
                ]);

                if (isset($biodata)) {
                    $biodata->tanggal_resign = null;
                    $biodata->save();
                }
                DB::connection('hr_transaksi_2026')->rollback();

                $res['message'] = 'Termination approval failed';
                $this->jsonFalse($res);
            }
        }

        $res['message'] = 'Termination has been approved';
        $this->jsonTrue($res);
    }

    public function unposting_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (($input['id'] ?? '') === '') {
            $res['message'] = 'Id is required!';

            return $this->jsonFalse($res);
        }

        $terminasi = TrnTerminasiModel::where('id', $input['id'])->first();

        if (! isset($terminasi)) {
            $res['message'] = 'Termination not found';

            return $this->jsonFalse($res);
        }

        if (! isset($terminasi->approved_at) || isset($terminasi->rejected_at)) {
            $res['message'] = 'Termination has not been approved';

            return $this->jsonFalse($res);
        }

        $tanggal_efektif = Carbon::parse($terminasi->tanggal_efektif)->format('Y-m-d');

        $periode_awal = Carbon::parse($terminasi->tanggal_efektif)->firstOfMonth()->format('Y-m-d');
        if (TrnGajiFinalModel::where('nik', $terminasi->nik)->whereNotNull('tanggal_posting')->where('tanggal_periode', '>=', $periode_awal)->exists()) {
            $res['message'] = 'Salary has been posted, please unpost salary first';

            return $this->jsonFalse($res);
        }

        $pcn_baru = TrnPCNModel::where('nik', $terminasi->nik)->whereNotNull('approved_at')->where('tanggal_efektif', '>=', $tanggal_efektif)->exists();
        $terminasi_baru = TrnTerminasiModel::where('nik', $terminasi->nik)->whereNotNull('approved_at')->where('id', '>', $terminasi->id)->exists();

        if ($pcn_baru || $terminasi_baru) {
            $res['message'] = 'There is a newer transaction, please unpost it first';

            return $this->jsonFalse($res);
        }

        $biodata = BiodataModel::where('nik', $terminasi->nik)->first();

        if (! isset($biodata)) {
            $res['message'] = 'Biodata not found';

            return $this->jsonFalse($res);
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');

        try {
            //# Semua model memakai koneksi default hr_master_2026 (nama tabel lintas database), jadi transaksi ini yang berlaku
            DB::connection('hr_master_2026')->beginTransaction();

            //# Hanya baris yang ditutup oleh terminasi ini yang dibuka lagi
            $models = [
                TrnPPHStatusModel::class,
                TrnBPJSKesModel::class,
                TrnNPPBPJSKesModel::class,
                TrnBPJSTKModel::class,
                TrnNPPBPJSTKModel::class,
                TrnRiwayatDetailPerusahaanModel::class,
                TrnRiwayatPosisiModel::class,
                TrnRiwayatTingkatJabatanModel::class,
                TrnRiwayatTipeKaryawanModel::class,
            ];

            foreach ($models as $model) {
                $model::where('nik', $terminasi->nik)->where('tanggal_akhir', $tanggal_efektif)->update([
                    'tanggal_akhir' => '2999-12-31',
                    'updated_at' => $now,
                    'updated_by' => $nik,
                ]);
            }

            TrnPOHModel::where('nik', $terminasi->nik)->where('tanggal_inaktif', $tanggal_efektif)->update([
                'tanggal_inaktif' => null,
            ]);

            $biodata->tanggal_resign = null;
            $biodata->save();

            $terminasi->approved_at = null;
            $terminasi->approved_by = null;
            $terminasi->updated_at = $now;
            $terminasi->updated_by = $nik;
            $terminasi->save();

            DB::connection('hr_master_2026')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::connection('hr_master_2026')->rollBack();

            $res['message'] = 'Termination unposting failed';

            return $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully unposted termination';

        return $this->jsonTrue($res);
    }

    public function cancel_termination(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id'] ?? '') ? $input['id'] : [$input['id'] ?? ''];

        foreach ($ids as $id) {
            $terminasi = TrnTerminasiModel::where('id', $id)->first();
            if (! isset($terminasi)) {
                $res['message'] = 'Termination not found';
                $this->jsonFalse($res);
            }

            if (isset($terminasi->canceled_at)) {
                $res['message'] = 'Termination has been canceled';
                $this->jsonFalse($res);
            }

            if (isset($terminasi->approved_at)) {
                $res['message'] = 'Termination has been approved';
                $this->jsonFalse($res);
            }
        }

        TrnTerminasiModel::whereIn('id', $ids)->update([
            'canceled_at' => Carbon::now(),
            'canceled_by' => $nik,
            'canceled_reason' => $input['canceled_reason'] ?? '',
            'updated_at' => Carbon::now(),
            'updated_by' => $nik,
        ]);

        $res['message'] = 'Termination has been successfully canceled';
        $this->jsonTrue($res);
    }

    public function pcn_template()
    {
        $spreadsheet = new Spreadsheet();

        //### PCN #####
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Employee Movement');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'tanggal_awal_fisik, tanggal_efektif, kontrak_awal, kontrak_akhir, acting_sampai harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet->setCellValue('A3', 'tipe_pcn harus diisi dengan PROMOTION, DEMOTION, TRANSFER, TRANSFER COMPANY, atau TRANSFER GROUP');
        $sheet->setCellValue('A4', 'acting harus diisi dengan yes/no');

        $sheet->getStyle('A1:A4')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row = [
            'nik',
            'tanggal_efektif',
            'tipe_pcn',
            'deskripsi',
            'kode_perusahaan',
            'kode_lokasi_payroll',
            'kode_department',
            'kode_posisi',
            'kode_lokasi_fisik',
            'tanggal_awal_fisik',
            'kode_tingkat_jabatan',
            'kode_tipe_karyawan',
            'kontrak_awal',
            'kontrak_akhir',
            'acting',
            'acting_sampai',
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col.'6', $r);
            $sheet->getStyle($col.'6')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        $sheet2 = new Worksheet($spreadsheet, 'Salary Update');
        $spreadsheet->addSheet($sheet2);
        $spreadsheet->setActiveSheetIndexByName('Salary Update');

        $sheet2->setCellValue('A1', 'Catatan :');
        $sheet2->setCellValue('A2', 'tanggal_efektif harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet2->setCellValue('A3', 'acting dan sk_gaji harus diisi dengan yes/no');

        $sheet2->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row = [
            'nik',
            'nomor_surat',
            'kode_template_gaji',
            'kode_komponen_gaji',
            'prorate',
            'tanggal_efektif',
            'deskripsi',
            'upah',
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet2->setCellValue($col.'5', $r);
            $sheet2->getStyle($col.'5')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        $spreadsheet->setActiveSheetIndexByName('Employee Movement');

        $writer = new Xlsx($spreadsheet);
        ob_start();
        // Storage::disk('public')->path('test.xlsx') untuk save di local dulu

        // php://output untuk dikirim ke api
        $writer->save('php://output');
        $excelContent = ob_get_clean();
        $base64ExcelContent = base64_encode($excelContent);

        $res['file'] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    public function pcn_return(Request $request)
    {
        $input = $request->all();

        $filedata = base64_decode($input['file']);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Employee Movement');
        if (! isset($sheet)) {
            $res['message'] = 'Employee Movement sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet->toArray();
        $data = array_slice($data, 5);
        $headers = array_shift($data);

        $template = [
            'nik',
            'tanggal_efektif',
            'tipe_pcn',
            'deskripsi',
            'kode_perusahaan',
            'kode_lokasi_payroll',
            'kode_department',
            'kode_posisi',
            'kode_lokasi_fisik',
            'tanggal_awal_fisik',
            'kode_tingkat_jabatan',
            'kode_tipe_karyawan',
            'kontrak_awal',
            'kontrak_akhir',
            'acting',
            'acting_sampai',
        ];

        $results = [
            'employee_movement' => [],
            'salary_update' => [],
        ];

        $nik_to_data = [];

        if ($headers != $template) {
            $res['message'] = 'Template is not valid';
            $this->jsonFalse($res);
        } else {
            foreach ($data as $index => $row) {

                $row = array_combine((array) $headers, $row);

                $error = [];

                if (isset($row['nik'])) {
                    $biodata = BiodataModel::with([
                        'riwayat_detail_perusahaan',
                        'riwayat_posisi',
                        'riwayat_tingkat_jabatan',
                        'riwayat_tipe_karyawan',
                        'trn_pcn' => function ($query) {
                            $query->whereNull('approved_at')->whereNull('canceled_at');
                        },
                        'trn_template_gaji',
                        'trn_terminasi',
                    ])->where('nik', $row['nik'])->first();
                    if (! isset($biodata)) {
                        $error[] = 'Biodata is not valid';
                    } else {
                        if (! isset($nik_to_data[$biodata->nik])) {
                            $nik_to_data[$biodata->nik] = [
                                'detail_perusahaan' => $biodata->riwayat_detail_perusahaan->id_detail_perusahaan,
                                'posisi' => $biodata->riwayat_posisi->id_posisi,
                                'tingkat_jabatan' => $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan,
                                'tipe_karyawan' => $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan,
                                'detail' => $biodata->trn_template_gaji->trn_komponen_gaji()->get()->sortByDesc('tanggal_efektif')->unique('kode_komponen_gaji')->values(),
                            ];
                        }
                        if (isset($biodata->trn_pcn)) {
                            $error[] = 'There is an active employee movement';
                        }
                    }
                } else {
                    $error[] = 'NIK must be inputted';
                }

                if (isset($row['tipe_pcn'])) {
                    if ($row['tipe_pcn'] != 'DEMOTION' && $row['tipe_pcn'] != 'PROMOTION' && $row['tipe_pcn'] != 'TRANSFER' && $row['tipe_pcn'] != 'TRANSFER COMPANY' && $row['tipe_pcn'] != 'TRANSFER GROUP') {
                        $error[] = 'PCN type must be between DEMOTION/PROMOTION/TRANSFER/TRANSFER COMPANY/TRANSFER GROUP';
                    }
                } else {
                    $error[] = 'PCN type must be inputted';
                }

                if (isset($row['tanggal_efektif'])) {
                    $d = $this->normalizeDate($row['tanggal_efektif'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Effective date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_efektif'] = $d;
                    }

                    if ($d !== false && isset($biodata)) {
                        $nik_to_data[$biodata->nik]['tanggal_efektif'] = $row['tanggal_efektif'];
                        $tanggal_bergabung = Carbon::parse($biodata->tanggal_bergabung);
                        $tanggal_efektif = Carbon::parse($row['tanggal_efektif']);

                        if ($tanggal_bergabung->gte($tanggal_efektif)) {
                            $error[] = 'Effective date must be after join date';
                        }

                        $trn_pcn = TrnPCNModel::where('nik', $biodata->nik)->where('tanggal_efektif', $row['tanggal_efektif'])->whereNull('canceled_at')->first();

                        if (isset($trn_pcn)) {
                            $error[] = 'Duplicate PCN';
                        }

                        if ($this->pcn_payroll_locked($biodata->nik, $row['tanggal_efektif'])) {
                            $error[] = 'Salary has been posted, please unpost salary first';
                        }
                    }
                } else {
                    $error[] = 'Effective date must be inputted';
                }

                if (isset($row['kode_perusahaan'])) {
                    $perusahaan = PerusahaanModel::where('kode', $row['kode_perusahaan'])->first();
                    if (! isset($perusahaan)) {
                        $error[] = 'Company not found';
                    }
                } else {
                    $error[] = 'Company must be inputted';
                }

                if (isset($row['kode_lokasi_payroll'])) {
                    $lokasi_payroll = LokasiModel::where('kode', $row['kode_lokasi_payroll'])->first();
                    if (! isset($lokasi_payroll)) {
                        $error[] = 'Payroll Location not found';
                    }
                } else {
                    $error[] = 'Payroll Location must be inputted';
                }

                if (isset($row['kode_lokasi_payroll']) && isset($row['kode_perusahaan'])) {
                    $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $row['kode_perusahaan'])->where('kode_lokasi', $row['kode_lokasi_payroll'])->first();
                    if (! isset($detail_perusahaan)) {
                        $error[] = 'Company detail not found';
                    }
                } else {
                    $error[] = 'Company detail not found';
                }

                if (isset($row['kode_lokasi_fisik'])) {
                    $lokasi_fisik = LokasiModel::where('kode', $row['kode_lokasi_fisik'])->first();
                    if (! isset($lokasi_fisik)) {
                        $error[] = 'Effective location not found';
                    }
                } else {
                    $error[] = 'Effective location must be inputted';
                }

                if (isset($row['tanggal_awal_fisik'])) {
                    $d = $this->normalizeDate($row['tanggal_awal_fisik'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Effective location start date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_awal_fisik'] = $d;
                    }

                    if ($d !== false && isset($biodata)) {
                        $tanggal_bergabung = Carbon::parse($biodata->tanggal_bergabung);
                        $tanggal_awal_fisik = Carbon::parse($row['tanggal_awal_fisik']);

                        if ($tanggal_bergabung->gte($tanggal_awal_fisik)) {
                            $error[] = 'Effective location start date must be after join date';
                        }
                    }
                } else {
                    $error[] = 'Effective location start date must be inputted';
                }

                if (isset($row['kode_department'])) {
                    $department = DepartmentModel::where('kode', $row['kode_department'])->first();
                    if (! isset($department)) {
                        $error[] = 'Department not found';
                    }
                } else {
                    $error[] = 'Department must be inputted';
                }

                if (isset($row['kode_department']) && isset($row['kode_lokasi_fisik'])) {
                    $department_detail = TrnDepartmentModel::where('kode_department', $row['kode_department'])->where('kode_lokasi', $row['kode_lokasi_fisik'])->first();
                    if (! isset($department_detail)) {
                        $error[] = 'Department detail not found';
                    }
                } else {
                    $error[] = 'Department detail not found';
                }

                if (isset($row['kode_posisi'])) {
                    $posisi = PosisiModel::where('kode', $row['kode_posisi'])->first();
                    if (! isset($posisi)) {
                        $error[] = 'Position not found';
                    }
                } else {
                    $error[] = 'Position must be inputted';
                }

                if (isset($row['kode_department']) && isset($row['kode_lokasi_fisik']) && isset($row['kode_posisi']) && isset($department_detail)) {
                    $posisi_detail = TrnPosisiModel::where('id_trn_department', $department_detail->id)->where('kode_posisi', $row['kode_posisi'])->first();
                    if (! isset($posisi_detail)) {
                        $error[] = 'Position detail not found';
                    }
                } else {
                    $error[] = 'Position detail not found';
                }

                if (isset($row['kode_tingkat_jabatan'])) {
                    $tingkat_jabatan = TingkatJabatanModel::where('kode', $row['kode_tingkat_jabatan'])->first();
                    if (! isset($tingkat_jabatan)) {
                        $error[] = 'Job level is not valid';
                    }
                } else {
                    $error[] = 'Job level id must be inputted';
                }

                if (isset($row['kode_tipe_karyawan'])) {
                    $tipe_karyawan = TipeKaryawanModel::where('kode', $row['kode_tipe_karyawan'])->first();
                    if (! isset($tipe_karyawan)) {
                        $error[] = 'Staff type is not valid';
                    }
                } else {
                    $error[] = 'Staff type must be inputted';
                }

                if (isset($row['kode_tipe_karyawan']) && $row['kode_tipe_karyawan'] == 'CON') {
                    if (isset($row['kontrak_awal'])) {
                        $d = $this->normalizeDate($row['kontrak_awal'], $date_reason);
                        if ($d === false) {
                            $error[] = 'Start contract has wrong format: '.$date_reason;
                        } else {
                            $row['kontrak_awal'] = $d;
                        }
                    } else {
                        $error[] = 'Start contract must be inputted';
                    }

                    if (isset($row['kontrak_akhir'])) {
                        $d = $this->normalizeDate($row['kontrak_akhir'], $date_reason);
                        if ($d === false) {
                            $error[] = 'End contract has wrong format: '.$date_reason;
                        } else {
                            $row['kontrak_akhir'] = $d;
                        }
                    } else {
                        $error[] = 'End contract must be inputted';
                    }
                }

                if (isset($row['acting'])) {
                    if ($row['acting'] != 'yes' && $row['acting'] != 'no') {
                        $error[] = 'Acting must be between yes/no';
                    }
                }

                if (isset($row['acting']) && isset($row['acting_sampai'])) {
                    $d = $this->normalizeDate($row['acting_sampai'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Effective date has wrong format: '.$date_reason;
                    } else {
                        $row['acting_sampai'] = $d;
                    }
                }

                if (isset($biodata)) {
                    //# New physical location of the movement, the Salary Update sheet is checked against its UMR
                    $nik_to_data[$biodata->nik]['kode_lokasi_fisik'] = $row['kode_lokasi_fisik'] ?? null;

                    if ($this->pcn_employee_resigned($biodata->nik)) {
                        $error[] = 'Employee has resigned, employee movement is not allowed';
                    }

                    if (isset($detail_perusahaan) && isset($posisi_detail) && isset($tingkat_jabatan) && isset($tipe_karyawan)) {
                        if ($detail_perusahaan->id == $nik_to_data[$biodata->nik]['detail_perusahaan'] && $posisi_detail->id == $nik_to_data[$biodata->nik]['posisi'] && $tingkat_jabatan->kode ==
                            $nik_to_data[$biodata->nik]['tingkat_jabatan'] && $tipe_karyawan->kode == $nik_to_data[$biodata->nik]['tipe_karyawan'] && $row['kode_tipe_karyawan'] != 'CON') {
                            $error[] = 'There are no changes in any of the company, payroll location, department, position, job level or employee type';
                        }
                    }

                    //# Mappings approve_pcn needs (SO, BPJS, NPP, KPP, PPH), so a gap shows in the preview and not on approve
                    if (isset($detail_perusahaan) && isset($posisi_detail) && isset($tingkat_jabatan) && isset($tipe_karyawan) && $this->is_valid_date($row['tanggal_efektif'] ?? null)) {
                        $tanggal_so = $this->is_valid_date($row['tanggal_awal_fisik'] ?? null) ? $row['tanggal_awal_fisik'] : $row['tanggal_efektif'];

                        foreach ($this->pcn_mapping_check($detail_perusahaan, $posisi_detail, $tingkat_jabatan->kode, $tipe_karyawan->kode, $row['tanggal_efektif'], $tanggal_so,
                            $biodata->nik, $nik_to_data[$biodata->nik]['detail_perusahaan'], $nik_to_data[$biodata->nik]['posisi']) as $messages) {
                            $error = array_merge($error, $messages);
                        }
                    }

                    if ($row['tipe_pcn'] == 'DEMOTION') {
                        if (isset($tingkat_jabatan) && $tingkat_jabatan->kode >= $nik_to_data[$biodata->nik]['tingkat_jabatan'] && (! isset($row['acting']) || $row['acting'] == 'no')) {
                            $error[] = 'Job level must be less than current job level for demotion';
                        }

                        if (isset($row['acting']) && $row['acting'] == 'yes' && isset($tipe_karyawan) && isset($tingkat_jabatan) && isset($posisi_detail)) {
                            // if ($nik_to_data[$biodata->nik]["posisi"] == $posisi_detail->id) {
                            //     $error[] = "Acting job title must be different from before";
                            // }
                            if ($nik_to_data[$biodata->nik]['tipe_karyawan'] == $tipe_karyawan->kode) {
                                $error[] = 'Acting employment type must be different from before';
                            }
                        }
                    } elseif ($row['tipe_pcn'] == 'PROMOTION') {
                        if (isset($tingkat_jabatan) && $tingkat_jabatan->kode <= $nik_to_data[$biodata->nik]['tingkat_jabatan'] && (! isset($row['acting']) || $row['acting'] == 'no')) {
                            $error[] = 'Job level must be more than current job level for promotion';
                        }

                        if (isset($row['acting']) && $row['acting'] == 'yes' && isset($tipe_karyawan) && isset($tingkat_jabatan) && isset($posisi_detail)) {
                            if ($nik_to_data[$biodata->nik]['posisi'] == $posisi_detail->id) {
                                $error[] = 'Acting job title must be different from before';
                            }
                            if ($nik_to_data[$biodata->nik]['tipe_karyawan'] == $tipe_karyawan->kode) {
                                $error[] = 'Acting employment type must be different from before';
                            }
                        }
                    } elseif ($row['tipe_pcn'] == 'TRANSFER' || $row['tipe_pcn'] == 'TRANSFER COMPANY' || $row['tipe_pcn'] == 'TRANSFER GROUP') {
                        if (isset($tingkat_jabatan) && $tingkat_jabatan->kode != $nik_to_data[$biodata->nik]['tingkat_jabatan'] && (! isset($row['acting']) || $row['acting'] == 'no')) {
                            $error[] = 'Job level must be the same job level for transfer';
                        }

                        // if (isset($row["acting"]) && $row["acting"] == "yes") {
                        //     $error[] = "Employment type cannot be acting";
                        // }
                    }

                    if (isset($row['tanggal_efektif']) && isset($detail_perusahaan) && isset($posisi_detail) && isset($tingkat_jabatan) &&
                        ($detail_perusahaan->id != $nik_to_data[$biodata->nik]['detail_perusahaan'] || $posisi_detail->id != $nik_to_data[$biodata->nik]['posisi'] || $tingkat_jabatan->kode != $nik_to_data[$biodata->nik]['tingkat_jabatan'])) {

                        $tanggal_awal = Carbon::parse($row['tanggal_efektif']);
                        $trn_gaji_final = TrnGajiFinalModel::whereNotNull('tanggal_posting')->max('tanggal_posting');

                        $cutoff = TrnCutoffDateModel::whereMonth('date', $tanggal_awal->month)->whereYear('date', $tanggal_awal->year)->first();
                        $cutoff_date = Carbon::parse($cutoff->date);

                        // if (!isset($trn_gaji_final) && $tanggal_awal->gt($cutoff_date) || isset($trn_gaji_final) && $tanggal_awal->lte(Carbon::parse($trn_gaji_final))) {
                        //     $error[] = "Salary has been posted this month, please unpost first";
                        // }
                    }
                }

                $results['employee_movement'][] = [
                    'nik' => $row['nik'],
                    'tanggal_efektif' => $row['tanggal_efektif'],
                    'tipe_pcn' => $row['tipe_pcn'],
                    'deskripsi' => $row['deskripsi'],
                    'id_detail_perusahaan' => isset($detail_perusahaan) ? $detail_perusahaan->id : null,
                    'id_posisi' => isset($posisi_detail) ? $posisi_detail->id : null,
                    'tanggal_lokasi_fisik' => isset($row['tanggal_awal_fisik']) ? $row['tanggal_awal_fisik'] : null,
                    'kode_tingkat_jabatan' => $row['kode_tingkat_jabatan'],
                    'kode_tipe_karyawan' => $row['kode_tipe_karyawan'],
                    'kontrak_awal' => $row['kontrak_awal'],
                    'kontrak_akhir' => $row['kontrak_akhir'],
                    'acting' => $row['acting'] == 'yes' ? 1 : 0,
                    'acting_sampai' => $row['acting_sampai'],
                    'error' => $error,
                ];

            }
        }

        //### Salary Update ####
        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Salary Update');
        if (! isset($sheet)) {
            $res['message'] = 'Salary Update sheet is not available';
            $this->jsonFalse($res);
        }

        if (! isset($sheet)) {
            $res['message'] = 'Salary Update template not found';
            $this->jsonFalse($res);
        }

        $data = $sheet->toArray();
        $data = array_slice($data, 4);
        $headers = array_shift($data);

        $template = [
            'nik',
            'nomor_surat',
            'kode_template_gaji',
            'kode_komponen_gaji',
            'prorate',
            'tanggal_efektif',
            'deskripsi',
            'upah',
        ];

        if ($headers != $template) {
            $res['message'] = 'Template is not valid';
            $this->jsonFalse($res);
        } else {
            foreach ($data as $index => $row) {
                $row = array_combine((array) $headers, $row);

                $error = [];

                if (isset($row['kode_template_gaji'])) {
                    $kpp = BiodataModel::where('nik', $row['nik'])->first();
                    if (! isset($kpp)) {
                        $error[] = 'Biodata not found';
                    }
                } else {
                    $error[] = 'Biodata must be inputted';
                }

                if (isset($row['kode_template_gaji'])) {
                    $kpp = TemplateGajiModel::where('kode', $row['kode_template_gaji'])->first();
                    if (! isset($kpp)) {
                        $error[] = 'Salary template not found';
                    }
                } else {
                    $error[] = 'Salary template must be inputted';
                }

                if (isset($row['kode_komponen_gaji'])) {
                    $row['kode_komponen_gaji'] = strtoupper($row['kode_komponen_gaji']);
                    $kpp = KomponenGajiModel::where('kode', $row['kode_komponen_gaji'])->first();
                    if (! isset($kpp)) {
                        $error[] = 'Salary component not found';
                    }
                } else {
                    $error[] = 'Salary component must be inputted';
                }

                if (isset($row['kode_template_gaji']) && isset($row['kode_komponen_gaji'])) {
                    $template_detail = TemplateGajiDetailModel::where('kode_template_gaji', $row['kode_template_gaji'])->where('kode_komponen_gaji', $row['kode_komponen_gaji'])->first();

                    if (! isset($template_detail)) {
                        $error[] = 'Salary template detail not found';
                    }
                }

                if (isset($row['prorate'])) {
                    if ($row['prorate'] != 'yes' && $row['prorate'] != 'no') {
                        $error[] = 'Prorate must be between yes/no';
                    }
                } else {
                    $error[] = 'Prorate must be inputted';
                }

                if (isset($row['tanggal_efektif'])) {
                    $d = $this->normalizeDate($row['tanggal_efektif'], $date_reason);
                    if ($d === false) {
                        $error[] = 'Effective date has wrong format: '.$date_reason;
                    } else {
                        $row['tanggal_efektif'] = $d;
                    }

                } else {
                    $error[] = 'Effective date must be inputted';
                }

                if (! isset($row['upah'])) {
                    $error[] = 'Salary must be inputted';
                } else {
                    $umr_error = $this->umr_error($row['kode_komponen_gaji'] ?? null, $nik_to_data[$row['nik'] ?? '']['kode_lokasi_fisik'] ?? null, $row['tanggal_efektif'] ?? null, $row['upah']);
                    if (isset($umr_error)) {
                        $error[] = $umr_error;
                    }
                }

                $results['salary_update'][] = [
                    'nik' => $row['nik'],
                    'nomor_surat' => $row['nomor_surat'],
                    'kode_template_gaji' => $row['kode_template_gaji'],
                    'kode_komponen_gaji' => $row['kode_komponen_gaji'],
                    'prorate' => $row['prorate'] == 'yes' ? 1 : 0,
                    'tanggal_efektif' => $row['tanggal_efektif'],
                    'deskripsi' => $row['deskripsi'],
                    'upah' => $row['upah'],
                    'error' => $error,
                ];
            }
        }

        $res['data'] = $results;
        $this->jsonTrue($res);
    }

    public function pcn_open(Request $request)
    {
        $input = $request->all();

        $data = TrnPCNModel::with([
            'biodata',
            'detail_perusahaan',
            'posisi',
            'tingkat_jabatan',
            'tipe_karyawan',
            'created_biodata',
            'updated_biodata',
        ])->when(isset($input['text']), function ($query) use ($input) {
            //# grouped, same as pcn_history, so the OR does not escape the open filter below
            $query->where(function ($query) use ($input) {
                $query->where('nik', 'LIKE', '%'.$input['text'].'%')->orWhereHas('biodata', function ($q) use ($input) {
                    $q->where('nama', 'LIKE', '%'.$input['text'].'%');
                });
            });
        })->whereNull('canceled_at')->whereNull('approved_at')->orderBy('created_at', 'desc')->paginate($input['limit'] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_lengkap' => $item->biodata?->nama,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'tipe_pcn' => $item->tipe_pcn,
                    'deskripsi' => $item->deskripsi,
                    'id_detail_perusahaan' => $item->detail_perusahaan?->id,
                    'kode_perusahaan' => $item->detail_perusahaan?->kode_perusahaan,
                    'kode_lokasi_payroll' => $item->detail_perusahaan?->kode_lokasi,
                    'id_posisi' => $item->posisi?->id,
                    'id_trn_department' => $item->posisi?->id_trn_department,
                    'kode_posisi' => $item->posisi?->kode_posisi,
                    'tanggal_lokasi_fisik' => $item->tanggal_lokasi_fisik,
                    'tingkat_jabatan' => $item->tingkat_jabatan?->kode,
                    'tipe_karyawan' => $item->tipe_karyawan?->kode,
                    'acting' => (int) $item->acting,
                    'acting_sampai' => $item->acting_sampai,
                    //# Corrected current period (null = not corrected), and the values it replaced (filled on approve)
                    'periode_saat_ini_awal' => $item->periode_saat_ini_awal,
                    'periode_saat_ini_akhir' => $item->periode_saat_ini_akhir,
                    'periode_lama_awal' => $item->periode_lama_awal,
                    'periode_lama_akhir' => $item->periode_lama_akhir,
                    'approved_at' => $item->approved_at,
                    'approved_by' => $item->approved_by,
                    'canceled_at' => $item->canceled_at,
                    'canceled_by' => $item->canceled_by,
                    'canceled_reason' => $item->canceled_reason,
                    'created_at' => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    'created_by' => isset($item->created_biodata) ? ucwords(strtolower($item->created_biodata->nama)) : null,
                    'updated_at' => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                    'updated_by' => isset($item->updated_biodata) ? ucwords(strtolower($item->updated_biodata->nama)) : null,
                ];
            })
        );

        $res['data'] = $data->items();
        $res['current_page'] = $data->currentPage();
        $res['total_page'] = $data->lastPage();
        $this->jsonTrue($res);
    }

    public function pcn_history(Request $request)
    {
        $input = $request->all();

        $data = TrnPCNModel::with([
            'biodata',
            'detail_perusahaan',
            'posisi',
            'tingkat_jabatan',
            'tipe_karyawan',
            'created_biodata',
            'updated_biodata',
        ])->when(isset($input['text']), function ($query) use ($input) {
            //# grouped, otherwise the OR escapes the approved / canceled filter below and open PCNs show up in a NIK search
            $query->where(function ($query) use ($input) {
                $query->where('nik', 'LIKE', '%'.$input['text'].'%')->orWhereHas('biodata', function ($q) use ($input) {
                    $q->where('nama', 'LIKE', '%'.$input['text'].'%');
                });
            });
        })->where(function ($query) {
            $query->whereNotNull('canceled_at')->orWhereNotNull('approved_at');
        })->orderBy('created_at', 'desc')->paginate($input['limit'] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    'id' => $item->id,
                    'nik' => $item->nik,
                    'nama_lengkap' => $item->biodata?->nama,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'tipe_pcn' => $item->tipe_pcn,
                    'deskripsi' => $item->deskripsi,
                    'id_detail_perusahaan' => $item->detail_perusahaan?->id,
                    'kode_perusahaan' => $item->detail_perusahaan?->kode_perusahaan,
                    'kode_lokasi_payroll' => $item->detail_perusahaan?->kode_lokasi,
                    'id_posisi' => $item->posisi?->id,
                    'id_trn_department' => $item->posisi?->id_trn_department,
                    'kode_posisi' => $item->posisi?->kode_posisi,
                    'tanggal_lokasi_fisik' => $item->tanggal_lokasi_fisik,
                    'tingkat_jabatan' => $item->tingkat_jabatan?->kode,
                    'tipe_karyawan' => $item->tipe_karyawan?->kode,
                    'acting' => (int) $item->acting,
                    'acting_sampai' => $item->acting_sampai,
                    //# Corrected current period (null = not corrected), and the values it replaced (filled on approve)
                    'periode_saat_ini_awal' => $item->periode_saat_ini_awal,
                    'periode_saat_ini_akhir' => $item->periode_saat_ini_akhir,
                    'periode_lama_awal' => $item->periode_lama_awal,
                    'periode_lama_akhir' => $item->periode_lama_akhir,
                    'approved_at' => $item->approved_at,
                    'approved_by' => $item->approved_by,
                    'canceled_at' => $item->canceled_at,
                    'canceled_by' => $item->canceled_by,
                    'canceled_reason' => $item->canceled_reason,
                    'created_at' => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    'created_by' => isset($item->created_biodata) ? ucwords(strtolower($item->created_biodata->nama)) : null,
                    'updated_at' => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                    'updated_by' => isset($item->updated_biodata) ? ucwords(strtolower($item->updated_biodata->nama)) : null,
                ];
            })
        );

        $res['data'] = $data->items();
        $res['current_page'] = $data->currentPage();
        $res['total_page'] = $data->lastPage();
        $this->jsonTrue($res);
    }

    public function save_pcn(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        try {
            DB::connection('hr_transaksi_2026')->beginTransaction();

            foreach ($input['data']['employee_movement'] as $data) {
                //# The preview (pcn_return) can be stale: check again, a termination or salary posting may have happened since
                if ($this->pcn_employee_resigned((string) $data['nik'])) {
                    DB::connection('hr_transaksi_2026')->rollBack();
                    $res['message'] = 'Employee '.$data['nik'].' has resigned, employee movement is not allowed';
                    $this->jsonFalse($res);
                }

                if ($this->pcn_payroll_locked((string) $data['nik'], (string) $data['tanggal_efektif'])) {
                    DB::connection('hr_transaksi_2026')->rollBack();
                    $res['message'] = 'Salary of '.$data['nik'].' has been posted, please unpost salary first';
                    $this->jsonFalse($res);
                }

                //# Same mapping check as the preview, the master data may have changed since
                /** @var ?BiodataModel $biodata */
                $biodata = BiodataModel::with(['riwayat_detail_perusahaan', 'riwayat_posisi'])->where('nik', $data['nik'])->first();
                /** @var ?TrnDetailPerusahaanModel $detail_perusahaan */
                $detail_perusahaan = TrnDetailPerusahaanModel::where('id', $data['id_detail_perusahaan'])->first();
                /** @var ?TrnPosisiModel $posisi_detail */
                $posisi_detail = TrnPosisiModel::where('id', $data['id_posisi'])->first();

                if (isset($biodata->riwayat_detail_perusahaan) && isset($biodata->riwayat_posisi) && isset($detail_perusahaan) && isset($posisi_detail)) {
                    $mapping_errors = $this->pcn_mapping_check($detail_perusahaan, $posisi_detail, $data['kode_tingkat_jabatan'], $data['kode_tipe_karyawan'], $data['tanggal_efektif'],
                        $data['tanggal_lokasi_fisik'] ?? $data['tanggal_efektif'], $data['nik'], $biodata->riwayat_detail_perusahaan->id_detail_perusahaan, $biodata->riwayat_posisi->id_posisi);

                    if (count($mapping_errors) > 0) {
                        DB::connection('hr_transaksi_2026')->rollBack();
                        $res['message'] = 'PCN of '.$data['nik'].' cannot be saved: '.implode('; ', Arr::flatten($mapping_errors));
                        $this->jsonFalse($res);
                    }
                }

                $trn_pcn = new TrnPCNModel();
                $salary_update = array_filter($input['data']['salary_update'], function ($item) use ($data) {
                    return $item['nik'] == $data['nik'];
                });
                $trn_pcn->nik = $data['nik'];
                $trn_pcn->tanggal_efektif = $data['tanggal_efektif'];
                $trn_pcn->tipe_pcn = $data['tipe_pcn'];
                $trn_pcn->deskripsi = $data['deskripsi'];
                $trn_pcn->id_detail_perusahaan = $data['id_detail_perusahaan'];
                $trn_pcn->id_posisi = $data['id_posisi'];
                $trn_pcn->kode_tingkat_jabatan = $data['kode_tingkat_jabatan'];
                $trn_pcn->kode_tipe_karyawan = $data['kode_tipe_karyawan'];
                $trn_pcn->tanggal_lokasi_fisik = $data['tanggal_lokasi_fisik'];
                $trn_pcn->kontrak_awal = $data['kontrak_awal'];
                $trn_pcn->kontrak_akhir = $data['kontrak_akhir'];
                $trn_pcn->acting = $data['acting'] == 'Y' ? 1 : 0;
                $trn_pcn->acting_sampai = $data['acting_sampai'];
                $trn_pcn->regenerate_medical = in_array((string) ($data['regenerate_medical'] ?? ''), ['0', '1'], true) ? (int) $data['regenerate_medical'] : null;
                $trn_pcn->created_by = $nik;
                $trn_pcn->updated_by = $nik;
                $trn_pcn->save();

                foreach ($salary_update as $salary) {
                    $template_gaji_detail = TemplateGajiDetailModel::where('kode_template_gaji', $salary['kode_template_gaji'])->where('kode_komponen_gaji', $salary['kode_komponen_gaji'])->first();

                    if (! isset($template_gaji_detail)) {
                        DB::connection('hr_transaksi_2026')->rollBack();
                        $res['message'] = 'Template detail not found';
                        $this->jsonFalse($res);
                    }

                    $trn_pcn_detail = new TrnPCNDetailModel();
                    $trn_pcn_detail->id_trn_pcn = $trn_pcn->id;
                    $trn_pcn_detail->nomor_surat = $salary['nomor_surat'];
                    $trn_pcn_detail->kode_template_gaji = $salary['kode_template_gaji'];
                    $trn_pcn_detail->kode_komponen_gaji = $salary['kode_komponen_gaji'];
                    $trn_pcn_detail->prorate = $salary['prorate'];
                    $trn_pcn_detail->tanggal_efektif = $salary['tanggal_efektif'];
                    $trn_pcn_detail->deskripsi = $salary['deskripsi'];
                    $trn_pcn_detail->upah = $salary['upah'];
                    $trn_pcn_detail->sk_gaji = 1;
                    $trn_pcn_detail->formula = $template_gaji_detail->formula;
                    $trn_pcn_detail->created_at = Carbon::now();
                    $trn_pcn_detail->created_by = $nik;
                    $trn_pcn_detail->updated_at = Carbon::now();
                    $trn_pcn_detail->updated_by = $nik;
                    $trn_pcn_detail->save();
                }
            }

            DB::connection('hr_transaksi_2026')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::connection('hr_transaksi_2026')->rollBack();
            $res['message'] = 'Something wrong saving PCN';
            $this->jsonFalse($res);
        }

        $res['message'] = 'PCN has been saved';
        $this->jsonTrue($res);
    }

    //# Salary rows of one PCN form, used by store_pcn_form (save_pcn_form and update_pcn). Same rules as the salary section of
    //# new_employee_form_validation_stage_3: the template, component and template detail exist, the component is Individual or Editable,
    //# prorate is yes/no, the salary is a number and I01 is not below the UMR of the effective location on the effective date.
    //# upah_before = the salary in force on the effective date (current_salary_snapshot), null when the component is new for the employee.
    //# changed = the row differs from that salary (new component, other salary, prorate or salary template), same test as approve_pcn;
    //# only changed rows are saved, a row equal to the current salary is validated but not stored.
    //# Result: one item per inputted row, with the cleaned values and its error messages
    private function validate_pcn_salary(mixed $rows, string $nik, string $tanggal_efektif, string $kode_lokasi_fisik): array
    {
        $rows = is_array($rows) ? (array_is_list($rows) ? $rows : [$rows]) : [];

        $snapshot = $nik !== '' && $this->is_valid_date($tanggal_efektif)
            ? $this->current_salary_snapshot($nik, $tanggal_efektif)
            : ['template' => null, 'komponen' => collect()];
        $current_template = $snapshot['template']?->kode_template_gaji;
        $current_upah = $snapshot['komponen']->map(fn ($item) => $item->upah);
        $current_prorate = $snapshot['komponen']->map(fn ($item) => (int) $item->prorate);

        $result = [];
        foreach ($rows as $row) {
            $row = is_array($row) ? $row : [];
            $error = [];

            $text = fn (string $key): ?string => is_scalar($row[$key] ?? null) && trim((string) $row[$key]) !== '' ? trim((string) $row[$key]) : null;

            $kode_template_gaji = $text('kode_template_gaji');
            $kode_komponen_gaji = $text('kode_komponen_gaji');
            $prorate = $text('prorate');
            $upah = $text('upah');

            if (! isset($kode_template_gaji)) {
                $error[] = 'Salary template must be inputted';
            } elseif (! TemplateGajiModel::where('kode', $kode_template_gaji)->exists()) {
                $error[] = 'Salary template not found';
            }

            if (isset($kode_komponen_gaji)) {
                $kode_komponen_gaji = strtoupper($kode_komponen_gaji);

                /** @var ?KomponenGajiModel $komponen_gaji */
                $komponen_gaji = KomponenGajiModel::where('kode', $kode_komponen_gaji)->first();
                if (! isset($komponen_gaji)) {
                    $error[] = 'Salary component not found';
                } elseif (! in_array($komponen_gaji->type, KomponenGajiModel::UPDATE_SALARY_TYPES, true)) {
                    $error[] = 'Salary component type only between Individual, Editable or Tunjangan Prestasi';
                }
            } else {
                $error[] = 'Salary component must be inputted';
            }

            if (isset($kode_template_gaji) && isset($kode_komponen_gaji) && ! TemplateGajiDetailModel::where('kode_template_gaji', $kode_template_gaji)->where('kode_komponen_gaji', $kode_komponen_gaji)->exists()) {
                $error[] = 'Salary template detail not found';
            }

            //# The form can send yes/no or 1/0
            if (isset($prorate)) {
                if (! in_array(strtolower($prorate), ['yes', 'no', '1', '0'], true)) {
                    $error[] = 'Prorate must be between yes/no';
                }
            } else {
                $error[] = 'Prorate must be inputted';
            }

            if (! isset($upah)) {
                $error[] = 'Salary must be inputted';
            } elseif (! is_numeric($upah)) {
                $error[] = 'Salary must be a number';
            } else {
                $umr_error = $this->umr_error($kode_komponen_gaji, $kode_lokasi_fisik, $tanggal_efektif, $upah);
                if (isset($umr_error)) {
                    $error[] = $umr_error;
                }
            }

            $prorate_int = in_array(strtolower((string) $prorate), ['yes', '1'], true) ? 1 : 0;
            $upah_before = isset($kode_komponen_gaji) ? ($current_upah[$kode_komponen_gaji] ?? null) : null;
            $changed = ! isset($upah_before)
                || ! is_numeric($upah)
                || (float) $upah != (float) $upah_before
                || $prorate_int !== ($current_prorate[$kode_komponen_gaji] ?? null)
                || $kode_template_gaji != $current_template;

            $result[] = [
                'nomor_surat' => $text('nomor_surat'),
                'kode_template_gaji' => $kode_template_gaji,
                'kode_komponen_gaji' => $kode_komponen_gaji,
                'prorate' => $prorate_int,
                'deskripsi' => $text('deskripsi'),
                'upah_before' => $upah_before,
                'changed' => $changed,
                'upah_after' => $upah,
                'upah' => $upah,
                'error' => $error,
            ];
        }

        return $result;
    }

    public function save_pcn_form(Request $request): void
    {
        $this->store_pcn_form($request, null);
    }

    //# Edit of an open PCN: same fields and rules as save_pcn_form, applied to the PCN of `id`
    public function update_pcn(Request $request): void
    {
        $pcn = $this->find_open_pcn($request->input('id'));

        //# The month the PCN was saved for can be posted by now, even though the new date is free
        if ($this->pcn_payroll_locked((string) $pcn->nik, (string) $pcn->tanggal_efektif)) {
            $res['message'] = 'Salary has been posted, please unpost salary first';
            $this->jsonFalse($res);
        }

        //# A form that cannot read the acting keys would save acting = 0 and lose the acting period
        if ($pcn->acting == 1 && ! $request->has('acting')) {
            $res['message'] = 'PCN validation failed';
            $res['errors'] = ['acting' => 'Acting must be sent for an acting PCN'];
            $this->jsonFalse($res);
        }

        $this->store_pcn_form($request, $pcn);
    }

    //# Open PCN only (not approved, not canceled), or the "not found" / "already processed" answer
    private function find_open_pcn(mixed $id): TrnPCNModel
    {
        /** @var ?TrnPCNModel $pcn */
        $pcn = is_numeric($id) ? TrnPCNModel::where('id', $id)->first() : null;

        if (! isset($pcn)) {
            $res['message'] = 'PCN not found';
            $this->jsonFalse($res);
        }

        if (isset($pcn->canceled_at)) {
            $res['message'] = 'PCN has been canceled';
            $this->jsonFalse($res);
        }

        if (isset($pcn->approved_at)) {
            $res['message'] = 'PCN has been approved';
            $this->jsonFalse($res);
        }

        return $pcn;
    }

    //# Hard delete of an open PCN with its salary sheet. A canceled PCN stays as history, an approved one is unposted first
    public function delete_pcn(Request $request): void
    {
        $pcn = $this->find_open_pcn($request->input('id'));

        if ($this->pcn_payroll_locked((string) $pcn->nik, (string) $pcn->tanggal_efektif)) {
            $res['message'] = 'Salary has been posted, please unpost salary first';
            $this->jsonFalse($res);
        }

        try {
            DB::connection('hr_transaksi_2026')->beginTransaction();
            TrnPCNDetailModel::where('id_trn_pcn', $pcn->id)->delete();
            $pcn->delete();
            DB::connection('hr_transaksi_2026')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::connection('hr_transaksi_2026')->rollBack();
            $res['message'] = 'Something wrong deleting PCN';
            $this->jsonFalse($res);
        }

        $res['message'] = 'PCN has been successfully deleted';
        $this->jsonTrue($res);
    }

    //# Shared by save_pcn_form (new PCN) and update_pcn ($existing = the open PCN being edited)
    private function store_pcn_form(Request $request, ?TrnPCNModel $existing): void
    {
        $input = $request->all();

        $nik_input = trim((string) ($input['nik'] ?? ''));
        $tanggal_efektif = trim((string) ($input['tanggal_efektif'] ?? ''));
        $tipe_pcn = trim((string) ($input['tipe_pcn'] ?? ''));
        $deskripsi = $input['deskripsi'] ?? null;
        $kode_perusahaan = trim((string) ($input['kode_perusahaan'] ?? ''));
        $kode_lokasi_payroll = trim((string) ($input['kode_lokasi_payroll'] ?? ''));
        $kode_department = trim((string) ($input['kode_department'] ?? ''));
        $kode_posisi = trim((string) ($input['kode_posisi'] ?? ''));
        $kode_lokasi_fisik = trim((string) ($input['kode_lokasi_fisik'] ?? ''));
        $tanggal_awal_fisik = trim((string) ($input['tanggal_awal_fisik'] ?? ''));
        $kode_tingkat_jabatan = trim((string) ($input['kode_tingkat_jabatan'] ?? ''));
        $kode_tipe_karyawan = trim((string) ($input['kode_tipe_karyawan'] ?? ''));
        $kontrak_awal = trim((string) ($input['kontrak_awal'] ?? ''));
        $kontrak_akhir = trim((string) ($input['kontrak_akhir'] ?? ''));
        $acting_input = strtolower(trim((string) ($input['acting'] ?? '')));
        $acting_sampai = trim((string) ($input['acting_sampai'] ?? ''));
        //# kosong = ikut setting regenerate_pcn template medical yang baru, 0 / 1 = pilihan HR
        $regenerate_medical = trim((string) ($input['regenerate_medical'] ?? ''));
        //# Corrected current period, only the changed ones are sent
        $periode_saat_ini_awal = trim((string) ($input['periode_saat_ini_awal'] ?? ''));
        $periode_saat_ini_akhir = trim((string) ($input['periode_saat_ini_akhir'] ?? ''));

        $errors = [];
        $add = function ($key, $message) use (&$errors) {
            if (! isset($errors[$key])) {
                $errors[$key] = $message;
            }
        };

        $valid_date = function ($value) {
            $d = DateTime::createFromFormat('Y-m-d', $value);

            return $d !== false && $d->format('Y-m-d') === $value;
        };

        //# Raw date column to Y-m-d, null for empty or 0000-00-00 (strict is off)
        $raw_date = function ($value) {
            return $value && $value != '0000-00-00' ? substr((string) $value, 0, 10) : null;
        };

        //### Employee ####
        $biodata = null;
        $current = null;
        if ($nik_input === '') {
            $add('nik', 'NIK is required!');
        } else {
            $biodata = BiodataModel::with([
                'riwayat_detail_perusahaan',
                'riwayat_posisi',
                'riwayat_tingkat_jabatan',
                'riwayat_tipe_karyawan',
                'trn_terminasi',
            ])->where('nik', $nik_input)->first();

            if (! isset($biodata)) {
                $add('nik', 'Biodata not found');
            } else {
                if (isset($biodata->riwayat_detail_perusahaan) && isset($biodata->riwayat_posisi) && isset($biodata->riwayat_tingkat_jabatan) && isset($biodata->riwayat_tipe_karyawan)) {
                    $current = [
                        'detail_perusahaan' => $biodata->riwayat_detail_perusahaan->id_detail_perusahaan,
                        'posisi' => $biodata->riwayat_posisi->id_posisi,
                        'tingkat_jabatan' => $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan,
                        'tipe_karyawan' => $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan,
                        'tanggal_awal' => $raw_date($biodata->riwayat_tipe_karyawan->getRawOriginal('tanggal_awal')),
                        'tanggal_akhir_kontrak' => $raw_date($biodata->riwayat_tipe_karyawan->getRawOriginal('tanggal_akhir_kontrak')),
                    ];
                } else {
                    $add('nik', 'Current company, position, job level or staff type history is not available');
                }

                if (TrnPCNModel::where('nik', $biodata->nik)->whereNull('approved_at')->whereNull('canceled_at')->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))->exists()) {
                    $add('nik', 'There is an active employee movement');
                }

                if ($this->pcn_employee_resigned($biodata->nik)) {
                    $add('nik', 'Employee has resigned, employee movement is not allowed');
                }
            }
        }

        //### Effective date ####
        if ($tanggal_efektif === '') {
            $add('tanggal_efektif', 'Effective date is required!');
        } elseif (! $valid_date($tanggal_efektif)) {
            $add('tanggal_efektif', 'Effective date has wrong format, use YYYY-MM-DD');
        } elseif (isset($biodata)) {
            if (Carbon::parse($biodata->tanggal_bergabung)->gte(Carbon::parse($tanggal_efektif))) {
                $add('tanggal_efektif', 'Effective date must be after join date');
            }

            if (TrnPCNModel::where('nik', $biodata->nik)->where('tanggal_efektif', $tanggal_efektif)->whereNull('canceled_at')->when($existing, fn ($query) => $query->where('id', '!=', $existing->id))->exists()) {
                $add('tanggal_efektif', 'Duplicate PCN');
            }

            if ($this->pcn_payroll_locked($biodata->nik, $tanggal_efektif)) {
                $add('tanggal_efektif', 'Salary has been posted, please unpost salary first');
            }
        }

        //### PCN type ####
        if ($tipe_pcn === '') {
            $add('tipe_pcn', 'PCN type is required!');
        } elseif (! in_array($tipe_pcn, ['DEMOTION', 'PROMOTION', 'TRANSFER', 'TRANSFER COMPANY', 'TRANSFER GROUP'])) {
            $add('tipe_pcn', 'PCN type must be between DEMOTION/PROMOTION/TRANSFER/TRANSFER COMPANY/TRANSFER GROUP');
        }

        //### Company and payroll location ####
        $perusahaan_ok = false;
        if ($kode_perusahaan === '') {
            $add('kode_perusahaan', 'Company is required!');
        } elseif (! PerusahaanModel::where('kode', $kode_perusahaan)->exists()) {
            $add('kode_perusahaan', 'Company not found');
        } else {
            $perusahaan_ok = true;
        }

        $lokasi_payroll_ok = false;
        if ($kode_lokasi_payroll === '') {
            $add('kode_lokasi_payroll', 'Payroll location is required!');
        } elseif (! LokasiModel::where('kode', $kode_lokasi_payroll)->exists()) {
            $add('kode_lokasi_payroll', 'Payroll location not found');
        } else {
            $lokasi_payroll_ok = true;
        }

        $detail_perusahaan = null;
        if ($perusahaan_ok && $lokasi_payroll_ok) {
            $detail_perusahaan = TrnDetailPerusahaanModel::where('kode_perusahaan', $kode_perusahaan)->where('kode_lokasi', $kode_lokasi_payroll)->first();
            if (! isset($detail_perusahaan)) {
                $add('kode_lokasi_payroll', 'Company detail not found');
            }
        }

        //### Department, effective location and position ####
        $department_ok = false;
        if ($kode_department === '') {
            $add('kode_department', 'Department is required!');
        } elseif (! DepartmentModel::where('kode', $kode_department)->exists()) {
            $add('kode_department', 'Department not found');
        } else {
            $department_ok = true;
        }

        $lokasi_fisik_ok = false;
        if ($kode_lokasi_fisik === '') {
            $add('kode_lokasi_fisik', 'Effective location is required!');
        } elseif (! LokasiModel::where('kode', $kode_lokasi_fisik)->exists()) {
            $add('kode_lokasi_fisik', 'Effective location not found');
        } else {
            $lokasi_fisik_ok = true;
        }

        $department_detail = null;
        if ($department_ok && $lokasi_fisik_ok) {
            $department_detail = TrnDepartmentModel::where('kode_department', $kode_department)->where('kode_lokasi', $kode_lokasi_fisik)->first();
            if (! isset($department_detail)) {
                $add('kode_lokasi_fisik', 'Department detail not found');
            }
        }

        $posisi_ok = false;
        if ($kode_posisi === '') {
            $add('kode_posisi', 'Position is required!');
        } elseif (! PosisiModel::where('kode', $kode_posisi)->exists()) {
            $add('kode_posisi', 'Position not found');
        } else {
            $posisi_ok = true;
        }

        $posisi_detail = null;
        if ($posisi_ok && isset($department_detail)) {
            $posisi_detail = TrnPosisiModel::where('id_trn_department', $department_detail->id)->where('kode_posisi', $kode_posisi)->first();
            if (! isset($posisi_detail)) {
                $add('kode_posisi', 'Position detail not found');
            }
        }

        //### Effective location start date ####
        if ($tanggal_awal_fisik === '') {
            $add('tanggal_awal_fisik', 'Effective location start date is required!');
        } elseif (! $valid_date($tanggal_awal_fisik)) {
            $add('tanggal_awal_fisik', 'Effective location start date has wrong format, use YYYY-MM-DD');
        } elseif (isset($biodata) && Carbon::parse($biodata->tanggal_bergabung)->gte(Carbon::parse($tanggal_awal_fisik))) {
            $add('tanggal_awal_fisik', 'Effective location start date must be after join date');
        }

        //### Job level and staff type ####
        $tingkat_jabatan = null;
        if ($kode_tingkat_jabatan === '') {
            $add('kode_tingkat_jabatan', 'Job level is required!');
        } else {
            $tingkat_jabatan = TingkatJabatanModel::where('kode', $kode_tingkat_jabatan)->first();
            if (! isset($tingkat_jabatan)) {
                $add('kode_tingkat_jabatan', 'Job level is not valid');
            }
        }

        $tipe_karyawan = null;
        if ($kode_tipe_karyawan === '') {
            $add('kode_tipe_karyawan', 'Staff type is required!');
        } else {
            $tipe_karyawan = TipeKaryawanModel::where('kode', $kode_tipe_karyawan)->first();
            if (! isset($tipe_karyawan)) {
                $add('kode_tipe_karyawan', 'Staff type is not valid');
            }
        }

        //### Period (every staff type with a period, bulan > 0) ####
        $has_period = isset($tipe_karyawan) && $tipe_karyawan->bulan > 0;
        $kontrak_awal_ok = false;
        if ($has_period) {
            if ($kontrak_awal === '') {
                $add('kontrak_awal', 'Start contract is required!');
            } elseif (! $valid_date($kontrak_awal)) {
                $add('kontrak_awal', 'Start contract has wrong format, use YYYY-MM-DD');
            } else {
                $kontrak_awal_ok = true;
            }

            $kontrak_akhir_ok = false;
            if ($kontrak_akhir === '') {
                $add('kontrak_akhir', 'End contract is required!');
            } elseif (! $valid_date($kontrak_akhir)) {
                $add('kontrak_akhir', 'End contract has wrong format, use YYYY-MM-DD');
            } else {
                $kontrak_akhir_ok = true;
            }

            if ($kontrak_awal_ok && $kontrak_akhir_ok && Carbon::parse($kontrak_akhir)->lt(Carbon::parse($kontrak_awal))) {
                $add('kontrak_akhir', 'End contract must not be before start contract');
            }
        }

        //### Corrected current period (the row being corrected is the current staff type, so its type decides) ####
        //# $awal_sekarang / $akhir_sekarang = the current period after the correction, used by the rules below
        $koreksi_awal = null;
        $koreksi_akhir = null;
        $awal_sekarang = $current['tanggal_awal'] ?? null;
        $akhir_sekarang = $current['tanggal_akhir_kontrak'] ?? null;
        if (isset($current) && ($periode_saat_ini_awal !== '' || $periode_saat_ini_akhir !== '')) {
            $tipe_sekarang = TipeKaryawanModel::where('kode', $current['tipe_karyawan'])->first();
            $awal_ok = $periode_saat_ini_awal !== '';
            $akhir_ok = $periode_saat_ini_akhir !== '';

            if (! isset($tipe_sekarang) || $tipe_sekarang->bulan <= 0) {
                $add($awal_ok ? 'periode_saat_ini_awal' : 'periode_saat_ini_akhir', 'Current period can only be corrected for a staff type with a period');
            } else {
                if ($awal_ok && ! $valid_date($periode_saat_ini_awal)) {
                    $add('periode_saat_ini_awal', 'Current start has wrong format, use YYYY-MM-DD');
                    $awal_ok = false;
                }
                if ($akhir_ok && ! $valid_date($periode_saat_ini_akhir)) {
                    $add('periode_saat_ini_akhir', 'Current end has wrong format, use YYYY-MM-DD');
                    $akhir_ok = false;
                }

                //# A value equal to the stored one is not a correction
                $koreksi_awal = $awal_ok && $periode_saat_ini_awal !== $current['tanggal_awal'] ? $periode_saat_ini_awal : null;
                $koreksi_akhir = $akhir_ok && $periode_saat_ini_akhir !== $current['tanggal_akhir_kontrak'] ? $periode_saat_ini_akhir : null;
                $awal_sekarang = $koreksi_awal ?? $awal_sekarang;
                $akhir_sekarang = $koreksi_akhir ?? $akhir_sekarang;

                if (($koreksi_awal !== null || $koreksi_akhir !== null) && isset($awal_sekarang) && isset($akhir_sekarang) && Carbon::parse($akhir_sekarang)->lt(Carbon::parse($awal_sekarang))) {
                    $add($koreksi_akhir !== null ? 'periode_saat_ini_akhir' : 'periode_saat_ini_awal', 'Current end must not be before current start');
                }

                //# Payroll already used the row: check the old and the new value of every changed date
                $tanggal_diubah = array_merge(
                    $koreksi_awal !== null ? [$current['tanggal_awal'], $koreksi_awal] : [],
                    $koreksi_akhir !== null ? [$current['tanggal_akhir_kontrak'], $koreksi_akhir] : []
                );
                if (! isset($errors['periode_saat_ini_awal']) && ! isset($errors['periode_saat_ini_akhir']) && $this->periode_gaji_sudah_posting($biodata->nik, $tanggal_diubah)) {
                    $add($koreksi_akhir !== null ? 'periode_saat_ini_akhir' : 'periode_saat_ini_awal', 'Salary has been posted, please unpost salary first');
                }
            }
        }

        //### Acting (stored as tinyint, accept yes/no, y/n, 1/0 and true/false) ####
        $acting = null;
        if (in_array($acting_input, ['yes', 'y', '1', 'true'])) {
            $acting = 1;
        } elseif (in_array($acting_input, ['no', 'n', '0', 'false', ''])) {
            $acting = 0;
        } else {
            $add('acting', 'Acting must be between yes/no');
        }

        if ($acting === 1) {
            if ($acting_sampai === '') {
                $add('acting_sampai', 'Acting until date is required!');
            } elseif (! $valid_date($acting_sampai)) {
                $add('acting_sampai', 'Acting until date has wrong format, use YYYY-MM-DD');
            } elseif ($valid_date($tanggal_efektif) && Carbon::parse($acting_sampai)->lte(Carbon::parse($tanggal_efektif))) {
                $add('acting_sampai', 'Acting until date must be after effective date');
            }
        }

        //### Movement rules (need the current employee state and every lookup above) ####
        if (isset($current) && isset($detail_perusahaan) && isset($posisi_detail) && isset($tingkat_jabatan) && isset($tipe_karyawan) && isset($acting)) {
            //# A renewal (same data, new period) is a change: either contract date differs from the current one
            //# Compared with the current period after the correction, the corrected dates are what the row will hold
            $periode_berbeda = $has_period && ($kontrak_awal !== $awal_sekarang || $kontrak_akhir !== $akhir_sekarang);

            if ($detail_perusahaan->id == $current['detail_perusahaan'] && $posisi_detail->id == $current['posisi'] && $tingkat_jabatan->kode == $current['tingkat_jabatan'] && $tipe_karyawan->kode == $current['tipe_karyawan'] && ! $periode_berbeda) {
                $add('movement', 'There are no changes in any of the company, payroll location, department, position, job level or employee type');
            }

            //# Renewal: same staff type, the new period must not start before the current one ends
            //# Uses the corrected current end when one was sent
            if ($has_period && $kontrak_awal_ok && $tipe_karyawan->kode == $current['tipe_karyawan'] && isset($akhir_sekarang) && Carbon::parse($kontrak_awal)->lt(Carbon::parse($akhir_sekarang))) {
                $add('kontrak_awal', 'Start contract must not be before the current contract end');
            }

            if ($tipe_pcn === 'DEMOTION') {
                if ($acting === 0 && $tingkat_jabatan->kode >= $current['tingkat_jabatan']) {
                    $add('kode_tingkat_jabatan', 'Job level must be less than current job level for demotion');
                }

                if ($acting === 1 && $tipe_karyawan->kode == $current['tipe_karyawan']) {
                    $add('kode_tipe_karyawan', 'Acting employment type must be different from before');
                }
            } elseif ($tipe_pcn === 'PROMOTION') {
                if ($acting === 0 && $tingkat_jabatan->kode <= $current['tingkat_jabatan']) {
                    $add('kode_tingkat_jabatan', 'Job level must be more than current job level for promotion');
                }

                if ($acting === 1 && $posisi_detail->id == $current['posisi']) {
                    $add('kode_posisi', 'Acting job title must be different from before');
                }

                if ($acting === 1 && $tipe_karyawan->kode == $current['tipe_karyawan']) {
                    $add('kode_tipe_karyawan', 'Acting employment type must be different from before');
                }
            } elseif (in_array($tipe_pcn, ['TRANSFER', 'TRANSFER COMPANY', 'TRANSFER GROUP'])) {
                if ($acting === 0 && $tingkat_jabatan->kode != $current['tingkat_jabatan']) {
                    $add('kode_tingkat_jabatan', 'Job level must be the same job level for transfer');
                }
            }
        }

        //### Mappings approve_pcn needs (SO, BPJS, NPP, KPP, PPH), so a gap shows now and not on approve ####
        if (isset($current) && isset($detail_perusahaan) && isset($posisi_detail) && isset($tingkat_jabatan) && isset($tipe_karyawan) && $valid_date($tanggal_efektif)) {
            $mapping_errors = $this->pcn_mapping_check($detail_perusahaan, $posisi_detail, $tingkat_jabatan->kode, $tipe_karyawan->kode, $tanggal_efektif,
                $valid_date($tanggal_awal_fisik) ? $tanggal_awal_fisik : $tanggal_efektif, $biodata->nik, $current['detail_perusahaan'], $current['posisi']);

            foreach ($mapping_errors as $field => $messages) {
                $add($field, implode('; ', $messages));
            }
        }

        if ($regenerate_medical !== '' && ! in_array($regenerate_medical, ['0', '1'], true)) {
            $add('regenerate_medical', 'Regenerate medical must be 1/0');
        }

        //### Salary (required, same rows and rules as the salary section of new_employee_form) ####
        //# Errors of the rows are keyed by row index under 'salary'. A failed save also returns the rows (upah_before / upah_after / error) in 'salary'
        $salary_rows = $this->validate_pcn_salary($input['salary'] ?? null, $nik_input, $tanggal_efektif, $kode_lokasi_fisik);
        if (count($salary_rows) === 0) {
            $add('salary', 'Salary must be inputted');
        }
        foreach ($salary_rows as $index => $salary_row) {
            if (count($salary_row['error']) > 0) {
                $errors['salary'][$index] = $salary_row['error'];
            }
        }

        if (count($errors) > 0) {
            $res['message'] = 'PCN validation failed';
            $res['errors'] = $errors;
            $res['salary'] = $salary_rows;

            $this->jsonFalse($res);
        }

        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_pcn = $existing ?? new TrnPCNModel();
        $trn_pcn->regenerate_medical = $regenerate_medical === '' ? null : (int) $regenerate_medical;
        $trn_pcn->nik = $biodata->nik;
        $trn_pcn->tanggal_efektif = $tanggal_efektif;
        $trn_pcn->tipe_pcn = $tipe_pcn;
        $trn_pcn->deskripsi = $deskripsi;
        $trn_pcn->id_detail_perusahaan = $detail_perusahaan->id;
        $trn_pcn->id_posisi = $posisi_detail->id;
        $trn_pcn->kode_tingkat_jabatan = $tingkat_jabatan->kode;
        $trn_pcn->kode_tipe_karyawan = $tipe_karyawan->kode;
        $trn_pcn->tanggal_lokasi_fisik = $tanggal_awal_fisik;
        $trn_pcn->kontrak_awal = $has_period ? $kontrak_awal : null;
        $trn_pcn->kontrak_akhir = $has_period ? $kontrak_akhir : null;
        // Only set when HR sent a correction, so a normal PCN does not need the periode_saat_ini_* columns
        // On an edit a correction that is no longer sent is cleared
        if ($koreksi_awal !== null || ($existing && $existing->getRawOriginal('periode_saat_ini_awal') !== null)) {
            $trn_pcn->periode_saat_ini_awal = $koreksi_awal;
        }
        if ($koreksi_akhir !== null || ($existing && $existing->getRawOriginal('periode_saat_ini_akhir') !== null)) {
            $trn_pcn->periode_saat_ini_akhir = $koreksi_akhir;
        }
        $trn_pcn->acting = $acting;
        $trn_pcn->acting_sampai = $acting === 1 ? $acting_sampai : null;
        if (! isset($existing)) {
            $trn_pcn->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $trn_pcn->created_by = $nik;
        }
        $trn_pcn->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $trn_pcn->updated_by = $nik;

        try {
            DB::connection('hr_transaksi_2026')->beginTransaction();

            $trn_pcn->save();

            //# An edit replaces the salary rows of the open PCN with the inputted ones
            if (isset($existing)) {
                TrnPCNDetailModel::where('id_trn_pcn', $trn_pcn->id)->delete();
            }

            //# nomor_surat stays empty when not inputted, approve_pcn fills it (YYYY/MM/PCN/INISIAL/XXXXXX), same as the Excel upload
            foreach ($salary_rows as $salary_row) {
                //# A row equal to the current salary is not stored, only the components that differ
                if (! $salary_row['changed']) {
                    continue;
                }

                /** @var TemplateGajiDetailModel $template_gaji_detail */
                $template_gaji_detail = TemplateGajiDetailModel::where('kode_template_gaji', $salary_row['kode_template_gaji'])->where('kode_komponen_gaji', $salary_row['kode_komponen_gaji'])->first();

                $trn_pcn_detail = new TrnPCNDetailModel();
                $trn_pcn_detail->id_trn_pcn = $trn_pcn->id;
                $trn_pcn_detail->nomor_surat = $salary_row['nomor_surat'];
                $trn_pcn_detail->kode_template_gaji = $salary_row['kode_template_gaji'];
                $trn_pcn_detail->kode_komponen_gaji = $salary_row['kode_komponen_gaji'];
                $trn_pcn_detail->prorate = $salary_row['prorate'];
                $trn_pcn_detail->tanggal_efektif = $tanggal_efektif;
                $trn_pcn_detail->deskripsi = $salary_row['deskripsi'];
                $trn_pcn_detail->upah = $salary_row['upah'];
                $trn_pcn_detail->sk_gaji = 1;
                $trn_pcn_detail->formula = $template_gaji_detail->formula;
                $trn_pcn_detail->created_at = Carbon::now();
                $trn_pcn_detail->created_by = $nik;
                $trn_pcn_detail->updated_at = Carbon::now();
                $trn_pcn_detail->updated_by = $nik;
                $trn_pcn_detail->save();
            }

            DB::connection('hr_transaksi_2026')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::connection('hr_transaksi_2026')->rollBack();
            $res['message'] = 'Something wrong saving PCN';
            $this->jsonFalse($res);
        }

        $res['message'] = isset($existing) ? 'PCN updated successfully' : 'PCN created successfully';

        $this->jsonTrue($res);
    }

    //# Approved, not canceled termination: the employee has resigned and can no longer be moved, whatever the effective date
    //# (BiodataModel::trn_terminasi is the latest termination of any status, so it is not used here)
    private function pcn_employee_resigned(string $nik): bool
    {
        return TrnTerminasiModel::where('nik', $nik)->whereNotNull('approved_at')->whereNull('canceled_at')->exists();
    }

    //# Salary posted in the month of the effective date or a later month: payroll already used the job data of that month
    private function pcn_payroll_locked(string $nik, string $tanggal_efektif): bool
    {
        return TrnGajiFinalModel::sudahDiposting($nik, $tanggal_efektif);
    }

    //# Salary posted in or after the month of the earliest date means the staff type row was already used by payroll
    //# Same guard as unposting_pcn, shared by save_pcn_form and approve_pcn when the current period is corrected
    private function periode_gaji_sudah_posting(string $nik, array $dates): bool
    {
        $dates = array_values(array_filter($dates));
        if (count($dates) === 0) {
            return false;
        }

        $periode_awal = Carbon::parse(min($dates))->firstOfMonth()->format('Y-m-d');

        return TrnGajiFinalModel::where('nik', $nik)->whereNotNull('tanggal_posting')->where('tanggal_periode', '>=', $periode_awal)->exists();
    }

    public function cancel_pcn(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id'] ?? '') ? $input['id'] : [$input['id'] ?? ''];

        foreach ($ids as $id) {
            $pcn = TrnPCNModel::where('id', $id)->first();
            if (! isset($pcn)) {
                $res['message'] = 'PCN not found';
                $this->jsonFalse($res);
            }

            if (isset($pcn->canceled_at)) {
                $res['message'] = 'PCN has been canceled';
                $this->jsonFalse($res);
            }

            if (isset($pcn->approved_at)) {
                $res['message'] = 'PCN has been approved';
                $this->jsonFalse($res);
            }
        }

        TrnPCNModel::whereIn('id', $ids)->update([
            'canceled_at' => Carbon::now(),
            'canceled_by' => $nik,
            'canceled_reason' => $input['canceled_reason'] ?? '',
            'updated_at' => Carbon::now(),
            'updated_by' => $nik,
        ]);

        $res['message'] = 'PCN has been successfully canceled';
        $this->jsonTrue($res);
    }

    //# PCN history: only when the value changes, close the row still active on the new start date and add a new row
    //# Contract end is never written to tanggal_akhir, it is kept in tanggal_akhir_kontrak of tipe karyawan
    private function update_riwayat_pcn($model, $riwayat, $column, $value, $tanggal_awal, $trn_pcn, $nik, $changed = null, $attributes = [])
    {
        if (! ($changed ?? $value != $riwayat->$column)) {
            return;
        }

        $tanggal_awal = Carbon::parse($tanggal_awal);
        if (! isset($riwayat->tanggal_akhir) || Carbon::parse($riwayat->tanggal_akhir)->gte($tanggal_awal)) {
            $model::where('id', $riwayat->id)->update([
                'tanggal_akhir' => $tanggal_awal->copy()->addDays(-1)->format('Y-m-d'),
                'updated_at' => Carbon::now(),
                'updated_by' => $nik,
            ]);
        }

        $new_riwayat = new $model();
        $new_riwayat->nik = $riwayat->nik;
        $new_riwayat->$column = $value;
        $new_riwayat->tanggal_awal = $tanggal_awal->format('Y-m-d');
        $new_riwayat->tanggal_akhir = $trn_pcn->acting == 1 ? $trn_pcn->acting_sampai : '2999-12-31';
        foreach ($attributes as $key => $attribute) {
            $new_riwayat->$key = $attribute;
        }
        $new_riwayat->created_by = $nik;
        $new_riwayat->updated_by = $nik;
        $new_riwayat->save();
    }

    public function approve_pcn(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input['id']) ? $input['id'] : [$input['id']];

        foreach ($ids as $id) {
            $trn_pcn = TrnPCNModel::with([
                'pcn_detail',
                'detail_perusahaan',
                'posisi.trn_department',
                'tipe_karyawan',
            ])->where('id', $id)->first();

            if (! isset($trn_pcn)) {
                $res['message'] = 'PCN is not found';
                $this->jsonFalse($res);
            }

            if (isset($trn_pcn->approved_at)) {
                continue;
            }

            $biodata = BiodataModel::with([
                'riwayat_detail_perusahaan',
                'riwayat_posisi',
                'riwayat_tingkat_jabatan',
                'riwayat_tipe_karyawan',
                //# Template terbaru, supaya PCN kedua di bulan yang sama mulai dari hasil PCN pertama
                'trn_template_gaji' => function ($query) {
                    $query->orderBy('tanggal_efektif', 'desc')->orderBy('id', 'desc');
                },
                'trn_bpjs_kes',
                'trn_bpjs_tk',
                'trn_npp_bpjs_kes',
                'trn_npp_bpjs_tk',
                'trn_kpp_last',
                'trn_template_pph_last',
                'trn_template_gaji_last' => function ($query) {
                    $query->with('trn_komponen_gaji')->orderBy('tanggal_efektif', 'desc')->orderBy('id', 'desc');
                },
            ])->where('nik', $trn_pcn->nik)->first();

            $komponen_gaji_total = $biodata->trn_template_gaji_last->trn_komponen_gaji
                ->sortByDesc('tanggal_efektif')
                ->groupBy('tanggal_efektif')->values();

            $komponen_gaji = $komponen_gaji_total->first();

            if (! isset($biodata)) {
                $res['message'] = 'Biodata not found';
                $this->jsonFalse($res);
            }

            if ($this->pcn_employee_resigned($trn_pcn->nik)) {
                $res['message'] = 'Employee has resigned, employee movement is not allowed';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_detail_perusahaan)) {
                $riwayat_detail_perusahaan = TrnRiwayatDetailPerusahaanModel::where('id', $biodata->riwayat_detail_perusahaan->id)->first();
                if (! isset($riwayat_detail_perusahaan)) {
                    $res['message'] = 'Detail company history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Detail company history is not available';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_posisi)) {
                $riwayat_posisi = TrnRiwayatPosisiModel::where('id', $biodata->riwayat_posisi->id)->first();
                if (! isset($riwayat_posisi)) {
                    $res['message'] = 'Position history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Position history is not available';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_tingkat_jabatan)) {
                $riwayat_tingkat_jabatan = TrnRiwayatTingkatJabatanModel::where('id', $biodata->riwayat_tingkat_jabatan->id)->first();
                if (! isset($riwayat_tingkat_jabatan)) {
                    $res['message'] = 'Job level history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Job level history is not available';
                $this->jsonFalse($res);
            }

            if (isset($biodata->riwayat_tipe_karyawan)) {
                $riwayat_tipe_karyawan = TrnRiwayatTipeKaryawanModel::where('id', $biodata->riwayat_tipe_karyawan->id)->first();
                if (! isset($riwayat_tipe_karyawan)) {
                    $res['message'] = 'Staff type history is not found';
                    $this->jsonFalse($res);
                }
            } else {
                $res['message'] = 'Staff type history is not available';
                $this->jsonFalse($res);
            }

            //# Corrected current period: salary may have been posted since the PCN was saved, check again against the row as it is now
            $periode_saat_ini_awal = $trn_pcn->getRawOriginal('periode_saat_ini_awal');
            $periode_saat_ini_akhir = $trn_pcn->getRawOriginal('periode_saat_ini_akhir');
            if (isset($periode_saat_ini_awal) || isset($periode_saat_ini_akhir)) {
                $raw_date = function ($value) {
                    return $value && $value != '0000-00-00' ? substr((string) $value, 0, 10) : null;
                };
                $tanggal_diubah = array_merge(
                    isset($periode_saat_ini_awal) ? [$raw_date($riwayat_tipe_karyawan->getRawOriginal('tanggal_awal')), $periode_saat_ini_awal] : [],
                    isset($periode_saat_ini_akhir) ? [$raw_date($riwayat_tipe_karyawan->getRawOriginal('tanggal_akhir_kontrak')), $periode_saat_ini_akhir] : []
                );

                if ($this->periode_gaji_sudah_posting($trn_pcn->nik, $tanggal_diubah)) {
                    $res['message'] = 'Salary has been posted, please unpost salary first';
                    $this->jsonFalse($res);
                }
            }

            //# Pindah posisi -> pindah struktur organisasi, harus ada SO detail dengan posisi baru yang masih ada slot (budget) di tanggal pindah
            //# Tanggal pindah sama seperti riwayat posisi (tanggal lokasi fisik)
            $pindah_posisi_so = $riwayat_posisi->id_posisi != $trn_pcn->id_posisi;
            $tanggal_so = Carbon::parse($trn_pcn->tanggal_lokasi_fisik ?? $trn_pcn->tanggal_efektif)->format('Y-m-d');
            $so_detail = null;

            //# The same mapping check as when the PCN is saved, so save and approve cannot disagree. It runs before anything is written
            //# The lookups below still fetch the rows themselves, this only decides whether the PCN can be approved
            $mapping_errors = ! isset($trn_pcn->detail_perusahaan) || ! isset($trn_pcn->posisi) ? [] : $this->pcn_mapping_check($trn_pcn->detail_perusahaan, $trn_pcn->posisi,
                $trn_pcn->kode_tingkat_jabatan, $trn_pcn->kode_tipe_karyawan, $trn_pcn->tanggal_efektif, $tanggal_so, $trn_pcn->nik,
                $riwayat_detail_perusahaan->id_detail_perusahaan, $riwayat_posisi->id_posisi);

            if (count($mapping_errors) > 0) {
                $res['message'] = Arr::flatten($mapping_errors)[0];
                $this->jsonFalse($res);
            }

            if ($pindah_posisi_so) {
                //# Slot karyawan ini sendiri tidak dihitung, karena SO lamanya akan ditutup
                $so_detail = $this->so_detail_tersedia($trn_pcn->id_posisi, $tanggal_so, $trn_pcn->nik);

                if (! isset($so_detail)) {
                    $res['message'] = 'PCN cannot be approved because SO is not available for this position';
                    $this->jsonFalse($res);
                }
            }
            $trn_so_delete = [];
            $trn_so_reset = [];

            $insert_komponen_gaji = [];
            $nik_trn_template_gaji = [];

            $nomor_surat = null;
            $curr_date = Carbon::now();

            $detail_perusahaan = TrnDetailPerusahaanModel::with('perusahaan')->where('id', $trn_pcn->id_detail_perusahaan)->first();

            try {
                DB::connection('payroll_2026')->beginTransaction();

                //# Kalau ada baris ganda di tanggal efektif yang sama, ambil yang terbaru (id terbesar)
                $old = collect($komponen_gaji)->sortBy('id')->keyBy('kode_komponen_gaji');

                //# Nilai SK gaji saat ini, disimpan dulu karena objek $old ikut diubah saat carryover
                $old_values = $old->map(function ($item) {
                    return ['upah' => (float) $item->upah, 'prorate' => (int) $item->prorate];
                });

                $new = collect($trn_pcn->pcn_detail)->keyBy('kode_komponen_gaji');

                //# Carryover ikut template dan tanggal efektif PCN,
                //# supaya tidak membuat trn_template_gaji / grup tanggal_efektif baru di tengah proses
                $has_pcn_detail = count($trn_pcn->pcn_detail) > 0;
                $kode_template_pcn = $has_pcn_detail ? $trn_pcn->pcn_detail[0]->kode_template_gaji : $biodata->trn_template_gaji->kode_template_gaji;
                $tanggal_efektif_pcn = $has_pcn_detail ? $trn_pcn->pcn_detail[0]->tanggal_efektif : $trn_pcn->tanggal_efektif;

                $missing = $old->except($new->keys());

                foreach ($missing as $index => $item) {
                    $item->nomor_surat = $has_pcn_detail ? $trn_pcn->pcn_detail[0]->nomor_surat : null;
                    $item->tanggal_efektif = $tanggal_efektif_pcn;
                    $item->deskripsi = 'Carryover Salary';
                    $item->kode_template_gaji = $kode_template_pcn;
                }

                $pcn_detail = $new->merge($missing)->values();

                //# PCN data is matched by the key of each header's input_referensi, e.g. kode_lokasi_fisik, kode_tingkat_jabatan
                $kode_komponen_gaji = KriteriaGajiModel::where('aktif', 1)->pluck('kode_komponen_gaji')->unique()->toArray();
                $salary_criteria = collect(KriteriaGajiModel::upah_by_kriteria($kode_komponen_gaji, [
                    'kode_tingkat_jabatan' => $trn_pcn->kode_tingkat_jabatan,
                    'kode_lokasi_fisik' => $trn_pcn->posisi?->trn_department?->kode_lokasi,
                    'kode_lokasi_payroll' => $trn_pcn->detail_perusahaan?->kode_lokasi,
                    'kode_tipe_karyawan' => $trn_pcn->kode_tipe_karyawan,
                ], $tanggal_efektif_pcn));

                $missing_criteria = $salary_criteria->filter(function ($criteria) use ($pcn_detail) {
                    return ! $pcn_detail->contains(function ($detail) use ($criteria) {
                        return $detail->kode_komponen_gaji === $criteria['kode_komponen_gaji']
                            && $detail->upah == $criteria['upah'];
                    });
                });

                foreach ($missing_criteria as $criteria) {
                    $pcn_detail_item = new TrnPCNDetailModel();

                    $pcn_detail_item->kode_template_gaji = $biodata->trn_template_gaji->kode_template_gaji;
                    $pcn_detail_item->kode_komponen_gaji = $criteria['kode_komponen_gaji'];
                    $pcn_detail_item->nomor_surat = null;
                    $pcn_detail_item->tanggal_efektif = $trn_pcn->tanggal_efektif;
                    $pcn_detail_item->deskripsi = 'Generated by System';
                    $pcn_detail_item->prorate = 1;
                    $pcn_detail_item->upah = $criteria['upah'];
                    $pcn_detail_item->sk_gaji = 1;

                    $pcn_detail->push($pcn_detail_item);
                }

                //### SK gaji baru hanya dibuat kalau ada perubahan ####
                //# 1. Ada perubahan di sheet Komponen Gaji: baris yang diinput (bukan "Generated by System") berbeda dari SK gaji saat ini,
                //#    komponen baru, atau template gaji berubah
                $current_template = $biodata->trn_template_gaji_last->kode_template_gaji ?? null;

                $komponen_sheet_changed = $new->reject(function ($detail) {
                    return strcasecmp(trim((string) $detail->deskripsi), 'Generated by System') === 0;
                })->contains(function ($detail) use ($old_values, $current_template) {
                    if ($detail->kode_template_gaji != $current_template) {
                        return true;
                    }

                    $current = $old_values->get($detail->kode_komponen_gaji);

                    return ! isset($current) || (float) $detail->upah != $current['upah'] || (int) $detail->prorate != $current['prorate'];
                });

                //# 2. Salary by Criteria berubah: komponen yang dihasilkan $salary_criteria (profil PCN yang baru) berbeda dari SK gaji saat ini
                //#    Hanya komponen yang dihasilkan kriteria yang dibandingkan. Komponen kriteria yang tidak dihasilkan lagi tidak dihitung sebagai
                //#    perubahan: tidak ada baris yang menimpanya, carryover menyalin nilai lamanya, jadi SK gaji baru isinya sama dengan yang lama
                $criteria_upah = $salary_criteria->unique('kode_komponen_gaji')->mapWithKeys(function ($criteria) {
                    return [$criteria['kode_komponen_gaji'] => (float) $criteria['upah']];
                });

                $criteria_changed = $criteria_upah->keys()->contains(function ($kode) use ($criteria_upah, $old_values) {
                    $current = $old_values->has($kode) ? $old_values->get($kode)['upah'] : 0;

                    return $criteria_upah->get($kode) != $current;
                });

                //# Tidak ada perubahan gaji: tidak ada carryover / SK gaji baru, PCN tetap di-approve
                if (! $komponen_sheet_changed && ! $criteria_changed) {
                    $pcn_detail = collect();
                }

                foreach ($pcn_detail as $detail_idx => $detail) {

                    $trn_template_gaji = null;
                    if (! isset($nik_trn_template_gaji[$biodata->nik])) {
                        $trn_template_gaji = TrnTemplateGajiModel::where('id', $biodata->trn_template_gaji->id)->first();
                    } else {
                        $trn_template_gaji = $nik_trn_template_gaji[$biodata->nik];
                    }

                    if (! isset($trn_template_gaji) || $trn_template_gaji->kode_template_gaji != $detail->kode_template_gaji) {
                        $trn_template_gaji = new TrnTemplateGajiModel();
                        $trn_template_gaji->nik = $biodata->nik;
                        $trn_template_gaji->kode_template_gaji = $detail->kode_template_gaji;
                        $trn_template_gaji->tanggal_efektif = $detail->tanggal_efektif;
                        $trn_template_gaji->created_by = $biodata->nik;
                        $trn_template_gaji->updated_by = $biodata->nik;
                        $trn_template_gaji->save();
                        $nik_trn_template_gaji[$biodata->nik] = $trn_template_gaji;
                    }

                    //# Ini untuk isi apabila ada nomor surat yang belum terisi
                    //# One full number (YYYY/MM/PCN/INISIAL/000001) per approval, shared by every row that has none, same helper as the salary update
                    if (! isset($detail->nomor_surat)) {
                        $nomor_surat ??= $this->generate_nomor_surat_gaji(trim((string) $detail_perusahaan->perusahaan->inisial_perusahaan), 'PCN');
                        $detail->nomor_surat = $nomor_surat;
                    }

                    //# Komponen yang sama di template dan tanggal efektif yang sama di-update, bukan dibuat baris baru
                    //# Tanggal efektif berbeda dibuat baris baru, supaya riwayat SK gaji sebelumnya tidak tertimpa
                    $trn_komponen_gaji = TrnKomponenGajiModel::where('id_trn_template_gaji', $trn_template_gaji->id)->where('kode_komponen_gaji', $detail['kode_komponen_gaji'])
                        ->where('tanggal_efektif', Carbon::parse($detail->tanggal_efektif)->format('Y-m-d'))
                        ->orderBy('id', 'desc')->first();

                    $is_new_komponen_gaji = ! isset($trn_komponen_gaji);

                    if ($is_new_komponen_gaji) {
                        $trn_komponen_gaji = new TrnKomponenGajiModel();
                        $trn_komponen_gaji->created_at = Carbon::now();
                        $trn_komponen_gaji->created_by = $nik;
                    }

                    $trn_komponen_gaji->nomor_surat = $detail->nomor_surat;
                    $trn_komponen_gaji->id_trn_template_gaji = $trn_template_gaji->id;
                    $trn_komponen_gaji->kode_komponen_gaji = $detail->kode_komponen_gaji;
                    $trn_komponen_gaji->prorate = $detail->prorate;
                    $trn_komponen_gaji->tanggal_efektif = $detail->tanggal_efektif;
                    $trn_komponen_gaji->deskripsi = $detail->deskripsi;
                    $trn_komponen_gaji->upah = $detail->upah;
                    $trn_komponen_gaji->sk_gaji = $detail->sk_gaji;
                    $trn_komponen_gaji->updated_at = Carbon::now()->format('Y-m-d');
                    $trn_komponen_gaji->updated_by = $nik;
                    $trn_komponen_gaji->save();

                    //# Hanya baris baru yang dihapus kalau approve gagal, baris lama yang di-update tidak ikut dihapus
                    if ($is_new_komponen_gaji) {
                        $insert_komponen_gaji[] = $trn_komponen_gaji->id;
                    }
                }

                if ($riwayat_detail_perusahaan->id_detail_perusahaan != $trn_pcn->id_detail_perusahaan) {
                    $npp_bpjs_kes = NPPBPJSKesModel::with('detail')->where('aktif', 1)->where('kode_perusahaan', $trn_pcn->detail_perusahaan->kode_perusahaan)->whereHas('detail', function ($query) use ($trn_pcn) {
                        $query->where('kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan);
                    })->first();

                    if (! isset($npp_bpjs_kes)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = 'NPP BPJS Kesehatan not found';
                        $this->jsonFalse($res);
                    }

                    $bpjs_kes = BPJSKesehatanDetailModel::where('kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan)->whereHas('bpjs_kes', function ($query) {
                        $query->where('aktif', 1);
                    })->first();
                    if (! isset($bpjs_kes)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = "BPJS Kesehatan mapping doesn't exists";
                        $this->jsonFalse($res);
                    }

                    $npp_bpjs_tk = NPPBPJSTKModel::with('detail')->where('aktif', 1)->where('kode_perusahaan', $trn_pcn->detail_perusahaan->kode_perusahaan)->whereHas('detail', function ($query) use ($trn_pcn) {
                        $query->where('kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan);
                    })->first();

                    if (! isset($npp_bpjs_tk)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = 'NPP BPJS TK not found';
                        $this->jsonFalse($res);
                    }

                    //# Only a BPJS TK valid on the PCN's effective date is picked
                    $tanggal_bpjs_tk = $this->normalizeDate($trn_pcn->tanggal_efektif) ?: Carbon::now()->format('Y-m-d');
                    $bpjs_tk = BPJSTKDetailModel::where('id_detail_perusahaan', $trn_pcn->id_detail_perusahaan)->where('kode_tipe_karyawan', $trn_pcn->kode_tipe_karyawan)->whereHas('bpjs_tk', function ($query) use ($tanggal_bpjs_tk) {
                        $query->where('aktif', 1)->berlaku($tanggal_bpjs_tk);
                    })->first();

                    if (! isset($bpjs_tk)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = "BPJS TK mapping doesn't exists";
                        $this->jsonFalse($res);
                    }

                    // $trn_riwayat_bpjs_kes = new TrnBPJSKesModel();
                    // $trn_riwayat_bpjs_kes->nik = $trn_pcn->nik;
                    // $trn_riwayat_bpjs_kes->nomor_member = $biodata->trn_bpjs_kes->nomor_member;
                    // $trn_riwayat_bpjs_kes->tanggal_membership = $trn_pcn->tanggal_efektif;
                    // $trn_riwayat_bpjs_kes->created_by = $nik;
                    // $trn_riwayat_bpjs_kes->updated_by = $nik;
                    // $trn_riwayat_bpjs_kes->save();

                    // $trn_riwayat_bpjs_tk = new TrnBPJSTKModel();
                    // $trn_riwayat_bpjs_tk->nik = $trn_pcn->nik;
                    // $trn_riwayat_bpjs_tk->nomor_member = $biodata->trn_bpjs_tk->nomor_member;
                    // $trn_riwayat_bpjs_tk->tanggal_membership = $trn_pcn->tanggal_efektif;
                    // $trn_riwayat_bpjs_tk->created_by = $nik;
                    // $trn_riwayat_bpjs_tk->updated_by = $nik;
                    // $trn_riwayat_bpjs_tk->save();

                    $kpp = KPPModel::with('detail')->where('aktif', 1)->whereHas('detail', function ($query) use ($trn_pcn) {
                        $query->where('aktif', 1)->where('kode_perusahaan', $trn_pcn->detail_perusahaan->kode_perusahaan)->where('kode_lokasi', $trn_pcn->detail_perusahaan->kode_lokasi)->where('kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan);
                    })->first();

                    if (! isset($kpp)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = "KPP mapping doesn't exists";
                        $this->jsonFalse($res);
                    }

                    //# KPP hanya ditambah kalau berubah, kalau sama tidak membuat riwayat baru
                    $old_kode_kpp = $biodata->trn_kpp_last->kode_kpp ?? null;

                    if ($old_kode_kpp != $kpp->kode) {
                        $trn_kpp = new TrnKPPModel();
                        $trn_kpp->nik = $trn_pcn->nik;
                        $trn_kpp->kode_kpp = $kpp->kode;
                        $trn_kpp->tanggal_awal = $trn_pcn->tanggal_efektif;
                        $trn_kpp->created_by = $nik;
                        $trn_kpp->updated_by = $nik;
                        $trn_kpp->save();
                    }

                    $npp_bpjs_kes = NPPBPJSKesModel::with('detail')->where('aktif', 1)->where('kode_perusahaan', $trn_pcn->detail_perusahaan->kode_perusahaan)->whereHas('detail', function ($query) use ($trn_pcn) {
                        $query->where('kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan);
                    })->first();

                    if (! isset($npp_bpjs_kes)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = "NPP BPJS Kesehatan mapping doesn't exists";
                        $this->jsonFalse($res);
                    }

                    //# NPP / BPJS Kesehatan hanya diubah kalau berubah, belum ada riwayat dianggap berubah
                    $npp_kes_changed = $npp_bpjs_kes->kode != ($biodata->trn_npp_bpjs_kes->kode_npp ?? null);
                    $bpjs_kes_changed = $bpjs_kes->kode_bpjs_kes != ($biodata->trn_npp_bpjs_kes->kode_bpjs ?? null);

                    if ($npp_kes_changed || $bpjs_kes_changed) {
                        if (isset($biodata->trn_npp_bpjs_kes)) {
                            TrnNPPBPJSKesModel::where('id', $biodata->trn_npp_bpjs_kes->id)->update([
                                'tanggal_akhir' => Carbon::parse($trn_pcn->tanggal_efektif)->addDays(-1)->format('Y-m-d'),
                            ]);
                        }

                        $trn_npp_kes = new TrnNPPBPJSKesModel();
                        $trn_npp_kes->nik = $trn_pcn->nik;
                        $trn_npp_kes->kode_bpjs = $bpjs_kes->kode_bpjs_kes;
                        $trn_npp_kes->kode_npp = $npp_bpjs_kes->kode;
                        $trn_npp_kes->tanggal_awal = $trn_pcn->tanggal_efektif;
                        $trn_npp_kes->tanggal_akhir = '2999-12-31';
                        $trn_npp_kes->created_by = $nik;
                        $trn_npp_kes->updated_by = $nik;
                        $trn_npp_kes->save();
                    }

                    $npp_bpjs_tk = NPPBPJSTKModel::with('detail')->where('aktif', 1)->where('kode_perusahaan', $trn_pcn->detail_perusahaan->kode_perusahaan)->whereHas('detail', function ($query) use ($trn_pcn) {
                        $query->where('kode_lokasi', $trn_pcn->detail_perusahaan->kode_lokasi)->where('kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan);
                    })->first();

                    if (! isset($npp_bpjs_tk)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = "NPP BPJS TK mapping doesn't exists";
                        $this->jsonFalse($res);
                    }

                    //# NPP / BPJS TK hanya diubah kalau berubah, belum ada riwayat dianggap berubah
                    $npp_tk_changed = $npp_bpjs_tk->kode != ($biodata->trn_npp_bpjs_tk->kode_npp ?? null);
                    $bpjs_tk_changed = $bpjs_tk->kode_bpjs_tk != ($biodata->trn_npp_bpjs_tk->kode_bpjs ?? null);

                    if ($npp_tk_changed || $bpjs_tk_changed) {
                        if (isset($biodata->trn_npp_bpjs_tk)) {
                            TrnNPPBPJSTKModel::where('id', $biodata->trn_npp_bpjs_tk->id)->update([
                                'tanggal_akhir' => Carbon::parse($trn_pcn->tanggal_efektif)->addDays(-1)->format('Y-m-d'),
                            ]);
                        }

                        $trn_npp_tk = new TrnNPPBPJSTKModel();
                        $trn_npp_tk->nik = $trn_pcn->nik;
                        $trn_npp_tk->kode_bpjs = $bpjs_tk->kode_bpjs_tk;
                        $trn_npp_tk->kode_npp = $npp_bpjs_tk->kode;
                        $trn_npp_tk->tanggal_awal = $trn_pcn->tanggal_efektif;
                        $trn_npp_tk->tanggal_akhir = '2999-12-31';
                        $trn_npp_tk->created_by = $nik;
                        $trn_npp_tk->updated_by = $nik;
                        $trn_npp_tk->save();
                    }

                    //# Template PPH yang aktif dan berlaku di tanggal efektif PCN
                    $template_pph = $this->find_pph_template_by_mapping($trn_pcn->detail_perusahaan->kode_perusahaan, $trn_pcn->detail_perusahaan->kode_lokasi,
                        $trn_pcn->kode_tipe_karyawan, Carbon::parse($trn_pcn->tanggal_efektif)->format('Y-m-d'));

                    if (! isset($template_pph)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res['message'] = "Template PPH mapping doesn't exists";
                        $this->jsonFalse($res);
                    }

                    //# Template PPH hanya ditambah kalau berubah
                    //# $template_pph adalah baris kriteria, yang dibandingkan id_template_pph-nya (bukan id kriteria)
                    if (($biodata->trn_template_pph_last->id_template_pph ?? null) != $template_pph->id_template_pph) {
                        $trn_template_pph = new TrnPPHTemplateModel();
                        $trn_template_pph->nik = $trn_pcn->nik;
                        $trn_template_pph->id_template_pph = $template_pph->id_template_pph;
                        $trn_template_pph->tanggal_efektif = $trn_pcn->tanggal_efektif;
                        $trn_template_pph->created_by = $nik;
                        $trn_template_pph->updated_by = $nik;
                        $trn_template_pph->save();
                    }
                }

                DB::connection('payroll_2026')->commit();

                DB::connection('hr_transaksi_2026')->beginTransaction();

                $trn_pcn->approved_at = Carbon::now()->format('Y-m-d');
                $trn_pcn->approved_by = $nik;
                $trn_pcn->updated_at = Carbon::now()->format('Y-m-d');
                $trn_pcn->updated_by = $nik;
                $trn_pcn->save();

                //# Update detail perusahaan
                $this->update_riwayat_pcn(TrnRiwayatDetailPerusahaanModel::class, $riwayat_detail_perusahaan, 'id_detail_perusahaan', $trn_pcn->id_detail_perusahaan, $trn_pcn->tanggal_efektif, $trn_pcn, $nik);

                //# Update posisi, new position starts from physical location date (same as SO)
                $this->update_riwayat_pcn(TrnRiwayatPosisiModel::class, $riwayat_posisi, 'id_posisi', $trn_pcn->id_posisi, $tanggal_so, $trn_pcn, $nik);

                //# Update struktur organisasi, SO lama ditutup sehari sebelum tanggal pindah lalu masuk ke SO posisi baru
                if ($pindah_posisi_so) {
                    $trn_so_lama = TrnSOModel::where('nik', $trn_pcn->nik)->where(function ($query) use ($tanggal_so) {
                        $query->whereNull('end_date')->orWhere('end_date', '>=', $tanggal_so);
                    })->get();
                    foreach ($trn_so_lama as $so_lama) {
                        $trn_so_reset[$so_lama->id] = $so_lama->getRawOriginal('end_date');
                        $so_lama->end_date = Carbon::parse($tanggal_so)->addDays(-1)->format('Y-m-d');
                        $so_lama->updated_by = $nik;
                        $so_lama->save();
                    }

                    $trn_so = new TrnSOModel();
                    $trn_so->id_so_detail = $so_detail->id;
                    $trn_so->nik = $trn_pcn->nik;
                    $trn_so->start_date = $tanggal_so;
                    //# Acting sama seperti riwayat posisi, berakhir di acting_sampai
                    $trn_so->end_date = $trn_pcn->acting == 1 ? $trn_pcn->acting_sampai : null;
                    $trn_so->created_by = $nik;
                    $trn_so->updated_by = $nik;
                    $trn_so->save();
                    $trn_so_delete[] = $trn_so->id;
                }

                //# Update tingkat_jabatan
                $this->update_riwayat_pcn(TrnRiwayatTingkatJabatanModel::class, $riwayat_tingkat_jabatan, 'kode_tingkat_jabatan', $trn_pcn->kode_tingkat_jabatan, $trn_pcn->tanggal_efektif, $trn_pcn, $nik);

                //# Correct the current period in place first, so the renewal check below compares with the corrected end
                //# The original values are kept on the PCN, unposting_pcn writes them back
                if (isset($periode_saat_ini_awal) || isset($periode_saat_ini_akhir)) {
                    $periode_lama_awal = $riwayat_tipe_karyawan->getRawOriginal('tanggal_awal');
                    $periode_lama_akhir = $riwayat_tipe_karyawan->getRawOriginal('tanggal_akhir_kontrak');
                    $trn_pcn->periode_lama_awal = $periode_lama_awal && $periode_lama_awal != '0000-00-00' ? substr((string) $periode_lama_awal, 0, 10) : null;
                    $trn_pcn->periode_lama_akhir = $periode_lama_akhir && $periode_lama_akhir != '0000-00-00' ? substr((string) $periode_lama_akhir, 0, 10) : null;
                    $trn_pcn->save();

                    if (isset($periode_saat_ini_awal)) {
                        $riwayat_tipe_karyawan->tanggal_awal = $periode_saat_ini_awal;
                    }
                    if (isset($periode_saat_ini_akhir)) {
                        $riwayat_tipe_karyawan->tanggal_akhir_kontrak = $periode_saat_ini_akhir;
                    }
                    $riwayat_tipe_karyawan->updated_by = $nik;
                    $riwayat_tipe_karyawan->save();
                }

                //# Update tipe_karyawan, contract renewal (same staff type with new contract end) also adds a new row
                $tanggal_akhir_kontrak = $trn_pcn->tipe_karyawan->bulan > 0 ? $trn_pcn->kontrak_akhir : null;
                $tipe_karyawan_changed = $riwayat_tipe_karyawan->kode_tipe_karyawan != $trn_pcn->kode_tipe_karyawan
                    || (isset($tanggal_akhir_kontrak) && $riwayat_tipe_karyawan->getRawOriginal('tanggal_akhir_kontrak') != $tanggal_akhir_kontrak);
                $this->update_riwayat_pcn(TrnRiwayatTipeKaryawanModel::class, $riwayat_tipe_karyawan, 'kode_tipe_karyawan', $trn_pcn->kode_tipe_karyawan, $trn_pcn->tanggal_efektif, $trn_pcn, $nik, $tipe_karyawan_changed, [
                    'tanggal_akhir_kontrak' => $tanggal_akhir_kontrak,
                ]);

                DB::connection('hr_transaksi_2026')->commit();
            } catch (Exception $e) {
                TrnKomponenGajiModel::whereIn('id', $insert_komponen_gaji)->delete();

                //# Beda database tidak ikut rollback, SO baru dihapus dan SO lama dikembalikan manual
                if (! empty($trn_so_delete)) {
                    TrnSOModel::whereIn('id', $trn_so_delete)->delete();
                }
                foreach ($trn_so_reset as $id_so_lama => $end_date_lama) {
                    TrnSOModel::where('id', $id_so_lama)->update(['end_date' => $end_date_lama]);
                }

                DB::connection('payroll_2026')->rollBack();
                DB::connection('hr_transaksi_2026')->rollBack();

                Log::info('NIK : '.$biodata->nik);
                Log::info($e);

                $res['message'] = 'There is an error approving PCN';
                $this->jsonFalse($res);
            }

            //# ESS (medical): saldo medical karyawan ikut template medical yang cocok setelah PCN (lokasi, jenis kelamin, status nikah, grup tingkat jabatan, tipe karyawan)
            //# - sudah punya saldo template: di-generate ulang mulai tanggal efektif PCN, saldo lama ditutup sehari sebelumnya, pemakaian di periode ikut dipotong
            //#   (jalan kalau setting regenerate_pcn template baru aktif, atau pilihan HR di form PCN: regenerate_medical 1 = paksa, 0 = lewati)
            //# - belum punya saldo template: dibuatkan saldo pertama dari template yang cocok mulai tanggal efektif PCN (setting regenerate_pcn tidak dipakai, pilihan HR 0 tetap melewati)
            //# - tidak ada template yang cocok: dilewati dan dicatat di log generate medical (trn_log_generate_medical)
            //# PCN sudah commit, jadi gagal di sini tidak membatalkan approve dan hanya dilaporkan di response (medical_regenerate), HR bisa ulang lewat endpoint regenerate_medical
            //# Unposting PCN mengembalikan saldo ini lewat TemplateMedicalModel::unposting_regenerate('pcn:{id}')
            try {
                $medical_regenerate[$trn_pcn->id] = TemplateMedicalModel::regenerate_karyawan($trn_pcn->nik, Carbon::parse($trn_pcn->tanggal_efektif)->format('Y-m-d'),
                    'pcn', $trn_pcn->regenerate_medical, $nik, 'pcn:'.$trn_pcn->id);
            } catch (Throwable $e) {
                Log::error($e);
                $medical_regenerate[$trn_pcn->id] = ['status' => 'failed', 'reason' => 'Failed to re-generate medical', 'saldo' => []];
            }
        }

        $res['message'] = 'Successfully approve PCN';
        $res['medical_regenerate'] = $medical_regenerate ?? [];
        $this->jsonTrue($res);
    }

    public function unposting_pcn(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (($input['id'] ?? '') === '') {
            $res['message'] = 'Id is required!';

            return $this->jsonFalse($res);
        }

        $pcn = TrnPCNModel::with('pcn_detail')->where('id', $input['id'])->first();

        if (! isset($pcn)) {
            $res['message'] = 'PCN is not found';

            return $this->jsonFalse($res);
        }

        if (! isset($pcn->approved_at)) {
            $res['message'] = 'PCN has not been approved';

            return $this->jsonFalse($res);
        }

        $tanggal_efektif = Carbon::parse($pcn->tanggal_efektif)->format('Y-m-d');
        $tanggal_approve = Carbon::parse($pcn->approved_at)->format('Y-m-d');
        $sebelum_efektif = Carbon::parse($pcn->tanggal_efektif)->addDays(-1)->format('Y-m-d');

        $periode_awal = Carbon::parse($pcn->tanggal_efektif)->firstOfMonth()->format('Y-m-d');
        if (TrnGajiFinalModel::where('nik', $pcn->nik)->whereNotNull('tanggal_posting')->where('tanggal_periode', '>=', $periode_awal)->exists()) {
            $res['message'] = 'Salary has been posted, please unpost salary first';

            return $this->jsonFalse($res);
        }

        //# Restoring a corrected current period edits a row payroll may have used, and its dates can be older than the effective month above
        $koreksi_tanggal = array_merge(
            $pcn->getRawOriginal('periode_saat_ini_awal') !== null ? [$pcn->getRawOriginal('periode_saat_ini_awal'), $pcn->getRawOriginal('periode_lama_awal')] : [],
            $pcn->getRawOriginal('periode_saat_ini_akhir') !== null ? [$pcn->getRawOriginal('periode_saat_ini_akhir'), $pcn->getRawOriginal('periode_lama_akhir')] : []
        );
        if ($this->periode_gaji_sudah_posting($pcn->nik, $koreksi_tanggal)) {
            $res['message'] = 'Salary has been posted, please unpost salary first';

            return $this->jsonFalse($res);
        }

        $pcn_baru = TrnPCNModel::where('nik', $pcn->nik)->whereNotNull('approved_at')->where('id', '<>', $pcn->id)->where(function ($query) use ($pcn, $tanggal_efektif) {
            $query->where('tanggal_efektif', '>', $tanggal_efektif)->orWhere(function ($query) use ($pcn, $tanggal_efektif) {
                $query->where('tanggal_efektif', $tanggal_efektif)->where('id', '>', $pcn->id);
            });
        })->exists();
        $terminasi_baru = TrnTerminasiModel::where('nik', $pcn->nik)->whereNotNull('approved_at')->exists();
        $update_gaji_baru = TrnUpdateGajiModel::where('nik', $pcn->nik)->whereNotNull('approved_at')->where('tanggal_efektif', '>=', $tanggal_efektif)->whereDate('created_at', '>=', $tanggal_approve)->exists();

        if ($pcn_baru || $terminasi_baru || $update_gaji_baru) {
            $res['message'] = 'There is a newer transaction, please unpost it first';

            return $this->jsonFalse($res);
        }

        //# Komponen gaji yang dibuat approve punya created_by approver dan tanggal_efektif dari PCN
        $tanggal_efektif_gaji = $pcn->pcn_detail->toBase()->map(function ($detail) {
            return Carbon::parse($detail->tanggal_efektif)->format('Y-m-d');
        })->push($tanggal_efektif)->unique()->values()->all();

        $id_template_gaji = TrnTemplateGajiModel::where('nik', $pcn->nik)->pluck('id')->all();

        //# Komponen yang di-update di tempat oleh approve tidak menyimpan nilai lamanya
        $komponen_diubah = TrnKomponenGajiModel::whereIn('id_trn_template_gaji', $id_template_gaji)
            ->where('updated_by', $pcn->approved_by)->whereDate('updated_at', $tanggal_approve)->whereDate('created_at', '<>', $tanggal_approve)
            ->whereIn('tanggal_efektif', $tanggal_efektif_gaji)->exists();

        if ($komponen_diubah) {
            $res['message'] = 'PCN modified existing salary component, cannot be unposted';

            return $this->jsonFalse($res);
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');

        try {
            //# Semua model memakai koneksi default hr_master_2026 (nama tabel lintas database), jadi transaksi ini yang berlaku
            DB::connection('hr_master_2026')->beginTransaction();

            //# Medical yang di-generate ulang oleh PCN ini dikembalikan (saldo medical ada di koneksi ess_transaction), diblokir kalau saldo barunya sudah dipakai
            DB::connection('ess_transaction')->beginTransaction();
            if (! TemplateMedicalModel::unposting_regenerate('pcn:'.$pcn->id, $nik, $reason_medical)) {
                DB::connection('ess_transaction')->rollBack();
                DB::connection('hr_master_2026')->rollBack();

                $res['message'] = $reason_medical;

                return $this->jsonFalse($res);
            }

            //# Payroll: komponen gaji dan template gaji baru
            TrnKomponenGajiModel::whereIn('id_trn_template_gaji', $id_template_gaji)
                ->where('created_by', $pcn->approved_by)->whereDate('created_at', $tanggal_approve)
                ->whereIn('tanggal_efektif', $tanggal_efektif_gaji)->delete();

            $template_baru = TrnTemplateGajiModel::where('nik', $pcn->nik)->whereDate('created_at', $tanggal_approve)->pluck('id')->all();
            foreach ($template_baru as $id_template) {
                if (! TrnKomponenGajiModel::where('id_trn_template_gaji', $id_template)->exists()) {
                    TrnTemplateGajiModel::where('id', $id_template)->delete();
                }
            }

            //# Payroll: KPP, PPH template dan NPP BPJS baru (hanya ada kalau detail perusahaan berubah)
            TrnKPPModel::where('nik', $pcn->nik)->where('created_by', $pcn->approved_by)->where('tanggal_awal', $tanggal_efektif)->delete();
            TrnPPHTemplateModel::where('nik', $pcn->nik)->where('created_by', $pcn->approved_by)->where('tanggal_efektif', $tanggal_efektif)->delete();

            foreach ([TrnNPPBPJSKesModel::class, TrnNPPBPJSTKModel::class] as $model) {
                $dihapus = $model::where('nik', $pcn->nik)->where('created_by', $pcn->approved_by)->where('tanggal_awal', $tanggal_efektif)->delete();

                if ($dihapus > 0) {
                    $model::where('nik', $pcn->nik)->where('tanggal_akhir', $sebelum_efektif)->update([
                        'tanggal_akhir' => '2999-12-31',
                        'updated_at' => $now,
                        'updated_by' => $nik,
                    ]);
                }
            }

            //# HR Transaksi: riwayat baru dihapus, riwayat lama dibuka lagi
            $riwayat = [
                TrnRiwayatDetailPerusahaanModel::class => $tanggal_efektif,
                TrnRiwayatPosisiModel::class => isset($pcn->tanggal_lokasi_fisik) ? Carbon::parse($pcn->tanggal_lokasi_fisik)->format('Y-m-d') : $tanggal_efektif,
                TrnRiwayatTingkatJabatanModel::class => $tanggal_efektif,
                TrnRiwayatTipeKaryawanModel::class => $tanggal_efektif,
            ];

            foreach ($riwayat as $model => $tanggal_awal) {
                $dihapus = $model::where('nik', $pcn->nik)->where('created_by', $pcn->approved_by)->where('tanggal_awal', $tanggal_awal)->delete();

                if ($dihapus > 0) {
                    //# Riwayat lama ditutup sehari sebelum riwayat baru (posisi pakai tanggal lokasi fisik)
                    $model::where('nik', $pcn->nik)->where('tanggal_akhir', Carbon::parse($tanggal_awal)->addDays(-1)->format('Y-m-d'))->update([
                        'tanggal_akhir' => '2999-12-31',
                        'updated_at' => $now,
                        'updated_by' => $nik,
                    ]);
                } elseif (isset($pcn->kontrak_awal) && isset($pcn->kontrak_akhir)) {
                    //# Jalur kontrak: approve menimpa tanggal_akhir dengan kontrak_akhir, nilai asli diasumsikan 2999-12-31
                    $model::where('nik', $pcn->nik)->where('tanggal_akhir', Carbon::parse($pcn->kontrak_akhir)->format('Y-m-d'))->where('tanggal_awal', '<', $tanggal_efektif)->update([
                        'tanggal_akhir' => '2999-12-31',
                        'updated_at' => $now,
                        'updated_by' => $nik,
                    ]);
                }
            }

            //# Corrected current period: approve edited the old staff type row in place, so there is nothing to delete, write the originals back
            //# Only the dates that were corrected (periode_saat_ini_*) are restored, an original end of NULL is a valid value to restore
            //# The row is found by what it holds now: the corrected start/end when sent, otherwise the original (unchanged) one
            $koreksi_awal = $pcn->getRawOriginal('periode_saat_ini_awal');
            $koreksi_akhir = $pcn->getRawOriginal('periode_saat_ini_akhir');
            if (isset($koreksi_awal) || isset($koreksi_akhir)) {
                $awal_sekarang = $koreksi_awal ?? $pcn->getRawOriginal('periode_lama_awal');
                $akhir_sekarang = $koreksi_akhir ?? $pcn->getRawOriginal('periode_lama_akhir');

                $riwayat_koreksi = TrnRiwayatTipeKaryawanModel::where('nik', $pcn->nik)->where('tanggal_awal', $awal_sekarang);
                if (isset($akhir_sekarang)) {
                    $riwayat_koreksi->where('tanggal_akhir_kontrak', $akhir_sekarang);
                } else {
                    $riwayat_koreksi->whereNull('tanggal_akhir_kontrak');
                }
                $riwayat_koreksi = $riwayat_koreksi->first();

                if (! isset($riwayat_koreksi)) {
                    DB::connection('ess_transaction')->rollBack();
                    DB::connection('hr_master_2026')->rollBack();

                    $res['message'] = 'Corrected staff type period is not found, cannot be unposted';

                    return $this->jsonFalse($res);
                }

                if (isset($koreksi_awal)) {
                    $riwayat_koreksi->tanggal_awal = $pcn->getRawOriginal('periode_lama_awal');
                }
                if (isset($koreksi_akhir)) {
                    $riwayat_koreksi->tanggal_akhir_kontrak = $pcn->getRawOriginal('periode_lama_akhir');
                }
                $riwayat_koreksi->updated_at = $now;
                $riwayat_koreksi->updated_by = $nik;
                $riwayat_koreksi->save();

                $pcn->periode_lama_awal = null;
                $pcn->periode_lama_akhir = null;
            }

            //# Struktur organisasi: SO baru dari approve dihapus, SO lama dibuka lagi (tanggal sama seperti riwayat posisi)
            $tanggal_so = Carbon::parse($pcn->tanggal_lokasi_fisik ?? $pcn->tanggal_efektif)->format('Y-m-d');
            $so_dihapus = TrnSOModel::where('nik', $pcn->nik)->where('created_by', $pcn->approved_by)->where('start_date', $tanggal_so)->delete();

            if ($so_dihapus > 0) {
                TrnSOModel::where('nik', $pcn->nik)->where('end_date', Carbon::parse($tanggal_so)->addDays(-1)->format('Y-m-d'))->update([
                    'end_date' => null,
                    'updated_at' => $now,
                    'updated_by' => $nik,
                ]);
            }

            $pcn->approved_at = null;
            $pcn->approved_by = null;
            $pcn->updated_at = $now;
            $pcn->updated_by = $nik;
            $pcn->save();

            DB::connection('hr_master_2026')->commit();
            DB::connection('ess_transaction')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            if (DB::connection('ess_transaction')->transactionLevel() > 0) {
                DB::connection('ess_transaction')->rollBack();
            }
            DB::connection('hr_master_2026')->rollBack();

            $res['message'] = 'PCN unposting failed';

            return $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully unposted PCN';

        return $this->jsonTrue($res);
    }

    public function employee_card(Request $request)
    {
        $input = $request->all();

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan' => function ($query) {
                $query->with([
                    'detail_perusahaan' => function ($query) {
                        $query->with([
                            'perusahaan',
                            'lokasi',
                        ]);
                    },
                ]);
            },
            'riwayat_posisi' => function ($query) {
                $query->with([
                    'trn_posisi' => function ($query) {
                        $query->with([
                            'trn_department' => function ($query) {
                                $query->with([
                                    'department',
                                    'lokasi',
                                ]);
                            },
                            'posisi',
                        ]);
                    },
                ]);
            },
            'riwayat_tingkat_jabatan' => function ($query) {
                $query->with('tingkat_jabatan');
            },
            'riwayat_tipe_karyawan' => function ($query) {
                $query->with('tipe_karyawan');
            },
        ])->where('nik', $input['nik'])->first();

        if (! isset($biodata)) {
            $res['message'] = 'Biodata not found';
            $this->jsonFalse($res);
        }

        $join_date = Carbon::parse($biodata->tanggal_bergabung);

        $years = $join_date->diffInYears(now());
        $month = $join_date->copy()->addYears($years)->diffInMonths(now());
        $days = $join_date->copy()->addYears($years)->addMonths($month)->diffInDays(now());

        $res['data'] = [
            'nik' => $biodata->nik,
            'name' => $biodata->nama,
            'position' => $biodata->riwayat_posisi->trn_posisi->posisi->kode.' - '.$biodata->riwayat_posisi->trn_posisi->posisi->nama,
            'department' => $biodata->riwayat_posisi->trn_posisi->trn_department->department->kode.' - '.$biodata->riwayat_posisi->trn_posisi->trn_department->department->nama,
            'location' => $biodata->riwayat_posisi->trn_posisi->trn_department->lokasi->kode.' - '.$biodata->riwayat_posisi->trn_posisi->trn_department->lokasi->nama,
            'join_date' => $join_date->format('Y-m-d').', '.(int) $years.' years '.(int) $month.' months '.(int) $days.' days',
            'company' => $biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->kode.' - '.$biodata->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->nama,
            'cost_center' => $biodata->riwayat_detail_perusahaan->detail_perusahaan->lokasi->kode.' - '.$biodata->riwayat_detail_perusahaan->detail_perusahaan->lokasi->nama,
            'employee_type' => $biodata->riwayat_tipe_karyawan->tipe_karyawan->kode.' - '.$biodata->riwayat_tipe_karyawan->tipe_karyawan->nama,
            'end_date' => $biodata->riwayat_tipe_karyawan->tipe_karyawan->kode != 'PRB' ? $biodata->riwayat_tipe_karyawan->tanggal_akhir : null,
            'probation' => $biodata->riwayat_tipe_karyawan->tipe_karyawan->kode == 'PRB' ? true : false,
            'probation_end_date' => $biodata->riwayat_tipe_karyawan->tipe_karyawan->kode == 'PRB' ? $biodata->riwayat_tipe_karyawan->tanggal_akhir : null,
            'probation_est_end_date' => $biodata->riwayat_tipe_karyawan->tanggal_akhir == 'PRB' ? Carbon::parse($biodata->riwayat_tipe_karyawan->tanggal_awal)->addMonths(3)->format('Y-m-d') : null,
        ];
        $this->jsonTrue($res);
    }

    public function personal_data(Request $request)
    {
        $input = $request->all();

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan' => function ($query) {
                $query->with([
                    'detail_perusahaan' => function ($query) {
                        $query->with([
                            'perusahaan',
                            'lokasi',
                        ]);
                    },
                ]);
            },
            'riwayat_posisi' => function ($query) {
                $query->with([
                    'trn_posisi' => function ($query) {
                        $query->with([
                            'trn_department' => function ($query) {
                                $query->with([
                                    'department',
                                    'lokasi',
                                ]);
                            },
                            'posisi',
                        ]);
                    },
                ]);
            },
            'riwayat_tingkat_jabatan' => function ($query) {
                $query->with('tingkat_jabatan');
            },
            'riwayat_tipe_karyawan' => function ($query) {
                $query->with('tipe_karyawan');
            },
            'kota_tempat_lahir',
            'status_pernikahan',
            'negara',
            'agama',
            'keluarga.status_pernikahan',
        ])->where('nik', $input['nik'])->first();

        $birth_date = Carbon::parse($biodata->tanggal_lahir);
        $years = $birth_date->diffInYears(now());
        $months = $birth_date->copy()->addYears($years)->diffInMonths(now());
        $days = $birth_date->copy()->addYears($years)->addMonths($months)->diffInDays(now());

        //# Data master ditampilkan kode - nama, kosong kalau datanya tidak ada
        $kode_nama = function ($item) {
            return isset($item) ? $item->kode.' - '.$item->nama : null;
        };

        $ortu = $biodata->keluarga->filter(function ($item) {
            return $item->relasi == 'Ayah' || $item->relasi == 'Ibu';
        })->map(function ($item) use ($kode_nama) {
            $birth_date = Carbon::parse($item->tanggal_lahir);

            $years = $birth_date->diffInYears(now());
            $months = $birth_date->copy()->addYears($years)->diffInMonths(now());
            $days = $birth_date->copy()->addYears($years)->addMonths($months)->diffInDays(now());

            return [
                'name' => $item->nama_keluarga,
                'relation' => $item->relasi == 'Ayah' ? 'Father' : 'Mother',
                'age' => (int) $years.' year(s) '.(int) $months.' month(s) '.(int) $days.' day(s)',
                'birth_date' => $birth_date->format('Y-m-d'),
                'marital_status' => $kode_nama($item->status_pernikahan),
                'alive_status' => $item->alive == 1 ? true : false,
                'jenis_kelamin' => $item->jenis_kelamin == 'L' ? 'Male' : 'Female',
            ];
        })->toArray();

        $anak = $biodata->keluarga->filter(function ($item) {
            return $item->relasi == 'Anak';
        })->sortBy('tanggal_lahir')->values()->map(function ($item, $index) use ($kode_nama) {
            $birth_date = Carbon::parse($item->tanggal_lahir);

            $years = $birth_date->diffInYears(now());
            $months = $birth_date->copy()->addYears($years)->diffInMonths(now());
            $days = $birth_date->copy()->addYears($years)->addMonths($months)->diffInDays(now());

            return [
                'name' => $item->nama_keluarga,
                'relation' => $item->relasi.' ke-'.($index + 1),
                'age' => (int) $years.' year(s) '.(int) $months.' month(s) '.(int) $days.' day(s)',
                'birth_date' => $birth_date->format('Y-m-d'),
                'marital_status' => $kode_nama($item->status_pernikahan),
            ];
        })->toArray();

        $pasangan = $biodata->keluarga->filter(function ($item) {
            return $item->relasi == 'Istri' || $item->relasi == 'Suami';
        })->sortBy('tanggal_nikah')->values()->map(function ($item, $index) use ($kode_nama) {
            $birth_date = Carbon::parse($item->tanggal_lahir);

            $years = $birth_date->diffInYears(now());
            $months = $birth_date->copy()->addYears($years)->diffInMonths(now());
            $days = $birth_date->copy()->addYears($years)->addMonths($months)->diffInDays(now());

            return [
                'name' => $item->nama_keluarga,
                'relation' => $item->relasi.' ke-'.($index + 1),
                'age' => (int) $years.' year(s) '.(int) $months.' month(s) '.(int) $days.' day(s)',
                'birth_date' => $birth_date->format('Y-m-d'),
                'marital_status' => $kode_nama($item->status_pernikahan),
            ];
        })->toArray();

        $res['data'] = [
            'name' => $biodata->nama,
            'birth_place' => $kode_nama($biodata->kota_tempat_lahir),
            'birth_date' => $biodata->tanggal_lahir,
            'age' => (int) $years.' year(s) '.(int) $months.' month(s) '.(int) $days.' day(s)',
            'marital_status' => $kode_nama($biodata->status_pernikahan),
            'gender' => $biodata->jenis_kelamin == 'L' ? 'Male' : 'Female',
            'citizenship' => $kode_nama($biodata->negara),
            'religion' => $kode_nama($biodata->agama),
            'phone_primary' => $biodata->no_telp_01,
            'phone_secondary' => $biodata->no_telp_02,
            'office_email' => $biodata->email_kantor,
            'private_email' => $biodata->email_pribadi,
            'original_address' => $biodata->alamat_ktp,
            'residential_address' => $biodata->alamat_domisili,
            'family' => array_merge($ortu, $anak, $pasangan),
            // "identity_card" =>
        ];

        $this->jsonTrue($res);
    }

    public function personal_current_salary(Request $request)
    {
        $input = $request->all();

        $today = Carbon::now();

        if (isset($input['nik'])) {
            $biodata = BiodataModel::with([
                'trn_template_gaji' => function ($query) use ($today) {
                    $query->with([
                        'trn_komponen_gaji' => function ($query) use ($today) {
                            $query->with('komponen_gaji')->where('tanggal_efektif', '<=', $today->format('Y-m-d'));
                        },
                        'template_gaji',
                    ])->where('tanggal_efektif', '<=', $today->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc');
                },
                'riwayat_detail_perusahaan_one.detail_perusahaan',
                'riwayat_tingkat_jabatan',
                'riwayat_tipe_karyawan',
                'riwayat_posisi.trn_posisi.trn_department',
            ])->where('nik', $input['nik'])->first();

            $trn_komponen_gaji = $biodata->trn_template_gaji->trn_komponen_gaji->sortByDesc('tanggal_efektif')->groupBy('kode_komponen_gaji');
            $komponen_gaji = $trn_komponen_gaji->map(function ($item) {
                return $item->get(0);
            })->filter()->map(function ($item) {
                return [
                    'id' => $item->id,
                    'nomor_surat' => $item->nomor_surat,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'kode_komponen_gaji' => $item->komponen_gaji->kode,
                    'nama_komponen_gaji' => $item->komponen_gaji->nama,
                    'iod' => $item->komponen_gaji->iod,
                    'tipe_pembayaran' => $item->komponen_gaji->tipe_pembayaran,
                    'type' => $item->komponen_gaji->type,
                    'metode' => $item->komponen_gaji->metode,
                    'upah' => $item->upah,
                    'kode_grup_komponen_gaji' => $item->komponen_gaji->kode_grup_komponen_gaji,
                    'take_home_pay' => $item->komponen_gaji->take_home_pay,
                    'editable' => $item->komponen_gaji->type == 'Individual' || $item->komponen_gaji->type == 'Editable' ? true : false,
                ];
            });

            //# Components of the template that have no salary row yet are listed too: the wage of the matching salary by criteria (one row per match), else 0
            $template_tanpa_baris = $this->template_komponen_gaji($biodata->trn_template_gaji->template_gaji->kode)->diffKeys($komponen_gaji);
            $upah_kriteria = $this->upah_kriteria_karyawan($biodata, $template_tanpa_baris->keys()->all(), $today->format('Y-m-d'));

            $template_komponen = $template_tanpa_baris->flatMap(function ($item) use ($upah_kriteria) {
                $upah_list = $upah_kriteria->has($item->kode_komponen_gaji)
                    ? $upah_kriteria->get($item->kode_komponen_gaji)->pluck('upah')->all()
                    : [0];

                return collect($upah_list)->map(function ($upah) use ($item) {
                    return [
                        'id' => null,
                        'nomor_surat' => null,
                        'tanggal_efektif' => null,
                        'kode_komponen_gaji' => $item->komponen_gaji->kode,
                        'nama_komponen_gaji' => $item->komponen_gaji->nama,
                        'iod' => $item->komponen_gaji->iod,
                        'tipe_pembayaran' => $item->komponen_gaji->tipe_pembayaran,
                        'type' => $item->komponen_gaji->type,
                        'metode' => $item->komponen_gaji->metode,
                        'upah' => $upah,
                        'kode_grup_komponen_gaji' => $item->komponen_gaji->kode_grup_komponen_gaji,
                        'take_home_pay' => $item->komponen_gaji->take_home_pay,
                        'editable' => $item->komponen_gaji->type == 'Individual' || $item->komponen_gaji->type == 'Editable' ? true : false,
                    ];
                })->all();
            });

            $komponen_gaji = $komponen_gaji->merge($template_komponen)->values();

            $res['data'] = [
                'nik' => $biodata->nik,
                'nama' => $biodata->nama,
                'kode_template_gaji' => $biodata->trn_template_gaji->template_gaji->kode,
                'nama_template_gaji' => $biodata->trn_template_gaji->template_gaji->nama,
                'id_trn_template_gaji' => $biodata->trn_template_gaji->id,
                'tanggal_efektif_trn_template_gaji' => $biodata->trn_template_gaji->tanggal_efektif,
                'komponen_gaji' => $komponen_gaji,
            ];
        } else {

            $search = trim((string) ($input['search'] ?? ''));
            $limit = (int) ($input['limit'] ?? 10);
            if ($limit < 1) {
                $limit = 10;
            }

            //# Optional filters: status (Pending, Approved or Rejected) and periode (YYYY-MM, on tanggal_efektif)
            $status = isset($input['status']) ? trim((string) $input['status']) : '';
            $periode = isset($input['periode']) ? trim((string) $input['periode']) : '';
            $periode_awal = null;
            $periode_akhir = null;

            if ($status !== '' && ! in_array($status, ['Pending', 'Approved', 'Rejected'], true)) {
                $res['message'] = 'Status is not valid';
                $this->jsonFalse($res);
            }

            if ($periode !== '') {
                if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
                    $res['message'] = 'Periode has wrong format';
                    $this->jsonFalse($res);
                }

                $periode_awal = Carbon::parse($periode.'-01')->format('Y-m-d');
                $periode_akhir = Carbon::parse($periode.'-01')->lastOfMonth()->format('Y-m-d');
            }

            $trn_update_gaji = TrnUpdateGajiModel::with([
                'detail.komponen_gaji',
                'biodata' => function ($query) {
                    $query->with([
                        'riwayat_tingkat_jabatan',
                        'riwayat_posisi.trn_posisi.posisi',
                        'riwayat_posisi.trn_posisi.trn_department',
                        'riwayat_detail_perusahaan_one.detail_perusahaan',
                        'riwayat_tipe_karyawan',
                    ]);
                },
            ])->when($search !== '', function ($query) use ($search) {
                $query->whereHas('biodata', function ($query) use ($search) {
                    $query->where('nik', 'like', '%'.$search.'%')->orWhere('nama', 'like', '%'.$search.'%');
                });
            })->when($status === 'Approved', function ($query) {
                $query->whereNotNull('approved_at');
            })->when($status === 'Rejected', function ($query) {
                $query->whereNull('approved_at')->whereNotNull('rejected_at');
            })->when($status === 'Pending', function ($query) {
                $query->whereNull('approved_at')->whereNull('rejected_at');
            })->when(isset($periode_awal), function ($query) use ($periode_awal, $periode_akhir) {
                $query->whereBetween('tanggal_efektif', [$periode_awal, $periode_akhir]);
            })->orderByDesc('id')->paginate($limit);

            //# Template components per template code, read once for the whole page
            /** @var array<string, Collection> $template_cache */
            $template_cache = [];

            /** @var \Illuminate\Pagination\LengthAwarePaginator $trn_update_gaji */
            $trn_update_gaji->setCollection(
                $trn_update_gaji->getCollection()->map(function ($item) use (&$template_cache) {
                    $createdRaw = $item->getRawOriginal('created_at');
                    $updatedRaw = $item->getRawOriginal('updated_at');

                    $approvedRaw = $item->getRawOriginal('approved_at');
                    $rejectedRaw = $item->getRawOriginal('rejected_at');

                    $status = $this->update_salary_status($item);

                    //# Salary just before this update. An approved update already wrote its own group on tanggal_efektif (approve refuses a second one on the same date), so look at the day before
                    $before_date = Carbon::parse($item->tanggal_efektif);
                    if ($status === 'Approved') {
                        $before_date->subDay();
                    }
                    $snapshot = $this->current_salary_snapshot($item->nik, $before_date->format('Y-m-d'));
                    $before = $snapshot['komponen'];

                    $kode_template_gaji = $snapshot['template']?->kode_template_gaji;
                    if (isset($kode_template_gaji) && ! isset($template_cache[$kode_template_gaji])) {
                        $template_cache[$kode_template_gaji] = $this->template_komponen_gaji($kode_template_gaji);
                    }
                    $template = isset($kode_template_gaji) ? $template_cache[$kode_template_gaji] : collect();

                    //# Template components without a salary row may get their wage from salary by criteria on the same date as upah_before
                    $upah_kriteria = $this->upah_kriteria_karyawan($item->biodata, $template->keys()->diff($before->keys())->values()->all(), $before_date->format('Y-m-d'));

                    return [
                        'id' => $item->id,
                        'nomor_surat' => $item->nomor_surat,
                        'status' => $status,
                        'is_locked' => $this->update_salary_locked($item),
                        'nik' => $item->nik,
                        'nama' => $item->biodata->nama,
                        'nama_jabatan' => $item->biodata->riwayat_posisi->trn_posisi->posisi->nama,
                        'kode_tingkat_jabatan' => $item->biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan,
                        'deskripsi' => $item->deskripsi,
                        'tanggal_efektif' => $item->tanggal_efektif,
                        'approved_at' => isset($item->approved_at) && isset($approvedRaw) && $approvedRaw != '0000-00-00 00:00:00' ? Carbon::parse($item->approved_at)->format('Y-m-d H:i:s') : null,
                        'approved_by' => $item->approved_by,
                        'rejected_at' => isset($item->rejected_at) && isset($rejectedRaw) && $rejectedRaw != '0000-00-00 00:00:00' ? $item->rejected_at->format('Y-m-d H:i:s') : null,
                        'rejected_by' => $item->rejected_by,
                        //# All components of the employee, not only the ones this update changed: the form only saves Individual/Editable changes, the rest keep their wage. Components of the template with no salary row yet have wage 0
                        'detail' => $template->keys()->merge($before->keys())->merge($item->detail->map(fn ($row) => $row->komponen_gaji->kode))->unique()->values()->flatMap(function ($kode) use ($item, $before, $template, $upah_kriteria) {
                            $change = $item->detail->first(fn ($row) => $row->komponen_gaji->kode === $kode);
                            $current = $before->get($kode);
                            $komponen_gaji = $change?->komponen_gaji ?? $current?->komponen_gaji ?? $template->get($kode)->komponen_gaji;

                            $createdRaw = $change?->getRawOriginal('created_at');
                            $updatedRaw = $change?->getRawOriginal('updated_at');

                            $row = function ($upah_before, $upah, $prorate, $nomor_surat) use ($change, $komponen_gaji, $createdRaw, $updatedRaw) {
                                return [
                                    'id' => $change?->id,
                                    'id_trn_personal_salary' => $change?->id_trn_personal_salary,
                                    'nomor_surat' => $nomor_surat,
                                    'kode_komponen_gaji' => $komponen_gaji->kode,
                                    'nama_komponen_gaji' => $komponen_gaji->nama,
                                    'iod' => $komponen_gaji->iod,
                                    'prorate' => $prorate,
                                    'upah_before' => $upah_before,
                                    'upah' => $upah,
                                    'created_at' => $change?->created_at && $createdRaw != '0000-00-00 00:00:00' ? $change->created_at->format('Y-m-d H:i:s') : null,
                                    'updated_at' => $change?->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $change->updated_at->format('Y-m-d H:i:s') : null,
                                ];
                            };

                            //# No salary row and not changed by this update: the salary by criteria when it matches (one row per match), else wage 0
                            if (! isset($change) && ! isset($current) && $upah_kriteria->has($kode)) {
                                return $upah_kriteria->get($kode)->map(fn ($kriteria) => $row($kriteria['upah'], $kriteria['upah'], $kriteria['prorate'], null))->all();
                            }

                            //# nomor_surat: the update's own number for a changed row (null until approved), the number of the salary row for an unchanged one, null when there is no salary row
                            return [$row(
                                $current?->upah ?? 0,
                                isset($change) ? $change->upah : ($current?->upah ?? 0),
                                //# null when there is no salary row (same as current_salary_by_nik), not 0
                                isset($change) ? $change->prorate : ($current?->prorate ?? null),
                                isset($change) ? $item->nomor_surat : $current?->nomor_surat
                            )];
                        }),
                        'created_at' => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                        'updated_at' => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                        'created_by' => $item->created_by,
                        'updated_by' => $item->updated_by,
                    ];
                })
            );

            $res['total_page'] = $trn_update_gaji->lastPage();
            $res['current_page'] = $trn_update_gaji->currentPage();
            $res['data'] = $trn_update_gaji->items();
        }

        $this->jsonTrue($res);
    }

    public function update_salary_template()
    {
        $spreadsheet = new Spreadsheet();

        //### PCN #####
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Salary Update Header');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'tanggal_efektif harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet->setCellValue('A3', 'Contoh : nik 1001, deskripsi Kenaikan gaji, tanggal_efektif 2026-01-01, kode_template_gaji TG001 (isi data mulai baris 5). kode_template_gaji = kode template gaji karyawan');

        $sheet->getStyle('A1:A4')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row = [
            'nik',
            'deskripsi',
            'tanggal_efektif',
            'kode_template_gaji',
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col.'4', $r);
            $sheet->getStyle($col.'4')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        $sheet2 = new Worksheet($spreadsheet, 'Salary Update Detail');
        $spreadsheet->addSheet($sheet2);
        $spreadsheet->setActiveSheetIndexByName('Salary Update Detail');

        $sheet2->setCellValue('A1', 'Catatan :');
        $sheet2->setCellValue('A2', 'nik harus ada di sheet Salary Update Header');
        $sheet2->setCellValue('A3', 'prorate harus diisi dengan yes/no');
        $sheet2->setCellValue('A4', 'Contoh : nik 1001, kode_komponen_gaji I01, prorate yes, upah 5000000 (isi data mulai baris 6)');

        $sheet2->getStyle('A1:A4')->applyFromArray([
            'font' => [
                'bold' => true,
            ],
        ]);

        $row = [
            'nik',
            'kode_komponen_gaji',
            'prorate',
            'upah',
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet2->setCellValue($col.'5', $r);
            $sheet2->getStyle($col.'5')->applyFromArray([
                'font' => [
                    'bold' => true,
                ],
            ]);
            $col++;
        }

        $spreadsheet->setActiveSheetIndexByName('Salary Update Header');

        $writer = new Xlsx($spreadsheet);
        ob_start();
        // Storage::disk('public')->path('test.xlsx') untuk save di local dulu

        // php://output untuk dikirim ke api
        $writer->save('php://output');
        $excelContent = ob_get_clean();
        $base64ExcelContent = base64_encode($excelContent);

        $res['file'] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    public function update_salary_return(Request $request)
    {
        $input = $request->all();

        $filedata = base64_decode($input['file']);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Salary Update Header');
        if (! isset($sheet)) {
            $res['message'] = 'Salary Update Header sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $template = [
            'nik',
            'deskripsi',
            'tanggal_efektif',
            'kode_template_gaji',
        ];

        $results = [
            'salary_update_header' => [],
            'salary_update_detail' => [],
        ];

        //# Effective date of each NIK from the header, the detail rows are checked against the UMR on that date
        $tanggal_by_nik = [];

        if ($headers != $template) {
            $res['message'] = 'Salary Update Header Template is not valid';
            $this->jsonFalse($res);
        } else {
            foreach ($data as $index => $row) {

                $row = array_combine((array) $headers, $row);

                $error = [];

                if (isset($row['nik'])) {
                    $biodata = BiodataModel::where('nik', $row['nik'])->first();

                    if (! $biodata) {
                        $error[] = 'Biodata is not valid';
                    } elseif (($resigned_error = $this->salary_resigned_error($row['nik'])) !== null) {
                        $error[] = $resigned_error;
                    }
                } else {
                    $error[] = 'NIK must be inputted';
                }

                $tanggal_row = null;

                if (isset($row['tanggal_efektif'])) {
                    try {
                        $date = Carbon::parse($row['tanggal_efektif']);
                        $tanggal_row = $date->format('Y-m-d');
                        if (isset($row['nik'])) {
                            $tanggal_by_nik[$row['nik']] = $tanggal_row;
                        }
                    } catch (Throwable $e) {
                        $error[] = 'There is an error with the effective date';
                    }
                } else {
                    $error[] = 'Effective Date must be inputted';
                }

                $template_error = $this->template_gaji_error($row['nik'] ?? null, $tanggal_row, $row['kode_template_gaji'] ?? null);
                if (isset($template_error)) {
                    $error[] = $template_error;
                }

                $results['salary_update_header'][] = [
                    'nik' => $row['nik'],
                    'deskripsi' => $row['deskripsi'],
                    'tanggal_efektif' => $row['tanggal_efektif'],
                    'kode_template_gaji' => $row['kode_template_gaji'],
                    'error' => $error,
                ];

            }
        }

        $sheet = $spreadsheet->getSheetByName('Salary Update Detail');
        if (! isset($sheet)) {
            $res['message'] = 'Salary Update Detail sheet is not available';
            $this->jsonFalse($res);
        }

        $data = $sheet->toArray();
        $data = array_slice($data, 4);
        $headers = array_shift($data);

        $template = [
            'nik',
            'kode_komponen_gaji',
            'prorate',
            'upah',
        ];

        if ($headers != $template) {
            $res['message'] = 'Salary Update Detail Template is not valid';
            $this->jsonFalse($res);
        } else {
            foreach ($data as $index => $row) {
                $row = array_combine((array) $headers, $row);

                $error = [];

                if (isset($row['nik'])) {
                    $biodata = BiodataModel::where('nik', $row['nik'])->first();

                    if (! $biodata) {
                        $error[] = 'Biodata is not valid';
                    }
                } else {
                    $error[] = 'NIK must be inputted';
                }

                if (isset($row['kode_komponen_gaji'])) {
                    $row['kode_komponen_gaji'] = strtoupper($row['kode_komponen_gaji']);
                    $komponen_gaji = KomponenGajiModel::where('kode', $row['kode_komponen_gaji'])->first();

                    if (! $komponen_gaji) {
                        $error[] = 'Salary Component is not valid';
                    }
                } else {
                    $error[] = 'Salary Component must be inputted';
                }

                if (isset($row['prorate'])) {
                    if ($row['prorate'] != 'yes' && $row['prorate'] != 'no') {
                        $error[] = 'Prorate must be yes/no';
                    }
                } else {
                    $error[] = 'Prorate must be inputted';
                }

                if (! isset($row['upah'])) {
                    $error[] = 'Salary must be inputted';
                } else {
                    $umr_error = $this->umr_error_by_nik($row['kode_komponen_gaji'] ?? null, $row['nik'] ?? null, $tanggal_by_nik[$row['nik'] ?? ''] ?? null, $row['upah']);
                    if (isset($umr_error)) {
                        $error[] = $umr_error;
                    }
                }

                $results['salary_update_detail'][] = [
                    'nik' => $row['nik'],
                    'kode_komponen_gaji' => $row['kode_komponen_gaji'],
                    'prorate' => $row['prorate'] == 'yes' ? 1 : 0,
                    'upah' => $row['upah'],
                    'error' => $error,
                ];
            }
        }

        //# A file with only the headings (the untouched template) has nothing to save, refuse it here like the form variant does
        if (count($results['salary_update_header']) == 0) {
            $res['message'] = 'Salary update header must be inputted';
            $this->jsonFalse($res);
        }

        if (count($results['salary_update_detail']) == 0) {
            $res['message'] = 'Salary update detail must be inputted';
            $this->jsonFalse($res);
        }

        $this->jsonTrue($results);

    }

    //# Sama seperti update_salary_return, tapi data dari form (JSON) bukan dari excel
    public function update_salary_return_form(Request $request)
    {
        $input = $request->all();

        $data = $input['data'] ?? null;

        if (! is_array($data)) {
            $res['message'] = 'Salary update data must be inputted';
            $this->jsonFalse($res);
        }

        $detail = $data['detail'] ?? [];

        if (! is_array($detail) || count($detail) == 0) {
            $res['message'] = 'Salary update detail must be inputted';
            $this->jsonFalse($res);
        }

        $header_error = [];

        $row_nik = $data['nik'] ?? null;
        $row_tanggal_efektif = $data['tanggal_efektif'] ?? null;
        $biodata = null;
        $date = null;

        if (isset($row_nik) && $row_nik !== '') {
            $biodata = BiodataModel::where('nik', $row_nik)->first();

            if (! $biodata) {
                $header_error[] = 'Biodata is not valid';
            }
        } else {
            $header_error[] = 'NIK must be inputted';
        }

        if (isset($row_tanggal_efektif) && $row_tanggal_efektif !== '') {
            try {
                $date = Carbon::parse($row_tanggal_efektif)->format('Y-m-d');
            } catch (Throwable $e) {
                $header_error[] = 'There is an error with the effective date';
            }
        } else {
            $header_error[] = 'Effective Date must be inputted';
        }

        //# Upah sebelum update, dari template gaji yang berlaku pada tanggal_efektif
        $current_upah = isset($biodata)
            ? $this->current_salary_snapshot($row_nik, $date ?? Carbon::now()->format('Y-m-d'))['komponen']->map(fn ($item) => $item->upah)
            : collect();

        $result_detail = [];

        foreach ($detail as $row) {
            $error = [];

            $row_kode_komponen_gaji = $row['kode_komponen_gaji'] ?? null;
            $row_prorate = $row['prorate'] ?? null;
            $row_upah = $row['upah_after'] ?? $row['upah'] ?? null;

            $upah_before = isset($row_kode_komponen_gaji) ? ($current_upah[strtoupper($row_kode_komponen_gaji)] ?? null) : null;

            //# Upah sebelum dan sesudah sama-sama 0 (atau belum pernah ada), tidak perlu disimpan
            if (is_numeric($row_upah) && (float) ($upah_before ?? 0) == 0 && (float) $row_upah == 0) {
                continue;
            }

            $editable = 0;

            if (isset($row_kode_komponen_gaji) && $row_kode_komponen_gaji !== '') {
                $row_kode_komponen_gaji = strtoupper($row_kode_komponen_gaji);
                $komponen_gaji = KomponenGajiModel::where('kode', $row_kode_komponen_gaji)->first();

                //# Hanya komponen gaji dengan type Individual, Editable atau Tunjangan Prestasi yang boleh diubah
                $editable = isset($komponen_gaji) && in_array($komponen_gaji->type, KomponenGajiModel::UPDATE_SALARY_TYPES, true) ? 1 : 0;

                if (! $komponen_gaji) {
                    $error[] = 'Salary Component is not valid';
                } elseif (! $editable && ! (is_numeric($row_upah) && (float) ($upah_before ?? 0) == (float) $row_upah)) {
                    $error[] = 'Salary component type '.$komponen_gaji->type.' cannot be changed, only Individual, Editable or Tunjangan Prestasi';
                }
            } else {
                $error[] = 'Salary Component must be inputted';
            }

            //# Form bisa kirim yes/no atau 1/0
            if (isset($row_prorate) && $row_prorate !== '') {
                if (! in_array(strtolower((string) $row_prorate), ['yes', 'no', '1', '0'], true)) {
                    $error[] = 'Prorate must be yes/no';
                }
            } else {
                $error[] = 'Prorate must be inputted';
            }

            if (! isset($row_upah) || $row_upah === '') {
                $error[] = 'Salary must be inputted';
            } else {
                $umr_error = $this->umr_error_by_nik($row_kode_komponen_gaji, $row_nik, $date, $row_upah);
                if (isset($umr_error)) {
                    $error[] = $umr_error;
                }
            }

            $result_detail[] = [
                'kode_komponen_gaji' => $row_kode_komponen_gaji,
                'prorate' => in_array(strtolower((string) $row_prorate), ['yes', '1'], true) ? 1 : 0,
                'upah_before' => $upah_before,
                'upah_after' => $row_upah,
                'upah' => $row_upah,
                'editable' => $editable,
                'error' => $error,
            ];
        }

        $res['data'] = [
            'nik' => $row_nik,
            'nama' => $biodata->nama ?? ($data['nama'] ?? null),
            'deskripsi' => $data['deskripsi'] ?? null,
            'tanggal_efektif' => $date ?? $row_tanggal_efektif,
            'error' => $header_error,
            'detail' => $result_detail,
        ];

        $this->jsonTrue($res);
    }

    //# Components assigned by a salary template (mst_template_gaji_detail), keyed by kode_komponen_gaji. A component here may have no salary row yet
    private function template_komponen_gaji(?string $kode_template_gaji): Collection
    {
        if (! isset($kode_template_gaji)) {
            return collect();
        }

        return TemplateGajiDetailModel::with('komponen_gaji')->where('kode_template_gaji', $kode_template_gaji)->orderBy('id')->get()->keyBy('kode_komponen_gaji');
    }

    //# Salary by criteria (mst_kriteria_gaji) of an employee on $tanggal, [kode_komponen_gaji => rows of kode_komponen_gaji, upah, prorate]. A component can match more than one criteria
    private function upah_kriteria_karyawan(?BiodataModel $biodata, array $kode_komponen_gaji, string $tanggal): Collection
    {
        if (! isset($biodata) || count($kode_komponen_gaji) == 0) {
            return collect();
        }

        //# Employee data is matched by the key of each header's input_referensi, e.g. kode_lokasi_fisik, kode_tingkat_jabatan
        return collect(KriteriaGajiModel::upah_by_kriteria($kode_komponen_gaji, [
            'kode_tingkat_jabatan' => $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan ?? null,
            'kode_lokasi_fisik' => $biodata->riwayat_posisi->trn_posisi->trn_department->kode_lokasi ?? null,
            'kode_lokasi_payroll' => $biodata->riwayat_detail_perusahaan_one?->detail_perusahaan?->kode_lokasi,
            'kode_tipe_karyawan' => $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan ?? null,
        ], $tanggal))->groupBy('kode_komponen_gaji');
    }

    //# Sama seperti hitung_gaji: gaji yang berlaku adalah satu grup trn_komponen_gaji dengan tanggal_efektif terakhir <= $date
    private function current_salary_snapshot($nik, $date)
    {
        $trn_template_gaji = TrnTemplateGajiModel::with([
            'trn_komponen_gaji' => function ($query) use ($date) {
                $query->with('komponen_gaji')->where('tanggal_efektif', '<=', $date);
            },
        ])->where('nik', $nik)->where('tanggal_efektif', '<=', $date)->orderBy('tanggal_efektif', 'desc')->orderBy('id', 'desc')->first();

        $komponen = collect();

        if (isset($trn_template_gaji)) {
            $latest = $trn_template_gaji->trn_komponen_gaji->sortByDesc('tanggal_efektif')->groupBy('tanggal_efektif')->first();

            //# Kalau ada kode komponen dobel di tanggal yang sama, ambil id terakhir
            $komponen = isset($latest) ? $latest->sortByDesc('id')->keyBy('kode_komponen_gaji') : collect();
        }

        return [
            'template' => $trn_template_gaji,
            'komponen' => $komponen,
        ];
    }

    //# Sama seperti save_update_salary, tapi untuk 1 karyawan dari update_salary_return_form
    public function save_update_salary_form(Request $request): void
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $data = $input['data'] ?? null;

        if (! is_array($data)) {
            $res['message'] = 'Salary update data must be inputted';
            $this->jsonFalse($res);
        }

        $validated = $this->validate_update_salary_form($data);

        if (count($validated['error']) > 0) {
            $res['message'] = 'Salary update data is not valid';
            $res['error'] = $validated['error'];
            $this->jsonFalse($res);
        }

        //# Saved as Pending: the salary (trn_komponen_gaji) is only written when the update is approved, see approve_update_salary
        try {
            DB::beginTransaction();

            $trn_update_salary = new TrnUpdateGajiModel();
            $trn_update_salary->nik = $validated['nik'];
            $trn_update_salary->deskripsi = $data['deskripsi'] ?? null;
            $trn_update_salary->tanggal_efektif = $validated['tanggal_efektif'];
            $trn_update_salary->created_by = $nik;
            $trn_update_salary->updated_by = $nik;
            $trn_update_salary->save();

            $this->save_update_salary_detail($trn_update_salary, $validated['changes'], $nik);

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();

            $res['message'] = 'There is an error saving Salary Update';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Sucessfully save salary update';
        $res['id'] = $trn_update_salary->id;
        $this->jsonTrue($res);
    }

    public function save_update_salary(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        //### Validation (from update_salary_return) ####

        $error = [];
        $salary_update_header = $input['salary_update_header'] ?? [];
        $salary_update_detail = $input['salary_update_detail'] ?? [];

        if (! is_array($salary_update_header) || count($salary_update_header) == 0) {
            $error[] = 'Salary update header must be inputted';
            $salary_update_header = [];
        }

        if (! is_array($salary_update_detail) || count($salary_update_detail) == 0) {
            $error[] = 'Salary update detail must be inputted';
            $salary_update_detail = [];
        }

        $header_niks = [];
        $tanggal_by_nik = [];
        foreach ($salary_update_header as $index => $suh) {
            $row_label = 'Header row '.($index + 1).': ';

            if (isset($suh['nik']) && $suh['nik'] !== '') {
                if (! BiodataModel::where('nik', $suh['nik'])->exists()) {
                    $error[] = $row_label.'Biodata is not valid';
                } elseif (($resigned_error = $this->salary_resigned_error($suh['nik'])) !== null) {
                    $error[] = $row_label.$resigned_error;
                }
                $header_niks[] = $suh['nik'];
            } else {
                $error[] = $row_label.'NIK must be inputted';
            }

            if (isset($suh['tanggal_efektif']) && $suh['tanggal_efektif'] !== '') {
                $tanggal_efektif = $this->normalizeDate($suh['tanggal_efektif'], $date_reason);
                if ($tanggal_efektif === false) {
                    $error[] = $row_label.'Effective date has wrong format: '.$date_reason;
                } else {
                    $salary_update_header[$index]['tanggal_efektif'] = $tanggal_efektif;
                    if (isset($suh['nik']) && $suh['nik'] !== '') {
                        $tanggal_by_nik[$suh['nik']] = $tanggal_efektif;
                    }

                    //# A salary update is refused when the salary of its month (or a later month) is already posted or paid
                    if (isset($suh['nik']) && $suh['nik'] !== '' && TrnGajiFinalModel::sudahDikunci((string) $suh['nik'], $tanggal_efektif)) {
                        $error[] = $row_label.'Salary has been posted or paid, salary update cannot be saved';
                    }
                }
            } else {
                $error[] = $row_label.'Effective Date must be inputted';
            }

            $template_error = $this->template_gaji_error($suh['nik'] ?? null, $tanggal_by_nik[$suh['nik'] ?? ''] ?? null, $suh['kode_template_gaji'] ?? null);
            if (isset($template_error)) {
                $error[] = $row_label.$template_error;
            }
        }

        foreach ($salary_update_detail as $index => $sud) {
            $row_label = 'Detail row '.($index + 1).': ';

            if (isset($sud['nik']) && $sud['nik'] !== '') {
                if (! in_array($sud['nik'], $header_niks)) {
                    $error[] = $row_label.'NIK is not in salary update header';
                }
            } else {
                $error[] = $row_label.'NIK must be inputted';
            }

            if (isset($sud['kode_komponen_gaji']) && $sud['kode_komponen_gaji'] !== '') {
                $kode_komponen_gaji = strtoupper($sud['kode_komponen_gaji']);
                if (! KomponenGajiModel::where('kode', $kode_komponen_gaji)->exists()) {
                    $error[] = $row_label.'Salary Component is not valid';
                } else {
                    $salary_update_detail[$index]['kode_komponen_gaji'] = $kode_komponen_gaji;
                }
            } else {
                $error[] = $row_label.'Salary Component must be inputted';
            }

            if (isset($sud['prorate']) && $sud['prorate'] !== '') {
                if (! in_array((string) $sud['prorate'], ['0', '1'], true)) {
                    $error[] = $row_label.'Prorate must be 1/0';
                }
            } else {
                $error[] = $row_label.'Prorate must be inputted';
            }

            if (! isset($sud['upah']) || $sud['upah'] === '') {
                $error[] = $row_label.'Salary must be inputted';
            } else {
                $umr_error = $this->umr_error_by_nik($salary_update_detail[$index]['kode_komponen_gaji'] ?? null, $sud['nik'] ?? null, $tanggal_by_nik[$sud['nik'] ?? ''] ?? null, $sud['upah']);
                if (isset($umr_error)) {
                    $error[] = $row_label.$umr_error;
                }
            }
        }

        if (count($error) > 0) {
            $res['message'] = 'Salary update data is not valid';
            $res['error'] = $error;
            $this->jsonFalse($res);
        }

        //### Validation (from update_salary_return) ####

        //# Saved as Pending: the salary (trn_komponen_gaji) is only written when each update is approved, see approve_update_salary
        try {

            DB::beginTransaction();

            foreach ($salary_update_header as $suh) {
                $trn_update_salary = new TrnUpdateGajiModel();

                $trn_update_salary->nik = $suh['nik'];
                $trn_update_salary->deskripsi = $suh['deskripsi'] ?? null;
                $trn_update_salary->tanggal_efektif = $suh['tanggal_efektif'];
                $trn_update_salary->created_by = $nik;
                $trn_update_salary->updated_by = $nik;
                $trn_update_salary->save();

                $snapshot = $this->current_salary_snapshot($suh['nik'], $suh['tanggal_efektif']);

                foreach ($salary_update_detail as $sud) {
                    if ($sud['nik'] != $suh['nik']) {
                        continue;
                    }

                    //# Upah sebelum dan sesudah sama-sama 0 (atau belum pernah ada), tidak perlu disimpan
                    $before = $snapshot['komponen']->get($sud['kode_komponen_gaji']);

                    if ((float) ($before->upah ?? 0) == 0 && (float) $sud['upah'] == 0) {
                        continue;
                    }

                    $trn_update_salary_detail = new TrnUpdateGajiDetailModel();
                    $trn_update_salary_detail->id_trn_personal_salary = $trn_update_salary->id;
                    $trn_update_salary_detail->kode_komponen_gaji = $sud['kode_komponen_gaji'];
                    $trn_update_salary_detail->prorate = $sud['prorate'];
                    $trn_update_salary_detail->upah = $sud['upah'];
                    $trn_update_salary_detail->created_by = $nik;
                    $trn_update_salary_detail->updated_by = $nik;
                    $trn_update_salary_detail->save();
                }
            }

            DB::commit();
        } catch (Throwable $e) {
            Log::info($e);
            DB::rollBack();

            $res['message'] = 'There is an error saving Salary Update';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Sucessfully save salary update';
        $this->jsonTrue($res);

    }

    //# Validation of one salary update from the form, used by save_update_salary_form and edit_update_salary
    //# Returns the errors and, when valid, the NIK, the effective date and the components that change (before = the current salary)
    private function validate_update_salary_form(array $data): array
    {
        $error = [];
        $detail = $data['detail'] ?? [];
        $target_nik = $data['nik'] ?? null;
        $tanggal_efektif = null;
        $biodata = null;

        if (! is_array($detail) || count($detail) == 0) {
            $error[] = 'Salary update detail must be inputted';
            $detail = [];
        }

        if (isset($target_nik) && $target_nik !== '') {
            $biodata = BiodataModel::where('nik', $target_nik)->first();

            if (! isset($biodata)) {
                $error[] = 'Biodata is not valid';
            } elseif (($resigned_error = $this->salary_resigned_error($target_nik)) !== null) {
                $error[] = $resigned_error;
            }
        } else {
            $error[] = 'NIK must be inputted';
        }

        if (isset($data['tanggal_efektif']) && $data['tanggal_efektif'] !== '') {
            $tanggal_efektif = $this->normalizeDate($data['tanggal_efektif'], $date_reason);
            if ($tanggal_efektif === false) {
                $error[] = 'Effective date has wrong format: '.$date_reason;
                $tanggal_efektif = null;
            }
        } else {
            $error[] = 'Effective Date must be inputted';
        }

        $snapshot = isset($biodata) && isset($tanggal_efektif) ? $this->current_salary_snapshot($target_nik, $tanggal_efektif) : null;

        if (isset($snapshot)) {
            if (! isset($snapshot['template'])) {
                $error[] = 'Employee salary template not found';
            } elseif ($snapshot['komponen']->isEmpty()) {
                $error[] = 'Employee has no current salary';
            } elseif ($snapshot['komponen']->first()->tanggal_efektif == $tanggal_efektif) {
                $error[] = 'Salary update on '.$tanggal_efektif.' already exists';
            }
        }

        //# A salary update is refused when the salary of its month (or a later month) is already posted or paid
        if (isset($biodata) && isset($tanggal_efektif) && TrnGajiFinalModel::sudahDikunci((string) $target_nik, $tanggal_efektif)) {
            $error[] = 'Salary has been posted or paid, salary update cannot be saved';
        }

        $changes = [];

        foreach ($detail as $index => $row) {
            $row_label = 'Detail row '.($index + 1).': ';

            $kode_komponen_gaji = isset($row['kode_komponen_gaji']) && $row['kode_komponen_gaji'] !== '' ? strtoupper($row['kode_komponen_gaji']) : null;
            $prorate = isset($row['prorate']) ? strtolower((string) $row['prorate']) : '';
            $upah = $row['upah_after'] ?? $row['upah'] ?? null;

            $komponen_gaji = isset($kode_komponen_gaji) ? KomponenGajiModel::where('kode', $kode_komponen_gaji)->first() : null;
            $before = isset($snapshot) && isset($kode_komponen_gaji) ? $snapshot['komponen']->get($kode_komponen_gaji) : null;

            if (isset($kode_komponen_gaji)) {
                if (! isset($komponen_gaji)) {
                    $error[] = $row_label.'Salary Component is not valid';
                } elseif (isset($changes[$kode_komponen_gaji])) {
                    $error[] = $row_label.'Salary Component '.$kode_komponen_gaji.' is inputted more than once';
                } elseif (! in_array($komponen_gaji->type, KomponenGajiModel::UPDATE_SALARY_TYPES, true)) {
                    //# Form kirim semua komponen, yang bukan Individual/Editable/Tunjangan Prestasi dan tidak berubah tidak perlu disimpan
                    if (is_numeric($upah) && (float) ($before->upah ?? 0) == (float) $upah) {
                        continue;
                    }

                    $error[] = $row_label.'Salary component type '.$komponen_gaji->type.' cannot be changed, only Individual, Editable or Tunjangan Prestasi';
                }
            } else {
                $error[] = $row_label.'Salary Component must be inputted';
            }

            if ($prorate === '') {
                $error[] = $row_label.'Prorate must be inputted';
            } elseif (! in_array($prorate, ['yes', 'no', '1', '0'], true)) {
                $error[] = $row_label.'Prorate must be yes/no';
            }

            if (! isset($upah) || $upah === '') {
                $error[] = $row_label.'Salary must be inputted';
            } elseif (! is_numeric($upah) || $upah < 0) {
                $error[] = $row_label.'Salary must be a positive number';
            } else {
                $umr_error = $this->umr_error_by_nik($kode_komponen_gaji, $target_nik, $tanggal_efektif, $upah);
                if (isset($umr_error)) {
                    $error[] = $row_label.$umr_error;
                }
            }

            if (! isset($kode_komponen_gaji) || ! is_numeric($upah)) {
                continue;
            }

            //# Upah sebelum dan sesudah sama-sama 0 (atau belum pernah ada), tidak perlu disimpan
            if ((float) ($before->upah ?? 0) == 0 && (float) $upah == 0) {
                continue;
            }

            $changes[$kode_komponen_gaji] = [
                'kode_komponen_gaji' => $kode_komponen_gaji,
                'prorate' => in_array($prorate, ['yes', '1'], true) ? 1 : 0,
                'upah' => $upah,
            ];
        }

        if (count($error) == 0 && count($changes) == 0) {
            $error[] = 'There are no salary changes to save';
        }

        return [
            'error' => $error,
            'nik' => $target_nik,
            'tanggal_efektif' => $tanggal_efektif,
            'changes' => $changes,
        ];
    }

    //# Detail rows of a Pending salary update: only the components that change
    private function save_update_salary_detail(TrnUpdateGajiModel $update, array $changes, mixed $nik): void
    {
        foreach ($changes as $change) {
            $trn_update_salary_detail = new TrnUpdateGajiDetailModel();
            $trn_update_salary_detail->id_trn_personal_salary = $update->id;
            $trn_update_salary_detail->kode_komponen_gaji = $change['kode_komponen_gaji'];
            $trn_update_salary_detail->prorate = $change['prorate'];
            $trn_update_salary_detail->upah = $change['upah'];
            $trn_update_salary_detail->created_by = $nik;
            $trn_update_salary_detail->updated_by = $nik;
            $trn_update_salary_detail->save();
        }
    }

    //# Pending (no approved_at, no rejected_at), Approved or Rejected, from the columns of trn_update_gaji
    private function update_salary_status(TrnUpdateGajiModel $update): string
    {
        $approved_raw = $update->getRawOriginal('approved_at');
        $rejected_raw = $update->getRawOriginal('rejected_at');

        if (isset($approved_raw) && $approved_raw != '0000-00-00 00:00:00') {
            return 'Approved';
        }

        if (isset($rejected_raw) && $rejected_raw != '0000-00-00 00:00:00') {
            return 'Rejected';
        }

        return 'Pending';
    }

    //# The salary of the month of the effective date (or a later month) is already posted or paid
    private function update_salary_locked(TrnUpdateGajiModel $update): bool
    {
        return TrnGajiFinalModel::sudahDikunci((string) $update->nik, Carbon::parse($update->tanggal_efektif)->format('Y-m-d'));
    }

    //# Salary update with its detail by id, or the "not found" answer
    private function find_update_salary(mixed $id): TrnUpdateGajiModel
    {
        $update = is_numeric($id) ? TrnUpdateGajiModel::with('detail')->where('id', $id)->first() : null;

        if (! isset($update)) {
            $res['message'] = 'Salary update not found';
            $this->jsonFalse($res);
        }

        /** @var TrnUpdateGajiModel $update */
        return $update;
    }

    //# Next salary letter number of this month and company, e.g. 2026/11/ANJAS/000001, or 2026/11/PCN/ANJAS/000001 with $jenis = 'PCN'
    //# The latest number is read with a lock inside the approve transaction, so two approvals never get the same number
    private function generate_nomor_surat_gaji(string $inisial, ?string $jenis = null): string
    {
        $header = Carbon::now()->format('Y/m').'/'.(isset($jenis) ? $jenis.'/' : '').$inisial.'/';

        /** @var ?TrnKomponenGajiModel $last */
        $last = TrnKomponenGajiModel::where('nomor_surat', 'LIKE', $header.'%')->orderBy('nomor_surat', 'desc')->lockForUpdate()->first();
        $next = isset($last) ? ((int) substr($last->nomor_surat, strlen($header))) + 1 : 1;

        return $header.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    //# Writes the salary of an approved update into trn_komponen_gaji (what payroll reads). Call inside a payroll_2026 transaction
    //# hitung_gaji pakai satu grup tanggal_efektif terakhir, jadi komponen yang tidak diubah ikut di-carryover ke tanggal_efektif baru
    private function write_update_salary_komponen(TrnUpdateGajiModel $update, BiodataModel $biodata, array $snapshot, string $nomor_surat, mixed $nik): void
    {
        $tanggal_efektif = Carbon::parse($update->tanggal_efektif)->format('Y-m-d');
        $trn_template_gaji = $snapshot['template'];
        $current_komponen = $snapshot['komponen'];
        $changes = $update->detail->keyBy('kode_komponen_gaji');

        //# Employee data is matched by the key of each header's input_referensi, e.g. kode_lokasi_fisik, kode_tingkat_jabatan
        $kode_komponen_kriteria = KriteriaGajiModel::where('aktif', 1)->pluck('kode_komponen_gaji')->unique()->toArray();
        $salary_criteria = collect(KriteriaGajiModel::upah_by_kriteria($kode_komponen_kriteria, [
            'kode_tingkat_jabatan' => $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan ?? null,
            'kode_lokasi_fisik' => $biodata->riwayat_posisi->trn_posisi->trn_department->kode_lokasi ?? null,
            'kode_lokasi_payroll' => $biodata->riwayat_detail_perusahaan_one?->detail_perusahaan?->kode_lokasi,
            'kode_tipe_karyawan' => $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan ?? null,
        ], $tanggal_efektif));

        $kode_komponen_gaji_all = $current_komponen->keys()->merge($changes->keys())->unique();

        foreach ($kode_komponen_gaji_all as $kode_komponen_gaji) {
            $before = $current_komponen->get($kode_komponen_gaji);
            $change = $changes->get($kode_komponen_gaji);

            $trn_komponen_gaji = new TrnKomponenGajiModel();
            $trn_komponen_gaji->nomor_surat = $nomor_surat;
            $trn_komponen_gaji->id_trn_template_gaji = $trn_template_gaji->id;
            $trn_komponen_gaji->kode_komponen_gaji = $kode_komponen_gaji;
            $trn_komponen_gaji->tanggal_efektif = $tanggal_efektif;
            $trn_komponen_gaji->deskripsi = $update->deskripsi;
            $trn_komponen_gaji->upah = isset($change) ? $change->upah : $before->upah;
            $trn_komponen_gaji->sk_gaji = $before->sk_gaji ?? 1;
            $trn_komponen_gaji->prorate = isset($change) ? $change->prorate : $before->prorate;
            $trn_komponen_gaji->created_by = $nik;
            $trn_komponen_gaji->updated_by = $nik;
            $trn_komponen_gaji->save();

            if (! isset($change)) {
                continue;
            }

            $old_upah = $before->upah ?? '-';

            if ($old_upah === '-' || (float) $old_upah != (float) $change->upah) {
                TrnCNBDiaryModel::insert_trn_cnb_diary(
                    $update->nik,
                    class_basename($trn_komponen_gaji),
                    $old_upah,
                    $change->upah,
                    $update->deskripsi
                );
            }

            //# Upah yang diinput berbeda dari standar mst_kriteria_gaji (individual salary)
            $kriteria_gaji = $salary_criteria->firstWhere('kode_komponen_gaji', $kode_komponen_gaji);

            if (isset($kriteria_gaji) && ((float) $kriteria_gaji['upah'] != (float) $change->upah)) {
                TrnCNBDiaryModel::insert_trn_cnb_diary(
                    $update->nik,
                    class_basename($trn_komponen_gaji),
                    $kriteria_gaji['upah'],
                    $change->upah,
                    'Upah komponen gaji '.$kode_komponen_gaji.' differs from kriteria gaji'
                );
            }
        }
    }

    //# Pending -> Approved: makes the salary letter number and writes the salary that payroll reads
    public function approve_update_salary(Request $request): void
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $update = $this->find_update_salary($input['id'] ?? null);

        if ($this->update_salary_status($update) !== 'Pending') {
            $res['message'] = 'Only pending salary update can be approved';
            $this->jsonFalse($res);
        }

        if ($update->detail->isEmpty()) {
            $res['message'] = 'Salary update has no detail';
            $this->jsonFalse($res);
        }

        if ($this->update_salary_locked($update)) {
            $res['message'] = 'Salary has been posted or paid, salary update cannot be approved';
            $this->jsonFalse($res);
        }

        $tanggal_efektif = Carbon::parse($update->tanggal_efektif)->format('Y-m-d');
        $snapshot = $this->current_salary_snapshot($update->nik, $tanggal_efektif);

        $error = null;
        if (! isset($snapshot['template'])) {
            $error = 'Employee salary template not found';
        } elseif ($snapshot['komponen']->isEmpty()) {
            $error = 'Employee has no current salary';
        } elseif (Carbon::parse($snapshot['komponen']->first()->tanggal_efektif)->format('Y-m-d') == $tanggal_efektif) {
            $error = 'Salary update on '.$tanggal_efektif.' already exists';
        }

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan_one.detail_perusahaan.perusahaan',
            'riwayat_tingkat_jabatan',
            'riwayat_tipe_karyawan',
            'riwayat_posisi.trn_posisi.trn_department',
        ])->where('nik', $update->nik)->first();

        $inisial = $biodata?->riwayat_detail_perusahaan_one?->detail_perusahaan?->perusahaan?->inisial;

        if (! isset($error) && ! isset($biodata)) {
            $error = 'Biodata is not valid';
        } elseif (! isset($error) && (! isset($inisial) || trim($inisial) === '')) {
            $error = 'Company initial not found';
        }

        //# The employee may have resigned, or the UMR may have changed, since this update was saved as Pending
        if (! isset($error)) {
            $error = $this->salary_resigned_error($update->nik);
        }

        if (! isset($error)) {
            foreach ($update->detail as $detail_row) {
                $umr_error = $this->umr_error_by_nik($detail_row->kode_komponen_gaji, $update->nik, $tanggal_efektif, $detail_row->upah);
                if (isset($umr_error)) {
                    $error = $umr_error;
                    break;
                }
            }
        }

        if (isset($error)) {
            $res['message'] = $error;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $nomor_surat = $this->generate_nomor_surat_gaji(trim($inisial));

            $this->write_update_salary_komponen($update, $biodata, $snapshot, $nomor_surat, $nik);

            $update->nomor_surat = $nomor_surat;
            $update->approved_at = Carbon::now();
            $update->approved_by = $nik;
            $update->updated_by = $nik;
            $update->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();

            $res['message'] = 'There is an error approving Salary Update';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully approved salary update';
        $res['nomor_surat'] = $nomor_surat;
        $this->jsonTrue($res);
    }

    //# Approved -> Pending: removes the salary rows this update wrote (found by its letter number), so it can be edited or deleted again
    public function unapprove_update_salary(Request $request): void
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $update = $this->find_update_salary($input['id'] ?? null);

        if ($this->update_salary_status($update) !== 'Approved') {
            $res['message'] = 'Only approved salary update can be unapproved';
            $this->jsonFalse($res);
        }

        //# Approved before the letter number was saved here: its salary rows cannot be told apart from the older ones
        if (! isset($update->nomor_surat) || $update->nomor_surat === '') {
            $res['message'] = 'Salary update approved before numbering cannot be unapproved';
            $this->jsonFalse($res);
        }

        if ($this->update_salary_locked($update)) {
            $res['message'] = 'Salary has been posted or paid, salary update cannot be unapproved';
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $template_ids = TrnTemplateGajiModel::where('nik', $update->nik)->pluck('id');
            $deleted = TrnKomponenGajiModel::whereIn('id_trn_template_gaji', $template_ids)
                ->where('nomor_surat', $update->nomor_surat)
                ->where('tanggal_efektif', Carbon::parse($update->tanggal_efektif)->format('Y-m-d'))
                ->delete();

            if ($deleted == 0) {
                DB::rollBack();
                $res['message'] = 'Salary of this update is not found';
                $this->jsonFalse($res);
            }

            $update->nomor_surat = null;
            $update->approved_at = null;
            $update->approved_by = null;
            $update->updated_by = $nik;
            $update->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();

            $res['message'] = 'There is an error unapproving Salary Update';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully unapproved salary update';
        $this->jsonTrue($res);
    }

    //# Edit a Pending salary update (same data as save_update_salary_form plus id; the NIK cannot change)
    public function edit_update_salary(Request $request): void
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $update = $this->find_update_salary($input['id'] ?? null);

        if ($this->update_salary_status($update) !== 'Pending') {
            $res['message'] = 'Only pending salary update can be edited';
            $this->jsonFalse($res);
        }

        $data = $input['data'] ?? null;

        if (! is_array($data)) {
            $res['message'] = 'Salary update data must be inputted';
            $this->jsonFalse($res);
        }

        $data['nik'] = $update->nik;
        $validated = $this->validate_update_salary_form($data);

        if (count($validated['error']) > 0) {
            $res['message'] = 'Salary update data is not valid';
            $res['error'] = $validated['error'];
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $update->deskripsi = $data['deskripsi'] ?? null;
            $update->tanggal_efektif = $validated['tanggal_efektif'];
            $update->updated_by = $nik;
            $update->save();

            TrnUpdateGajiDetailModel::where('id_trn_personal_salary', $update->id)->delete();
            $this->save_update_salary_detail($update, $validated['changes'], $nik);

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();

            $res['message'] = 'There is an error editing Salary Update';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully edited salary update';
        $this->jsonTrue($res);
    }

    //# Delete a salary update that is not approved (its salary was never written, so payroll is not touched)
    public function delete_update_salary(Request $request): void
    {
        $input = $request->all();

        $update = $this->find_update_salary($input['id'] ?? null);

        if ($this->update_salary_status($update) === 'Approved') {
            $res['message'] = 'Approved salary update cannot be deleted, unapprove it first';
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            TrnUpdateGajiDetailModel::where('id_trn_personal_salary', $update->id)->delete();
            $update->delete();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();

            $res['message'] = 'There is an error deleting Salary Update';
            $this->jsonFalse($res);
        }

        $res['message'] = 'Successfully deleted salary update';
        $this->jsonTrue($res);
    }

    public function user_employee_data(string $nik)
    {
        $biodata = BiodataModel::find($nik);

        if (! $biodata) {
            $res['message'] = 'Empoyee with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        $today = now()->toDateString();

        // Ambil 1 row trn_riwayat_tipe_karyawan yang sedang berlaku, atau yang terakhir berlaku (untuk karyawan resign/inactive)
        $riwayatTipeKaryawan = TrnRiwayatTipeKaryawanModel::where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        if (! $riwayatTipeKaryawan) {
            $res['message'] = 'Data not found';

            return $this->jsonFalse($res);
        }

        $diffToNow = function (?Carbon $date) {
            if (! $date) {
                return null;
            }
            $years = $date->diffInYears(now());
            $months = $date->copy()->addYears($years)->diffInMonths(now());

            return (int) $years.' Years '.(int) $months.' Months';
        };

        $riwayatJabatan = TrnRiwayatTingkatJabatanModel::with('tingkat_jabatan')
            ->where('nik', $nik)
            ->orderBy('tanggal_awal', 'asc')
            ->get();

        $firstJabatan = $riwayatJabatan->first();
        $lastJabatan = $riwayatJabatan->last();

        $joinDateEmp = null;
        if ($firstJabatan) {
            $rawJoin = $firstJabatan->getRawOriginal('tanggal_awal');
            $joinDateEmp = ($firstJabatan->tanggal_awal && $rawJoin != '0000-00-00')
                ? Carbon::parse($firstJabatan->tanggal_awal) : null;
        }

        $startDateEmp = null;
        $kodeTingkatJabatan = null;
        $namaTingkatJabatan = null;
        if ($lastJabatan) {
            $rawStart = $lastJabatan->getRawOriginal('tanggal_awal');
            $startDateEmp = ($lastJabatan->tanggal_awal && $rawStart != '0000-00-00')
                ? Carbon::parse($lastJabatan->tanggal_awal) : null;
            $kodeTingkatJabatan = $lastJabatan->kode_tingkat_jabatan;
            $namaTingkatJabatan = $lastJabatan->tingkat_jabatan?->nama;
        }

        $ptkpAktif = TrnPTKPModel::where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->orderBy('tanggal_awal', 'asc')
            ->get()
            ->last();

        $bpjsTk = TrnBPJSTKModel::where('nik', $nik)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>', $today);
            })
            ->orderBy('tanggal_membership', 'desc')
            ->first();

        $bpjsKes = TrnBPJSKesModel::where('nik', $nik)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>', $today);
            })
            ->orderBy('tanggal_membership', 'desc')
            ->first();

        $employeeData = [
            'kode_tingkat_jabatan' => $kodeTingkatJabatan,
            'nama_tingkat_jabatan' => $namaTingkatJabatan,
            'nomor_npwp' => $biodata->nomor_npwp,
            'kode_tipe_ptkp' => $ptkpAktif?->kode_tipe_ptkp,
            'start_date' => $startDateEmp?->format('Y-m-d'),
            'join_date' => $joinDateEmp?->format('Y-m-d'),
            'service_period' => $diffToNow($startDateEmp),
            'service_join' => $diffToNow($joinDateEmp),
            'BPJS_TK' => $bpjsTk?->nomor_member,
            'BPJS_Kes' => $bpjsKes?->nomor_member,
        ];

        $riwayatPosisiAll = TrnRiwayatPosisiModel::with('trn_posisi.posisi', 'trn_posisi.trn_department.department', 'trn_posisi.trn_department.lokasi')
            ->where('nik', $nik)
            ->orderBy('tanggal_awal', 'asc')
            ->get();

        $riwayatDetailPerusahaanAll = TrnRiwayatDetailPerusahaanModel::with('detail_perusahaan.perusahaan', 'detail_perusahaan.lokasi')
            ->where('nik', $nik)
            ->orderBy('tanggal_awal', 'asc')
            ->get();

        $riwayatTipeKaryawanAll = TrnRiwayatTipeKaryawanModel::with('tipe_karyawan')
            ->where('nik', $nik)
            ->orderBy('tanggal_awal', 'asc')
            ->get();

        // Ambil record yang berlaku pada tanggal tertentu (as-of), dari koleksi yang sudah di-sort ascending
        $findAsOf = function ($collection, ?Carbon $anchorDate) {
            if (! $anchorDate) {
                return null;
            }

            $match = null;
            foreach ($collection as $item) {
                $rawAwal = $item->getRawOriginal('tanggal_awal');
                $itemAwal = ($item->tanggal_awal && $rawAwal != '0000-00-00') ? Carbon::parse($item->tanggal_awal) : null;
                if ($itemAwal && $itemAwal->lte($anchorDate)) {
                    $match = $item;
                }
            }

            return $match;
        };

        $jobHistory = $riwayatJabatan->map(function ($row) use ($riwayatPosisiAll, $riwayatDetailPerusahaanAll, $riwayatTipeKaryawanAll, $findAsOf) {
            $rawAwal = $row->getRawOriginal('tanggal_awal');
            $rawAkhir = $row->getRawOriginal('tanggal_akhir');
            $tglAwal = ($row->tanggal_awal && $rawAwal != '0000-00-00') ? Carbon::parse($row->tanggal_awal) : null;
            $tglAkhir = ($row->tanggal_akhir && $rawAkhir != '0000-00-00') ? Carbon::parse($row->tanggal_akhir) : null;

            $posisiAsOf = $findAsOf($riwayatPosisiAll, $tglAwal);
            $detailPerusahaanAsOf = $findAsOf($riwayatDetailPerusahaanAll, $tglAwal);
            $tipeKaryawanAsOf = $findAsOf($riwayatTipeKaryawanAll, $tglAwal);

            $posisiData = $posisiAsOf?->trn_posisi?->posisi;
            $departmentData = $posisiAsOf?->trn_posisi?->trn_department?->department;
            $detailPerusahaanData = $detailPerusahaanAsOf?->detail_perusahaan;
            //# Same as get_personal_data_center: lokasi payroll from detail perusahaan, lokasi fisik from the department of the posisi
            $lokasiPayroll = $detailPerusahaanData?->lokasi;
            $lokasiFisik = $posisiAsOf?->trn_posisi?->trn_department?->lokasi;

            return [
                'nama_posisi' => $posisiData?->nama,
                'kode_posisi' => $posisiAsOf?->trn_posisi?->kode_posisi,
                'kode_department' => $departmentData?->kode,
                'nama_department' => $departmentData?->nama,
                //# kode_lokasi / nama_lokasi are kept for the current frontend, they are the lokasi payroll
                'kode_lokasi_payroll' => $lokasiPayroll?->kode,
                'nama_lokasi_payroll' => $lokasiPayroll?->nama,
                'kode_lokasi_fisik' => $lokasiFisik?->kode,
                'nama_lokasi_fisik' => $lokasiFisik?->nama,
                'employee_type' => $tipeKaryawanAsOf?->tipe_karyawan?->nama,
                'tanggal_awal' => $tglAwal?->format('Y-m-d'),
                'tanggal_akhir' => $tglAkhir?->format('Y-m-d'),
                'kode_perusahaan' => $detailPerusahaanData?->perusahaan?->kode,
                'nama_perusahaan' => $detailPerusahaanData?->perusahaan?->nama,
                'kode_tingkat_jabatan' => $row->kode_tingkat_jabatan,
                'nama_tingkat_jabatan' => $row->tingkat_jabatan?->nama,
            ];
        })->values()->toArray();

        $res['data'] = [
            'employee_data' => $employeeData,
            'job_history' => $jobHistory,
        ];

        return $this->jsonTrue($res);
    }

    //# Detail of one posted PCN of [nik], opened from a pcn_history row of employee_workforce.
    //# attribute = the PCN Attribute panel, movement = company / position / level / type the PCN moved to.
    //# A PCN of another employee, or one that is open or canceled, is not found
    public function user_pcn_detail(string $nik, string $id)
    {
        $biodata = BiodataModel::find($nik);
        if (! $biodata) {
            $res['message'] = 'Employee data with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        /** @var ?TrnPCNModel $item */
        $item = $this->query_pcn_posted($nik)->with([
            'detail_perusahaan.perusahaan',
            'detail_perusahaan.lokasi',
            'posisi.posisi',
            'posisi.trn_department.department',
            'posisi.trn_department.lokasi',
            'tingkat_jabatan',
            'tipe_karyawan',
            'approved_biodata',
            'created_biodata',
        ])->where('id', $id)->first();
        if (! $item) {
            $res['message'] = 'PCN not found';

            return $this->jsonFalse($res);
        }

        $detail_perusahaan = $item->detail_perusahaan;
        $trn_department = $item->posisi?->trn_department;

        $res['attribute'] = [
            'id' => (string) $item->id,
            'no_pcn' => $item->no_pcn,
            'nik' => $nik,
            'nama' => $biodata->nama,
            'created_at' => isset($item->created_at) ? Carbon::parse($item->created_at)->format('Y-m-d H:i:s') : null,
            'tanggal_efektif' => $item->tanggal_efektif,
            'tipe_pcn' => $item->tipe_pcn,
            'deskripsi' => $item->deskripsi,
            //# only posted (approved) PCN can be opened here, so the status is always Posted
            'status' => 'Posted',
            //# posting = approve_pcn, so posting date / posting by are approved_at / approved_by
            'approved_at' => isset($item->approved_at) ? Carbon::parse($item->approved_at)->format('Y-m-d H:i:s') : null,
            'approved_by' => $item->approved_by,
            'approved_by_nama' => isset($item->approved_biodata) ? ucwords(strtolower($item->approved_biodata->nama)) : null,
            //# initiator = who created the PCN
            'created_by' => $item->created_by,
            'created_by_nama' => isset($item->created_biodata) ? ucwords(strtolower($item->created_biodata->nama)) : null,
        ];

        $res['movement'] = [
            'kode_perusahaan' => $detail_perusahaan?->kode_perusahaan,
            'nama_perusahaan' => $detail_perusahaan?->perusahaan?->nama,
            'kode_lokasi_payroll' => $detail_perusahaan?->kode_lokasi,
            'nama_lokasi_payroll' => $detail_perusahaan?->lokasi?->nama,
            'kode_department' => $trn_department?->kode_department,
            'nama_department' => $trn_department?->department?->nama,
            'kode_posisi' => $item->posisi?->kode_posisi,
            'nama_posisi' => $item->posisi?->posisi?->nama,
            //# physical location is the location of the position's department
            'kode_lokasi_fisik' => $trn_department?->kode_lokasi,
            'nama_lokasi_fisik' => $trn_department?->lokasi?->nama,
            'tanggal_lokasi_fisik' => $item->tanggal_lokasi_fisik,
            'kode_tingkat_jabatan' => $item->kode_tingkat_jabatan,
            'nama_tingkat_jabatan' => $item->tingkat_jabatan?->nama,
            'kode_tipe_karyawan' => $item->kode_tipe_karyawan,
            'nama_tipe_karyawan' => $item->tipe_karyawan?->nama,
            'kontrak_awal' => $item->kontrak_awal,
            'kontrak_akhir' => $item->kontrak_akhir,
            'acting' => $item->acting == 1,
            'acting_sampai' => $item->acting_sampai,
        ];

        return $this->jsonTrue($res);
    }

    //# Detail of one job_history row of user_employee_data. The frontend sends the row's tanggal_awal and type:
    //# - new_employee: the approved trn_new_employee of this employee (nik_manual or nama) starting on tanggal_awal,
    //#   comparison is empty because there is no job before joining
    //# - pcn: comparison = job attributes before vs after the PCN. Found by `id` (any status: open, approved or canceled,
    //#   the way to reach an open PCN that has no job_history row yet), or else the posted PCN effective on tanggal_awal
    public function job_history_detail(Request $request, string $nik): void
    {
        $tanggal_awal = $request->input('tanggal_awal');
        $type = $request->input('type');
        $pcn_id = $request->input('id');

        if (! in_array($type, ['new_employee', 'pcn'], true)) {
            $this->jsonFalse(['message' => 'type must be new_employee or pcn']);
        }
        $pcn_by_id = $type === 'pcn' && is_numeric($pcn_id);
        if (! $pcn_by_id && (! is_string($tanggal_awal) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_awal) || ! strtotime($tanggal_awal))) {
            $this->jsonFalse(['message' => 'tanggal_awal is required with format YYYY-MM-DD']);
        }

        /** @var ?BiodataModel $biodata */
        $biodata = BiodataModel::find($nik);
        if (! $biodata) {
            $this->jsonFalse(['message' => 'Employee data with NIK '.$nik.' not found']);
        }

        if ($type === 'new_employee') {
            $relations = $this->new_employee_draft_relations();

            /** @var ?TrnNewEmployeeModel $draft */
            $draft = TrnNewEmployeeModel::with(array_values($relations))
                ->whereNotNull('approved_at')
                ->whereNull('canceled_at')
                ->whereDate('tanggal_awal', $tanggal_awal)
                //# the generated NIK is not saved on the draft, so it is found by name unless the NIK was inputted manually
                ->where(function ($query) use ($nik, $biodata) {
                    $query->where('nik_manual', $nik)->orWhere('nama', $biodata->nama);
                })
                ->orderByDesc('id')
                ->first();
            if (! $draft) {
                $this->jsonFalse(['message' => 'New employee transaction not found']);
            }

            $nama_by_nik = BiodataModel::whereIn('nik', array_filter([$draft->created_by, $draft->approved_by]))->pluck('nama', 'nik');

            //# Every column of trn_new_employee (personal data, starting job codes), then the readable fields below
            $res['transaction'] = array_merge($draft->getAttributes(), [
                'id' => (string) $draft->id,
                'nik' => $nik,
                'status' => $this->new_employee_draft_status($draft),
                'created_at' => isset($draft->created_at) ? Carbon::parse($draft->created_at)->format('Y-m-d H:i:s') : null,
                'created_by' => $draft->created_by,
                'created_by_nama' => isset($nama_by_nik[$draft->created_by]) ? ucwords(strtolower($nama_by_nik[$draft->created_by])) : null,
                'approved_at' => isset($draft->approved_at) ? Carbon::parse($draft->approved_at)->format('Y-m-d H:i:s') : null,
                'approved_by' => $draft->approved_by,
                'approved_by_nama' => isset($nama_by_nik[$draft->approved_by]) ? ucwords(strtolower($nama_by_nik[$draft->approved_by])) : null,
            ]);

            //# trn_new_employee_* sections, same shape as get_new_employee_by_id: every section is a list of rows, hasOne ones are wrapped
            foreach ($relations as $section => $relation) {
                $related = $draft->{$relation};
                if ($related instanceof EloquentCollection) {
                    $res['transaction'][$section] = $related->map(fn ($row): array => $row->getAttributes())->values()->toArray();
                } else {
                    $res['transaction'][$section] = isset($related) ? [$related->getAttributes()] : [];
                }
            }

            $res['comparison'] = ['before' => (object) [], 'after' => (object) [], 'changed' => []];

            $this->jsonTrue($res);
        }

        $query = $pcn_by_id
            ? TrnPCNModel::where('nik', $nik)->where('id', $pcn_id)
            : $this->query_pcn_posted($nik)->whereDate('tanggal_efektif', $tanggal_awal);

        /** @var ?TrnPCNModel $item */
        $item = $query->with([
            'detail_perusahaan.perusahaan',
            'detail_perusahaan.lokasi',
            'posisi.posisi',
            'posisi.trn_department.department',
            'posisi.trn_department.lokasi',
            'tingkat_jabatan',
            'tipe_karyawan',
            'approved_biodata',
            'created_biodata',
            'pcn_detail' => function ($query) {
                $query->orderBy('id');
            },
        ])->orderByDesc('approved_at')->orderByDesc('id')->first();
        if (! $item) {
            $this->jsonFalse(['message' => 'PCN not found']);
        }

        $status = $this->pcn_status($item);
        //# Open PCN: approve and cancel always, edit and delete only while the salary of its month is not posted (update_pcn and delete_pcn refuse then)
        $actions = [];
        if ($status === 'open') {
            $actions = ['approve', 'cancel'];
            if (! $this->pcn_payroll_locked($nik, (string) $item->tanggal_efektif)) {
                $actions = array_merge($actions, ['edit', 'delete']);
            }
        }

        $res['transaction'] = [
            'id' => (string) $item->id,
            'no_pcn' => $item->no_pcn,
            'nik' => $nik,
            'nama' => $biodata->nama,
            'created_at' => isset($item->created_at) ? Carbon::parse($item->created_at)->format('Y-m-d H:i:s') : null,
            'tanggal_efektif' => $item->tanggal_efektif,
            'tanggal_lokasi_fisik' => $item->tanggal_lokasi_fisik,
            'tipe_pcn' => $item->tipe_pcn,
            'deskripsi' => $item->deskripsi,
            //# the web sends these back on edit, update_pcn would otherwise save acting = 0
            'acting' => (int) $item->acting,
            'acting_sampai' => $item->acting_sampai,
            //# open / approved / canceled, canceled wins like new employee drafts. `actions` = what the frontend may offer for this status
            'status' => $status,
            'actions' => $actions,
            'canceled_at' => isset($item->canceled_at) ? Carbon::parse($item->canceled_at)->format('Y-m-d H:i:s') : null,
            'canceled_by' => $item->canceled_by,
            'canceled_reason' => $item->canceled_reason,
            //# posting = approve_pcn, so posting date / posting by are approved_at / approved_by
            'approved_at' => isset($item->approved_at) ? Carbon::parse($item->approved_at)->format('Y-m-d H:i:s') : null,
            'approved_by' => $item->approved_by,
            'approved_by_nama' => isset($item->approved_biodata) ? ucwords(strtolower($item->approved_biodata->nama)) : null,
            //# initiator = who created the PCN
            'created_by' => $item->created_by,
            'created_by_nama' => isset($item->created_biodata) ? ucwords(strtolower($item->created_biodata->nama)) : null,
            //# trn_pcn_detail: the PCN salary sheet, same columns approve_pcn copies into trn_komponen_gaji
            'pcn_detail' => $item->pcn_detail->map(fn ($row): array => $row->getAttributes())->values()->toArray(),
        ];

        $detail_perusahaan = $item->detail_perusahaan;
        $trn_department = $item->posisi?->trn_department;

        $before = $this->job_attribute_before_pcn($item);
        $after = [
            'kode_perusahaan' => $detail_perusahaan?->kode_perusahaan,
            'nama_perusahaan' => $detail_perusahaan?->perusahaan?->nama,
            'kode_lokasi_payroll' => $detail_perusahaan?->kode_lokasi,
            'nama_lokasi_payroll' => $detail_perusahaan?->lokasi?->nama,
            'kode_department' => $trn_department?->kode_department,
            'nama_department' => $trn_department?->department?->nama,
            'kode_posisi' => $item->posisi?->kode_posisi,
            'nama_posisi' => $item->posisi?->posisi?->nama,
            'kode_lokasi_fisik' => $trn_department?->kode_lokasi,
            'nama_lokasi_fisik' => $trn_department?->lokasi?->nama,
            //# position moves on tanggal_lokasi_fisik, falls back to tanggal_efektif like job_attribute_before_pcn
            'tanggal_lokasi_fisik' => $item->tanggal_lokasi_fisik ?? $item->tanggal_efektif,
            'kode_tingkat_jabatan' => $item->kode_tingkat_jabatan,
            'nama_tingkat_jabatan' => $item->tingkat_jabatan?->nama,
            'kode_tipe_karyawan' => $item->kode_tipe_karyawan,
            'nama_tipe_karyawan' => $item->tipe_karyawan?->nama,
            'kontrak_awal' => $item->kontrak_awal,
            'kontrak_akhir' => $item->kontrak_akhir,
        ];

        $res['comparison'] = [
            'before' => $before,
            'after' => $after,
            //# keys whose value is different after the PCN, the frontend only fills the destination column for these
            'changed' => array_keys(array_filter($after, function ($value, string $key) use ($before): bool {
                return $value != $before[$key];
            }, ARRAY_FILTER_USE_BOTH)),
        ];

        $this->jsonTrue($res);
    }

    //# Job attributes of the PCN's employee the day before the PCN, read from the riwayat tables.
    //# trn_pcn only keeps the destination; approve_pcn closes the old riwayat row the day before the new one starts.
    //# Position moves on tanggal_lokasi_fisik, so it is read the day before the earlier of that date and tanggal_efektif
    private function job_attribute_before_pcn(TrnPCNModel $item): array
    {
        $efektif = Carbon::parse($item->tanggal_efektif);
        $hari_sebelum = $efektif->copy()->subDay()->format('Y-m-d');
        $tanggal_posisi = isset($item->tanggal_lokasi_fisik) ? Carbon::parse($item->tanggal_lokasi_fisik) : $efektif->copy();
        $hari_sebelum_posisi = $tanggal_posisi->min($efektif)->copy()->subDay()->format('Y-m-d');

        $as_of = function (string $model, string $tanggal, array $with) use ($item) {
            return $model::with($with)
                ->where('nik', $item->nik)
                ->whereDate('tanggal_awal', '<=', $tanggal)
                ->orderByDesc('tanggal_awal')
                ->orderByDesc('id')
                ->first();
        };

        /** @var ?TrnRiwayatDetailPerusahaanModel $riwayat_detail_perusahaan */
        $riwayat_detail_perusahaan = $as_of(TrnRiwayatDetailPerusahaanModel::class, $hari_sebelum, ['detail_perusahaan.perusahaan', 'detail_perusahaan.lokasi']);
        /** @var ?TrnRiwayatPosisiModel $riwayat_posisi */
        $riwayat_posisi = $as_of(TrnRiwayatPosisiModel::class, $hari_sebelum_posisi, ['trn_posisi.posisi', 'trn_posisi.trn_department.department', 'trn_posisi.trn_department.lokasi']);
        /** @var ?TrnRiwayatTingkatJabatanModel $riwayat_tingkat_jabatan */
        $riwayat_tingkat_jabatan = $as_of(TrnRiwayatTingkatJabatanModel::class, $hari_sebelum, ['tingkat_jabatan']);
        /** @var ?TrnRiwayatTipeKaryawanModel $riwayat_tipe_karyawan */
        $riwayat_tipe_karyawan = $as_of(TrnRiwayatTipeKaryawanModel::class, $hari_sebelum, ['tipe_karyawan']);

        $detail_perusahaan = $riwayat_detail_perusahaan?->detail_perusahaan;
        $trn_posisi = $riwayat_posisi?->trn_posisi;
        $trn_department = $trn_posisi?->trn_department;

        //# same keys as the "after" of job_history_detail, so before and after line up row by row
        return [
            'kode_perusahaan' => $detail_perusahaan?->kode_perusahaan,
            'nama_perusahaan' => $detail_perusahaan?->perusahaan?->nama,
            'kode_lokasi_payroll' => $detail_perusahaan?->kode_lokasi,
            'nama_lokasi_payroll' => $detail_perusahaan?->lokasi?->nama,
            'kode_department' => $trn_department?->kode_department,
            'nama_department' => $trn_department?->department?->nama,
            'kode_posisi' => $trn_posisi?->kode_posisi,
            'nama_posisi' => $trn_posisi?->posisi?->nama,
            'kode_lokasi_fisik' => $trn_department?->kode_lokasi,
            'nama_lokasi_fisik' => $trn_department?->lokasi?->nama,
            'tanggal_lokasi_fisik' => $riwayat_posisi?->tanggal_awal,
            'kode_tingkat_jabatan' => $riwayat_tingkat_jabatan?->kode_tingkat_jabatan,
            'nama_tingkat_jabatan' => $riwayat_tingkat_jabatan?->tingkat_jabatan?->nama,
            'kode_tipe_karyawan' => $riwayat_tipe_karyawan?->kode_tipe_karyawan,
            'nama_tipe_karyawan' => $riwayat_tipe_karyawan?->tipe_karyawan?->nama,
            //# no contract start column exists: the tipe karyawan row starts on the PCN effective date, so its tanggal_awal is used, only when that row has a contract end
            'kontrak_awal' => isset($riwayat_tipe_karyawan?->tanggal_akhir_kontrak) ? $riwayat_tipe_karyawan->tanggal_awal : null,
            'kontrak_akhir' => $riwayat_tipe_karyawan?->tanggal_akhir_kontrak,
        ];
    }

    //# Canceled wins over approved, same order as new_employee_draft_status
    private function pcn_status(TrnPCNModel $item): string
    {
        if (isset($item->canceled_at)) {
            return 'canceled';
        }

        return isset($item->approved_at) ? 'approved' : 'open';
    }

    //# posted PCN of one employee: approved and not canceled
    private function query_pcn_posted(string $nik): \Illuminate\Database\Eloquent\Builder
    {
        return TrnPCNModel::where('nik', $nik)->whereNotNull('approved_at')->whereNull('canceled_at');
    }

    public function user_compensation(string $nik)
    {
        $biodata = BiodataModel::with([
            'trn_template_gaji.template_gaji',
            'riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
        ])->find($nik);

        if (! $biodata) {
            $res['message'] = 'Employee data with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        $today = now()->toDateString();

        // Ambil 1 row trn_riwayat_tipe_karyawan yang sedang berlaku, atau yang terakhir berlaku (untuk karyawan resign/inactive)
        $riwayatTipeKaryawan = TrnRiwayatTipeKaryawanModel::where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        if (! $riwayatTipeKaryawan) {
            $res['message'] = 'Data not found';

            return $this->jsonFalse($res);
        }

        $allSalaryComponents = TrnKomponenGajiModel::with('komponen_gaji')
            ->whereHas('trn_template_gaji', function ($q) use ($nik) {
                $q->where('nik', $nik);
            })
            ->orderBy('tanggal_efektif', 'desc')
            ->get();

        //# Sama seperti hitung_gaji di PayrollController: satu tanggal_efektif = satu set komponen gaji,
        //# diurutkan dari tanggal_efektif terbaru, set pertama adalah gaji yang berlaku sekarang
        $currentFound = false;
        $historySalary = $allSalaryComponents->groupBy('tanggal_efektif')->values()->map(function ($group) use ($biodata, $today, &$currentFound) {
            $first = $group->first();
            $rawEfektif = $first->getRawOriginal('tanggal_efektif');
            $tanggalEfektif = ($first->tanggal_efektif && $rawEfektif != '0000-00-00')
                ? Carbon::parse($first->tanggal_efektif)->format('Y-m-d') : null;

            //# Newest first: after today = Upcoming, the first set up to today = Current, the rest (and sets without a date) = Previous
            if ($tanggalEfektif !== null && $tanggalEfektif > $today) {
                $status = 'Upcoming';
            } elseif ($tanggalEfektif !== null && ! $currentFound) {
                $status = 'Current';
                $currentFound = true;
            } else {
                $status = 'Previous';
            }

            $detail = $group->map(function ($item) {
                return [
                    'nomor_surat' => $item->nomor_surat,
                    'kode_komponen_gaji' => $item->komponen_gaji?->kode,
                    'nama_komponen_gaji' => $item->komponen_gaji?->nama,
                    'iod' => $item->komponen_gaji?->iod,
                    'upah' => $item->upah,
                ];
            })->values();

            return [
                'tanggal_efektif' => $tanggalEfektif,
                'status' => $status,
                'salary_template' => $biodata->trn_template_gaji?->template_gaji?->nama,
                'total_income' => $detail->where('iod', 'Income')->sum('upah'),
                'total_deduction' => $detail->where('iod', 'Deduction')->sum('upah'),
                'detail' => $detail->toArray(),
            ];
        })->toArray();

        $currentSalary = $historySalary[0] ?? null;

        $bankAccount = TrnBankKaryawanModel::with(['bank', 'tipe_akun_bank', 'bank_perusahaan.perusahaan'])
            ->where('nik', $nik)
            ->get()
            ->map(function ($item) {
                return [
                    'kode_bank' => $item->bank?->kode,
                    'nama_bank' => $item->bank?->nama,
                    'nomor_akun' => $item->nomor_akun,
                    'nama_akun' => $item->atas_nama,
                    'tipe_akun' => $item->tipe_akun_bank
                        ? $item->tipe_akun_bank->kode.' - '.$item->tipe_akun_bank->nama : null,
                    'akun_perusahaan' => $item->bank_perusahaan
                        ? $item->bank_perusahaan->nomor_akun.' - '.$item->bank_perusahaan->perusahaan?->nama : null,
                    'aktif' => $item->aktif === null ? false : (bool) $item->aktif,
                ];
            })->values()->toArray();

        $loanApplication = TrnPinjamanModel::with(['tipe_pinjaman', 'detail.detail_perusahaan.perusahaan'])
            ->where('nik', $nik)
            ->get()
            ->map(function ($item) {
                $totalDetail = $item->detail->count();
                $paidDetail = $item->detail->filter(fn ($d) => ! empty($d->tanggal_bayar))->count();
                $totalPaid = $item->detail->filter(fn ($d) => ! empty($d->tanggal_bayar))->sum('harga');

                $status = null;
                if ($item->rejected_at) {
                    $status = 'REJECTED';
                } elseif ($item->approved_at) {
                    if ($item->eliminated_at) {
                        $status = 'ELIMINATED';
                    } elseif ($totalDetail > 0 && $paidDetail === $totalDetail) {
                        $status = 'Lunas';
                    } elseif ($paidDetail > 0) {
                        $status = 'On Progress';
                    } else {
                        $status = 'APPROVED';
                    }
                }

                $tglEfektifRaw = $item->getRawOriginal('tanggal_efektif');

                $tglEliminasiRaw = $item->getRawOriginal('tanggal_eliminasi');
                $tglEliminasi = ($item->tanggal_eliminasi && $tglEliminasiRaw != '0000-00-00')
                    ? Carbon::parse($item->tanggal_eliminasi) : null;

                $runningPaid = 0;
                $detailPinjaman = $item->detail->sortBy('periode_pembayaran')->values()
                    ->map(function ($d) use (&$runningPaid, $item, $tglEliminasi) {
                        $periodeRaw = $d->getRawOriginal('periode_pembayaran');
                        $periode = ($d->periode_pembayaran && $periodeRaw != '0000-00-00')
                            ? Carbon::parse($d->periode_pembayaran) : null;

                        $bayarRaw = $d->getRawOriginal('tanggal_bayar');
                        $tanggalBayar = ($d->tanggal_bayar && $bayarRaw != '0000-00-00')
                            ? Carbon::parse($d->tanggal_bayar) : null;

                        if ($tanggalBayar) {
                            $runningPaid += $d->harga;
                        }

                        //# A paid installment is never eliminated, only the unpaid ones from the elimination month
                        $eliminate = ($tglEliminasi && $periode && ! $tanggalBayar)
                            ? $periode->format('Y-m') >= $tglEliminasi->format('Y-m')
                            : false;

                        $share = $this->loan_share_split((int) $d->harga, $item->tipe_pinjaman);

                        return [
                            'periode_pembayaran' => $periode?->format('Y-m-d'),
                            'tanggal_pembayaran' => $tanggalBayar?->format('Y-m-d'),
                            'amount' => $d->harga,
                            'amount_karyawan' => $share['karyawan'],
                            'amount_perusahaan' => $share['perusahaan'],
                            'loan_outstanding' => $item->harga - $runningPaid,
                            'eliminate' => $eliminate,
                            'perusahaan' => $d->detail_perusahaan?->perusahaan
                                ? $d->detail_perusahaan->perusahaan->kode.' - '.$d->detail_perusahaan->perusahaan->nama : null,
                        ];
                    })->values()->toArray();

                //# Loan total per portion is the sum of the installments, so it matches the rows. A loan without installments yet is split directly
                $loanShare = $this->loan_share_split((int) $item->harga, $item->tipe_pinjaman);
                $hasDetail = count($detailPinjaman) > 0;

                return [
                    'kode_tipe_pinjaman' => $item->kode_tipe_pinjaman,
                    'nama_tipe_pinjaman' => $item->tipe_pinjaman?->nama,
                    'nomor_pinjaman' => $item->nomor_pinjaman,
                    'tanggal_pengajuan' => $item->created_at?->format('Y-m-d'),
                    'loan_type' => $item->tipe_pinjaman
                        ? $item->tipe_pinjaman->kode.' - '.$item->tipe_pinjaman->nama : null,
                    'loan_amount' => $item->harga,
                    'loan_amount_karyawan' => $hasDetail ? array_sum(array_column($detailPinjaman, 'amount_karyawan')) : $loanShare['karyawan'],
                    'loan_amount_perusahaan' => $hasDetail ? array_sum(array_column($detailPinjaman, 'amount_perusahaan')) : $loanShare['perusahaan'],
                    'loan_outstanding' => $item->harga - $totalPaid,
                    'status' => $status,
                    'tanggal_efektif' => ($item->tanggal_efektif && $tglEfektifRaw != '0000-00-00')
                        ? Carbon::parse($item->tanggal_efektif)->format('Y-m-d') : null,
                    'detail_pinjaman' => $detailPinjaman,
                ];
            })
            //# Kelompokkan pinjaman per tipe pinjaman
            ->groupBy('kode_tipe_pinjaman')
            ->map(function ($loans) {
                $first = $loans->first();

                return [
                    'kode_tipe_pinjaman' => $first['kode_tipe_pinjaman'],
                    'nama_tipe_pinjaman' => $first['nama_tipe_pinjaman'],
                    'detail' => $loans->map(fn ($loan) => Arr::except($loan, ['kode_tipe_pinjaman', 'nama_tipe_pinjaman']))->values()->toArray(),
                ];
            })->sortBy('kode_tipe_pinjaman')->values()->toArray();

        $salarySchedule = TrnJadwalGajiModel::with(['komponen_gaji', 'detail'])
            ->where('nik', $nik)
            ->orderBy('tanggal_awal', 'desc')
            ->get()
            ->map(function ($item) {
                $tglAwalRaw = $item->getRawOriginal('tanggal_awal');
                $tglAkhirRaw = $item->getRawOriginal('tanggal_akhir');
                $tglEliminasiRaw = $item->getRawOriginal('tanggal_eliminasi');

                //# tanggal_akhir lebih dari 50 tahun dari sekarang = jadwal gaji tanpa tanggal akhir (sama seperti jadwal_gaji_tanggal_akhir di PayrollController)
                $tglAkhir = ($item->tanggal_akhir && $tglAkhirRaw != '0000-00-00') ? Carbon::parse($item->tanggal_akhir) : null;
                if ($tglAkhir && $tglAkhir->gt(Carbon::now()->addYears(50))) {
                    $tglAkhir = null;
                }

                $tglEliminasi = ($item->tanggal_eliminasi && $tglEliminasiRaw != '0000-00-00')
                    ? Carbon::parse($item->tanggal_eliminasi) : null;

                //# Status sama seperti get_jadwal_gaji di PayrollController
                if (isset($item->eliminated_at)) {
                    $status = 'Eliminated';
                } elseif ($tglAkhir && $tglAkhir->copy()->startOfMonth()->lt(Carbon::now()->startOfMonth())) {
                    $status = 'Completed';
                } else {
                    $status = 'Ongoing';
                }

                $detailJadwal = $item->detail->sortBy('tanggal_periode')->values()
                    ->map(function ($d) use ($tglEliminasi) {
                        $periodeRaw = $d->getRawOriginal('tanggal_periode');
                        $periode = ($d->tanggal_periode && $periodeRaw != '0000-00-00')
                            ? Carbon::parse($d->tanggal_periode) : null;

                        $bayarRaw = $d->getRawOriginal('tanggal_bayar');
                        $tanggalBayar = ($d->tanggal_bayar && $bayarRaw != '0000-00-00')
                            ? Carbon::parse($d->tanggal_bayar) : null;

                        $eliminate = ($tglEliminasi && $periode)
                            ? $periode->format('Y-m') >= $tglEliminasi->format('Y-m')
                            : false;

                        return [
                            'tanggal_periode' => $periode?->format('Y-m-d'),
                            'tanggal_bayar' => $tanggalBayar?->format('Y-m-d'),
                            'upah' => $d->upah,
                            'status' => $tanggalBayar ? 'Paid' : 'Unpaid',
                            'eliminate' => $eliminate,
                        ];
                    })->values()->toArray();

                return [
                    'kode_komponen_gaji' => $item->kode_komponen_gaji,
                    'nama_komponen_gaji' => $item->komponen_gaji?->nama,
                    'nomor' => $item->nomor,
                    'tanggal_awal' => ($item->tanggal_awal && $tglAwalRaw != '0000-00-00')
                        ? Carbon::parse($item->tanggal_awal)->format('Y-m-d') : null,
                    'tanggal_akhir' => $tglAkhir?->format('Y-m-d'),
                    'interval_per_periode' => $item->interval_per_periode,
                    'upah_per_periode' => $item->upah_per_periode,
                    'deskripsi' => $item->deskripsi,
                    'status' => $status,
                    'tanggal_eliminasi' => $tglEliminasi?->format('Y-m-d'),
                    'eliminated_reason' => $item->eliminated_reason,
                    'detail_jadwal_gaji' => $detailJadwal,
                ];
            })
            //# Kelompokkan jadwal gaji per komponen gaji, sama seperti loan_application
            ->groupBy('kode_komponen_gaji')
            ->map(function ($schedules) {
                $first = $schedules->first();

                return [
                    'kode_komponen_gaji' => $first['kode_komponen_gaji'],
                    'nama_komponen_gaji' => $first['nama_komponen_gaji'],
                    'detail' => $schedules->map(fn ($schedule) => Arr::except($schedule, ['kode_komponen_gaji', 'nama_komponen_gaji']))->values()->toArray(),
                ];
            })->sortBy('kode_komponen_gaji')->values()->toArray();

        $trnKpp = TrnKPPModel::with('kpp.npwp_perusahaan')
            ->where('nik', $nik)
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        $pphStatus = TrnPPHStatusModel::with(['pph_template', 'biodata.trn_last_spt'])
            ->where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $today);
            })
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        $ptkpAktifForPph = TrnPTKPModel::with('tipe_ptkp')
            ->where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        $detailPerusahaanForPph = $biodata->riwayat_detail_perusahaan?->detail_perusahaan;

        $pphStartDateRaw = $pphStatus?->getRawOriginal('tanggal_awal');
        $pphEndDateRaw = $pphStatus?->getRawOriginal('tanggal_akhir');

        $lastSpt = $pphStatus?->biodata?->trn_last_spt;
        $sptProcessRaw = $lastSpt?->getRawOriginal('spt_process');

        $pph21Status = [
            'company_npwp' => $trnKpp?->kpp?->npwp_perusahaan
                ? $trnKpp->kpp->npwp_perusahaan->kode_kpp.' - '.$trnKpp->kpp->npwp_perusahaan->npwp : null,
            'company' => $detailPerusahaanForPph?->perusahaan
                ? $detailPerusahaanForPph->perusahaan->kode.' - '.$detailPerusahaanForPph->perusahaan->nama : null,
            'kpp' => $trnKpp?->kpp
                ? $trnKpp->kpp->kode.' - '.$trnKpp->kpp->nama : null,
            'template' => $pphStatus?->pph_template?->nama,
            'ptkp' => $ptkpAktifForPph?->tipe_ptkp?->kode,
            'pph_start_date' => ($pphStatus?->tanggal_awal && $pphStartDateRaw != '0000-00-00')
                ? Carbon::parse($pphStatus->tanggal_awal)->format('Y-m-d') : null,
            'tanggal_akhir' => ($pphStatus?->tanggal_akhir && $pphEndDateRaw != '0000-00-00')
                ? Carbon::parse($pphStatus->tanggal_akhir)->format('Y-m-d') : null,
            'ktp_as_npwp' => $pphStatus ? (bool) $pphStatus->ktp_as_npwp : false,
            'npwp' => $pphStatus?->biodata?->nomor_npwp,
            'link_to_payroll' => $pphStatus ? (bool) $pphStatus->link_to_payroll : false,
            'process_at_last_spt' => ($lastSpt?->spt_process && $sptProcessRaw != '0000-00-00')
                ? Carbon::parse($lastSpt->spt_process)->format('Y-m-d') : null,
            'spt_13_last' => $lastSpt?->spt13,
            'spt18_last' => $lastSpt?->spt18,
            'npwp_address' => $pphStatus?->biodata?->alamat_npwp,
        ];

        $trnNppTk = TrnNPPBPJSTKModel::with('bpjs.bpjs_tk_detail_date_latest', 'npp.perusahaan')
            ->where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $today);
            })
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        $bpjsTkAktif = TrnBPJSTKModel::where('nik', $nik)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>', $today);
            })
            ->orderBy('tanggal_membership', 'desc')
            ->first();

        $membershipRaw = $bpjsTkAktif?->getRawOriginal('tanggal_membership');
        $membershipEndRaw = $bpjsTkAktif?->getRawOriginal('tanggal_akhir');
        $bpjsDetailDate = $trnNppTk?->bpjs?->bpjs_tk_detail_date_latest;

        //# nama_npp is the NPP's own nama (mst_npp_bpjs_tk.nama), nama_perusahaan is the company that owns the NPP
        $bpjsKetenagakerjaan = [
            'npp' => $trnNppTk?->kode_npp,
            'nama_npp' => $trnNppTk?->npp?->nama,
            'nama_perusahaan' => $trnNppTk?->npp?->perusahaan?->nama,
            'member_no' => $bpjsTkAktif?->nomor_member,
            'bpjs_template' => $trnNppTk?->kode_bpjs,
            'tanggal_membership' => ($bpjsTkAktif?->tanggal_membership && $membershipRaw != '0000-00-00')
                ? Carbon::parse($bpjsTkAktif->tanggal_membership)->format('Y-m-d') : null,
            'tanggal_akhir' => ($bpjsTkAktif?->tanggal_akhir && $membershipEndRaw != '0000-00-00')
                ? Carbon::parse($bpjsTkAktif->tanggal_akhir)->format('Y-m-d') : null,
            'jkk' => $bpjsDetailDate?->jkk,
            'jk' => $bpjsDetailDate?->jk,
            'jpk' => $bpjsDetailDate?->jpk,
            'jht_p' => $bpjsDetailDate?->jht_p,
            'jht_tk' => $bpjsDetailDate?->jht_tk,
            'jp_p' => $bpjsDetailDate?->jp_p,
            'jp_tk' => $bpjsDetailDate?->jp_tk,
        ];

        $trnNppKes = TrnNPPBPJSKesModel::with('bpjs', 'npp.perusahaan')
            ->where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $today);
            })
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        $bpjsKesAktif = TrnBPJSKesModel::where('nik', $nik)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>', $today);
            })
            ->orderBy('tanggal_membership', 'desc')
            ->first();

        $startMembershipRaw = $bpjsKesAktif?->getRawOriginal('tanggal_membership');
        $endMembershipRaw = $bpjsKesAktif?->getRawOriginal('tanggal_akhir');

        $bpjsKesehatan = [
            'npp' => $trnNppKes?->kode_npp,
            'nama_npp' => $trnNppKes?->npp?->nama,
            'nama_perusahaan' => $trnNppKes?->npp?->perusahaan?->nama,
            'member_no' => $bpjsKesAktif?->nomor_member,
            'bpjs_template' => $trnNppKes?->kode_bpjs,
            'start_membership' => ($bpjsKesAktif?->tanggal_membership && $startMembershipRaw != '0000-00-00')
                ? Carbon::parse($bpjsKesAktif->tanggal_membership)->format('Y-m-d') : null,
            'end_membership' => ($bpjsKesAktif?->tanggal_akhir && $endMembershipRaw != '0000-00-00')
                ? Carbon::parse($bpjsKesAktif->tanggal_akhir)->format('Y-m-d') : null,
            'premi_company' => $trnNppKes?->bpjs?->perusahaan,
            'premi_employee' => $trnNppKes?->bpjs?->karyawan,
        ];

        $res['data'] = [
            'salary' => $historySalary,
            'bank_account' => $bankAccount,
            'loan_application' => $loanApplication,
            'salary_schedule' => $salarySchedule,
            'pph_21_status' => $pph21Status,
            'bpjs_ketenagakerjaan' => $bpjsKetenagakerjaan,
            'bpjs_kesehatan' => $bpjsKesehatan,
        ];

        return $this->jsonTrue($res);
    }

    public function user_profile_by_nik(string $nik)
    {
        $biodata = BiodataModel::with([
            'riwayat_posisi.trn_posisi.posisi',
            'riwayat_posisi.trn_posisi.trn_department.lokasi',
            'riwayat_posisi.trn_posisi.trn_department.department',
            'riwayat_tingkat_jabatan.tingkat_jabatan',
            'riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
            'riwayat_detail_perusahaan.detail_perusahaan.lokasi',
            'kota_tempat_lahir',
            'status_pernikahan',
            'agama',
            'negara',
            'keluarga.status_pernikahan',
            'keluarga.karyawan',
        ])->find($nik);

        if (! $biodata) {
            $res['message'] = 'Employe with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        $today = now()->toDateString();

        // Ambil 1 row trn_riwayat_tipe_karyawan yang sedang berlaku, atau yang terakhir berlaku (untuk karyawan resign/inactive)
        $riwayatTipeKaryawan = TrnRiwayatTipeKaryawanModel::with('tipe_karyawan')
            ->where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        if (! $riwayatTipeKaryawan) {
            $res['message'] = 'Data not found';

            return $this->jsonFalse($res);
        }

        $isProbation = $riwayatTipeKaryawan->kode_tipe_karyawan === 'PRB';

        $posisi = $biodata->riwayat_posisi?->trn_posisi?->posisi;
        $trnDepartment = $biodata->riwayat_posisi?->trn_posisi?->trn_department;
        $department = $trnDepartment?->department;
        $workingLocation = $trnDepartment?->lokasi;
        $tingkatJabatan = $biodata->riwayat_tingkat_jabatan?->tingkat_jabatan;
        $detailPerusahaan = $biodata->riwayat_detail_perusahaan?->detail_perusahaan;
        $perusahaan = $detailPerusahaan?->perusahaan;
        $payrollLocation = $detailPerusahaan?->lokasi;

        $riwayatTingkatJabatan = $biodata->riwayat_tingkat_jabatan;
        $todayDate = Carbon::now()->startOfDay();
        $status = 'Inactive';

        if (isset($riwayatTingkatJabatan)) {
            $tanggalAwalRaw = $riwayatTingkatJabatan->getRawOriginal('tanggal_awal');
            $tanggalAkhirRaw = $riwayatTingkatJabatan->getRawOriginal('tanggal_akhir');

            $tanggalAwal = ($riwayatTingkatJabatan->tanggal_awal && $tanggalAwalRaw != '0000-00-00')
                ? Carbon::parse($riwayatTingkatJabatan->tanggal_awal) : null;
            $tanggalAkhir = ($riwayatTingkatJabatan->tanggal_akhir && $tanggalAkhirRaw != '0000-00-00')
                ? Carbon::parse($riwayatTingkatJabatan->tanggal_akhir) : null;

            if ($tanggalAwal && $tanggalAwal->lte($todayDate) && (! $tanggalAkhir || $tanggalAkhir->gte($todayDate))) {
                $status = 'Active';
            }
        }

        $joinDateRaw = $biodata->getRawOriginal('tanggal_bergabung');
        $resignDateRaw = $biodata->getRawOriginal('tanggal_resign');
        $probEndRaw = $riwayatTipeKaryawan->getRawOriginal('tanggal_akhir');
        $probEstRaw = $riwayatTipeKaryawan->getRawOriginal('tanggal_akhir_kontrak');
        $birthDateRaw = $biodata->getRawOriginal('tanggal_lahir');

        $birthDate = ($biodata->tanggal_lahir && $birthDateRaw != '0000-00-00')
            ? Carbon::parse($biodata->tanggal_lahir) : null;

        $age = null;
        if ($birthDate) {
            $years = $birthDate->diffInYears(now());
            $months = $birthDate->copy()->addYears($years)->diffInMonths(now());
            $age = (int) $years.' Years '.(int) $months.' Months';
        }

        $joinDate = ($biodata->tanggal_bergabung && $joinDateRaw != '0000-00-00')
            ? Carbon::parse($biodata->tanggal_bergabung) : null;
        $resignDate = ($biodata->tanggal_resign && $resignDateRaw != '0000-00-00')
            ? Carbon::parse($biodata->tanggal_resign) : null;

        //# Start date is the earliest tanggal_awal across the four riwayat tables
        $startDateRaw = collect([
            TrnRiwayatPosisiModel::where('nik', $nik)->min('tanggal_awal'),
            TrnRiwayatDetailPerusahaanModel::where('nik', $nik)->min('tanggal_awal'),
            TrnRiwayatTingkatJabatanModel::where('nik', $nik)->min('tanggal_awal'),
            TrnRiwayatTipeKaryawanModel::where('nik', $nik)->min('tanggal_awal'),
        ])->filter(fn ($date) => $date && $date != '0000-00-00')->min();
        $startDate = $startDateRaw ? Carbon::parse($startDateRaw) : null;

        //# Length of service runs from the start date until today, or until the resign date if it has passed
        $lengthOfService = null;
        if ($startDate) {
            $serviceEnd = $resignDate && $resignDate->lt(now()) ? $resignDate : now();
            $years = $startDate->diffInYears($serviceEnd);
            $months = $startDate->copy()->addYears($years)->diffInMonths($serviceEnd);
            $lengthOfService = (int) $years.' Years '.(int) $months.' Months';
        }

        $namaParts = $biodata->nama ? preg_split('/\s+/', trim($biodata->nama)) : [];
        $firstName = $namaParts ? array_shift($namaParts) : null;
        $lastName = $namaParts ? implode(' ', $namaParts) : null;

        //# Children are listed after the other members, oldest first, and numbered Anak ke-1, Anak ke-2, ...
        //# Same birth date falls back to id, an empty birth date goes last
        $anak = $biodata->keluarga->where('relasi', 'Anak')->sortBy(function ($item) {
            $dobRaw = $item->getRawOriginal('tanggal_lahir');

            return ($dobRaw && $dobRaw != '0000-00-00' ? $dobRaw : '9999-12-31').'|'.str_pad($item->id, 20, '0', STR_PAD_LEFT);
        })->values();
        $anakKe = $anak->mapWithKeys(fn ($item, $idx) => [$item->id => $idx + 1]);

        $family = $biodata->keluarga->where('relasi', '!=', 'Anak')->concat($anak)->map(function ($item) use ($anakKe) {
            $dobRaw = $item->getRawOriginal('tanggal_lahir');
            $dob = ($item->tanggal_lahir && $dobRaw != '0000-00-00') ? Carbon::parse($item->tanggal_lahir) : null;

            $usia = null;
            if ($dob) {
                $years = $dob->diffInYears(now());
                $months = $dob->copy()->addYears($years)->diffInMonths(now());
                $usia = (int) $years.' Years '.(int) $months.' Months';
            }

            $nikahRaw = $item->getRawOriginal('tanggal_nikah');

            //# Same fields as the Family sheet of the new employee template, in the format update_family takes back
            //# (relasi_asli, masih_hidup yes/no, jekel L/P), every code with its name
            return [
                'id' => $item->id,
                'nama' => $item->nama_keluarga,
                //# relasi is for display (children numbered), relasi_asli is the stored value
                'relasi' => $item->relasi == 'Anak' ? (isset($anakKe[$item->id]) ? 'Anak ke-'.$anakKe[$item->id] : null) : $item->relasi,
                'relasi_asli' => $item->relasi,
                'tanggal_lahir' => $dob?->format('Y-m-d'),
                'usia' => $usia,
                'tanggal_nikah' => ($item->tanggal_nikah && $nikahRaw != '0000-00-00') ? Carbon::parse($item->tanggal_nikah)->format('Y-m-d') : null,
                'kode_status_pernikahan' => $item->kode_status_pernikahan,
                'status_pernikahan' => $item->status_pernikahan?->nama,
                'masih_hidup' => $item->hidup == 1 ? 'yes' : 'no',
                'jekel' => $item->jenis_kelamin,
                'jenis_kelamin' => match ($item->jenis_kelamin) {
                    'L' => 'Male',
                    'P' => 'Female',
                    default => null,
                },
                //# filled when the family member also works here
                'nik_karyawan' => $item->nik_karyawan,
                'nama_karyawan' => $item->karyawan?->nama,
            ];
        })->values()->toArray();

        $identityInformation = TrnKartuTandaPengenalModel::where('nik', $nik)->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'tipe_kartu' => $item->tipe_kartu,
                    'nomor_kartu' => $item->nomor_kartu,
                ];
            })->values()->toArray();

        //# Same fields as the Formal Education sheet of the new employee template, every code with its name. Last education first, then newest
        $educationInformation = TrnPendidikanModel::with(['institusi_pendidikan', 'jurusan_pendidikan'])
            ->where('nik', $nik)
            ->orderByDesc('is_last_education')
            ->orderByDesc('tahun_akhir')
            ->orderByDesc('id')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'edukasi_terakhir' => $item->is_last_education == 1,
                    'kode_institusi' => $item->kode_institusi,
                    'nama_institusi' => $item->institusi_pendidikan?->nama,
                    'kode_jurusan_pendidikan' => $item->kode_jurusan_pendidikan,
                    'nama_jurusan' => $item->jurusan_pendidikan?->nama,
                    'tingkat_edukasi' => $item->tingkat_pendidikan,
                    'nama_fakultas' => $item->nama_fakultas,
                    'nilai' => $item->nilai,
                    'gpa_score' => $item->gpa_score,
                    'tahun_mulai' => $item->tahun_mulai,
                    'tahun_akhir' => $item->tahun_akhir,
                ];
            })->values()->toArray();

        $emergencyContact = TrnEmergencyContactModel::where('nik', $nik)->get()
            ->map(function ($item) {
                return [
                    'id' => $item->id,
                    'nama' => $item->nama,
                    'relasi' => $item->relasi,
                    'nomor' => $item->nomor,
                ];
            })->values()->toArray();

        $jobExperience = TrnPengalamanKerjaModel::where('nik', $nik)->get()
            ->map(function ($item) {
                $awalRaw = $item->getRawOriginal('tanggal_awal');
                $akhirRaw = $item->getRawOriginal('tanggal_akhir');

                return [
                    //# id is needed by update_job_experience
                    'id' => $item->id,
                    'nama_jabatan' => $item->nama_jabatan,
                    'nama_perusahaan' => $item->nama_perusahaan,
                    'tanggal_awal' => ($item->tanggal_awal && $awalRaw != '0000-00-00')
                        ? Carbon::parse($item->tanggal_awal)->format('Y-m-d') : null,
                    'tanggal_akhir' => ($item->tanggal_akhir && $akhirRaw != '0000-00-00')
                        ? Carbon::parse($item->tanggal_akhir)->format('Y-m-d') : null,
                ];
            })->values()->toArray();

        //# Violation that is approved or still open (waiting approval), canceled and rejected are skipped
        //# tanggal_akhir is tanggal_mulai + period_month of the warning level
        $violation = TrnPelanggaranModel::with('tingkat_peringatan_detail.pelanggaran', 'tingkat_peringatan_detail.tingkat_peringatan')
            ->where('nik', $nik)
            ->whereNull('canceled_at')
            ->whereNull('rejected_at')
            ->orderBy('tanggal_mulai', 'desc')
            ->get()
            ->map(function ($item) {
                $pelanggaran = $item->tingkat_peringatan_detail?->pelanggaran;
                $tingkatPeringatan = $item->tingkat_peringatan_detail?->tingkat_peringatan;

                return [
                    'id' => $item->id,
                    'nomor_pelanggaran' => $item->nomor_pelanggaran,
                    'tanggal_peringatan' => $item->tanggal_peringatan,
                    'tanggal_mulai' => $item->tanggal_mulai,
                    'tanggal_akhir' => $tingkatPeringatan ? TrnPelanggaranModel::tanggalAkhir($item->tanggal_mulai, (int) $tingkatPeringatan->period_month) : null,
                    'kode_pelanggaran' => $pelanggaran?->kode,
                    'nama_pelanggaran' => $pelanggaran?->nama,
                    'kode_tingkat_peringatan' => $tingkatPeringatan?->kode,
                    'nama_tingkat_peringatan' => $tingkatPeringatan?->nama,
                    'level' => $tingkatPeringatan?->level,
                    'catatan' => $item->catatan,
                    'status' => $item->approved_at ? 'Approved' : 'Open',
                ];
            })->values()->toArray();

        $ptkpAktif = TrnPTKPModel::where('nik', $nik)
            ->whereDate('tanggal_awal', '<=', $today)
            ->orderBy('tanggal_awal', 'desc')
            ->first();

        $bpjsTk = TrnBPJSTKModel::where('nik', $nik)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>', $today);
            })
            ->orderBy('tanggal_membership', 'desc')
            ->first();

        $bpjsKes = TrnBPJSKesModel::where('nik', $nik)
            ->where(function ($q) use ($today) {
                $q->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>', $today);
            })
            ->orderBy('tanggal_membership', 'desc')
            ->first();

        $res['data'] = [
            'nik' => $biodata->nik,
            'nama' => $biodata->nama,
            'status' => $status,
            'job_title' => $posisi ? $posisi->kode.' - '.$posisi->nama : null,
            'job_level' => $tingkatJabatan ? $tingkatJabatan->kode.' - '.$tingkatJabatan->nama : null,
            'company' => $perusahaan ? $perusahaan->kode.' - '.$perusahaan->nama : null,
            'payroll_location' => $payrollLocation ? $payrollLocation->kode.' - '.$payrollLocation->nama : null,
            'department' => $department ? $department->kode.' - '.$department->nama : null,
            'working_location' => $workingLocation ? $workingLocation->kode.' - '.$workingLocation->nama : null,
            'join_date' => $joinDate?->format('Y-m-d'),
            'start_date' => $startDate?->format('Y-m-d'),
            'length_of_service' => $lengthOfService,
            'employment_type' => $riwayatTipeKaryawan->tipe_karyawan?->nama,
            'end_date' => $resignDate?->format('Y-m-d'),
            'probation' => $isProbation ? 'Yes' : 'No',
            'probation_end_date' => ($isProbation && $riwayatTipeKaryawan->tanggal_akhir && $probEndRaw != '0000-00-00')
                ? Carbon::parse($riwayatTipeKaryawan->tanggal_akhir)->format('Y-m-d') : null,
            'prob_est_end_date' => ($isProbation && $riwayatTipeKaryawan->tanggal_akhir_kontrak && $probEstRaw != '0000-00-00')
                ? Carbon::parse($riwayatTipeKaryawan->tanggal_akhir_kontrak)->format('Y-m-d') : null,
            'personal_data' => [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'birth_place' => $biodata->kota_tempat_lahir?->nama,
                'birth_date' => $birthDate?->format('Y-m-d'),
                'age' => $age,
                'marital_status' => $biodata->status_pernikahan?->nama,
                'gender' => $biodata->jenis_kelamin ? ($biodata->jenis_kelamin == 'L' ? 'Male' : 'Female') : null,
                'citizenship' => $biodata->negara?->nama,
                'religion' => $biodata->agama?->nama,
                'nomor_npwp' => $biodata->nomor_npwp,
                'kode_tipe_ptkp' => $ptkpAktif?->kode_tipe_ptkp,
                'bpjs_kes' => $bpjsKes?->nomor_member,
                'bpjs_tk' => $bpjsTk?->nomor_member,
            ],
            'contact_information' => [
                'no_telp_01' => $biodata->no_telp_01,
                'no_telp_02' => $biodata->no_telp_02,
                'email_kantor' => $biodata->email_kantor,
                'email_pribadi' => $biodata->email_pribadi,
                'alamat_domisili' => $biodata->alamat_domisili,
                'alamat_ktp' => $biodata->alamat_ktp,
            ],
            'family' => $family,
            'identity_information' => $identityInformation,
            'emergency_contact' => $emergencyContact,
            'job_experience' => $jobExperience,
            'education_information' => $educationInformation,
            'violation' => $violation,
        ];

        return $this->jsonTrue($res);
    }

    //# Update the Personal Data section of the user profile in mst_biodata
    //# first_name and last_name are joined into nama, the same way user_profile_by_nik splits it on the first space
    public function update_personal_data(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $nik = $input['nik'] ?? '';
        if ($nik === '') {
            $res['message'] = 'NIK is required!';

            return $this->jsonFalse($res);
        }

        $biodata = BiodataModel::find($nik);
        if (! $biodata) {
            $res['message'] = 'Employee with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        foreach ([
            'first_name' => 'First name',
            'tanggal_lahir' => 'Birth date',
            'kode_kota' => 'Birth place',
            'kode_status_pernikahan' => 'Marital status',
            'jenis_kelamin' => 'Gender',
            'kode_negara' => 'Citizenship',
            'kode_agama' => 'Religion',
        ] as $key => $label) {
            if (trim((string) ($input[$key] ?? '')) === '') {
                $res['message'] = $label.' is required!';

                return $this->jsonFalse($res);
            }
        }

        $nama = trim(preg_replace('/\s+/', ' ', trim($input['first_name']).' '.trim($input['last_name'] ?? '')));
        if (mb_strlen($nama) > 100) {
            $res['message'] = 'Full name must not be more than 100 characters';

            return $this->jsonFalse($res);
        }

        try {
            $tanggal_lahir = Carbon::createFromFormat('!Y-m-d', $input['tanggal_lahir']);
        } catch (\Exception $e) {
            $tanggal_lahir = null;
        }
        if (! $tanggal_lahir || $tanggal_lahir->format('Y-m-d') !== $input['tanggal_lahir']) {
            $res['message'] = 'Birth date must be in format YYYY-mm-dd';

            return $this->jsonFalse($res);
        }
        if ($tanggal_lahir->gt(now())) {
            $res['message'] = 'Birth date must not be in the future';

            return $this->jsonFalse($res);
        }

        if (! in_array($input['jenis_kelamin'], ['L', 'P'])) {
            $res['message'] = 'Gender must be L or P';

            return $this->jsonFalse($res);
        }

        if (! KotaModel::where('kode', $input['kode_kota'])->exists()) {
            $res['message'] = 'Birth place not found';

            return $this->jsonFalse($res);
        }

        if (! StatusPernikahanModel::where('kode', $input['kode_status_pernikahan'])->exists()) {
            $res['message'] = 'Marital status not found';

            return $this->jsonFalse($res);
        }

        if (! NegaraModel::where('kode', $input['kode_negara'])->exists()) {
            $res['message'] = 'Citizenship not found';

            return $this->jsonFalse($res);
        }

        if (! AgamaModel::where('kode', $input['kode_agama'])->exists()) {
            $res['message'] = 'Religion not found';

            return $this->jsonFalse($res);
        }

        $biodata->nama = $nama;
        $biodata->tempat_lahir = $input['kode_kota'];
        $biodata->tanggal_lahir = $tanggal_lahir->toDateString();
        $biodata->kode_status_pernikahan = $input['kode_status_pernikahan'];
        $biodata->jenis_kelamin = $input['jenis_kelamin'];
        $biodata->kewarganegaraan = $input['kode_negara'];
        $biodata->kode_agama = $input['kode_agama'];
        $biodata->updated_by = $nik_login;
        $biodata->save();

        $res['message'] = 'Successfully update personal data';

        return $this->jsonTrue($res);
    }

    //# Update the Contact Information section of the user profile in mst_biodata
    //# Only the fields that are sent are updated, an empty value clears the field
    public function update_contact_information(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $nik = $input['nik'] ?? '';
        if ($nik === '') {
            $res['message'] = 'NIK is required!';

            return $this->jsonFalse($res);
        }

        $biodata = BiodataModel::find($nik);
        if (! $biodata) {
            $res['message'] = 'Employee with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        $fields = [
            'no_telp_01' => ['label' => 'Self phone number', 'max' => 15],
            'no_telp_02' => ['label' => 'Work phone number', 'max' => 15],
            'email_kantor' => ['label' => 'Office email', 'max' => 100],
            'email_pribadi' => ['label' => 'Personal email', 'max' => 100],
            'alamat_domisili' => ['label' => 'Residential address', 'max' => 300],
            'alamat_ktp' => ['label' => 'KTP address', 'max' => 300],
        ];

        foreach ($fields as $key => $field) {
            if (! array_key_exists($key, $input)) {
                continue;
            }

            $value = trim((string) ($input[$key] ?? ''));
            if ($value === '') {
                $biodata->$key = null;

                continue;
            }

            if (mb_strlen($value) > $field['max']) {
                $res['message'] = $field['label'].' must not be more than '.$field['max'].' characters';

                return $this->jsonFalse($res);
            }

            if (in_array($key, ['no_telp_01', 'no_telp_02']) && ! preg_match('/^\+?[0-9]+$/', $value)) {
                $res['message'] = $field['label'].' must only contain numbers';

                return $this->jsonFalse($res);
            }

            if (in_array($key, ['email_kantor', 'email_pribadi']) && ! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $res['message'] = $field['label'].' is not a valid email';

                return $this->jsonFalse($res);
            }

            $biodata->$key = $value;
        }

        $biodata->updated_by = $nik_login;
        $biodata->save();

        $res['message'] = 'Successfully update contact information';

        return $this->jsonTrue($res);
    }

    //# Update one family member of the user profile in trn_keluarga by its id
    //# tanggal_nikah, masih_hidup and jekel are only updated when they are sent
    public function update_family(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $id = $input['id'] ?? '';
        if ($id === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        $keluarga = TrnKeluargaModel::find($id);
        if (! $keluarga) {
            $res['message'] = 'Family member not found';

            return $this->jsonFalse($res);
        }

        foreach ([
            'nama' => 'Name',
            'relasi' => 'Relation',
            'tanggal_lahir' => 'Birth date',
            'kode_status_pernikahan' => 'Marital status',
        ] as $key => $label) {
            if (trim((string) ($input[$key] ?? '')) === '') {
                $res['message'] = $label.' is required!';

                return $this->jsonFalse($res);
            }
        }

        $nama = trim(preg_replace('/\s+/', ' ', $input['nama']));
        if (mb_strlen($nama) > 50) {
            $res['message'] = 'Name must not be more than 50 characters';

            return $this->jsonFalse($res);
        }

        if (! in_array($input['relasi'], ['Istri', 'Suami', 'Ibu', 'Ayah', 'Anak'])) {
            $res['message'] = 'Relation must be one of: Istri, Suami, Ibu, Ayah, Anak';

            return $this->jsonFalse($res);
        }

        $tanggal_lahir = $this->parse_profile_date($input['tanggal_lahir']);
        if (! $tanggal_lahir) {
            $res['message'] = 'Birth date must be in format YYYY-mm-dd';

            return $this->jsonFalse($res);
        }
        if ($tanggal_lahir->gt(now())) {
            $res['message'] = 'Birth date must not be in the future';

            return $this->jsonFalse($res);
        }

        if (! StatusPernikahanModel::where('kode', $input['kode_status_pernikahan'])->exists()) {
            $res['message'] = 'Marital status not found';

            return $this->jsonFalse($res);
        }

        if (array_key_exists('tanggal_nikah', $input)) {
            if (trim((string) ($input['tanggal_nikah'] ?? '')) === '') {
                $keluarga->tanggal_nikah = null;
            } else {
                $tanggal_nikah = $this->parse_profile_date($input['tanggal_nikah']);
                if (! $tanggal_nikah) {
                    $res['message'] = 'Marriage date must be in format YYYY-mm-dd';

                    return $this->jsonFalse($res);
                }
                $keluarga->tanggal_nikah = $tanggal_nikah->toDateString();
            }
        }

        if (array_key_exists('masih_hidup', $input)) {
            if (! in_array($input['masih_hidup'], ['yes', 'no'])) {
                $res['message'] = 'Masih hidup must be yes or no';

                return $this->jsonFalse($res);
            }
            $keluarga->hidup = $input['masih_hidup'] == 'yes' ? 1 : 0;
        }

        if (array_key_exists('jekel', $input)) {
            if (! in_array($input['jekel'], ['L', 'P'])) {
                $res['message'] = 'Gender must be L or P';

                return $this->jsonFalse($res);
            }
            $keluarga->jenis_kelamin = $input['jekel'];
        }

        $keluarga->nama_keluarga = $nama;
        $keluarga->relasi = $input['relasi'];
        $keluarga->tanggal_lahir = $tanggal_lahir->toDateString();
        $keluarga->kode_status_pernikahan = $input['kode_status_pernikahan'];
        $keluarga->updated_by = $nik_login;
        $keluarga->save();

        $res['message'] = 'Successfully update family member';

        return $this->jsonTrue($res);
    }

    //# Update one identity card of the user profile in trn_kartu_tanda_pengenal by its id
    //# tanggal_kadaluarsa is only updated when it is sent, an empty value clears it
    public function update_identity_information(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $id = $input['id'] ?? '';
        if ($id === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        $kartu = TrnKartuTandaPengenalModel::find($id);
        if (! $kartu) {
            $res['message'] = 'Identity card not found';

            return $this->jsonFalse($res);
        }

        foreach ([
            'tipe_kartu' => 'Card type',
            'nomor_kartu' => 'Card number',
        ] as $key => $label) {
            if (trim((string) ($input[$key] ?? '')) === '') {
                $res['message'] = $label.' is required!';

                return $this->jsonFalse($res);
            }
        }

        if (! in_array($input['tipe_kartu'], ['KTP', 'Kartu Keluarga', 'KITAS', 'Paspor'])) {
            $res['message'] = 'Card type must be one of: KTP, Kartu Keluarga, KITAS, Paspor';

            return $this->jsonFalse($res);
        }

        $nomor_kartu = trim($input['nomor_kartu']);
        if (mb_strlen($nomor_kartu) > 50) {
            $res['message'] = 'Card number must not be more than 50 characters';

            return $this->jsonFalse($res);
        }

        if (array_key_exists('tanggal_kadaluarsa', $input)) {
            if (trim((string) ($input['tanggal_kadaluarsa'] ?? '')) === '') {
                $kartu->tanggal_kadaluarsa = null;
            } else {
                $tanggal_kadaluarsa = $this->parse_profile_date($input['tanggal_kadaluarsa']);
                if (! $tanggal_kadaluarsa) {
                    $res['message'] = 'Expired date must be in format YYYY-mm-dd';

                    return $this->jsonFalse($res);
                }
                $kartu->tanggal_kadaluarsa = $tanggal_kadaluarsa->toDateString();
            }
        }

        $kartu->tipe_kartu = $input['tipe_kartu'];
        $kartu->nomor_kartu = $nomor_kartu;
        $kartu->updated_by = $nik_login;
        $kartu->save();

        $res['message'] = 'Successfully update identity information';

        return $this->jsonTrue($res);
    }

    //# Update one emergency contact of the user profile in trn_emergency_contact by its id
    public function update_emergency_contact(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $id = $input['id'] ?? '';
        if ($id === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        $emergency_contact = TrnEmergencyContactModel::find($id);
        if (! $emergency_contact) {
            $res['message'] = 'Emergency contact not found';

            return $this->jsonFalse($res);
        }

        $fields = [
            'nama' => ['label' => 'Name', 'max' => 100],
            'relasi' => ['label' => 'Relation', 'max' => 100],
            'nomor' => ['label' => 'Phone', 'max' => 20],
        ];

        $values = [];
        foreach ($fields as $key => $field) {
            $value = trim(preg_replace('/\s+/', ' ', (string) ($input[$key] ?? '')));
            if ($value === '') {
                $res['message'] = $field['label'].' is required!';

                return $this->jsonFalse($res);
            }

            if (mb_strlen($value) > $field['max']) {
                $res['message'] = $field['label'].' must not be more than '.$field['max'].' characters';

                return $this->jsonFalse($res);
            }

            $values[$key] = $value;
        }

        if (! preg_match('/^\+?[0-9]+$/', $values['nomor'])) {
            $res['message'] = 'Phone must only contain numbers';

            return $this->jsonFalse($res);
        }

        $emergency_contact->nama = $values['nama'];
        $emergency_contact->relasi = $values['relasi'];
        $emergency_contact->nomor = $values['nomor'];
        $emergency_contact->updated_by = $nik_login;
        $emergency_contact->save();

        $res['message'] = 'Successfully update emergency contact';

        return $this->jsonTrue($res);
    }

    //# Add one family member to the user profile in trn_keluarga
    //# tanggal_nikah, masih_hidup (default alive) and jekel are optional
    public function add_family(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        foreach ([
            'nik' => 'NIK',
            'nama' => 'Name',
            'relasi' => 'Relation',
            'tanggal_lahir' => 'Birth date',
            'kode_status_pernikahan' => 'Marital status',
        ] as $key => $label) {
            if (trim((string) ($input[$key] ?? '')) === '') {
                $res['message'] = $label.' is required!';

                return $this->jsonFalse($res);
            }
        }

        if (! BiodataModel::where('nik', $input['nik'])->exists()) {
            $res['message'] = 'Employee not found';

            return $this->jsonFalse($res);
        }

        $nama = trim(preg_replace('/\s+/', ' ', $input['nama']));
        if (mb_strlen($nama) > 50) {
            $res['message'] = 'Name must not be more than 50 characters';

            return $this->jsonFalse($res);
        }

        if (! in_array($input['relasi'], ['Istri', 'Suami', 'Ibu', 'Ayah', 'Anak'])) {
            $res['message'] = 'Relation must be one of: Istri, Suami, Ibu, Ayah, Anak';

            return $this->jsonFalse($res);
        }

        $tanggal_lahir = $this->parse_profile_date($input['tanggal_lahir']);
        if (! $tanggal_lahir) {
            $res['message'] = 'Birth date must be in format YYYY-mm-dd';

            return $this->jsonFalse($res);
        }
        if ($tanggal_lahir->gt(now())) {
            $res['message'] = 'Birth date must not be in the future';

            return $this->jsonFalse($res);
        }

        if (! StatusPernikahanModel::where('kode', $input['kode_status_pernikahan'])->exists()) {
            $res['message'] = 'Marital status not found';

            return $this->jsonFalse($res);
        }

        $tanggal_nikah = null;
        if (trim((string) ($input['tanggal_nikah'] ?? '')) !== '') {
            $tanggal_nikah = $this->parse_profile_date($input['tanggal_nikah']);
            if (! $tanggal_nikah) {
                $res['message'] = 'Marriage date must be in format YYYY-mm-dd';

                return $this->jsonFalse($res);
            }
        }

        $masih_hidup = $input['masih_hidup'] ?? 'yes';
        if (! in_array($masih_hidup, ['yes', 'no'])) {
            $res['message'] = 'Masih hidup must be yes or no';

            return $this->jsonFalse($res);
        }

        $jekel = $input['jekel'] ?? '';
        if ($jekel !== '' && ! in_array($jekel, ['L', 'P'])) {
            $res['message'] = 'Gender must be L or P';

            return $this->jsonFalse($res);
        }

        $keluarga = new TrnKeluargaModel();
        $keluarga->nik = $input['nik'];
        $keluarga->nama_keluarga = $nama;
        $keluarga->relasi = $input['relasi'];
        $keluarga->tanggal_lahir = $tanggal_lahir->toDateString();
        $keluarga->kode_status_pernikahan = $input['kode_status_pernikahan'];
        $keluarga->tanggal_nikah = $tanggal_nikah ? $tanggal_nikah->toDateString() : null;
        $keluarga->hidup = $masih_hidup == 'yes' ? 1 : 0;
        if ($jekel !== '') {
            $keluarga->jenis_kelamin = $jekel;
        }
        $keluarga->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $keluarga->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $keluarga->created_by = $nik_login;
        $keluarga->updated_by = $nik_login;
        $keluarga->save();

        $res['message'] = 'Successfully add family member';

        return $this->jsonTrue($res);
    }

    //# Add one identity card to the user profile in trn_kartu_tanda_pengenal (no scan upload)
    public function add_identity_information(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        foreach ([
            'nik' => 'NIK',
            'tipe_kartu' => 'Card type',
            'nomor_kartu' => 'Card number',
        ] as $key => $label) {
            if (trim((string) ($input[$key] ?? '')) === '') {
                $res['message'] = $label.' is required!';

                return $this->jsonFalse($res);
            }
        }

        if (! BiodataModel::where('nik', $input['nik'])->exists()) {
            $res['message'] = 'Employee not found';

            return $this->jsonFalse($res);
        }

        if (! in_array($input['tipe_kartu'], ['KTP', 'Kartu Keluarga', 'KITAS', 'Paspor'])) {
            $res['message'] = 'Card type must be one of: KTP, Kartu Keluarga, KITAS, Paspor';

            return $this->jsonFalse($res);
        }

        $nomor_kartu = trim($input['nomor_kartu']);
        if (mb_strlen($nomor_kartu) > 50) {
            $res['message'] = 'Card number must not be more than 50 characters';

            return $this->jsonFalse($res);
        }

        $tanggal_kadaluarsa = null;
        if (trim((string) ($input['tanggal_kadaluarsa'] ?? '')) !== '') {
            $tanggal_kadaluarsa = $this->parse_profile_date($input['tanggal_kadaluarsa']);
            if (! $tanggal_kadaluarsa) {
                $res['message'] = 'Expired date must be in format YYYY-mm-dd';

                return $this->jsonFalse($res);
            }
        }

        $kartu = new TrnKartuTandaPengenalModel();
        $kartu->nik = $input['nik'];
        $kartu->tipe_kartu = $input['tipe_kartu'];
        $kartu->nomor_kartu = $nomor_kartu;
        $kartu->tanggal_kadaluarsa = $tanggal_kadaluarsa ? $tanggal_kadaluarsa->toDateString() : null;
        $kartu->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $kartu->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $kartu->created_by = $nik_login;
        $kartu->updated_by = $nik_login;
        $kartu->save();

        $res['message'] = 'Successfully add identity information';

        return $this->jsonTrue($res);
    }

    //# Add one emergency contact to the user profile in trn_emergency_contact
    public function add_emergency_contact(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        if (trim((string) ($input['nik'] ?? '')) === '') {
            $res['message'] = 'NIK is required!';

            return $this->jsonFalse($res);
        }

        if (! BiodataModel::where('nik', $input['nik'])->exists()) {
            $res['message'] = 'Employee not found';

            return $this->jsonFalse($res);
        }

        $fields = [
            'nama' => ['label' => 'Name', 'max' => 100],
            'relasi' => ['label' => 'Relation', 'max' => 100],
            'nomor' => ['label' => 'Phone', 'max' => 20],
        ];

        $values = [];
        foreach ($fields as $key => $field) {
            $value = trim(preg_replace('/\s+/', ' ', (string) ($input[$key] ?? '')));
            if ($value === '') {
                $res['message'] = $field['label'].' is required!';

                return $this->jsonFalse($res);
            }

            if (mb_strlen($value) > $field['max']) {
                $res['message'] = $field['label'].' must not be more than '.$field['max'].' characters';

                return $this->jsonFalse($res);
            }

            $values[$key] = $value;
        }

        if (! preg_match('/^\+?[0-9]+$/', $values['nomor'])) {
            $res['message'] = 'Phone must only contain numbers';

            return $this->jsonFalse($res);
        }

        $emergency_contact = new TrnEmergencyContactModel();
        $emergency_contact->nik = $input['nik'];
        $emergency_contact->nama = $values['nama'];
        $emergency_contact->relasi = $values['relasi'];
        $emergency_contact->nomor = $values['nomor'];
        $emergency_contact->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $emergency_contact->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $emergency_contact->created_by = $nik_login;
        $emergency_contact->updated_by = $nik_login;
        $emergency_contact->save();

        $res['message'] = 'Successfully add emergency contact';

        return $this->jsonTrue($res);
    }

    //# Delete one emergency contact of the user profile in trn_emergency_contact by its id
    public function delete_emergency_contact(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        if ($id === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        $emergency_contact = TrnEmergencyContactModel::find($id);
        if (! $emergency_contact) {
            $res['message'] = 'Emergency contact not found';

            return $this->jsonFalse($res);
        }

        $emergency_contact->delete();

        $res['message'] = 'Successfully delete emergency contact';

        return $this->jsonTrue($res);
    }

    //# Add one job experience to the user profile in trn_pengalaman_kerja
    public function add_job_experience(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        if (trim((string) ($input['nik'] ?? '')) === '') {
            $res['message'] = 'NIK is required!';

            return $this->jsonFalse($res);
        }

        if (! BiodataModel::where('nik', $input['nik'])->exists()) {
            $res['message'] = 'Employee not found';

            return $this->jsonFalse($res);
        }

        $values = $this->validate_job_experience($input);
        if (is_string($values)) {
            $res['message'] = $values;

            return $this->jsonFalse($res);
        }

        $pengalaman_kerja = new TrnPengalamanKerjaModel();
        $pengalaman_kerja->nik = $input['nik'];
        $pengalaman_kerja->nama_jabatan = $values['nama_jabatan'];
        $pengalaman_kerja->nama_perusahaan = $values['nama_perusahaan'];
        $pengalaman_kerja->tanggal_awal = $values['tanggal_awal'];
        $pengalaman_kerja->tanggal_akhir = $values['tanggal_akhir'];
        $pengalaman_kerja->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $pengalaman_kerja->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $pengalaman_kerja->created_by = $nik_login;
        $pengalaman_kerja->updated_by = $nik_login;
        $pengalaman_kerja->save();

        $res['message'] = 'Successfully add job experience';

        return $this->jsonTrue($res);
    }

    //# Update one job experience of the user profile in trn_pengalaman_kerja, found by id. Same fields and checks as add_job_experience,
    //# the employee (nik) of the row cannot be changed
    public function update_job_experience(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $id = $input['id'] ?? '';
        if (! is_scalar($id) || trim((string) $id) === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        /** @var ?TrnPengalamanKerjaModel $pengalaman_kerja */
        $pengalaman_kerja = TrnPengalamanKerjaModel::find($id);
        if (! $pengalaman_kerja) {
            $res['message'] = 'Job experience not found';

            return $this->jsonFalse($res);
        }

        $values = $this->validate_job_experience($input);
        if (is_string($values)) {
            $res['message'] = $values;

            return $this->jsonFalse($res);
        }

        $pengalaman_kerja->nama_jabatan = $values['nama_jabatan'];
        $pengalaman_kerja->nama_perusahaan = $values['nama_perusahaan'];
        $pengalaman_kerja->tanggal_awal = $values['tanggal_awal'];
        $pengalaman_kerja->tanggal_akhir = $values['tanggal_akhir'];
        $pengalaman_kerja->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $pengalaman_kerja->updated_by = $nik_login;
        $pengalaman_kerja->save();

        $res['message'] = 'Successfully update job experience';

        return $this->jsonTrue($res);
    }

    //# Delete one job experience of the user profile in trn_pengalaman_kerja by its id
    public function delete_job_experience(Request $request): void
    {
        /** @var mixed $id */
        $id = $request->input('id');
        if (! is_scalar($id) || trim((string) $id) === '') {
            $this->jsonFalse(['message' => 'ID is required!']);

            return;
        }

        /** @var ?TrnPengalamanKerjaModel $pengalaman_kerja */
        $pengalaman_kerja = TrnPengalamanKerjaModel::find($id);
        if (! $pengalaman_kerja) {
            $this->jsonFalse(['message' => 'Job experience not found']);

            return;
        }

        $pengalaman_kerja->delete();

        $this->jsonTrue(['message' => 'Successfully delete job experience']);
    }

    //# Job experience input shared by add and update. Result: the cleaned values, or the error message as a string
    private function validate_job_experience(array $input): array|string
    {
        foreach ([
            'nama_jabatan' => 'Job title',
            'nama_perusahaan' => 'Company name',
            'tanggal_awal' => 'Start date',
            'tanggal_akhir' => 'End date',
        ] as $key => $label) {
            if (! is_scalar($input[$key] ?? null) || trim((string) $input[$key]) === '') {
                return $label.' is required!';
            }
        }

        $nama_jabatan = trim(preg_replace('/\s+/', ' ', (string) $input['nama_jabatan']));
        $nama_perusahaan = trim(preg_replace('/\s+/', ' ', (string) $input['nama_perusahaan']));
        if (mb_strlen($nama_jabatan) > 100) {
            return 'Job title must not be more than 100 characters';
        }
        if (mb_strlen($nama_perusahaan) > 100) {
            return 'Company name must not be more than 100 characters';
        }

        $tanggal_awal = $this->parse_profile_date($input['tanggal_awal']);
        if (! $tanggal_awal) {
            return 'Start date must be in format YYYY-mm-dd';
        }

        $tanggal_akhir = $this->parse_profile_date($input['tanggal_akhir']);
        if (! $tanggal_akhir) {
            return 'End date must be in format YYYY-mm-dd';
        }
        if ($tanggal_akhir->lt($tanggal_awal)) {
            return 'End date must not be before start date';
        }

        return [
            'nama_jabatan' => $nama_jabatan,
            'nama_perusahaan' => $nama_perusahaan,
            'tanggal_awal' => $tanggal_awal->toDateString(),
            'tanggal_akhir' => $tanggal_akhir->toDateString(),
        ];
    }

    //# Strict YYYY-mm-dd date, null when the format is wrong or the date doesn't exist (e.g. 2026-02-30)
    private function parse_profile_date($value)
    {
        try {
            $date = Carbon::createFromFormat('!Y-m-d', (string) $value);
        } catch (\Exception $e) {
            return null;
        }

        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    //# Add one formal education to the user profile in trn_pendidikan. Takes the same keys as education_information in
    //# user_profile_by_nik. When edukasi_terakhir is true, the employee's other rows stop being the last education
    public function add_trn_pendidikan(Request $request): void
    {
        $input = $request->all();
        $nik_login = $this->getNik($request->bearerToken());

        $values = $this->validate_education($input);
        if (is_string($values)) {
            $this->jsonFalse(['message' => $values]);

            return;
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');

        DB::transaction(function () use ($values, $nik_login, $now): void {
            if ($values['is_last_education'] === 1) {
                TrnPendidikanModel::where('nik', $values['nik'])->where('is_last_education', 1)->update([
                    'is_last_education' => 0,
                    'updated_at' => $now,
                    'updated_by' => $nik_login,
                ]);
            }

            $pendidikan = new TrnPendidikanModel();
            foreach ($values as $key => $value) {
                $pendidikan->{$key} = $value;
            }
            $pendidikan->created_at = $now;
            $pendidikan->updated_at = $now;
            $pendidikan->created_by = $nik_login;
            $pendidikan->updated_by = $nik_login;
            $pendidikan->save();
        });

        $this->jsonTrue(['message' => 'Successfully add education']);
    }

    //# Education input for add_trn_pendidikan. Result: the trn_pendidikan column values, or the error message as a string
    private function validate_education(array $input): array|string
    {
        foreach ([
            'nik' => 'NIK',
            'kode_institusi' => 'Institution',
            'kode_jurusan_pendidikan' => 'Major',
            'tingkat_edukasi' => 'Education level',
            'nilai' => 'Result',
            'tahun_mulai' => 'Start year',
            'tahun_akhir' => 'End year',
        ] as $key => $label) {
            if (! is_scalar($input[$key] ?? null) || trim((string) $input[$key]) === '') {
                return $label.' is required!';
            }
        }

        $nik = trim((string) $input['nik']);
        if (! BiodataModel::where('nik', $nik)->exists()) {
            return 'Employee not found';
        }

        $kode_institusi = trim((string) $input['kode_institusi']);
        if (! InstitusiPendidikanModel::where('kode', $kode_institusi)->exists()) {
            return 'Institution is not valid';
        }

        $kode_jurusan_pendidikan = trim((string) $input['kode_jurusan_pendidikan']);
        if (! JurusanPendidikanModel::where('kode', $kode_jurusan_pendidikan)->exists()) {
            return 'Major is not valid';
        }

        $tingkat_list = ['PRIMARY SCHOOL', 'JUNIOR HIGH SCHOOL', 'SENIOR HIGH SCHOOL', 'DIPLOMA', 'BACHELOR', 'MASTER', 'DOCTORAL', 'CERTIFICATION'];
        $tingkat_pendidikan = strtoupper(trim((string) $input['tingkat_edukasi']));
        if (! in_array($tingkat_pendidikan, $tingkat_list, true)) {
            return 'Education level must be '.implode(' / ', $tingkat_list);
        }

        $nilai_list = ['LULUS', 'TIDAK LULUS', 'BELUM LULUS'];
        $nilai = strtoupper(trim((string) $input['nilai']));
        if (! in_array($nilai, $nilai_list, true)) {
            return 'Result must be '.implode(' / ', $nilai_list);
        }

        $tahun_mulai = trim((string) $input['tahun_mulai']);
        $tahun_akhir = trim((string) $input['tahun_akhir']);
        if (! preg_match('/^\d{4}$/', $tahun_mulai)) {
            return 'Start year must be a 4 digit year';
        }
        if (! preg_match('/^\d{4}$/', $tahun_akhir)) {
            return 'End year must be a 4 digit year';
        }
        if ((int) $tahun_akhir < (int) $tahun_mulai) {
            return 'End year must not be before start year';
        }

        /** @var mixed $gpa_input */
        $gpa_input = $input['gpa_score'] ?? null;
        $gpa_score = null;
        if ($gpa_input !== null && $gpa_input !== '') {
            if (! is_numeric($gpa_input) || (float) $gpa_input < 0 || (float) $gpa_input > 999.99) {
                return 'GPA score must be a number between 0 and 999.99';
            }
            $gpa_score = round((float) $gpa_input, 2);
        }

        /** @var mixed $fakultas_input */
        $fakultas_input = $input['nama_fakultas'] ?? null;
        $nama_fakultas = is_scalar($fakultas_input) ? trim(preg_replace('/\s+/', ' ', (string) $fakultas_input)) : '';
        if (mb_strlen($nama_fakultas) > 100) {
            return 'Faculty must not be more than 100 characters';
        }

        /** @var mixed $last_input */
        $last_input = $input['edukasi_terakhir'] ?? false;
        $last = is_string($last_input) ? strtolower(trim($last_input)) : $last_input;
        if (in_array($last, [true, 1, '1', 'true', 'yes'], true)) {
            $is_last_education = 1;
        } elseif (in_array($last, [false, 0, '0', 'false', 'no', '', null], true)) {
            $is_last_education = 0;
        } else {
            return 'Last education must be true / false';
        }

        return [
            'nik' => $nik,
            'kode_institusi' => $kode_institusi,
            'kode_jurusan_pendidikan' => $kode_jurusan_pendidikan,
            'tingkat_pendidikan' => $tingkat_pendidikan,
            'nama_fakultas' => $nama_fakultas !== '' ? $nama_fakultas : null,
            'nilai' => $nilai,
            'gpa_score' => $gpa_score,
            'tahun_mulai' => $tahun_mulai,
            'tahun_akhir' => $tahun_akhir,
            'is_last_education' => $is_last_education,
        ];
    }

    public function get_new_employee(Request $request)
    {
        $input = $request->all();

        //# Accepts a single status or a list (status[]=open&status[]=approved)
        $status = $input['status'] ?? [];
        if (! is_array($status)) {
            $status = $status === '' ? [] : [$status];
        }

        foreach ($status as $value) {
            if (! in_array($value, ['open', 'approved', 'canceled'])) {
                $res['message'] = 'Status must be one of: open, approved, canceled';

                return $this->jsonFalse($res);
            }
        }

        $data = TrnNewEmployeeModel::when(isset($input['text']) && $input['text'] !== '', function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nama', 'LIKE', '%'.$input['text'].'%')
                    ->orWhere('nik_manual', 'LIKE', '%'.$input['text'].'%')
                    ->orWhere('nik_rehire', 'LIKE', '%'.$input['text'].'%');
            });
        })->when(count($status) > 0, function ($query) use ($status) {
            //# Selected statuses are OR-ed, grouped so they do not leak into the text filter
            $query->where(function ($query) use ($status) {
                if (in_array('open', $status)) {
                    $query->orWhere(function ($query) {
                        $query->whereNull('approved_at')->whereNull('canceled_at');
                    });
                }
                if (in_array('approved', $status)) {
                    $query->orWhere(function ($query) {
                        $query->whereNotNull('approved_at')->whereNull('canceled_at');
                    });
                }
                if (in_array('canceled', $status)) {
                    $query->orWhereNotNull('canceled_at');
                }
            });
        })->orderBy('created_at', 'desc')->paginate($input['limit'] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $formatted = $item->getAttributes();
                $formatted['status'] = $this->new_employee_draft_status($item);

                //# Approve button: false with the reason when approve_employee would refuse the draft.
                //# This includes the SO slot check, computed live on every list load, so a draft can turn blocked (or free) without being edited
                //# when another employee takes or leaves the same position
                $approve_block_reason = $this->new_employee_approve_block_reason($item, $formatted['status']);
                $formatted['allow_approve'] = ! isset($approve_block_reason);
                $formatted['approve_block_reason'] = $approve_block_reason;

                return $formatted;
            })
        );

        //# A nama_* next to every code of the profile, one lookup per master table for the whole page
        $data->setCollection(collect($this->new_employee_nama_tambah(['profile' => $data->getCollection()->all()])['profile']));

        $res['total_page'] = $data->lastPage();
        $res['current_page'] = $data->currentPage();
        $res['data'] = $data->items();

        return $this->jsonTrue($res);
    }

    //# Adds a nama_* next to every code field listed in NEW_EMPLOYEE_NAMA_FIELDS. [profile] holds the rows of the profile, the other keys are sections.
    //# A code without a name (empty, or not in the master table) gets null. One lookup per master table over all the codes of all the rows
    /**
     * @param array<string, array<int, array<string, mixed>>> $rows_by_section
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function new_employee_nama_tambah(array $rows_by_section): array
    {
        /** @var array<string, array<int, mixed>> $codes_by_table */
        $codes_by_table = [];
        foreach ($rows_by_section as $section => $rows) {
            foreach (self::NEW_EMPLOYEE_NAMA_FIELDS[$section] ?? [] as $field => $table) {
                foreach ($rows as $row) {
                    if (isset($row[$field]) && $row[$field] !== '') {
                        $codes_by_table[$table][] = $row[$field];
                    }
                }
            }
        }

        /** @var array<string, array<string, string>> $nama_by_table */
        $nama_by_table = [];
        foreach ($codes_by_table as $table => $codes) {
            $nama_by_table[$table] = KriteriaGajiModel::nama_by_kode($table, array_values(array_unique($codes)));
        }

        foreach ($rows_by_section as $section => $rows) {
            foreach ($rows as $index => $row) {
                foreach (self::NEW_EMPLOYEE_NAMA_FIELDS[$section] ?? [] as $field => $table) {
                    $nama_key = 'nama_'.preg_replace('/^(kode_|id_)/', '', $field);
                    $row[$nama_key] = isset($row[$field]) && $row[$field] !== '' ? ($nama_by_table[$table][$row[$field]] ?? null) : null;
                }
                $rows_by_section[$section][$index] = $row;
            }
        }

        return $rows_by_section;
    }

    //# Live check of a manual NIK while the new employee form is typed: is it free, or used by an employee or by another new employee that is not canceled?
    //# The save (new_employee_form_validation_stage_1) still refuses a used NIK; this only tells the user earlier.
    //# Query: nik (required), except_id (optional, the draft being edited, so its own NIK does not count)
    public function new_employee_nik_check(Request $request)
    {
        $nik = trim((string) $request->query('nik', ''));
        if ($nik === '') {
            return $this->jsonFalse(['message' => 'NIK is required!']);
        }
        $except_id = $request->query('except_id');

        $employee = null;
        $biodata = BiodataModel::where('nik', $nik)->first();
        if (isset($biodata)) {
            $resign = $biodata->getRawOriginal('tanggal_resign');
            $inactive = $resign && $resign != '0000-00-00' && Carbon::parse($resign)->lte(Carbon::now()->startOfDay());
            $employee = ['nik' => $biodata->nik, 'nama' => $biodata->nama, 'status' => $inactive ? 'Inactive' : 'Active'];
        }

        $draft = null;
        $other = TrnNewEmployeeModel::where('nik_manual', $nik)->whereNull('canceled_at')
            ->when(is_numeric($except_id), function ($query) use ($except_id) {
                $query->where('id', '!=', (int) $except_id);
            })->orderBy('id', 'desc')->first();
        if (isset($other)) {
            $draft = ['id' => $other->id, 'nama' => $other->nama, 'status' => isset($other->approved_at) ? 'approved' : 'open'];
        }

        return $this->jsonTrue(['data' => ['available' => ! isset($employee) && ! isset($draft), 'employee' => $employee, 'draft' => $draft]]);
    }

    public function get_new_employee_by_id(Request $request, $id)
    {
        $relations = $this->new_employee_draft_relations();

        $draft = TrnNewEmployeeModel::with(array_merge(array_values($relations), ['trn_new_employee_bpjs_kes_detail']))->where('id', $id)->first();

        if (! isset($draft)) {
            $res['message'] = 'New employee not found';

            return $this->jsonFalse($res);
        }

        $formatted = $draft->getAttributes();
        $formatted['status'] = $this->new_employee_draft_status($draft);

        //# Every section is a list of rows, hasOne relations are wrapped so the shape matches new_employee_return
        foreach ($relations as $section => $relation) {
            $related = $draft->{$relation};

            if ($related instanceof \Illuminate\Database\Eloquent\Collection) {
                $formatted[$section] = $related->map(function ($row) {
                    return $row->getAttributes();
                })->values()->toArray();
            } else {
                $formatted[$section] = isset($related) ? [$related->getAttributes()] : [];
            }
        }

        //# BPJS Kesehatan additional family (trn_new_employee_bpjs_kes_detail) is read back on the bpjs_kes row in the shape the form sends it:
        //# additional_family = 0-based positions in the family list (ordered by id, the order it was saved), additional_employee = yes when there is any.
        //# additional_family_nama = the names of those family members, in the same order
        $family_position = $draft->trn_new_employee_family->sortBy('id')->values()->pluck('id')->flip();
        $family_nama = $draft->trn_new_employee_family->pluck('nama', 'id');
        $additional_family_id = $draft->trn_new_employee_bpjs_kes_detail->sortBy('id')->pluck('id_trn_new_employee_family')
            ->filter(fn ($family_id): bool => $family_position->has($family_id))->values();
        foreach ($formatted['bpjs_kes'] as $index => $bpjs_kes) {
            $formatted['bpjs_kes'][$index]['additional_employee'] = $additional_family_id->isEmpty() ? 'no' : 'yes';
            $formatted['bpjs_kes'][$index]['additional_family'] = $additional_family_id->map(fn ($family_id): int => $family_position[$family_id])->all();
            $formatted['bpjs_kes'][$index]['additional_family_nama'] = $additional_family_id->map(fn ($family_id): ?string => $family_nama[$family_id] ?? null)->all();
        }

        //# A nama_* next to every code of the profile and of each section
        $sections =$this->new_employee_nama_tambah(['profile' => [$formatted]] + array_intersect_key($formatted, $relations));
        $formatted = array_merge($formatted, $sections['profile'][0]);
        foreach ($relations as $section => $relation) {
            $formatted[$section] = $sections[$section] ?? $formatted[$section];
        }

        $res['data'] = $formatted;

        return $this->jsonTrue($res);
    }

    //# Canceled wins over approved because cancel_employee does not block approved drafts
    private function new_employee_draft_status($draft)
    {
        if (isset($draft->canceled_at)) {
            return 'canceled';
        }

        if (isset($draft->approved_at)) {
            return 'approved';
        }

        return 'open';
    }

    //# Why a new employee draft cannot be approved, null when it can. Same checks approve_employee does before saving anything:
    //# the draft must be open, and the position (department + physical location) must have an SO detail with a free slot on tanggal_awal
    private function new_employee_approve_block_reason(TrnNewEmployeeModel $draft, string $status): ?string
    {
        if ($status === 'canceled') {
            return 'New employee has been canceled';
        }
        if ($status === 'approved') {
            return 'New employee has already been approved';
        }

        //# TEMP: SO slot check disabled, new employee can be approved without an SO
        // $trn_department = TrnDepartmentModel::where('kode_department', $draft->kode_department)->where('kode_lokasi', $draft->kode_lokasi_fisik)->first();
        // $trn_posisi = isset($trn_department) ? TrnPosisiModel::where('id_trn_department', $trn_department->id)->where('kode_posisi', $draft->kode_posisi)->first() : null;
        // if (! isset($trn_posisi)) {
        //     return 'Position is not found in the department and physical location';
        // }
        //
        // //# NIK lama rehire akan dikeluarkan dari SO, jadi tidak dihitung (same as approve_employee)
        // $nik_rehire = $draft->tipe_rekrut == 'rehire' ? $draft->nik_rehire : null;
        // if ($this->so_detail_tersedia($trn_posisi->id, Carbon::parse($draft->tanggal_awal)->format('Y-m-d'), $nik_rehire) === null) {
        //     return 'SO is not available for this position';
        // }

        //# Bank transfer without a company bank, and none can be filled: the employee would be saved without the payroll account
        foreach (TrnNewEmployeeBankAccountModel::where('id_trn_new_employee', $draft->id)->get() as $bank) {
            if ($this->perlu_bank_perusahaan($bank->getAttributes()) && $this->bank_perusahaan_default($draft->kode_perusahaan, $bank->kode_bank) === null) {
                return 'Company bank account is not set up for company '.$draft->kode_perusahaan;
            }
        }

        return null;
    }

    public function employee_workforce(Request $request)
    {
        //## there are 2 parts of the return ###
        //## first is leave summary consist of current_balance, total_balance, used balance and prev_deduction (trn_cuti_detail)
        //## second is annual leave consist of leave_periode, effective_date, expired_date, entitlement, realized, prev_deduction (trn_cuti_detail)
        //## third is annual leave transaction, one row per leave day (trn_cuti_detail) between start_date and end_date (default this year)
        //## then medical: medical_summary (active balances today), medical_plafon (trn_saldo_medical rows) and medical claims (trn_medical)
        //## then pcn_history: posted PCN header rows, the detail is user_pcn_detail
        //## last is terminasi: every trn_terminasi row of the employee with its status, so a resigned employee shows the termination
        $input = $request->all();

        $nik = $input['nik'] ?? '';
        if ($nik === '') {
            $res['message'] = 'NIK is required!';

            return $this->jsonFalse($res);
        }

        $year = Carbon::today()->year;
        $start_date = $input['start_date'] ?? '';
        $end_date = $input['end_date'] ?? '';
        $start_date = $start_date === '' ? $year.'-01-01' : $start_date;
        $end_date = $end_date === '' ? $year.'-12-31' : $end_date;
        if (! $this->is_valid_date($start_date) || ! $this->is_valid_date($end_date)) {
            $res['message'] = 'Start date and end date must be in Y-m-d format!';

            return $this->jsonFalse($res);
        }
        if ($start_date > $end_date) {
            $res['message'] = 'Start date must not be after end date!';

            return $this->jsonFalse($res);
        }

        if (! BiodataModel::where('nik', $nik)->exists()) {
            $res['message'] = 'Employee with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        $today = Carbon::today()->format('Y-m-d');
        $plafon = TrnPlafonCutiModel::with('detail.trn_cuti')->where('nik', $nik)->orderByDesc('date')->get();

        $summary = [
            'current_balance' => 0,
            'total_balance' => 0,
            'used_balance' => 0,
            'prev_deduction' => 0,
            'debt_leave' => 0,
        ];

        //# Debt leave is borrowed leave not paid off yet, same as lunasi_pinjam_cuti: tipe pinjam, ACT004, no id_plafon, not rejected / canceled
        //# Its id_plafon is filled when generate_cuti pays it off with a new plafon, then it counts in that plafon instead
        $summary['debt_leave'] = TrnCutiDetailModel::where('tipe', 'pinjam')->where('kode_activity', 'ACT004')->whereNull('id_plafon')
            ->whereHas('trn_cuti', function ($query) use ($nik) {
                $query->where('nik', $nik)->whereNull('rejected_at')->whereNull('canceled_at');
            })->count();

        $annual_leave = $plafon->map(function ($item) use ($today, &$summary) {
            //# Canceled or rejected leave does not reduce the balance, same as get_plafon_cuti
            $detail = $item->detail->filter(function ($detail) {
                return isset($detail->trn_cuti) && ! isset($detail->trn_cuti->canceled_at) && ! isset($detail->trn_cuti->rejected_at);
            });

            $prev_deduction = $detail->filter(function ($detail) use ($item) {
                return $this->is_prev_deduction_cuti($detail, $item);
            })->count();
            $realized = $detail->count() - $prev_deduction;
            $remaining = $item->amount - $prev_deduction - $realized;

            if ($item->date > $today) {
                $status = 'Upcoming';
            } elseif ($item->exp_date < $today) {
                $status = 'Expired';
            } else {
                $status = 'Active';
                $summary['total_balance'] += $item->amount;
                $summary['used_balance'] += $realized;
                $summary['prev_deduction'] += $prev_deduction;
                $summary['current_balance'] += $remaining;
            }

            return [
                'id' => $item->id,
                'leave_periode' => Carbon::parse($item->date)->format('Y'),
                'effective_date' => $item->date,
                'expired_date' => $item->exp_date,
                'entitlement' => $item->amount,
                'realized' => $realized,
                'prev_deduction' => $prev_deduction,
                'remaining' => $remaining,
                'status' => $status,
            ];
        })->values()->all();

        //# Leave transaction: every leave day of the employee in the period, all leave types, including canceled and rejected with their status
        $annual_leave_transaction = TrnCutiDetailModel::with(['trn_cuti', 'activity', 'plafon_cuti'])
            ->whereHas('trn_cuti', function ($query) use ($nik) {
                $query->where('nik', $nik);
            })
            ->whereDate('date', '>=', $start_date)
            ->whereDate('date', '<=', $end_date)
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->get()
            ->map(function ($item) use ($today) {
                $cuti = $item->trn_cuti;
                $plafon_cuti = $item->plafon_cuti;
                $leave_date = Carbon::parse($item->date)->format('Y-m-d');

                return [
                    'id' => (string) $item->id,
                    'id_cuti' => (string) $cuti->id,
                    'leave_date' => $leave_date,
                    'kode_activity' => $item->kode_activity,
                    'leave_type' => isset($item->activity) ? trim((string) $item->activity->nama) : null,
                    'tipe' => $item->tipe,
                    'status' => $this->status_leave_transaction($cuti, $leave_date, $today),
                    'advance' => $item->tipe === 'pinjam',
                    'id_plafon' => isset($plafon_cuti) ? (string) $plafon_cuti->id : null,
                    'effective_annual_leave_start' => $plafon_cuti?->date,
                    'effective_annual_leave_end' => $plafon_cuti?->exp_date,
                    'annual_leave_period' => isset($plafon_cuti) ? Carbon::parse($plafon_cuti->date)->format('Y') : null,
                    'reason' => $cuti->reason,
                    //# formatted here, otherwise the datetime is sent as UTC ISO (7 hours behind what is stored)
                    'apply_date' => isset($cuti->created_at) ? Carbon::parse($cuti->created_at)->format('Y-m-d H:i:s') : null,
                    'last_update' => isset($cuti->updated_at) ? Carbon::parse($cuti->updated_at)->format('Y-m-d H:i:s') : null,
                    'updated_by' => $cuti->updated_by,
                ];
            })->values()->all();

        //# Medical plafon is the generated balance (trn_saldo_medical), one row per medical type, period and holder, same as get_saldo_medical
        //# id_keluarga empty = employee / pooled balance, filled = balance of that family member (per_person). Remaining = amount - used
        $saldo_medical = SaldoMedicalModel::with('medical_type')->where('nik', $nik)
            ->orderByDesc('start_date')->orderBy('kode_medical')->orderBy('id_keluarga')->get();
        $template_medical = TemplateMedicalModel::whereIn('id', $saldo_medical->pluck('id_template_medical')->filter()->unique()->values()->all())
            ->get(['id', 'kode', 'nama'])->keyBy('id');
        $keluarga_saldo = TrnKeluargaModel::whereIn('id', $saldo_medical->pluck('id_keluarga')->filter()->unique()->values()->all())
            ->get(['id', 'relasi', 'nama_keluarga'])->keyBy('id');

        $medical_summary = [
            'total_plafon' => 0,
            'used' => 0,
            'remaining' => 0,
        ];

        $medical_plafon = $saldo_medical->map(function ($item) use ($today, $template_medical, $keluarga_saldo, &$medical_summary) {
            $start_date = Carbon::parse($item->start_date)->format('Y-m-d');
            $exp_date = Carbon::parse($item->exp_date)->format('Y-m-d');
            $remaining = max(0, $item->amount - $item->used);

            //# period_status is from the dates only. status adds Used Up: current period, a real plafon (amount > 0) and nothing left
            //# A Used Up row still counts in medical_summary, its period is still running
            if ($start_date > $today) {
                $period_status = 'Upcoming';
            } elseif ($exp_date < $today) {
                $period_status = 'Expired';
            } else {
                $period_status = 'Active';
                $medical_summary['total_plafon'] += $item->amount;
                $medical_summary['used'] += $item->used;
                $medical_summary['remaining'] += $remaining;
            }
            $status = ($period_status === 'Active' && $item->amount > 0 && $remaining <= 0) ? 'Used Up' : $period_status;

            $template = $template_medical[$item->id_template_medical] ?? null;
            $anggota = isset($item->id_keluarga) ? ($keluarga_saldo[$item->id_keluarga] ?? null) : null;

            return [
                'id' => (string) $item->id,
                'kode_medical' => $item->kode_medical,
                'medical_type' => $item->medical_type?->medical_type,
                'kode_template' => $template?->kode,
                'nama_template' => $template?->nama,
                'id_keluarga' => isset($item->id_keluarga) ? (string) $item->id_keluarga : null,
                'relasi' => $anggota?->relasi,
                'nama_keluarga' => $anggota?->nama_keluarga,
                'amount' => $item->amount,
                'used' => $item->used,
                'remaining' => $remaining,
                'start_date' => $start_date,
                'exp_date' => $exp_date,
                'sumber' => $item->sumber,
                'status' => $status,
                'period_status' => $period_status,
            ];
        })->values()->all();

        //# Medical that is approved by HR or still open (pending superior / waiting HR), canceled and rejected are skipped
        $medical = TrnMedicalModel::with([
            'detail.expense',
            'medical_type',
            'keluarga',
            'saldo_usage',
        ])->where('nik', $nik)
            ->whereNull('canceled_at')
            ->whereNull('rejected_superior_at')
            ->whereNull('rejected_hrd_at')
            ->orderByDesc('tgl_dokumen')
            ->get()
            ->map(function ($item) {
                $status = match (true) {
                    (bool) $item->approved_hrd_at => 'Approved by HR',
                    (bool) $item->approved_superior_at => 'Approved',
                    default => 'Pending',
                };

                return [
                    'id' => (string) $item->id,
                    'tgl_dokumen' => $item->tgl_dokumen,
                    'id_medical_type' => (string) $item->kode_medical_type,
                    'medical_type' => $item->medical_type?->medical_type,
                    'id_keluarga' => $item->id_keluarga ? (string) $item->id_keluarga : null,
                    'nama_pasien' => $item->keluarga?->nama_keluarga,
                    'hubungan_keluarga' => $item->keluarga?->relasi,
                    'diagnosa' => $item->diagnosa,
                    'klaim_total' => $item->klaim_total,
                    'klaim_total_penyesuaian' => $item->klaim_total_penyesuaian,
                    //# amount actually taken from the medical plafon, can be lower than the claim when the balance was not enough
                    'saldo_terpotong' => (float) $item->saldo_usage->sum('amount'),
                    'status' => $status,
                    'detail' => $item->detail->map(function ($detailItem) {
                        return [
                            'id' => (string) $detailItem->id,
                            'id_expense' => (string) $detailItem->kode_expense,
                            'expense' => $detailItem->expense?->nama,
                            'jumlah_klaim' => (string) $detailItem->jumlah_klaim,
                            'deskripsi' => $detailItem->deskripsi,
                        ];
                    }),
                ];
            })->values()->all();

        //# PCN history (header rows): posted PCN only, newest effective date first. Separate from job_history in user_employee_data,
        //# which is built from the riwayat tables. A row opens user_pcn_detail (GET employee_workforce_pcn/{nik}/{id})
        $pcn_history = $this->query_pcn_posted($nik)
            ->orderByDesc('tanggal_efektif')
            ->orderByDesc('id')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => (string) $item->id,
                    'no_pcn' => $item->no_pcn,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'tipe_pcn' => $item->tipe_pcn,
                    'deskripsi' => $item->deskripsi,
                    'status' => 'Posted',
                    'approved_at' => isset($item->approved_at) ? Carbon::parse($item->approved_at)->format('Y-m-d H:i:s') : null,
                ];
            })->values()->all();

        //# Termination: every row, newest effective date first, canceled and rejected included with their status
        $terminasi = TrnTerminasiModel::with('terminasi')->where('nik', $nik)
            ->orderByDesc('tanggal_efektif')
            ->orderByDesc('id')
            ->get()
            ->map(function ($item) {
                $status = match (true) {
                    isset($item->canceled_at) => 'Canceled',
                    isset($item->rejected_at) => 'Rejected',
                    isset($item->approved_at) => 'Approved',
                    default => 'Pending',
                };

                return [
                    'id' => (string) $item->id,
                    'no_terminasi' => $item->no_terminasi,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'kode_terminasi' => $item->kode_terminasi,
                    'terminasi' => $item->terminasi?->nama,
                    'deskripsi' => $item->deskripsi,
                    'proporsional_payroll' => (int) $item->proporsional_payroll,
                    'status' => $status,
                    'approved_at' => isset($item->approved_at) ? Carbon::parse($item->approved_at)->format('Y-m-d H:i:s') : null,
                    'canceled_at' => isset($item->canceled_at) ? Carbon::parse($item->canceled_at)->format('Y-m-d H:i:s') : null,
                    'canceled_reason' => $item->canceled_reason,
                    'rejected_at' => isset($item->rejected_at) ? Carbon::parse($item->rejected_at)->format('Y-m-d H:i:s') : null,
                    'rejected_reason' => $item->rejected_reason,
                ];
            })->values()->all();

        $res['nik'] = $nik;
        $res['leave_summary'] = $summary;
        $res['annual_leave'] = $annual_leave;
        $res['leave_transaction_period'] = [
            'start_date' => $start_date,
            'end_date' => $end_date,
        ];
        $res['annual_leave_transaction'] = $annual_leave_transaction;
        $res['medical_summary'] = $medical_summary;
        $res['medical_plafon'] = $medical_plafon;
        $res['medical'] = $medical;
        $res['pcn_history'] = $pcn_history;
        $res['terminasi'] = $terminasi;

        return $this->jsonTrue($res);
    }

    public function poh_by_nik(string $nik)
    {
        $biodata = BiodataModel::find($nik);

        if (! $biodata) {
            $res['message'] = 'Employee with NIK '.$nik.' not found';

            return $this->jsonFalse($res);
        }

        //# POH yang masih berlaku adalah yang tanggal_inaktif-nya kosong, riwayat diurutkan dari tanggal_efektif terbaru
        $poh = TrnPOHModel::with('provinsi')
            ->where('nik', $nik)
            ->orderBy('tanggal_efektif', 'desc')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($item) {
                return [
                    'id' => (string) $item->id,
                    'kode_provinsi' => $item->kode_provinsi,
                    'provinsi' => $item->provinsi?->nama,
                    'tanggal_efektif' => $item->tanggal_efektif,
                    'tanggal_inaktif' => $item->tanggal_inaktif,
                    'deskripsi' => $item->deskripsi,
                    'aktif' => ! isset($item->tanggal_inaktif),
                ];
            });

        $res['nik'] = $nik;
        $res['nama'] = $biodata->nama;
        $res['poh'] = $poh->firstWhere('aktif', true);
        $res['history'] = $poh->values()->all();

        return $this->jsonTrue($res);
    }

    //# Update one POH row of the user profile in trn_poh by its id
    public function update_poh(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik_login = $this->getNik($token);

        $id = $input['id'] ?? '';
        if ($id === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        $poh = TrnPOHModel::find($id);
        if (! $poh) {
            $res['message'] = 'POH not found';

            return $this->jsonFalse($res);
        }

        $kode_provinsi = trim((string) ($input['kode_provinsi'] ?? ''));
        if ($kode_provinsi === '') {
            $res['message'] = 'Province is required!';

            return $this->jsonFalse($res);
        }

        if (! ProvinsiModel::where('kode', $kode_provinsi)->exists()) {
            $res['message'] = 'Province not found';

            return $this->jsonFalse($res);
        }

        $tanggal_efektif = trim((string) ($input['tanggal_efektif'] ?? ''));
        if ($tanggal_efektif === '') {
            $res['message'] = 'Effective date is required!';

            return $this->jsonFalse($res);
        }

        $tanggal_inaktif = trim((string) ($input['tanggal_inaktif'] ?? ''));
        foreach ([['Effective date', $tanggal_efektif], ['Inactive date', $tanggal_inaktif]] as [$label, $value]) {
            if ($value !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                $res['message'] = $label.' must be formatted as yyyy-MM-dd';

                return $this->jsonFalse($res);
            }
        }

        if ($tanggal_inaktif !== '' && $tanggal_inaktif < $tanggal_efektif) {
            $res['message'] = 'Inactive date must not be earlier than effective date';

            return $this->jsonFalse($res);
        }

        $deskripsi = trim((string) ($input['deskripsi'] ?? ''));

        $poh->kode_provinsi = $kode_provinsi;
        $poh->tanggal_efektif = $tanggal_efektif;
        $poh->tanggal_inaktif = $tanggal_inaktif === '' ? null : $tanggal_inaktif;
        $poh->deskripsi = $deskripsi === '' ? null : $deskripsi;
        $poh->updated_by = $nik_login;
        $poh->save();

        $res['message'] = 'Successfully update POH';

        return $this->jsonTrue($res);
    }

    //# Delete one POH row of the user profile in trn_poh by its id; the active POH stays (employee movement and termination need it)
    public function delete_poh(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        if ($id === '') {
            $res['message'] = 'ID is required!';

            return $this->jsonFalse($res);
        }

        $poh = TrnPOHModel::find($id);
        if (! $poh) {
            $res['message'] = 'POH not found';

            return $this->jsonFalse($res);
        }

        if (! isset($poh->tanggal_inaktif)) {
            $res['message'] = 'The active POH cannot be deleted, edit it instead';

            return $this->jsonFalse($res);
        }

        $poh->delete();

        $res['message'] = 'Successfully delete POH';

        return $this->jsonTrue($res);
    }

    //# Status of one leave day: canceled and rejected first, then a cancel request still waiting, then final approval
    //# Final approval is approved_final_at (same as approved_at when no extra approval is needed, e.g. not potong gaji)
    //# An approved day that is today or already passed is Realized, a future one is Approved
    private function status_leave_transaction(TrnCutiModel $cuti, string $leave_date, string $today): string
    {
        if (isset($cuti->canceled_at) || isset($cuti->cancel_approved_at)) {
            return 'Canceled';
        }
        if (isset($cuti->rejected_at)) {
            return 'Rejected';
        }
        if (isset($cuti->cancel_requested_at) && ! isset($cuti->cancel_rejected_at)) {
            return 'Cancel Requested';
        }
        if (isset($cuti->approved_final_at)) {
            return $leave_date <= $today ? 'Realized' : 'Approved';
        }
        if (isset($cuti->approved_at)) {
            return 'Waiting Final Approval';
        }

        return 'Pending';
    }

    //# request input can be an array or another type, only a real Y-m-d string is valid
    private function is_valid_date(mixed $date): bool
    {
        if (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        $parsed = \DateTime::createFromFormat('Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    //# A leave detail is a previous deduction of its plafon when it was made before that plafon was created
    //# Detail time is created_at, or updated_at when created_at is empty. Without both it is never a previous deduction
    //# Plafon time is created_at, or 00:00 of its effective date when created_at is empty
    private function is_prev_deduction_cuti($detail, $plafon)
    {
        $waktu_detail = $detail->created_at ?? $detail->updated_at;
        if (! isset($waktu_detail)) {
            return false;
        }

        $waktu_plafon = $plafon->created_at ?? $plafon->date;

        return Carbon::parse($waktu_detail)->lt(Carbon::parse($waktu_plafon));
    }
}
