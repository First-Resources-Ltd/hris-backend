<?php

namespace App\Http\Controllers;

use App\Models\BiodataModel;
use App\Models\KomponenGajiModel;
use App\Models\KPPModel;
use App\Models\NPWPPerusahaanModel;
use App\Models\TrnCutoffDateModel;
use App\Models\TrnGajiFinalDetailModel;
use App\Models\TrnPPhMonthlyModel;
use App\Models\TrnTunjanganModel;
use App\Models\TipeKaryawanModel;
use App\Services\BonusThrCalculator;
use App\Http\Middleware\CheckAccess;
use App\Models\TrnTemplateReportDetailModel;
use App\Models\TrnTemplateReportModel;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ReportController extends BaseController
{
    ## ID TKU pemotong (22 digit), NPWP pemotong = 16 digit pertama. Dipakai report bupot bulanan dan final
    private const ID_TKU_PEMOTONG = "0015550346218000000001";

    private const FINAL_HEADERS = [
        'Pemberi Kerja Selanjutnya', 'Masa Pajak Awal', 'Masa Pajak Akhir', 'Tahun Pajak',
        'WNI/WNA', 'No. Paspor', 'NPWP', 'Status PTKP', 'Posisi', 'Kode Objek Pajak',
        'Status Bukti Potong', 'Jumlah Bulan Bekerja', 'Gaji', 'Opsi Gross Up', 'Tunjangan PPh',
        'Tunjangan Lainnya / Lembur', 'Honorarium', 'Asuransi', 'Natura',
        'Tantiem, Bonus, Gratifikasi, THR', 'Iuran Pensiun atau Biaya THT/JHT', 'Zakat',
        'Nomor Bukti Potong Sebelumnya', 'Fasilitas Pajak', 'PPh Pasal 21*',
        'ID TKU Pemotong', 'Tanggal Pemotongan',
    ];

    public function report_gaji_final(Request $request)
    {

        $input = $request->all();

        $this->fieldValidation("Report", $input, ["date" => "required|date"]);

        $date_proses = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $date_proses->copy()->addMonth(-1)->month)->whereYear('date', $date_proses->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        $text_input = [];
        if (isset($input["text"])) {
            $text_input = explode(";", $input["text"]);
        }

        $komponen_gaji = KomponenGajiModel::where('aktif', 1)->get();

        $biodata = BiodataModel::with([
            'trn_gaji_final' => function ($query) use ($date_proses) {
                $query->with([
                    'detail.komponen_gaji',
                    'detail_perusahaan' => function ($query) {
                        $query->with([
                            "perusahaan",
                            "lokasi"
                        ]);
                    },
                    'trn_posisi.trn_department' => function ($query) {
                        $query->with([
                            "department",
                            "lokasi"
                        ]);
                    },
                ])->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
            },
            'trn_gaji_final_rapel' => function ($query) use ($date_proses, $date_posting_last_month) {
                $query->with([
                    'detail.komponen_gaji'
                ])->whereHas('detail', function ($query) use ($date_proses) {
                    $query->where(function ($query) use ($date_proses) {
                        $query->whereNull("tanggal_bayar")->orWhere(function ($query) use ($date_proses) {
                            $query->whereYear("tanggal_bayar", $date_proses->year)->whereMonth("tanggal_bayar", $date_proses->month);
                        });
                    });
                })->where(function ($query) use ($date_posting_last_month) {
                    $query->whereMonth('tanggal_periode', $date_posting_last_month->month)->whereYear('tanggal_periode', $date_posting_last_month->year);
                });
            },

            'riwayat_detail_perusahaan_first',
            'riwayat_posisi_first',
            'riwayat_tingkat_jabatan_first',
            'riwayat_tipe_karyawan_first',

            'trn_kpp' =>function ($query) use ($date_posting, $date_posting_last_month) {
                $query->with('kpp')->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            },

            'trn_ptkp_one' => function ($query) use ($date_posting) {
                $query->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            }
        ])->where(function ($query) use ($date_posting, $date_posting_last_month) {
            $query->where(function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereNull('tanggal_resign')->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_resign', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                            $query->whereYear('tanggal_resign', '=', $date_posting->year)->whereMonth('tanggal_resign', '>=', $date_posting->month);
                        });
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->where(function ($query) use ($date_posting) {
                        $query->whereHas('riwayat_detail_perusahaan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('riwayat_posisi_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('riwayat_tingkat_jabatan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('riwayat_tipe_karyawan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        });
                    });
                });
            })->orWhere(function ($query) use ($date_posting_last_month) {
                $query->whereMonth('tanggal_resign', '=', $date_posting_last_month->month)->whereYear('tanggal_resign', '=', $date_posting_last_month->year)
                ->whereHas('riwayat_detail_perusahaan_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                })->whereHas('riwayat_posisi_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                })->whereHas('riwayat_tingkat_jabatan_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                })->whereHas('riwayat_tipe_karyawan_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                });
            });
        })->when(isset($input["text"]), function ($query) use ($text_input) {
            $query->where(function ($query) use ($text_input) {
                foreach ($text_input as $index => $text) {
                    if ($index == 0) {
                        $query->where(function ($query) use ($text) {
                            $query->where('nik', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%')->orWhereHas('riwayat_detail_perusahaan.detail_perusahaan', function ($query) use ($text) {
                                $query->whereHas('perusahaan', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_posisi.trn_posisi.trn_department', function ($query) use ($text) {
                                $query->whereHas('department', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_tingkat_jabatan', function ($query) use ($text) {
                                $query->where('kode_tingkat_jabatan', 'LIKE', '%'.$text.'%');
                            })->orWhereHas('riwayat_tipe_karyawan', function ($query) use ($text) {
                                $query->where('kode_tipe_karyawan', 'LIKE', '%'.$text.'%');
                            });
                        });
                    }
                    else {
                        $query->orWhere(function ($query) use ($text) {
                            $query->where('nik', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%')->orWhereHas('riwayat_detail_perusahaan.detail_perusahaan', function ($query) use ($text) {
                                $query->whereHas('perusahaan', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_posisi.trn_posisi.trn_department', function ($query) use ($text) {
                                $query->whereHas('department', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_tingkat_jabatan', function ($query) use ($text) {
                                $query->where('kode_tingkat_jabatan', 'LIKE', '%'.$text.'%');
                            })->orWhereHas('riwayat_tipe_karyawan', function ($query) use ($text) {
                                $query->where('kode_tipe_karyawan', 'LIKE', '%'.$text.'%');
                            });
                        });
                    }      
                }
            });
        })->orderBy('nik')->get()->map(function ($item) use ($date_posting, $date_posting_last_month, $komponen_gaji) {

            $detail_komponen_gaji = [];

            $total_income = 0;
            $total_deduction = 0;
            $total_income_upah = 0;
            $total_deduction_upah = 0;
            $total_income_thp = 0;
            $total_deduction_thp = 0;
            $total_income_thp_upah = 0;
            $total_deduction_thp_upah = 0;
            $total_income_thp_non_upah = 0;
            $total_deduction_thp_non_upah = 0;
            $total_income_thp_ik = 0;
            $total_deduction_thp_ik = 0;
            $total_income_non_thp = 0;
            $total_deduction_non_thp = 0;

            foreach ($komponen_gaji as $kg) {
                $detail_komponen_gaji[$kg->kode. " (".$kg->nama.")"] = 0;
            }

            if (isset($item->trn_gaji_final)) {
                foreach ($item->trn_gaji_final->detail as $detail) {

                    if ($detail->komponen_gaji->iod == "Income") {
                        $total_income += $detail->upah;
                    }
                    else {
                        $total_deduction += $detail->upah;
                    }

                    if ($detail->komponen_gaji->tipe_pembayaran == "Upah") {
                        if ($detail->komponen_gaji->iod == "Income") {
                            $total_income_upah += $detail->upah;
                        }
                        else {
                            $total_deduction_upah += $detail->upah;
                        }
                    }

                    if ($detail->komponen_gaji->take_home_pay == 1) {

                        if ($detail->komponen_gaji->tipe_pembayaran == "Upah") {
                            if ($detail->komponen_gaji->iod == "Income") {
                                $total_income_thp_upah += $detail->upah;
                            }
                            else {
                                $total_deduction_thp_upah += $detail->upah;
                            }
                        }
                        else if ($detail->komponen_gaji->tipe_pembayaran == "Non Upah") {
                            if ($detail->komponen_gaji->iod == "Income") {
                                $total_income_thp_non_upah += $detail->upah;
                            }
                            else {
                                $total_deduction_thp_non_upah += $detail->upah;
                            }
                        }
                        else {
                            if ($detail->komponen_gaji->iod == "Income") {
                                $total_income_thp_ik += $detail->upah;
                            }
                            else {
                                $total_deduction_thp_ik += $detail->upah;
                            }
                        }

                        ## Ini untuk hitung THP total
                        if ($detail->komponen_gaji->iod == "Income") {
                            $total_income_thp += $detail->upah;
                        }
                        else {
                            $total_deduction_thp += $detail->upah;
                        }
                    }
                    else {
                        if ($detail->komponen_gaji->iod == "Income") {
                            $total_income_non_thp += $detail->upah;
                        }
                        else {
                            $total_deduction_non_thp += $detail->upah;
                        }
                    }

                    if (isset($detail_komponen_gaji[$detail->kode_komponen_gaji. " (".$detail->komponen_gaji->nama.")"])) {
                        $detail_komponen_gaji[$detail->kode_komponen_gaji. " (".$detail->komponen_gaji->nama.")"] = $detail->upah;
                    }
                }
            }

            $tanggal_awal = collect([
                $item->riwayat_detail_perusahaan_first->tanggal_awal,
                $item->riwayat_posisi_first->tanggal_awal,
                $item->riwayat_tingkat_jabatan_first->tanggal_awal,
                $item->riwayat_tipe_karyawan_first->tanggal_awal
            ]);

            $lowest = $tanggal_awal->filter()
            ->map(fn ($date) => Carbon::parse($date))
            ->min();

            $end_of_month = $date_posting_last_month->copy()->endOfMonth();

            if ($lowest->gt($date_posting_last_month) && $lowest->lte($end_of_month)) {
                if (isset($item->trn_gaji_final_rapel) && count($item->trn_gaji_final_rapel) > 0) {
                    foreach ($item->trn_gaji_final_rapel as $trn_gaji_final_rapel) {
                        foreach ($trn_gaji_final_rapel->detail as $detail) {
                            if ($detail->komponen_gaji->iod == "Income") {
                                $total_income += $detail->upah;
                            }
                            else {
                                $total_deduction += $detail->upah;
                            }

                            if ($detail->komponen_gaji->tipe_pembayaran == "Upah") {
                                if ($detail->komponen_gaji->iod == "Income") {
                                    $total_income_upah += $detail->upah;
                                }
                                else {
                                    $total_deduction_upah += $detail->upah;
                                }
                            }

                            if ($detail->komponen_gaji->take_home_pay == 1) {

                                if ($detail->komponen_gaji->tipe_pembayaran == "Upah") {
                                    if ($detail->komponen_gaji->iod == "Income") {
                                        $total_income_thp_upah += $detail->upah;
                                    }
                                    else {
                                        $total_deduction_thp_upah += $detail->upah;
                                    }
                                }
                                else if ($detail->komponen_gaji->tipe_pembayaran == "Non Upah") {
                                    if ($detail->komponen_gaji->iod == "Income") {
                                        $total_income_thp_non_upah += $detail->upah;
                                    }
                                    else {
                                        $total_deduction_thp_non_upah += $detail->upah;
                                    }
                                }
                                else {
                                    if ($detail->komponen_gaji->iod == "Income") {
                                        $total_income_thp_ik += $detail->upah;
                                    }
                                    else {
                                        $total_deduction_thp_ik += $detail->upah;
                                    }
                                }

                                ## Ini untuk hitung THP total
                                if ($detail->komponen_gaji->iod == "Income") {
                                    $total_income_thp += $detail->upah;
                                }
                                else {
                                    $total_deduction_thp += $detail->upah;
                                }
                            }
                            else {
                                if ($detail->komponen_gaji->iod == "Income") {
                                    $total_income_non_thp += $detail->upah;
                                }
                                else {
                                    $total_deduction_non_thp += $detail->upah;
                                }
                            }

                            if (isset($detail_komponen_gaji[$detail->kode_komponen_gaji. " (".$detail->komponen_gaji->nama.")"])) {
                                $detail_komponen_gaji[$detail->kode_komponen_gaji. " (".$detail->komponen_gaji->nama.")"] += $detail->upah;
                            }
                        }
                    }
                }
            }

            return [
                "nik" => $item->nik,
                "nama" => $item->nama,
                "id_trn_gaji_final" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->id : null,
                "tanggal_posting" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->tanggal_posting : null,
                "tanggal_periode" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->tanggal_periode : null,
                "tanggal_bergabung" => $item->tanggal_bergabung,
                "tanggal_resign" => $item->tanggal_resign,
                "id_detail_perusahaan" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->id : null,
                "kode_perusahaan" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->perusahaan->kode : null,
                "nama_perusahaan" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->perusahaan->nama : null,
                "kode_lokasi_payroll" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->lokasi->kode : null,
                "nama_lokasi_payroll" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->lokasi->nama : null,
                "id_trn_posisi" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->id : null,
                "kode_posisi" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->posisi->kode : null,
                "nama_posisi" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->posisi->nama : null,
                "id_trn_department" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->id : null,
                "kode_department" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->department->kode : null,
                "nama_department" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->department->nama : null,
                "kode_lokasi_fisik" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->lokasi->kode : null,
                "nama_lokasi_fisik" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->lokasi->nama : null,
                "kode_tingkat_jabatan" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->kode_tingkat_jabatan : null,
                "kode_tipe_karyawan" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->kode_tipe_karyawan : null,
                "kode_kpp" => isset($item->trn_kpp) ? $item->trn_kpp->kpp->kode : null,
                "nama_kpp" => isset($item->trn_kpp) ? $item->trn_kpp->kpp->nama : null,
                "npwp" => $item->nomor_npwp,
                ...$detail_komponen_gaji,
                "kode_ptkp" => isset($item->trn_ptkp_one) ? $item->trn_ptkp_one->kode_tipe_ptkp : null,
                "total_income" => $total_income_thp,
                "total_deduction" => $total_deduction_thp,
                "total_thp" => $total_income_thp - $total_deduction_thp,
                "total_thp_upah" => $total_income_thp_upah - $total_deduction_thp_upah,
                "total_thp_non_upah" => $total_income_thp_non_upah - $total_deduction_thp_non_upah,
                "total_thp_ik" => $total_income_thp_ik - $total_deduction_thp_ik,
                "total_non_thp" => $total_income_non_thp - $total_deduction_non_thp
            ];
        });

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $komponen_gaji_header = KomponenGajiModel::where('aktif', 1)->get()->map(function ($item) {
            return $item->kode. " (".$item->nama.")";
        })->toArray();

        $header = [
            "nik",
            "nama",
            "id_trn_gaji_final",
            "tanggal_posting",
            "tanggal_periode",
            "tanggal_bergabung",
            "tanggal_resign",
            "id_detail_perusahaan",
            "kode_perusahaan",
            "nama_perusahaan",
            "kode_lokasi_payroll",
            "nama_lokasi_payroll",
            "id_trn_posisi",
            "kode_posisi",
            "nama_posisi",
            "id_trn_department",
            "kode_department",
            "nama_department",
            "kode_lokasi_fisik",
            "nama_lokasi_fisik",
            "kode_tingkat_jabatan",
            "kode_tipe_karyawan",
            "kode_kpp",
            "nama_kpp",
            "npwp",
            ...$komponen_gaji_header,
            "kode_ptkp",
            "total_income",
            "total_deduction",
            "total_thp",
            "total_thp_upah",
            "total_thp_non_upah",
            "total_thp_ik",
            "total_non_thp",
        ];

        if (count($biodata) > 0) {

            // Build the full 2D array (headers + all rows) in one go
            $rows[] = $header;

            foreach ($biodata as $bio) {
                $rows[] = array_map(fn ($header) => $bio[$header] ?? null, $header);
            }
            // Single write call instead of 5000+
            $sheet->fromArray($rows, null, 'A1');
        }

        $writer = new Xlsx($spreadsheet);
        ob_start();
        // Storage::disk('public')->path('test.xlsx') untuk save di local dulu
        
        // php://output untuk dikirim ke api
        $writer->save('php://output');
        $excelContent = ob_get_clean();
        $base64ExcelContent = base64_encode($excelContent);
        
        $res["file"] = $base64ExcelContent;
        // $res["data"] = $biodata;
        $this->jsonTrue($res);
    }

    ## Bonus / THR analysis of the month of [date], data only (the frontend builds the Excel), from trn_tunjangan (posted and unposted).
    ## Company, position, level, employee type, join / resign date are the ones saved on the bonus / THR row, location is the payroll location.
    ## Same response shape as report_gaji_final_return: "groups" describes the flexible component columns (take home pay components found
    ## in the data and in the current salary, by iod, sorted by code), each row has "komponen" {kode: {upah, current}}: upah is what the bonus /
## THR pays (null when the component is only in the current salary), current is the rate of the latest salary decree (null when it has none)
    ## Optional filter: id_grup_tunjangan. A row that is not posted has no saved detail, its amounts are calculated the same way as posting
    ## and the row has is_preview = true (nothing is saved)
    public function bonus_thr_analysis(Request $request): void
    {
        $input = $request->all();

        $this->fieldValidation("Report", $input, ["date" => "required|date", "tanggal_proses" => "nullable|date", "id_grup_tunjangan" => "nullable|integer"]);

        /** @var BonusThrCalculator $calculator */
        $calculator = resolve(BonusThrCalculator::class);

        $date_proses = Carbon::parse($input["date"]);

        ## date picks the month of the rows, tanggal_proses is the end of the days counted for the THR proration of rows not posted yet (date when it is not sent)
        $tanggal_proses = Carbon::parse(!empty($input["tanggal_proses"]) ? $input["tanggal_proses"] : $input["date"]);

        ## KPP / PTKP as of the cutoff of the month, end of month when the cutoff is not set
        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();
        $date_posting = isset($cutoff) ? Carbon::parse($cutoff->date) : $date_proses->copy()->endOfMonth();

        $biodata_relasi = $calculator->biodataRelations($date_posting, $tanggal_proses);

        $tunjangan = TrnTunjanganModel::with([
            'detail.komponen_gaji',
            'trn_detail_perusahaan.perusahaan',
            'trn_detail_perusahaan.lokasi',
            'trn_posisi.posisi',
            'trn_posisi.trn_department.department',
            'biodata.agama',
            'biodata.trn_kpp' => function ($query) use ($date_posting) {
                $query->with('kpp')->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            },
            'biodata.trn_ptkp_one' => function ($query) use ($date_posting) {
                $query->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            },
            'grup_tunjangan.komponen_tunjangan.komponen_gaji',
            'grup_tunjangan.tunjangan',
            ## Salary template and adjustments of the period, only needed for the preview of rows that are not posted
            'biodata.trn_penyesuaian_gaji' => $biodata_relasi['trn_penyesuaian_gaji'],
            'biodata.trn_template_gaji' => $biodata_relasi['trn_template_gaji'],
        ])->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year)
            ->when(isset($input["id_grup_tunjangan"]) && $input["id_grup_tunjangan"] !== '', function ($query) use ($input) {
                $query->where('id_grup_tunjangan', $input["id_grup_tunjangan"]);
            })
            ## NIK or name, several values separated by ; (shared with the Bonus / THR list)
            ->searchKaryawan($input["text"] ?? null)
            ->orderBy('nik')->orderBy('id_grup_tunjangan')->get();

        $tipe_karyawan = TipeKaryawanModel::pluck('nama', 'kode');

        ## [grup][kode] => nama, only take home pay components found in the data
        $kolom = ["income_thp" => [], "deduction_thp" => []];

        ## kode => true for components that have a current salary for someone (they get a "(Current)" column)
        /** @var array<string, bool> $kolom_current */
        $kolom_current = [];

        ## kode => true for components that someone is paid as bonus / THR. A component only in the current salary (I01, I31, ...) has
        ## has_upah = false: its plain column would be empty (upah null) for every row, so the frontend leaves it out and shows "(Current)" only
        /** @var array<string, bool> $kolom_upah */
        $kolom_upah = [];

        $komponen_gaji = KomponenGajiModel::get()->keyBy('kode');

        $rows = [];
        foreach ($tunjangan as $index => $item) {
            $komponen = [];
            $total = ["income_thp" => 0, "deduction_thp" => 0];
            $is_posted = isset($item->tanggal_posting);

            ## Posted: saved detail. Not posted: no saved detail yet, calculate it like posting does
            $baris = [];
            if ($is_posted) {
                foreach ($item->detail as $detail) {
                    $baris[] = ["kode" => $detail->kode_komponen_gaji, "upah" => $detail->upah, "take_home_pay" => $detail->take_home_pay];
                }
            } else {
                foreach ($calculator->preview($item, $tanggal_proses) as $r) {
                    $baris[] = ["kode" => $r["kode_komponen_gaji"], "upah" => $r["upah"], "take_home_pay" => $r["take_home_pay"]];
                }
            }

            foreach ($baris as $r) {
                $komponen_detail = $komponen_gaji->get($r["kode"]);

                if ($r["take_home_pay"] != 1 || !isset($komponen_detail)) {
                    continue;
                }

                $kode = $r["kode"];
                $grup = $komponen_detail->iod == "Income" ? "income_thp" : "deduction_thp";

                $kolom[$grup][$kode] = $komponen_detail->nama;
                $komponen[$kode] = ["upah" => ($komponen[$kode]["upah"] ?? 0) + (int)$r["upah"], "current" => null];
                $total[$grup] += (int)$r["upah"];
            }

            ## Current salary: the salary decree group the THR is calculated from (BonusThrCalculator::komponenGajiBerlaku: the group in force on the
            ## date the THR counts to, the resign date of a resigned employee), the rate before prorate. Take home pay components only, the same
            ## columns as the bonus. upah is null for a component that is only in the current salary (nothing paid as bonus / THR)
            $sk_berlaku = isset($item->biodata) ? $calculator->komponenGajiBerlaku($item->biodata, $tanggal_proses) : collect();

            foreach ($sk_berlaku as $kode => $trn_komponen) {
                $kode = (string)$kode;
                $komponen_detail = $komponen_gaji->get($kode);

                if (!isset($komponen_detail) || $komponen_detail->take_home_pay != 1 || (int)$trn_komponen->upah == 0) {
                    continue;
                }

                $grup = $komponen_detail->iod == "Income" ? "income_thp" : "deduction_thp";

                $kolom[$grup][$kode] = $komponen_detail->nama;
                $kolom_current[$kode] = true;
                $komponen[$kode] = ["upah" => $komponen[$kode]["upah"] ?? null, "current" => (int)$trn_komponen->upah];
            }

            ## kode => true for components that some row pays as bonus / THR (the plain column, not the "(Current)" one)
            foreach ($komponen as $kode => $nilai) {
                if (isset($nilai["upah"])) {
                    $kolom_upah[(string)$kode] = true;
                }
            }

            $detail_perusahaan = $item->trn_detail_perusahaan;
            $department = $item->trn_posisi?->trn_department?->department;
            $kpp = $item->biodata?->trn_kpp?->kpp;

            $rows[] = [
                "no" => $index + 1,
                "id_trn_tunjangan" => $item->id,
                "kode_perusahaan" => $detail_perusahaan?->perusahaan?->kode,
                "nama_perusahaan" => $detail_perusahaan?->perusahaan?->nama,
                "kode_organisasi" => $department?->kode,
                "nama_organisasi" => $department?->nama,
                "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                "kode_jabatan" => $item->trn_posisi?->posisi?->kode,
                "nama_jabatan" => $item->trn_posisi?->posisi?->nama,
                "kode_tipe_karyawan" => $item->kode_tipe_karyawan,
                "nama_tipe_karyawan" => $tipe_karyawan[$item->kode_tipe_karyawan] ?? $item->kode_tipe_karyawan,
                "kode_lokasi" => $detail_perusahaan?->lokasi?->kode,
                "nama_lokasi" => $detail_perusahaan?->lokasi?->nama,
                "nik" => $item->nik,
                "nama" => $item->biodata?->nama,
                "agama" => $item->biodata?->agama?->nama,
                ## resign date saved on the bonus / THR row, empty when not resigned
                "tanggal_resign" => $item->tanggal_resign,
                "kode_kpp" => $kpp?->kode,
                "nama_kpp" => $kpp?->nama,
                "kode_ptkp" => $item->biodata?->trn_ptkp_one?->kode_tipe_ptkp,
                "tanggal_bergabung" => $item->tanggal_bergabung,
                "id_grup_tunjangan" => $item->id_grup_tunjangan,
                "nama_tunjangan" => $item->grup_tunjangan?->nama,
                "tanggal_posting" => $item->tanggal_posting,
                "is_posted" => $is_posted,
                ## amounts of a row that is not posted are calculated, not saved
                "is_preview" => !$is_posted,
                ## no currency in the data, every amount is rupiah
                "currency" => "IDR",
                ## {kode: {upah, current}}, columns are described in "groups", a component missing here is 0
                "komponen" => (object)$komponen,
                "total_income_thp" => $total["income_thp"],
                "total_deduction_thp" => $total["deduction_thp"],
                "total_thp" => $total["income_thp"] - $total["deduction_thp"],
            ];
        }

        ## Column groups in display order, empty groups are left out, components sorted by code
        $judul = ["income_thp" => "Income THP", "deduction_thp" => "Deduction THP"];
        $groups = [];
        foreach ($judul as $grup => $title) {
            if (count($kolom[$grup]) == 0) {
                continue;
            }

            ksort($kolom[$grup]);
            $groups[] = [
                "key" => $grup,
                "title" => $title,
                "total_key" => "total_" . $grup,
                "komponen" => collect($kolom[$grup])->map(fn(string $nama, string|int $kode): array => [
                    "kode" => (string)$kode,
                    "nama" => $nama,
                    "has_current" => isset($kolom_current[(string)$kode]),
                    "has_upah" => isset($kolom_upah[(string)$kode]),
                ])->values(),
            ];
        }

        $res["groups"] = $groups;
        $res["data"] = $rows;
        $this->jsonTrue($res);
    }

    public function report_gaji_final_return (Request $request)
    {
        $input = $request->all();

        $this->fieldValidation("Report", $input, ["date" => "required|date"]);

        $date_proses = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $date_proses->copy()->addMonth(-1)->month)->whereYear('date', $date_proses->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        $text_input = [];
        if (isset($input["text"])) {
            $text_input = explode(";", $input["text"]);
        }

        ## All components (not only aktif), a component made inactive can still have amounts in the month
        $komponen_gaji = KomponenGajiModel::get()->keyBy('kode');
        $tipe_karyawan = TipeKaryawanModel::pluck('nama', 'kode');

        ## Group of a component column: iod + take_home_pay, e.g. income_thp, deduction_non_thp. null when the component is unknown
        $grup_komponen = function (string $kode) use ($komponen_gaji): ?string {
            $komponen = $komponen_gaji->get($kode);

            if (!isset($komponen)) {
                return null;
            }

            return ($komponen->iod == "Income" ? "income" : "deduction") . ($komponen->take_home_pay == 1 ? "_thp" : "_non_thp");
        };

        ## [grup][kode] => has_current, filled while reading the rows, only components with an amount get a column
        $kolom = ["income_thp" => [], "deduction_thp" => [], "income_non_thp" => [], "deduction_non_thp" => []];

        $biodata = BiodataModel::with([
            'trn_gaji_final' => function ($query) use ($date_proses) {
                $query->with([
                    'detail.komponen_gaji',
                    'detail_perusahaan' => function ($query) {
                        $query->with([
                            "perusahaan",
                            "lokasi"
                        ]);
                    },
                    'trn_posisi.posisi',
                    'trn_posisi.trn_department' => function ($query) {
                        $query->with([
                            "department",
                            "lokasi"
                        ]);
                    },
                ])->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
            },
            'agama',
            ## Current salary = the salary rates hitung_gaji uses (PayrollController::biodata_gaji_relations), as of the cutoff date
            'trn_template_gaji' => function ($query) use ($date_posting) {
                $query->with([
                    'trn_komponen_gaji' => function ($query) use ($date_posting) {
                        $query->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'));
                    },
                    'template_gaji.detail',
                ])->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc');
            },
            'trn_gaji_final_rapel' => function ($query) use ($date_proses, $date_posting_last_month) {
                $query->with([
                    'detail.komponen_gaji'
                ])->whereHas('detail', function ($query) use ($date_proses) {
                    $query->where(function ($query) use ($date_proses) {
                        $query->whereNull("tanggal_bayar")->orWhere(function ($query) use ($date_proses) {
                            $query->whereYear("tanggal_bayar", $date_proses->year)->whereMonth("tanggal_bayar", $date_proses->month);
                        });
                    });
                })->where(function ($query) use ($date_posting_last_month) {
                    $query->whereMonth('tanggal_periode', $date_posting_last_month->month)->whereYear('tanggal_periode', $date_posting_last_month->year);
                });
            },

            'riwayat_detail_perusahaan_first',
            'riwayat_posisi_first',
            'riwayat_tingkat_jabatan_first',
            'riwayat_tipe_karyawan_first',

            'trn_kpp' =>function ($query) use ($date_posting, $date_posting_last_month) {
                $query->with('kpp')->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            },

            'trn_ptkp_one' => function ($query) use ($date_posting) {
                $query->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            },
            'pph_status' => function ($query) use ($date_posting) {
                $query->with('kpp')->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
            },
            "trn_ktp" => function ($query) {
                $query->where('tipe_kartu', 'KTP')->orderBy('id', 'desc');
            }
        ])->where(function ($query) use ($date_posting, $date_posting_last_month) {
            $query->where(function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereNull('tanggal_resign')->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_resign', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                            $query->whereYear('tanggal_resign', '=', $date_posting->year)->whereMonth('tanggal_resign', '>=', $date_posting->month);
                        });
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->where(function ($query) use ($date_posting) {
                        $query->whereHas('riwayat_detail_perusahaan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('riwayat_posisi_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('riwayat_tingkat_jabatan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('riwayat_tipe_karyawan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        });
                    });
                });
            })->orWhere(function ($query) use ($date_posting_last_month) {
                $query->whereMonth('tanggal_resign', '=', $date_posting_last_month->month)->whereYear('tanggal_resign', '=', $date_posting_last_month->year)
                ->whereHas('riwayat_detail_perusahaan_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                })->whereHas('riwayat_posisi_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                })->whereHas('riwayat_tingkat_jabatan_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                })->whereHas('riwayat_tipe_karyawan_first', function ($query) use ($date_posting_last_month) {
                    $query->where('tanggal_awal', '>', $date_posting_last_month->format('Y-m-d'));
                });
            });
        })->when(isset($input["text"]), function ($query) use ($text_input) {
            $query->where(function ($query) use ($text_input) {
                foreach ($text_input as $index => $text) {
                    if ($index == 0) {
                        $query->where(function ($query) use ($text) {
                            $query->where('nik', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%')->orWhereHas('riwayat_detail_perusahaan.detail_perusahaan', function ($query) use ($text) {
                                $query->whereHas('perusahaan', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_posisi.trn_posisi.trn_department', function ($query) use ($text) {
                                $query->whereHas('department', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_tingkat_jabatan', function ($query) use ($text) {
                                $query->where('kode_tingkat_jabatan', 'LIKE', '%'.$text.'%');
                            })->orWhereHas('riwayat_tipe_karyawan', function ($query) use ($text) {
                                $query->where('kode_tipe_karyawan', 'LIKE', '%'.$text.'%');
                            });
                        });
                    }
                    else {
                        $query->orWhere(function ($query) use ($text) {
                            $query->where('nik', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%')->orWhereHas('riwayat_detail_perusahaan.detail_perusahaan', function ($query) use ($text) {
                                $query->whereHas('perusahaan', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_posisi.trn_posisi.trn_department', function ($query) use ($text) {
                                $query->whereHas('department', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%'.$text.'%')->orWhere('nama', 'LIKE', '%'.$text.'%');
                                });
                            })->orWhereHas('riwayat_tingkat_jabatan', function ($query) use ($text) {
                                $query->where('kode_tingkat_jabatan', 'LIKE', '%'.$text.'%');
                            })->orWhereHas('riwayat_tipe_karyawan', function ($query) use ($text) {
                                $query->where('kode_tipe_karyawan', 'LIKE', '%'.$text.'%');
                            });
                        });
                    }      
                }
            });
        })->whereHas('trn_gaji_final', function ($query) use ($date_proses) {
            ## Posted and unposted salaries of the month
            $query->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
        })->orderBy('nik')->get()->map(function ($item, int $index) use ($date_posting, $date_posting_last_month, $komponen_gaji, $tipe_karyawan, $grup_komponen, &$kolom) {

            ## Paid this month per component
            $upah = [];

            if (isset($item->trn_gaji_final)) {
                foreach ($item->trn_gaji_final->detail as $detail) {
                    $upah[$detail->kode_komponen_gaji] = ($upah[$detail->kode_komponen_gaji] ?? 0) + (int)$detail->upah;
                }
            }

            $tanggal_awal = collect([
                $item->riwayat_detail_perusahaan_first->tanggal_awal,
                $item->riwayat_posisi_first->tanggal_awal,
                $item->riwayat_tingkat_jabatan_first->tanggal_awal,
                $item->riwayat_tipe_karyawan_first->tanggal_awal
            ]);

            $lowest = $tanggal_awal->filter()
            ->map(fn ($date) => Carbon::parse($date))
            ->min();

            $end_of_month = $date_posting_last_month->copy()->endOfMonth();

            if ($lowest->gt($date_posting_last_month) && $lowest->lte($end_of_month)) {
                if (isset($item->trn_gaji_final_rapel) && count($item->trn_gaji_final_rapel) > 0) {
                    foreach ($item->trn_gaji_final_rapel as $trn_gaji_final_rapel) {
                        foreach ($trn_gaji_final_rapel->detail as $detail) {
                            $upah[$detail->kode_komponen_gaji] = ($upah[$detail->kode_komponen_gaji] ?? 0) + (int)$detail->upah;
                        }
                    }
                }
            }

            ## Current salary = the rates hitung_gaji starts from ($komponen_gaji_total in PayrollController::hitung_gaji):
            ## - only the newest tanggal_efektif group, the latest id per component inside a group, so a component left out
            ##   of the newest salary change is not carried over from an older group
            ## - a salary change in the posting month that is not on the 1st also keeps the components only in the previous
            ##   group (not Editable, Formula or Daily), since hitung_gaji pays them for the days before the change
            ## - only components in the template ($result_sk), the others have no place in the salary
            ## The value is the rate, before prorate, Tunjangan Prestasi percentage and violations
            $grup_sk = ($item->trn_template_gaji?->trn_komponen_gaji ?? collect())
                ->sortByDesc('tanggal_efektif')->groupBy('tanggal_efektif')
                ->map(fn(Collection $group): Collection => $group->sortByDesc('id')->unique('kode_komponen_gaji')->keyBy('kode_komponen_gaji'))
                ->values();
            /** @var Collection $sk_gaji */
            $sk_gaji = $grup_sk->first() ?? collect();
            /** @var ?Collection $sk_gaji_second */
            $sk_gaji_second = $grup_sk->get(1);
            $tanggal_efektif = $sk_gaji->isNotEmpty() ? Carbon::parse($sk_gaji->first()->tanggal_efektif) : null;

            if (isset($sk_gaji_second, $tanggal_efektif) && $tanggal_efektif->isSameMonth($date_posting) && $tanggal_efektif->day != 1) {
                foreach ($sk_gaji_second as $kode => $komponen_lama) {
                    $master = $komponen_gaji->get($kode);
                    $tidak_di_prorate = in_array($master?->type, ["Editable", "Formula"]) || $master?->metode == "Daily";

                    if (!$sk_gaji->has($kode) && !$tidak_di_prorate) {
                        $sk_gaji->put($kode, $komponen_lama);
                    }
                }
            }

            $kode_template = ($item->trn_template_gaji?->template_gaji?->detail ?? collect())->pluck('kode_komponen_gaji')->all();
            ## intersectByKeys, not only(): only() on an Eloquent collection filters by the models' primary key
            $current = $sk_gaji->intersectByKeys(array_flip($kode_template))->map(fn($trn_komponen): int => (int)$trn_komponen->upah)->all();

            ## Totals with the same rules as posting_gaji, so they also work for unposted salaries
            $komponen = [];
            $total = ["income_thp" => 0, "deduction_thp" => 0, "income_non_thp" => 0, "deduction_non_thp" => 0];
            $thp = ["Upah" => 0, "Non Upah" => 0, "Insentif Kinerja" => 0];

            foreach (array_unique(array_merge(array_keys($upah), array_keys($current))) as $kode) {
                $kode = (string)$kode;
                $grup = $grup_komponen($kode);
                $nilai = $upah[$kode] ?? 0;
                $nilai_current = $current[$kode] ?? null;

                if (!isset($grup) || ($nilai == 0 && empty($nilai_current))) {
                    continue;
                }

                $kolom[$grup][$kode] = ($kolom[$grup][$kode] ?? false) || !empty($nilai_current);
                ## null when not paid this month (component only in the current salary)
                $komponen[$kode] = ["upah" => $upah[$kode] ?? null, "current" => $nilai_current];
                $total[$grup] += $nilai;

                if ($grup == "income_thp" || $grup == "deduction_thp") {
                    $tipe_pembayaran = $komponen_gaji[$kode]->tipe_pembayaran;
                    $thp[$tipe_pembayaran] = ($thp[$tipe_pembayaran] ?? 0) + ($grup == "income_thp" ? $nilai : -$nilai);
                }
            }

            return [
                "no" => $index + 1,
                "id_trn_gaji_final" => $item->trn_gaji_final?->id,
                "nik" => $item->nik,
                "nama" => $item->nama,
                "tanggal_posting" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->tanggal_posting : null,
                "tanggal_periode" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->tanggal_periode : null,
                "tanggal_bergabung" => $item->tanggal_bergabung,
                "tanggal_resign" => $item->tanggal_resign,
                "kode_perusahaan" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->perusahaan->kode : null,
                "nama_perusahaan" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->perusahaan->nama : null,
                "kode_lokasi_payroll" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->lokasi->kode : null,
                "nama_lokasi_payroll" => isset($item->trn_gaji_final->detail_perusahaan) ? $item->trn_gaji_final->detail_perusahaan->lokasi->nama : null,
                "kode_posisi" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->posisi->kode : null,
                "nama_posisi" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->posisi->nama : null,
                "kode_department" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->department->kode : null,
                "nama_department" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->department->nama : null,
                "kode_lokasi_fisik" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->lokasi->kode : null,
                "nama_lokasi_fisik" => isset($item->trn_gaji_final->trn_posisi) ? $item->trn_gaji_final->trn_posisi->trn_department->lokasi->nama : null,
                "kode_tingkat_jabatan" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->kode_tingkat_jabatan : null,
                "kode_tipe_karyawan" => isset($item->trn_gaji_final) ? $item->trn_gaji_final->kode_tipe_karyawan : null,
                "nama_tipe_karyawan" => isset($item->trn_gaji_final) ? ($tipe_karyawan[$item->trn_gaji_final->kode_tipe_karyawan] ?? $item->trn_gaji_final->kode_tipe_karyawan) : null,
                "kode_kpp" => isset($item->trn_kpp) ? $item->trn_kpp->kpp->kode : null,
                "nama_kpp" => isset($item->trn_kpp) ? $item->trn_kpp->kpp->nama : null,
                "npwp" => isset($item->pph_status) && $item->pph_status->ktp_as_npwp == 1 ? $item->trn_ktp->nomor_kartu : $item->nomor_npwp,
                "kode_ptkp" => isset($item->trn_ptkp_one) ? $item->trn_ptkp_one->kode_tipe_ptkp : null,
                "tanggal_lahir" => $item->tanggal_lahir,
                "agama" => $item->agama?->nama,
                ## no currency in the data, every amount is rupiah
                "currency" => "IDR",
                ## {kode: {upah, current}}, replaced below by one column per component once all columns are known
                "komponen" => $komponen,
                "total_income_thp" => $total["income_thp"],
                "total_deduction_thp" => $total["deduction_thp"],
                "total_income_non_thp" => $total["income_non_thp"],
                "total_deduction_non_thp" => $total["deduction_non_thp"],
                ## Same meaning as the totals saved by posting_gaji
                "total_income" => $total["income_thp"],
                "total_deduction" => $total["deduction_thp"],
                "total_thp" => $total["income_thp"] - $total["deduction_thp"],
                "total_thp_upah" => $thp["Upah"],
                "total_thp_non_upah" => $thp["Non Upah"],
                "total_thp_ik" => $thp["Insentif Kinerja"],
                "total_non_thp" => $total["income_non_thp"] - $total["deduction_non_thp"],
            ];
        });

        ## Column groups in display order, empty groups are left out, components sorted by code
        ## Column names: "I01 - Basic Salary" = calculated (paid this month), "I01 - Basic Salary (Current)" = current salary,
        ## the (Current) column only for components that have a current salary for someone
        $judul = ["income_thp" => "Income THP", "deduction_thp" => "Deduction THP", "income_non_thp" => "Income NonTHP", "deduction_non_thp" => "Deduction NonTHP"];
        $groups = [];
        ## [column name => [kode, "upah" | "current"]] in display order
        $kolom_komponen = [];
        foreach ($judul as $grup => $title) {
            if (count($kolom[$grup]) == 0) {
                continue;
            }

            ksort($kolom[$grup]);
            $komponen_grup = [];
            foreach ($kolom[$grup] as $kode => $has_current) {
                $kode = (string)$kode;
                $column = $kode . " - " . $komponen_gaji[$kode]->nama;
                $column_current = $has_current ? $column . " (Current)" : null;

                $kolom_komponen[$column] = [$kode, "upah"];
                if (isset($column_current)) {
                    $kolom_komponen[$column_current] = [$kode, "current"];
                }

                $komponen_grup[] = [
                    "kode" => $kode,
                    "nama" => $komponen_gaji[$kode]->nama,
                    "column" => $column,
                    "column_current" => $column_current,
                ];
            }

            $groups[] = [
                "key" => $grup,
                "title" => $title,
                "total_key" => "total_" . $grup,
                "komponen" => $komponen_grup,
            ];
        }

        ## Same columns on every row, in place of "komponen", null when the employee does not have the component
        $data = $biodata->map(function (array $row) use ($kolom_komponen): array {
            $columns = [];
            foreach ($kolom_komponen as $column => [$kode, $field]) {
                $columns[$column] = $row["komponen"][$kode][$field] ?? null;
            }

            $position = array_search("komponen", array_keys($row));

            return array_slice($row, 0, $position, true) + $columns + array_slice($row, $position + 1, null, true);
        })->values();

        $res["groups"] = $groups;
        $res["data"] = $data;
        $this->jsonTrue($res);
    }

    public function report_payment(Request $request)
    {
        $input = $request->all();

        $this->fieldValidation("Report", $input, ["date" => "required|date"]);

        $date_proses = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();

        if (!isset($cutoff)) {
            $this->jsonFalse("Cutoff date for this period is not found");
        }

        $date_posting = Carbon::parse($cutoff->date);

        $trn_gaji_final_detail = TrnGajiFinalDetailModel::with([
            'komponen_gaji',
            'trn_gaji_final' => function ($query) use ($date_posting) {
                $query->with([
                    'biodata' => function ($query) use ($date_posting) {
                        $query->with([
                            ## Sama seperti hitung_gaji, SK gaji yang berlaku sampai tanggal posting
                            'trn_template_gaji' => function ($query) use ($date_posting) {
                                $query->with([
                                    'trn_komponen_gaji' => function ($query) use ($date_posting) {
                                        $query->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'));
                                    },
                                    'template_gaji'
                                ])->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc');
                            },
                            'trn_bank_karyawan' => function ($query) {
                                $query->with([
                                    'bank',
                                    'tipe_akun_bank',
                                    'bank_perusahaan.bank'
                                ])->where('aktif', 1)->orderBy('id', 'desc');
                            }
                        ]);
                    },
                    'detail_perusahaan.perusahaan',
                    'trn_posisi' => function ($query) {
                        $query->with([
                            'posisi',
                            'trn_department' => function ($query) {
                                $query->with([
                                    'department',
                                    'lokasi'
                                ]);
                            }
                        ]);
                    },
                    'tingkat_jabatan'
                ]);
            }
        ])->whereHas('trn_gaji_final', function ($query) use ($date_proses) {
            $query->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
        })->whereNotNull('tanggal_bayar')->get();

        ## Decision No. diambil dari SK gaji terakhir (sama seperti $komponen_gaji di hitung_gaji), cukup dihitung sekali per karyawan
        $sk_gaji_terakhir = [];

        ## Satu baris per karyawan + tanggal bayar + tipe pembayaran (Upah / Non Upah / Insentif Kinerja)
        $grouped = $trn_gaji_final_detail->groupBy(function ($item) {
            return $item->trn_gaji_final->nik . '|' . $item->tanggal_bayar . '|' . trim($item->komponen_gaji->tipe_pembayaran ?? '');
        });

        $data = $grouped->map(function ($items) use (&$sk_gaji_terakhir) {
            ## Kolom audit diambil dari baris dengan updated_at terbaru
            $item = $items->sortByDesc('updated_at')->first();

            ## Net: Income positif, selain itu (deduction) negatif
            $total_upah = $items->sum(function ($detail) {
                return ($detail->komponen_gaji->iod ?? null) == "Income" ? $detail->upah : -$detail->upah;
            });

            $tipe_pembayaran = trim($item->komponen_gaji->tipe_pembayaran ?? '');

            $gaji_final = $item->trn_gaji_final;
            $biodata = $gaji_final->biodata;
            $bank_karyawan = $biodata->trn_bank_karyawan ?? null;
            $bank_perusahaan = $bank_karyawan->bank_perusahaan ?? null;

            if (!array_key_exists($gaji_final->nik, $sk_gaji_terakhir)) {
                $komponen_gaji = isset($biodata->trn_template_gaji) ? $biodata->trn_template_gaji->trn_komponen_gaji
                    ->sortByDesc('tanggal_efektif')
                    ->groupBy('tanggal_efektif')->values()->first() : null;

                $sk_gaji_terakhir[$gaji_final->nik] = isset($komponen_gaji) ? $komponen_gaji->first() : null;
            }

            $sk_gaji = $sk_gaji_terakhir[$gaji_final->nik];

            return [
                "nik" => $gaji_final->nik,
                "nama" => $biodata->nama ?? null,
                "tanggal_bayar" => $item->tanggal_bayar,
                "mata_uang" => "IDR",
                "kode_komponen_gaji" => null,
                "nama_komponen_gaji" => null,
                "iod" => null,
                "upah" => $total_upah,
                "biaya_admin" => 0,
                "nomor_akun" => $bank_karyawan->nomor_akun ?? null,
                "atas_nama" => $bank_karyawan->atas_nama ?? null,
                "bank" => isset($bank_karyawan->bank) ? $bank_karyawan->bank->kode . " - " . $bank_karyawan->bank->nama : null,
                "tipe_akun" => $bank_karyawan->tipe_akun_bank->nama ?? null,
                "nomor_akun_perusahaan" => $bank_perusahaan->nomor_akun ?? null,
                "nama_akun_perusahaan" => $bank_perusahaan->nama_akun ?? null,
                "bank_perusahaan" => isset($bank_perusahaan->bank) ? $bank_perusahaan->bank->kode . " - " . $bank_perusahaan->bank->nama : null,
                "tipe_pembayaran" => $tipe_pembayaran !== '' ? $tipe_pembayaran : null,
                "template_gaji" => $biodata->trn_template_gaji->template_gaji->nama ?? null,
                "nomor_surat" => $sk_gaji->nomor_surat ?? null,
                "kode_posisi" => $gaji_final->trn_posisi->posisi->kode ?? null,
                "nama_posisi" => $gaji_final->trn_posisi->posisi->nama ?? null,
                "kode_department" => $gaji_final->trn_posisi->trn_department->department->kode ?? null,
                "nama_department" => $gaji_final->trn_posisi->trn_department->department->nama ?? null,
                "kode_tingkat_jabatan" => $gaji_final->kode_tingkat_jabatan,
                "nama_tingkat_jabatan" => $gaji_final->tingkat_jabatan->nama ?? null,
                "kode_lokasi" => $gaji_final->trn_posisi->trn_department->lokasi->kode ?? null,
                "nama_lokasi" => $gaji_final->trn_posisi->trn_department->lokasi->nama ?? null,
                "kode_perusahaan" => $gaji_final->detail_perusahaan->perusahaan->kode ?? null,
                "nama_perusahaan" => $gaji_final->detail_perusahaan->perusahaan->nama ?? null,
                "tanggal_efektif" => $sk_gaji->tanggal_efektif ?? null,
                "tanggal_bergabung" => $gaji_final->tanggal_bergabung,
                "tanggal_resign" => $gaji_final->tanggal_resign,
                "updated_at" => $item->updated_at,
                "updated_by" => $item->updated_by
            ];
        })->sortBy([
            ['nik', 'asc'],
            ['tanggal_bayar', 'asc'],
            ['tipe_pembayaran', 'asc']
        ])->values();

        $res["data"] = $data;
        $this->jsonTrue($res);
    }

    ## Bupot bulanan (TER) untuk satu KPP. NPWP Pemotong dan ID TKU dari npwp_coretax di mst_npwp_perusahaan.
    ## Key response sama persis dengan header template Excel bupot bulanan. File Excel / XML dibuat di FE
    public function report_ter(Request $request): void
    {
        $input = $request->all();

        $this->fieldValidation("Report", $input, [
            "date" => "required|date",
            "kode_kpp" => "required|string",
        ]);

        $date_proses = Carbon::parse($input["date"]);
        $kode_kpp = $input["kode_kpp"];

        $id_tku = $this->npwp_coretax_kpp($kode_kpp);

        $res["NPWP Pemotong"] = substr($id_tku, 0, 16);
        $res["data"] = $this->data_report_ter($date_proses, $id_tku, $kode_kpp);
        $this->jsonTrue($res);
    }

    ## ID TKU pemotong (npwp_coretax, 22 digit) milik satu KPP, 16 digit pertama = NPWP Pemotong.
    ## Satu KPP bisa punya beberapa baris aktif di mst_npwp_perusahaan, dipakai baris pertama yang npwp_coretax-nya terisi
    private function npwp_coretax_kpp(string $kode_kpp): string
    {
        if (!KPPModel::where('kode', $kode_kpp)->exists()) {
            $this->jsonFalse("KPP not found");
        }

        $npwp_perusahaan = NPWPPerusahaanModel::where('kode_kpp', $kode_kpp)->where('aktif', 1)
            ->whereRaw("TRIM(npwp_coretax) <> ''")->orderBy('id')->first();

        if (!isset($npwp_perusahaan)) {
            $this->jsonFalse("NPWP coretax for KPP " . $kode_kpp . " is not set");
        }

        return trim($npwp_perusahaan->npwp_coretax);
    }

    ## Data bupot bulanan, hanya karyawan dengan KPP $kode_kpp (saat date_posting)
    private function data_report_ter(Carbon $date_proses, string $id_tku, string $kode_kpp): Collection
    {
        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();

        if (!isset($cutoff)) {
            $this->jsonFalse("Cutoff date for this period is not found");
        }

        $date_posting = Carbon::parse($cutoff->date);

        ## Yang sudah punya pph final di bulan ini tidak masuk bupot bulanan
        $nik_sudah_final = TrnPPhMonthlyModel::where('type', 'final')->whereMonth('tanggal_periode', $date_proses->month)
            ->whereYear('tanggal_periode', $date_proses->year)->pluck('nik')->toArray();

        $trn_pph_monthly = TrnPPhMonthlyModel::with([
            'detail',
            'biodata' => function ($query) use ($date_proses, $date_posting) {
                $query->with([
                    'trn_gaji_final' => function ($query) use ($date_proses) {
                        $query->with('trn_posisi.posisi')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
                    },
                    'trn_ptkp' => function ($query) use ($date_posting) {
                        $query->with(['ptkp_ter.pph_ter' => function ($query) use ($date_posting) {
                            $query->berlaku($date_posting);
                        }])->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'));
                    },
                    'pph_status' => function ($query) use ($date_posting) {
                        $query->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
                    },
                    'trn_ktp' => function ($query) {
                        $query->where('tipe_kartu', 'KTP')->orderBy('id', 'desc');
                    },
                    'trn_kpp_all' => function ($query) {
                        $query->orderBy('tanggal_awal', 'desc');
                    }
                ]);
            }
        ])->where('type', 'monthly')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year)
            ->whereNotIn('nik', $nik_sudah_final)->orderBy('nik')->get();

        $tanggal_pemotongan = $date_proses->copy()->endOfMonth()->format('d/m/Y');

        $data = $trn_pph_monthly->map(function ($item) use ($date_proses, $date_posting, $tanggal_pemotongan, $id_tku, $kode_kpp) {
            $biodata = $item->biodata;

            $curr_kpp = $this->current_kpp($biodata->trn_kpp_all, $date_posting);

            if (($curr_kpp->kode_kpp ?? null) != $kode_kpp) {
                return null;
            }

            ## Penghasilan bruto = komponen pph 01 - 07 (sama seperti dasar TER di hitung_pajak)
            $penghasilan_kotor = $item->detail->filter(function (object $detail): bool {
                return in_array($detail->kode_komponen_pph, ["01", "02", "03", "04", "05", "06", "07"], true);
            })->sum('upah');

            $trn_ptkp = $biodata->trn_ptkp->sortBy('tanggal_awal')->last();

            $pph_ter = isset($trn_ptkp->ptkp_ter) ? $trn_ptkp->ptkp_ter->pph_ter->where('pendapatan_mulai', '<=', $penghasilan_kotor)->where('pendapatan_akhir', '>=', $penghasilan_kotor)->first() : null;

            ## Key dan urutan sama persis dengan header template bupot bulanan (B4:N4)
            return [
                "Masa Pajak" => $date_proses->month,
                "Tahun Pajak" => $date_proses->year,
                "Status Pegawai" => "Resident",
                ## NPWP/NIK/TIN selalu diisi NIK KTP karyawan
                "NPWP/NIK/TIN" => $biodata->trn_ktp->nomor_kartu ?? null,
                "Nomor Passport" => null,
                "Status" => $trn_ptkp->kode_tipe_ptkp ?? null,
                "Posisi" => $biodata->trn_gaji_final->trn_posisi->posisi->nama ?? null,
                "Sertifikat/Fasilitas" => "N/A",
                "Kode Objek Pajak" => "21-100-01",
                "Penghasilan Kotor" => $penghasilan_kotor,
                ## Cast float supaya angka 0 di belakang desimal hilang (1.50 jadi 1.5)
                "Tarif" => isset($pph_ter->persentase) ? (float)$pph_ter->persentase : null,
                "ID TKU" => $id_tku,
                "Tgl Pemotongan" => $tanggal_pemotongan
            ];
        })->filter()->values();

        return $data;
    }

    ## Bupot final untuk satu KPP. NPWP Pemotong dan ID TKU Pemotong dari npwp_coretax di mst_npwp_perusahaan
    public function report_final(Request $request): void
    {
        $input = $request->all();

        $this->fieldValidation("Report", $input, [
            "date" => "required|date",
            "kode_kpp" => "required|string",
        ]);

        $kode_kpp = $input["kode_kpp"];
        $id_tku = $this->npwp_coretax_kpp($kode_kpp);

        $res["NPWP Pemotong"] = substr($id_tku, 0, 16);
        $res["data"] = $this->data_report_final(Carbon::parse($input["date"]), $kode_kpp, false, $id_tku);
        $res["headers"] = self::FINAL_HEADERS;
        $this->jsonTrue($res);
    }

    ## Report final untuk satu KPP: data karyawan yang KPP-nya (saat date_posting) sama dengan kode_kpp, ditambah data KPP dan kriteria mst_kpp_detail
    public function report_final_by_kpp(Request $request)
    {
        $input = $request->all();

        $this->fieldValidation("Report", $input, ["date" => "required|date", "kode_kpp" => "required"]);

        $kpp = KPPModel::with([
            'detail' => function ($query) {
                $query->with(['perusahaan', 'lokasi', 'tingkat_jabatan'])->orderBy('kode_perusahaan')->orderBy('kode_lokasi')->orderBy('kode_tingkat_jabatan');
            }
        ])->where('kode', $input["kode_kpp"])->first();

        if (!isset($kpp)) {
            $this->jsonFalse("KPP not found");
        }

        $kriteria = $kpp->detail->map(function ($item) {
            return [
                "id" => $item->id,
                "kode_perusahaan" => $item->kode_perusahaan,
                "nama_perusahaan" => $item->perusahaan->nama ?? null,
                "kode_lokasi" => $item->kode_lokasi,
                "nama_lokasi" => $item->lokasi->nama ?? null,
                "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                "nama_tingkat_jabatan" => $item->tingkat_jabatan->nama ?? null,
                "aktif" => $item->aktif
            ];
        })->values();

        $kriteria_aktif = $kriteria->where('aktif', 1);

        ## Kriteria karyawan (dari gaji final periode ini) dicek ke kriteria aktif KPP
        $data = $this->data_report_final(Carbon::parse($input["date"]), $kpp->kode, true)->map(function ($item) use ($kriteria_aktif) {
            $item["sesuai_kriteria"] = $kriteria_aktif->contains(function ($kriteria) use ($item) {
                return $kriteria["kode_perusahaan"] == $item["kode_perusahaan"]
                    && $kriteria["kode_lokasi"] == $item["kode_lokasi_payroll"]
                    && $kriteria["kode_tingkat_jabatan"] == $item["kode_tingkat_jabatan"];
            });

            return $item;
        })->values();

        $res["data"] = [
            "kpp" => [
                "kode" => $kpp->kode,
                "nama" => $kpp->nama,
                "alamat" => $kpp->alamat,
                "nomor_telp" => $kpp->nomor_telp,
                "aktif" => $kpp->aktif
            ],
            "kriteria" => $kriteria,
            "data" => $data
        ];
        ## Same as report_final: NPWP Pemotong and template headers (rows also carry extra nik/nama/kode_kpp/kriteria keys)
        $res["npwp_pemotong"] = substr(self::ID_TKU_PEMOTONG, 0, 16);
        $res["headers"] = self::FINAL_HEADERS;
        $this->jsonTrue($res);
    }

    ## Data report final, kalau $kode_kpp diisi hanya karyawan dengan KPP tersebut.
    ## $dengan_kriteria (untuk report_final_by_kpp) menambah nik, nama, kode_kpp dan kriteria karyawan
    ## $id_tku = ID TKU Pemotong, default konstanta (masih dipakai report_final_by_kpp)
    private function data_report_final(Carbon $date_proses, ?string $kode_kpp = null, bool $dengan_kriteria = false, string $id_tku = self::ID_TKU_PEMOTONG): Collection
    {
        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();

        if (!isset($cutoff)) {
            $this->jsonFalse("Cutoff date for this period is not found");
        }

        $date_posting = Carbon::parse($cutoff->date);

        $trn_pph_final = TrnPPhMonthlyModel::with([
            'detail',
            'biodata' => function ($query) use ($date_proses, $date_posting) {
                $query->with([
                    'trn_gaji_final' => function ($query) use ($date_proses) {
                        $query->with(['trn_posisi.posisi', 'detail_perusahaan'])->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
                    },
                    'trn_ptkp' => function ($query) use ($date_posting) {
                        $query->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'));
                    },
                    'pph_status' => function ($query) use ($date_posting) {
                        $query->where('tanggal_awal', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_awal', 'desc');
                    },
                    'trn_ktp' => function ($query) {
                        $query->where('tipe_kartu', 'KTP')->orderBy('id', 'desc');
                    },
                    'trn_paspor' => function ($query) {
                        $query->where('tipe_kartu', 'Paspor')->orderBy('id', 'desc');
                    },
                    'trn_kpp_all' => function ($query) {
                        $query->orderBy('tanggal_awal', 'desc');
                    },
                    'trn_terminasi.terminasi'
                ]);
            }
        ])->where('type', 'final')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year)
            ->orderBy('nik')->get();

        $tahun_pajak = $date_posting->year;
        $masa_pajak_akhir = $date_proses->month;
        $tanggal_pemotongan = Carbon::create($tahun_pajak, $masa_pajak_akhir, 1)->endOfMonth()->format('Y-m-d');

        $data = $trn_pph_final->map(function ($item) use ($date_posting, $tahun_pajak, $masa_pajak_akhir, $tanggal_pemotongan, $kode_kpp, $dengan_kriteria, $id_tku) {
            $biodata = $item->biodata;

            $curr_kpp = $this->current_kpp($biodata->trn_kpp_all, $date_posting);

            if (isset($kode_kpp) && ($curr_kpp->kode_kpp ?? null) != $kode_kpp) {
                return null;
            }

            ## KPP tahun sebelumnya mulai bulan 1, KPP tahun ini mulai dari bulan KPP tersebut
            $masa_pajak_awal = 1;
            if (isset($curr_kpp) && Carbon::parse($curr_kpp->tanggal_awal)->year == $date_posting->year) {
                $masa_pajak_awal = Carbon::parse($curr_kpp->tanggal_awal)->month;
            }

            ## Annualized only when terminated by death or becoming a foreign citizen in this tax year (up to the report month)
            $terminasi = $biodata->trn_terminasi;
            $terminasi_annualized = isset($terminasi)
                && isset($terminasi->approved_at)
                && !isset($terminasi->canceled_at)
                && !isset($terminasi->rejected_at)
                && in_array($terminasi->terminasi->alasan_terminasi_pph ?? null, ['Meninggal Dunia', 'Menjadi WNA'])
                && Carbon::parse($terminasi->tanggal_efektif)->year == $tahun_pajak
                && Carbon::parse($terminasi->tanggal_efektif)->month <= $masa_pajak_akhir;

            if ($terminasi_annualized) {
                $status_bukti_potong = "Annualized";
            } else if ($masa_pajak_awal == 1 && $masa_pajak_akhir == 12) {
                $status_bukti_potong = "FullYear";
            } else {
                $status_bukti_potong = "PartialYear";
            }

            $trn_ptkp = $biodata->trn_ptkp->sortBy('tanggal_awal')->last();

            ## Nilai per komponen pph dari pph final (sudah akumulasi masa pajak)
            $komponen_pph = $item->detail->pluck('upah', 'kode_komponen_pph');

            ## Urutan key sama persis dengan kolom template bupot final
            $row = [
                "Pemberi Kerja Selanjutnya" => "No",
                "Masa Pajak Awal" => $masa_pajak_awal,
                "Masa Pajak Akhir" => $masa_pajak_akhir,
                "Tahun Pajak" => $tahun_pajak,
                ## Resident = Indonesian citizen (kode negara INA); an empty kewarganegaraan stays Resident
                "WNI/WNA" => ($biodata->kewarganegaraan ?? '') === '' || $biodata->kewarganegaraan === 'INA' ? "Resident" : "Non-Resident",
                "No. Paspor" => $biodata->trn_paspor->nomor_kartu ?? null,
                ## NPWP selalu diisi NIK KTP karyawan
                "NPWP" => $biodata->trn_ktp->nomor_kartu ?? null,
                "Status PTKP" => $trn_ptkp->kode_tipe_ptkp ?? null,
                "Posisi" => $biodata->trn_gaji_final->trn_posisi->posisi->nama ?? null,
                "Kode Objek Pajak" => "21-100-01",
                "Status Bukti Potong" => $status_bukti_potong,
                ## Jumlah bulan bekerja: Annualized = jumlah bulan masa pajak, FullYear = 12, PartialYear = 0
                "Jumlah Bulan Bekerja" => $status_bukti_potong == "Annualized" ? $masa_pajak_akhir - $masa_pajak_awal + 1 : ($status_bukti_potong == "FullYear" ? 12 : 0),
                "Gaji" => $komponen_pph->get("01", 0),
                ## Gross up selalu No, tunjangan pph sudah dihitung payroll (Yes membuat Coretax mengabaikan nilai tunjangan pph)
                "Opsi Gross Up" => "No",
                "Tunjangan PPh" => $komponen_pph->get("02", 0),
                "Tunjangan Lainnya / Lembur" => $komponen_pph->get("03", 0),
                "Honorarium" => $komponen_pph->get("04", 0),
                "Asuransi" => $komponen_pph->get("05", 0),
                "Natura" => $komponen_pph->get("06", 0),
                "Tantiem, Bonus, Gratifikasi, THR" => $komponen_pph->get("07", 0),
                "Iuran Pensiun atau Biaya THT/JHT" => $komponen_pph->get("10", 0),
                "Zakat" => 0,
                ## Nomor bukti potong sebelumnya tidak disimpan di sistem, diisi manual oleh HR kalau perlu penggabungan
                "Nomor Bukti Potong Sebelumnya" => null,
                "Fasilitas Pajak" => "N/A",
                ## Template: PPh Pasal 21 selalu diisi 0
                "PPh Pasal 21" => 0,
                "ID TKU Pemotong" => $id_tku,
                "Tanggal Pemotongan" => $tanggal_pemotongan
            ];

            ## Force template order; a key that does not match FINAL_HEADERS shows up as an empty column plus an extra key
            $row = array_replace(array_fill_keys(self::FINAL_HEADERS, null), $row);

            ## Kriteria karyawan saat periode ini untuk dicek ke kriteria KPP (mst_kpp_detail)
            if ($dengan_kriteria) {
                $row = [
                    "nik" => $item->nik,
                    "nama" => $biodata->nama,
                    "kode_kpp" => $curr_kpp->kode_kpp ?? null,
                    ...$row
                ];

                $gaji_final = $biodata->trn_gaji_final;

                $row["kode_perusahaan"] = $gaji_final->detail_perusahaan->kode_perusahaan ?? null;
                $row["kode_lokasi_payroll"] = $gaji_final->detail_perusahaan->kode_lokasi ?? null;
                $row["kode_tingkat_jabatan"] = $gaji_final->kode_tingkat_jabatan ?? null;
            }

            return $row;
        })->filter()->values();

        return $data;
    }

    ## KPP terbaru sampai bulan posting (sama seperti curr_kpp di hitung_pajak)
    private function current_kpp($trn_kpp_all, $date_posting)
    {
        return $trn_kpp_all->filter(function ($kpp) use ($date_posting) {
            $tanggal = Carbon::parse($kpp->tanggal_awal);

            return $tanggal->year < $date_posting->year
                || ($tanggal->year == $date_posting->year && $tanggal->month <= $date_posting->month);
        })->sortByDesc('tanggal_awal')->first();
    }

    #### REPORT BUILDER (docs/superpowers/specs/2026-10-28-report-builder-design.md) ####

    ## Tree of the five databases with enabled flags and candidate paths for the picked rows (rows[0] = base).
    public function get_report_tree(Request $request)
    {
        $input = $request->all();
        $rows = $input['rows'] ?? [];
        $refresh = ($input['refresh'] ?? '') == '1';

        if (!is_array($rows)) {
            $res['message'] = 'rows must be an array!';
            return $this->jsonFalse($res);
        }

        $meta = TrnTemplateReportModel::metadata($refresh);
        $adj = $this->report_adjacency($meta);
        $resolved = $this->report_resolve_rows($meta, $adj, $rows);

        if ($resolved && !$resolved[0]['valid']) {
            $res['message'] = 'Base table or column not found';
            return $this->jsonFalse($res);
        }

        $paths = $resolved ? $this->report_paths_from($adj, $resolved[0]['tabel']) : [];

        $databases = [];
        foreach ($meta['tables'] as $key => $table) {
            [$db, $name] = explode('.', $key, 2);
            $candidates = [];
            foreach ($paths[$key] ?? [] as $edges) {
                $manyHops = count(array_filter($edges, fn ($edge) => $edge['many']));
                $candidates[] = [
                    ...$this->report_encode_path($adj, $edges),
                    'path' => [$resolved[0]['tabel'], ...array_column($edges, 'to')],
                    'inferred' => in_array('inferred', array_column($edges, 'kind')),
                    'many_hops' => $manyHops,
                    'many' => $manyHops > 0,
                ];
            }
            $columns = [];
            foreach ($table['columns'] as $column => $info) {
                $columns[] = ['name' => $column, 'type' => $info['type'], 'numeric' => $info['numeric']];
            }
            $databases[$db][] = [
                'tabel' => $key,
                'name' => $name,
                'enabled' => !$resolved || isset($paths[$key]),
                'candidates' => $candidates,
                'columns' => $columns,
            ];
        }

        $res['message'] = 'Report tree retrieved successfully';
        $res['data'] = [
            'databases' => array_map(fn ($db) => ['name' => $db, 'tables' => $databases[$db] ?? []], array_keys(TrnTemplateReportModel::schemas())),
            'hub_entries' => $this->report_hub_entries($adj, $resolved),
            'rows' => $this->report_public_rows($resolved),
        ];
        return $this->jsonTrue($res);
    }

    ## Pickable "mst_biodata via created_by" entries: one per hub column of every picked table instance, as the last hop,
    ## within max_path_tables. Only child -> biodata (who created / approved this row).
    private function report_hub_entries(array $adj, array $resolved)
    {
        if (!$resolved) return [];
        $base = $resolved[0]['tabel'];
        $maxTables = config('report_builder.max_path_tables');
        $entries = [];
        foreach ($resolved as $row) {
            if (!$row['reachable'] || count($row['edges']) + 2 > $maxTables) continue;
            foreach ($adj['hub'][$row['tabel']] ?? [] as $hub) {
                $prev = $row['edges'] ? end($row['edges']) : null;
                if ($hub['dir'] !== 'up' || !$this->report_hop_allowed($prev, $hub)) continue;
                $edges = [...$row['edges'], $hub];
                $lists = $this->report_encode_path($adj, $edges);
                $entries[$lists['tabel_referensi'] . '|' . $lists['foreign_key']] = [
                    'label' => $hub['to'] . ' via ' . $row['tabel'] . '.' . $hub['from_col'],
                    'tabel' => $hub['to'],
                    ...$lists,
                    'path' => [$base, ...array_column($edges, 'to')],
                ];
            }
        }
        return array_values($entries);
    }

    ## Preview: picked rows (or a saved template) in, one row per base row out, paginated with has_more (no total count).
    public function report_preview(Request $request)
    {
        $input = $request->all();
        $idTemplate = $input['id_trn_template_report'] ?? '';
        $rows = $input['rows'] ?? [];
        $config = $this->report_decode_config($input['config'] ?? null);
        $params = $input['params'] ?? [];
        [$page, $limit] = $this->report_page($input);

        if ($idTemplate !== '') {
            $nik = $this->getNik($request->bearerToken());
            $template = $this->report_find_template($idTemplate);
            if (!$template || !$this->report_can_see($template, $nik)) {
                $res['message'] = 'Template report not found';
                return $this->jsonFalse($res);
            }
            if ($template->sql_injection !== null) {
                $data = $this->report_run_custom_sql($template->sql_injection, $page, $limit, $reason);
                if ($data === null) {
                    $res['message'] = $reason;
                    return $this->jsonFalse($res);
                }
                $res['message'] = 'Report preview retrieved successfully';
                $res['data'] = $data;
                return $this->jsonTrue($res);
            }
            $rows = $this->report_template_rows($template->id);
            $config = $this->report_decode_config($template->config);
        }

        if (!is_array($rows) || !$rows) {
            $res['message'] = 'rows is required!';
            return $this->jsonFalse($res);
        }
        if ($config === false) {
            $res['message'] = 'config is not valid JSON!';
            return $this->jsonFalse($res);
        }

        $meta = TrnTemplateReportModel::metadata();
        $adj = $this->report_adjacency($meta);
        $resolved = $this->report_resolve_rows($meta, $adj, $rows);
        if (!$resolved[0]['valid']) {
            $res['message'] = 'Base table or column not found';
            return $this->jsonFalse($res);
        }

        // A saved filter that no longer resolves blocks the run: dropping it would silently show more rows.
        $prepared = null;
        $values = [];
        if ($config !== null) {
            $prepared = $this->report_prepare_config($meta, $adj, $resolved, $config, $reason, $broken);
            if ($prepared === null) {
                $res['message'] = $reason;
                if ($broken) $res['broken'] = $broken;
                return $this->jsonFalse($res);
            }
            $values = $this->report_config_values($prepared, $params, $reason);
            if ($values === null) {
                $res['message'] = $reason;
                return $this->jsonFalse($res);
            }
        } elseif ($params !== [] && $params !== null) {
            $res['message'] = 'params given but the report has no parameters!';
            return $this->jsonFalse($res);
        }

        if (($prepared['mode'] ?? 'detail') === 'summary') {
            $data = $this->report_run_summary($meta, $resolved, $page, $limit, $prepared, $values, $reason);
            if ($data === null) {
                $res['message'] = $reason;
                return $this->jsonFalse($res);
            }
            $res['message'] = 'Report preview retrieved successfully';
            $res['data'] = $data;
            return $this->jsonTrue($res);
        }

        $res['message'] = 'Report preview retrieved successfully';
        $res['data'] = $this->report_run_rows($meta, $resolved, $page, $limit, $prepared, $values);
        return $this->jsonTrue($res);
    }

    ## List of templates. Custom-SQL templates only for their creator or holders of the custom-SQL key.
    public function get_template_report(Request $request)
    {
        $input = $request->all();
        $text = $input['text'] ?? '';
        $nik = $this->getNik($request->bearerToken());

        $sql = "SELECT id, nama, sql_injection IS NOT NULL AS is_custom_sql, created_by, created_at, updated_by, updated_at
            FROM " . $this->report_payroll_table('trn_template_report') . " WHERE 1 = 1";
        $bind = [];
        if (!$this->report_holds_sql_key($nik)) {
            $sql .= " AND (sql_injection IS NULL OR created_by = ?)";
            $bind[] = $nik;
        }
        if ($text !== '') {
            $sql .= " AND nama LIKE ?";
            $bind[] = '%' . $text . '%';
        }
        $sql .= " ORDER BY nama, id";

        $res['message'] = 'Template report retrieved successfully';
        $res['data'] = DB::select($sql, $bind);
        return $this->jsonTrue($res);
    }

    ## One template: header, plus its rows checked against the current schema (broken items come back valid=false / reachable=false).
    public function get_template_report_detail(Request $request)
    {
        $input = $request->all();
        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'id is required!';
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());
        $template = $this->report_find_template($id);
        if (!$template || !$this->report_can_see($template, $nik)) {
            $res['message'] = 'Template report not found';
            return $this->jsonFalse($res);
        }

        $data = (array) $template;
        $data['is_custom_sql'] = $template->sql_injection !== null;
        $data['rows'] = [];
        $data['config'] = null;
        $data['params'] = [];
        $data['broken'] = [];
        if (!$data['is_custom_sql']) {
            $meta = TrnTemplateReportModel::metadata();
            $adj = $this->report_adjacency($meta);
            $resolved = $this->report_resolve_rows($meta, $adj, $this->report_template_rows($template->id));
            $data['rows'] = $this->report_public_rows($resolved);

            // Display rows stay forgiving (valid=false); config items are strict: anything that no longer resolves is listed in
            // `broken` and report_preview refuses to run the template until it is fixed and saved again.
            $config = $this->report_decode_config($template->config);
            if ($config !== null) {
                $broken = [];
                $prepared = $config === false ? null : $this->report_prepare_config($meta, $adj, $resolved, $config, $reason, $broken);
                if ($prepared) {
                    $data['config'] = $prepared['config'];
                    $data['params'] = $prepared['param_list'];
                } else {
                    $data['config'] = $config ?: null;
                    $data['broken'] = $broken;
                    $data['config_error'] = $config === false ? 'config is not valid JSON!' : $reason;
                }
            }
        }

        $res['message'] = 'Template report retrieved successfully';
        $res['data'] = $data;
        return $this->jsonTrue($res);
    }

    public function insert_template_report(Request $request)
    {
        $input = $request->all();
        $nama = $input['nama'] ?? '';
        $rows = $input['rows'] ?? [];

        if ($nama === '') {
            $res['message'] = 'nama is required!';
            return $this->jsonFalse($res);
        }
        if (!is_array($rows) || !$rows) {
            $res['message'] = 'rows is required!';
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        if (TrnTemplateReportModel::where('nama', $nama)->where('created_by', $nik)->exists()) {
            $res['message'] = 'nama already exists!';
            return $this->jsonFalse($res);
        }

        $resolved = $this->report_rows_for_save($rows, $reason);
        if ($resolved === null) {
            $res['message'] = $reason;
            return $this->jsonFalse($res);
        }
        $config = $this->report_config_for_save($resolved, $this->report_decode_config($input['config'] ?? null), $reason);
        if ($config === false) {
            $res['message'] = $reason;
            return $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $model = new TrnTemplateReportModel();
            $model->nama = $nama;
            $model->sql_injection = null;
            if ($this->report_has_config_column()) $model->config = $config;
            $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->created_by = $nik;
            $model->updated_by = $nik;
            $model->save();

            $this->report_insert_details($model->id, $resolved, $nik);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $res['message'] = 'Template report created successfully';
        $res['data'] = ['id' => $model->id];
        return $this->jsonTrue($res);
    }

    public function update_template_report(Request $request)
    {
        $input = $request->all();
        $id = $input['id'] ?? '';
        $nama = $input['nama'] ?? '';
        $rows = $input['rows'] ?? [];

        if ($id === '' || $nama === '') {
            $res['message'] = 'id and nama is required!';
            return $this->jsonFalse($res);
        }
        if (!is_array($rows) || !$rows) {
            $res['message'] = 'rows is required!';
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        $model = TrnTemplateReportModel::where('id', $id)->first();
        if (!$model) {
            $res['message'] = 'Template report not found';
            return $this->jsonFalse($res);
        }
        if ($model->sql_injection !== null) {
            $res['message'] = 'Custom SQL template is changed through save_template_report_sql!';
            return $this->jsonFalse($res);
        }
        if ($model->created_by !== $nik) {
            $res['message'] = 'Only the creator can change this template!';
            return $this->jsonFalse($res);
        }
        if (TrnTemplateReportModel::where('nama', $nama)->where('created_by', $nik)->where('id', '!=', $id)->exists()) {
            $res['message'] = 'nama already exists!';
            return $this->jsonFalse($res);
        }

        $resolved = $this->report_rows_for_save($rows, $reason);
        if ($resolved === null) {
            $res['message'] = $reason;
            return $this->jsonFalse($res);
        }
        $config = $this->report_config_for_save($resolved, $this->report_decode_config($input['config'] ?? null), $reason);
        if ($config === false) {
            $res['message'] = $reason;
            return $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $model->nama = $nama;
            if ($this->report_has_config_column()) $model->config = $config;
            $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->updated_by = $nik;
            $model->save();

            $model->detail()->delete();
            $this->report_insert_details($model->id, $resolved, $nik);

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $res['message'] = 'Template report updated successfully';
        return $this->jsonTrue($res);
    }

    public function delete_template_report(Request $request)
    {
        $input = $request->all();
        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = 'id is required!';
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        $model = TrnTemplateReportModel::where('id', $id)->first();
        if (!$model) {
            $res['message'] = 'Template report not found';
            return $this->jsonFalse($res);
        }
        if ($model->sql_injection !== null) {
            $res['message'] = 'Custom SQL template is deleted through save_template_report_sql!';
            return $this->jsonFalse($res);
        }
        if ($model->created_by !== $nik) {
            $res['message'] = 'Only the creator can delete this template!';
            return $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $model->detail()->delete();
            $model->delete();

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        $res['message'] = 'Template report deleted successfully';
        return $this->jsonTrue($res);
    }

    ## Custom-SQL templates: action = insert / update / delete. The route itself needs the custom-SQL key.
    public function save_template_report_sql(Request $request)
    {
        $input = $request->all();
        $action = $input['action'] ?? '';
        $id = $input['id'] ?? '';
        $nama = $input['nama'] ?? '';
        $sql = $input['sql_injection'] ?? '';

        if (!in_array($action, ['insert', 'update', 'delete'])) {
            $res['message'] = 'action must be insert, update or delete!';
            return $this->jsonFalse($res);
        }
        if ($action !== 'insert' && $id === '') {
            $res['message'] = 'id is required!';
            return $this->jsonFalse($res);
        }
        if ($action !== 'delete' && ($nama === '' || $sql === '')) {
            $res['message'] = 'nama and sql_injection is required!';
            return $this->jsonFalse($res);
        }
        if ($this->report_decode_config($input['config'] ?? null) !== null) {
            $res['message'] = 'config is not allowed on a custom SQL template!';
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        $model = new TrnTemplateReportModel();
        if ($action !== 'insert') {
            $model = TrnTemplateReportModel::where('id', $id)->whereNotNull('sql_injection')->first();
            if (!$model) {
                $res['message'] = 'Template report not found';
                return $this->jsonFalse($res);
            }
        }

        if ($action === 'delete') {
            $model->delete();
            $res['message'] = 'Template report deleted successfully';
            return $this->jsonTrue($res);
        }

        $duplicate = TrnTemplateReportModel::where('nama', $nama)->where('created_by', $action === 'insert' ? $nik : $model->created_by);
        if ($action === 'update') $duplicate->where('id', '!=', $id);
        if ($duplicate->exists()) {
            $res['message'] = 'nama already exists!';
            return $this->jsonFalse($res);
        }
        if ($this->report_check_custom_sql($sql, $reason) === null) {
            $res['message'] = $reason;
            return $this->jsonFalse($res);
        }

        $model->nama = $nama;
        $model->sql_injection = $sql;
        if ($action === 'insert') {
            $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->created_by = $nik;
        }
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_by = $nik;
        $model->save();

        $res['message'] = $action === 'insert' ? 'Template report created successfully' : 'Template report updated successfully';
        if ($action === 'insert') $res['data'] = ['id' => $model->id];
        return $this->jsonTrue($res);
    }

    #### REPORT BUILDER: templates ####

    ## page (1-based) and limit, clamped to config page_size / max_page_size.
    private function report_page(array $input)
    {
        $page = max(1, (int) ($input['page'] ?? 1));
        $limit = (int) ($input['limit'] ?? 0);
        if ($limit < 1) $limit = config('report_builder.page_size');
        return [$page, min($limit, config('report_builder.max_page_size'))];
    }

    ## Physical, schema-qualified name of a payroll table, e.g. `u1043214_payroll_2026`.`trn_template_report`.
    private function report_payroll_table(string $table)
    {
        return $this->report_quote(TrnTemplateReportModel::schemas()['payroll']) . '.' . $this->report_quote($table);
    }

    ## config is read only once the column exists (it is added by hand, see the 2026-10-29 spec); before that it comes back null.
    private function report_find_template($id)
    {
        $config = $this->report_has_config_column() ? 'config' : 'NULL AS config';
        return DB::select("SELECT id, nama, sql_injection, $config, created_by, created_at, updated_by, updated_at
            FROM " . $this->report_payroll_table('trn_template_report') . " WHERE id = ?", [$id])[0] ?? null;
    }

    private function report_has_config_column()
    {
        return isset(TrnTemplateReportModel::metadata()['tables']['payroll.trn_template_report']['columns']['config']);
    }

    ## Detail rows of a template in pick order, in the request row format.
    private function report_template_rows($id)
    {
        $details = DB::select("SELECT tabel, kolum, tabel_referensi, foreign_key FROM " . $this->report_payroll_table('trn_template_report_detail')
            . " WHERE id_trn_template_report = ? ORDER BY id", [$id]);
        return array_map(fn ($d) => [
            'tabel' => (string) $d->tabel,
            'kolum' => (string) $d->kolum,
            'tabel_referensi' => (string) $d->tabel_referensi,
            'foreign_key' => (string) $d->foreign_key,
        ], $details);
    }

    private function report_holds_sql_key($nik)
    {
        return $nik !== null && in_array(config('report_builder.sql_key'), CheckAccess::cachedKeys((string) $nik));
    }

    private function report_can_see($template, $nik)
    {
        return $template->sql_injection === null || $template->created_by === $nik || $this->report_holds_sql_key($nik);
    }

    ## Strict check before a save: every row must exist and walk from the base. null + $reason when one does not.
    private function report_rows_for_save(array $rows, &$reason)
    {
        $meta = TrnTemplateReportModel::metadata();
        $resolved = $this->report_resolve_rows($meta, $this->report_adjacency($meta), $rows);
        foreach ($resolved as $i => $row) {
            $item = 'Row ' . ($i + 1) . " ({$row['tabel']}.{$row['kolum']})";
            if (!$row['valid']) {
                $reason = "$item: table or column not found!";
                return null;
            }
            if (!$row['reachable'] || $row['repathed']) {
                $reason = "$item: path no longer exists!";
                return null;
            }
        }
        return $resolved;
    }

    ## Strict check of a config before a save (any broken item rejects it). JSON text to store, null for no config,
    ## false + $reason when it cannot be saved (also when the config column has not been added yet, so a filter is never dropped).
    private function report_config_for_save(array $resolved, $config, &$reason)
    {
        if ($config === null) return null;
        if ($config === false) {
            $reason = 'config is not valid JSON!';
            return false;
        }
        if (!$this->report_has_config_column()) {
            $reason = 'config column is missing on trn_template_report!';
            return false;
        }
        $meta = TrnTemplateReportModel::metadata();
        $prepared = $this->report_prepare_config($meta, $this->report_adjacency($meta), $resolved, $config, $reason, $broken);
        if ($prepared === null) return false;
        return json_encode($prepared['config'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    ## All detail rows of a template in one bulk insert (insert() skips model events, so audit columns are set here).
    private function report_insert_details($id, array $resolved, $nik)
    {
        $now = Carbon::now()->format('Y-m-d H:i:s');
        TrnTemplateReportDetailModel::insert(array_map(fn ($row) => [
            'id_trn_template_report' => $id,
            'tabel' => $row['tabel'],
            'kolum' => $row['kolum'],
            'tabel_referensi' => $row['tabel_referensi'] !== '' ? $row['tabel_referensi'] : null,
            'foreign_key' => $row['foreign_key'] !== '' ? $row['foreign_key'] : null,
            'created_at' => $now,
            'updated_at' => $now,
            'created_by' => $nik,
            'updated_by' => $nik,
        ], $resolved));
    }

    #### REPORT BUILDER: config (filters, pick, params) ####

    private const REPORT_CONFIG_KEYS = ['version', 'mode', 'filter', 'pick', 'aggregates', 'sort', 'column_order', 'calculated',
        'dimensions', 'measures', 'measure_filter', 'limit', 'paginate', 'group_key'];
    private const REPORT_SUMMARY_KEYS = ['dimensions', 'measures', 'measure_filter', 'limit', 'paginate'];
    private const REPORT_RELATIVE = ['today', 'yesterday', 'this_month', 'last_month', 'this_year', 'last_n_days', 'this_period', 'last_period'];
    private const REPORT_HAS = ['has_any', 'has_none'];

    ## trn_cutoff_period rows by Y-m, read once per request.
    private array $reportCutoffs = [];

    ## config from a request or a stored template: array, JSON text, or null / '' / [] for none. false when the text is not JSON.
    private function report_decode_config($config)
    {
        if ($config === null || $config === '' || $config === []) return null;
        if (is_string($config)) {
            $decoded = json_decode($config, true);
            return is_array($decoded) ? ($decoded ?: null) : false;
        }
        return $config;
    }

    ## Full check of a config against the displayed rows: shape, every col resolves, picks, operators and values per column type,
    ## and where each filter item runs. Returns what report_run_rows needs, or null + $reason ($broken lists unresolved pointers).
    private function report_prepare_config(array $meta, array $adj, array $rows, $config, &$reason, &$broken)
    {
        $broken = [];
        $params = $this->report_check_config_shape($config, $reason);
        if ($params === null) return null;

        $pointers = [];
        $this->report_config_walk($config, function ($ptr, $col) use (&$pointers) {
            $pointers[$ptr] = $col;
            return $col;
        });
        // Every col walks from the same base as the displayed rows, through the same code (paths completed, repathed flagged).
        $cols = $pointers ? array_combine(array_keys($pointers), array_slice($this->report_resolve_rows($meta, $adj, [$rows[0], ...array_values($pointers)]), 1)) : [];
        $broken = array_keys(array_filter($cols, fn ($col) => !$col['valid'] || !$col['reachable'] || $col['repathed']));
        if ($broken) {
            $reason = 'Config items no longer exist: ' . implode(', ', $broken) . '!';
            return null;
        }

        $picks = $this->report_config_picks($meta, $config, $cols, $reason);
        if ($picks === null) return null;
        foreach ($cols as $ptr => $col) {
            $cols[$ptr] += $this->report_col_side($col['edges'], $picks) + [
                'group' => $this->report_type_group($meta, $col['tabel'], $col['kolum']),
                'type' => $meta['tables'][$col['tabel']]['columns'][$col['kolum']]['type'],
            ];
        }

        if (isset($cols['group_key']) && !$this->report_check_group_key($config, $rows, $cols, $reason)) return null;

        // Leaves of the filter and of every aggregates[i].where: same operator / value rules, one param list.
        $filter = $config['filter'] ?? null;
        $leaves = [];
        foreach ($this->report_condition_trees($config) as $treePtr => $tree) $leaves += $this->report_all_leaves($tree, $treePtr);
        foreach ($leaves as $ptr => $leaf) {
            $col = $cols[$ptr];
            $item = "$ptr ({$col['tabel']}.{$col['kolum']})";
            $operator = $leaf['operator'];
            if (in_array($operator, self::REPORT_HAS, true)) {
                if ($col['side'] !== 'many') {
                    $reason = "$item: $operator needs a many-side table!";
                    return null;
                }
                foreach ($this->report_leaves($leaf['value'], "$ptr.value") as $innerPtr => $inner) {
                    if ($this->report_edge_key($cols[$innerPtr]['edges']) !== $this->report_edge_key($col['edges'])) {
                        $reason = "$innerPtr: conditions inside $operator must be on {$col['tabel']} itself!";
                        return null;
                    }
                }
                continue;
            }
            $allowed = [...config("report_builder.operators.{$col['group']}"), ...config('report_builder.operators.any')];
            if (!in_array($operator, $allowed, true)) {
                $reason = "$item: operator $operator is not allowed on a {$col['group']} column!";
                return null;
            }
            if (!$this->report_check_value($col['group'], $operator, $leaf['value'] ?? null, $reason)) {
                $reason = "$item: $reason";
                return null;
            }
        }

        $summary = $config['mode'] === 'summary';
        $split = ['base' => [], 'branch' => []];
        if ($filter !== null) {
            $split = $this->report_split_filter($meta, $rows, $filter, $cols, $picks, $reason, $summary);
            if ($split === null) return null;
        }

        foreach ($config['aggregates'] ?? [] as $i => $aggregate) {
            $col = $cols["aggregates[$i]"];
            $item = "aggregates[$i] ({$col['tabel']}.{$col['kolum']})";
            $agg = $aggregate['agg'];
            if ($col['side'] !== 'many') {
                $reason = "$item: {$col['tabel']} is one row per base row, use a picked column!";
                return null;
            }
            if (!in_array($agg, config("report_builder.aggregates.{$col['group']}"), true)) {
                $reason = "$item: $agg is not allowed on a {$col['group']} column!";
                return null;
            }
            if (in_array($agg, ['sum', 'avg', 'count'], true) && $this->report_fans_out($col['edges'])) {
                $reason = "aggregates[$i]: $agg would count {$col['tabel']} rows more than once on this path, use min / max / count_distinct!";
                return null;
            }
            // A many-side leaf on the col's path shares its first many-side table, so it is true or false once per aggregated row.
            $colKey = $this->report_edge_key($col['edges']);
            foreach (isset($aggregate['where']) ? $this->report_leaves($aggregate['where'], "aggregates[$i].where") : [] as $leafPtr => $leaf) {
                $leafCol = $cols[$leafPtr];
                if ($leafCol['side'] !== 'many' || !$this->report_on_path($colKey, $this->report_edge_key($leafCol['edges']))) {
                    $reason = "$leafPtr: conditions must be on {$col['tabel']} or a table before it on the same path!";
                    return null;
                }
            }
        }

        // Summary sort refs are checked against the dimensions in report_prepare_summary.
        foreach ($summary ? [] : $config['sort'] ?? [] as $i => $entry) {
            if (!isset($entry['col'])) continue;
            $col = $cols["sort[$i]"];
            if ($col['side'] === 'many') {
                $reason = "sort[$i] ({$col['tabel']}.{$col['kolum']}): sorting by a many-side column is available in summary mode!";
                return null;
            }
        }

        // CASE columns run in the step-1 SELECT: every condition and output col is one per base row; a many-side table only
        // through has_any / has_none (report_leaves stops at those, their inner leaves were checked above).
        $calcTypes = [];
        foreach ($config['calculated'] ?? [] as $i => $calc) {
            foreach ($calc['cases'] as $j => $case) {
                foreach ($this->report_leaves($case['when'], "calculated[$i].cases[$j].when") as $leafPtr => $leaf) {
                    $col = $cols[$leafPtr];
                    if ($col['side'] === 'many' && !in_array($leaf['operator'], self::REPORT_HAS, true)) {
                        $reason = "$leafPtr ({$col['tabel']}.{$col['kolum']}): CASE conditions must be on one-per-row columns, use has_any / has_none for {$col['tabel']}!";
                        return null;
                    }
                }
            }
            $outputs = [];
            foreach ($calc['cases'] as $j => $case) $outputs["calculated[$i].cases[$j].then"] = $case['then'];
            if (isset($calc['else'])) $outputs["calculated[$i].else"] = $calc['else'];
            $calcTypes[$i] = $this->report_output_group($outputs, $cols, "calculated[$i]", $reason);
            if ($calcTypes[$i] === null) return null;
        }

        $prepSummary = null;
        if ($summary) {
            $prepSummary = $this->report_prepare_summary($config, $cols, $calcTypes, $reason);
            if ($prepSummary === null) return null;
            $keys = array_column($prepSummary['columns'], 'key');
        } else {
            $keys = [...array_map(fn ($i) => "c$i", array_keys($rows)), ...array_map(fn ($aggregate) => 'agg_' . $aggregate['id'], $config['aggregates'] ?? []),
                ...array_map(fn ($calc) => 'calc_' . $calc['id'], $config['calculated'] ?? [])];
        }
        foreach ($config['column_order'] ?? [] as $key) {
            if (!in_array($key, $keys, true)) {
                $reason = "column_order: $key is unknown!";
                return null;
            }
        }

        // measure_filter leaves (no col) are typed by their measure.
        $leafCols = $cols + ($prepSummary['leaf_cols'] ?? []);
        if (isset($config['measure_filter'])) $leaves += $this->report_leaves($config['measure_filter'], 'measure_filter');
        $paramList = [];
        foreach ($params as $param => $ptr) {
            $paramList[] = ['param' => $param, 'label' => $leaves[$ptr]['label'], 'operator' => $leaves[$ptr]['operator'],
                'type' => $leafCols[$ptr]['group'], 'default' => $leaves[$ptr]['value'] ?? null];
        }

        return [
            // Stored and returned with every path completed (compute once, echo back).
            'config' => $this->report_config_walk($config, fn ($ptr, $col) => [
                'tabel' => $cols[$ptr]['tabel'],
                'kolum' => $cols[$ptr]['kolum'],
                'tabel_referensi' => $cols[$ptr]['tabel_referensi'],
                'foreign_key' => $cols[$ptr]['foreign_key'],
            ]),
            'cols' => $cols,
            'picks' => $picks,
            'split' => $split,
            'params' => $params,
            'param_list' => $paramList,
            'calc_types' => $calcTypes,
            'mode' => $config['mode'],
            'summary' => $prepSummary,
            'measure_leaf_cols' => $prepSummary['leaf_cols'] ?? [],
        ];
    }

    ## group_key checks on a resolved config: one per base row (a many-side column would repeat rows between groups), one of the
    ## displayed rows (same table, column and path), and sort only by the key. false + $reason when one fails.
    private function report_check_group_key(array $config, array $rows, array $cols, &$reason)
    {
        $key = $cols['group_key'];
        $item = "{$key['tabel']}.{$key['kolum']}";
        if ($key['side'] === 'many') {
            $reason = "config.group_key ($item): the key must be one per base row, pick the latest row or choose another column!";
            return false;
        }
        $keyPath = $this->report_edge_key($key['edges']);
        $picked = array_filter($rows, fn ($row) => $row['valid'] && $row['reachable'] && $row['tabel'] === $key['tabel']
            && $row['kolum'] === $key['kolum'] && $this->report_edge_key($row['edges']) === $keyPath);
        if (!$picked) {
            $reason = "config.group_key ($item) must be one of the picked columns!";
            return false;
        }
        foreach ($config['sort'] ?? [] as $i => $entry) {
            $sort = $cols["sort[$i]"] ?? null;
            if ($sort === null || $sort['tabel'] !== $key['tabel'] || $sort['kolum'] !== $key['kolum'] || $this->report_edge_key($sort['edges']) !== $keyPath) {
                $reason = "sort[$i]: with group_key, sort only by the key column!";
                return false;
            }
        }
        return true;
    }

    ## Summary checks on a resolved config: dimensions one per base row and unique, each measure direct (one-per-row col) or inner
    ## (many-side col, aggregated per base row first) with an agg its type allows, measure where items split into outer (per base
    ## row) and inner (on the measure's own table), measure_filter operators / values by measure type, sort refs.
    ## Returns [dimensions, measures, sort, columns (output keys in natural order), leaf_cols], or null + $reason.
    private function report_prepare_summary(array $config, array $cols, array $calcTypes, &$reason)
    {
        $calcIndex = array_flip(array_column($config['calculated'] ?? [], 'id'));
        $dimensions = [];
        $columns = [];
        $seen = [];
        foreach ($config['dimensions'] ?? [] as $i => $dimension) {
            if (isset($dimension['calc'])) {
                $seenKey = 'calc|' . $dimension['calc'];
                $calc = $config['calculated'][$calcIndex[$dimension['calc']]];
                $dimensions[] = ['key' => 'calc_' . $calc['id'], 'calc' => $calcIndex[$dimension['calc']]];
                $columns[] = ['key' => 'calc_' . $calc['id'], 'id' => $calc['id'], 'label' => $calc['label'],
                    'type' => $calcTypes[$calcIndex[$dimension['calc']]], 'role' => 'dimension'];
            } else {
                $col = $cols["dimensions[$i]"];
                if ($col['side'] === 'many') {
                    $reason = "dimensions[$i] ({$col['tabel']}.{$col['kolum']}): a dimension must be one per base row, pick the latest row or choose another base table!";
                    return null;
                }
                $seenKey = $this->report_edge_key($col['edges']) . '.' . $col['kolum'];
                $dimensions[] = ['key' => "d$i", 'ptr' => "dimensions[$i]"];
                $columns[] = ['key' => "d$i", 'tabel' => $col['tabel'], 'kolum' => $col['kolum'], 'path' => $col['path'],
                    'label' => "{$col['tabel']}.{$col['kolum']}", 'type' => $col['group'], 'role' => 'dimension'];
            }
            if (isset($seen[$seenKey])) {
                $reason = "dimensions[$i] is listed twice!";
                return null;
            }
            $seen[$seenKey] = "dimensions[$i]";
        }

        $measures = [];
        $types = [];
        foreach ($config['measures'] as $i => $measure) {
            $col = $cols["measures[$i]"];
            $item = "measures[$i] ({$col['tabel']}.{$col['kolum']})";
            $agg = $measure['agg'];
            $inner = $col['side'] === 'many';
            if ($inner && $agg === 'count_distinct') {
                $reason = "$item: $agg is not available on a many-side column in summary mode!";
                return null;
            }
            if (!in_array($agg, config("report_builder.aggregates.{$col['group']}"), true)) {
                $reason = "$item: $agg is not allowed on a {$col['group']} column!";
                return null;
            }
            if ($inner && in_array($agg, ['sum', 'avg', 'count'], true) && $this->report_fans_out($col['edges'])) {
                $reason = "measures[$i]: $agg would count {$col['tabel']} rows more than once on this path, use min / max!";
                return null;
            }

            // Each top-level where item runs once per base row (outer: one-per-row cols, has_any / has_none) or per row of the
            // measure's own many-side table (inner: on its path). A root `or` is one item.
            $outer = [];
            $innerItems = [];
            $where = $measure['where'] ?? null;
            $colKey = $this->report_edge_key($col['edges']);
            foreach ($where === null ? [] : ($where['op'] === 'and' ? $where['items'] : [$where]) as $j => $node) {
                $ptr = $where['op'] === 'and' ? "measures[$i].where.items[$j]" : "measures[$i].where";
                $kinds = [];
                foreach ($this->report_leaves($node, $ptr) as $leafPtr => $leaf) {
                    $leafCol = $cols[$leafPtr];
                    if ($leafCol['side'] !== 'many' || in_array($leaf['operator'], self::REPORT_HAS, true)) {
                        $kinds['outer'] = true;
                    } elseif ($inner && $this->report_on_path($colKey, $this->report_edge_key($leafCol['edges']))) {
                        $kinds['inner'] = true;
                    } else {
                        $kinds['bad'] = true;
                    }
                }
                if (isset($kinds['bad']) || count($kinds) > 1) {
                    $reason = "$ptr: a measure condition must be on one-per-row columns or on {$col['tabel']} itself, not both!";
                    return null;
                }
                if (isset($kinds['inner'])) {
                    $innerItems[$ptr] = $node;
                } else {
                    $outer[$ptr] = $node;
                }
            }

            $group = in_array($agg, ['min', 'max'], true) ? $col['group'] : 'number';
            // A min / max keeps its column type (date vs datetime); other measures are plain numbers.
            $types[$measure['id']] = ['group' => $group, 'type' => $group === $col['group'] ? $col['type'] : 'decimal'];
            $measures[] = ['id' => $measure['id'], 'ptr' => "measures[$i]", 'agg' => $agg, 'inner' => $inner,
                'outer_items' => $outer, 'inner_items' => $innerItems];
            $columns[] = ['key' => 'm_' . $measure['id'], 'id' => $measure['id'], 'label' => $measure['label'], 'tabel' => $col['tabel'],
                'kolum' => $col['kolum'], 'path' => $col['path'], 'aggregate' => $agg, 'type' => $group, 'role' => 'measure'];
        }

        $leafCols = [];
        foreach (isset($config['measure_filter']) ? $this->report_leaves($config['measure_filter'], 'measure_filter') : [] as $ptr => $leaf) {
            $type = $types[$leaf['measure']];
            $operator = $leaf['operator'];
            $item = "$ptr (measure {$leaf['measure']})";
            if (!in_array($operator, [...config("report_builder.operators.{$type['group']}"), ...config('report_builder.operators.any')], true)) {
                $reason = "$item: operator $operator is not allowed on a {$type['group']} measure!";
                return null;
            }
            if (!$this->report_check_value($type['group'], $operator, $leaf['value'] ?? null, $reason)) {
                $reason = "$item: $reason";
                return null;
            }
            $leafCols[$ptr] = $type + ['measure' => $leaf['measure']];
        }

        // Sort by a dimension (col or calc) or a measure; the output key is what the outer ORDER BY uses.
        $sort = [];
        foreach ($config['sort'] ?? [] as $i => $entry) {
            if (isset($entry['measure'])) {
                $key = 'm_' . $entry['measure'];
            } elseif (isset($entry['calc'])) {
                if (!isset($seen['calc|' . $entry['calc']])) {
                    $reason = "sort[$i]: calculated column {$entry['calc']} is not a dimension!";
                    return null;
                }
                $key = 'calc_' . $entry['calc'];
            } else {
                $col = $cols["sort[$i]"];
                $dimPtr = $seen[$this->report_edge_key($col['edges']) . '.' . $col['kolum']] ?? null;
                if ($dimPtr === null) {
                    $reason = "sort[$i]: {$col['tabel']}.{$col['kolum']} is not a dimension!";
                    return null;
                }
                $key = 'd' . substr($dimPtr, strlen('dimensions['), -1);
            }
            $sort[] = ['key' => $key, 'dir' => $entry['dir']];
        }

        return ['dimensions' => $dimensions, 'measures' => $measures, 'sort' => $sort, 'columns' => $columns, 'leaf_cols' => $leafCols];
    }

    ## Type group shared by every then / else of a CASE column ([pointer => output]). A col output has its column's group; a number
    ## literal is number, a text literal is text, or date when it is a strict Y-m-d[ H:i:s] and another output is a date column.
    ## Output cols must be one per base row. null + $reason when they are not, or when the outputs mix groups.
    private function report_output_group(array $outputs, array $cols, string $item, &$reason)
    {
        $colGroups = [];
        foreach ($outputs as $ptr => $out) {
            if (!isset($out['col'])) continue;
            $col = $cols[$ptr];
            if ($col['side'] === 'many') {
                $reason = "$ptr ({$col['tabel']}.{$col['kolum']}): CASE outputs must be one-per-row columns!";
                return null;
            }
            $colGroups[] = $col['group'];
        }
        $groups = [];
        foreach ($outputs as $ptr => $out) {
            $value = $out['value'] ?? null;
            $groups[] = match (true) {
                isset($out['col']) => $cols[$ptr]['group'],
                !is_string($value) => 'number',
                in_array('date', $colGroups, true) && ($this->report_date_ok($value, 'Y-m-d') || $this->report_date_ok($value, 'Y-m-d H:i:s')) => 'date',
                default => 'text',
            };
        }
        $groups = array_values(array_unique($groups));
        if (count($groups) > 1) {
            $reason = "$item: outputs mix {$groups[0]} and {$groups[1]}, use one type!";
            return null;
        }
        return $groups[0];
    }

    ## Shape of a config before anything is resolved: keys, version, mode, node structure, caps, params, pick, aggregates, calculated, sort and
    ## column_order entries. The filter, every aggregates[i].where and every calculated when share one condition count and one param list.
    ## Returns the params [param => pointer], or null + $reason.
    private function report_check_config_shape($config, &$reason)
    {
        if (!is_array($config)) {
            $reason = 'config must be an object!';
            return null;
        }
        foreach (array_keys($config) as $key) {
            if (!in_array($key, self::REPORT_CONFIG_KEYS, true)) {
                $reason = "config.$key is unknown!";
                return null;
            }
        }
        if ((string) ($config['version'] ?? '') !== '1') {
            $reason = 'config.version must be 1!';
            return null;
        }
        $mode = $config['mode'] ?? '';
        if (!in_array($mode, ['detail', 'summary'], true)) {
            $reason = 'config.mode must be detail or summary!';
            return null;
        }
        // Keys of the other mode are refused, not ignored: a saved config must mean the same thing in both readers.
        foreach (self::REPORT_SUMMARY_KEYS as $key) {
            if ($mode === 'detail' && array_key_exists($key, $config)) {
                $reason = "config.$key is only for summary mode!";
                return null;
            }
        }
        if ($mode === 'summary' && array_key_exists('aggregates', $config)) {
            $reason = 'config.aggregates is only for detail mode, use measures!';
            return null;
        }
        // group_key: one row per key value. Aggregate and CASE columns would have to be computed per group, which summary mode does.
        if (($config['group_key'] ?? null) !== null) {
            if ($mode === 'summary') {
                $reason = 'config.group_key is only for detail mode, use dimensions!';
                return null;
            }
            if (!$this->report_col_ok($config['group_key'])) {
                $reason = 'config.group_key needs tabel and kolum!';
                return null;
            }
            if (!empty($config['aggregates'])) {
                $reason = 'config.aggregates is not available with group_key, use summary mode!';
                return null;
            }
            if (!empty($config['calculated'])) {
                $reason = 'config.calculated is not available with group_key, use summary mode!';
                return null;
            }
        }

        $picks = $config['pick'] ?? [];
        if (!is_array($picks) || !array_is_list($picks)) {
            $reason = 'config.pick must be a list!';
            return null;
        }
        foreach ($picks as $i => $pick) {
            if (!is_array($pick) || !is_array($pick['col'] ?? null) || !in_array($pick['mode'] ?? '', ['latest', 'earliest'], true)
                || !(($pick['order_by'] ?? null) === null || is_string($pick['order_by']))) {
                $reason = "pick[$i] needs col, mode (latest or earliest) and an optional order_by column!";
                return null;
            }
        }

        $params = [];
        $count = 0;
        $filter = $config['filter'] ?? null;
        if ($filter !== null) {
            if (!is_array($filter) || ($filter['type'] ?? '') !== 'group') {
                $reason = 'config.filter must be a group!';
                return null;
            }
            if (!$this->report_check_node($filter, 'filter', 1, false, $count, $params, $reason)) return null;
        }

        $aggregates = $config['aggregates'] ?? [];
        if (!is_array($aggregates) || !array_is_list($aggregates)) {
            $reason = 'aggregates must be a list!';
            return null;
        }
        if (count($aggregates) > config('report_builder.max_aggregates')) {
            $reason = 'Too many aggregates (max ' . config('report_builder.max_aggregates') . ')!';
            return null;
        }
        $aggs = array_merge(...array_values(config('report_builder.aggregates')));
        $ids = [];
        foreach ($aggregates as $i => $aggregate) {
            if (!is_array($aggregate) || !is_string($aggregate['id'] ?? null) || !preg_match('/^[A-Za-z0-9_]+$/', $aggregate['id'])
                || !is_string($aggregate['label'] ?? null) || $aggregate['label'] === '' || !$this->report_col_ok($aggregate['col'] ?? null)
                || !in_array($aggregate['agg'] ?? '', $aggs, true)) {
                $reason = "aggregates[$i] needs id, label, col and agg!";
                return null;
            }
            if (isset($ids[$aggregate['id']])) {
                $reason = "aggregates[$i]: id already exists!";
                return null;
            }
            $ids[$aggregate['id']] = true;

            $where = $aggregate['where'] ?? null;
            if ($where === null) continue;
            $ptr = "aggregates[$i].where";
            if (!is_array($where) || ($where['type'] ?? '') !== 'group') {
                $reason = "$ptr must be a group!";
                return null;
            }
            if (!$this->report_check_node($where, $ptr, 1, false, $count, $params, $reason)) return null;
            foreach ($this->report_leaves($where, $ptr) as $leafPtr => $leaf) {
                if (in_array($leaf['operator'], self::REPORT_HAS, true)) {
                    $reason = "$leafPtr: has_any / has_none is not allowed in an aggregate where!";
                    return null;
                }
            }
        }

        $calculated = $config['calculated'] ?? [];
        if (!is_array($calculated) || !array_is_list($calculated)) {
            $reason = 'calculated must be a list!';
            return null;
        }
        if (count($calculated) > config('report_builder.max_calculated')) {
            $reason = 'Too many calculated columns (max ' . config('report_builder.max_calculated') . ')!';
            return null;
        }
        $calcIds = [];
        foreach ($calculated as $i => $calc) {
            if (!is_array($calc) || !is_string($calc['id'] ?? null) || !preg_match('/^[A-Za-z0-9_]+$/', $calc['id'])
                || !is_string($calc['label'] ?? null) || $calc['label'] === ''
                || !is_array($calc['cases'] ?? null) || !$calc['cases'] || !array_is_list($calc['cases'])) {
                $reason = "calculated[$i] needs id, label and cases!";
                return null;
            }
            if (isset($calcIds[$calc['id']])) {
                $reason = "calculated[$i]: id already exists!";
                return null;
            }
            $calcIds[$calc['id']] = true;
            if (count($calc['cases']) > config('report_builder.max_cases')) {
                $reason = "calculated[$i]: too many cases (max " . config('report_builder.max_cases') . ')!';
                return null;
            }
            foreach ($calc['cases'] as $j => $case) {
                $ptr = "calculated[$i].cases[$j]";
                $when = is_array($case) ? ($case['when'] ?? null) : null;
                if (!is_array($when) || ($when['type'] ?? '') !== 'group') {
                    $reason = "$ptr.when must be a group!";
                    return null;
                }
                if (!$this->report_check_node($when, "$ptr.when", 1, false, $count, $params, $reason)) return null;
                if (!$this->report_check_output($case['then'] ?? null, "$ptr.then", $reason)) return null;
            }
            if (array_key_exists('else', $calc) && !$this->report_check_output($calc['else'], "calculated[$i].else", $reason)) return null;
        }

        // Summary mode: dimensions, measures (+ where), measure_filter, limit, paginate (refused in detail mode above).
        $measureIds = [];
        if ($mode === 'summary') {
            $dimensions = $config['dimensions'] ?? [];
            if (!is_array($dimensions) || !array_is_list($dimensions)) {
                $reason = 'dimensions must be a list!';
                return null;
            }
            if (count($dimensions) > config('report_builder.max_dimensions')) {
                $reason = 'Too many dimensions (max ' . config('report_builder.max_dimensions') . ')!';
                return null;
            }
            foreach ($dimensions as $i => $dimension) {
                $byCol = is_array($dimension) && count($dimension) === 1 && $this->report_col_ok($dimension['col'] ?? null);
                $byCalc = is_array($dimension) && count($dimension) === 1 && is_string($dimension['calc'] ?? null);
                if (!$byCol && !$byCalc) {
                    $reason = "dimensions[$i] must be { col } or { calc }!";
                    return null;
                }
                if ($byCalc && !isset($calcIds[$dimension['calc']])) {
                    $reason = "dimensions[$i]: calculated column {$dimension['calc']} is unknown!";
                    return null;
                }
            }

            $measures = $config['measures'] ?? null;
            if (!is_array($measures) || !$measures || !array_is_list($measures)) {
                $reason = 'measures must be a non-empty list!';
                return null;
            }
            if (count($measures) > config('report_builder.max_measures')) {
                $reason = 'Too many measures (max ' . config('report_builder.max_measures') . ')!';
                return null;
            }
            $measureAggs = array_diff(array_merge(...array_values(config('report_builder.aggregates'))), ['distinct']);
            foreach ($measures as $i => $measure) {
                if (!is_array($measure) || !is_string($measure['id'] ?? null) || !preg_match('/^[A-Za-z0-9_]+$/', $measure['id'])
                    || !is_string($measure['label'] ?? null) || $measure['label'] === '' || !$this->report_col_ok($measure['col'] ?? null)
                    || !in_array($measure['agg'] ?? '', $measureAggs, true)) {
                    $reason = "measures[$i] needs id, label, col and agg!";
                    return null;
                }
                if (isset($measureIds[$measure['id']])) {
                    $reason = "measures[$i]: id already exists!";
                    return null;
                }
                $measureIds[$measure['id']] = true;

                $where = $measure['where'] ?? null;
                if ($where === null) continue;
                if (!is_array($where) || ($where['type'] ?? '') !== 'group') {
                    $reason = "measures[$i].where must be a group!";
                    return null;
                }
                if (!$this->report_check_node($where, "measures[$i].where", 1, false, $count, $params, $reason)) return null;
            }

            $measureFilter = $config['measure_filter'] ?? null;
            if ($measureFilter !== null) {
                if (!is_array($measureFilter) || ($measureFilter['type'] ?? '') !== 'group') {
                    $reason = 'measure_filter must be a group!';
                    return null;
                }
                if (!$this->report_check_node($measureFilter, 'measure_filter', 1, false, $count, $params, $reason, $measureIds)) return null;
            }

            $top = $config['limit'] ?? null;
            $maxRows = (int) config('report_builder.summary_max_rows');
            if ($top !== null && (!is_int($top) || $top < 1 || $top > $maxRows)) {
                $reason = "limit must be a whole number from 1 to $maxRows!";
                return null;
            }
            if (array_key_exists('paginate', $config) && !is_bool($config['paginate'])) {
                $reason = 'paginate must be true or false!';
                return null;
            }
        }

        $sort = $config['sort'] ?? [];
        if (!is_array($sort) || !array_is_list($sort)) {
            $reason = 'sort must be a list!';
            return null;
        }
        if (count($sort) > config('report_builder.max_sort')) {
            $reason = 'Too many sort columns (max ' . config('report_builder.max_sort') . ')!';
            return null;
        }
        foreach ($sort as $i => $entry) {
            $byCol = is_array($entry) && $this->report_col_ok($entry['col'] ?? null) && !isset($entry['calc']);
            $byCalc = is_array($entry) && is_string($entry['calc'] ?? null) && !isset($entry['col']);
            if ($mode === 'summary') {
                // Summary also sorts by a measure; exactly one of col / calc / measure.
                $byMeasure = is_array($entry) && is_string($entry['measure'] ?? null) && !isset($entry['col']) && !isset($entry['calc']);
                $byOne = (($byCol || $byCalc) && !isset($entry['measure'])) || $byMeasure;
                if (!$byOne || !in_array($entry['dir'] ?? '', ['asc', 'desc'], true)) {
                    $reason = "sort[$i] needs col, calc or measure, and dir (asc or desc)!";
                    return null;
                }
                if ($byMeasure && !isset($measureIds[$entry['measure']])) {
                    $reason = "sort[$i]: measure {$entry['measure']} is unknown!";
                    return null;
                }
            } elseif (!($byCol || $byCalc) || !in_array($entry['dir'] ?? '', ['asc', 'desc'], true)) {
                $reason = "sort[$i] needs col or calc, and dir (asc or desc)!";
                return null;
            }
            if ($byCalc && !isset($calcIds[$entry['calc']])) {
                $reason = "sort[$i]: calculated column {$entry['calc']} is unknown!";
                return null;
            }
        }

        // Keys are checked against the rows and aggregates in report_prepare_config; here only the shape and duplicates.
        $order = $config['column_order'] ?? [];
        if (!is_array($order) || !array_is_list($order) || array_filter($order, fn ($key) => !is_string($key) || $key === '')) {
            $reason = 'column_order must be a list of column keys!';
            return null;
        }
        foreach (array_count_values($order) as $key => $n) {
            if ($n > 1) {
                $reason = "column_order: $key is listed twice!";
                return null;
            }
        }
        return $params;
    }

    ## then / else of a CASE column: exactly one of { value: text (max length) or number } or { col }.
    private function report_check_output($out, string $ptr, &$reason)
    {
        if (!is_array($out) || count($out) !== 1 || !(array_key_exists('value', $out) || array_key_exists('col', $out))) {
            $reason = "$ptr must be { value } or { col }!";
            return false;
        }
        if (array_key_exists('col', $out)) {
            if ($this->report_col_ok($out['col'])) return true;
            $reason = "$ptr.col needs tabel and kolum!";
            return false;
        }
        $value = $out['value'];
        if (is_int($value) || is_float($value) || (is_string($value) && mb_strlen($value) <= config('report_builder.max_literal_length'))) return true;
        $reason = "$ptr: value must be text (max " . config('report_builder.max_literal_length') . ') or a number!';
        return false;
    }

    ## A config col reference before it is resolved: tabel and kolum as non-empty strings.
    private function report_col_ok($col)
    {
        return is_array($col) && is_string($col['tabel'] ?? null) && is_string($col['kolum'] ?? null) && $col['tabel'] !== '' && $col['kolum'] !== '';
    }

    ## One node of a condition tree, recursively. Depth counts groups (the filter itself is 1); has_any / has_none groups count too.
    ## With $measureIds (measure_filter) a leaf names a known measure instead of a col, and has_any / has_none is refused.
    private function report_check_node($node, string $ptr, int $depth, bool $insideHas, int &$count, array &$params, &$reason, ?array $measureIds = null)
    {
        if (!is_array($node)) {
            $reason = "$ptr must be an object!";
            return false;
        }
        $type = $node['type'] ?? '';
        if ($type === 'group') {
            if ($depth > config('report_builder.max_condition_depth')) {
                $reason = "$ptr: groups are nested too deep (max " . config('report_builder.max_condition_depth') . ')!';
                return false;
            }
            if (!in_array($node['op'] ?? '', ['and', 'or'], true)) {
                $reason = "$ptr.op must be and or or!";
                return false;
            }
            if (!is_array($node['items'] ?? null) || !$node['items'] || !array_is_list($node['items'])) {
                $reason = "$ptr.items must be a non-empty list!";
                return false;
            }
            foreach ($node['items'] as $i => $item) {
                if (!$this->report_check_node($item, "$ptr.items[$i]", $depth + 1, $insideHas, $count, $params, $reason, $measureIds)) return false;
            }
            return true;
        }
        if ($type !== 'condition') {
            $reason = "$ptr.type must be group or condition!";
            return false;
        }
        if (++$count > config('report_builder.max_conditions')) {
            $reason = 'Too many conditions (max ' . config('report_builder.max_conditions') . ')!';
            return false;
        }

        if ($measureIds !== null) {
            if (!is_string($node['measure'] ?? null) || !isset($measureIds[$node['measure']])) {
                $reason = "$ptr.measure is unknown!";
                return false;
            }
        } else {
            $col = $node['col'] ?? null;
            if (!is_array($col) || !is_string($col['tabel'] ?? null) || !is_string($col['kolum'] ?? null) || $col['tabel'] === '' || $col['kolum'] === '') {
                $reason = "$ptr.col needs tabel and kolum!";
                return false;
            }
        }
        $operator = $node['operator'] ?? '';
        if (!in_array($operator, array_merge(...array_values(config('report_builder.operators'))), true)) {
            $reason = "$ptr.operator is unknown!";
            return false;
        }
        if ($measureIds !== null && in_array($operator, self::REPORT_HAS, true)) {
            $reason = "$ptr: has_any / has_none is not allowed in measure_filter!";
            return false;
        }
        if (in_array($operator, self::REPORT_HAS, true)) {
            if ($insideHas) {
                $reason = "$ptr: has_any / has_none cannot be nested inside another one!";
                return false;
            }
            if (!is_array($node['value'] ?? null) || ($node['value']['type'] ?? '') !== 'group') {
                $reason = "$ptr.value must be a group!";
                return false;
            }
            if (!$this->report_check_node($node['value'], "$ptr.value", $depth, true, $count, $params, $reason)) return false;
        }

        if (!empty($node['ask'])) {
            if ($node['ask'] !== true || in_array($operator, ['empty', 'not_empty', ...self::REPORT_HAS], true)) {
                $reason = "$ptr: ask is not allowed here!";
                return false;
            }
            $param = $node['param'] ?? '';
            if (!is_string($param) || !preg_match('/^[A-Za-z0-9_]+$/', $param) || !is_string($node['label'] ?? null) || $node['label'] === '') {
                $reason = "$ptr: ask needs param (letters, digits, _) and label!";
                return false;
            }
            if (isset($params[$param])) {
                $reason = "param $param already exists!";
                return false;
            }
            $params[$param] = $ptr;
        }
        return true;
    }

    ## Calls $fn(pointer, col) for every col of a config (pick first, then filter incl. has_any groups, then each aggregate col and its
    ## where, then sort, then each calculated when and then / else col) and stores what it returns. Pointers such as
    ## filter.items[2].value.items[0] name an item in messages and in `broken`.
    private function report_config_walk(array $config, callable $fn)
    {
        if (is_array($config['group_key'] ?? null)) $config['group_key'] = $fn('group_key', $config['group_key']);
        foreach (is_array($config['pick'] ?? null) ? $config['pick'] : [] as $i => $pick) {
            if (is_array($pick) && is_array($pick['col'] ?? null)) $config['pick'][$i]['col'] = $fn("pick[$i]", $pick['col']);
        }
        if (is_array($config['filter'] ?? null)) $config['filter'] = $this->report_node_walk($config['filter'], 'filter', $fn);
        foreach (is_array($config['aggregates'] ?? null) ? $config['aggregates'] : [] as $i => $aggregate) {
            if (!is_array($aggregate)) continue;
            if (is_array($aggregate['col'] ?? null)) $config['aggregates'][$i]['col'] = $fn("aggregates[$i]", $aggregate['col']);
            if (is_array($aggregate['where'] ?? null)) {
                $config['aggregates'][$i]['where'] = $this->report_node_walk($aggregate['where'], "aggregates[$i].where", $fn);
            }
        }
        foreach (is_array($config['dimensions'] ?? null) ? $config['dimensions'] : [] as $i => $dimension) {
            if (is_array($dimension) && is_array($dimension['col'] ?? null)) $config['dimensions'][$i]['col'] = $fn("dimensions[$i]", $dimension['col']);
        }
        foreach (is_array($config['measures'] ?? null) ? $config['measures'] : [] as $i => $measure) {
            if (!is_array($measure)) continue;
            if (is_array($measure['col'] ?? null)) $config['measures'][$i]['col'] = $fn("measures[$i]", $measure['col']);
            if (is_array($measure['where'] ?? null)) {
                $config['measures'][$i]['where'] = $this->report_node_walk($measure['where'], "measures[$i].where", $fn);
            }
        }
        foreach (is_array($config['sort'] ?? null) ? $config['sort'] : [] as $i => $entry) {
            if (is_array($entry) && is_array($entry['col'] ?? null)) $config['sort'][$i]['col'] = $fn("sort[$i]", $entry['col']);
        }
        foreach (is_array($config['calculated'] ?? null) ? $config['calculated'] : [] as $i => $calc) {
            if (!is_array($calc)) continue;
            foreach (is_array($calc['cases'] ?? null) ? $calc['cases'] : [] as $j => $case) {
                if (!is_array($case)) continue;
                if (is_array($case['when'] ?? null)) {
                    $config['calculated'][$i]['cases'][$j]['when'] = $this->report_node_walk($case['when'], "calculated[$i].cases[$j].when", $fn);
                }
                if (is_array($case['then']['col'] ?? null)) {
                    $config['calculated'][$i]['cases'][$j]['then']['col'] = $fn("calculated[$i].cases[$j].then", $case['then']['col']);
                }
            }
            if (is_array($calc['else']['col'] ?? null)) $config['calculated'][$i]['else']['col'] = $fn("calculated[$i].else", $calc['else']['col']);
        }
        return $config;
    }

    ## Condition trees of a checked config by pointer: the filter, every aggregates[i].where and measures[i].where, then every
    ## calculated[i].cases[j].when. measure_filter is not one (its leaves name measures, not cols).
    private function report_condition_trees(array $config)
    {
        $trees = isset($config['filter']) ? ['filter' => $config['filter']] : [];
        foreach ($config['aggregates'] ?? [] as $i => $aggregate) {
            if (isset($aggregate['where'])) $trees["aggregates[$i].where"] = $aggregate['where'];
        }
        foreach ($config['measures'] ?? [] as $i => $measure) {
            if (isset($measure['where'])) $trees["measures[$i].where"] = $measure['where'];
        }
        foreach ($config['calculated'] ?? [] as $i => $calc) {
            foreach ($calc['cases'] as $j => $case) $trees["calculated[$i].cases[$j].when"] = $case['when'];
        }
        return $trees;
    }

    private function report_node_walk(array $node, string $ptr, callable $fn)
    {
        if (($node['type'] ?? '') === 'group') {
            foreach (is_array($node['items'] ?? null) ? $node['items'] : [] as $i => $item) {
                if (is_array($item)) $node['items'][$i] = $this->report_node_walk($item, "$ptr.items[$i]", $fn);
            }
            return $node;
        }
        if (is_array($node['col'] ?? null)) $node['col'] = $fn($ptr, $node['col']);
        if (in_array($node['operator'] ?? '', self::REPORT_HAS, true) && is_array($node['value'] ?? null)) {
            $node['value'] = $this->report_node_walk($node['value'], "$ptr.value", $fn);
        }
        return $node;
    }

    ## Leaf conditions of a checked node by pointer; has_any / has_none groups are not entered (their leaf stands for them).
    private function report_leaves(array $node, string $ptr)
    {
        if ($node['type'] !== 'group') return [$ptr => $node];
        $leaves = [];
        foreach ($node['items'] as $i => $item) $leaves += $this->report_leaves($item, "$ptr.items[$i]");
        return $leaves;
    }

    ## Every leaf, including the ones inside has_any / has_none groups.
    private function report_all_leaves(array $node, string $ptr)
    {
        $leaves = [];
        foreach ($this->report_leaves($node, $ptr) as $leafPtr => $leaf) {
            $leaves[$leafPtr] = $leaf;
            if (in_array($leaf['operator'], self::REPORT_HAS, true)) $leaves += $this->report_leaves($leaf['value'], "$leafPtr.value");
        }
        return $leaves;
    }

    ## Same format as the alias keys of report_join_path, so a pick or a filter col can be matched to a joined table instance.
    private function report_edge_key(array $edges)
    {
        return implode('', array_map(fn ($edge) => "|{$edge['to']}.{$edge['from_col']}={$edge['to_col']}", $edges));
    }

    ## True when the table instance $leafKey is on the path $key (the same instance or one before it).
    private function report_on_path(string $key, string $leafKey)
    {
        return str_starts_with($key . '|', $leafKey . '|');
    }

    ## pick entries -> [edge key of the picked table instance => order]. null + $reason when a pick is not reached through exactly one
    ## many-side hop ending on the picked table, or has no column to order by.
    private function report_config_picks(array $meta, array $config, array $cols, &$reason)
    {
        $picks = [];
        foreach ($config['pick'] ?? [] as $i => $pick) {
            $col = $cols["pick[$i]"];
            $many = array_keys(array_filter($col['edges'], fn ($edge) => $edge['many']));
            if (count($many) !== 1 || $many[0] !== count($col['edges']) - 1) {
                $reason = "pick[$i]: {$col['tabel']} must be reached through exactly one many-side hop, as the last table!";
                return null;
            }
            $table = $meta['tables'][$col['tabel']];
            $order = $pick['order_by'] ?? null;
            if ($order !== null && !isset($table['columns'][$order])) {
                $reason = "pick[$i]: order_by column $order not found!";
                return null;
            }
            if ($order === null && !$table['pk']) {
                $reason = "pick[$i]: {$col['tabel']} has no primary key, order_by is required!";
                return null;
            }
            $key = $this->report_edge_key($col['edges']);
            if (isset($picks[$key])) {
                $reason = "pick[$i]: this table is already picked!";
                return null;
            }
            $picks[$key] = ['order_by' => $order, 'pk' => $table['pk'], 'dir' => $pick['mode'] === 'latest' ? 'DESC' : 'ASC'];
        }
        return $picks;
    }

    ## one: no many-side hop. picked: its only many-side hop enters a picked table instance (one row per base row).
    ## many: anything else; many_key is the edge key up to the first many-side hop (the many-side table instance).
    private function report_col_side(array $edges, array $picks)
    {
        $many = array_keys(array_filter($edges, fn ($edge) => $edge['many']));
        if (!$many) return ['side' => 'one', 'many_key' => null];
        $manyKey = $this->report_edge_key(array_slice($edges, 0, $many[0] + 1));
        return ['side' => count($many) === 1 && isset($picks[$manyKey]) ? 'picked' : 'many', 'many_key' => $manyKey];
    }

    private function report_type_group(array $meta, string $tabel, string $kolum)
    {
        $info = $meta['tables'][$tabel]['columns'][$kolum];
        if ($info['numeric']) return 'number';
        return in_array($info['type'], config('report_builder.date_types'), true) ? 'date' : 'text';
    }

    ## Value of a condition for its operator and column type group (saved values and run-time params alike).
    private function report_check_value(string $group, string $operator, $value, &$reason)
    {
        if (in_array($operator, ['empty', 'not_empty'], true)) return true;
        if (is_array($value) && array_key_exists('relative', $value)) {
            $nOk = filter_var($value['n'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false;
            if ($group !== 'date' || !in_array($operator, ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'between'], true)
                || !in_array($value['relative'], self::REPORT_RELATIVE, true) || ($value['relative'] === 'last_n_days' && !$nOk)) {
                $reason = 'relative date is not valid here!';
                return false;
            }
            return true;
        }
        $ok = match ($operator) {
            'between' => is_array($value) && array_is_list($value) && count($value) === 2
                && $this->report_scalar_ok($group, $value[0]) && $this->report_scalar_ok($group, $value[1]),
            'in', 'not_in' => is_array($value) && array_is_list($value) && $value && count($value) <= config('report_builder.max_in_values')
                && !array_filter($value, fn ($v) => !$this->report_scalar_ok($group, $v)),
            'contains', 'starts_with' => is_string($value) && $value !== '',
            default => $this->report_scalar_ok($group, $value),
        };
        if (!$ok) $reason = "value is not valid for $operator on a $group column!";
        return $ok;
    }

    private function report_scalar_ok(string $group, $value)
    {
        return match ($group) {
            'number' => (is_int($value) || is_float($value) || is_string($value)) && is_numeric($value),
            'date' => is_string($value) && ($this->report_date_ok($value, 'Y-m-d') || $this->report_date_ok($value, 'Y-m-d H:i:s')),
            default => is_string($value) || is_int($value) || is_float($value),
        };
    }

    private function report_date_ok(string $value, string $format)
    {
        $date = \DateTime::createFromFormat('!' . $format, $value);
        return $date && $date->format($format) === $value;
    }

    ## Where each top-level filter item runs. base: one-side / picked columns and has_any / has_none, in the WHERE of the base page.
    ## branch: many-side columns of one many-side table, in the WHERE of every displayed branch whose path starts with theirs.
    ## A root `or` is one item. An item mixing the two, or touching two many-side tables, cannot be placed and is rejected.
    private function report_split_filter(array $meta, array $rows, array $filter, array $cols, array $picks, &$reason, bool $summary = false)
    {
        // Summary mode does not run rows[1..]; its displayed branches are the many-side measures.
        $branchKeys = [];
        foreach ($summary ? [] : $rows as $row) {
            if ($row['valid'] && $row['reachable'] && $this->report_column_mode($meta, $row, $picks) !== 'value') {
                $branchKeys[] = $this->report_edge_key($row['edges']);
            }
        }
        // Aggregate columns are displayed branches too (a filter on their table narrows them).
        foreach ($cols as $ptr => $col) {
            if (preg_match('/^aggregates\[\d+\]$/', $ptr)) $branchKeys[] = $this->report_edge_key($col['edges']);
            if ($summary && preg_match('/^measures\[\d+\]$/', $ptr) && $col['side'] === 'many') $branchKeys[] = $this->report_edge_key($col['edges']);
        }

        $items = $filter['op'] === 'and' ? $filter['items'] : [$filter];
        $split = ['base' => [], 'branch' => []];
        foreach ($items as $i => $item) {
            $ptr = $filter['op'] === 'and' ? "filter.items[$i]" : 'filter';
            $manyKeys = [];
            $leafKeys = [];
            $base = false;
            foreach ($this->report_leaves($item, $ptr) as $leafPtr => $leaf) {
                $col = $cols[$leafPtr];
                if ($col['side'] === 'many' && !in_array($leaf['operator'], self::REPORT_HAS, true)) {
                    $manyKeys[$col['many_key']] = true;
                    $leafKeys[] = $this->report_edge_key($col['edges']);
                } else {
                    $base = true;
                }
            }
            if (!$leafKeys) {
                $split['base'][$ptr] = $item;
                continue;
            }
            if ($base || count($manyKeys) > 1) {
                $reason = "$ptr mixes one-per-row columns and many-side columns (or two many-side tables), use has_any / has_none!";
                return null;
            }
            $applies = array_filter($branchKeys, fn ($key) => !array_filter($leafKeys, fn ($leafKey) => !$this->report_on_path($key, $leafKey)));
            if (!$applies) {
                $reason = "$ptr has no effect: no displayed column comes from that table, use has_any!";
                return null;
            }
            $split['branch'][$ptr] = ['node' => $item, 'leaf_keys' => $leafKeys];
        }
        return $split;
    }

    ## Final operator and value of every condition for one run: params override `ask` values, relative dates become dates
    ## (payroll periods from trn_cutoff_period). null + $reason on a bad param or a missing cutoff.
    private function report_config_values(array $prepared, $params, &$reason)
    {
        if (!is_array($params)) {
            $reason = 'params must be an object!';
            return null;
        }
        foreach (array_keys($params) as $param) {
            if (!isset($prepared['params'][$param])) {
                $reason = "param $param is unknown!";
                return null;
            }
        }

        // Leaves of the filter and of every aggregates[i].where, keyed by pointer (the compiler looks values up by pointer).
        $leaves = [];
        foreach ($this->report_condition_trees($prepared['config']) as $treePtr => $tree) $leaves += $this->report_all_leaves($tree, $treePtr);
        // measure_filter leaves are typed by their measure (group + column type, so a date measure gets the same day handling).
        $cols = $prepared['cols'];
        if (isset($prepared['config']['measure_filter'])) {
            $leaves += $this->report_leaves($prepared['config']['measure_filter'], 'measure_filter');
            $cols += $prepared['measure_leaf_cols'];
        }
        $values = [];
        foreach ($leaves as $ptr => $leaf) {
            $col = $cols[$ptr];
            $operator = $leaf['operator'];
            $value = $leaf['value'] ?? null;
            if (!empty($leaf['ask']) && array_key_exists($leaf['param'], $params)) {
                $value = $params[$leaf['param']];
                if (!$this->report_check_value($col['group'], $operator, $value, $reason)) {
                    $reason = "param {$leaf['param']}: $reason";
                    return null;
                }
            }
            if (is_array($value) && array_key_exists('relative', $value)) {
                $range = $this->report_relative_range($value, $reason);
                if ($range === null) return null;
                // Date columns compare by day; datetime / timestamp columns need the whole last day.
                [$from, $to] = $col['type'] === 'date'
                    ? [$range[0]->format('Y-m-d'), $range[1]->format('Y-m-d')]
                    : [$range[0]->format('Y-m-d 00:00:00'), $range[1]->format('Y-m-d 23:59:59')];
                [$operator, $value] = match ($operator) {
                    'eq', 'between' => ['between', [$from, $to]],
                    'ne' => ['not_between', [$from, $to]],
                    'gt', 'lte' => [$operator, $to],
                    'gte', 'lt' => [$operator, $from],
                };
            } elseif ($col['group'] === 'date' && $col['type'] !== 'date') {
                // A plain day on a datetime / timestamp column means the whole day, not its midnight.
                $endOfDay = fn ($v) => $this->report_date_ok($v, 'Y-m-d') ? "$v 23:59:59" : $v;
                $startOfDay = fn ($v) => $this->report_date_ok($v, 'Y-m-d') ? "$v 00:00:00" : $v;
                [$operator, $value] = match (true) {
                    $operator === 'between' => ['between', [$value[0], $endOfDay($value[1])]],
                    in_array($operator, ['gt', 'lte'], true) => [$operator, $endOfDay($value)],
                    in_array($operator, ['eq', 'ne'], true) && $this->report_date_ok($value, 'Y-m-d')
                        => [$operator === 'eq' ? 'between' : 'not_between', [$startOfDay($value), $endOfDay($value)]],
                    default => [$operator, $value],
                };
            }
            $values[$ptr] = ['operator' => $operator, 'value' => $value];
        }
        return $values;
    }

    ## [from, to] (Carbon, both days included) of a relative date. null + $reason when a payroll cutoff is missing.
    private function report_relative_range(array $relative, &$reason)
    {
        $today = Carbon::today();
        return match ($relative['relative']) {
            'today' => [$today->copy(), $today->copy()],
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            'this_month' => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth()],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$today->copy()->startOfYear(), $today->copy()->endOfYear()],
            'last_n_days' => [$today->copy()->subDays((int) $relative['n'] - 1), $today->copy()],
            'this_period' => $this->report_period(0, $reason),
            'last_period' => $this->report_period(-1, $reason),
        };
    }

    ## Payroll period whose cutoff falls in this month (+ $offset months): the day after the previous month's cutoff up to this
    ## month's cutoff, both from trn_cutoff_period (same source as report_gaji_final). null + $reason when a month has no row.
    private function report_period(int $offset, &$reason)
    {
        $month = Carbon::today()->startOfMonth()->addMonthsNoOverflow($offset);
        $previous = $month->copy()->subMonthNoOverflow();
        $end = $this->report_cutoff($month);
        $start = $this->report_cutoff($previous);
        if ($end === null || $start === null) {
            $reason = 'Cutoff not set for ' . ($end === null ? $month : $previous)->format('Y-m') . '!';
            return null;
        }
        return [$start->addDay(), $end];
    }

    private function report_cutoff(Carbon $month)
    {
        $key = $month->format('Y-m');
        if (!array_key_exists($key, $this->reportCutoffs)) {
            $cutoff = TrnCutoffDateModel::whereMonth('date', $month->month)->whereYear('date', $month->year)->first();
            $this->reportCutoffs[$key] = $cutoff ? Carbon::parse($cutoff->date)->startOfDay() : null;
        }
        return $this->reportCutoffs[$key]?->copy();
    }

    ## AND of filter items, joining their cols' paths into $aliases / $joins. '' when there are none.
    private function report_compile_items(array $items, array $ctx, array &$aliases, array &$joins, string $joinType, array &$bind)
    {
        $aliasOf = function ($ptr) use ($ctx, &$aliases, &$joins, $joinType) {
            return $this->report_join_path($ctx['schemas'], $ctx['cols'][$ptr]['edges'], $aliases, $joins, $joinType, $ctx['picks']);
        };
        $parts = [];
        foreach ($items as $ptr => $node) $parts[] = $this->report_compile_node($node, $ptr, $aliasOf, $ctx, $bind);
        return implode(' AND ', $parts);
    }

    ## SQL of a condition node; its values are appended to $bind in placeholder order. $aliasOf(pointer) joins a col's path and
    ## returns the alias of its table. Identifiers come from the checked metadata and are quoted; values are always bound.
    private function report_compile_node(array $node, string $ptr, callable $aliasOf, array $ctx, array &$bind)
    {
        if ($node['type'] === 'group') {
            $parts = [];
            foreach ($node['items'] as $i => $item) $parts[] = $this->report_compile_node($item, "$ptr.items[$i]", $aliasOf, $ctx, $bind);
            return '(' . implode($node['op'] === 'and' ? ' AND ' : ' OR ', $parts) . ')';
        }
        if (in_array($node['operator'], self::REPORT_HAS, true)) return $this->report_compile_exists($node, $ptr, $ctx, $bind);

        $col = $ctx['cols'][$ptr];
        ['operator' => $operator, 'value' => $value] = $ctx['values'][$ptr];
        $c = $aliasOf($ptr) . '.' . $this->report_quote($col['kolum']);
        return $this->report_compile_compare($c, $col['group'] === 'text', $operator, $value, $bind);
    }

    ## One comparison of the SQL expression $c (a quoted column, or a measure expression in HAVING) with its final operator / value.
    private function report_compile_compare(string $c, bool $text, string $operator, $value, array &$bind)
    {
        $like = fn ($v) => str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $v);
        $marks = fn ($list) => implode(', ', array_fill(0, count($list), '?'));

        [$sql, $args] = match ($operator) {
            'eq' => ["$c = ?", [$value]],
            'ne' => ["($c <> ? OR $c IS NULL)", [$value]],
            'gt' => ["$c > ?", [$value]],
            'gte' => ["$c >= ?", [$value]],
            'lt' => ["$c < ?", [$value]],
            'lte' => ["$c <= ?", [$value]],
            'between' => ["$c BETWEEN ? AND ?", $value],
            'not_between' => ["($c NOT BETWEEN ? AND ? OR $c IS NULL)", $value],
            'contains' => ["$c LIKE ? ESCAPE '!'", ['%' . $like($value) . '%']],
            'starts_with' => ["$c LIKE ? ESCAPE '!'", [$like($value) . '%']],
            'in' => ["$c IN (" . $marks($value) . ')', $value],
            'not_in' => ["($c NOT IN (" . $marks($value) . ") OR $c IS NULL)", $value],
            'empty' => [$text ? "($c IS NULL OR $c = '')" : "$c IS NULL", []],
            'not_empty' => [$text ? "($c IS NOT NULL AND $c <> '')" : "$c IS NOT NULL", []],
        };
        array_push($bind, ...array_values($args));
        return $sql;
    }

    ## has_any / has_none: [NOT] EXISTS over the base table joined to the many-side table (aliases e0, e1, ...), matched to the
    ## outer base row (t0) by primary key, with the inner group as its condition.
    private function report_compile_exists(array $node, string $ptr, array $ctx, array &$bind)
    {
        $aliases = ['' => 'e0'];
        $joins = [];
        $this->report_join_path($ctx['schemas'], $ctx['cols'][$ptr]['edges'], $aliases, $joins, 'JOIN', $ctx['picks'], 'e');
        $aliasOf = function ($p) use ($ctx, &$aliases, &$joins) {
            return $this->report_join_path($ctx['schemas'], $ctx['cols'][$p]['edges'], $aliases, $joins, 'JOIN', $ctx['picks'], 'e');
        };
        $inner = $this->report_compile_node($node['value'], "$ptr.value", $aliasOf, $ctx, $bind);
        $match = implode(' AND ', array_map(fn ($col) => 'e0.' . $this->report_quote($col) . ' = t0.' . $this->report_quote($col), $ctx['pk']));
        return ($node['operator'] === 'has_none' ? 'NOT ' : '') . 'EXISTS (SELECT 1 FROM ' . $this->report_table($ctx['schemas'], $ctx['base'])
            . ' e0 ' . implode(' ', $joins) . " WHERE $match AND $inner)";
    }

    ## The picked table as a derived table numbering the rows of each parent, newest (or oldest) first; the join keeps row 1.
    private function report_pick_source(array $schemas, array $edge, array $pick)
    {
        $order = array_unique(array_map(fn ($col) => 'x.' . $this->report_quote($col) . ' ' . $pick['dir'],
            $pick['order_by'] !== null ? [$pick['order_by'], ...$pick['pk']] : $pick['pk']));
        return '(SELECT x.*, ROW_NUMBER() OVER (PARTITION BY x.' . $this->report_quote($edge['to_col']) . ' ORDER BY ' . implode(', ', $order)
            . ') AS `__rn` FROM ' . $this->report_table($schemas, $edge['to']) . ' x)';
    }

    #### REPORT BUILDER: preview SQL ####

    ## Step 1: the page of base rows with every one-to-one column (LEFT JOIN chain). Step 2: one query per many-side picked path,
    ## filtered to the keys of this page, merged in PHP (sums from SQL, text as distinct arrays). No query per row.
    ## With a config ($prepared from report_prepare_config, $values from report_config_values): base filter items go in the WHERE of
    ## step 1, many-side items in the WHERE of the step-2 branches on their path, picked tables are joined as one row per parent.
    ## Aggregate columns run in the step-2 query of their branch (CASE WHEN for a where); CASE columns (calculated) in the step-1
    ## SELECT; sort orders step 1; column_order the columns.
    private function report_run_rows(array $meta, array $resolved, int $page, int $limit, ?array $prepared = null, array $values = [])
    {
        if (!empty($prepared['config']['group_key'])) return $this->report_run_grouped($meta, $resolved, $page, $limit, $prepared, $values);

        $schemas = TrnTemplateReportModel::schemas();
        $base = $resolved[0]['tabel'];
        $pk = $meta['tables'][$base]['pk'] ?: array_keys($meta['tables'][$base]['columns']);
        $timeout = (int) config('report_builder.statement_timeout_seconds');
        $picks = $prepared['picks'] ?? [];
        $ctx = ['schemas' => $schemas, 'cols' => $prepared['cols'] ?? [], 'picks' => $picks, 'values' => $values, 'base' => $base, 'pk' => $pk];

        $columns = [];
        $warnings = [];
        $single = [];
        $branches = [];
        foreach ($resolved as $i => $row) {
            $key = 'c' . $i;
            if (!$row['valid'] || !$row['reachable']) {
                $warnings[] = "{$row['tabel']}.{$row['kolum']} skipped: " . (!$row['valid'] ? 'table or column not found' : 'no path from the base table');
                continue;
            }
            $mode = $this->report_column_mode($meta, $row, $picks);
            $columns[] = ['key' => $key, 'tabel' => $row['tabel'], 'kolum' => $row['kolum'], 'path' => $row['path'], 'aggregate' => $mode,
                'label' => "{$row['tabel']}.{$row['kolum']}", 'type' => $this->report_type_group($meta, $row['tabel'], $row['kolum']), 'role' => 'column'];
            if ($mode === 'value') {
                $single[$key] = $row;
            } else {
                $branches[$row['tabel_referensi'] . '|' . $row['foreign_key']][$key] = $row + ['fn' => $mode, 'where' => null];
            }
        }
        // Aggregate columns join the branch of their path, next to picked many-side rows (a branch may hold only aggregates).
        foreach ($prepared['config']['aggregates'] ?? [] as $i => $aggregate) {
            $col = $ctx['cols']["aggregates[$i]"];
            $key = 'agg_' . $aggregate['id'];
            $columns[] = ['key' => $key, 'id' => $aggregate['id'], 'label' => $aggregate['label'], 'tabel' => $col['tabel'], 'kolum' => $col['kolum'],
                'path' => $col['path'], 'aggregate' => $aggregate['agg'], 'type' => $col['group'], 'role' => 'aggregate'];
            $branches[$col['tabel_referensi'] . '|' . $col['foreign_key']][$key] = $col + ['fn' => $aggregate['agg'],
                'where' => $aggregate['where'] ?? null, 'where_ptr' => "aggregates[$i].where"];
        }
        // CASE columns are one value per base row, computed in the step-1 SELECT (read like a value column).
        foreach ($prepared['config']['calculated'] ?? [] as $i => $calc) {
            $columns[] = ['key' => 'calc_' . $calc['id'], 'id' => $calc['id'], 'label' => $calc['label'], 'aggregate' => 'value',
                'type' => $prepared['calc_types'][$i], 'role' => 'calculated'];
        }

        // Step 1: base page
        $aliases = ['' => 't0'];
        $joins = [];
        $select = [];
        foreach ($pk as $j => $col) $select[] = 't0.' . $this->report_quote($col) . ' AS ' . $this->report_quote("__pk$j");
        foreach ($single as $key => $row) {
            $alias = $this->report_join_path($schemas, $row['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
            $select[] = $alias . '.' . $this->report_quote($row['kolum']) . ' AS ' . $this->report_quote($key);
        }
        // CASE WHEN ... END per calculated column. The SELECT list comes first in the SQL, so its binds go first:
        // [select..., base filter..., limit, offset].
        $selectBind = [];
        $aliasOf = function ($ptr) use ($schemas, $ctx, &$aliases, &$joins, $picks) {
            return $this->report_join_path($schemas, $ctx['cols'][$ptr]['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
        };
        $output = function (array $out, string $ptr) use ($aliasOf, $ctx, &$selectBind) {
            if (isset($out['col'])) return $aliasOf($ptr) . '.' . $this->report_quote($ctx['cols'][$ptr]['kolum']);
            $selectBind[] = $out['value'];
            return '?';
        };
        foreach ($prepared['config']['calculated'] ?? [] as $i => $calc) {
            $sql = 'CASE';
            foreach ($calc['cases'] as $j => $case) {
                $when = $this->report_compile_node($case['when'], "calculated[$i].cases[$j].when", $aliasOf, $ctx, $selectBind);
                $sql .= " WHEN $when THEN " . $output($case['then'], "calculated[$i].cases[$j].then");
            }
            if (isset($calc['else'])) $sql .= ' ELSE ' . $output($calc['else'], "calculated[$i].else");
            $select[] = "$sql END AS " . $this->report_quote('calc_' . $calc['id']);
        }
        $baseBind = [];
        $baseWhere = $this->report_compile_items($prepared['split']['base'] ?? [], $ctx, $aliases, $joins, 'LEFT JOIN', $baseBind);
        // Sort cols are one per base row (checked), joined like single columns; a calc sort uses the select alias (no second bind).
        // The pk tiebreak keeps paging stable.
        $orderBy = [];
        foreach ($prepared['config']['sort'] ?? [] as $i => $entry) {
            $dir = $entry['dir'] === 'desc' ? ' DESC' : ' ASC';
            if (isset($entry['calc'])) {
                $orderBy[] = $this->report_quote('calc_' . $entry['calc']) . $dir;
                continue;
            }
            $alias = $this->report_join_path($schemas, $ctx['cols']["sort[$i]"]['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
            $orderBy[] = "$alias." . $this->report_quote($ctx['cols']["sort[$i]"]['kolum']) . $dir;
        }
        foreach ($pk as $col) $orderBy[] = 't0.' . $this->report_quote($col);
        $orderBy = implode(', ', $orderBy);
        $records = DB::select("SET STATEMENT max_statement_time=$timeout FOR SELECT " . implode(', ', $select)
            . ' FROM ' . $this->report_table($schemas, $base) . ' t0 ' . implode(' ', $joins)
            . ($baseWhere !== '' ? " WHERE $baseWhere" : '')
            . " ORDER BY $orderBy LIMIT ? OFFSET ?", [...$selectBind, ...$baseBind, $limit + 1, ($page - 1) * $limit]);

        $hasMore = count($records) > $limit;
        $records = array_slice($records, 0, $limit);

        $data = [];
        $pageKeys = [];
        foreach ($records as $record) {
            $record = (array) $record;
            $pkValues = array_map(fn ($j) => $record["__pk$j"], array_keys($pk));
            $rowKey = json_encode($pkValues);
            $pageKeys[$rowKey] = $pkValues;
            $out = [];
            foreach ($columns as $column) {
                // Base rows without branch rows keep these: a count reads 0, a list [], other aggregates null.
                $out[$column['key']] = match ($column['aggregate']) {
                    'value' => $record[$column['key']],
                    'distinct' => [],
                    'count', 'count_distinct' => 0,
                    default => null,
                };
            }
            $data[$rowKey] = $out;
        }

        // Step 2: many-side paths, one query (or two: sums + distinct values) each, for this page only
        if ($pageKeys) {
            $pkSelect = implode(', ', array_map(fn ($j, $col) => 't0.' . $this->report_quote($col) . ' AS ' . $this->report_quote("__pk$j"), array_keys($pk), $pk));
            $pkGroup = implode(', ', array_map(fn ($col) => 't0.' . $this->report_quote($col), $pk));
            $tuple = '(' . implode(', ', array_fill(0, count($pk), '?')) . ')';
            $where = (count($pk) === 1 ? 't0.' . $this->report_quote($pk[0]) : "($pkGroup)")
                . ' IN (' . implode(', ', array_fill(0, count($pageKeys), count($pk) === 1 ? '?' : $tuple)) . ')';
            $bind = array_merge(...array_values($pageKeys));

            foreach ($branches as $branch) {
                $aliases = ['' => 't0'];
                $joins = [];
                $edges = reset($branch)['edges'];
                $alias = $this->report_join_path($schemas, $edges, $aliases, $joins, 'JOIN', $picks);

                // Many-side filter items whose table instance is on this branch's path narrow its rows (base rows stay).
                $branchKey = $this->report_edge_key($edges);
                $items = array_map(fn ($item) => $item['node'], array_filter($prepared['split']['branch'] ?? [],
                    fn ($item) => !array_filter($item['leaf_keys'], fn ($leafKey) => !$this->report_on_path($branchKey, $leafKey))));
                $branchBind = [];
                $branchWhere = $this->report_compile_items($items, $ctx, $aliases, $joins, 'JOIN', $branchBind);

                // Select lists first (CASE WHEN of aggregates[i].where), so their joins exist before FROM is built and their binds
                // come before the page keys and branch filter binds: [select..., page keys..., branch filter...].
                $aliasOf = function ($ptr) use ($schemas, $ctx, &$aliases, &$joins, $picks) {
                    return $this->report_join_path($schemas, $ctx['cols'][$ptr]['edges'], $aliases, $joins, 'JOIN', $picks);
                };
                $grouped = array_filter($branch, fn ($entry) => $entry['fn'] !== 'distinct');
                $texts = array_filter($branch, fn ($entry) => $entry['fn'] === 'distinct');
                $groupBind = [];
                $groupCols = [];
                foreach ($grouped as $key => $entry) {
                    $x = $this->report_branch_value($entry, $alias, $aliasOf, $ctx, $groupBind);
                    $groupCols[] = ($entry['fn'] === 'count_distinct' ? "COUNT(DISTINCT $x)" : strtoupper($entry['fn']) . "($x)") . ' AS ' . $this->report_quote($key);
                }
                $textBind = [];
                $textCols = [];
                foreach ($texts as $key => $entry) {
                    $textCols[] = $this->report_branch_value($entry, $alias, $aliasOf, $ctx, $textBind) . ' AS ' . $this->report_quote($key);
                }

                $from = ' FROM ' . $this->report_table($schemas, $base) . ' t0 ' . implode(' ', $joins) . " WHERE $where"
                    . ($branchWhere !== '' ? " AND $branchWhere" : '');

                if ($grouped) {
                    $sql = "SET STATEMENT max_statement_time=$timeout FOR SELECT $pkSelect, " . implode(', ', $groupCols) . " $from GROUP BY $pkGroup";
                    foreach (DB::select($sql, [...$groupBind, ...$bind, ...$branchBind]) as $record) {
                        $record = (array) $record;
                        $rowKey = json_encode(array_map(fn ($j) => $record["__pk$j"], array_keys($pk)));
                        foreach (array_keys($grouped) as $key) $data[$rowKey][$key] = $record[$key];
                    }
                }
                if ($texts) {
                    $sql = "SET STATEMENT max_statement_time=$timeout FOR SELECT DISTINCT $pkSelect, " . implode(', ', $textCols) . " $from";
                    $seen = [];
                    foreach (DB::select($sql, [...$textBind, ...$bind, ...$branchBind]) as $record) {
                        $record = (array) $record;
                        $rowKey = json_encode(array_map(fn ($j) => $record["__pk$j"], array_keys($pk)));
                        foreach (array_keys($texts) as $key) {
                            $value = $record[$key];
                            if ($value === null || isset($seen[$rowKey][$key][(string) $value])) continue;
                            $seen[$rowKey][$key][(string) $value] = true;
                            $data[$rowKey][$key][] = $value;
                        }
                    }
                }
            }
        }

        // column_order keys first, in that order (a key of a skipped row is ignored), then the rest in natural order.
        $rest = array_column($columns, null, 'key');
        $ordered = [];
        foreach ($prepared['config']['column_order'] ?? [] as $key) {
            if (!isset($rest[$key])) continue;
            $ordered[] = $rest[$key];
            unset($rest[$key]);
        }
        $columns = [...$ordered, ...array_values($rest)];

        return [
            'columns' => $columns,
            'data' => array_values($data),
            'page' => $page,
            'limit' => $limit,
            'has_more' => $hasMore,
            'rows' => $this->report_public_rows($resolved),
            'warnings' => $warnings,
        ];
    }

    ## Detail report with config.group_key: one output row per distinct value of the key column (a NULL key is one group).
    ## Step 1 pages the distinct key values of the filtered base rows. Step 2 combines every other column over the base rows of
    ## those groups, one query (or two: sums + distinct values) per path: sum or distinct list, see report_group_column_mode.
    ## Page keys are matched by position (__o), not by the key value MariaDB echoes back: under a case-insensitive collation
    ## GROUP BY may return 'a' where step 1 returned 'A'.
    private function report_run_grouped(array $meta, array $resolved, int $page, int $limit, array $prepared, array $values)
    {
        $schemas = TrnTemplateReportModel::schemas();
        $base = $resolved[0]['tabel'];
        $pk = $meta['tables'][$base]['pk'] ?: array_keys($meta['tables'][$base]['columns']);
        $timeout = (int) config('report_builder.statement_timeout_seconds');
        $picks = $prepared['picks'];
        $ctx = ['schemas' => $schemas, 'cols' => $prepared['cols'], 'picks' => $picks, 'values' => $values, 'base' => $base, 'pk' => $pk];
        $keyCol = $prepared['cols']['group_key'];
        $keyPath = $this->report_edge_key($keyCol['edges']);

        $keyColumns = [];
        $columns = [];
        $warnings = [];
        $branches = [];
        foreach ($resolved as $i => $row) {
            $key = 'c' . $i;
            if (!$row['valid'] || !$row['reachable']) {
                $warnings[] = "{$row['tabel']}.{$row['kolum']} skipped: " . (!$row['valid'] ? 'table or column not found' : 'no path from the base table');
                continue;
            }
            $isKey = $row['tabel'] === $keyCol['tabel'] && $row['kolum'] === $keyCol['kolum'] && $this->report_edge_key($row['edges']) === $keyPath;
            $mode = $isKey ? 'value' : $this->report_group_column_mode($meta, $row);
            $column = ['key' => $key, 'tabel' => $row['tabel'], 'kolum' => $row['kolum'], 'path' => $row['path'], 'aggregate' => $mode,
                'label' => "{$row['tabel']}.{$row['kolum']}", 'type' => $this->report_type_group($meta, $row['tabel'], $row['kolum']),
                'role' => $isKey ? 'key' : 'column'];
            if ($isKey) {
                $keyColumns[] = $column;
            } else {
                $columns[] = $column;
                $branches[$this->report_edge_key($row['edges'])][$key] = $row + ['fn' => $mode, 'where' => null];
            }
        }
        $columns = [...$keyColumns, ...$columns];

        // Step 1: a page of distinct key values, ordered by the key (asc by default; sort holds only the key, checked on save).
        $aliases = ['' => 't0'];
        $joins = [];
        $keyAlias = $this->report_join_path($schemas, $keyCol['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
        $keyExpr = $keyAlias . '.' . $this->report_quote($keyCol['kolum']);
        $baseBind = [];
        $baseWhere = $this->report_compile_items($prepared['split']['base'] ?? [], $ctx, $aliases, $joins, 'LEFT JOIN', $baseBind);
        $dir = ($prepared['config']['sort'][0]['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $records = DB::select("SET STATEMENT max_statement_time=$timeout FOR SELECT $keyExpr AS `__k` FROM " . $this->report_table($schemas, $base)
            . ' t0 ' . implode(' ', $joins) . ($baseWhere !== '' ? " WHERE $baseWhere" : '')
            . " GROUP BY $keyExpr ORDER BY $keyExpr $dir LIMIT ? OFFSET ?", [...$baseBind, $limit + 1, ($page - 1) * $limit]);

        $hasMore = count($records) > $limit;
        $pageKeys = array_map(fn ($record) => ((array) $record)['__k'], array_slice($records, 0, $limit));

        $data = [];
        foreach ($pageKeys as $o => $pageKey) {
            $out = [];
            foreach ($columns as $column) {
                $out[$column['key']] = match ($column['aggregate']) {
                    'value' => $pageKey,
                    'distinct' => [],
                    default => null,
                };
            }
            $data[$o] = $out;
        }

        // Step 2: combine the other columns over the base rows of this page's groups.
        if ($pageKeys) {
            $nonNull = array_values(array_filter($pageKeys, fn ($pageKey) => $pageKey !== null));
            foreach ($branches as $branch) {
                $aliases = ['' => 't0'];
                $joins = [];
                $keyAlias = $this->report_join_path($schemas, $keyCol['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
                $keyExpr = $keyAlias . '.' . $this->report_quote($keyCol['kolum']);
                $edges = reset($branch)['edges'];
                $alias = $this->report_join_path($schemas, $edges, $aliases, $joins, 'LEFT JOIN', $picks);

                // The group is defined by the filtered base rows, so the base filter applies here too. Many-side filter items on this
                // path narrow only its values (base rows stay in their group).
                $groupBind = [];
                $filterBind = [];
                $baseWhere = $this->report_compile_items($prepared['split']['base'] ?? [], $ctx, $aliases, $joins, 'LEFT JOIN', $filterBind);
                $branchKey = $this->report_edge_key($edges);
                $items = array_map(fn ($item) => $item['node'], array_filter($prepared['split']['branch'] ?? [],
                    fn ($item) => !array_filter($item['leaf_keys'], fn ($leafKey) => !$this->report_on_path($branchKey, $leafKey))));
                $branchWhere = $this->report_compile_items($items, $ctx, $aliases, $joins, 'LEFT JOIN', $filterBind);

                // __o = position of the row's key in the page (NULL key included), compared like the key column itself.
                $ord = 'CASE';
                $ordBind = [];
                foreach ($pageKeys as $o => $pageKey) {
                    if ($pageKey === null) {
                        $ord .= " WHEN $keyExpr IS NULL THEN $o";
                    } else {
                        $ord .= " WHEN $keyExpr = ? THEN $o";
                        $ordBind[] = $pageKey;
                    }
                }
                $ord .= ' END';
                $keyConds = [];
                if ($nonNull) $keyConds[] = "$keyExpr IN (" . implode(', ', array_fill(0, count($nonNull), '?')) . ')';
                if (count($nonNull) < count($pageKeys)) $keyConds[] = "$keyExpr IS NULL";
                $where = '(' . implode(' OR ', $keyConds) . ')' . ($baseWhere !== '' ? " AND ($baseWhere)" : '') . ($branchWhere !== '' ? " AND $branchWhere" : '');
                $whereBind = [...$nonNull, ...$filterBind];

                $aliasOf = function ($ptr) use ($schemas, $ctx, &$aliases, &$joins, $picks) {
                    return $this->report_join_path($schemas, $ctx['cols'][$ptr]['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
                };
                $grouped = array_filter($branch, fn ($entry) => $entry['fn'] !== 'distinct');
                $texts = array_filter($branch, fn ($entry) => $entry['fn'] === 'distinct');
                $groupCols = [];
                foreach ($grouped as $key => $entry) {
                    $x = $this->report_branch_value($entry, $alias, $aliasOf, $ctx, $groupBind);
                    $groupCols[] = strtoupper($entry['fn']) . "($x) AS " . $this->report_quote($key);
                }
                $textCols = [];
                foreach ($texts as $key => $entry) {
                    $textCols[] = $this->report_branch_value($entry, $alias, $aliasOf, $ctx, $groupBind) . ' AS ' . $this->report_quote($key);
                }
                $from = ' FROM ' . $this->report_table($schemas, $base) . ' t0 ' . implode(' ', $joins) . " WHERE $where";

                if ($grouped) {
                    $sql = "SET STATEMENT max_statement_time=$timeout FOR SELECT $ord AS `__o`, " . implode(', ', $groupCols) . " $from GROUP BY `__o`";
                    foreach (DB::select($sql, [...$ordBind, ...$groupBind, ...$whereBind]) as $record) {
                        $record = (array) $record;
                        if ($record['__o'] === null) continue;
                        foreach (array_keys($grouped) as $key) $data[$record['__o']][$key] = $record[$key];
                    }
                }
                if ($texts) {
                    $sql = "SET STATEMENT max_statement_time=$timeout FOR SELECT DISTINCT $ord AS `__o`, " . implode(', ', $textCols) . " $from";
                    $seen = [];
                    foreach (DB::select($sql, [...$ordBind, ...$groupBind, ...$whereBind]) as $record) {
                        $record = (array) $record;
                        if ($record['__o'] === null) continue;
                        foreach (array_keys($texts) as $key) {
                            $value = $record[$key];
                            if ($value === null || isset($seen[$record['__o']][$key][(string) $value])) continue;
                            $seen[$record['__o']][$key][(string) $value] = true;
                            $data[$record['__o']][$key][] = $value;
                        }
                    }
                }
            }
        }

        // column_order keys first, in that order, then the rest in natural order (the key column first).
        $rest = array_column($columns, null, 'key');
        $ordered = [];
        foreach ($prepared['config']['column_order'] ?? [] as $key) {
            if (!isset($rest[$key])) continue;
            $ordered[] = $rest[$key];
            unset($rest[$key]);
        }

        return [
            'columns' => [...$ordered, ...array_values($rest)],
            'data' => array_values($data),
            'page' => $page,
            'limit' => $limit,
            'has_more' => $hasMore,
            'rows' => $this->report_public_rows($resolved),
            'warnings' => $warnings,
        ];
    }

    ## Mode of a non-key column under group_key. Every base row of a group counts as a "many" row, so a column reached by an up-edge
    ## from the base (a parent / lookup table) repeats once per base row: always distinct, never summed. The rest (the base
    ## table itself, down-edge paths) follows the normal rule: sum when summable, else distinct.
    private function report_group_column_mode(array $meta, array $row)
    {
        if (array_filter($row['edges'], fn ($edge) => $edge['dir'] === 'up')) return 'distinct';
        return $this->report_is_summable($meta, $row['tabel'], $row['kolum']) ? 'sum' : 'distinct';
    }

    ## Summary mode: one statement. The inner query (s) is one row per base row: dimension cols and CASE columns, direct measure
    ## values (v_<id>), outer-where flags (w_<id>), and per many-side branch a derived table b<k> grouped by the base pk holding the
    ## inner value of each of its measures (m_<id>). The outer query groups s by the dimensions and aggregates over base rows, so a
    ## base row counts once. Bind order = SQL text order: [inner select..., branch tables..., base WHERE..., HAVING..., limit, offset].
    ## null + $reason when MariaDB stops the statement at the summary timeout.
    private function report_run_summary(array $meta, array $resolved, int $page, int $limit, array $prepared, array $values, &$reason)
    {
        $schemas = TrnTemplateReportModel::schemas();
        $base = $resolved[0]['tabel'];
        $pk = $meta['tables'][$base]['pk'] ?: array_keys($meta['tables'][$base]['columns']);
        $timeout = (int) config('report_builder.summary_statement_timeout_seconds');
        $picks = $prepared['picks'];
        $ctx = ['schemas' => $schemas, 'cols' => $prepared['cols'], 'picks' => $picks, 'values' => $values, 'base' => $base, 'pk' => $pk];
        $config = $prepared['config'];
        $summary = $prepared['summary'];
        $q = fn ($identifier) => $this->report_quote($identifier);

        // Inner query: SELECT list first (its CASE / flag binds come first), joins of one-per-row paths LEFT JOINed.
        $aliases = ['' => 't0'];
        $joins = [];
        $select = [];
        foreach ($pk as $j => $col) $select[] = 't0.' . $q($col) . ' AS ' . $q("__pk$j");
        $selectBind = [];
        $aliasOf = function ($ptr) use ($schemas, $ctx, &$aliases, &$joins, $picks) {
            return $this->report_join_path($schemas, $ctx['cols'][$ptr]['edges'], $aliases, $joins, 'LEFT JOIN', $picks);
        };
        $output = function (array $out, string $ptr) use ($aliasOf, $ctx, &$selectBind) {
            if (isset($out['col'])) return $aliasOf($ptr) . '.' . $this->report_quote($ctx['cols'][$ptr]['kolum']);
            $selectBind[] = $out['value'];
            return '?';
        };
        foreach ($summary['dimensions'] as $dimension) {
            if (isset($dimension['ptr'])) {
                $select[] = $aliasOf($dimension['ptr']) . '.' . $q($ctx['cols'][$dimension['ptr']]['kolum']) . ' AS ' . $q($dimension['key']);
                continue;
            }
            // A CASE dimension, compiled as in report_run_rows.
            $i = $dimension['calc'];
            $calc = $config['calculated'][$i];
            $sql = 'CASE';
            foreach ($calc['cases'] as $j => $case) {
                $when = $this->report_compile_node($case['when'], "calculated[$i].cases[$j].when", $aliasOf, $ctx, $selectBind);
                $sql .= " WHEN $when THEN " . $output($case['then'], "calculated[$i].cases[$j].then");
            }
            if (isset($calc['else'])) $sql .= ' ELSE ' . $output($calc['else'], "calculated[$i].else");
            $select[] = "$sql END AS " . $q($dimension['key']);
        }
        $branches = [];
        foreach ($summary['measures'] as $measure) {
            $col = $ctx['cols'][$measure['ptr']];
            if ($measure['inner']) {
                $branches[$col['tabel_referensi'] . '|' . $col['foreign_key']][] = $measure;
                $select[] = 'b' . (array_search($col['tabel_referensi'] . '|' . $col['foreign_key'], array_keys($branches))) . '.' . $q('m_' . $measure['id'])
                    . ' AS ' . $q('m_' . $measure['id']);
            } else {
                $select[] = $aliasOf($measure['ptr']) . '.' . $q($col['kolum']) . ' AS ' . $q('v_' . $measure['id']);
            }
            if ($measure['outer_items']) {
                $parts = [];
                foreach ($measure['outer_items'] as $ptr => $node) $parts[] = $this->report_compile_node($node, $ptr, $aliasOf, $ctx, $selectBind);
                $select[] = 'CASE WHEN ' . implode(' AND ', $parts) . ' THEN 1 END AS ' . $q('w_' . $measure['id']);
            }
        }

        // Branch derived tables: step-2 branch queries without page keys, one row per base row that has branch rows.
        $pkSelect = implode(', ', array_map(fn ($j, $col) => 't0.' . $q($col) . ' AS ' . $q("__pk$j"), array_keys($pk), $pk));
        $pkGroup = implode(', ', array_map(fn ($col) => 't0.' . $q($col), $pk));
        $branchJoins = [];
        $branchBind = [];
        foreach (array_values($branches) as $k => $branch) {
            $bAliases = ['' => 't0'];
            $bJoins = [];
            $edges = $ctx['cols'][$branch[0]['ptr']]['edges'];
            $alias = $this->report_join_path($schemas, $edges, $bAliases, $bJoins, 'JOIN', $picks);
            $bAliasOf = function ($ptr) use ($schemas, $ctx, &$bAliases, &$bJoins, $picks) {
                return $this->report_join_path($schemas, $ctx['cols'][$ptr]['edges'], $bAliases, $bJoins, 'JOIN', $picks);
            };
            $bSelectBind = [];
            $bCols = [];
            foreach ($branch as $measure) {
                $x = "$alias." . $q($ctx['cols'][$measure['ptr']]['kolum']);
                if ($measure['inner_items']) {
                    $parts = [];
                    foreach ($measure['inner_items'] as $ptr => $node) $parts[] = $this->report_compile_node($node, $ptr, $bAliasOf, $ctx, $bSelectBind);
                    $x = 'CASE WHEN ' . implode(' AND ', $parts) . " THEN $x END";
                }
                // Inner value per base row (D1): sum / avg -> the row's total, count -> its count, min / max as they are.
                $fn = match ($measure['agg']) { 'sum', 'avg' => 'SUM', 'count' => 'COUNT', 'min' => 'MIN', 'max' => 'MAX' };
                $bCols[] = "$fn($x) AS " . $q('m_' . $measure['id']);
            }
            // Many-side filter items whose table instance is on this branch's path narrow its rows (as in report_run_rows).
            $branchKey = $this->report_edge_key($edges);
            $items = array_map(fn ($item) => $item['node'], array_filter($prepared['split']['branch'],
                fn ($item) => !array_filter($item['leaf_keys'], fn ($leafKey) => !$this->report_on_path($branchKey, $leafKey))));
            $bWhereBind = [];
            $bWhere = $this->report_compile_items($items, $ctx, $bAliases, $bJoins, 'JOIN', $bWhereBind);
            $on = implode(' AND ', array_map(fn ($j, $col) => "b$k." . $q("__pk$j") . ' = t0.' . $q($col), array_keys($pk), $pk));
            $branchJoins[] = "LEFT JOIN (SELECT $pkSelect, " . implode(', ', $bCols) . ' FROM ' . $this->report_table($schemas, $base) . ' t0 '
                . implode(' ', $bJoins) . ($bWhere !== '' ? " WHERE $bWhere" : '') . " GROUP BY $pkGroup) b$k ON $on";
            array_push($branchBind, ...$bSelectBind, ...$bWhereBind);
        }

        $baseBind = [];
        $baseWhere = $this->report_compile_items($prepared['split']['base'], $ctx, $aliases, $joins, 'LEFT JOIN', $baseBind);
        $inner = 'SELECT ' . implode(', ', $select) . ' FROM ' . $this->report_table($schemas, $base) . ' t0 ' . implode(' ', $joins)
            . ($branchJoins ? ' ' . implode(' ', $branchJoins) : '') . ($baseWhere !== '' ? " WHERE $baseWhere" : '');

        // Outer query: dimensions, measures over base rows (D1), HAVING, ORDER BY, LIMIT.
        $outer = [];
        $groupBy = [];
        foreach ($summary['dimensions'] as $dimension) {
            $outer[] = 's.' . $q($dimension['key']) . ' AS ' . $q($dimension['key']);
            $groupBy[] = 's.' . $q($dimension['key']);
        }
        $measureSql = [];
        foreach ($summary['measures'] as $measure) {
            $v = 's.' . $q(($measure['inner'] ? 'm_' : 'v_') . $measure['id']);
            if ($measure['outer_items']) $v = 'CASE WHEN s.' . $q('w_' . $measure['id']) . " = 1 THEN $v END";
            $measureSql[$measure['id']] = $measure['inner']
                ? match ($measure['agg']) { 'sum' => "SUM($v)", 'count' => "COALESCE(SUM($v), 0)", 'avg' => "AVG($v)", 'min' => "MIN($v)", 'max' => "MAX($v)" }
                : match ($measure['agg']) { 'count_distinct' => "COUNT(DISTINCT $v)", default => strtoupper($measure['agg']) . "($v)" };
            $outer[] = $measureSql[$measure['id']] . ' AS ' . $q('m_' . $measure['id']);
        }
        $havingBind = [];
        $having = isset($config['measure_filter'])
            ? $this->report_compile_measure_node($config['measure_filter'], 'measure_filter', $measureSql, $prepared['measure_leaf_cols'], $values, $havingBind)
            : '';
        // Sort entries, then every dimension not sorted yet (together unique per group, so paging is stable). A dimension is never
        // listed twice: MariaDB would let the later ASC tiebreak override an earlier DESC sort on the same alias.
        $orderBy = [];
        foreach ($summary['sort'] as $entry) $orderBy[$entry['key']] ??= $q($entry['key']) . ($entry['dir'] === 'desc' ? ' DESC' : ' ASC');
        foreach ($summary['dimensions'] as $dimension) $orderBy[$dimension['key']] ??= $q($dimension['key']);

        // Top N caps the total; paginated pages within it, unpaginated returns at most summary_max_rows (+1 to see truncation).
        $top = $config['limit'] ?? null;
        $maxRows = (int) config('report_builder.summary_max_rows');
        $paginate = ($config['paginate'] ?? false) === true;
        if ($paginate) {
            $offset = ($page - 1) * $limit;
            $take = $top === null ? $limit + 1 : max(0, min($limit + 1, $top - $offset));
            $limitBind = [$take, $offset];
        } else {
            $limitBind = [$top ?? $maxRows + 1];
        }

        $sql = "SET STATEMENT max_statement_time=$timeout FOR SELECT " . implode(', ', $outer) . " FROM ($inner) s"
            . ($groupBy ? ' GROUP BY ' . implode(', ', $groupBy) : '') . ($having !== '' ? " HAVING $having" : '')
            . ($orderBy ? ' ORDER BY ' . implode(', ', $orderBy) : '') . ' LIMIT ?' . ($paginate ? ' OFFSET ?' : '');
        set_time_limit($timeout + 30);
        try {
            $records = DB::select($sql, [...$selectBind, ...$branchBind, ...$baseBind, ...$havingBind, ...$limitBind]);
        } catch (QueryException $e) {
            // D8 (phase-4 spec): MariaDB 1969 = max_statement_time exceeded. Anything else goes to the handler in bootstrap/app.php.
            if ((int) ($e->errorInfo[1] ?? 0) !== 1969) throw $e;
            $reason = 'Report took too long, add a filter (e.g. Periode)';
            return null;
        }

        $cut = $paginate ? $limit : $maxRows;
        $more = count($records) > $cut;
        $records = array_slice($records, 0, $cut);

        // column_order keys first, in that order, then the rest in natural order (dimensions, then measures).
        $rest = array_column($summary['columns'], null, 'key');
        $ordered = [];
        foreach ($config['column_order'] ?? [] as $key) {
            $ordered[] = $rest[$key];
            unset($rest[$key]);
        }
        $columns = [...$ordered, ...array_values($rest)];

        $data = [];
        foreach ($records as $record) {
            $record = (array) $record;
            $out = [];
            foreach ($columns as $column) $out[$column['key']] = $record[$column['key']];
            $data[] = $out;
        }

        return [
            'mode' => 'summary',
            'columns' => $columns,
            'data' => $data,
            ...($paginate ? ['page' => $page, 'limit' => $limit, 'has_more' => $more] : ['truncated' => $more]),
            'rows' => $this->report_public_rows($resolved),
            'warnings' => [],
        ];
    }

    ## HAVING SQL of a measure_filter node: like report_compile_node, but a leaf compares its measure's outer expression.
    private function report_compile_measure_node(array $node, string $ptr, array $measureSql, array $leafCols, array $values, array &$bind)
    {
        if ($node['type'] === 'group') {
            $parts = [];
            foreach ($node['items'] as $i => $item) $parts[] = $this->report_compile_measure_node($item, "$ptr.items[$i]", $measureSql, $leafCols, $values, $bind);
            return '(' . implode($node['op'] === 'and' ? ' AND ' : ' OR ', $parts) . ')';
        }
        ['operator' => $operator, 'value' => $value] = $values[$ptr];
        return $this->report_compile_compare($measureSql[$node['measure']], $leafCols[$ptr]['group'] === 'text', $operator, $value, $bind);
    }

    ## What a branch entry aggregates: its column, or CASE WHEN <its where> THEN column END (rows failing the where become NULL,
    ## which every SQL aggregate and the distinct merge skip). The where's values are appended to $bind.
    private function report_branch_value(array $entry, string $alias, callable $aliasOf, array $ctx, array &$bind)
    {
        $c = "$alias." . $this->report_quote($entry['kolum']);
        if ($entry['where'] === null) return $c;
        return 'CASE WHEN ' . $this->report_compile_node($entry['where'], $entry['where_ptr'], $aliasOf, $ctx, $bind) . " THEN $c END";
    }

    ## value: one per base row (no many-side hop, or its only many-side hop enters a picked table). sum: numeric, not key/rate-like,
    ## and every hop after the first many-side one goes down (so each target row counts once). distinct: everything else.
    private function report_column_mode(array $meta, array $row, array $picks = [])
    {
        if ($this->report_col_side($row['edges'], $picks)['side'] === 'picked') return 'value';
        if (!array_filter($row['edges'], fn ($edge) => $edge['many'])) return 'value';
        if ($this->report_fans_out($row['edges'])) return 'distinct';
        return $this->report_is_summable($meta, $row['tabel'], $row['kolum']) ? 'sum' : 'distinct';
    }

    ## True when a path goes up after its first many-side hop: a row of the last table then repeats once per many-side row,
    ## so SUM / AVG / COUNT over it would count it more than once (MIN / MAX / COUNT DISTINCT stay right).
    private function report_fans_out(array $edges)
    {
        $firstMany = null;
        foreach ($edges as $i => $edge) {
            if ($edge['many']) {
                $firstMany = $i;
                break;
            }
        }
        if ($firstMany === null) return false;
        foreach (array_slice($edges, $firstMany + 1) as $edge) {
            if ($edge['dir'] === 'up') return true;
        }
        return false;
    }

    private function report_is_summable(array $meta, string $tabel, string $kolum)
    {
        $table = $meta['tables'][$tabel];
        if (!$table['columns'][$kolum]['numeric'] || in_array($kolum, $table['pk'])) return false;
        foreach ($meta['links'] as $link) {
            if (($link['child'] === $tabel && $link['child_column'] === $kolum) || ($link['parent'] === $tabel && $link['parent_column'] === $kolum)) return false;
        }
        foreach ([...config('report_builder.key_like_patterns'), ...config('report_builder.rate_patterns')] as $pattern) {
            if (fnmatch($pattern, $kolum)) return false;
        }
        return true;
    }

    ## Adds the joins of a path (reusing aliases of shared prefixes) and returns the alias of its last table.
    ## A picked table instance (key as in report_edge_key) is joined as its latest / earliest row per parent only.
    ## $letter names the aliases (t0, t1, ... by default; e0, e1, ... inside has_any / has_none).
    private function report_join_path(array $schemas, array $edges, array &$aliases, array &$joins, string $joinType, array $picks = [], string $letter = 't')
    {
        $prefix = '';
        $prev = $letter . '0';
        foreach ($edges as $edge) {
            $prefix .= "|{$edge['to']}.{$edge['from_col']}={$edge['to_col']}";
            if (!isset($aliases[$prefix])) {
                $alias = $letter . count($aliases);
                $aliases[$prefix] = $alias;
                $source = $this->report_table($schemas, $edge['to']);
                $on = "$prev." . $this->report_quote($edge['from_col']) . " = $alias." . $this->report_quote($edge['to_col']);
                if (isset($picks[$prefix])) {
                    $source = $this->report_pick_source($schemas, $edge, $picks[$prefix]);
                    $on .= " AND $alias.`__rn` = 1";
                }
                $joins[] = "$joinType $source $alias ON $on";
            }
            $prev = $aliases[$prefix];
        }
        return $prev;
    }

    ## `physical schema`.`table` for a logical name (already checked against the metadata).
    private function report_table(array $schemas, string $logical)
    {
        [$db, $table] = explode('.', $logical, 2);
        return $this->report_quote($schemas[$db]) . '.' . $this->report_quote($table);
    }

    private function report_quote(string $identifier)
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    #### REPORT BUILDER: custom SQL ####

    ## Runs a checked custom SELECT with the page cap appended (not wrapped, so its ORDER BY is kept) and the statement timeout.
    private function report_run_custom_sql(string $sql, int $page, int $limit, &$reason)
    {
        $clean = $this->report_check_custom_sql($sql, $reason);
        if ($clean === null) return null;

        $timeout = (int) config('report_builder.statement_timeout_seconds');
        $records = DB::select("SET STATEMENT max_statement_time=$timeout FOR $clean LIMIT ? OFFSET ?", [$limit + 1, ($page - 1) * $limit]);
        $hasMore = count($records) > $limit;
        $records = array_map(fn ($r) => (array) $r, array_slice($records, 0, $limit));

        return [
            'columns' => array_map(fn ($key) => ['key' => $key], $records ? array_keys($records[0]) : []),
            'data' => $records,
            'page' => $page,
            'limit' => $limit,
            'has_more' => $hasMore,
            'rows' => [],
            'warnings' => [],
        ];
    }

    ## Best-effort SELECT-only check (not a full SQL parser; a read-only DB user is the real guard, later scope).
    ## Returns the SQL with comments removed (what is executed), or null + $reason.
    private function report_check_custom_sql(string $sql, &$reason)
    {
        // One pass outside string literals: drop comments. $clean keeps strings, $skeleton empties them for the checks.
        $clean = '';
        $skeleton = '';
        $len = strlen($sql);
        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($ch === "'" || $ch === '"' || $ch === '`') {
                $start = $i;
                for ($i++; $i < $len; $i++) {
                    if ($sql[$i] === '\\' && $ch !== '`') {
                        $i++;
                        continue;
                    }
                    if ($sql[$i] === $ch) {
                        if (($sql[$i + 1] ?? '') === $ch) {
                            $i++;
                            continue;
                        }
                        break;
                    }
                }
                if ($i >= $len) {
                    $reason = 'Unclosed quote in SQL!';
                    return null;
                }
                $literal = substr($sql, $start, $i - $start + 1);
                $clean .= $literal;
                $skeleton .= $ch === '`' ? $literal : $ch . $ch;
                continue;
            }
            if (substr($sql, $i, 2) === '/*') {
                if (substr($sql, $i, 3) === '/*!' || substr($sql, $i, 4) === '/*M!') {
                    $reason = 'Executable comments are not allowed!';
                    return null;
                }
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    $reason = 'Unclosed comment in SQL!';
                    return null;
                }
                $i = $end + 1;
                $clean .= ' ';
                $skeleton .= ' ';
                continue;
            }
            if ($ch === '#' || (substr($sql, $i, 2) === '--' && ($i + 2 >= $len || ctype_space($sql[$i + 2])))) {
                $end = strpos($sql, "\n", $i);
                $i = $end === false ? $len : $end - 1;
                $clean .= ' ';
                $skeleton .= ' ';
                continue;
            }
            $clean .= $ch;
            $skeleton .= $ch;
        }

        $clean = trim($clean);
        $skeleton = trim($skeleton);
        if (str_ends_with($skeleton, ';')) {
            $clean = rtrim(substr($clean, 0, -1));
            $skeleton = rtrim(substr($skeleton, 0, -1));
        }
        if (str_contains($skeleton, ';')) {
            $reason = 'Only one statement is allowed!';
            return null;
        }
        if (!preg_match('/^[\s(]*(SELECT|WITH)\b/i', $skeleton)) {
            $reason = 'Only SELECT is allowed!';
            return null;
        }
        $banned = 'INSERT|UPDATE|DELETE|DROP|ALTER|CREATE|TRUNCATE|RENAME|GRANT|REVOKE|CALL|HANDLER|LOAD|LOCK|UNLOCK|SET|PREPARE|EXECUTE|'
            . 'DEALLOCATE|INTO|OUTFILE|DUMPFILE|SLEEP|BENCHMARK|LOAD_FILE|GET_LOCK|RELEASE_LOCK|MASTER_POS_WAIT|PROCEDURE|LIMIT|OFFSET';
        if (preg_match("/\b($banned)\b/i", $skeleton, $match)) {
            $reason = strtoupper($match[1]) . ' is not allowed!';
            return null;
        }
        if (str_contains($skeleton, ':=')) {
            $reason = 'Variable assignment is not allowed!';
            return null;
        }

        $plain = str_replace('`', '', $skeleton);
        $blocked = implode('|', array_map('preg_quote', config('report_builder.blocked_schemas')));
        if (preg_match("/\b($blocked)\s*\./i", $plain, $match)) {
            $reason = "Schema {$match[1]} is not allowed!";
            return null;
        }

        // Table references: the token after FROM / JOIN, and after each comma of a FROM list. FROM inside a function call
        // (EXTRACT(YEAR FROM x), TRIM(x FROM y)) is skipped. CTE names may be used unqualified.
        preg_match_all('/(?:\bWITH\s+(?:RECURSIVE\s+)?|,)\s*(\w+)\s*(?:\([^)]*\)\s*)?AS\s*\(/i', $plain, $cte);
        $cteNames = array_map('strtolower', $cte[1]);
        $schemas = TrnTemplateReportModel::schemas();
        $logicalOf = array_change_key_case(array_flip($schemas));
        $tables = TrnTemplateReportModel::metadata()['tables'];

        preg_match_all('/[\w$.]+|\S/', $plain, $tokens);
        $tokens = $tokens[0];
        $clauseEnd = ['WHERE', 'GROUP', 'HAVING', 'ORDER', 'UNION', 'WINDOW', 'ON', 'USING', 'LEFT', 'RIGHT', 'INNER', 'CROSS', 'NATURAL',
            'JOIN', 'STRAIGHT_JOIN', 'SELECT', 'EXCEPT', 'INTERSECT'];
        $notFunction = ['IN', 'EXISTS', 'ANY', 'ALL', 'SOME', 'FROM', 'JOIN', 'AS', 'ON', 'WHERE', 'AND', 'OR', 'NOT', 'SELECT', 'UNION', 'WITH', 'USING'];
        $parens = [];
        $expect = false;
        $inFrom = false;
        foreach ($tokens as $n => $token) {
            $upper = strtoupper($token);
            $prev = $n > 0 ? strtoupper($tokens[$n - 1]) : '';
            if ($token === '(') {
                $parens[] = preg_match('/^[\w$.]+$/', $prev) && !in_array($prev, $notFunction) ? 'function' : 'group';
            } elseif ($token === ')') {
                array_pop($parens);
            }
            $inFunction = end($parens) === 'function';

            if (($upper === 'FROM' && !$inFunction) || $upper === 'JOIN' || $upper === 'STRAIGHT_JOIN') {
                $expect = true;
                $inFrom = $upper === 'FROM';
                continue;
            }
            if ($expect) {
                $expect = false;
                if ($token === '(') {
                    $inFrom = false;
                    continue;
                }
                $parts = explode('.', $token);
                if (count($parts) === 1 && in_array(strtolower($token), $cteNames)) continue;
                if (count($parts) !== 2) {
                    $reason = "Table $token must be written as schema.table!";
                    return null;
                }
                $logical = $logicalOf[strtolower($parts[0])] ?? null;
                if ($logical === null || !isset($tables[$logical . '.' . $parts[1]])) {
                    $reason = "Table $token is not allowed!";
                    return null;
                }
                continue;
            }
            if ($inFrom) {
                if ($token === ',') {
                    $expect = true;
                } elseif ($token === '(' || $token === ')' || in_array($upper, $clauseEnd)) {
                    $inFrom = false;
                }
            }
        }

        return $clean;
    }

    ## Resolved rows without the internal edge lists, for the response.
    private function report_public_rows(array $resolved)
    {
        return array_map(function ($row) {
            unset($row['edges']);
            return $row;
        }, $resolved);
    }

    #### REPORT BUILDER: paths ####

    ## Directed edges from the metadata links: child->parent is one, parent->children is many unless the child column is unique.
    ## Hub edges are kept apart: they may only be the last hop of a path, never a bridge.
    private function report_adjacency(array $meta)
    {
        $adj = ['bridge' => [], 'hub' => []];
        foreach ($meta['links'] as $link) {
            $group = $link['kind'] === 'hub' ? 'hub' : 'bridge';
            $childUnique = isset($meta['tables'][$link['child']]['unique'][$link['child_column']]);
            $adj[$group][$link['child']][] = ['from' => $link['child'], 'from_col' => $link['child_column'], 'to' => $link['parent'],
                'to_col' => $link['parent_column'], 'kind' => $link['kind'], 'dir' => 'up', 'many' => false];
            $adj[$group][$link['parent']][] = ['from' => $link['parent'], 'from_col' => $link['parent_column'], 'to' => $link['child'],
                'to_col' => $link['child_column'], 'kind' => $link['kind'], 'dir' => 'down', 'many' => !$childUnique];
        }
        // Stable order, so the same shortest path wins every time (ties: alphabetical by table, then columns).
        foreach ($adj as $group => $byTable) {
            foreach ($byTable as $table => $edges) {
                usort($edges, fn ($a, $b) => [$a['to'], $a['from_col'], $a['to_col']] <=> [$b['to'], $b['from_col'], $b['to_col']]);
                $adj[$group][$table] = $edges;
            }
        }
        return $adj;
    }

    ## Candidate paths from the base to every reachable table, best first, at most path_candidates per table.
    ## Walks every simple path over bridge edges (at most max_path_tables tables). Returns [table => [[edges], ...]]; the base maps to [[]].
    private function report_paths_from(array $adj, string $base)
    {
        $maxHops = config('report_builder.max_path_tables') - 1;
        $found = [];
        $walk = function ($table, array $edges, array $seen) use (&$walk, &$found, $adj, $maxHops) {
            if ($edges) $found[$table][] = $edges;
            if (count($edges) >= $maxHops) return;
            $prev = $edges ? end($edges) : null;
            foreach ($adj['bridge'][$table] ?? [] as $edge) {
                if (isset($seen[$edge['to']]) || !$this->report_hop_allowed($prev, $edge)) continue;
                $walk($edge['to'], [...$edges, $edge], $seen + [$edge['to'] => true]);
            }
        };
        $walk($base, [], [$base => true]);

        $keep = config('report_builder.path_candidates');
        $paths = [$base => [[]]];
        foreach ($found as $table => $candidates) {
            usort($candidates, fn ($a, $b) => $this->report_path_score($a) <=> $this->report_path_score($b));
            $paths[$table] = array_slice($candidates, 0, $keep);
        }
        return $paths;
    }

    ## No "up then down" through a lookup table (two rows sharing a city or a religion are not related),
    ## except through the biodata spine (two rows of the same person are).
    private function report_hop_allowed(?array $prev, array $edge)
    {
        return !($prev && $prev['dir'] === 'up' && $edge['dir'] === 'down' && $prev['to'] !== config('report_builder.biodata.table'));
    }

    ## Ranking: fewer role-column hops (nik -> nik_approval changes who the row is about), fewer hops, fewer many-side hops,
    ## fewer inferred hops, then alphabetical.
    private function report_path_score(array $edges)
    {
        $role = $many = $inferred = 0;
        $alpha = '';
        foreach ($edges as $edge) {
            if ($this->report_is_role_hop($edge)) $role++;
            if ($edge['many']) $many++;
            if ($edge['kind'] === 'inferred') $inferred++;
            $alpha .= $edge['to'] . '.' . $edge['from_col'] . '.' . $edge['to_col'] . ';';
        }
        return [$role, count($edges), $many, $inferred, $alpha];
    }

    ## A hop is canonical when the child column is the parent column itself (nik -> nik) or <parent column>_<parent table
    ## without mst_/trn_> (kode_lokasi -> mst_lokasi.kode). Anything else names a role (nik_approval, tempat_lahir, kode_lokasi_fisik).
    private function report_is_role_hop(array $edge)
    {
        [$childCol, $parentCol, $parent] = $edge['dir'] === 'up'
            ? [$edge['from_col'], $edge['to_col'], $edge['to']]
            : [$edge['to_col'], $edge['from_col'], $edge['from']];
        $bare = preg_replace('/^(mst_|trn_)/', '', explode('.', $parent, 2)[1]);
        return $childCol !== $parentCol && $childCol !== $parentCol . '_' . $bare;
    }

    ## Edges -> the two ';' lists of a detail row. An item is written source=target only when the source column alone is ambiguous.
    private function report_encode_path(array $adj, array $edges)
    {
        $tables = [];
        $keys = [];
        foreach ($edges as $edge) {
            $same = array_filter([...($adj['bridge'][$edge['from']] ?? []), ...($adj['hub'][$edge['from']] ?? [])],
                fn ($e) => $e['to'] === $edge['to'] && $e['from_col'] === $edge['from_col']);
            $tables[] = $edge['to'];
            $keys[] = count($same) > 1 ? $edge['from_col'] . '=' . $edge['to_col'] : $edge['from_col'];
        }
        return ['tabel_referensi' => implode(';', $tables), 'foreign_key' => implode(';', $keys)];
    }

    ## The two ';' lists of a detail row -> edges, walking from the base. null when the path does not exist (any more).
    private function report_decode_path(array $adj, string $base, string $tabel, string $tabelReferensi, string $foreignKey)
    {
        $tables = explode(';', $tabelReferensi);
        $keys = explode(';', $foreignKey);
        if (count($tables) !== count($keys) || count($tables) + 1 > config('report_builder.max_path_tables') || end($tables) !== $tabel) return null;

        $edges = [];
        $current = $base;
        foreach ($tables as $i => $to) {
            [$fromCol, $toCol] = array_pad(explode('=', $keys[$i], 2), 2, null);
            $isLast = $i === count($tables) - 1;
            $candidates = [...($adj['bridge'][$current] ?? []), ...($isLast ? ($adj['hub'][$current] ?? []) : [])];
            $match = array_values(array_filter($candidates, fn ($e) => $e['to'] === $to && $e['from_col'] === $fromCol
                && ($toCol === null || $e['to_col'] === $toCol)));
            if (count($match) !== 1 || !$this->report_hop_allowed($edges ? end($edges) : null, $match[0])) return null;
            $edges[] = $match[0];
            $current = $to;
        }
        return $edges;
    }

    ## Checks and completes the ordered detail rows. rows[0] is the base and never has a path.
    ## Each row gets valid (table and column exist), reachable, the completed ';' lists, path (tables) and inferred.
    ## A stored path that no longer walks from the current base (e.g. the old base was removed) is recomputed and flagged repathed.
    private function report_resolve_rows(array $meta, array $adj, array $rows)
    {
        if (!$rows) return [];
        $base = $rows[0]['tabel'] ?? '';
        $paths = isset($meta['tables'][$base]) ? $this->report_paths_from($adj, $base) : [];

        $out = [];
        foreach (array_values($rows) as $i => $row) {
            $tabel = $row['tabel'] ?? '';
            $kolum = $row['kolum'] ?? '';
            $tabelReferensi = $row['tabel_referensi'] ?? '';
            $foreignKey = $row['foreign_key'] ?? '';
            $valid = isset($meta['tables'][$tabel]['columns'][$kolum]);
            $edges = null;
            $repathed = false;

            if ($valid && $paths) {
                if ($i === 0) {
                    $edges = [];
                } elseif ($tabelReferensi !== '') {
                    $edges = $this->report_decode_path($adj, $base, $tabel, $tabelReferensi, $foreignKey);
                }
                if ($edges === null && $i > 0 && isset($paths[$tabel])) {
                    $edges = $paths[$tabel][0];
                    $repathed = $tabelReferensi !== '';
                }
            }

            $lists = $edges !== null ? $this->report_encode_path($adj, $edges) : ['tabel_referensi' => $tabelReferensi, 'foreign_key' => $foreignKey];
            $out[] = [
                'tabel' => $tabel,
                'kolum' => $kolum,
                ...$lists,
                'valid' => $valid,
                'reachable' => $edges !== null,
                'repathed' => $repathed,
                'path' => $edges !== null ? [$base, ...array_column($edges, 'to')] : [],
                'inferred' => $edges !== null && in_array('inferred', array_column($edges, 'kind')),
                'edges' => $edges ?? [], // internal, stripped by report_public_rows
            ];
        }
        return $out;
    }
}
