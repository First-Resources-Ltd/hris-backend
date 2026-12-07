<?php

namespace App\Http\Controllers;

use App\Models\AlasanPinjamanModel;
use App\Models\BiayaJabatanModel;
use App\Models\BiodataModel;
use App\Models\BPJSKesehatanDetailModel;
use App\Models\BPJSKesehatanFormulaModel;
use App\Models\BPJSKesehatanModel;
use App\Models\BPJSKomponenGajiModel;
use App\Models\BPJSTKDetailModel;
use App\Models\BPJSTKFormulaModel;
use App\Models\BPJSTKModel;
use App\Models\EliminasiPinjamanModel;
use App\Models\GrupKomponenGajiModel;
use App\Models\GrupTunjanganModel;
use App\Models\KomponenGajiModel;
use App\Models\KomponenPPHModel;
use App\Models\KPPDetailModel;
use App\Models\KPPModel;
use App\Models\KriteriaGajiDetailModel;
use App\Models\KriteriaGajiModel;
use App\Models\NPPBPJSKesDetailModel;
use App\Models\NPPBPJSKesModel;
use App\Models\NPPBPJSTKDetailModel;
use App\Models\NPPBPJSTKModel;
use App\Models\NPWPPerusahaanModel;
use App\Models\PaymentPeriodModel;
use App\Models\PerusahaanModel;
use App\Models\PelanggaranKomponenGajiDetailModel;
use App\Models\PelanggaranKomponenGajiModel;
use App\Models\PinjamanKomponenGajiModel;
use App\Models\PostingPeriodModel;
use App\Models\PPHPajakModel;
use App\Models\PPHPesangonModel;
use App\Models\PPHTemplateDetailModel;
use App\Models\PPHTemplateModel;
use App\Models\PPHTERModel;
use App\Models\PTKPModel;
use App\Models\TemplateGajiModel;
use App\Models\TipePinjamanModel;
use App\Models\TrnCNBDiaryModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutoffDateModel;
use App\Models\TrnCutoffMedicalModel;
use App\Models\TrnMedicalModel;
use App\Models\TrnGajiEditableModel;
use App\Models\TrnBankKaryawanModel;
use App\Models\TrnGajiFinalDetailModel;
use App\Models\TrnGajiFinalModel;
use App\Models\TrnPaymentFinalDetailModel;
use App\Models\TrnPaymentFinalModel;
use App\Models\TrnJadwalGajiDetailModel;
use App\Models\TrnJadwalGajiModel;
use App\Models\TrnPelanggaranModel;
use App\Models\TrnPenyesuaianGajiModel;
use App\Models\TrnPinjamanDetailModel;
use App\Models\TrnPinjamanModel;
use App\Models\TrnPPhIncomeNonStaffDetailModel;
use App\Models\TrnPPhIncomeNonStaffModel;
use App\Models\TrnPPhMonthlyDetailModel;
use App\Models\TrnKPPModel;
use App\Models\TrnPPh21FinalModel;
use App\Models\TrnPPhMonthlyModel;
use App\Models\TrnPTKPModel;
use App\Models\TrnRiwayatTingkatJabatanModel;
use App\Models\TrnRiwayatTipeKaryawanModel;
use App\Models\TrnTunjanganDetailModel;
use App\Models\TrnTunjanganModel;
use App\Models\TunjanganPrestasiModel;
use App\Models\UMRModel;
use App\Services\BonusThrCalculator;
use App\Services\BonusThrPajakEstimator;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use DateTime;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use SebastianBergmann\Template\Template;
use Throwable;

class PayrollController extends BaseController
{
    public function get_biaya_jabatan(Request $request)
    {
        $input = $request->all();

        ## mst_biaya_jabatan uses tanggal_awal - tanggal_akhir and aktif (tahun_berlaku no longer exists)
        $data = BiayaJabatanModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("tanggal_awal", "LIKE", "%" . $input["text"] . "%");
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->orderBy('tanggal_awal', 'desc')->paginate($input["limit"] ?? 10);

        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    ## tahun_berlaku kept for the frontend, the year of tanggal_awal
                    "tahun_berlaku" => $item->tanggal_awal ? substr($item->tanggal_awal, 0, 4) : null,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "persentase" => $item->persentase,
                    "maximum_biaya" => $item->maximum_biaya,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## BPJS Kesehatan with the rate that applies today from mst_bpjs_kes_detail_date
    ## BPJS without an active rate yet still shows, with null tanggal_efektif/perusahaan/karyawan
    public function get_bpjs_kesehatan(Request $request)
    {
        $input = $request->all();

        $data = BPJSKesehatanModel::with('bpjs_kes_detail_date_active')->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%")
                    ->orWhere("tipe_bpjs", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');
                $detail_date = $item->bpjs_kes_detail_date_active;

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "tipe_bpjs" => $item->tipe_bpjs,
                    "id_detail_date" => $detail_date?->id,
                    "tanggal_efektif" => $detail_date?->tanggal_efektif,
                    "tanggal_akhir" => $detail_date?->tanggal_akhir,
                    "tahun" => $detail_date ? Carbon::parse($detail_date->tanggal_efektif)->year : null,
                    "premi_maks" => $detail_date?->premi_maks,
                    "perusahaan" => $detail_date?->perusahaan,
                    "karyawan" => $detail_date?->karyawan,
                    "min_gaji" => $detail_date?->min_gaji,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_bpjs_kesehatan_detail(Request $request)
    {
        $input = $request->all();

        $data = BPJSKesehatanDetailModel::with([
            'bpjs_kes',
            'tingkat_jabatan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_bpjs_kes", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_tingkat_jabatan", "LIKE", "%" . $input["text"] . "%")->orWhereHas('bpjs_kes', function ($query) use ($input) {
                $query->where("nama", "LIKE", "%" . $input["text"] . "%");
            })->orWhereHas('tingkat_jabatan', function ($query) use ($input) {
                $query->where('nama', "LIKE", "%" . $input["text"] . "%");
            });
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_bpjs_kes" => $item->bpjs_kes->kode,
                    "nama_bpjs_kes" => $item->bpjs_kes->nama,
                    "kode_tingkat_jabatan" => $item->tingkat_jabatan->kode,
                    "nama_tingkat_jabatan" => $item->tingkat_jabatan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_bpjs_kesehatan_formula(Request $request)
    {
        $input = $request->all();

        $data = BPJSKesehatanFormulaModel::with([
            'template_gaji',
            'bpjs_kesehatan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_template_gaji", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_bpjs_kes", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');
                return [
                    "id" => $item->id,
                    "kode_template_gaji" => $item->template_gaji->kode,
                    "nama_template_gaji" => $item->template_gaji->nama,
                    "kode_bpjs_kesehatan" => $item->bpjs_kesehatan->kode,
                    "nama_bpjs_kesehatan" => $item->bpjs_kesehatan->nama,
                    "formula" => $item->formula,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## BPJS TK with the rate that applies today from mst_bpjs_tk_detail_date
    ## BPJS without an active rate yet still shows, with null tahun/rates
    public function get_bpjs_tk(Request $request)
    {
        $input = $request->all();

        $data = BPJSTKModel::with(['bpjs_tk_detail_date_active'])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhereHas("bpjs_tk_detail_date_active", function ($query) use ($input) {
                    $query->whereYear("tanggal_efektif", "LIKE", "%" . $input["text"] . "%");
                })->orWhere("formula", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');
                $detail_date = $item->bpjs_tk_detail_date_active;

                return [
                    "kode" => $item->kode,
                    "id_detail_date" => $detail_date?->id,
                    "tanggal_efektif" => $detail_date?->tanggal_efektif,
                    "tahun" => $detail_date ? Carbon::parse($detail_date->tanggal_efektif)->year : null,
                    "jkk" => $detail_date?->jkk,
                    "jk" => $detail_date?->jk,
                    "jpk" => $detail_date?->jpk,
                    "jht_p" => $detail_date?->jht_p,
                    "jht_tk" => $detail_date?->jht_tk,
                    "jp_p" => $detail_date?->jp_p,
                    "jp_tk" => $detail_date?->jp_tk,
                    "maks_umur_jp" => $detail_date?->maks_umur_jp,
                    "min_gaji" => $detail_date?->min_gaji,
                    "maks_gaji_jp" => $detail_date?->maks_gaji_jp,
                    "formula" => $item->formula,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_bpjs_tk_detail(Request $request)
    {
        $input = $request->all();

        $data = BPJSTKDetailModel::with([
            'bpjs_tk',
            'detail_perusahaan',
            'tipe_karyawan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_bpjs_tk", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_tipe_karyawan", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_bpjs_tk" => $item->bpjs_tk->kode,
                    "kode_detail_perusahaan" => $item->detail_perusahaan->kode_perusahaan,
                    "nama_detail_perusahaan" => $item->detail_perusahaan->kode_lokasi,
                    "kode_tipe_karyawan" => $item->tipe_karyawan->kode,
                    "nama_tipe_karyawan" => $item->tipe_karyawan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_bpjs_tk_formula(Request $request)
    {
        $input = $request->all();

        $data = BPJSTKFormulaModel::with([
            'template_gaji',
            'bpjs_tk'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_template_gaji", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_bpjs_tk", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_template_gaji" => $item->template_gaji->kode,
                    "nama_template_gaji" => $item->template_gaji->nama,
                    "kode_bpjs_tk" => $item->bpjs_tk->kode,
                    "nama_bpjs_tk" => $item->bpjs_tk->nama,
                    "formula" => $item->formula,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_grup_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $data = GrupKomponenGajiModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $data = KomponenGajiModel::with([
            'grup_komponen_gaji'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "income_or_deduction" => $item->iod,
                    "type" => $item->type,
                    "metode" => $item->metode,
                    "kode_grup_komponen_gaji" => isset($item->grup_komponen_gaji) ? $item->grup_komponen_gaji->kode : null,
                    "nama_grup_komponen_gaji" => isset($item->grup_komponen_gaji) ? $item->grup_komponen_gaji->nama : null,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_komponen_pph(Request $request)
    {
        $input = $request->all();

        $data = KomponenPPHModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_kpp(Request $request)
    {
        $input = $request->all();

        $kategori = $this->kategori_parts($input["kategori"] ?? []);

        ## summary=1 returns only the number of KPP per group, needs kategori
        $summary = filter_var($input["summary"] ?? false, FILTER_VALIDATE_BOOLEAN);
        if ($summary && count($kategori) == 0) {
            $res["message"] = "Kategori is required for summary";
            return $this->jsonFalse($res);
        }

        ## Group filters, all optional, a single kode or a list
        ## perusahaan / lokasi / tingkat jabatan are on mst_kpp_detail, a KPP matches when one active detail matches all of them
        $kode_perusahaan = $input["kode_perusahaan"] ?? '';
        $kode_lokasi = $input["kode_lokasi"] ?? '';
        $kode_tingkat_jabatan = $input["kode_tingkat_jabatan"] ?? '';
        $has_detail_filter = $kode_perusahaan !== '' || $kode_lokasi !== '' || $kode_tingkat_jabatan !== '';

        $filter_detail = function ($query) use ($kode_perusahaan, $kode_lokasi, $kode_tingkat_jabatan) {
            $query->where('aktif', 1)->when($kode_perusahaan !== '', function ($query) use ($kode_perusahaan) {
                $query->whereIn('kode_perusahaan', (array)$kode_perusahaan);
            })->when($kode_lokasi !== '', function ($query) use ($kode_lokasi) {
                $query->whereIn('kode_lokasi', (array)$kode_lokasi);
            })->when($kode_tingkat_jabatan !== '', function ($query) use ($kode_tingkat_jabatan) {
                $query->whereIn('kode_tingkat_jabatan', (array)$kode_tingkat_jabatan);
            });
        };

        ## aktif: 1 = active, 0 = inactive, not sent = all
        $aktif = isset($input["aktif"]) && $input["aktif"] !== '' ? (int)$input["aktif"] : null;

        $filter_kpp = function ($query) use ($input, $aktif) {
            $query->when(isset($input["text"]), function ($query) use ($input) {
                $query->where(function ($query) use ($input) {
                    $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
                });
            })->when(isset($aktif), function ($query) use ($aktif) {
                $query->where('aktif', $aktif);
            });
        };

        $map = function ($item) {
            $createdRaw = $item->getRawOriginal('created_at');
            $updatedRaw = $item->getRawOriginal('updated_at');

            return [
                "kode" => $item->kode,
                "nama" => $item->nama,
                "alamat" => $item->alamat,
                "aktif" => $item->aktif,
                "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
            ];
        };

        if (count($kategori) == 0) {
            $data = KPPModel::tap($filter_kpp)->with([
                'detail' => function ($query) {
                    $query->where('aktif', 1)->with([
                        'perusahaan:kode,nama',
                        'lokasi:kode,nama',
                        'tingkat_jabatan:kode,nama'
                    ]);
                }
            ])->when($has_detail_filter, function ($query) use ($filter_detail) {
                $query->whereHas('detail', $filter_detail);
            })->paginate($input["limit"] ?? 10);

            ## detail is hasMany, a KPP can cover several perusahaan / lokasi / tingkat jabatan, so they come back as a list
            /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
            $data->setCollection($data->getCollection()->map(function ($item) use ($map) {
                $row = $map($item);
                $row["detail"] = $item->detail->map(function ($detail) {
                    return [
                        "kode_perusahaan" => $detail->kode_perusahaan,
                        "nama_perusahaan" => $detail->perusahaan?->nama,
                        "kode_lokasi" => $detail->kode_lokasi,
                        "nama_lokasi" => $detail->lokasi?->nama,
                        "kode_tingkat_jabatan" => $detail->kode_tingkat_jabatan,
                        "nama_tingkat_jabatan" => $detail->tingkat_jabatan?->nama,
                    ];
                })->values()->all();

                return $row;
            }));

            $res["total_page"] = $data->lastPage();
            $res["current_page"] = $data->currentPage();
            $res["data"] = $data->items();
            $this->jsonTrue($res);
        }

        $allowed = ["kode_perusahaan", "nama_perusahaan", "kode_lokasi", "nama_lokasi", "kode_tingkat_jabatan", "nama_tingkat_jabatan"];
        $invalid = array_diff($kategori, $allowed);
        if (count($invalid) > 0) {
            $res["message"] = "Kategori " . implode(', ', $invalid) . " is not valid, use " . implode(', ', $allowed);
            return $this->jsonFalse($res);
        }

        ## Grouped view shows every KPP, no pagination
        ## Built from the active details, a KPP shows in every group it has a detail in, once per group
        $details = KPPDetailModel::with([
            'kpp',
            'perusahaan:kode,nama',
            'lokasi:kode,nama',
            'tingkat_jabatan:kode,nama'
        ])->tap($filter_detail)->whereHas('kpp', $filter_kpp)->get(['kode_kpp', 'kode_perusahaan', 'kode_lokasi', 'kode_tingkat_jabatan']);

        $rows = $details->map(function ($detail) use ($map, $kategori) {
            $group = [
                "kode_perusahaan" => $detail->kode_perusahaan,
                "nama_perusahaan" => $detail->perusahaan?->nama,
                "kode_lokasi" => $detail->kode_lokasi,
                "nama_lokasi" => $detail->lokasi?->nama,
                "kode_tingkat_jabatan" => $detail->kode_tingkat_jabatan,
                "nama_tingkat_jabatan" => $detail->tingkat_jabatan?->nama,
            ];

            ## Only the kategori columns (with their kode / nama pair), the other detail columns differ between details of the same KPP
            $row = $map($detail->kpp);
            foreach ($group as $key => $value) {
                $name = substr($key, 5);
                if (in_array('kode_' . $name, $kategori) || in_array('nama_' . $name, $kategori)) {
                    $row[$key] = $value;
                }
            }

            return $row;
        })->unique(function ($row) use ($kategori) {
            return json_encode(array_intersect_key($row, array_flip($kategori))) . '|' . $row["kode"];
        })->sortBy(array_merge(
            array_map(fn($key) => [$key, 'asc'], $kategori),
            [['kode', 'asc']]
        ))->values()->all();

        ## A KPP can be in several groups, so the summary counts distinct KPP
        $res["data"] = $summary ? $this->summary_by_kategori($rows, $kategori, "kode") : $this->group_by_kategori($rows, $kategori);
        $this->jsonTrue($res);
    }

    public function get_kpp_detail(Request $request)
    {
        $input = $request->all();

        $data = KPPDetailModel::with([
            'kpp',
            'perusahaan',
            'lokasi',
            'tingkat_jabatan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_kpp", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_perusahaan", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_lokasi", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_tingkat_jabatan", "LIKE", "%" . $input["text"] . "%");
        })->where('aktif', 1)->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode_kpp" => $item->kpp->kode,
                    "nama_kpp" => $item->kpp->nama,
                    "kode_perusahaan" => $item->perusahaan->kode,
                    "nama_perusahaan" => $item->perusahaan->nama,
                    "kode_lokasi" => $item->lokasi->kode,
                    "nama_lokasi" => $item->lokasi->nama,
                    "kode_tingkat_jabatan" => $item->tingkat_jabatan->kode,
                    "nama_tingkat_jabatan" => $item->tingkat_jabatan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## KPP detail of one KPP header, the header is identified by its kode since mst_kpp has no id
    public function get_kpp_detail_by_header(Request $request)
    {
        $input = $request->all();

        $kode_kpp = $input['kode_kpp'] ?? '';
        if ($kode_kpp === '') {
            $res['message'] = 'Kode KPP is required!';
            return $this->jsonFalse($res);
        }

        $kpp = KPPModel::where('kode', $kode_kpp)->first();
        if (!$kpp) {
            $res['message'] = 'KPP not found';
            return $this->jsonFalse($res);
        }

        $data = KPPDetailModel::with([
            'perusahaan',
            'lokasi',
            'tingkat_jabatan'
        ])->where('kode_kpp', $kode_kpp)->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode_perusahaan", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_lokasi", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_tingkat_jabatan", "LIKE", "%" . $input["text"] . "%");
            });
        })->where('aktif', 1)->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_kpp" => $item->kode_kpp,
                    "kode_perusahaan" => $item->kode_perusahaan,
                    "nama_perusahaan" => $item->perusahaan?->nama,
                    "kode_lokasi" => $item->kode_lokasi,
                    "nama_lokasi" => $item->lokasi?->nama,
                    "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                    "nama_tingkat_jabatan" => $item->tingkat_jabatan?->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["kode_kpp"] = $kpp->kode;
        $res["nama_kpp"] = $kpp->nama;
        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        return $this->jsonTrue($res);
    }

    public function get_kriteria_gaji(Request $request)
    {
        $input = $request->all();

        $data = KriteriaGajiModel::with([
            'komponen_gaji'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode_komponen_gaji", "LIKE", "%" . $input["text"] . "%")->orWhereHas('komponen_gaji', function ($query) use ($input) {
                    $query->where("nama", "LIKE", "%" . $input["text"] . "%");
                });
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                $tables = KriteriaGajiModel::split_kriteria($item->tabel_referensi);
                $inputs = KriteriaGajiModel::split_kriteria($item->input_referensi);

                return [
                    "id" => $item->id,
                    "kode_komponen_gaji" => $item->kode_komponen_gaji,
                    "nama_komponen_gaji" => $item->komponen_gaji?->nama,
                    "tabel_referensi" => $tables,
                    "input_referensi" => $inputs,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "prorate" => $item->prorate,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        return $this->jsonTrue($res);
    }

    ## Kriteria gaji detail of one komponen gaji, the header is identified by kode_komponen_gaji since there is one header per komponen gaji
    ## Each detail's nilai is split into kriteria in the order of the header's tabel_referensi, with the nama of each kode
    public function get_kriteria_gaji_detail(Request $request)
    {
        $input = $request->all();

        $id_kriteria_gaji = is_scalar($input['id_kriteria_gaji'] ?? null) ? trim($input['id_kriteria_gaji']) : '';
        $kode_komponen_gaji = is_scalar($input['kode_komponen_gaji'] ?? null) ? trim($input['kode_komponen_gaji']) : '';
        if ($id_kriteria_gaji === '' && $kode_komponen_gaji === '') {
            $res['message'] = 'ID kriteria gaji or kode komponen gaji is required!';
            return $this->jsonFalse($res);
        }

        ## A komponen gaji can have more than one header with different periods, so id_kriteria_gaji picks one header
        ## With only kode_komponen_gaji, the header valid today is used, or the latest one when none is valid today
        if ($id_kriteria_gaji !== '') {
            $header = KriteriaGajiModel::with('komponen_gaji')->where('id', $id_kriteria_gaji)->first();
        } else {
            $header = KriteriaGajiModel::with('komponen_gaji')->where('kode_komponen_gaji', $kode_komponen_gaji)->berlaku(Carbon::now()->format('Y-m-d'))->orderBy('tanggal_awal', 'desc')->first()
                ?? KriteriaGajiModel::with('komponen_gaji')->where('kode_komponen_gaji', $kode_komponen_gaji)->orderBy('tanggal_awal', 'desc')->first();
        }
        if (!$header) {
            $res['message'] = 'Kriteria gaji of this komponen gaji not found';
            return $this->jsonFalse($res);
        }

        $tables = KriteriaGajiModel::split_kriteria($header->tabel_referensi);
        $inputs = KriteriaGajiModel::split_kriteria($header->input_referensi);

        $data = KriteriaGajiDetailModel::where('id_kriteria_gaji', $header->id)->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("nilai", "LIKE", "%" . $input["text"] . "%");
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->orderBy('id')->paginate($input["limit"] ?? 10);

        ## Nama of every kode used in the details of this page, [tabel_referensi => [kode => nama]]
        ## Collected first so each criteria table is queried once instead of once per detail
        $kode_by_table = [];
        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        foreach ($data->getCollection() as $detail) {
            foreach (KriteriaGajiModel::split_kriteria($detail->nilai) as $idx => $kode) {
                if (isset($tables[$idx])) $kode_by_table[$tables[$idx]][] = $kode;
            }
        }

        $nama_by_table = [];
        foreach ($kode_by_table as $table => $kode) {
            $nama_by_table[$table] = KriteriaGajiModel::nama_by_kode($table, $kode);
        }

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($detail) use ($tables, $inputs, $nama_by_table) {
                $createdRaw = $detail->getRawOriginal('created_at');
                $updatedRaw = $detail->getRawOriginal('updated_at');

                $nilai = KriteriaGajiModel::split_kriteria($detail->nilai);

                $kriteria = [];
                foreach ($tables as $idx => $table) {
                    $kode = $nilai[$idx] ?? null;
                    $kriteria[] = [
                        "tabel_referensi" => $table,
                        "input_referensi" => $inputs[$idx] ?? null,
                        "kode" => $kode,
                        "nama" => isset($kode) ? ($nama_by_table[$table][$kode] ?? null) : null,
                    ];
                }

                return [
                    "id" => $detail->id,
                    "nilai" => $detail->nilai,
                    "kriteria" => $kriteria,
                    "upah" => $detail->upah,
                    "aktif" => $detail->aktif,
                    "created_at" => $detail->created_at && $createdRaw != '0000-00-00 00:00:00' ? $detail->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $detail->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $detail->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["id_kriteria_gaji"] = $header->id;
        $res["kode_komponen_gaji"] = $header->kode_komponen_gaji;
        $res["nama_komponen_gaji"] = $header->komponen_gaji?->nama;
        $res["tabel_referensi"] = $tables;
        $res["input_referensi"] = $inputs;
        $res["tanggal_awal"] = $header->tanggal_awal;
        $res["tanggal_akhir"] = $header->tanggal_akhir;
        $res["prorate"] = $header->prorate;
        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        return $this->jsonTrue($res);
    }

    public function get_eliminasi_pinjaman(Request $request)
    {
        $input = $request->all();

        $data = EliminasiPinjamanModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
        })->where('aktif', 1)->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_npp_bpjs_kes(Request $request)
    {
        $input = $request->all();

        $data = NPPBPJSKesModel::with([
            'perusahaan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            ## Grouped so the orWhere doesn't escape the aktif filter
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")
                    ->orWhere("nama", "LIKE", "%" . $input["text"] . "%")
                    ->orWhere("kode_perusahaan", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "kode_perusahaan" => $item->perusahaan->kode,
                    "nama_perusahaan" => $item->perusahaan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_npp_bpjs_kes_detail(Request $request)
    {
        $input = $request->all();

        $data = NPPBPJSKesDetailModel::with([
            'npp_bpjs_kes',
            'tingkat_jabatan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_npp_bpjs_kes", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_tingkat_jabatan", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_npp_bpjs_kes" => $item->npp_bpjs_kes->kode,
                    "nama_npp_bpjs_kes" => $item->npp_bpjs_kes->nama,
                    "kode_perusahaan" => $item->npp_bpjs_kes->kode_perusahaan,
                    "kode_tingkat_jabatan" => $item->tingkat_jabatan->kode,
                    "nama_tingkat_jabatan" => $item->tingkat_jabatan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_npp_bpjs_tk(Request $request)
    {
        $input = $request->all();

        $data = NPPBPJSTKModel::with([
            "perusahaan"
        ])->when(isset($input["text"]), function ($query) use ($input) {
            ## Grouped so the orWhere doesn't escape the aktif filter
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")
                    ->orWhere("nama", "LIKE", "%" . $input["text"] . "%")
                    ->orWhere("kode_perusahaan", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "kode_perusahaan" => $item->perusahaan->kode,
                    "nama_perusahaan" => $item->perusahaan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_npp_bpjs_tk_detail(Request $request)
    {
        $input = $request->all();

        $data = NPPBPJSTKDetailModel::with([
            'npp_bpjs_tk',
            'lokasi',
            'tingkat_jabatan'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_npp_bpjs_tk", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_tingkat_jabatan", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_npp_bpjs_tk" => $item->npp_bpjs_tk->kode,
                    "nama_npp_bpjs_tk" => $item->npp_bpjs_tk->nama,
                    "kode_perusahaan" => $item->npp_bpjs_tk->kode_perusahaan,
                    "kode_lokasi" => $item->lokasi->kode,
                    "nama_lokasi" => $item->lokasi->nama,
                    "kode_tingkat_jabatan" => $item->tingkat_jabatan->kode,
                    "nama_tingkat_jabatan" => $item->tingkat_jabatan->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_npwp_perusahaan(Request $request)
    {
        $input = $request->all();

        $data = NPWPPerusahaanModel::with([
            'kpp',
            'biodata'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            ## Grouped, so the aktif filter below still applies to rows found by npwp
            $query->where(function ($query) use ($input) {
                $query->where("kode_kpp", "LIKE", "%" . $input["text"] . "%")->orWhere("npwp", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_kpp" => $item->kode_kpp,
                    "nama_kpp" => $item->kpp?->nama,
                    "npwp" => $item->npwp,
                    "npwp_coretax" => $item->npwp_coretax,
                    "tanggal_registrasi" => $item->tanggal_registrasi,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    ## penganggung (typo) keys are kept for the frontend, penanggung keys are the correct ones
                    "nik_penganggung_jawab" => $item->biodata?->nik,
                    "nama_penganggung_jawab" => $item->biodata?->nama,
                    "nik_penanggung_jawab" => $item->nik_penanggung_jawab,
                    "nama_penanggung_jawab" => $item->nama_penanggung_jawab ?? $item->biodata?->nama,
                    "npwp_penanggung_jawab" => $item->npwp_penanggung_jawab,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_pinjaman_komponen_gaji(Request $request)
    {
        $input = $request->all();

        $data = PinjamanKomponenGajiModel::with([
            'tipe_pinjaman',
            'komponen_gaji'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_pinjaman", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_komponen_gaji", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_tipe_pinjaman" => $item->tipe_pinjaman->kode,
                    "nama_tipe_pinjaman" => $item->tipe_pinjaman->nama,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## Violation deduction setting (UAT 07 ReUAT01): which salary component of a company is cut by a warning level, for how many months and how many percent.
    ## Payroll reads it in hitung_gaji. A company with no row here uses the default rule (Tunjangan Prestasi cut 50% at level 4, 100% from level 5).
    ## Filters: text (company or component code), kode_perusahaan, aktif, limit
    public function get_pelanggaran_komponen_gaji(Request $request): void
    {
        $input = $request->all();
        $text = is_scalar($input["text"] ?? null) ? trim((string) $input["text"]) : '';
        $kode_perusahaan = is_scalar($input["kode_perusahaan"] ?? null) ? trim((string) $input["kode_perusahaan"]) : '';
        $aktif = is_scalar($input["aktif"] ?? null) ? (string) $input["aktif"] : '';

        $data = PelanggaranKomponenGajiModel::with([
            'perusahaan',
            'komponen_gaji',
            'detail.tingkat_peringatan'
        ])->when($text !== '', function ($query) use ($text) {
            $query->where(function ($query) use ($text) {
                $query->where('kode_perusahaan', 'LIKE', '%' . $text . '%')->orWhere('kode_komponen_gaji', 'LIKE', '%' . $text . '%');
            });
        })->when($kode_perusahaan !== '', function ($query) use ($kode_perusahaan) {
            $query->where('kode_perusahaan', $kode_perusahaan);
        })->when($aktif === '0' || $aktif === '1', function ($query) use ($aktif) {
            $query->where('aktif', (int) $aktif);
        })->orderBy('kode_perusahaan')->orderBy('kode_komponen_gaji')->paginate((int) ($input["limit"] ?? 10));

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function (PelanggaranKomponenGajiModel $item): array {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "kode_perusahaan" => $item->kode_perusahaan,
                    "nama_perusahaan" => $item->perusahaan?->nama,
                    "kode_komponen_gaji" => $item->kode_komponen_gaji,
                    "nama_komponen_gaji" => $item->komponen_gaji?->nama,
                    "aktif" => $item->aktif,
                    "detail" => $item->detail->sortBy(fn (PelanggaranKomponenGajiDetailModel $detail): int => (int) ($detail->tingkat_peringatan?->level ?? 0))->map(function (PelanggaranKomponenGajiDetailModel $detail): array {
                        return [
                            "id" => $detail->id,
                            "kode_tingkat_peringatan" => $detail->kode_tingkat_peringatan,
                            "nama_tingkat_peringatan" => $detail->tingkat_peringatan?->nama,
                            "durasi_bulan" => (int) $detail->durasi_bulan,
                            "persen_potongan" => PelanggaranKomponenGajiDetailModel::persenDariPengali((float) $detail->pengali)
                        ];
                    })->values(),
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_pph_pajak(Request $request)
    {
        $input = $request->all();

        $data = PPHPajakModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("tanggal_awal", "LIKE", "%" . $input["text"] . "%")->orWhere("tanggal_akhir", "LIKE", "%" . $input["text"] . "%");
        })->orderBy('tanggal_awal', 'desc')->orderBy('pendapatan_mulai')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "pendapatan_mulai" => $item->pendapatan_mulai,
                    "pendapatan_akhir" => $item->pendapatan_akhir,
                    "persentase" => $item->persentase,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_pph_pesangon(Request $request)
    {
        $input = $request->all();

        $data = PPHPesangonModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("tanggal_awal", "LIKE", "%" . $input["text"] . "%")->orWhere("tanggal_akhir", "LIKE", "%" . $input["text"] . "%");
            });
        })->orderBy('tanggal_awal', 'desc')->orderBy('pendapatan_mulai')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "pendapatan_mulai" => $item->pendapatan_mulai,
                    "pendapatan_akhir" => $item->pendapatan_akhir,
                    "persentase" => $item->persentase,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_pph_template(Request $request)
    {
        $input = $request->all();

        $data = PPHTemplateModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("nama", "LIKE", "%" . $input["text"] . "%");
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "nama" => $item->nama,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_pph_template_detail(Request $request)
    {
        $input = $request->all();

        $data = PPHTemplateDetailModel::with([
            "pph_template",
            "komponen_pph",
            "komponen_gaji"
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_komponen_pph", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_komponen_gaji", "LIKE", "%" . $input["text"] . "%");
        })->where('aktif', 1)->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "id_pph_template" => $item->pph_template->id,
                    "nama_pph_template" => $item->pph_template->nama,
                    "kode_komponen_pph" => $item->komponen_pph->kode,
                    "nama_komponen_pph" => $item->komponen_pph->nama,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "tipe" => $item->tipe,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## PPH template detail of one PPH template header, grouped by tipe into netto and gross (Gross Up), without pagination
    public function get_pph_template_detail_by_header(Request $request)
    {
        $input = $request->all();

        $id_pph_template = $input['id_pph_template'] ?? '';
        if ($id_pph_template === '') {
            $res['message'] = 'ID PPH template is required!';
            return $this->jsonFalse($res);
        }

        $pph_template = PPHTemplateModel::where('id', $id_pph_template)->first();
        if (!$pph_template) {
            $res['message'] = 'PPH template not found';
            return $this->jsonFalse($res);
        }

        $data = PPHTemplateDetailModel::with([
            "komponen_pph",
            "komponen_gaji"
        ])->where('id_pph_template', $id_pph_template)->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode_komponen_pph", "LIKE", "%" . $input["text"] . "%")->orWhere("kode_komponen_gaji", "LIKE", "%" . $input["text"] . "%");
            });
        })->where('aktif', 1)->get();

        $data = $data->map(function ($item) {
            $createdRaw = $item->getRawOriginal('created_at');
            $updatedRaw = $item->getRawOriginal('updated_at');

            return [
                "id" => $item->id,
                "id_pph_template" => $item->id_pph_template,
                "kode_komponen_pph" => $item->kode_komponen_pph,
                "nama_komponen_pph" => $item->komponen_pph?->nama,
                "kode_komponen_gaji" => $item->kode_komponen_gaji,
                "nama_komponen_gaji" => $item->komponen_gaji?->nama,
                "tipe" => $item->tipe,
                "aktif" => $item->aktif,
                "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
            ];
        });

        $res["id_pph_template"] = $pph_template->id;
        $res["nama_pph_template"] = $pph_template->nama;
        $res["data"] = [
            "netto" => $data->where('tipe', 'Netto')->values(),
            "gross" => $data->where('tipe', 'Gross Up')->values(),
        ];
        return $this->jsonTrue($res);
    }

    public function get_pph_ter(Request $request)
    {
        $input = $request->all();

        $data = PPHTERModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_ter", "LIKE", "%" . $input["text"] . "%");
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "kode_ter" => $item->kode_ter,
                    "pendapatan_mulai" => $item->pendapatan_mulai,
                    "pendapatan_akhir" => $item->pendapatan_akhir,
                    "persentase" => $item->persentase,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_ptkp(Request $request)
    {
        $input = $request->all();

        $data = PTKPModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("jenis_ptkp", "LIKE", "%" . $input["text"] . "%")->orWhere("ptkp", "LIKE", "%" . $input["text"] . "%");
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "jenis_ptkp" => $item->jenis_ptkp,
                    "ptkp" => $item->ptkp,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_umr(Request $request)
    {
        $input = $request->all();

        $data = UMRModel::with([
            "kota"
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode_kota", "LIKE", "%" . $input["text"] . "%");
        })->where('aktif', 1)->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "upah" => $item->upah,
                    "kode_kota" => $item->kota->kode,
                    "nama_kota" => $item->kota->nama,
                    "tanggal_efektif" => $item->tanggal_efektif,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## UMR that applies on a date, one row per kota: the latest tanggal_efektif that has already started on that date
    ## and has not ended yet (empty tanggal_akhir = no end)
    ## When a kota has more than one row on the same tanggal_efektif, the latest id is taken
    public function get_umr_by_date(Request $request)
    {
        $input = $request->all();

        $tanggal = $input["date"] ?? '';
        if ($tanggal === '') {
            $res['message'] = 'Tanggal is required!';
            return $this->jsonFalse($res);
        }

        try {
            $tanggal = Carbon::createFromFormat('!Y-m-d', $tanggal);
        } catch (\Exception $e) {
            $tanggal = null;
        }
        if (!$tanggal || $tanggal->format('Y-m-d') !== $input["date"]) {
            $res['message'] = 'Tanggal must be in format YYYY-mm-dd';
            return $this->jsonFalse($res);
        }
        $tanggal = $tanggal->toDateString();

        $table = (new UMRModel)->getTable();

        $latest_tanggal = UMRModel::selectRaw('kode_kota, MAX(tanggal_efektif) AS tanggal_efektif')
            ->where('aktif', 1)
            ->where('tanggal_efektif', '<=', $tanggal)
            ->where(function ($query) use ($tanggal) {
                $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $tanggal);
            })
            ->groupBy('kode_kota');

        $latest_id = UMRModel::selectRaw("MAX($table.id)")
            ->joinSub($latest_tanggal, 'latest', function ($join) use ($table) {
                $join->on("$table.kode_kota", '=', 'latest.kode_kota')->on("$table.tanggal_efektif", '=', 'latest.tanggal_efektif');
            })
            ->where("$table.aktif", 1)
            ->where(function ($query) use ($table, $tanggal) {
                $query->whereNull("$table.tanggal_akhir")->orWhere("$table.tanggal_akhir", '>=', $tanggal);
            })
            ->groupBy("$table.kode_kota")
            ->toBase();

        $data = UMRModel::with([
            "kota"
        ])->whereIn('id', $latest_id)->when(isset($input["kode_kota"]), function ($query) use ($input) {
            $query->where("kode_kota", $input["kode_kota"]);
        })->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode_kota", "LIKE", "%" . $input["text"] . "%")->orWhereHas("kota", function ($query) use ($input) {
                    $query->where("nama", "LIKE", "%" . $input["text"] . "%");
                });
            });
        })->orderBy('kode_kota')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "upah" => $item->upah,
                    "kode_kota" => $item->kode_kota,
                    "nama_kota" => $item->kota?->nama,
                    "tanggal_efektif" => $item->tanggal_efektif,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["tanggal"] = $tanggal;
        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        return $this->jsonTrue($res);
    }

    public function get_template_gaji(Request $request)
    {
        $input = $request->all();

        $data = TemplateGajiModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## Every salary component connected to a template gaji, regardless of its type
    public function get_template_gaji_all_komponen(Request $request)
    {
        $input = $request->all();

        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        if ($kode_template_gaji === '') {
            $res['message'] = 'Kode template gaji is required!';
            return $this->jsonFalse($res);
        }

        $template_gaji = TemplateGajiModel::with('detail.komponen_gaji')->where('kode', $kode_template_gaji)->first();
        if (!$template_gaji) {
            $res['message'] = 'Template gaji not found';
            return $this->jsonFalse($res);
        }

        $data = $template_gaji->detail->map(function ($detail) {
            return [
                "id" => $detail->id,
                "kode_komponen_gaji" => $detail->kode_komponen_gaji,
                "nama_komponen_gaji" => $detail->komponen_gaji?->nama,
                "iod" => $detail->komponen_gaji?->iod,
                "tipe_pembayaran" => $detail->komponen_gaji?->tipe_pembayaran,
                "type" => $detail->komponen_gaji?->type,
                "metode" => $detail->komponen_gaji?->metode,
                "kode_grup_komponen_gaji" => $detail->komponen_gaji?->kode_grup_komponen_gaji,
                "take_home_pay" => $detail->komponen_gaji?->take_home_pay,
                "formula" => $detail->formula,
                "aktif" => $detail->komponen_gaji?->aktif,
            ];
        })->values();

        $res["kode_template_gaji"] = $template_gaji->kode;
        $res["nama_template_gaji"] = $template_gaji->nama;
        $res["data"] = $data;
        return $this->jsonTrue($res);
    }

    ## Salary component of a template gaji for an employee
    ## Returned: Individual, Editable and Tunjangan Prestasi components, plus every salary by criteria component, whatever its type.
    ## Salary by criteria = the component has an active mst_kriteria_gaji header valid on tanggal (the table decides, not the component type)
    ## upah starts from 0, or the upah from mst_kriteria_gaji_detail when it has a matched salary criteria
    ## Employee criteria is sent with the key of the header's input_referensi, e.g. kode_lokasi=SS37&kode_tipe_karyawan=PMN
    public function get_template_gaji_komponen(Request $request)
    {
        $input = $request->all();

        $kode_template_gaji = $input['kode_template_gaji'] ?? '';
        if ($kode_template_gaji === '') {
            $res['message'] = 'Kode template gaji is required!';
            return $this->jsonFalse($res);
        }

        $template_gaji = TemplateGajiModel::with('detail.komponen_gaji')->where('kode', $kode_template_gaji)->first();
        if (!$template_gaji) {
            $res['message'] = 'Template gaji not found';
            return $this->jsonFalse($res);
        }

        ## Only salary criteria valid on tanggal (e.g. the salary's effective date), today when it's not sent
        $tanggal = is_scalar($input['tanggal'] ?? null) ? (string) $input['tanggal'] : null;

        ## Individual, Editable and Tunjangan Prestasi by type; salary by criteria by mst_kriteria_gaji
        $kode_kriteria = KriteriaGajiModel::kode_berlaku($template_gaji->detail->pluck('kode_komponen_gaji')->all(), $tanggal);
        $template_detail = $template_gaji->detail->filter(function ($detail) use ($kode_kriteria) {
            return in_array($detail->komponen_gaji?->type, ['Individual', 'Editable', 'Tunjangan Prestasi'], true)
                || in_array($detail->kode_komponen_gaji, $kode_kriteria, true);
        });

        ## A komponen can have more than one matched criteria, every match is returned as its own row
        $upah_by_kriteria = collect(KriteriaGajiModel::upah_by_kriteria($template_detail->pluck('kode_komponen_gaji')->toArray(), $input, $tanggal))
            ->groupBy('kode_komponen_gaji');

        $data = [];
        foreach ($template_detail as $detail) {
            $kode_komponen_gaji = $detail->kode_komponen_gaji;

            $is_kriteria = in_array($kode_komponen_gaji, $kode_kriteria, true);

            if ($upah_by_kriteria->has($kode_komponen_gaji)) {
                foreach ($upah_by_kriteria[$kode_komponen_gaji] as $kriteria) {
                    $data[] = [
                        "kode_komponen_gaji" => $kode_komponen_gaji,
                        "nama_komponen_gaji" => $detail->komponen_gaji->nama,
                        "type" => $detail->komponen_gaji->type,
                        "is_kriteria" => $is_kriteria,
                        "upah" => $kriteria["upah"],
                    ];
                }
            } else {
                $data[] = [
                    "kode_komponen_gaji" => $kode_komponen_gaji,
                    "nama_komponen_gaji" => $detail->komponen_gaji->nama,
                    "type" => $detail->komponen_gaji->type,
                    "is_kriteria" => $is_kriteria,
                    "upah" => 0,
                ];
            }
        }

        ## Sorted ascending by kode komponen gaji
        $res["data"] = collect($data)->sortBy('kode_komponen_gaji', SORT_NATURAL)->values()->all();
        return $this->jsonTrue($res);
    }

    public function get_tipe_pinjaman(Request $request)
    {
        $input = $request->all();

        $data = TipePinjamanModel::when(isset($input["text"]), function ($query) use ($input) {
            $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
        })->when(isset($input["aktif"]) && $input["aktif"] !== '', function ($query) use ($input) {
            $query->where('aktif', $input["aktif"]);
        })->paginate($input["limit"] ?? 10);

        $data->setCollection(
            $data->getCollection()->map(function ($item) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "kode" => $item->kode,
                    "nama" => $item->nama,
                    "kode_grup_tipe_pinjaman" => $item->kode_grup_tipe_pinjaman,
                    "subsidi_perusahaan" => $item->subsidi_perusahaan,
                    "porsi_karyawan" => $item->porsi_karyawan,
                    "aktif" => $item->aktif,
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## Bonus / allowance groups (mst_grup_tunjangan) with their setting (mst_tunjangan). Filters: id, text (nama), aktif, limit.
    ## aktif = 1 also returns groups whose aktif is empty: those rows were seeded before the column was filled, insert sets 1 by default
    public function get_grup_tunjangan(Request $request): void
    {
        $input = $request->all();

        /** @var mixed $aktif */
        $aktif = $input["aktif"] ?? '';
        $text = is_scalar($input["text"] ?? null) ? trim((string) $input["text"]) : '';

        $data = GrupTunjanganModel::with('tunjangan')
            ->when(is_scalar($input["id"] ?? null) && (string) $input["id"] !== '', function ($query) use ($input) {
                $query->where('id', $input["id"]);
            })->when($text !== '', function ($query) use ($text) {
                $query->where('nama', 'LIKE', '%' . $text . '%');
            })->when((string) $aktif === '1', function ($query) {
                $query->where(function ($query) {
                    $query->where('aktif', 1)->orWhereNull('aktif');
                });
            })->when((string) $aktif === '0', function ($query) {
                $query->where('aktif', 0);
            })->orderBy('nama')->paginate((int) ($input["limit"] ?? 10));

        $data->setCollection(
            $data->getCollection()->map(function (GrupTunjanganModel $item): array {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');

                return [
                    "id" => $item->id,
                    "nama" => $item->nama,
                    "aktif" => $item->aktif ?? 1,
                    "hari_ketersediaan" => $item->tunjangan?->hari_ketersediaan,
                    "maksimum_hari_terminasi" => $item->tunjangan?->maksimum_hari_terminasi,
                    "acuan_tanggal_tunjangan" => $item->tunjangan?->acuan_tanggal_tunjangan,
                    "created_at" => $createdRaw && $createdRaw != '0000-00-00 00:00:00' ? Carbon::parse($createdRaw)->format('Y-m-d H:i:s') : null,
                    "updated_at" => $updatedRaw && $updatedRaw != '0000-00-00 00:00:00' ? Carbon::parse($updatedRaw)->format('Y-m-d H:i:s') : null,
                    "created_by" => $item->created_by,
                    "updated_by" => $item->updated_by,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function loan_template()
    {
        $spreadsheet = new Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Loan');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'tanggal_diserahkan dan tanggal_efektif harus diisi dengan format YYYY-MM-DD dengan tipe cell text');
        $sheet->setCellValue('A3', 'Isi salah satu saja: tenor atau max_amount (cicilan maksimal per bulan), tidak boleh keduanya');

        $sheet->getStyle('A1:A3')->applyFromArray([
            'font' => [
                'bold' => true
            ]
        ]);

        $row = [
            "nik",
            "tanggal_diserahkan",
            "kode_tipe_pinjaman",
            "harga",
            "tenor",
            "max_amount",
            "tanggal_efektif",
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col . '4', $r);
            $sheet->getStyle($col . '4')->applyFromArray([
                'font' => [
                    'bold' => true
                ]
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

        $res["file"] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    public function save_loan(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $filedata = base64_decode($input["file"]);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Loan');

        $data = $sheet->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $template = [
            "nik",
            "tanggal_diserahkan",
            "kode_tipe_pinjaman",
            "harga",
            "tenor",
            "max_amount",
            "tanggal_efektif",
        ];

        ## Old template (without max_amount) is still accepted
        $template_old = array_values(array_diff($template, ["max_amount"]));

        if ($headers != $template && $headers != $template_old) {
            $res["message"] = "Template is not valid";
            $this->jsonFalse($res);
        } else {

            try {
                DB::beginTransaction();

                foreach ($data as $index => $row) {
                    ## Skip empty rows at the end of the sheet
                    if (count(array_filter($row, fn($cell) => $cell !== null && trim((string)$cell) !== '')) == 0) {
                        continue;
                    }

                    $row = array_combine((array) $headers, $row);

                    if (isset($row["nik"])) {
                        $biodata = BiodataModel::with([
                            "riwayat_detail_perusahaan_first",
                            "riwayat_posisi_first",
                            "riwayat_tingkat_jabatan_first",
                            "riwayat_tipe_karyawan_first",
                            "riwayat_detail_perusahaan",
                            "riwayat_posisi",
                            "riwayat_tingkat_jabatan",
                            "riwayat_tipe_karyawan",
                        ])->where('nik', $row["nik"])->first();
                        if (!isset($biodata)) {
                            DB::rollBack();
                            $res["message"] = "Biodata is not valid in row " . $index + 5;
                            $this->jsonFalse($res);
                        }

                        if (!isset($biodata->riwayat_detail_perusahaan) || !isset($biodata->riwayat_posisi) || !isset($biodata->riwayat_tingkat_jabatan) || !isset($biodata->riwayat_tipe_karyawan)) {
                            DB::rollBack();
                            $res["message"] = "Employee has no active company / position / job level / employee type in row " . $index + 5;
                            $this->jsonFalse($res);
                        }
                    } else {
                        DB::rollBack();
                        $res["message"] = "NIK must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["tanggal_diserahkan"])) {
                        $d = $this->normalizeDate($row["tanggal_diserahkan"], $date_reason);
                        if ($d === false) {
                            DB::rollBack();
                            $res["message"] = "Apply date is not valid in row " . $index + 5 . ": " . $date_reason;
                            $this->jsonFalse($res);
                        } else {
                            $row["tanggal_diserahkan"] = $d;
                        }
                    }

                    if (isset($row["kode_tipe_pinjaman"])) {
                        $loan_type = TipePinjamanModel::where('kode', $row["kode_tipe_pinjaman"])->first();
                        if (!isset($loan_type)) {
                            DB::rollBack();
                            $res["message"] = "Loan type is not valid in row " . $index + 5;
                            $this->jsonFalse($res);
                        }
                    } else {
                        DB::rollBack();
                        $res["message"] = "Loan type must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["tanggal_efektif"])) {
                        $d = $this->normalizeDate($row["tanggal_efektif"], $date_reason);
                        if ($d === false) {
                            DB::rollBack();
                            $res["message"] = "Effective date is not valid in row " . $index + 5 . ": " . $date_reason;
                            $this->jsonFalse($res);
                        } else {
                            $row["tanggal_efektif"] = $d;
                        }

                        if (isset($biodata)) {
                            $lowest = collect([
                                $biodata->riwayat_detail_perusahaan_first->tanggal_awal,
                                $biodata->riwayat_posisi_first->tanggal_awal,
                                $biodata->riwayat_tingkat_jabatan_first->tanggal_awal,
                                $biodata->riwayat_tipe_karyawan_first->tanggal_awal,
                            ])
                                ->filter() // remove null values
                                ->map(fn($date) => Carbon::parse($date))
                                ->min();

                            $tanggal_bergabung = $lowest->copy();
                            $tanggal_efektif = Carbon::parse($row["tanggal_efektif"]);

                            if ($tanggal_bergabung->gt($tanggal_efektif)) {
                                DB::rollback();
                                // Log::info('gagal validasi tanggal efektif', [
                                //     'row'            => $index + 5,
                                //     'nik'            => $row["nik"] ?? null,
                                //     'nama'           => $biodata->nama ?? null,
                                //     'raw_excel'      => $row["tanggal_efektif"],
                                //     'efektif_parsed' => $tanggal_efektif->toDateTimeString(),
                                //     'join_parsed'    => $tanggal_bergabung->toDateTimeString(),
                                //     'semua_awal'     => [
                                //         'detail_perusahaan' => $biodata->riwayat_detail_perusahaan_first->tanggal_awal ?? null,
                                //         'posisi'            => $biodata->riwayat_posisi_first->tanggal_awal ?? null,
                                //         'tingkat_jabatan'   => $biodata->riwayat_tingkat_jabatan_first->tanggal_awal ?? null,
                                //         'tipe_karyawan'     => $biodata->riwayat_tipe_karyawan_first->tanggal_awal ?? null,
                                //     ],
                                // ]);

                                $res["message"] = "Effective date must be after join date in row " . $index + 5;
                                $this->jsonFalse($res);
                            }
                        }
                    } else {
                        DB::rollBack();
                        $res["message"] = "Effective date must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (!isset($row["harga"]) || !is_numeric($row["harga"]) || $row["harga"] <= 0) {
                        DB::rollback();
                        $res["message"] = "Inputted loan for " . $row["nik"] . " must be a number more than 0 in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    ## Only one of tenor or max_amount (monthly installment cap) is inputted
                    ## With max_amount the tenor is ceil(harga / max_amount)
                    $tenor = isset($row["tenor"]) && trim((string)$row["tenor"]) !== '' ? $row["tenor"] : null;
                    $max_amount = isset($row["max_amount"]) && trim((string)$row["max_amount"]) !== '' ? $row["max_amount"] : null;

                    if (!isset($tenor) && !isset($max_amount)) {
                        DB::rollBack();
                        $res["message"] = "Tenor or max amount must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($tenor) && isset($max_amount)) {
                        DB::rollBack();
                        $res["message"] = "Only one of tenor or max amount can be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($tenor) && (!preg_match('/^\d+$/', (string)$tenor) || (int)$tenor <= 0)) {
                        DB::rollBack();
                        $res["message"] = "Tenor must be a whole number more than 0 in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($max_amount)) {
                        if (!is_numeric($max_amount) || (float)$max_amount <= 0) {
                            DB::rollBack();
                            $res["message"] = "Max amount must be more than 0 in row " . $index + 5;
                            $this->jsonFalse($res);
                        }

                        $tenor = (int)ceil((float)$row["harga"] / (float)$max_amount);
                    }

                    $row["tenor"] = (int)$tenor;
                    $row["max_amount"] = $max_amount;

                    $start_date = Carbon::parse($row["tanggal_efektif"]);
                    $end_date = $start_date->copy()->addMonths((int) $row["tenor"]);

                    ## A canceled loan does not block a new one
                    $trn_pinjaman = TrnPinjamanModel::where('nik', $row["nik"])->where('kode_tipe_pinjaman', $row["kode_tipe_pinjaman"])->whereNull('canceled_at')->get();

                    // The new loan's months intersect an existing loan of the same type (ended early when eliminated).
                    $overlap = $trn_pinjaman->contains(function ($pinjaman) use ($start_date, $end_date) {
                        $existingStart = Carbon::parse($pinjaman->tanggal_efektif);
                        $existingEnd = $existingStart->copy()->addMonths((int)$pinjaman->tenor);
                        if (isset($pinjaman->tanggal_eliminasi) && Carbon::parse($pinjaman->tanggal_eliminasi)->lt($existingEnd)) {
                            $existingEnd = Carbon::parse($pinjaman->tanggal_eliminasi);
                        }

                        return $existingStart->lt($end_date) && $start_date->lt($existingEnd);
                    });

                    if ($overlap) {
                        DB::rollBack();
                        $res["message"] = "Loan has been inserted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    $duplicate_loan = TrnPinjamanModel::where('nik', $row["nik"])->where('kode_tipe_pinjaman', $row["kode_tipe_pinjaman"])->whereNull('canceled_at')
                    ->where('tanggal_efektif', $row["tanggal_efektif"])->where('harga', $row["harga"])->first();

                    if (isset($duplicate_loan)) {
                        DB::rollback();
                        $res["message"] = "Duplicate loan " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    ## A loan cannot start in a month whose salary is already posted
                    if (TrnGajiFinalModel::sudahDiposting($row["nik"], $row["tanggal_efektif"])) {
                        DB::rollBack();
                        $res["message"] = "Salary for this period has been processed in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    $trn_pinjaman = new TrnPinjamanModel();
                    $trn_pinjaman->nomor_pinjaman = $this->generate_nomor_pinjaman($row["tanggal_diserahkan"] ?? $row["tanggal_efektif"]);
                    $trn_pinjaman->nik = $row["nik"];
                    $trn_pinjaman->tanggal_diserahkan = $row["tanggal_diserahkan"];
                    $trn_pinjaman->kode_tipe_pinjaman = $row["kode_tipe_pinjaman"];
                    $trn_pinjaman->harga = $row["harga"];
                    $trn_pinjaman->tenor = $row["tenor"];
                    $trn_pinjaman->max_amount = $row["max_amount"];
                    $trn_pinjaman->tanggal_efektif = $row["tanggal_efektif"];
                    $trn_pinjaman->id_detail_perusahaan = $biodata->riwayat_detail_perusahaan->id_detail_perusahaan;
                    $trn_pinjaman->id_posisi = $biodata->riwayat_posisi->id_posisi;
                    $trn_pinjaman->kode_tingkat_jabatan = $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan;
                    $trn_pinjaman->kode_tipe_karyawan = $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan;
                    $trn_pinjaman->created_by = $nik;
                    $trn_pinjaman->updated_by = $nik;
                    $trn_pinjaman->save();

                    ## Installments (trn_pinjaman_detail) are generated in approve_loan
                }

                DB::commit();
            } catch (Throwable $e) {
                Log::error($e);
                DB::rollBack();
                $res["message"] = "There is an error saving loan";
                $this->jsonFalse($res);
            }
        }

        $res["message"] = "Sucessfully save loan";
        $this->jsonTrue($res);
    }

    public function save_loan_form(Request $request)
    {
        $input = $request->all();
        unset($input['id']);

        $nik_karyawan = $input['nik'] ?? '';
        $kode_tipe_pinjaman = $input['kode_tipe_pinjaman'] ?? '';
        $harga = $input['harga'] ?? '';
        $tenor = $input['tenor'] ?? '';
        $max_amount = $input['max_amount'] ?? '';

        $error = [];
        $biodata = null;

        if ($nik_karyawan === '') {
            $error[] = "NIK must be inputted";
        } else {
            $biodata = BiodataModel::with([
                "riwayat_detail_perusahaan_first",
                "riwayat_posisi_first",
                "riwayat_tingkat_jabatan_first",
                "riwayat_tipe_karyawan_first",
                "riwayat_detail_perusahaan",
                "riwayat_posisi",
                "riwayat_tingkat_jabatan",
                "riwayat_tipe_karyawan",
            ])->where('nik', $nik_karyawan)->first();
            if (!isset($biodata)) {
                $error[] = "Biodata is not valid";
            } else if (!isset($biodata->riwayat_detail_perusahaan) || !isset($biodata->riwayat_posisi) || !isset($biodata->riwayat_tingkat_jabatan) || !isset($biodata->riwayat_tipe_karyawan)) {
                $error[] = "Employee has no active company / position / job level / employee type";
            }
        }

        foreach (['tanggal_diserahkan' => 'Apply date', 'tanggal_efektif' => 'Effective date'] as $key => $label) {
            $value = $input[$key] ?? '';
            if ($value === '' || $value === null) {
                $error[] = $label . " must be inputted";
            } else {
                $date = $this->normalizeDate($value, $date_reason);
                if ($date === false) {
                    $error[] = $label . " has wrong format: " . $date_reason;
                } else {
                    $input[$key] = $date;
                }
            }
        }

        if ($kode_tipe_pinjaman === '') {
            $error[] = "Loan type must be inputted";
        } else if (!TipePinjamanModel::where('kode', $kode_tipe_pinjaman)->exists()) {
            $error[] = "Loan type is not valid";
        }

        if ($harga === '' || $harga === null) {
            $error[] = "Loan amount must be inputted";
        } else if (!is_numeric($harga) || (float)$harga <= 0) {
            $error[] = "Loan amount must be more than 0";
        }

        ## Only one of tenor or max_amount (monthly installment cap) is inputted, same as save_loan
        ## With max_amount the tenor is ceil(harga / max_amount), so the overlap check and payroll can keep using tenor
        $has_tenor = !($tenor === '' || $tenor === null);
        $has_max_amount = !($max_amount === '' || $max_amount === null);

        if (!$has_tenor && !$has_max_amount) {
            $error[] = "Tenor or max amount must be inputted";
        } else if ($has_tenor && $has_max_amount) {
            $error[] = "Only one of tenor or max amount can be inputted";
        }

        if ($has_tenor && (!preg_match('/^\d+$/', (string)$tenor) || (int)$tenor <= 0)) {
            $error[] = "Tenor must be a whole number more than 0";
        }

        if ($has_max_amount && (!is_numeric($max_amount) || (float)$max_amount <= 0)) {
            $error[] = "Max amount must be more than 0";
        }

        if (count($error) == 0 && $has_max_amount) {
            $tenor = (int)ceil((float)$harga / (float)$max_amount);
        }

        $input['tenor'] = $has_tenor || $has_max_amount ? $tenor : null;
        $input['max_amount'] = $has_max_amount ? $max_amount : null;

        if (count($error) == 0) {
            $tanggal_efektif = Carbon::parse($input['tanggal_efektif']);

            // Same join date check as save_loan: the earliest start of the employee's history rows.
            $tanggal_bergabung = collect([
                $biodata->riwayat_detail_perusahaan_first->tanggal_awal ?? null,
                $biodata->riwayat_posisi_first->tanggal_awal ?? null,
                $biodata->riwayat_tingkat_jabatan_first->tanggal_awal ?? null,
                $biodata->riwayat_tipe_karyawan_first->tanggal_awal ?? null,
            ])->filter()->map(fn($date) => Carbon::parse($date))->min();

            if (isset($tanggal_bergabung) && $tanggal_bergabung->gt($tanggal_efektif)) {
                $error[] = "Effective date must be after join date";
            }

            // A loan cannot start in a month whose salary is already posted
            if (TrnGajiFinalModel::sudahDiposting($nik_karyawan, $input['tanggal_efektif'])) {
                $error[] = "Salary for this period has been processed";
            }

            // Overlap: the new loan's months intersect an existing loan of the same type (ended early when eliminated).
            $start_date = $tanggal_efektif->copy();
            $end_date = $tanggal_efektif->copy()->addMonths((int)$tenor);

            // A canceled loan does not block a new one
            $overlap = TrnPinjamanModel::where('nik', $nik_karyawan)->where('kode_tipe_pinjaman', $kode_tipe_pinjaman)->whereNull('canceled_at')->get()->contains(function ($pinjaman) use ($start_date, $end_date) {
                $existing_start = Carbon::parse($pinjaman->tanggal_efektif);
                $existing_end = $existing_start->copy()->addMonths((int)$pinjaman->tenor);
                if (isset($pinjaman->tanggal_eliminasi) && Carbon::parse($pinjaman->tanggal_eliminasi)->lt($existing_end)) {
                    $existing_end = Carbon::parse($pinjaman->tanggal_eliminasi);
                }

                return $existing_start->lt($end_date) && $start_date->lt($existing_end);
            });

            if (TrnPinjamanModel::where('nik', $nik_karyawan)->where('kode_tipe_pinjaman', $kode_tipe_pinjaman)->whereNull('canceled_at')->where('tanggal_efektif', $input['tanggal_efektif'])->where('harga', $harga)->exists()) {
                $error[] = "Duplicate loan";
            } else if ($overlap) {
                $error[] = "Employee already has a " . $kode_tipe_pinjaman . " loan in this period";
            }
        }

        if (count($error) > 0) {
            $res['message'] = "Loan data is not valid";
            $res['error'] = $error;
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        try {
            DB::beginTransaction();

            $model = new TrnPinjamanModel();

            foreach ($input as $key => $value) {
                $model->{$key} = $value;
            }

            $model->nomor_pinjaman = $this->generate_nomor_pinjaman($input['tanggal_diserahkan']);
            $model->id_detail_perusahaan = $biodata->riwayat_detail_perusahaan->id_detail_perusahaan;
            $model->id_posisi = $biodata->riwayat_posisi->id_posisi;
            $model->kode_tingkat_jabatan = $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan;
            $model->kode_tipe_karyawan = $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan;
            $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $model->created_by = $nik;
            $model->updated_by = $nik;
            $model->save();

            ## Installments (trn_pinjaman_detail) are generated in approve_loan

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res['message'] = "There is an error saving loan";
            return $this->jsonFalse($res);
        }

        $res['message'] = 'Loan created successfully';
        return $this->jsonTrue($res);
    }

    ## The status filter of the loan lists as a clean list: Open, Ongoing, Complete (or Completed), Eliminated, Canceled
    ## It can be one value, a list (status[]=Open&status[]=Ongoing) or comma separated (Open,Ongoing), in any letter case
    ## Empty, "All" and unknown values are dropped, so an empty list means all
    private function loan_status_filter(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', (string)$value);
        $statuses = [];

        foreach ($values as $status) {
            $status = ucfirst(strtolower(trim((string)$status)));
            if ($status === "Completed") {
                $status = "Complete";
            }
            if (in_array($status, ["Open", "Ongoing", "Complete", "Eliminated", "Canceled"])) {
                $statuses[] = $status;
            }
        }

        return array_values(array_unique($statuses));
    }

    ## An empty periode means no period filter; otherwise it must be a real month in YYYY-MM
    private function loan_periode_valid(string $periode): bool
    {
        if ($periode === '') {
            return true;
        }

        $d = \DateTime::createFromFormat('!Y-m', $periode);

        return $d !== false && $d->format('Y-m') == $periode;
    }

    ## Query scope for the loan date (tanggal_diserahkan, or tanggal_efektif when that is empty) inside the month of periode
    ## An empty periode adds no condition. Validate it with loan_periode_valid first
    private function loan_in_periode(string $periode): \Closure
    {
        return function ($query) use ($periode) {
            $query->when($periode !== '', function ($query) use ($periode) {
                $query->whereRaw('COALESCE(tanggal_diserahkan, tanggal_efektif) BETWEEN ? AND ?', [$periode . '-01', Carbon::parse($periode . '-01')->endOfMonth()->format('Y-m-d')]);
            });
        };
    }

    public function get_loan(Request $request)
    {
        $input = $request->all();

        $statuses = $this->loan_status_filter($input["status"] ?? '');

        ## periode is YYYY-MM and filters on the loan date (tanggal_diserahkan, or tanggal_efektif when that is empty)
        $periode = trim((string)($input["periode"] ?? ''));
        if (!$this->loan_periode_valid($periode)) {
            $res["message"] = "Periode has wrong format";
            return $this->jsonFalse($res);
        }

        ## Applied to every loan query, so the totals, the status and the filter only count the loans of the period
        $inPeriod = $this->loan_in_periode($periode);

        ## Same order as the status label below: Eliminated, then Open, then Ongoing, then Completed
        ## Canceled loans do not count for those statuses; an employee whose loans are all canceled is Canceled
        ## With more than one status an employee matches when it matches any of them
        $filterByStatus = function ($query) use ($statuses, $inPeriod) {
            $live = function ($q) use ($inPeriod) {
                $q->tap($inPeriod)->whereNull('canceled_at');
            };
            $eliminated = function ($q) use ($live) {
                $q->tap($live)->whereNotNull('eliminated_at');
            };
            $open = function ($q) use ($live) {
                $q->tap($live)->whereNull('eliminated_at')->whereNull('approved_at')->whereNull('rejected_at');
            };
            $unpaid = function ($q) use ($live) {
                $q->tap($live)->whereHas('detail', function ($q) {
                    $q->whereNull('tanggal_bayar');
                });
            };

            if (count($statuses) == 0) {
                return;
            }

            $query->where(function ($query) use ($statuses, $inPeriod, $live, $eliminated, $open, $unpaid) {
                foreach ($statuses as $status) {
                    $query->orWhere(function ($query) use ($status, $inPeriod, $live, $eliminated, $open, $unpaid) {
                        switch ($status) {
                            case "Canceled":
                                $query->whereHas('pinjaman', $inPeriod)->whereDoesntHave('pinjaman', $live);
                                break;
                            case "Eliminated":
                                $query->whereHas('pinjaman', $eliminated);
                                break;
                            case "Open":
                                $query->whereDoesntHave('pinjaman', $eliminated)->whereHas('pinjaman', $open);
                                break;
                            case "Complete":
                                $query->whereHas('pinjaman', $live)->whereDoesntHave('pinjaman', $eliminated)->whereDoesntHave('pinjaman', $open)->whereDoesntHave('pinjaman', $unpaid);
                                break;
                            case "Ongoing":
                                $query->whereDoesntHave('pinjaman', $eliminated)->whereDoesntHave('pinjaman', $open)->whereHas('pinjaman', $unpaid);
                                break;
                        }
                    });
                }
            });
        };

        ## Header rows are employees, so sort them by their most recent loan
        $pinjamanTable = (new TrnPinjamanModel())->getTable();
        $biodataTable = (new BiodataModel())->getTable();
        $latestLoan = TrnPinjamanModel::selectRaw('MAX(created_at)')->whereColumn($pinjamanTable . '.nik', $biodataTable . '.nik');

        ## Searching an employee by nik / nama lists employees without loans too, unless a filter is set
        $searchEmployee = isset($input["nik"]) || isset($input["nama"]);

        $data = BiodataModel::with([
            'pinjaman' => function ($query) use ($inPeriod) {
                $query->tap($inPeriod)->with('detail');
            }
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where("nik", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
            });
        })->when(!$searchEmployee || $periode !== '' || count($statuses) > 0, function ($query) use ($inPeriod) {
            $query->whereHas('pinjaman', $inPeriod);
        })->tap($filterByStatus)->orderByDesc($latestLoan)->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {

                $status = null;

                ## Canceled loans are history: they are not counted in the total or the status
                $pinjaman = $item->pinjaman->whereNull('canceled_at');

                if ($item->pinjaman->isNotEmpty() && $pinjaman->isEmpty()) {
                    $status = "Canceled";
                }
                elseif ($pinjaman->isNotEmpty()) {
                    $hasUnpaid = $pinjaman->flatMap(function ($p) {
                        return $p->detail;
                    })->contains(function ($d) {
                        return is_null($d->tanggal_bayar);
                    });

                    if ($pinjaman->contains(function ($p) {
                        return isset($p->eliminated_at);
                    })) {
                        $status = "Eliminated";
                    }
                    elseif ($pinjaman->contains(function ($p) {
                        return !isset($p->approved_at) && !isset($p->rejected_at);
                    })) {
                        $status = "Open";
                    }
                    elseif ($hasUnpaid) {
                        $status = "Ongoing";
                    }
                    else {
                        $status = "Completed";
                    }
                }

                return [
                    "nik" => $item->nik,
                    "nama" => $item->nama,
                    "total_harga" => $pinjaman->sum('harga'),
                    "status" => $status,
                    "created_at" => isset($item->created_at) ? Carbon::parse($item->created_at)->format("Y-m-d") : null,
                    "updated_at" => isset($item->updated_at) ? Carbon::parse($item->updated_at)->format("Y-m-d") : null,
                    "created_by" => $item->created_by,
                    "updated_by" => $item->updated_by
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_loan_sub_header(Request $request)
    {
        $input = $request->all();

        $statuses = $this->loan_status_filter($input["status"] ?? '');

        ## Same periode rule as get_loan; without periode every loan of the employee is returned
        $periode = trim((string)($input["periode"] ?? ''));
        if (!$this->loan_periode_valid($periode)) {
            $res["message"] = "Periode has wrong format";
            return $this->jsonFalse($res);
        }

        $data = TrnPinjamanModel::with([
            'biodata',
            'detail' => function ($query) {
                $query->orderBy('periode_pembayaran', 'asc')->with([
                    'detail_perusahaan.perusahaan',
                    'trn_posisi.posisi',
                    'tipe_karyawan'
                ]);
            },
            'tipe_pinjaman',
            'trn_detail_perusahaan.perusahaan',
            'trn_posisi.posisi',
            'tipe_karyawan'
        ])->where('nik', $input["nik"])->tap($this->loan_in_periode($periode))->when(count($statuses) > 0, function ($query) use ($statuses) {
            ## A loan matches when it matches any of the statuses
            $query->where(function ($query) use ($statuses) {
                foreach ($statuses as $status) {
                    $query->orWhere(function ($query) use ($status) {
                        switch ($status) {
                            case "Canceled":
                                $query->whereNotNull('canceled_at');
                                break;
                            case "Eliminated":
                                $query->whereNotNull('eliminated_at');
                                break;
                            case "Open":
                                $query->whereNull('canceled_at')->whereNull('eliminated_at')->whereNull('approved_at')->whereNull('rejected_at');
                                break;
                            case "Complete":
                                $query->whereNull('eliminated_at')
                                    ->where(function ($q) {
                                        $q->whereNotNull('approved_at')->orWhereNotNull('rejected_at');
                                    })
                                    ->whereDoesntHave('detail', function ($q) {
                                        $q->whereNull('tanggal_bayar');
                                    });
                                break;
                            case "Ongoing":
                                $query->whereNull('eliminated_at')
                                    ->where(function ($q) {
                                        $q->whereNotNull('approved_at')->orWhereNotNull('rejected_at');
                                    })
                                    ->whereHas('detail', function ($q) {
                                        $q->whereNull('tanggal_bayar');
                                    });
                                break;
                        }
                    });
                }
            });
        })->orderBy('created_at', 'desc')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {

                $detail_not_paid = $item->detail->whereNull('tanggal_bayar');

                $status = "Ongoing";

                if (isset($item->canceled_at)) {
                    $status = "Canceled";
                }
                elseif (isset($item->eliminated_at)) {
                    $status = "Eliminated";
                }
                elseif (!isset($item->approved_at) && !isset($item->rejected_at)) {
                    $status = "Open";
                }
                elseif (count($detail_not_paid) == 0) {
                    $status = "Completed";
                }

                ## Eliminated loan: only the installments the elimination really removed. Other loans: what is still unpaid
                $remainder_upah = isset($item->eliminated_at)
                    ? $item->detail->filter(fn($detail) => $this->loan_detail_eliminated($item, $detail))->sum('harga')
                    : $detail_not_paid->sum('harga');

                ## An open loan has no saved installments yet (they are created on approval), so show the calculated ones
                $is_preview = $status == "Open" && $item->detail->isEmpty();

                $detail_rows = $item->detail->map(function ($detail) use ($item) {
                    return [
                        "id" => $detail->id,
                        "periode_bayar" => $detail->periode_pembayaran,
                        "harga" => $detail->harga,
                        "kode_perusahaan" => $detail->detail_perusahaan?->perusahaan?->kode,
                        "nama_perusahaan" => $detail->detail_perusahaan?->perusahaan?->nama,
                        "kode_posisi" => $detail->trn_posisi?->posisi?->kode,
                        "nama_posisi" => $detail->trn_posisi?->posisi?->nama,
                        "kode_tingkat_jabatan" => $detail->kode_tingkat_jabatan,
                        "nama_tipe_karyawan" => $detail->tipe_karyawan?->nama,
                        "status" => $detail->tanggal_bayar !== null ? "Paid" : ($this->loan_detail_eliminated($item, $detail) ? "Eliminated" : "Unpaid")
                    ];
                });

                if ($is_preview) {
                    $detail_rows = collect($this->loan_schedule($item))->map(function ($row) {
                        return [
                            "id" => null,
                            "periode_bayar" => $row["periode_pembayaran"],
                            "harga" => $row["harga"],
                            "kode_perusahaan" => null,
                            "nama_perusahaan" => null,
                            "kode_posisi" => null,
                            "nama_posisi" => null,
                            "kode_tingkat_jabatan" => null,
                            "nama_tipe_karyawan" => null,
                            "status" => "Unpaid"
                        ];
                    });
                }

                ## Split every installment into the employee share and the company share (display only, payroll has its own calculation)
                $tipe_pinjaman = $item->tipe_pinjaman;
                $detail_rows = $detail_rows->map(function ($row) use ($tipe_pinjaman) {
                    $share = $this->loan_share((int)$row["harga"], $tipe_pinjaman);
                    $row["harga_karyawan"] = $share["karyawan"];
                    $row["harga_perusahaan"] = $share["perusahaan"];

                    return $row;
                });

                return [
                    "id" => $item->id,
                    "nomor_pinjaman" => $item->nomor_pinjaman,
                    "nik" => $item->nik,
                    "nama_lengkap" => $item->biodata->nama,
                    "tanggal_diserahkan" => $item->tanggal_diserahkan,
                    "kode_tipe_pinjaman" => $item->tipe_pinjaman->kode,
                    "nama_tipe_pinjaman" => $item->tipe_pinjaman->nama,
                    "harga" => $item->harga,
                    "tenor" => $item->tenor,
                    "max_amount" => $item->max_amount,
                    "tanggal_efektif" => $item->tanggal_efektif,
                    "kode_perusahaan" => $item->trn_detail_perusahaan->perusahaan->kode,
                    "nama_perusahaan" => $item->trn_detail_perusahaan->perusahaan->nama,
                    "kode_posisi" => $item->trn_posisi->posisi->kode,
                    "nama_posisi" => $item->trn_posisi->posisi->nama,
                    "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                    "nama_tipe_karyawan" => $item->tipe_karyawan->nama,
                    "status" => $status,
                    "tanggal_eliminasi" => $item->tanggal_eliminasi,
                    "total_eliminasi" => $remainder_upah,
                    "eliminated_reason" => $item->eliminated_reason,
                    "canceled_at" => $item->canceled_at,
                    "canceled_reason" => $item->canceled_reason,
                    "porsi_karyawan" => $tipe_pinjaman->porsi_karyawan,
                    "subsidi_perusahaan" => $tipe_pinjaman->subsidi_perusahaan,
                    "total_harga_karyawan" => $detail_rows->sum('harga_karyawan'),
                    "total_harga_perusahaan" => $detail_rows->sum('harga_perusahaan'),
                    "is_preview" => $is_preview,
                    "detail" => $detail_rows,
                    "created_at" => Carbon::parse($item->created_at)->format('Y-m-d H:i:s'),
                    "updated_at" => Carbon::parse($item->updated_at)->format('Y-m-d H:i:s'),
                    "created_by" => $item->created_by,
                    "updated_by" => $item->updated_by
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function approve_loan(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        if (isset($loan->canceled_at)) {
            $res["message"] = "Loan has been canceled";
            $this->jsonFalse($res);
        }

        if (isset($loan->rejected_at)) {
            $res["message"] = "Loan has been rejected";
            $this->jsonFalse($res);
        }

        if (isset($loan->approved_at)) {
            $res["message"] = "Loan has been approved";
            $this->jsonFalse($res);
        }

        if (empty($loan->tenor) && empty($loan->max_amount)) {
            $res["message"] = "Loan has no tenor or max amount";
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            $loan->approved_at = Carbon::now()->format('Y-m-d');
            $loan->approved_by = $nik;
            $loan->updated_at = Carbon::now()->format('Y-m-d');
            $loan->updated_by = $nik;
            $loan->save();

            ## Loans saved before installments moved here already have their detail
            if (!TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->exists()) {
                $this->generate_loan_detail($loan, $nik);
            }

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res["message"] = "There is an error approving loan";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully approve loan";
        $this->jsonTrue($res);
    }

    ## Monthly installments of a loan starting from tanggal_efektif
    ## With max_amount: max_amount every month, the last month takes the remainder (e.g. 10jt / 3jt → 3jt, 3jt, 3jt, 1jt)
    ## With tenor only: harga split evenly over tenor, the last month takes the remainder
    private function generate_loan_detail($loan, $nik)
    {
        foreach ($this->loan_schedule($loan) as $row) {
            $detail = new TrnPinjamanDetailModel();
            $detail->periode_pembayaran = $row["periode_pembayaran"];
            $detail->id_trn_pinjaman = $loan->id;
            $detail->harga = $row["harga"];
            $detail->created_at = Carbon::now()->format('Y-m-d H:i:s');
            $detail->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $detail->created_by = $nik;
            $detail->updated_by = $nik;
            $detail->save();
        }
    }

    ## Next loan number, e.g. "2026/11/LOAN/00001" (year/month of the date, 5 digits)
    ## No company initial: trn_pinjaman.nomor_pinjaman is varchar(20) and a longer number is cut off silently
    ## Call inside a DB transaction: lockForUpdate holds the last row so two saves do not get the same number
    private function generate_nomor_pinjaman(string $tanggal): string
    {
        $header = Carbon::parse($tanggal)->format('Y/m') . '/LOAN/';

        /** @var ?TrnPinjamanModel $last */
        $last = TrnPinjamanModel::where('nomor_pinjaman', 'LIKE', $header . '%')->orderBy('nomor_pinjaman', 'desc')->lockForUpdate()->first();
        $next = isset($last) ? ((int)substr($last->nomor_pinjaman, strlen($header))) + 1 : 1;

        return $header . str_pad((string)$next, 5, '0', STR_PAD_LEFT);
    }

    ## Employee share and company share of an amount, by the ratio of the loan type (porsi_karyawan : subsidi_perusahaan)
    ## Same ratio as the Loan Installment and Loan Subsidy components in payroll. Whole rupiah: the company share is what is left, so the two always add up
    private function loan_share(int $harga, TipePinjamanModel $tipe_pinjaman): array
    {
        $porsi_karyawan = (float)$tipe_pinjaman->porsi_karyawan;
        $total_porsi = $porsi_karyawan + (float)$tipe_pinjaman->subsidi_perusahaan;

        $karyawan = $total_porsi > 0 ? (int)round($harga * $porsi_karyawan / $total_porsi) : $harga;

        return [
            "karyawan" => $karyawan,
            "perusahaan" => $harga - $karyawan,
        ];
    }

    ## An installment is eliminated when its loan is eliminated, it is still unpaid and its month is on or after the elimination month
    ## Paid installments stay Paid, and unpaid ones before the elimination month are still deducted
    private function loan_detail_eliminated(TrnPinjamanModel $loan, TrnPinjamanDetailModel $detail): bool
    {
        if (!isset($loan->eliminated_at) || $detail->tanggal_bayar !== null) {
            return false;
        }

        if (!isset($loan->tanggal_eliminasi)) {
            return true;
        }

        return Carbon::parse($detail->periode_pembayaran)->format('Y-m') >= Carbon::parse($loan->tanggal_eliminasi)->format('Y-m');
    }

    ## The installment schedule of a loan, calculated only (nothing is saved)
    ## Used to save the installments on approval and to preview them before that
    private function loan_schedule(TrnPinjamanModel $loan): array
    {
        $harga = (float)$loan->harga;
        $max_amount = (float)$loan->max_amount;
        $tenor = $max_amount > 0 ? (int)ceil($harga / $max_amount) : (int)$loan->tenor;

        if ($tenor <= 0) {
            return [];
        }

        $installment = $max_amount > 0 ? $max_amount : round($harga / $tenor);

        $total_harga = $harga;
        $periode_pembayaran = Carbon::parse($loan->tanggal_efektif);
        $schedule = [];

        for ($i = 0; $i < $tenor; $i++) {
            $harga_cicilan = $i == $tenor - 1 ? $total_harga : $installment;

            $schedule[] = [
                "periode_pembayaran" => $periode_pembayaran->format('Y-m-d'),
                "harga" => (int)$harga_cicilan,
            ];

            $total_harga -= $harga_cicilan;
            $periode_pembayaran->addMonth(1);
        }

        return $schedule;
    }

    public function reject_loan(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        if (isset($loan->canceled_at)) {
            $res["message"] = "Loan has been canceled";
            $this->jsonFalse($res);
        }

        if (isset($loan->approved_at)) {
            $res["message"] = "Loan has been approved";
            $this->jsonFalse($res);
        }

        if (isset($loan->rejected_at)) {
            $res["message"] = "Loan has been rejected";
            $this->jsonFalse($res);
        }

        $reason = trim((string)($input["reason"] ?? ''));
        if ($reason === '') {
            $res["message"] = "Reason is required!";
            $this->jsonFalse($res);
        }

        $loan->rejected_at = Carbon::now()->format('Y-m-d');
        $loan->rejected_by = $nik;
        $loan->rejected_reason = $reason;
        $loan->updated_at = Carbon::now()->format('Y-m-d');
        $loan->updated_by = $nik;
        $loan->save();

        $res["message"] = "Successfully reject loan";
        $this->jsonTrue($res);
    }

    public function eliminate_loan(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        if (isset($loan->canceled_at)) {
            $res["message"] = "Loan has been canceled";
            $this->jsonFalse($res);
        }

        // if (!isset($loan->approved_at)) {
        //     $res["message"] = "Loan can't be eliminated, loan has not been approved";
        //     $this->jsonFalse($res);
        // }

        // if (isset($loan->rejected_at)) {
        //     $res["message"] = "Loan has been rejected";
        //     $this->jsonFalse($res);
        // }

        $tanggal_eliminasi = $this->normalizeDate($input["tanggal_eliminasi"] ?? '', $date_reason);
        if ($tanggal_eliminasi === false) {
            $res["message"] = "Elimination date is not valid: " . $date_reason;
            $this->jsonFalse($res);
        }

        ## Installments from the month of the elimination date are eliminated, so its salary must not be posted yet
        if (TrnGajiFinalModel::sudahDiposting($loan->nik, $tanggal_eliminasi)) {
            $res["message"] = "Salary for this period has been processed";
            $this->jsonFalse($res);
        }

        $loan->tanggal_eliminasi = $tanggal_eliminasi;
        $loan->eliminated_at = Carbon::now();
        $loan->eliminated_by = $nik;
        $loan->updated_at = Carbon::now();
        $loan->updated_by = $nik;
        $loan->eliminate_reason_code = $input["eliminate_reason_code"];
        $loan->eliminated_reason = $input["reason"];
        $loan->save();

        $res["message"] = "Successfully eliminated loan";
        $this->jsonTrue($res);
    }

    ## An Open loan is not approved, rejected, eliminated or canceled. Only an Open loan can be edited, deleted or canceled
    ## Returns why the loan is not Open, or null when it is Open
    private function loan_not_open_message(TrnPinjamanModel $loan): ?string
    {
        if (isset($loan->canceled_at)) {
            return "Loan has been canceled";
        }

        if (isset($loan->eliminated_at)) {
            return "Loan has been eliminated";
        }

        if (isset($loan->approved_at)) {
            return "Loan has been approved";
        }

        if (isset($loan->rejected_at)) {
            return "Loan has been rejected";
        }

        return null;
    }

    public function delete_loan(Request $request): void
    {
        $input = $request->all();

        if (($input["id"] ?? '') === '') {
            $res["message"] = "Id is required!";
            $this->jsonFalse($res);
        }

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        $not_open = $this->loan_not_open_message($loan);
        if (isset($not_open)) {
            $res["message"] = $not_open;
            $this->jsonFalse($res);
        }

        ## An Open loan has no installments, except old ones saved before installments moved to approval; those go with it
        if (TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->whereNotNull('tanggal_bayar')->exists()) {
            $res["message"] = "Loan has paid installments";
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->delete();
            $loan->delete();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res["message"] = "There is an error deleting loan";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully delete loan";
        $this->jsonTrue($res);
    }

    public function cancel_loan(Request $request): void
    {
        $input = $request->all();
        $nik = $this->getNik($request->bearerToken());

        if (($input["id"] ?? '') === '') {
            $res["message"] = "Id is required!";
            $this->jsonFalse($res);
        }

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        $not_open = $this->loan_not_open_message($loan);
        if (isset($not_open)) {
            $res["message"] = $not_open;
            $this->jsonFalse($res);
        }

        if (TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->whereNotNull('tanggal_bayar')->exists()) {
            $res["message"] = "Loan has paid installments";
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            ## Old Open loans may still carry installments that payroll would deduct
            TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->delete();

            $loan->canceled_at = Carbon::now()->format('Y-m-d H:i:s');
            $loan->canceled_by = $nik;
            $loan->canceled_reason = trim((string)($input["canceled_reason"] ?? ''));
            $loan->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $loan->updated_by = $nik;
            $loan->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res["message"] = "There is an error canceling loan";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully cancel loan";
        $this->jsonTrue($res);
    }

    ## Takes an approved loan back to Open: the installments are deleted and approve_loan creates them again
    ## Refused once an installment is paid or the salary of the start month (or later) is posted
    public function unapprove_loan(Request $request): void
    {
        $input = $request->all();
        $nik = $this->getNik($request->bearerToken());

        if (($input["id"] ?? '') === '') {
            $res["message"] = "Id is required!";
            $this->jsonFalse($res);
        }

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        if (!isset($loan->approved_at)) {
            $res["message"] = "Loan has not been approved";
            $this->jsonFalse($res);
        }

        if (isset($loan->eliminated_at)) {
            $res["message"] = "Loan has been eliminated";
            $this->jsonFalse($res);
        }

        if (TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->whereNotNull('tanggal_bayar')->exists()) {
            $res["message"] = "Loan has paid installments";
            $this->jsonFalse($res);
        }

        if (TrnGajiFinalModel::sudahDiposting($loan->nik, $loan->tanggal_efektif)) {
            $res["message"] = "Salary for this period has been processed";
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->delete();

            $loan->approved_at = null;
            $loan->approved_by = null;
            $loan->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $loan->updated_by = $nik;
            $loan->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res["message"] = "There is an error unapproving loan";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully unapprove loan";
        $this->jsonTrue($res);
    }

    ## Edit an Open loan. The NIK is fixed; what is not sent keeps its value. Same rules as save_loan_form, except the loan itself is left out of the duplicate and overlap checks
    ## Send tenor or max_amount, not both. Neither sent keeps the current one
    public function update_loan(Request $request): void
    {
        $input = $request->all();
        $nik = $this->getNik($request->bearerToken());

        if (($input["id"] ?? '') === '') {
            $res["message"] = "Id is required!";
            $this->jsonFalse($res);
        }

        $loan = TrnPinjamanModel::where('id', $input["id"])->first();
        if (!isset($loan)) {
            $res["message"] = "Loan not found";
            $this->jsonFalse($res);
        }

        $not_open = $this->loan_not_open_message($loan);
        if (isset($not_open)) {
            $res["message"] = $not_open;
            $this->jsonFalse($res);
        }

        if (TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->whereNotNull('tanggal_bayar')->exists()) {
            $res["message"] = "Loan has paid installments";
            $this->jsonFalse($res);
        }

        $kode_tipe_pinjaman = $input["kode_tipe_pinjaman"] ?? $loan->kode_tipe_pinjaman;
        $harga = $input["harga"] ?? $loan->harga;
        $tenor = $input["tenor"] ?? '';
        $max_amount = $input["max_amount"] ?? '';

        if (($tenor === '' || $tenor === null) && ($max_amount === '' || $max_amount === null)) {
            if (isset($loan->max_amount)) {
                $max_amount = $loan->max_amount;
            } else {
                $tenor = $loan->tenor;
            }
        }

        $has_tenor = !($tenor === '' || $tenor === null);
        $has_max_amount = !($max_amount === '' || $max_amount === null);

        $error = [];

        if (!TipePinjamanModel::where('kode', $kode_tipe_pinjaman)->exists()) {
            $error[] = "Loan type is not valid";
        }

        if (!is_numeric($harga) || (float)$harga <= 0) {
            $error[] = "Loan amount must be more than 0";
        }

        if ($has_tenor && $has_max_amount) {
            $error[] = "Only one of tenor or max amount can be inputted";
        }

        if ($has_tenor && (!preg_match('/^\d+$/', (string)$tenor) || (int)$tenor <= 0)) {
            $error[] = "Tenor must be a whole number more than 0";
        }

        if ($has_max_amount && (!is_numeric($max_amount) || (float)$max_amount <= 0)) {
            $error[] = "Max amount must be more than 0";
        }

        $dates = [
            "tanggal_diserahkan" => ["Apply date", $input["tanggal_diserahkan"] ?? $loan->tanggal_diserahkan],
            "tanggal_efektif" => ["Effective date", $input["tanggal_efektif"] ?? $loan->tanggal_efektif],
        ];

        foreach ($dates as $key => [$label, $value]) {
            if ($value === '' || $value === null) {
                $error[] = $label . " must be inputted";
            } else {
                $date = $this->normalizeDate($value, $date_reason);
                if ($date === false) {
                    $error[] = $label . " has wrong format: " . $date_reason;
                } else {
                    $dates[$key] = $date;
                }
            }
        }

        if (count($error) == 0) {
            ## With max_amount the tenor is ceil(harga / max_amount), so the overlap check and payroll can keep using tenor
            if ($has_max_amount) {
                $tenor = (int)ceil((float)$harga / (float)$max_amount);
            }

            $tanggal_efektif = Carbon::parse($dates["tanggal_efektif"]);

            ## Same join date check as save_loan_form
            $biodata = BiodataModel::with([
                "riwayat_detail_perusahaan_first",
                "riwayat_posisi_first",
                "riwayat_tingkat_jabatan_first",
                "riwayat_tipe_karyawan_first",
            ])->where('nik', $loan->nik)->first();

            $tanggal_bergabung = collect([
                $biodata->riwayat_detail_perusahaan_first->tanggal_awal ?? null,
                $biodata->riwayat_posisi_first->tanggal_awal ?? null,
                $biodata->riwayat_tingkat_jabatan_first->tanggal_awal ?? null,
                $biodata->riwayat_tipe_karyawan_first->tanggal_awal ?? null,
            ])->filter()->map(fn($date) => Carbon::parse($date))->min();

            if (isset($tanggal_bergabung) && $tanggal_bergabung->gt($tanggal_efektif)) {
                $error[] = "Effective date must be after join date";
            }

            if (TrnGajiFinalModel::sudahDiposting($loan->nik, $dates["tanggal_efektif"])) {
                $error[] = "Salary for this period has been processed";
            }

            $start_date = $tanggal_efektif->copy();
            $end_date = $tanggal_efektif->copy()->addMonths((int)$tenor);

            $others = TrnPinjamanModel::where('nik', $loan->nik)->where('kode_tipe_pinjaman', $kode_tipe_pinjaman)->where('id', '!=', $loan->id)->whereNull('canceled_at');

            $overlap = (clone $others)->get()->contains(function ($pinjaman) use ($start_date, $end_date) {
                $existing_start = Carbon::parse($pinjaman->tanggal_efektif);
                $existing_end = $existing_start->copy()->addMonths((int)$pinjaman->tenor);
                if (isset($pinjaman->tanggal_eliminasi) && Carbon::parse($pinjaman->tanggal_eliminasi)->lt($existing_end)) {
                    $existing_end = Carbon::parse($pinjaman->tanggal_eliminasi);
                }

                return $existing_start->lt($end_date) && $start_date->lt($existing_end);
            });

            if ((clone $others)->where('tanggal_efektif', $dates["tanggal_efektif"])->where('harga', $harga)->exists()) {
                $error[] = "Duplicate loan";
            } else if ($overlap) {
                $error[] = "Employee already has a " . $kode_tipe_pinjaman . " loan in this period";
            }
        }

        if (count($error) > 0) {
            $res["message"] = "Loan data is not valid";
            $res["error"] = $error;
            $this->jsonFalse($res);
        }

        try {
            DB::beginTransaction();

            ## Old Open loans may still carry installments with the old amounts; approve_loan creates them again
            TrnPinjamanDetailModel::where('id_trn_pinjaman', $loan->id)->delete();

            $loan->kode_tipe_pinjaman = $kode_tipe_pinjaman;
            $loan->harga = $harga;
            $loan->tenor = $tenor;
            $loan->max_amount = $has_max_amount ? $max_amount : null;
            $loan->tanggal_diserahkan = $dates["tanggal_diserahkan"];
            $loan->tanggal_efektif = $dates["tanggal_efektif"];
            $loan->updated_at = Carbon::now()->format('Y-m-d H:i:s');
            $loan->updated_by = $nik;
            $loan->save();

            DB::commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::rollBack();
            $res["message"] = "There is an error updating loan";
            $this->jsonFalse($res);
        }

        $res["message"] = "Loan updated successfully";
        $this->jsonTrue($res);
    }

    public function get_jadwal_gaji(Request $request)
    {
        $input = $request->all();

        ## status filter: completed, eliminated or ongoing, not sent = all
        $status = strtolower(trim($input["status"] ?? ''));
        if ($status !== '' && !in_array($status, ['completed', 'eliminated', 'ongoing'])) {
            $res["message"] = "Status " . $input["status"] . " is not valid, use completed, eliminated, ongoing";
            return $this->jsonFalse($res);
        }

        $data = TrnJadwalGajiModel::with([
            'biodata',
            'detail',
            'komponen_gaji'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nomor', 'LIKE', '%' . $input["text"] . '%')->orWhereHas("biodata", function ($query) use ($input) {
                    $query->where('nik', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
                })->orWhereHas('komponen_gaji', function ($query) use ($input) {
                    $query->where('kode', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
                });
            });
        })->when($status !== '', function ($query) use ($status) {
            $this->filter_status_jadwal_gaji($query, $status);
        })->orderBy('created_at', 'desc')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {

                $is_lunas = Carbon::parse($item->tanggal_akhir)->startOfMonth()->lt(Carbon::now()->startOfMonth());

                if (isset($item->eliminated_at)) {
                    $status = "Eliminated";
                }
                else if ($is_lunas) {
                    $status = "Completed";
                }
                else {
                    $status = "Ongoing";
                }

                return [
                    "id" => $item->id,
                    "nomor" => $item->nomor,
                    "nik" => $item->nik,
                    "nama_lengkap" => $item->biodata->nama,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $item->tanggal_akhir,
                    "interval_per_periode" => $item->interval_per_periode,
                    "upah_per_periode" => $item->upah_per_periode,
                    "status" => $status,
                    "tanggal_eliminasi" => $item->tanggal_eliminasi,
                    "eliminated_reason" => $item->eliminated_reason,
                    "detail" => $item->detail->map(function ($item) {
                        return [
                            "id" => $item->id,
                            "id_trn_jadwal_gaji" => $item->id_trn_jadwal_gaji,
                            "tanggal_periode" => $item->tanggal_periode,
                            "tanggal_bayar" => $item->tanggal_bayar,
                            "upah" => $item->upah,
                            "status" => !isset($item->tanggal_bayar) ? "Unpaid" : "Paid"
                        ];
                    })
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_jadwal_gaji_open(Request $request)
    {
        $input = $request->all();

        ## status filter: completed, eliminated or open, not sent = all
        ## Nothing here is approved yet, so what is ongoing in the other lists is labeled open here
        $status = strtolower(trim($input["status"] ?? ''));
        if ($status !== '' && !in_array($status, ['completed', 'eliminated', 'open'])) {
            $res["message"] = "Status " . $input["status"] . " is not valid, use completed, eliminated, open";
            return $this->jsonFalse($res);
        }

        $data = TrnJadwalGajiModel::with([
            'biodata',
            'detail',
            'komponen_gaji'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nomor', 'LIKE', '%' . $input["text"] . '%')->orWhereHas("biodata", function ($query) use ($input) {
                    $query->where('nik', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
                })->orWhereHas('komponen_gaji', function ($query) use ($input) {
                    $query->where('kode', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
                });
            });
        })->when($status !== '', function ($query) use ($status) {
            $this->filter_status_jadwal_gaji($query, $status);
        })->whereNull('approved_at')->whereNull('rejected_at')->orderBy('created_at', 'desc')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {

                $tanggal_akhir = $this->jadwal_gaji_tanggal_akhir($item->tanggal_akhir);
                $is_lunas = $tanggal_akhir && Carbon::parse($tanggal_akhir)->startOfMonth()->lt(Carbon::now()->startOfMonth());

                if (isset($item->eliminated_at)) {
                    $status = "Eliminated";
                }
                else if ($is_lunas) {
                    $status = "Completed";
                }
                else if (isset($item->approved_at)) {
                    $status = "Ongoing";
                }
                else {
                    $status = "Open";
                }

                return [
                    "id" => $item->id,
                    "nomor" => $item->nomor,
                    "nik" => $item->nik,
                    "nama_lengkap" => $item->biodata->nama,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $tanggal_akhir,
                    "interval_per_periode" => $item->interval_per_periode,
                    "upah_per_periode" => $item->upah_per_periode,
                    "status" => $status,
                    "tanggal_eliminasi" => $item->tanggal_eliminasi,
                    "eliminated_reason" => $item->eliminated_reason,
                    "approved_at" => $item->approved_at,
                    "approved_by" => $item->approved_by,
                    "rejected_at" => $item->rejected_at,
                    "rejected_by" => $item->rejected_by,
                    "rejected_reason" => $item->rejected_reason,
                    "detail" => $item->detail->map(function ($item) {
                        return [
                            "id" => $item->id,
                            "id_trn_jadwal_gaji" => $item->id_trn_jadwal_gaji,
                            "tanggal_periode" => $item->tanggal_periode,
                            "tanggal_bayar" => $item->tanggal_bayar,
                            "upah" => $item->upah,
                            "status" => !isset($item->tanggal_bayar) ? "Unpaid" : "Paid"
                        ];
                    })
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_jadwal_gaji_history(Request $request)
    {
        $input = $request->all();

        ## status filter: completed, eliminated or ongoing, not sent = all
        $status = strtolower(trim($input["status"] ?? ''));
        if ($status !== '' && !in_array($status, ['completed', 'eliminated', 'ongoing'])) {
            $res["message"] = "Status " . $input["status"] . " is not valid, use completed, eliminated, ongoing";
            return $this->jsonFalse($res);
        }

        $data = TrnJadwalGajiModel::with([
            'biodata',
            'detail',
            'komponen_gaji'
        ])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nomor', 'LIKE', '%' . $input["text"] . '%')->orWhereHas("biodata", function ($query) use ($input) {
                    $query->where('nik', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
                })->orWhereHas('komponen_gaji', function ($query) use ($input) {
                    $query->where('kode', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
                });
            });
        })->when($status !== '', function ($query) use ($status) {
            $this->filter_status_jadwal_gaji($query, $status);
        })->where(function ($query) {
            $query->whereNotNull('approved_at')->orWhereNotNull('rejected_at');
        })->orderBy('created_at', 'desc')->paginate($input["limit"] ?? 10);

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) {

                $tanggal_akhir = $this->jadwal_gaji_tanggal_akhir($item->tanggal_akhir);
                $is_lunas = $tanggal_akhir && Carbon::parse($tanggal_akhir)->startOfMonth()->lt(Carbon::now()->startOfMonth());

                if (isset($item->eliminated_at)) {
                    $status = "Eliminated";
                }
                else if ($is_lunas) {
                    $status = "Completed";
                }
                else {
                    $status = "Ongoing";
                }

                return [
                    "id" => $item->id,
                    "nomor" => $item->nomor,
                    "nik" => $item->nik,
                    "nama_lengkap" => $item->biodata->nama,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "tanggal_awal" => $item->tanggal_awal,
                    "tanggal_akhir" => $tanggal_akhir,
                    "interval_per_periode" => $item->interval_per_periode,
                    "upah_per_periode" => $item->upah_per_periode,
                    "status" => $status,
                    "tanggal_eliminasi" => $item->tanggal_eliminasi,
                    "eliminated_reason" => $item->eliminated_reason,
                    "approved_at" => $item->approved_at,
                    "approved_by" => $item->approved_by,
                    "rejected_at" => $item->rejected_at,
                    "rejected_by" => $item->rejected_by,
                    "rejected_reason" => $item->rejected_reason,
                    "detail" => $item->detail->map(function ($item) {
                        return [
                            "id" => $item->id,
                            "id_trn_jadwal_gaji" => $item->id_trn_jadwal_gaji,
                            "tanggal_periode" => $item->tanggal_periode,
                            "tanggal_bayar" => $item->tanggal_bayar,
                            "upah" => $item->upah,
                            "status" => !isset($item->tanggal_bayar) ? "Unpaid" : "Paid"
                        ];
                    })
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    ## Status filter of the jadwal gaji lists, same rules as their status label
    ## eliminated: eliminated_at is set, completed: not eliminated and tanggal_akhir is before this month
    ## ongoing / open: not eliminated and not completed, tanggal_akhir is empty or this month onwards
    private function filter_status_jadwal_gaji($query, $status)
    {
        $start_of_month = Carbon::now()->startOfMonth()->format('Y-m-d');

        if ($status == 'eliminated') {
            $query->whereNotNull('eliminated_at');
        } elseif ($status == 'completed') {
            $query->whereNull('eliminated_at')->where('tanggal_akhir', '<', $start_of_month);
        } else {
            $query->whereNull('eliminated_at')->where(function ($query) use ($start_of_month) {
                $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $start_of_month);
            });
        }
    }

    ## tanggal_akhir more than 50 years from now means the jadwal gaji has no end date, so it's returned as null
    private function jadwal_gaji_tanggal_akhir($tanggal_akhir)
    {
        if (!$tanggal_akhir || Carbon::parse($tanggal_akhir)->gt(Carbon::now()->addYears(50))) {
            return null;
        }

        return $tanggal_akhir;
    }

    public function jadwal_gaji_template()
    {
        $spreadsheet = new Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Jadwal Gaji');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'tanggal_awal dan tanggal_akhir harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true
            ]
        ]);

        $row = [
            "nomor",
            "nik",
            "kode_komponen_gaji",
            "tanggal_awal",
            "tanggal_akhir",
            "interval_per_periode",
            "upah_per_periode"
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col . '4', $r);
            $sheet->getStyle($col . '4')->applyFromArray([
                'font' => [
                    'bold' => true
                ]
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

        $res["file"] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    public function save_jadwal_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $lock = Cache::lock('save_jadwal_gaji:' . $nik . ':' . md5($input["file"]), 60);

        if (!$lock->get()) {
            $res["message"] = "This file is already being processed, please wait";
            $this->jsonFalse($res);
        }

        register_shutdown_function(function () use ($lock) {
            $lock->release();
        });

        $filedata = base64_decode($input["file"]);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Jadwal Gaji');

        $data = $sheet->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $template = [
            "nomor",
            "nik",
            "kode_komponen_gaji",
            "tanggal_awal",
            "tanggal_akhir",
            "interval_per_periode",
            "upah_per_periode"
        ];

        if ($headers != $template) {
            $res["message"] = "Template is not valid";
            $this->jsonFalse($res);
        } else {

            try {
                DB::connection('payroll_2026')->beginTransaction();

                foreach ($data as $index => $row) {
                    $row = array_combine((array) $headers, $row);

                    if (isset($row["nik"])) {
                        $biodata = BiodataModel::where('nik', $row["nik"])->first();
                        if (!isset($biodata)) {
                            DB::connection('payroll_2026')->rollBack();
                            $res["message"] = "Biodata is not valid in row " . $index + 4;
                            $this->jsonFalse($res);
                        }
                    } else {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "NIK must be inputted in row " . $index + 4;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["kode_komponen_gaji"])) {
                        $komponen_gaji = KomponenGajiModel::where('kode', $row["kode_komponen_gaji"])->first();
                        if (!isset($komponen_gaji)) {
                            DB::connection('payroll_2026')->rollBack();
                            $res["message"] = "Salary component is not valid in row " . $index + 4;
                            $this->jsonFalse($res);
                        }

                        if ($komponen_gaji->type != "Items by Schedule") {
                            DB::connection('payroll_2026')->rollback();
                            $res["message"] = "Salary must be items by schedule in row " . $index + 4;
                            $this->jsonFalse($res);
                        }
                    } else {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "Salary component code must be inputted in row " . $index + 4;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["tanggal_awal"])) {
                        $d = $this->normalizeDate($row["tanggal_awal"], $date_reason);
                        if ($d === false) {
                            DB::connection('payroll_2026')->rollBack();
                            $res["message"] = "Start date is not valid in row " . $index + 4 . ": " . $date_reason;
                            $this->jsonFalse($res);
                        } else {
                            $row["tanggal_awal"] = $d;
                        }
                    } else {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "Start date must be inputted in row " . $index + 4;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["tanggal_akhir"])) {
                        $d = $this->normalizeDate($row["tanggal_akhir"], $date_reason);
                        if ($d === false) {
                            DB::connection('payroll_2026')->rollBack();
                            $res["message"] = "Effective date is not valid in row " . $index + 4 . ": " . $date_reason;
                            $this->jsonFalse($res);
                        } else {
                            $row["tanggal_akhir"] = $d;
                        }
                    } else {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "Effective date must be inputted in row " . $index + 4;
                        $this->jsonFalse($res);
                    }

                    if (!isset($row["interval_per_periode"])) {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "Interval per period must be inputted in row " . $index + 4;
                        $this->jsonFalse($res);
                    }

                    if (!isset($row["upah_per_periode"])) {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "Payment per period must be inputted in row " . $index + 4;
                        $this->jsonFalse($res);
                    }

                    $duplicate = TrnJadwalGajiModel::where('nik', $row["nik"])
                        ->where('kode_komponen_gaji', $row["kode_komponen_gaji"])
                        ->where('tanggal_awal', $row["tanggal_awal"])
                        ->where('tanggal_akhir', $row["tanggal_akhir"])
                        ->first();

                    if (isset($duplicate)) {
                        DB::connection('payroll_2026')->rollBack();
                        $res["message"] = "Row " . $index + 4 . " already exists, salary schedule for NIK " . $row["nik"] . " with the same salary component and period has already been saved before";
                        $this->jsonFalse($res);
                    }

                    $trn_jadwal_gaji = new TrnJadwalGajiModel();
                    $trn_jadwal_gaji->nomor = $row["nomor"];
                    $trn_jadwal_gaji->nik = $row["nik"];
                    $trn_jadwal_gaji->kode_komponen_gaji = $row["kode_komponen_gaji"];
                    $trn_jadwal_gaji->tanggal_awal = $row["tanggal_awal"];
                    $trn_jadwal_gaji->tanggal_akhir = $row["tanggal_akhir"];
                    $trn_jadwal_gaji->interval_per_periode = $row["interval_per_periode"];
                    $trn_jadwal_gaji->upah_per_periode = $row["upah_per_periode"];
                    $trn_jadwal_gaji->created_by = $nik;
                    $trn_jadwal_gaji->updated_by = $nik;
                    $trn_jadwal_gaji->save();

                    // $start_date = Carbon::parse($row["tanggal_awal"]);
                    // $end_date = Carbon::parse($row["tanggal_akhir"]);

                    // $periode_pembayaran = Carbon::parse($start_date->year."-".$start_date->month."-".resolve("cutoff"));

                    // $total_interval = $start_date->diffInMonths($end_date);

                    // for($i=0; $i < $total_interval; $i += $row["interval_per_periode"]) {
                    //     $trn_jadwal_gaji_detail = new TrnJadwalGajiDetailModel();
                    //     $trn_jadwal_gaji_detail->id_trn_jadwal_gaji = $trn_jadwal_gaji->id;
                    //     $trn_jadwal_gaji_detail->tanggal_periode = $periode_pembayaran;
                    //     $trn_jadwal_gaji_detail->upah = $row["upah_per_periode"];
                    //     $trn_jadwal_gaji_detail->created_by = $nik;
                    //     $trn_jadwal_gaji_detail->updated_by = $nik;
                    //     $trn_jadwal_gaji_detail->save();

                    //     $periode_pembayaran->addMonth((int) $row["interval_per_periode"]);
                    // }
                }

                DB::connection('payroll_2026')->commit();
            } catch (Throwable $e) {
                Log::error($e);
                DB::rollBack();
                $res["message"] = "There is an error saving scheduled income";
                $this->jsonFalse($res);
            }
        }

        $res["message"] = "Successfully save items by schedule";
        $this->jsonTrue($res);
    }

    ## Sama seperti save_jadwal_gaji, tapi data dari form (JSON) bukan dari excel
    public function save_jadwal_gaji_form(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $jadwal_gaji = $input["jadwal_gaji"] ?? [];

        if (!is_array($jadwal_gaji) || count($jadwal_gaji) == 0) {
            $res["message"] = "Salary schedule must be inputted";
            $this->jsonFalse($res);
        }

        $lock = Cache::lock('save_jadwal_gaji_form:' . $nik . ':' . md5(json_encode($jadwal_gaji)), 60);

        if (!$lock->get()) {
            $res["message"] = "This data is already being processed, please wait";
            $this->jsonFalse($res);
        }

        register_shutdown_function(function () use ($lock) {
            $lock->release();
        });

        #### Validation ####

        $error = [];
        $submitted_keys = [];

        foreach ($jadwal_gaji as $index => $row) {
            $row_label = "Row " . ($index + 1) . ": ";

            if (isset($row["nik"]) && $row["nik"] !== "") {
                if (!BiodataModel::where('nik', $row["nik"])->exists()) {
                    $error[] = $row_label . "Biodata is not valid";
                }
            } else {
                $error[] = $row_label . "NIK must be inputted";
            }

            if (isset($row["kode_komponen_gaji"]) && $row["kode_komponen_gaji"] !== "") {
                $komponen_gaji = KomponenGajiModel::where('kode', $row["kode_komponen_gaji"])->first();
                if (!isset($komponen_gaji)) {
                    $error[] = $row_label . "Salary component is not valid";
                } else if ($komponen_gaji->type != "Items by Schedule") {
                    $error[] = $row_label . "Salary must be items by schedule";
                }
            } else {
                $error[] = $row_label . "Salary component code must be inputted";
            }

            if (isset($row["tanggal_awal"]) && $row["tanggal_awal"] !== "") {
                $d = $this->normalizeDate($row["tanggal_awal"], $date_reason);
                if ($d === false) {
                    $error[] = $row_label . "Start date is not valid: " . $date_reason;
                } else {
                    $jadwal_gaji[$index]["tanggal_awal"] = $d;
                }
            } else {
                $error[] = $row_label . "Start date must be inputted";
            }

            if (isset($row["tanggal_akhir"]) && $row["tanggal_akhir"] !== "") {
                $d = $this->normalizeDate($row["tanggal_akhir"], $date_reason);
                if ($d === false) {
                    $error[] = $row_label . "Effective date is not valid: " . $date_reason;
                } else {
                    $jadwal_gaji[$index]["tanggal_akhir"] = $d;
                }
            } else {
                $error[] = $row_label . "Effective date must be inputted";
            }

            if (!isset($row["interval_per_periode"]) || $row["interval_per_periode"] === "") {
                $error[] = $row_label . "Interval per period must be inputted";
            }

            if (!isset($row["upah_per_periode"]) || $row["upah_per_periode"] === "") {
                $error[] = $row_label . "Payment per period must be inputted";
            }

            $row = $jadwal_gaji[$index];

            if (isset($row["nik"], $row["kode_komponen_gaji"], $row["tanggal_awal"], $row["tanggal_akhir"])) {
                ## Duplikat di dalam data form yang sama
                $key = $row["nik"] . '|' . $row["kode_komponen_gaji"] . '|' . $row["tanggal_awal"] . '|' . $row["tanggal_akhir"];
                if (in_array($key, $submitted_keys)) {
                    $error[] = $row_label . "Duplicate salary schedule for NIK " . $row["nik"] . " with the same salary component and period";
                }
                $submitted_keys[] = $key;

                $duplicate = TrnJadwalGajiModel::where('nik', $row["nik"])
                    ->where('kode_komponen_gaji', $row["kode_komponen_gaji"])
                    ->where('tanggal_awal', $row["tanggal_awal"])
                    ->where('tanggal_akhir', $row["tanggal_akhir"])
                    ->exists();

                if ($duplicate) {
                    $error[] = $row_label . "Salary schedule for NIK " . $row["nik"] . " with the same salary component and period has already been saved before";
                }
            }
        }

        if (count($error) > 0) {
            $res["message"] = "Salary schedule data is not valid";
            $res["error"] = $error;
            $this->jsonFalse($res);
        }

        #### Validation ####

        try {
            DB::connection('payroll_2026')->beginTransaction();

            foreach ($jadwal_gaji as $row) {
                $trn_jadwal_gaji = new TrnJadwalGajiModel();
                $trn_jadwal_gaji->nomor = $row["nomor"] ?? null;
                $trn_jadwal_gaji->nik = $row["nik"];
                $trn_jadwal_gaji->kode_komponen_gaji = $row["kode_komponen_gaji"];
                $trn_jadwal_gaji->tanggal_awal = $row["tanggal_awal"];
                $trn_jadwal_gaji->tanggal_akhir = $row["tanggal_akhir"];
                $trn_jadwal_gaji->interval_per_periode = $row["interval_per_periode"];
                $trn_jadwal_gaji->upah_per_periode = $row["upah_per_periode"];
                $trn_jadwal_gaji->created_by = $nik;
                $trn_jadwal_gaji->updated_by = $nik;
                $trn_jadwal_gaji->save();
            }

            DB::connection('payroll_2026')->commit();
        } catch (Throwable $e) {
            Log::error($e);
            DB::connection('payroll_2026')->rollBack();
            $res["message"] = "There is an error saving scheduled income";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully save items by schedule";
        $this->jsonTrue($res);
    }

    public function eliminate_jadwal_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $jadwal_gaji = TrnJadwalGajiModel::where('id', $input["id"])->first();
        if (!isset($jadwal_gaji)) {
            $res["message"] = "Salary by Schedule not found";
            $this->jsonFalse($res);
        }

        // if (!isset($jadwal_gaji->approved_at)) {
        //     $res["message"] = "Salary by Schedule can't be eliminated, Salary by Schedule has not been approved";
        //     $this->jsonFalse($res);
        // }

        // if (isset($jadwal_gaji->rejected_at)) {
        //     $res["message"] = "Salary by Schedule has been rejected";
        //     $this->jsonFalse($res);
        // }

        $jadwal_gaji->tanggal_eliminasi = $input["tanggal_eliminasi"];
        $jadwal_gaji->eliminated_at = Carbon::now()->format('Y-m-d');
        $jadwal_gaji->eliminated_by = $nik;
        $jadwal_gaji->updated_at = $nik;
        $jadwal_gaji->updated_by = $nik;
        $jadwal_gaji->eliminate_reason_code = $input["eliminate_reason_code"];
        $jadwal_gaji->eliminated_reason = $input["reason"];
        $jadwal_gaji->save();

        $res["message"] = "Successfully eliminated salary by schedule";
        $this->jsonTrue($res);
    }

    public function delete_jadwal_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input["id"]) ? $input["id"] : [$input["id"]];

        $jadwal_gaji = TrnJadwalGajiModel::whereIn('id', $ids)->get();

        if ($jadwal_gaji->isEmpty()) {
            $res["message"] = "Salary by Schedule not found";
            $this->jsonFalse($res);
        }

        if ($jadwal_gaji->whereNotNull('approved_at')->isNotEmpty()) {
            $res["message"] = "Salary by Schedule has been approved";
            $this->jsonFalse($res);
        }

        try {
            DB::connection('payroll_2026')->beginTransaction();

            TrnJadwalGajiDetailModel::whereIn('id_trn_jadwal_gaji', $ids)->delete();
            TrnJadwalGajiModel::whereIn('id', $ids)->delete();

            DB::connection('payroll_2026')->commit();
        } catch (Throwable $e) {
            DB::connection('payroll_2026')->rollBack();
            Log::error($e);
            $res["message"] = "Failed to delete salary by schedule";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully deleted salary by schedule";
        $this->jsonTrue($res);
    }

    public function approve_jadwal_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input["id"]) ? $input["id"] : [$input["id"]];

        $jadwal_gaji = TrnJadwalGajiModel::whereIn('id', $ids)->get();
        if ($jadwal_gaji->isEmpty()) {
            $res["message"] = "Salary by Schedule not found";
            $this->jsonFalse($res);
        }

        TrnJadwalGajiModel::whereIn('id', $ids)->update([
            "approved_at" => Carbon::now(),
            "approved_by" => $nik,
            "updated_at" => Carbon::now(),
            "updated_by" => $nik,
        ]);

        $res["message"] = "Successfully approved salary by schedule";
        $this->jsonTrue($res);
    }

    public function reject_jadwal_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $ids = is_array($input["id"]) ? $input["id"] : [$input["id"]];

        $jadwal_gaji = TrnJadwalGajiModel::whereIn('id', $ids)->get();
        if ($jadwal_gaji->isEmpty()) {
            $res["message"] = "Salary by Schedule not found";
            $this->jsonFalse($res);
        }

        TrnJadwalGajiModel::whereIn('id', $ids)->update([
            "rejected_at" => Carbon::now(),
            "rejected_by" => $nik,
            "rejected_reason" => $input["reason"],
            "updated_at" => Carbon::now(),
            "updated_by" => $nik,
        ]);

        $res["message"] = "Successfully rejected salary by schedule";
        $this->jsonTrue($res);
    }

    public function penyesuaian_gaji_template()
    {
        $spreadsheet = new Spreadsheet();

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Editable Salary');

        $sheet->setCellValue('A1', 'Catatan :');
        $sheet->setCellValue('A2', 'periode harus diisi dengan format YYYY-MM-DD dengan tipe cell text');

        $sheet->getStyle('A1:A2')->applyFromArray([
            'font' => [
                'bold' => true
            ]
        ]);

        $row = [
            "nik",
            "deskripsi",
            "tanggal_periode",
            "kode_komponen_gaji",
            "upah"
        ];

        $col = 'A';

        foreach ($row as $r) {
            $sheet->setCellValue($col . '4', $r);
            $sheet->getStyle($col . '4')->applyFromArray([
                'font' => [
                    'bold' => true
                ]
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

        $res["file"] = $base64ExcelContent;
        $this->jsonTrue($res);
    }

    public function save_penyesuaian_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $filedata = base64_decode($input["file"]);

        $tempfile = tempnam(sys_get_temp_dir(), 'excel');
        file_put_contents($tempfile, $filedata);

        $spreadsheet = IOFactory::load($tempfile);
        $sheet = $spreadsheet->getSheetByName('Editable Salary');

        $data = $sheet->toArray();
        $data = array_slice($data, 3);
        $headers = array_shift($data);

        $template = [
            "nik",
            "deskripsi",
            'tanggal_periode',
            "kode_komponen_gaji",
            "upah"
        ];

        if ($headers != $template) {
            $res["message"] = "Template is not valid";
            $this->jsonFalse($res);
        } else {
            try {
                // The models use the default connection (cross-database table names), so the transaction must too.
                DB::beginTransaction();

                foreach ($data as $index => $row) {
                    $row = array_combine((array) $headers, $row);

                    if (isset($row["nik"])) {
                        $biodata = BiodataModel::where('nik', $row["nik"])->first();
                        if (!isset($biodata)) {
                            DB::rollBack();
                            $res["message"] = "Biodata is not valid in row " . $index + 5;
                            $this->jsonFalse($res);
                        }
                    } else {
                        DB::rollBack();
                        $res["message"] = "NIK must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["kode_komponen_gaji"])) {
                        $row["kode_komponen_gaji"] = strtoupper($row["kode_komponen_gaji"]);
                        $komponen_gaji = KomponenGajiModel::untukPenyesuaian()->where('kode', $row["kode_komponen_gaji"])->first();
                        if (!isset($komponen_gaji)) {
                            DB::rollBack();
                            $res["message"] = "Salary component is not valid, it must be Editable and active, in row " . $index + 5;
                            $this->jsonFalse($res);
                        }
                    } else {
                        DB::rollBack();
                        $res["message"] = "Salary component must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (!isset($row["upah"])) {
                        DB::rollBack();
                        $res["message"] = "Salary must be inputted in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    if (isset($row["tanggal_periode"]) && TrnGajiFinalModel::sudahDikunci((string) $row["nik"], $row["tanggal_periode"])) {
                        DB::rollBack();
                        $res["message"] = "Salary has been posted or paid, adjustment cannot be saved in row " . $index + 5;
                        $this->jsonFalse($res);
                    }

                    $tanggal_periode = Carbon::parse($row["tanggal_periode"]);

                    $trn_penyesuaian_gaji = TrnPenyesuaianGajiModel::where('nik', $row["nik"])->where('kode_komponen_gaji', $row["kode_komponen_gaji"])->whereYear('tanggal_periode', $tanggal_periode->year)->whereMonth('tanggal_periode', $tanggal_periode->month)->first();

                    if (!isset($trn_penyesuaian_gaji)) {
                        $trn_penyesuaian_gaji = new TrnPenyesuaianGajiModel();
                        $trn_penyesuaian_gaji->nik = $row["nik"];
                        $trn_penyesuaian_gaji->tanggal_periode = $row["tanggal_periode"];
                        $trn_penyesuaian_gaji->kode_komponen_gaji = $komponen_gaji->kode;
                        $trn_penyesuaian_gaji->created_by = $nik;
                    }
                    else {
                        $trn_penyesuaian_gaji->updated_at = Carbon::now();
                    }

                    $trn_penyesuaian_gaji->deskripsi = $row["deskripsi"];
                    $trn_penyesuaian_gaji->upah = $row["upah"];
                    $trn_penyesuaian_gaji->updated_by = $nik;
                    $trn_penyesuaian_gaji->save();
                }

                DB::commit();
            } catch (Throwable $e) {
                Log::error($e);
                DB::rollBack();
                $res["message"] = "There is an error saving salary adjustment";
                $this->jsonFalse($res);
            }
        }

        $res["message"] = "Successfully save salary adjustment";
        $this->jsonTrue($res);
    }

    public function save_penyesuaian_gaji_form(Request $request)
    {
        $input = $request->all();
        unset($input['id']);

        $nik_karyawan = $input['nik'] ?? '';
        $tanggal_periode = $input['tanggal_periode'] ?? '';
        $kode_komponen_gaji = strtoupper($input['kode_komponen_gaji'] ?? '');
        $upah = $input['upah'] ?? '';

        $error = [];

        if ($nik_karyawan === '') {
            $error[] = "NIK must be inputted";
        } else if (!BiodataModel::where('nik', $nik_karyawan)->exists()) {
            $error[] = "Biodata is not valid";
        }

        if ($tanggal_periode === '' || $tanggal_periode === null) {
            $error[] = "Period date must be inputted";
        } else {
            $date = $this->normalizeDate($tanggal_periode, $date_reason);
            if ($date === false) {
                $error[] = "Period date has wrong format: " . $date_reason;
            } else {
                $input['tanggal_periode'] = $date;

                if ($nik_karyawan !== '' && TrnGajiFinalModel::sudahDikunci((string) $nik_karyawan, $date)) {
                    $error[] = "Salary has been posted or paid, adjustment cannot be saved";
                }
            }
        }

        if ($kode_komponen_gaji === '') {
            $error[] = "Salary component must be inputted";
        } else if (!KomponenGajiModel::untukPenyesuaian()->where('kode', $kode_komponen_gaji)->exists()) {
            $error[] = "Salary component is not valid, it must be Editable and active";
        } else {
            $input['kode_komponen_gaji'] = $kode_komponen_gaji;
        }

        if ($upah === '' || $upah === null) {
            $error[] = "Salary must be inputted";
        } else if (!is_numeric($upah)) {
            $error[] = "Salary must be a number";
        }

        // One row per NIK + component + month of tanggal_periode. A mistake is fixed with update_penyesuaian_gaji; only the Excel upload overwrites.
        if (count($error) === 0) {
            $periode = Carbon::parse($input['tanggal_periode']);
            if (TrnPenyesuaianGajiModel::where('nik', $nik_karyawan)->where('kode_komponen_gaji', $kode_komponen_gaji)
                ->whereYear('tanggal_periode', $periode->year)->whereMonth('tanggal_periode', $periode->month)->exists()) {
                $error[] = "Salary adjustment already exists!";
            }
        }

        if (count($error) > 0) {
            $res['message'] = "Salary adjustment data is not valid";
            $res['error'] = $error;
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        $model = new TrnPenyesuaianGajiModel();

        foreach ($input as $key => $value) {
            $model->{$key} = $value;
        }

        $model->created_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->created_by = $nik;
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = 'Salary adjustment created successfully';
        return $this->jsonTrue($res);
    }

    public function update_penyesuaian_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';
        $upah = $input['upah'] ?? '';

        if ($id === '') {
            $res['message'] = "Id is required!";
            return $this->jsonFalse($res);
        }

        $model = TrnPenyesuaianGajiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = "Salary adjustment not found";
            return $this->jsonFalse($res);
        }

        if (TrnGajiFinalModel::sudahDikunci((string) $model->nik, (string) $model->tanggal_periode)) {
            $res['message'] = "Salary has been posted or paid, adjustment cannot be changed";
            return $this->jsonFalse($res);
        }

        // NIK stays. Period and component change only when sent; left out = keep the current value.
        $tanggal_periode = (string) $model->tanggal_periode;
        $kode_komponen_gaji = (string) $model->kode_komponen_gaji;

        $error = [];

        if (array_key_exists('tanggal_periode', $input)) {
            $tanggal_input = $input['tanggal_periode'];
            if ($tanggal_input === '' || $tanggal_input === null) {
                $error[] = "Period date must be inputted";
            } else {
                $date = $this->normalizeDate($tanggal_input, $date_reason);
                if ($date === false) {
                    $error[] = "Period date has wrong format: " . $date_reason;
                } else {
                    $tanggal_periode = $date;

                    if (TrnGajiFinalModel::sudahDikunci((string) $model->nik, $date)) {
                        $error[] = "Salary of the new period has been posted or paid, adjustment cannot be moved there";
                    }
                }
            }
        }

        if (array_key_exists('kode_komponen_gaji', $input)) {
            $kode = strtoupper((string) ($input['kode_komponen_gaji'] ?? ''));
            if ($kode === '') {
                $error[] = "Salary component must be inputted";
            } else if ($kode !== $kode_komponen_gaji && !KomponenGajiModel::untukPenyesuaian()->where('kode', $kode)->exists()) {
                // The current component is kept even if it is no longer Editable; a new one must be Editable and active.
                $error[] = "Salary component is not valid, it must be Editable and active";
            } else {
                $kode_komponen_gaji = $kode;
            }
        }

        if ($upah === '' || $upah === null) {
            $error[] = "Salary must be inputted";
        } else if (!is_numeric($upah)) {
            $error[] = "Salary must be a number";
        }

        // One row per NIK + component + month of tanggal_periode.
        if (count($error) === 0) {
            $periode = Carbon::parse($tanggal_periode);
            if (TrnPenyesuaianGajiModel::where('id', '!=', $model->id)->where('nik', $model->nik)->where('kode_komponen_gaji', $kode_komponen_gaji)
                ->whereYear('tanggal_periode', $periode->year)->whereMonth('tanggal_periode', $periode->month)->exists()) {
                $error[] = "Salary adjustment already exists!";
            }
        }

        if (count($error) > 0) {
            $res['message'] = "Salary adjustment data is not valid";
            $res['error'] = $error;
            return $this->jsonFalse($res);
        }

        $nik = $this->getNik($request->bearerToken());

        $model->tanggal_periode = $tanggal_periode;
        $model->kode_komponen_gaji = $kode_komponen_gaji;
        $model->upah = $upah;
        if (array_key_exists('deskripsi', $input)) {
            $model->deskripsi = $input['deskripsi'];
        }
        $model->updated_at = Carbon::now()->format('Y-m-d H:i:s');
        $model->updated_by = $nik;

        $model->save();

        $res['message'] = "Salary adjustment updated successfully";
        return $this->jsonTrue($res);
    }

    public function delete_penyesuaian_gaji(Request $request)
    {
        $input = $request->all();

        $id = $input['id'] ?? '';

        if ($id === '') {
            $res['message'] = "Id is required!";
            return $this->jsonFalse($res);
        }

        $model = TrnPenyesuaianGajiModel::where('id', $id)->first();

        if (!$model) {
            $res['message'] = "Salary adjustment not found";
            return $this->jsonFalse($res);
        }

        if (TrnGajiFinalModel::sudahDikunci((string) $model->nik, (string) $model->tanggal_periode)) {
            $res['message'] = "Salary has been posted or paid, adjustment cannot be deleted";
            return $this->jsonFalse($res);
        }

        $model->delete();

        $res['message'] = "Salary adjustment deleted successfully";
        return $this->jsonTrue($res);
    }

    public function get_penyesuaian_gaji(Request $request)
    {
        $input = $request->all();

        $status = strtolower((string) ($input["status"] ?? 'all'));
        $periode = (string) ($input["periode"] ?? '');

        if ($status === '') {
            $status = 'all';
        }

        if (!in_array($status, ['all', 'processed', 'unprocessed', 'paid', 'unpaid'])) {
            $res['message'] = "Status must be all, processed, unprocessed, paid or unpaid";
            return $this->jsonFalse($res);
        }

        if ($periode !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            $res['message'] = "Periode must be in YYYY-MM format";
            return $this->jsonFalse($res);
        }

        $data = TrnPenyesuaianGajiModel::with(['biodata', 'komponenGaji'])->when(isset($input["text"]), function ($query) use ($input) {
            $query->where("nik", "LIKE", "%" . $input["text"] . "%");
        })->when($periode !== '', function ($query) use ($periode) {
            $tanggal = Carbon::createFromFormat('Y-m-d', $periode . '-01');
            $query->whereYear('tanggal_periode', $tanggal->year)->whereMonth('tanggal_periode', $tanggal->month);
        })->when(in_array($status, ['processed', 'unprocessed']), function ($query) use ($status) {
            $query->diproses($status === 'processed');
        })->when(in_array($status, ['paid', 'unpaid']), function ($query) use ($status) {
            $query->dibayar($status === 'paid');
        })->orderBy('created_at', 'desc')->paginate($input["limit"] ?? 10);

        // One query per flag for this page, instead of one per row.
        $id_page = $data->getCollection()->pluck('id');
        $id_dibayar = TrnPenyesuaianGajiModel::whereIn('id', $id_page)->dibayar()->pluck('id')->all();
        $id_diproses = TrnPenyesuaianGajiModel::whereIn('id', $id_page)->diproses()->pluck('id')->all();

        /** @var \Illuminate\Pagination\LengthAwarePaginator $data */
        $data->setCollection(
            $data->getCollection()->map(function ($item) use ($id_dibayar, $id_diproses) {
                $createdRaw = $item->getRawOriginal('created_at');
                $updatedRaw = $item->getRawOriginal('updated_at');
                $is_paid = in_array($item->id, $id_dibayar);

                return [
                    "id" => $item->id,
                    "nik" => $item->biodata->nik,
                    "nama_lengkap" => $item->biodata->nama,
                    "tanggal_period" => $item->tanggal_periode,
                    "kode_komponen_gaji" => $item->kode_komponen_gaji,
                    "nama_komponen_gaji" => $item->komponenGaji->nama ?? null,
                    "deskripsi" => $item->deskripsi,
                    "upah" => $item->upah,
                    // Processed = pulled into payroll by posting_gaji; is_paid = payment_gaji has set tanggal_bayar.
                    "status" => in_array($item->id, $id_diproses) ? "Processed" : "Unprocessed",
                    "is_paid" => $is_paid,
                    "is_locked" => TrnGajiFinalModel::sudahDikunci((string) $item->nik, (string) $item->tanggal_periode),
                    "created_at" => $item->created_at && $createdRaw != '0000-00-00 00:00:00' ? $item->created_at->format('Y-m-d H:i:s') : null,
                    "updated_at" => $item->updated_at && $updatedRaw != '0000-00-00 00:00:00' ? $item->updated_at->format('Y-m-d H:i:s') : null,
                ];
            })
        );

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function get_penyesuaian_gaji_komponen(Request $request)
    {
        $input = $request->all();

        // Salary adjustment can use only active Editable components.
        $data = KomponenGajiModel::untukPenyesuaian()
            ->when(isset($input["text"]) && $input["text"] !== '', function ($query) use ($input) {
                $query->where(function ($query) use ($input) {
                    $query->where("kode", "LIKE", "%" . $input["text"] . "%")->orWhere("nama", "LIKE", "%" . $input["text"] . "%");
                });
            })->orderBy('kode')->get();

        $res["data"] = $data->map(function ($item) {
            return [
                "kode" => $item->kode,
                "nama" => $item->nama,
                "income_or_deduction" => $item->iod,
                "type" => $item->type,
                "aktif" => $item->aktif,
            ];
        })->values();
        $this->jsonTrue($res);
    }

    public function payment_type()
    {
        $column = DB::selectOne("SHOW COLUMNS FROM " . (new KomponenGajiModel())->getTable() . " LIKE 'tipe_pembayaran'");

        preg_match("/^enum\((.*)\)$/", $column->Type, $matches);
        $values = str_getcsv($matches[1], ',', "'");

        $res["data"] = $values;
        $this->jsonTrue($res);
    }

    public function trn_tunjangan(Request $request)
    {
        $input = $request->all();

        $curr_date = Carbon::parse($input["date"]);

        $posting_period = Carbon::parse($curr_date->year . "-" . $curr_date->month . "-" . resolve("cutoff"));
        $posting_period_first = $posting_period->copy()->firstOfMonth();
        $posting_period_last = $posting_period->copy()->lastOfMonth();

        if (!isset($posting_period)) {
            $res["message"] = "Posting period not found";
            $this->jsonFalse($res);
        }

        $trn_tunjangan = TrnTunjanganModel::with([
            'biodata.trn_penyesuaian_gaji' => function ($query) use ($posting_period_first, $posting_period_last) {
                $query->where('tanggal_periode', '<=', $posting_period_last->format('Y-m-d'))->where('tanggal_periode', '>=', $posting_period_first->format('Y-m-d'));
            },
            'grup_tunjangan.komponen_tunjangan.komponen_gaji',
            'detail.komponen_gaji',
            'trn_detail_perusahaan' => function ($query) {
                $query->with([
                    'perusahaan',
                    'lokasi'
                ]);
            },
            'trn_posisi' => function ($query) {
                $query->with([
                    'trn_department' => function ($query) {
                        $query->with([
                            'department',
                            'lokasi'
                        ]);
                    },
                    'posisi'
                ]);
            }
        ])->whereMonth('tanggal_periode', $posting_period->month)->whereYear('tanggal_periode', $posting_period->year)
            ->searchKaryawan($input["text"] ?? null)
            ->orderBy('nik')->paginate($input["limit"] ?? 10);

        $trn_tunjangan->setCollection(
            $trn_tunjangan->getCollection()->map(function ($item) use ($request) {

                $is_paid = true;
                $upah = 0;
                foreach ($item->detail as $detail) {
                    if ($detail->komponen_gaji->iod == "Income") {
                        $upah += $detail->upah;
                    } else {
                        $upah -= $detail->upah;
                    }

                    if (!isset($detail->tanggal_pembayaran)) {
                        $is_paid = false;
                    }
                }

                $availability = false;
                $komponen_gaji = $item->biodata->trn_penyesuaian_gaji->pluck('kode_komponen_gaji')->toArray();

                foreach ($item->grup_tunjangan->komponen_tunjangan as $komponen) {
                    if (isset($komponen->formula)) {
                        $availability = true;
                        break;
                    }

                    if ($komponen->type == "Editable" && in_array($komponen->kode_komponen_gaji, $komponen_gaji)) {
                        $availability = true;
                        break;
                    }
                }

                return [
                    "id" => $item->id,
                    "nik" => $item->nik,
                    "nama" => $item->biodata->nama ?? null,
                    "id_grup_tunjangan" => $item->grup_tunjangan->id,
                    "nama_grup_tunjangan" => $item->grup_tunjangan->nama,
                    "tanggal_posting" => $item->tanggal_posting,
                    "tanggal_periode" => $item->tanggal_periode,
                    "tanggal_bergabung" => $item->tanggal_bergabung,
                    "tanggal_resign" => $item->tanggal_resign,
                    "id_detail_perusahaan" => $item->trn_detail_perusahaan->id,
                    "kode_perusahaan" => $item->trn_detail_perusahaan->perusahaan->kode,
                    "nama_perusahaan" => $item->trn_detail_perusahaan->perusahaan->nama,
                    "kode_lokasi_payroll" => $item->trn_detail_perusahaan->lokasi->kode,
                    "nama_lokasi_payroll" => $item->trn_detail_perusahaan->lokasi->nama,
                    "id_trn_posisi" => $item->trn_posisi->id,
                    "kode_posisi" => $item->trn_posisi->posisi->kode,
                    "nama_posisi" => $item->trn_posisi->posisi->nama,
                    "id_trn_department" => $item->trn_posisi->trn_department->id,
                    "kode_department" => $item->trn_posisi->trn_department->department->kode,
                    "nama_department" => $item->trn_posisi->trn_department->department->nama,
                    "kode_lokasi_fisik" => $item->trn_posisi->trn_department->lokasi->kode,
                    "nama_lokasi_fisik" => $item->trn_posisi->trn_department->lokasi->nama,
                    "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                    "kode_tipe_karyawan" => $item->kode_tipe_karyawan,
                    "upah" => count($item->detail) <= 0 ? null : $upah,
                    "is_posted" => isset($item->tanggal_posting),
                    "is_avaialble" => $availability,
                    "is_paid" => $is_paid
                ];
            })
        );

        $res["total_page"] = $trn_tunjangan->lastPage();
        $res["current_page"] = $trn_tunjangan->currentPage();
        $res["data"] = $trn_tunjangan->items();

        $this->jsonTrue($res);
    }

    ## Detail satu bonus/THR: data = komponen, employee = info karyawan.
    ## Yang sudah di-posting membaca trn_tunjangan_detail. Yang belum di-posting dihitung ulang (is_preview = true), tidak disimpan
    public function trn_tunjangan_detail(Request $request): void
    {
        $input = $request->all();

        $this->fieldValidation("Bonus/Allowance", $input, ["id" => "required|integer", "date" => "nullable|date"]);

        /** @var BonusThrCalculator $calculator */
        $calculator = resolve(BonusThrCalculator::class);

        /** @var ?TrnTunjanganModel $trn_tunjangan */
        $trn_tunjangan = TrnTunjanganModel::with([
            'grup_tunjangan.komponen_tunjangan.komponen_gaji',
            'grup_tunjangan.tunjangan',
            'trn_detail_perusahaan.perusahaan',
            'trn_posisi.posisi',
            'trn_posisi.trn_department.department',
            'detail.komponen_gaji'
        ])->find($input["id"]);

        if (!isset($trn_tunjangan)) {
            $res["message"] = "Bonus/Allowance is not found";
            $this->jsonFalse($res);
        }

        $is_posted = isset($trn_tunjangan->tanggal_posting);

        if ($is_posted) {
            $detail = $trn_tunjangan->detail->filter(function (TrnTunjanganDetailModel $item): bool {
                return isset($item->komponen_gaji);
            })->map(function (TrnTunjanganDetailModel $item): array {
                return [
                    "id" => $item->id,
                    "id_trn_tunjangan" => $item->id_trn_tunjangan,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "iod" => $item->komponen_gaji->iod,
                    "type" => $item->komponen_gaji->type,
                    "upah" => $item->upah,
                    "take_home_pay" => $item->take_home_pay,
                    "is_paid" => isset($item->tanggal_pembayaran)
                ];
            })->values();
        } else {
            ## Biodata dengan SK gaji dan penyesuaian gaji di periode bonus/THR, sama dengan posting_bonus_thr
            $date_posting = Carbon::parse($trn_tunjangan->tanggal_periode);

            ## THR is prorated by days up to the date that posting will be given, optional date, the period date of the row when it is not sent
            ## The current salary is the one in force on that date as well
            $tanggal_proses = Carbon::parse(!empty($input["date"]) ? $input["date"] : $trn_tunjangan->tanggal_periode);

            $trn_tunjangan->load([
                'biodata' => function ($query) use ($calculator, $date_posting, $tanggal_proses) {
                    $query->with($calculator->biodataRelations($date_posting, $tanggal_proses));
                }
            ]);

            $preview = $calculator->preview($trn_tunjangan, $tanggal_proses);
            $komponen_gaji = KomponenGajiModel::whereIn('kode', array_column($preview, 'kode_komponen_gaji'))->get()->keyBy('kode');

            $detail = collect($preview)->map(function (array $r) use ($trn_tunjangan, $komponen_gaji): array {
                $komponen = $komponen_gaji->get($r["kode_komponen_gaji"]);

                return [
                    "id" => null,
                    "id_trn_tunjangan" => $trn_tunjangan->id,
                    "kode_komponen_gaji" => $r["kode_komponen_gaji"],
                    "nama_komponen_gaji" => $komponen?->nama,
                    "iod" => $komponen?->iod,
                    "type" => $komponen?->type,
                    "upah" => $r["upah"],
                    "take_home_pay" => $r["take_home_pay"],
                    "is_paid" => false
                ];
            })->values();
        }

        $res["is_preview"] = !$is_posted;
        $res["employee"] = [
            "nik" => $trn_tunjangan->nik,
            "nama" => $trn_tunjangan->biodata?->nama,
            "id_grup_tunjangan" => $trn_tunjangan->id_grup_tunjangan,
            "nama_grup_tunjangan" => $trn_tunjangan->grup_tunjangan?->nama,
            "tanggal_periode" => $trn_tunjangan->tanggal_periode,
            "tanggal_bergabung" => $trn_tunjangan->tanggal_bergabung,
            "tanggal_resign" => $trn_tunjangan->tanggal_resign,
            "tanggal_posting" => $trn_tunjangan->tanggal_posting,
            "is_posted" => $is_posted,
            "kode_perusahaan" => $trn_tunjangan->trn_detail_perusahaan?->perusahaan?->kode,
            "nama_perusahaan" => $trn_tunjangan->trn_detail_perusahaan?->perusahaan?->nama,
            "kode_posisi" => $trn_tunjangan->trn_posisi?->posisi?->kode,
            "nama_posisi" => $trn_tunjangan->trn_posisi?->posisi?->nama,
            "kode_department" => $trn_tunjangan->trn_posisi?->trn_department?->department?->kode,
            "nama_department" => $trn_tunjangan->trn_posisi?->trn_department?->department?->nama
        ];
        $res["data"] = $detail;
        $this->jsonTrue($res);
    }

    ## Periode bonus/THR mengikuti trn_cutoff_period, sama dengan gaji
    private function periode_bonus_thr($date)
    {
        $input_date = Carbon::parse($date);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $input_date->month)->whereYear('date', $input_date->year)->first();
        if (!isset($cutoff)) {
            $res["message"] = "Cutoff period " . $input_date->format('Y-m') . " is not found";
            $this->jsonFalse($res);
        }

        return Carbon::parse($cutoff->date);
    }

    ## Riwayat yang aktif di bulan posting (sama dengan generate_gaji / posting_gaji)
    private function scope_riwayat_periode($date_posting)
    {
        return function ($query) use ($date_posting) {
            $query->where(function ($query) use ($date_posting) {
                $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                });
            })->where(function ($query) use ($date_posting) {
                $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                });
            });
        };
    }

    ## Bentuk data yang sama untuk hasil generate (biodata) dan data tersimpan (trn_tunjangan), supaya bisa dibandingkan
    private function format_bonus_thr($biodata, $detail_perusahaan, $trn_posisi, array $values)
    {
        return array_merge([
            "nik" => $biodata->nik,
            "nama" => $biodata->nama,
            "tanggal_lahir" => $biodata->tanggal_lahir,
            "tempat_lahir" => $biodata->tempat_lahir,
            "jenis_kelamin" => $biodata->jenis_kelamin,
            "id_detail_perusahaan" => $detail_perusahaan?->id,
            "kode_perusahaan" => $detail_perusahaan?->perusahaan?->kode,
            "nama_perusahaan" => $detail_perusahaan?->perusahaan?->nama,
            "kode_lokasi_payroll" => $detail_perusahaan?->lokasi?->kode,
            "nama_lokasi_payroll" => $detail_perusahaan?->lokasi?->nama,
            "id_trn_posisi" => $trn_posisi?->id,
            "kode_posisi" => $trn_posisi?->posisi?->kode,
            "nama_posisi" => $trn_posisi?->posisi?->nama,
            "id_trn_department" => $trn_posisi?->trn_department?->id,
            "id_department" => $trn_posisi?->trn_department?->id,
            "kode_department" => $trn_posisi?->trn_department?->department?->kode,
            "nama_department" => $trn_posisi?->trn_department?->department?->nama,
            "kode_lokasi_fisik" => $trn_posisi?->trn_department?->lokasi?->kode,
            "nama_lokasi_fisik" => $trn_posisi?->trn_department?->lokasi?->nama,
        ], $values);
    }

    public function generate_bonus_thr(Request $request)
    {
        $input = $request->all();
        $kode_perusahaan = $input["kode_perusahaan"] ?? [];

        $tunjangan = GrupTunjanganModel::with([
            'kriteria_tunjangan',
            'tunjangan'
        ])->where('id', $input["id"] ?? null)->first();

        if (!isset($tunjangan)) {
            $res["message"] = "Bonus/Allowance group is not found";
            $this->jsonFalse($res);
        }

        ## Grup ada di mst_grup_tunjangan tapi belum punya setting (mst_tunjangan), contoh Beasiswa
        if (!isset($tunjangan->tunjangan)) {
            $res["message"] = "Bonus/Allowance group " . $tunjangan->nama . " has no allowance setting yet";
            $this->jsonFalse($res);
        }

        $date_posting = $this->periode_bonus_thr($input["date"]);
        $tanggal_periode = $date_posting->format('Y-m-d');
        $riwayat_periode = $this->scope_riwayat_periode($date_posting);

        ## Riwayat karyawan yang sudah resign: mulai sebelum tanggal periode dan berakhir paling lama maksimum_hari_terminasi hari sebelumnya
        $riwayat_terminasi = function ($query) use ($tunjangan, $tanggal_periode) {
            $query->where('tanggal_awal', '<=', $tanggal_periode)->whereRaw(
                'tanggal_akhir >= DATE_SUB(?, INTERVAL ? DAY)',
                [$tanggal_periode, $tunjangan->tunjangan->maksimum_hari_terminasi]
            );
        };

        $relasi_posisi = [
            'trn_posisi.posisi',
            'trn_posisi.trn_department.department',
            'trn_posisi.trn_department.lokasi'
        ];

        $biodata = BiodataModel::with([
            ## Riwayat yang aktif di periode, kalau tidak ada pakai riwayat terakhir (sama dengan generate_gaji)
            'riwayat_detail_perusahaan_one' => function ($query) use ($riwayat_periode) {
                $riwayat_periode($query);
                $query->with(['detail_perusahaan.perusahaan', 'detail_perusahaan.lokasi'])->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_posisi_one' => function ($query) use ($riwayat_periode, $relasi_posisi) {
                $riwayat_periode($query);
                $query->with($relasi_posisi)->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_tingkat_jabatan_one' => function ($query) use ($riwayat_periode) {
                $riwayat_periode($query);
                $query->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_tipe_karyawan_one' => function ($query) use ($riwayat_periode) {
                $riwayat_periode($query);
                $query->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_detail_perusahaan.detail_perusahaan.perusahaan',
            'riwayat_detail_perusahaan.detail_perusahaan.lokasi',
            'riwayat_posisi' => function ($query) use ($relasi_posisi) {
                $query->with($relasi_posisi);
            },
            'riwayat_tingkat_jabatan',
            'riwayat_tipe_karyawan',
            'trn_tunjangan' => function ($query) use ($date_posting) {
                $query->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            }
        ])->where(function ($query) use ($tunjangan, $riwayat_periode, $riwayat_terminasi, $tanggal_periode) {
            ## Satu kriteria = semua kolom yang terisi harus cocok, antar kriteria OR
            foreach ($tunjangan->kriteria_tunjangan as $kriteria) {
                ## Kolom kriteria dicocokkan ke riwayat yang dipilih $riwayat (aktif di periode, atau riwayat terakhir karyawan yang resign)
                $kondisi = function ($query, $riwayat) use ($kriteria) {
                    $query->when(isset($kriteria->id_detail_perusahaan), function ($query) use ($kriteria, $riwayat) {
                        $query->whereHas('riwayat_detail_perusahaan_one', function ($query) use ($kriteria, $riwayat) {
                            $riwayat($query);
                            $query->where('id_detail_perusahaan', $kriteria->id_detail_perusahaan);
                        });
                    })->when(isset($kriteria->id_posisi), function ($query) use ($kriteria, $riwayat) {
                        $query->whereHas('riwayat_posisi_one', function ($query) use ($kriteria, $riwayat) {
                            $riwayat($query);
                            $query->where('id_posisi', $kriteria->id_posisi);
                        });
                    })->when(isset($kriteria->kode_tingkat_jabatan), function ($query) use ($kriteria, $riwayat) {
                        $query->whereHas('riwayat_tingkat_jabatan_one', function ($query) use ($kriteria, $riwayat) {
                            $riwayat($query);
                            $query->where('kode_tingkat_jabatan', $kriteria->kode_tingkat_jabatan);
                        });
                    })->when(isset($kriteria->kode_tipe_karyawan), function ($query) use ($kriteria, $riwayat) {
                        $query->whereHas('riwayat_tipe_karyawan_one', function ($query) use ($kriteria, $riwayat) {
                            $riwayat($query);
                            $query->where('kode_tipe_karyawan', $kriteria->kode_tipe_karyawan);
                        });
                    })->when(isset($kriteria->kode_agama), function ($query) use ($kriteria) {
                        $query->where('kode_agama', $kriteria->kode_agama);
                    });
                };

                $query->orWhere(function ($query) use ($kondisi, $riwayat_periode) {
                    $kondisi($query, $riwayat_periode);
                });

                ## Karyawan yang sudah resign tetapi masih dalam maksimum_hari_terminasi: riwayatnya sudah berakhir sebelum periode,
                ## jadi dicocokkan ke riwayat terakhirnya (yang berakhir dalam rentang itu), bukan riwayat yang aktif di periode
                $query->orWhere(function ($query) use ($kondisi, $riwayat_terminasi, $tunjangan, $tanggal_periode) {
                    $query->whereNotNull('tanggal_resign')->whereRaw(
                        'DATE_ADD(tanggal_resign, INTERVAL ? DAY) >= ?',
                        [$tunjangan->tunjangan->maksimum_hari_terminasi, $tanggal_periode]
                    );
                    $kondisi($query, $riwayat_terminasi);
                });
            }
        })->when($tunjangan->tunjangan->acuan_tanggal_tunjangan == "Join Date", function ($query) use ($tunjangan, $tanggal_periode) {
            ## Berhak kalau sudah bergabung minimal hari_ketersediaan hari pada tanggal periode
            $query->whereRaw(
                'DATE_ADD(tanggal_bergabung, INTERVAL ? DAY) <= ?',
                [$tunjangan->tunjangan->hari_ketersediaan, $tanggal_periode]
            );
        })->where(function ($query) use ($tunjangan, $tanggal_periode) {
            ## Berhak kalau belum resign, atau resign maksimal maksimum_hari_terminasi hari sebelum tanggal periode
            $query->whereNull('tanggal_resign')->orWhereRaw(
                'DATE_ADD(tanggal_resign, INTERVAL ? DAY) >= ?',
                [$tunjangan->tunjangan->maksimum_hari_terminasi, $tanggal_periode]
            );
        })->when(count($kode_perusahaan) > 0, function ($query) use ($kode_perusahaan, $riwayat_periode) {
            $query->whereHas('riwayat_detail_perusahaan_one', function ($query) use ($kode_perusahaan, $riwayat_periode) {
                $riwayat_periode($query);
                $query->whereHas('detail_perusahaan', function ($query) use ($kode_perusahaan) {
                    $query->whereIn('kode_perusahaan', $kode_perusahaan);
                });
            });
        })->whereHas('trn_template_gaji')->get()->filter(function ($item) use ($tunjangan) {
            ## Satu karyawan satu bonus/THR per bulan, yang sudah tersimpan di grup lain tidak di-generate
            return !isset($item->trn_tunjangan) || $item->trn_tunjangan->id_grup_tunjangan == $tunjangan->id;
        })->map(function ($item) use ($tunjangan, $tanggal_periode) {
            $riwayat_tingkat_jabatan = $item->riwayat_tingkat_jabatan_one ?? $item->riwayat_tingkat_jabatan;
            $riwayat_tipe_karyawan = $item->riwayat_tipe_karyawan_one ?? $item->riwayat_tipe_karyawan;

            return $this->format_bonus_thr(
                $item,
                ($item->riwayat_detail_perusahaan_one ?? $item->riwayat_detail_perusahaan)?->detail_perusahaan,
                ($item->riwayat_posisi_one ?? $item->riwayat_posisi)?->trn_posisi,
                [
                    "id_grup_tunjangan" => (int) $tunjangan->id,
                    "tanggal_periode" => $tanggal_periode,
                    "tanggal_bergabung" => $item->tanggal_bergabung,
                    "tanggal_resign" => $item->tanggal_resign,
                    "kode_tingkat_jabatan" => $riwayat_tingkat_jabatan?->kode_tingkat_jabatan,
                    "kode_tipe_karyawan" => $riwayat_tipe_karyawan?->kode_tipe_karyawan,
                    "tanggal_posting" => null,
                    "is_posted" => false
                ]
            );
        })->keyBy('nik');

        $trn_tunjangan = TrnTunjanganModel::with([
            'biodata',
            'trn_detail_perusahaan.perusahaan',
            'trn_detail_perusahaan.lokasi',
            'trn_posisi.posisi',
            'trn_posisi.trn_department.department',
            'trn_posisi.trn_department.lokasi'
        ])->where('id_grup_tunjangan', $tunjangan->id)->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year)
            ->when(count($kode_perusahaan) > 0, function ($query) use ($kode_perusahaan) {
                $query->whereHas('trn_detail_perusahaan', function ($query) use ($kode_perusahaan) {
                    $query->whereIn('kode_perusahaan', $kode_perusahaan);
                });
            })->get()->map(function ($item) {
                return $this->format_bonus_thr($item->biodata, $item->trn_detail_perusahaan, $item->trn_posisi, [
                    "id_grup_tunjangan" => (int) $item->id_grup_tunjangan,
                    "tanggal_periode" => Carbon::parse($item->tanggal_periode)->format('Y-m-d'),
                    "tanggal_bergabung" => $item->tanggal_bergabung,
                    "tanggal_resign" => $item->tanggal_resign,
                    "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                    "kode_tipe_karyawan" => $item->kode_tipe_karyawan,
                    "tanggal_posting" => $item->tanggal_posting,
                    "is_posted" => isset($item->tanggal_posting)
                ]);
            })->keyBy('nik');

        ## Sama dengan generate_gaji: add (belum tersimpan), change (tersimpan tapi berbeda), remove (tersimpan tapi tidak berhak lagi)
        ## Yang sudah di-posting tidak ikut, harus unposting dahulu
        $result = [];

        foreach ($biodata as $nik => $item) {
            if (!$trn_tunjangan->has($nik)) {
                $item["status"] = "add";
                $result[] = $item;
            } else if (!$trn_tunjangan[$nik]["is_posted"] && $trn_tunjangan[$nik] != $item) {
                $item["status"] = "change";
                $result[] = $item;
            }
        }

        foreach ($trn_tunjangan as $nik => $item) {
            if (!$item["is_posted"] && !$biodata->has($nik)) {
                $item["status"] = "remove";
                $result[] = $item;
            }
        }

        usort($result, function ($a, $b) {
            return $a["nik"] <=> $b["nik"];
        });

        $res["data"] = $result;
        $this->jsonTrue($res);
    }

    public function save_bonus_thr(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        try {
            DB::beginTransaction();
            foreach ($input["data"] as $data) {

                $periode = Carbon::parse($data["tanggal_periode"]);

                $trn_tunjangan = TrnTunjanganModel::where('nik', $data["nik"])->whereMonth('tanggal_periode', $periode->month)->whereYear('tanggal_periode', $periode->year)->first();

                ## Sama dengan save_gaji_final: data lama dihapus lalu dibuat ulang, status remove hanya menghapus
                if (isset($trn_tunjangan)) {
                    ## Yang sudah di-posting tidak boleh diubah, harus unposting dahulu
                    if (isset($trn_tunjangan->tanggal_posting)) {
                        continue;
                    }

                    TrnTunjanganDetailModel::where('id_trn_tunjangan', $trn_tunjangan->id)->delete();
                    $trn_tunjangan->delete();
                }

                if (($data["status"] ?? "add") == "remove") {
                    continue;
                }

                $trn_tunjangan = new TrnTunjanganModel();
                $trn_tunjangan->nik = $data["nik"];
                $trn_tunjangan->id_grup_tunjangan = $data["id_grup_tunjangan"];
                $trn_tunjangan->tanggal_posting = null;
                $trn_tunjangan->tanggal_periode = $data["tanggal_periode"];
                $trn_tunjangan->tanggal_bergabung = $data["tanggal_bergabung"];
                $trn_tunjangan->tanggal_resign = $data["tanggal_resign"];
                $trn_tunjangan->id_detail_perusahaan = $data["id_detail_perusahaan"];
                $trn_tunjangan->id_trn_posisi = $data["id_trn_posisi"];
                $trn_tunjangan->kode_tingkat_jabatan = $data["kode_tingkat_jabatan"];
                $trn_tunjangan->kode_tipe_karyawan = $data["kode_tipe_karyawan"];
                $trn_tunjangan->created_by = $nik;
                $trn_tunjangan->updated_by = $nik;
                $trn_tunjangan->save();
            }
            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res["message"] = "Save allowance failed";
            $this->jsonFalse($res);
        }

        $res["message"] = "Save allowance successfully";
        $this->jsonTrue($res);
    }

    public function posting_bonus_thr(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        ## date = the inputted date, only the end of the days counted for the THR proration
        ## tanggal_periode = which rows are posted (any date of the period month), the month of date when it is not sent
        $this->fieldValidation("Bonus/Allowance", $input, ["date" => "required|date", "tanggal_periode" => "nullable|date"]);

        $input_nik = $input["nik"] ?? [];
        $kode_perusahaan = $input["kode_perusahaan"] ?? [];

        $date_posting = $this->periode_bonus_thr(!empty($input["tanggal_periode"]) ? $input["tanggal_periode"] : $input["date"]);

        /** @var BonusThrCalculator $calculator */
        $calculator = resolve(BonusThrCalculator::class);

        /** @var BonusThrPajakEstimator $pajak_estimator */
        $pajak_estimator = resolve(BonusThrPajakEstimator::class);

        $tanggal_proses = Carbon::parse($input["date"]);

        $bulan_lalu = $date_posting->copy()->subMonthNoOverflow();
        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $bulan_lalu->month)->whereYear('date', $bulan_lalu->year)->first();
        $date_posting_last_month = isset($cutoff_last_month) ? Carbon::parse($cutoff_last_month->date) : $bulan_lalu->copy()->endOfMonth();

        $trn_tunjangan_input = TrnTunjanganModel::with([
            'grup_tunjangan.komponen_tunjangan.komponen_gaji',
            'grup_tunjangan.tunjangan',
            'biodata' => function ($query) use ($calculator, $pajak_estimator, $date_posting, $tanggal_proses) {
                $query->with(array_merge($calculator->biodataRelations($date_posting, $tanggal_proses), $pajak_estimator->biodataRelations($date_posting)));
            }
        ])->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year)->whereNull('tanggal_posting')
            ->where(function ($query) use ($input_nik, $kode_perusahaan) {
                ## Sama dengan posting_gaji: filter nik dan/atau perusahaan, kosong semua berarti semua karyawan di periode ini
                if (count($input_nik) > 0) {
                    $query->orWhereIn('nik', $input_nik);
                }

                if (count($kode_perusahaan) > 0) {
                    $query->orWhereHas('trn_detail_perusahaan', function ($query) use ($kode_perusahaan) {
                        $query->whereIn('kode_perusahaan', $kode_perusahaan);
                    });
                }
            })->get();

        $posted = [];
        $skipped = [];

        ## Sama dengan posting_gaji: satu transaksi per karyawan, error satu karyawan tidak menggagalkan yang lain
        foreach ($trn_tunjangan_input as $trn_tunjangan) {
            $biodata = $trn_tunjangan->biodata;

            ## Bonus/THR masuk ke perhitungan gaji dan PPh saat posting_gaji, jadi gaji bulan ini harus belum di-posting
            if (isset($biodata->trn_gaji_final->tanggal_posting)) {
                $skipped[] = [
                    "nik" => $trn_tunjangan->nik,
                    "message" => "Salary for this period is already posted, unpost the salary first"
                ];
                continue;
            }

            if (!isset($biodata->trn_template_gaji)) {
                $skipped[] = [
                    "nik" => $trn_tunjangan->nik,
                    "message" => "Salary template is not found"
                ];
                continue;
            }

            try {
                DB::beginTransaction();

                ## Tanggal bergabung / resign diambil lagi dari karyawan saat posting, supaya perubahan setelah row disimpan
                ## (contoh terminasi yang disetujui sesudah generate) ikut tersimpan dan dipakai perhitungan, tanpa generate ulang
                $tanggal_resign = !empty($biodata->tanggal_resign) && $biodata->tanggal_resign != "0000-00-00" ? $biodata->tanggal_resign : null;
                $trn_tunjangan->tanggal_bergabung = $biodata->tanggal_bergabung;
                $trn_tunjangan->tanggal_resign = $tanggal_resign;

                $hasil_hitung = $calculator->hitung($trn_tunjangan, $biodata, $tanggal_proses);

                ## Estimasi PPh-21 bulanan (gaji bulan lalu + rapel + bonus ini), disimpan sebagai baris PPh-21 / Tunjangan PPh-21 kalau ada di grup
                ## Tidak ada trn_gaji_final bulan lalu: gaji bulan lalu dihitung dengan hitung_gaji, bukan perhitungan baru
                $gaji_bulan_lalu = $pajak_estimator->adaGajiBulanLalu($biodata, $date_posting_last_month)
                    ? null
                    : $this->hitung_gaji_bulan_lalu($biodata, $date_posting_last_month);

                $pajak = $pajak_estimator->estimasi($trn_tunjangan, $biodata, $hasil_hitung, $date_posting, $date_posting_last_month, $gaji_bulan_lalu);

                foreach (array_merge($hasil_hitung, $pajak["detail"]) as $r) {
                    if ($r["upah"] == 0) {
                        continue;
                    }

                    $trn_tunjangan_detail = new TrnTunjanganDetailModel();
                    $trn_tunjangan_detail->id_trn_tunjangan = $trn_tunjangan->id;
                    $trn_tunjangan_detail->kode_komponen_gaji = $r["kode_komponen_gaji"];
                    $trn_tunjangan_detail->upah = $r["upah"];
                    $trn_tunjangan_detail->take_home_pay = $r["take_home_pay"];
                    $trn_tunjangan_detail->created_by = $nik;
                    $trn_tunjangan_detail->updated_by = $nik;
                    $trn_tunjangan_detail->save();
                }

                TrnTunjanganModel::where('id', $trn_tunjangan->id)->update([
                    "tanggal_posting" => Carbon::now()->format('Y-m-d'),
                    "tanggal_bergabung" => $trn_tunjangan->tanggal_bergabung,
                    "tanggal_resign" => $trn_tunjangan->tanggal_resign,
                    "total_income" => $pajak["total_income"],
                    "total_deduction" => $pajak["total_deduction"],
                    "total_thp" => $pajak["total_thp"],
                    "updated_at" => Carbon::now(),
                    "updated_by" => $nik
                ]);

                DB::commit();
                $posted[] = $trn_tunjangan->nik;
            } catch (Throwable $e) {
                DB::rollBack();
                Log::info($trn_tunjangan->nik);
                Log::info($e);

                $skipped[] = [
                    "nik" => $trn_tunjangan->nik,
                    "message" => "There is an error posting Bonus/Allowance"
                ];
            }
        }

        $res["message"] = "Bonus/Allowance has been posted";
        $res["data"] = [
            "posted" => $posted,
            "skipped" => $skipped
        ];
        $this->jsonTrue($res);
    }

    public function unposting_bonus_thr(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        ## id = trn_tunjangan row id(s) to unpost (one id or a list): exactly those rows, whatever their period, no date needed
        ## Without id: tanggal_periode = which rows are unposted (any date of the period month), the month of date when it is not sent
        $this->fieldValidation("Bonus/Allowance", $input, [
            "id" => "nullable",
            "date" => "nullable|date|required_without_all:tanggal_periode,id",
            "tanggal_periode" => "nullable|date|required_without_all:date,id"
        ]);

        $input_nik = $input["nik"] ?? [];
        $kode_perusahaan = $input["kode_perusahaan"] ?? [];
        $input_id = collect((array) ($input["id"] ?? []))->filter(fn($id): bool => is_numeric($id))->map(fn($id): int => (int) $id)->values()->all();

        if (count($input_id) > 0) {
            $date_posting = null;
            $trn_tunjangan_input = TrnTunjanganModel::with('detail')->whereIn('id', $input_id)->whereNotNull('tanggal_posting')->get();
        } else {
            $date_posting = $this->periode_bonus_thr(!empty($input["tanggal_periode"]) ? $input["tanggal_periode"] : $input["date"]);

            $trn_tunjangan_input = TrnTunjanganModel::with('detail')
                ->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year)->whereNotNull('tanggal_posting')
                ->where(function ($query) use ($input_nik, $kode_perusahaan) {
                    if (count($input_nik) > 0) {
                        $query->orWhereIn('nik', $input_nik);
                    }

                    if (count($kode_perusahaan) > 0) {
                        $query->orWhereHas('trn_detail_perusahaan', function ($query) use ($kode_perusahaan) {
                            $query->whereIn('kode_perusahaan', $kode_perusahaan);
                        });
                    }
                })->get();
        }

        $id_trn = [];
        $skipped = [];

        foreach ($trn_tunjangan_input as $trn_tunjangan) {
            ## Sama dengan unposting_gaji: yang sudah dibayar tidak bisa di-unposting
            if ($trn_tunjangan->detail->whereNotNull('tanggal_pembayaran')->isNotEmpty()) {
                $skipped[] = [
                    "nik" => $trn_tunjangan->nik,
                    "message" => "Bonus/Allowance is already paid"
                ];
                continue;
            }

            ## Gaji bulan ini sudah memasukkan bonus/THR, gaji harus di-unposting dahulu (bulan periode row ini sendiri)
            $periode_row = Carbon::parse($trn_tunjangan->tanggal_periode);
            $gaji_diposting = TrnGajiFinalModel::where('nik', $trn_tunjangan->nik)
                ->whereMonth('tanggal_periode', $periode_row->month)->whereYear('tanggal_periode', $periode_row->year)
                ->whereNotNull('tanggal_posting')->exists();

            if ($gaji_diposting) {
                $skipped[] = [
                    "nik" => $trn_tunjangan->nik,
                    "message" => "Salary for this period is already posted, unpost the salary first"
                ];
                continue;
            }

            $id_trn[] = $trn_tunjangan->id;
        }

        try {
            DB::beginTransaction();

            collect($id_trn)->chunk(1000)->each(function ($chunk) use ($nik) {
                TrnTunjanganDetailModel::whereIn('id_trn_tunjangan', $chunk->values()->all())->delete();

                TrnTunjanganModel::whereIn('id', $chunk->values()->all())->update([
                    "tanggal_posting" => null,
                    "total_income" => null,
                    "total_deduction" => null,
                    "total_thp" => null,
                    "updated_at" => Carbon::now(),
                    "updated_by" => $nik
                ]);
            });

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::info($e);
            $res["message"] = "There is an error unposting bonus/allowance";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfull unposting" . (isset($date_posting) ? " " . $date_posting->format('Y-m') : "");
        $res["data"] = [
            "unposted" => count($id_trn),
            "skipped" => $skipped
        ];
        $this->jsonTrue($res);
    }

    ## Kebalikan save_bonus_thr: menghapus hasil generate yang belum di-posting. Yang sudah di-posting dilewati, harus unposting dahulu
    ## id = trn_tunjangan row id(s): exactly those rows. Without id: tanggal_periode (or the month of date) plus optional nik, kode_perusahaan, id_grup_tunjangan
    public function ungenerate_bonus_thr(Request $request)
    {
        $input = $request->all();

        $this->fieldValidation("Bonus/Allowance", $input, [
            "id" => "nullable",
            "date" => "nullable|date|required_without_all:tanggal_periode,id",
            "tanggal_periode" => "nullable|date|required_without_all:date,id"
        ]);

        $input_nik = (array) ($input["nik"] ?? []);
        $kode_perusahaan = (array) ($input["kode_perusahaan"] ?? []);
        $id_grup_tunjangan = (array) ($input["id_grup_tunjangan"] ?? []);
        $input_id = collect((array) ($input["id"] ?? []))->filter(fn($id): bool => is_numeric($id))->map(fn($id): int => (int) $id)->values()->all();

        if (count($input_id) > 0) {
            $date_posting = null;
            $trn_tunjangan_input = TrnTunjanganModel::whereIn('id', $input_id)->get();
        } else {
            $date_posting = $this->periode_bonus_thr(!empty($input["tanggal_periode"]) ? $input["tanggal_periode"] : $input["date"]);

            $trn_tunjangan_input = TrnTunjanganModel::whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year)
                ->where(function ($query) use ($input_nik, $kode_perusahaan) {
                    if (count($input_nik) > 0) {
                        $query->orWhereIn('nik', $input_nik);
                    }

                    if (count($kode_perusahaan) > 0) {
                        $query->orWhereHas('trn_detail_perusahaan', function ($query) use ($kode_perusahaan) {
                            $query->whereIn('kode_perusahaan', $kode_perusahaan);
                        });
                    }
                })
                ->when(count($id_grup_tunjangan) > 0, function ($query) use ($id_grup_tunjangan) {
                    $query->whereIn('id_grup_tunjangan', $id_grup_tunjangan);
                })->get();
        }

        $id_trn = [];
        $skipped = [];

        foreach ($trn_tunjangan_input as $trn_tunjangan) {
            ## Yang sudah di-posting tidak boleh dihapus, harus unposting dahulu
            if (isset($trn_tunjangan->tanggal_posting)) {
                $skipped[] = [
                    "nik" => $trn_tunjangan->nik,
                    "message" => "Bonus/Allowance is already posted, unpost it first"
                ];
                continue;
            }

            $id_trn[] = $trn_tunjangan->id;
        }

        try {
            DB::beginTransaction();

            collect($id_trn)->chunk(1000)->each(function ($chunk) {
                TrnTunjanganDetailModel::whereIn('id_trn_tunjangan', $chunk->values()->all())->delete();
                TrnTunjanganModel::whereIn('id', $chunk->values()->all())->delete();
            });

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res["message"] = "There is an error ungenerating bonus/allowance";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfull ungenerate" . (isset($date_posting) ? " " . $date_posting->format('Y-m') : "");
        $res["data"] = [
            "ungenerated" => count($id_trn),
            "skipped" => $skipped
        ];
        $this->jsonTrue($res);
    }

    public function delete_bonus_thr(Request $request)
    {
        $input = $request->all();

        TrnTunjanganModel::where('id', $input["id"])->delete();

        $res["messsage"] = "Successfully delete Bonus/Allowance data";
        $this->jsonTrue($res);
    }

    public function payment_bonus_thr(Request $request)
    {
        $input = $request->all();

        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $curr_date = Carbon::parse($input["date"]);

        $trn_tunjangan_detail = TrnTunjanganDetailModel::with([
            'trn_tunjangan',
            'komponen_gaji'
        ])->whereHas('komponen_gaji', function ($query) use ($input) {
            $query->where('tipe_pembayaran', $input["payment_type"]);
        })->whereHas('trn_tunjangan', function ($query) use ($curr_date) {
            ## Rows of the chosen period (tanggal_periode), not the day posting was done (tanggal_posting is today's date):
            ## a December period posted in November must be found with a December date
            $query->whereNotNull('tanggal_posting')
                ->whereMonth('tanggal_periode', $curr_date->month)
                ->whereYear('tanggal_periode', $curr_date->year);
        })->get();

        if (count($trn_tunjangan_detail) <= 0) {
            $res["message"] = "No Bonus/Allowance found";
            $this->jsonFalse($res);
        }

        $id_trn_tunjangan_detail = $trn_tunjangan_detail->pluck('id')->toArray();

        TrnTunjanganDetailModel::whereIn('id', $id_trn_tunjangan_detail)->whereNull('tanggal_pembayaran')->update([
            "tanggal_pembayaran" => $input["payment_date"],
            "updated_by" => $nik
        ]);

        $res["message"] = "Bonus/Allowance has been paid";
        $this->jsonTrue($res);
    }

    public function generate_gaji(Request $request)
    {
        $input = $request->all();

        $curr_date = Carbon::parse($input["date"]);
        $curr_month = Carbon::parse($curr_date->year . "-" . $curr_date->month . "-01");
        $last_month = $curr_month->copy()->addMonths(-1);

        $posting_period = TrnCutoffDateModel::whereYear('date', $curr_month->year)->whereMonth('date', $curr_month->month)->first();
        $date_posting = Carbon::parse($posting_period->date);
        $posting_period_last_month = TrnCutoffDateModel::whereyear('date', $last_month->year)->whereMonth('date', $last_month->month)->first();
        $date_posting_last_month = Carbon::parse($posting_period_last_month->date);

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan_one' => function ($query) use ($date_posting) {
                $query->with([
                    'detail_perusahaan' => function ($query) {
                        $query->with([
                            'perusahaan',
                            'lokasi'
                        ]);
                    }
                ])->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                });
            },
            'trn_gaji_final' => function ($query) use ($date_posting) {
                $query->with(['detail'])->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            },
            'riwayat_posisi_one' => function ($query) use ($date_posting) {
                $query->with([
                    'trn_posisi' => function ($query) {
                        $query->with([
                            'trn_department' => function ($query) {
                                $query->with([
                                    'department',
                                    'lokasi'
                                ]);
                            },
                            'posisi'
                        ]);
                    }
                ])->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                });
            },
            'riwayat_tingkat_jabatan_one' => function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                });
            },
            'riwayat_tipe_karyawan_one' => function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                });
            },

            'riwayat_detail_perusahaan.detail_perusahaan' => function ($query) {
                $query->with([
                    'perusahaan',
                    'lokasi'
                ]);
            },
            'riwayat_posisi' => function ($query) {
                $query->with([
                    'trn_posisi' => function ($query) {
                        $query->with([
                            'trn_department' => function ($query) {
                                $query->with([
                                    'department',
                                    'lokasi'
                                ]);
                            },
                            'posisi'
                        ]);
                    }
                ]);
            },
            'riwayat_tingkat_jabatan',
            'riwayat_tipe_karyawan.tipe_karyawan',

            'riwayat_detail_perusahaan_first',
            'riwayat_posisi_first',
            'riwayat_tingkat_jabatan_first',
            'riwayat_tipe_karyawan_first',

        ])->where(function ($query) use ($input) {
            if (count($input["kode_perusahaan"]) > 0) {
                $query->whereHas(
                    'riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                    }
                );
            }
        })->where(function ($query) use ($date_posting, $date_posting_last_month) {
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
        })->whereHas('trn_template_gaji')->get()->map(function ($item) use ($date_posting) {

            if (!isset($item->riwayat_detail_perusahaan_one)) {
                Log::info($item->nik);
            }

            if (!isset($item->riwayat_posisi_one)) {
                Log::info($item->nik);
            }

            if (!isset($item->riwayat_tingkat_jabatan_one)) {
                Log::info($item->nik);
            }

            if (!isset($item->riwayat_tipe_karyawan_one)) {
                Log::info($item->nik);
            }

            return [
                "nik" => $item->nik,
                "nama" => $item->nama,
                "tanggal_periode" => $date_posting->format('Y-m-d'),
                "tanggal_bergabung" => $item->tanggal_bergabung,
                "tanggal_resign" => $item->tanggal_resign,
                "id_detail_perusahaan" => !isset($item->riwayat_detail_perusahaan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_detail_perusahaan->detail_perusahaan->id : $item->riwayat_detail_perusahaan_one->detail_perusahaan->id,
                "kode_perusahaan" => !isset($item->riwayat_detail_perusahaan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->kode : $item->riwayat_detail_perusahaan_one->detail_perusahaan->perusahaan->kode,
                "nama_perusahaan" => !isset($item->riwayat_detail_perusahaan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_detail_perusahaan->detail_perusahaan->perusahaan->nama : $item->riwayat_detail_perusahaan_one->detail_perusahaan->perusahaan->nama,
                "kode_lokasi_payroll" => !isset($item->riwayat_detail_perusahaan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_detail_perusahaan->detail_perusahaan->lokasi->kode : $item->riwayat_detail_perusahaan_one->detail_perusahaan->lokasi->kode,
                "nama_lokasi_payroll" => !isset($item->riwayat_detail_perusahaan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_detail_perusahaan->detail_perusahaan->lokasi->nama : $item->riwayat_detail_perusahaan_one->detail_perusahaan->lokasi->nama,
                "id_trn_posisi" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->id : $item->riwayat_posisi_one->trn_posisi->id,
                "kode_posisi" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->posisi->kode : $item->riwayat_posisi_one->trn_posisi->posisi->kode,
                "nama_posisi" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->posisi->nama : $item->riwayat_posisi_one->trn_posisi->posisi->nama,
                "id_trn_department" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->trn_department->id : $item->riwayat_posisi_one->trn_posisi->trn_department->id,
                "kode_department" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->trn_department->department->kode : $item->riwayat_posisi_one->trn_posisi->trn_department->department->kode,
                "nama_department" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->trn_department->department->nama : $item->riwayat_posisi_one->trn_posisi->trn_department->department->nama,
                "kode_lokasi_fisik" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->trn_department->lokasi->kode : $item->riwayat_posisi_one->trn_posisi->trn_department->lokasi->kode,
                "nama_lokasi_fisik" => !isset($item->riwayat_posisi_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_posisi->trn_posisi->trn_department->lokasi->nama : $item->riwayat_posisi_one->trn_posisi->trn_department->lokasi->nama,
                "kode_tingkat_jabatan" => !isset($item->riwayat_tingkat_jabatan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_tingkat_jabatan->kode_tingkat_jabatan : $item->riwayat_tingkat_jabatan_one->kode_tingkat_jabatan,
                "kode_tipe_karyawan" => !isset($item->riwayat_tipe_karyawan_one) && $item->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $item->riwayat_tipe_karyawan->tipe_karyawan->kode : $item->riwayat_tipe_karyawan_one->kode_tipe_karyawan,
                "is_posted" => isset($item->trn_gaji_final) && isset($item->trn_gaji_final->tanggal_posting) ? true : false
            ];
        });

        $trn_gaji_final = TrnGajiFinalModel::with([
            'biodata',
            'detail_perusahaan' => function ($query) {
                $query->with([
                    'perusahaan',
                    'lokasi'
                ]);
            },
            'trn_posisi' => function ($query) {
                $query->with([
                    'trn_department' => function ($query) {
                        $query->with([
                            'department',
                            'lokasi'
                        ]);
                    },
                    'posisi'
                ]);
            },
        ])->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year)->get()->map(function ($item) use ($date_posting) {
            return [
                "nik" => $item->biodata->nik,
                "nama" => $item->biodata->nama,
                "tanggal_periode" => $date_posting->format('Y-m-d'),
                "tanggal_bergabung" => $item->biodata->tanggal_bergabung,
                "tanggal_resign" => $item->biodata->tanggal_resign,
                "id_detail_perusahaan" => $item->detail_perusahaan->id,
                "kode_perusahaan" => $item->detail_perusahaan->perusahaan->kode,
                "nama_perusahaan" => $item->detail_perusahaan->perusahaan->nama,
                "kode_lokasi_payroll" => $item->detail_perusahaan->lokasi->kode,
                "nama_lokasi_payroll" => $item->detail_perusahaan->lokasi->nama,
                "id_trn_posisi" => $item->trn_posisi->id,
                "kode_posisi" => $item->trn_posisi->posisi->kode,
                "nama_posisi" => $item->trn_posisi->posisi->nama,
                "id_trn_department" => $item->trn_posisi->trn_department->id,
                "kode_department" => $item->trn_posisi->trn_department->department->kode,
                "nama_department" => $item->trn_posisi->trn_department->department->nama,
                "kode_lokasi_fisik" => $item->trn_posisi->trn_department->lokasi->kode,
                "nama_lokasi_fisik" => $item->trn_posisi->trn_department->lokasi->nama,
                "kode_tingkat_jabatan" => $item->kode_tingkat_jabatan,
                "kode_tipe_karyawan" => $item->kode_tipe_karyawan,
                "is_posted" => isset($item->tanggal_posting) ? true : false
            ];
        });

        if (count($biodata) <= 0) {
            $res["data"] = [];
            $this->jsonTrue($res);
        }

        $nik_generated = $biodata->pluck('nik')->toArray();
        $nik_final = $trn_gaji_final->pluck('nik')->toArray();

        $diff_add = array_values(array_diff($nik_generated, $nik_final));
        $diff_remove = array_values(array_diff($nik_final, $nik_generated));
        $diff_change = array_values(array_intersect($nik_generated, $nik_final));

        $array_add = array_map(function ($item) {
            $item["status"] = "add";
            return $item;
        }, array_values(array_filter($biodata->toArray(), function ($item) use ($diff_add) {
            return !$item["is_posted"] && in_array($item["nik"], $diff_add);
        })));

        $array_remove = array_map(function ($item) {
            $item["status"] = "remove";
            return $item;
        }, array_values(array_filter($biodata->toArray(), function ($item) use ($diff_remove) {
            return !$item["is_posted"] && in_array($item["nik"], $diff_remove);
        })));

        $array_change = [];
        $array_change_generated = array_values(array_filter($biodata->toArray(), function ($item) use ($diff_change) {
            return !$item["is_posted"] && in_array($item["nik"], $diff_change);
        }));
        $array_change_generated = collect($array_change_generated)->keyBy("nik");

        $array_change_final = array_values(array_filter($trn_gaji_final->toArray(), function ($item) use ($diff_change) {
            return !$item["is_posted"] && in_array($item["nik"], $diff_change);
        }));
        $array_change_final = collect($array_change_final)->keyBy("nik");

        foreach ($array_change_generated as $nik => $arr) {
            if ($arr != $array_change_final[$nik]) {
                $arr["status"] = "change";
                $array_change[] = $arr;
            }
        }

        $result = array_merge($array_add, $array_remove, $array_change);
        usort($result, function ($a, $b) {
            return $a["nik"] <=> $b["nik"];
        });

        $res["data"] = $result;
        $this->jsonTrue($res);
    }

    ## Kebalikan dari save_gaji_final: hapus gaji yang sudah digenerate untuk satu periode, selama belum diposting / dibayar
    public function ungenerate_gaji(Request $request): void
    {
        $input = $request->all();

        $date = $input["date"] ?? '';
        $kode_perusahaan = is_array($input["kode_perusahaan"] ?? null) ? $input["kode_perusahaan"] : [];
        $list_nik = is_array($input["nik"] ?? null) ? $input["nik"] : [];

        if ($date === '') {
            $res["message"] = "Date is required!";
            $this->jsonFalse($res);
        }

        $curr_date = Carbon::parse($date);

        ## A refusal found inside the transaction: roll back first, then send the message
        $refuse = null;
        $trn_gaji_final = collect();

        try {
            DB::beginTransaction();

            ## Same lock as save_gaji_final, so an ungenerate and a save of the same month cannot interleave.
            ## A month without a cutoff row has nothing to lock and is ungenerated as before
            TrnCutoffDateModel::whereMonth('date', $curr_date->month)->whereYear('date', $curr_date->year)->lockForUpdate()->first();

            $trn_gaji_final = TrnGajiFinalModel::with(['detail'])
                ->whereMonth('tanggal_periode', $curr_date->month)
                ->whereYear('tanggal_periode', $curr_date->year)
                ->where(function ($query) use ($kode_perusahaan, $list_nik) {
                    if (count($kode_perusahaan) > 0) {
                        $query->whereHas('detail_perusahaan', function ($query) use ($kode_perusahaan) {
                            $query->whereIn('kode_perusahaan', $kode_perusahaan);
                        });
                    }
                    if (count($list_nik) > 0) {
                        $query->whereIn('nik', $list_nik);
                    }
                })->get();

            if (count($trn_gaji_final) <= 0) {
                $refuse = ["message" => "Generated salary not found"];
            } else {
                ## Gaji yang sudah diposting atau sudah ada komponen yang dibayar tidak boleh dihapus
                $locked = $trn_gaji_final->filter(function ($item) {
                    return isset($item->tanggal_posting) || $item->detail->whereNotNull('tanggal_bayar')->count() > 0;
                });

                ## Same rule as TrnGajiFinalModel::sudahDikunci: an employee with a posted or paid salary in a LATER month is locked too.
                ## One query for all employees, not one per employee
                $nik_terkunci = $locked->pluck('nik')->all();
                $nik_later = TrnGajiFinalModel::whereIn('nik', $trn_gaji_final->pluck('nik')->all())
                    ->where('tanggal_periode', '>', $curr_date->copy()->lastOfMonth()->format('Y-m-d'))
                    ->where(function ($query) {
                        $query->whereNotNull('tanggal_posting')->orWhereHas('detail', function ($query) {
                            $query->whereNotNull('tanggal_bayar');
                        });
                    })->pluck('nik')->all();
                $nik_terkunci = array_values(array_unique(array_merge($nik_terkunci, $nik_later)));

                if (count($nik_terkunci) > 0) {
                    $refuse = ["message" => "Salary already posted or paid, unposting is required first", "nik" => $nik_terkunci];
                }
            }

            if ($refuse !== null) {
                DB::rollBack();
            } else {
                foreach ($trn_gaji_final as $item) {
                    TrnGajiFinalDetailModel::where('id_trn_gaji', $item->id)->delete();
                    $item->delete();
                }
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            Log::error($e);
            $res["message"] = "Ungenerate salary failed";
            $this->jsonFalse($res);
        }

        if ($refuse !== null) {
            $this->jsonFalse($refuse);
        }

        $res["message"] = "Salary ungenerated successfully";
        $res["total"] = count($trn_gaji_final);
        $this->jsonTrue($res);
    }

    public function save_gaji_final(Request $request)
    {
        $input = $request->all();

        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $curr_date = Carbon::parse($input["date"]);
        $rows = is_array($input["data"] ?? null) ? $input["data"] : [];
        $list_nik = array_values(array_unique(array_column($rows, "nik")));

        ## A refusal found inside the transaction: roll back first, then send the message
        $refuse = null;

        try {
            DB::beginTransaction();

            ## The lock on the month's cutoff row queues every save and ungenerate of that month,
            ## so two requests cannot both read "no row yet" and both insert
            $periode = TrnCutoffDateModel::whereMonth('date', $curr_date->month)->whereYear('date', $curr_date->year)->lockForUpdate()->first();

            if (!isset($periode)) {
                $refuse = ["message" => "Cutoff period not found"];
            } else {
                ## trn_cutoff_period only has the column "date", so month and year come from it
                $periode_date = Carbon::parse($periode->date);

                ## Salary already generated for this month, per NIK (a NIK can still have more than one row from older saves)
                $existing = TrnGajiFinalModel::whereIn('nik', $list_nik)
                    ->whereMonth('tanggal_periode', $periode_date->month)->whereYear('tanggal_periode', $periode_date->year)
                    ->get()->groupBy('nik');

                ## Same rule as ungenerate_gaji / TrnGajiFinalModel::sudahDikunci: a posted or paid salary in this month or a later one is never replaced
                $nik_terkunci = TrnGajiFinalModel::whereIn('nik', $list_nik)
                    ->where('tanggal_periode', '>=', $periode_date->copy()->firstOfMonth()->format('Y-m-d'))
                    ->where(function ($query) {
                        $query->whereNotNull('tanggal_posting')->orWhereHas('detail', function ($query) {
                            $query->whereNotNull('tanggal_bayar');
                        });
                    })->pluck('nik')->unique()->values()->all();

                ## "add" is for an employee without salary in this month, so an existing row means it was already generated
                $nik_sudah_dibuat = [];
                foreach ($rows as $data) {
                    if (($data["status"] ?? null) == "add" && $existing->has($data["nik"])) {
                        $nik_sudah_dibuat[] = $data["nik"];
                    }
                }

                if (count($nik_terkunci) > 0) {
                    $refuse = ["message" => "Salary already posted or paid, unposting is required first", "nik" => $nik_terkunci];
                } else if (count($nik_sudah_dibuat) > 0) {
                    $refuse = ["message" => "Salary for this period has already been generated, ungenerate it first", "nik" => array_values(array_unique($nik_sudah_dibuat))];
                }
            }

            if ($refuse !== null) {
                DB::rollBack();
            } else {
                foreach ($rows as $data) {

                    ## change / remove: replace the generated salary, its detail rows go first (no cascade on the foreign key)
                    foreach ($existing->get($data["nik"], collect()) as $old) {
                        TrnGajiFinalDetailModel::where('id_trn_gaji', $old->id)->delete();
                        $old->delete();
                    }

                    if (($data["status"] ?? null) == "remove") {
                        continue;
                    }

                    $trn_gaji_final = new TrnGajiFinalModel();

                    $trn_gaji_final->nik = $data["nik"];
                    $trn_gaji_final->tanggal_periode = $data["tanggal_periode"];
                    $trn_gaji_final->tanggal_bergabung = $data["tanggal_bergabung"];
                    $trn_gaji_final->tanggal_resign = $data["tanggal_resign"];
                    $trn_gaji_final->id_detail_perusahaan = $data["id_detail_perusahaan"];
                    $trn_gaji_final->id_trn_posisi = $data["id_trn_posisi"];
                    $trn_gaji_final->kode_tingkat_jabatan = $data["kode_tingkat_jabatan"];
                    $trn_gaji_final->kode_tipe_karyawan = $data["kode_tipe_karyawan"];
                    $trn_gaji_final->created_by = $nik;
                    $trn_gaji_final->updated_by = $nik;
                    $trn_gaji_final->save();
                }
                DB::commit();
            }
        } catch (Throwable $e) {
            DB::rollBack();
            ## Duplicate key (errno 1062) on uq_trn_gaji_final_nik_periode: the database refused a second row for this NIK and month
            if ($e instanceof QueryException && ($e->errorInfo[1] ?? null) == 1062) {
                $res["message"] = "Salary for this period has already been generated, ungenerate it first";
                $this->jsonFalse($res);
            }
            Log::error($e);
            $res["message"] = "Save allowance failed";
            $this->jsonFalse($res);
        }

        if ($refuse !== null) {
            $this->jsonFalse($refuse);
        }

        $res["message"] = "Successfully save salary";
        $this->jsonTrue($res);
    }

    public function perusahaan_generate_gaji_final(Request $request)
    {
        $input = $request->all();

        $curr_date = Carbon::parse($input["date"]);

        $trn_gaji_final = TrnGajiFinalModel::with([
            'biodata' => function ($query) {
                $query->with([
                    'riwayat_detail_perusahaan.detail_perusahaan'
                ]);
            }
        ])->whereMonth('tanggal_periode', $curr_date->month)->whereYear('tanggal_periode', $curr_date->year)->get();

        $perusahaan = $trn_gaji_final->pluck('biodata.riwayat_detail_perusahaan.detail_perusahaan.kode_perusahaan')->toArray();

        $perusahaan_gaji_final = PerusahaanModel::whereIn('kode', $perusahaan)->get();

        $res["data"] = $perusahaan_gaji_final;
        $this->jsonTrue($res);
    }

    public function trn_gaji_final(Request $request)
    {
        $input = $request->all();

        $date_proses = Carbon::parse($input["date"]);

        $curr_date = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $date_proses->month)->whereYear('date', $date_proses->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $date_proses->copy()->addMonth(-1)->month)->whereYear('date', $date_proses->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        $text_input = [];
        if (isset($input["text"])) {
            $text_input = explode(";", $input["text"]);
        }

        $biodata = BiodataModel::with([
            'trn_gaji_final' => function ($query) use ($date_proses) {
                $query->with([
                    'detail.komponen_gaji',
                    'detail_perusahaan' => function ($query) {
                        $query->with([
                            'perusahaan',
                            'lokasi',
                        ]);
                    },
                    'trn_posisi.trn_department' => function ($query) {
                        $query->with([
                            'department',
                            'lokasi'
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
            'riwayat_tipe_karyawan_first'
        ])->whereHas('trn_gaji_final', function ($query) use ($date_proses, $date_posting_last_month) {
            ## resign date as saved on the period's salary, not the current biodata, so a termination entered later
            ## does not change who is shown in a past period
            $query->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year)
                ->where(function ($query) use ($date_posting_last_month) {
                    $query->whereNull('tanggal_resign')->orWhere('tanggal_resign', '>', $date_posting_last_month->format('Y-m-d'));
                });
        })->when(isset($input["type"]), function ($query) use ($input, $date_proses) {
            if ($input["type"] == "unposted") {
                $query->whereHas('trn_gaji_final', function ($query) use ($date_proses) {
                    $query->whereNull('tanggal_posting')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
                });
            } else if ($input["type"] == "posted") {
                $query->whereHas('trn_gaji_final', function ($query) use ($date_proses) {
                    $query->whereNotNull('tanggal_posting')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year);
                });
            } else if ($input["type"] == "unpaid") {
                $query->whereHas('trn_gaji_final', function ($query) use ($date_proses) {
                    $query->whereNotNull('tanggal_posting')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year)->whereHas('detail', function ($query) use ($date_proses) {
                        $query->whereNull('tanggal_bayar');
                    });
                });
            } else if ($input["type"] == "paid") {
                $query->whereHas('trn_gaji_final', function ($query) use ($date_proses) {
                    $query->whereNotNull('tanggal_posting')->whereMonth('tanggal_periode', $date_proses->month)->whereYear('tanggal_periode', $date_proses->year)->whereDoesntHave('detail', function ($query) use ($date_proses) {
                        $query->whereNull('tanggal_bayar');
                    });
                });
            }
        })->when(isset($input["text"]), function ($query) use ($text_input) {
            $query->where(function ($query) use ($text_input) {
                foreach ($text_input as $index => $text) {
                    if ($index == 0) {
                        $query->where(function ($query) use ($text) {
                            $query->where('nik', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%')->orWhereHas('riwayat_detail_perusahaan_one.detail_perusahaan', function ($query) use ($text) {
                                $query->whereHas('perusahaan', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                });
                            })->orWhereHas('riwayat_posisi.trn_posisi.trn_department', function ($query) use ($text) {
                                $query->whereHas('department', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                });
                            })->orWhereHas('riwayat_tingkat_jabatan', function ($query) use ($text) {
                                $query->where('kode_tingkat_jabatan', 'LIKE', '%' . $text . '%');
                            })->orWhereHas('riwayat_tipe_karyawan', function ($query) use ($text) {
                                $query->where('kode_tipe_karyawan', 'LIKE', '%' . $text . '%');
                            });
                        });
                    } else {
                        $query->orWhere(function ($query) use ($text) {
                            $query->where('nik', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%')->orWhereHas('riwayat_detail_perusahaan_one.detail_perusahaan', function ($query) use ($text) {
                                $query->whereHas('perusahaan', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                });
                            })->orWhereHas('riwayat_posisi.trn_posisi.trn_department', function ($query) use ($text) {
                                $query->whereHas('department', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                })->orWhereHas('lokasi', function ($query) use ($text) {
                                    $query->where('kode', 'LIKE', '%' . $text . '%')->orWhere('nama', 'LIKE', '%' . $text . '%');
                                });
                            })->orWhereHas('riwayat_tingkat_jabatan', function ($query) use ($text) {
                                $query->where('kode_tingkat_jabatan', 'LIKE', '%' . $text . '%');
                            })->orWhereHas('riwayat_tipe_karyawan', function ($query) use ($text) {
                                $query->where('kode_tipe_karyawan', 'LIKE', '%' . $text . '%');
                            });
                        });
                    }
                }
            });
        })->orderBy('nik')->paginate($input["limit"] ?? 10);

        $biodata->setCollection(
            $biodata->getCollection()->map(function ($item) use ($date_posting, $date_posting_last_month) {

                $upah = 0;
                if (isset($item->trn_gaji_final)) {
                    foreach ($item->trn_gaji_final->detail as $detail) {
                        if ($detail->komponen_gaji->take_home_pay == 1) {
                            if ($detail->komponen_gaji->iod == "Income") {
                                $upah += $detail->upah;
                            } else {
                                $upah -= $detail->upah;
                            }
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
                    ->map(fn($date) => Carbon::parse($date))
                    ->min();

                $end_of_month = $date_posting_last_month->copy()->endOfMonth();

                if ($lowest->gt($date_posting_last_month) && $lowest->lte($end_of_month)) {
                    if (isset($item->trn_gaji_final_rapel) && count($item->trn_gaji_final_rapel) > 0) {
                        foreach ($item->trn_gaji_final_rapel as $trn_gaji_final_rapel) {
                            foreach ($trn_gaji_final_rapel->detail as $detail) {
                                if ($detail->komponen_gaji->take_home_pay == 1) {
                                    if ($detail->komponen_gaji->iod == "Income") {
                                        $upah += $detail->upah;
                                    } else {
                                        $upah -= $detail->upah;
                                    }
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
                    ## join / resign date as saved on the period's salary (trn_gaji_final), same as the company / position below
                    "tanggal_bergabung" => $item->trn_gaji_final?->tanggal_bergabung,
                    "tanggal_resign" => $item->trn_gaji_final?->tanggal_resign,
                    "id_detail_perusahaan" => $item->trn_gaji_final->detail_perusahaan->id,
                    "kode_perusahaan" => $item->trn_gaji_final->detail_perusahaan->perusahaan->kode,
                    "nama_perusahaan" => $item->trn_gaji_final->detail_perusahaan->perusahaan->nama,
                    "kode_lokasi_payroll" => $item->trn_gaji_final->detail_perusahaan->lokasi->kode,
                    "nama_lokasi_payroll" => $item->trn_gaji_final->detail_perusahaan->lokasi->nama,
                    "id_trn_posisi" => $item->trn_gaji_final->trn_posisi->id,
                    "kode_posisi" => $item->trn_gaji_final->trn_posisi->posisi->kode,
                    "nama_posisi" => $item->trn_gaji_final->trn_posisi->posisi->nama,
                    "id_trn_department" => $item->trn_gaji_final->trn_posisi->trn_department->id,
                    "kode_department" => $item->trn_gaji_final->trn_posisi->trn_department->department->kode,
                    "nama_department" => $item->trn_gaji_final->trn_posisi->trn_department->department->nama,
                    "kode_lokasi_fisik" => $item->trn_gaji_final->trn_posisi->trn_department->lokasi->kode,
                    "nama_lokasi_fisik" => $item->trn_gaji_final->trn_posisi->trn_department->lokasi->nama,
                    "kode_tingkat_jabatan" => $item->trn_gaji_final->kode_tingkat_jabatan,
                    "kode_tipe_karyawan" => $item->trn_gaji_final->kode_tipe_karyawan,
                    "upah" => isset($item->trn_gaji_final) ? $upah : null,
                    "is_posted" => isset($item->trn_gaji_final) && isset($item->trn_gaji_final->tanggal_posting) ? true : false
                ];
            })
        );

        $res["data"] = $biodata->items();
        $res["current_page"] = $biodata->currentPage();
        $res["total_page"] = $biodata->lastPage();
        $res["total_data"] = $biodata->total();
        $this->jsonTrue($res);
    }

    public function trn_gaji_final_detail(Request $request)
    {
        $input = $request->all();

        $trn_gaji_final_detail = TrnGajiFinalDetailModel::with([
            'trn_gaji_final',
            'komponen_gaji'
        ])->where('id_trn_gaji', $input["id"])->get()->map(function ($item) {
            return [
                "id" => $item->id,
                "nik" => $item->trn_gaji_final->nik,
                "id_trn_gaji" => $item->trn_gaji_final->id,
                "tanggal_periode" => $item->trn_gaji_final->tanggal_periode,
                "kode_komponen_gaji" => $item->komponen_gaji->kode,
                "nama_komponen_gaji" => $item->komponen_gaji->nama,
                "iod" => $item->komponen_gaji->iod,
                "type" => $item->komponen_gaji->type,
                "upah" => $item->upah,
                "tanggal_pembayaran" => $item->tanggal_bayar,
                "take_home_pay" => $item->komponen_gaji->take_home_pay,
                "is_paid" => isset($item->tanggal_bayar) ? true : false
            ];
        });

        $trn_gaji_final = TrnGajiFinalModel::where('id', $input["id"])->first();

        $tanggal_periode = Carbon::parse($trn_gaji_final->tanggal_periode);
        $nik = $trn_gaji_final->nik;

        $cutoff = TrnCutoffDateModel::whereMonth('date', $tanggal_periode->month)->whereYear('date', $tanggal_periode->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $tanggal_periode->copy()->addMonth(-1)->month)->whereYear('date', $tanggal_periode->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        $trn_gaji_final_rapel = [];

        $biodata = BiodataModel::with([
            'riwayat_detail_perusahaan_first',
            'riwayat_posisi_first',
            'riwayat_tingkat_jabatan_first',
            'riwayat_tipe_karyawan_first'
        ])->where('nik', $nik)->first();

        $tanggal_awal = collect([
            $biodata->riwayat_detail_perusahaan_first->tanggal_awal,
            $biodata->riwayat_posisi_first->tanggal_awal,
            $biodata->riwayat_tingkat_jabatan_first->tanggal_awal,
            $biodata->riwayat_tipe_karyawan_first->tanggal_awal
        ]);

        $lowest = $tanggal_awal->filter()
            ->map(fn($date) => Carbon::parse($date))
            ->min();

        if ($lowest->gt($date_posting_last_month)) {
            $trn_gaji_final_rapel = TrnGajiFinalDetailModel::with([
                'trn_gaji_final',
                'komponen_gaji'
            ])->whereHas("trn_gaji_final", function ($query) use ($nik, $tanggal_periode) {
                $query->where(function ($query) use ($tanggal_periode) {
                    $query->whereYear('tanggal_periode', "<", $tanggal_periode->year)->orWhere(function ($query) use ($tanggal_periode) {
                        $query->whereYear("tanggal_periode", $tanggal_periode->year)->whereMonth("tanggal_periode", "<", $tanggal_periode->month);
                    });
                })->where('nik', $nik);
            })->where(function ($query) use ($tanggal_periode) {
                $query->whereNull("tanggal_bayar")->orWhere(function ($query) use ($tanggal_periode) {
                    $query->whereYear("tanggal_bayar", $tanggal_periode->year)->whereMonth("tanggal_bayar", $tanggal_periode->month);
                });
            })->get()->map(function ($item) {
                return [
                    "id" => $item->id,
                    "nik" => $item->trn_gaji_final->nik,
                    "id_trn_gaji" => $item->trn_gaji_final->id,
                    "tanggal_periode" => $item->trn_gaji_final->tanggal_periode,
                    "kode_komponen_gaji" => $item->komponen_gaji->kode,
                    "nama_komponen_gaji" => $item->komponen_gaji->nama,
                    "iod" => $item->komponen_gaji->iod,
                    "type" => $item->komponen_gaji->type,
                    "upah" => $item->upah,
                    "tanggal_pembayaran" => $item->tanggal_bayar,
                    "take_home_pay" => $item->komponen_gaji->take_home_pay,
                    "is_paid" => isset($item->tanggal_bayar) ? true : false
                ];
            });
        }

        if (count($trn_gaji_final_detail) > 0) {
            $trn_gaji_final_detail = $trn_gaji_final_detail->merge($trn_gaji_final_rapel);
        } else {
            $trn_gaji_final_detail = $trn_gaji_final_rapel;
        }

        $income = 0;
        $deduction = 0;

        $result = collect([]);

        if (count($trn_gaji_final_detail) > 0) {
            $trn_gaji_final_detail = $trn_gaji_final_detail->sortBy("kode_komponen_gaji")->values();

            foreach ($trn_gaji_final_detail as $trn) {
                if ($trn["iod"] == "Income") {
                    if ($trn["take_home_pay"] == 1) {
                        $income += $trn["upah"];
                    }
                } else {
                    if ($trn["take_home_pay"] == 1) {
                        $deduction += $trn["upah"];
                    }
                }

                $index = $result->search(
                    fn($item) => $item['kode_komponen_gaji'] === $trn["kode_komponen_gaji"]
                );

                if ($index === false) {
                    $result[] = $trn;
                } else {
                    $temp = $result->get($index);
                    $temp['upah'] += $trn['upah'];
                    $result->put($index, $temp);
                }
            }
        }

        $res["data"] = [
            "data" => $result,
            "income" => $income,
            "deduction" => $deduction,
            "total" => $income - $deduction
        ];
        $this->jsonTrue($res);
    }

    public function posting_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $process_month = Carbon::parse($input["date"]);
        $curr_month = Carbon::parse($process_month->year . "-" . $process_month->month . "-01");
        $curr_month_last_day = $curr_month->copy()->endOfMonth();

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $process_month->copy()->addMonth(-1)->month)->whereYear('date', $process_month->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        ## Biaya jabatan yang berlaku di tanggal posting (tahun_berlaku sudah diganti tanggal_awal - tanggal_akhir)
        $biaya_jabatan_check = BiayaJabatanModel::where('aktif', 1)->berlaku($date_posting)->orderBy('tanggal_awal', 'desc')->first();
        $ptkp = PTKPModel::berlaku($date_posting)->get();
        $pph_pajak_final = PPHPajakModel::berlaku($date_posting)->orderBy('pendapatan_mulai')->get();

        $biodata_input = BiodataModel::with($this->biodata_gaji_relations($date_posting, $date_posting_last_month, $curr_month, $curr_month_last_day))->where(function ($query) use ($input) {
            if (count($input['nik']) > 0 && count($input["kode_perusahaan"]) > 0) {
                $query->whereIn('nik', $input['nik'])->orWhereHas(
                    'riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                    }
                );
            } else if (count($input["nik"]) > 0) {
                $query->whereIn("nik", $input["nik"]);
            } else if (count($input["kode_perusahaan"]) > 0) {
                $query->whereHas(
                    'riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                    }
                );
            }
        })->where(function ($query) use ($date_posting, $date_posting_last_month) {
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
        })->whereHas('trn_template_gaji')->get();

        $biodata_input = $biodata_input->filter(function ($item) use ($date_posting) {
            $join_date = collect([
                $item->riwayat_detail_perusahaan_first->tanggal_awal,
                $item->riwayat_posisi_first->tanggal_awal,
                $item->riwayat_tingkat_jabatan_first->tanggal_awal,
                $item->riwayat_tipe_karyawan_first->tanggal_awal
            ]);

            $lowest = $join_date->filter()->map(fn($date) => Carbon::parse($date))->min();

            return $item->trn_gaji_final !== null && $lowest->lte($date_posting);
        })->values();

        /** @var array $posted_nik */
        $posted_nik = [];

        foreach ($biodata_input as $bio_idx => $biodata) {
            try {

                if (isset($biodata->trn_gaji_final->tanggal_posting)) {
                    continue;
                }

                DB::connection('payroll_2026')->beginTransaction();
                $result = $this->hitung_gaji($request, $biodata);

                $gaji = $result["result"];
                $join_date = $result["join_date"];
                $salary_schedule_id = $result["salary_schedule_id"];

                $pph = $this->hitung_pajak($gaji, $biodata, $date_posting, $date_posting_last_month, $join_date, $biaya_jabatan_check, $ptkp, $pph_pajak_final, $nik);

                $adjustment_result = $this->hitung_tambahan($pph, $biodata, $date_posting, $date_posting_last_month);
                $adjustment = $adjustment_result["result_sk"];
                $loan_detail_id = $adjustment_result["loan_detail_id"];

                $trn_gaji_final = TrnGajiFinalModel::where('id', $biodata->trn_gaji_final->id)->first();
                $trn_gaji_final->tanggal_posting = Carbon::now()->format('Y-m-d');
                $trn_gaji_final->tanggal_bergabung = $biodata->tanggal_bergabung;
                $trn_gaji_final->tanggal_resign = $biodata->tanggal_resign;
                $trn_gaji_final->save();

                $trn_gaji_final_check = [
                    $trn_gaji_final->tanggal_periode => $trn_gaji_final
                ];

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

                foreach ($adjustment as $adj) {
                    if ($adj->upah == 0 && $adj->komponen_gaji->type != "PPh-21") {
                        continue;
                    }

                    ## Bonus/THR dibayar lewat trn_tunjangan sendiri, jadi tidak ikut disimpan di gaji final dan totalnya
                    ## Sudah ikut dihitung di hitung_pajak (di atas), baris dibuang sesudah pajak dan sebelum disimpan
                    if ($adj->komponen_gaji->type == "Bonus & Allowance Item") {
                        continue;
                    }

                    ## ini untuk menutupi rapel atau apalah yang dia di bulan sebelumnya
                    if (!isset($trn_gaji_final_check[$adj->periode])) {

                        $tanggal_periode = Carbon::parse($adj->periode);
                        $trn_gaji_final = TrnGajiFinalModel::where('nik', $biodata->nik)->whereMonth('tanggal_periode', $tanggal_periode->month)
                        ->whereYear('tanggal_periode', $tanggal_periode->year)->first();

                        if (!isset($trn_gaji_final)) {
                            $trn_gaji_final = new TrnGajiFinalModel();
                            $trn_gaji_final->nik = $biodata->nik;
                            $trn_gaji_final->tanggal_periode = $adj->periode;
                            $trn_gaji_final->tanggal_bergabung = $biodata->tanggal_bergabung;
                            $trn_gaji_final->tanggal_resign = $biodata->tanggal_resign;
                            $trn_gaji_final->id_detail_perusahaan = $biodata->riwayat_detail_perusahaan_one->id_detail_perusahaan;
                            $trn_gaji_final->id_trn_posisi = $biodata->riwayat_posisi_one->id_posisi;
                            $trn_gaji_final->kode_tingkat_jabatan = $biodata->riwayat_tingkat_jabatan_one->kode_tingkat_jabatan;
                            $trn_gaji_final->kode_tipe_karyawan = $biodata->riwayat_tipe_karyawan_one->kode_tipe_karyawan;
                            $trn_gaji_final->save();
                        }

                        $trn_gaji_final_check[$trn_gaji_final->tanggal_periode] = $trn_gaji_final;
                    }

                    $trn_gaji_final_detail = new TrnGajiFinalDetailModel();
                    $trn_gaji_final_detail->id_trn_gaji = $trn_gaji_final_check[$adj->periode]->id;
                    $trn_gaji_final_detail->kode_komponen_gaji = $adj->kode_komponen_gaji;
                    $trn_gaji_final_detail->upah = $adj->upah;
                    $trn_gaji_final_detail->sk_gaji = $adj->sk_gaji;
                    $trn_gaji_final_detail->created_by = $nik;
                    $trn_gaji_final_detail->updated_by = $nik;
                    $trn_gaji_final_detail->save();

                    if ($adj->komponen_gaji->iod == "Income") {

                        if ($adj->komponen_gaji->tipe_pembayaran == "Upah") {
                            $total_income_upah += $adj->upah;
                        }

                        if ($adj->komponen_gaji->take_home_pay == 1) {
                            $total_income_thp += $adj->upah;

                            if ($adj->komponen_gaji->tipe_pembayaran == "Upah") {
                                $total_income_thp_upah += $adj->upah;
                            }
                            else if ($adj->komponen_gaji->tipe_pembayaran == "Non Upah") {
                                $total_income_thp_non_upah += $adj->upah;
                            }
                            else if ($adj->komponen_gaji->tipe_pembayaran == "Insentif Kinerja") {
                                $total_income_thp_ik += $adj->upah;
                            }
                        }
                        else {
                            $total_income_non_thp += $adj->upah;
                        }
                    }
                    else {

                        if ($adj->komponen_gaji->tipe_pembayaran == "Upah") {
                            $total_deduction_upah += $adj->upah;
                        }

                        if ($adj->komponen_gaji->take_home_pay == 1) {
                            $total_deduction_thp += $adj->upah;

                            if ($adj->komponen_gaji->tipe_pembayaran == "Upah") {
                                $total_deduction_thp_upah += $adj->upah;
                            }
                            else if ($adj->komponen_gaji->tipe_pembayaran == "Non Upah") {
                                $total_deduction_thp_non_upah += $adj->upah;
                            }
                            else if ($adj->komponen_gaji->tipe_pembayaran == "Insentif Kerja") {
                                $total_deduction_thp_ik += $adj->upah;
                            }
                        }
                        else {
                            $total_deduction_non_thp += $adj->upah;
                        }
                    }
                }

                foreach ($salary_schedule_id as $ssi) {
                    $salary_by_schedule_detail = new TrnJadwalGajiDetailModel();
                    $salary_by_schedule_detail->id_trn_jadwal_gaji = $ssi->id;
                    $salary_by_schedule_detail->tanggal_periode = $date_posting->format('Y-m-d');
                    $salary_by_schedule_detail->tanggal_bayar = $process_month->format('Y-m-d');
                    $salary_by_schedule_detail->upah = $ssi->upah_per_periode;
                    $salary_by_schedule_detail->created_at = Carbon::now();
                    $salary_by_schedule_detail->updated_at = Carbon::now();
                    $salary_by_schedule_detail->created_by = $nik;
                    $salary_by_schedule_detail->updated_by = $nik;
                    $salary_by_schedule_detail->save();
                }

                collect($loan_detail_id)->unique()->chunk(1000)->each(function ($chunk) use ($nik, $date_posting, $biodata) {
                    TrnPinjamanDetailModel::whereIn('id_trn_pinjaman', $chunk)->whereMonth('periode_pembayaran', $date_posting->month)
                    ->whereYear('periode_pembayaran', $date_posting->year)->update([
                        "tanggal_bayar" => Carbon::now()->format('Y-m-d'),
                        "updated_at" => Carbon::now(),
                        "updated_by" => $nik,
                        "id_detail_perusahaan" => $biodata->riwayat_detail_perusahaan_one->id_detail_perusahaan,
                        "id_trn_posisi" => $biodata->riwayat_posisi_one->id_posisi,
                        "kode_tingkat_jabatan" => $biodata->riwayat_tingkat_jabatan_one->kode_tingkat_jabatan,
                        "kode_tipe_karyawan" => $biodata->riwayat_tipe_karyawan_one->kode_tipe_karyawan,
                    ]);
                });

                foreach ($trn_gaji_final_check as $tgfc) {
                    $trn_gaji_final = $tgfc;
                    $tgfc->tanggal_posting = Carbon::now()->format('Y-m-d');
                    $tgfc->id_detail_perusahaan = !isset($biodata->riwayat_detail_perusahaan_one) && $biodata->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $biodata->riwayat_detail_perusahaan->id_detail_perusahaan : $biodata->riwayat_detail_perusahaan_one->id_detail_perusahaan;
                    $tgfc->id_trn_posisi = !isset($biodata->riwayat_posisi_one) && $biodata->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $biodata->riwayat_posisi->id_posisi : $biodata->riwayat_posisi_one->id_posisi ;
                    $tgfc->kode_tingkat_jabatan = !isset($biodata->riwayat_tingkat_jabatan_one) && $biodata->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan : $biodata->riwayat_tingkat_jabatan_one->kode_tingkat_jabatan ;
                    $tgfc->kode_tipe_karyawan = !isset($biodata->riwayat_tipe_karyawan_one) && $biodata->riwayat_tipe_karyawan->tipe_karyawan->bulan > 0 ? $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan : $biodata->riwayat_tipe_karyawan_one->kode_tipe_karyawan ;
                    $tgfc->total_income = $total_income_thp;
                    $tgfc->total_deduction = $total_deduction_thp;
                    $tgfc->total_thp = $total_income_thp - $total_deduction_thp;
                    $tgfc->total_thp_upah = $total_income_thp_upah - $total_deduction_thp_upah;
                    $tgfc->total_thp_non_upah = $total_income_thp_non_upah - $total_deduction_thp_non_upah;
                    $tgfc->total_thp_ik = $total_income_thp_ik - $total_deduction_thp_ik;
                    $tgfc->total_non_thp = $total_income_non_thp - $total_deduction_non_thp;
                    $tgfc->save();
                }

                DB::connection('payroll_2026')->commit();
                $posted_nik[] = $biodata->nik;
            } catch (Throwable $e) {
                Log::info($biodata->nik);
                Log::info($e->getMessage());
                Log::info($e->getFile());
                Log::info($e->getLine());
                DB::connection('payroll_2026')->rollback();
            }
        }

        $res["message"] = "Sucessfullly posting salary";

        ## Open loans are not deducted, so tell the user which ones were left out (the posting itself is not blocked)
        $open_loans = $this->open_loan_warning($posted_nik, $curr_month_last_day);
        if (count($open_loans) > 0) {
            $res["warning"] = "Some loans are not approved yet, so they were not deducted from salary";
            $res["open_loans"] = $open_loans;
        }

        $this->jsonTrue($res);
    }

    ## Loans of the given employees that are still Open (not approved, rejected, eliminated or canceled) and start on or before the end of the month
    ## Only approved loans have installments, so payroll skips these ones
    private function open_loan_warning(array $niks, Carbon $month_last_day): array
    {
        if (count($niks) == 0) {
            return [];
        }

        $rows = [];

        foreach (array_chunk($niks, 1000) as $chunk) {
            $loans = TrnPinjamanModel::whereIn('nik', $chunk)
                ->whereNull('approved_at')->whereNull('rejected_at')->whereNull('eliminated_at')->whereNull('canceled_at')
                ->where('tanggal_efektif', '<=', $month_last_day->format('Y-m-d'))
                ->orderBy('nik')->orderBy('id')->get(['id', 'nik', 'nomor_pinjaman', 'kode_tipe_pinjaman', 'tanggal_efektif']);

            foreach ($loans as $loan) {
                $rows[] = [
                    "nik" => $loan->nik,
                    "nomor_pinjaman" => $loan->nomor_pinjaman,
                    "kode_tipe_pinjaman" => $loan->kode_tipe_pinjaman,
                    "tanggal_efektif" => $loan->tanggal_efektif
                ];
            }
        }

        return $rows;
    }

    ## Gaji bulan lalu untuk estimasi PPh bonus/THR kalau bulan lalu tidak punya trn_gaji_final: hitung_gaji (hanya komponen, seperti rapel)
    ## dengan biodata yang diambil ulang untuk bulan lalu. Kosong kalau cutoff atau template gaji bulan lalu belum ada
    ## Bonus/THR yang diposting tetap jalan walaupun hitung ini gagal (estimasi memakai bonus saja)
    private function hitung_gaji_bulan_lalu(BiodataModel $biodata, Carbon $date_posting_last_month): Collection
    {
        $bulan = $date_posting_last_month->copy()->firstOfMonth();
        $bulan_sebelumnya = $bulan->copy()->subMonthNoOverflow();

        $cutoff = TrnCutoffDateModel::whereMonth('date', $bulan->month)->whereYear('date', $bulan->year)->first();
        $cutoff_sebelumnya = TrnCutoffDateModel::whereMonth('date', $bulan_sebelumnya->month)->whereYear('date', $bulan_sebelumnya->year)->first();

        if (!isset($cutoff) || !isset($cutoff_sebelumnya)) {
            return collect();
        }

        try {
            $biodata_bulan_lalu = BiodataModel::with($this->biodata_gaji_relations(Carbon::parse($cutoff->date), Carbon::parse($cutoff_sebelumnya->date), $bulan, $bulan->copy()->endOfMonth()))
                ->where('nik', $biodata->nik)->first();

            if (!isset($biodata_bulan_lalu->trn_template_gaji) || $biodata_bulan_lalu->trn_template_gaji->trn_komponen_gaji->isEmpty()) {
                return collect();
            }

            $request = new Request([
                "nik" => [$biodata->nik],
                "kode_perusahaan" => [],
                "date" => $bulan->format('Y-m-d')
            ]);

            return collect($this->hitung_gaji($request, $biodata_bulan_lalu, true));
        } catch (Throwable $e) {
            Log::info($e);

            return collect();
        }
    }

    ## Rapel dihitung untuk bulan-bulan sebelum bulan proses sebanyak trn_gaji_final->rapel
    ## Contoh: bulan proses Maret dan rapel 2, maka Januari dan Februari dihitung di sini (Maret sudah dihitung di hitung_gaji)
    ## Biodata diambil ulang per bulan rapel dengan relasi yang sama seperti posting_gaji, supaya template, komponen, penyesuaian, dll sesuai bulan tersebut
    private function hitung_rapel_gaji(Request $request, $biodata)
    {
        $input = $request->all();
        $process_month = Carbon::parse($input["date"])->firstOfMonth();

        $result_rapel = [];

        for ($i = $biodata->trn_gaji_final->rapel; $i >= 1; $i--) {
            $rapel_month = $process_month->copy()->subMonths($i);
            $curr_month = $rapel_month->copy();
            $curr_month_last_day = $curr_month->copy()->endOfMonth();

            $cutoff = TrnCutoffDateModel::whereMonth('date', $rapel_month->month)->whereYear('date', $rapel_month->year)->first();
            $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $rapel_month->copy()->addMonth(-1)->month)->whereYear('date', $rapel_month->copy()->addMonth(-1)->year)->first();

            if (!isset($cutoff) || !isset($cutoff_last_month)) {
                continue;
            }

            $date_posting = Carbon::parse($cutoff->date);
            $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

            $biodata_rapel = BiodataModel::with($this->biodata_gaji_relations($date_posting, $date_posting_last_month, $curr_month, $curr_month_last_day))
                ->where('nik', $biodata->nik)->first();

            ## Belum ada template gaji yang efektif di bulan rapel ini
            if (!isset($biodata_rapel->trn_template_gaji) || $biodata_rapel->trn_template_gaji->trn_komponen_gaji->isEmpty()) {
                continue;
            }

            $rapel_request = new Request([
                "nik" => [$biodata->nik],
                "kode_perusahaan" => [],
                "date" => $rapel_month->format('Y-m-d')
            ]);

            $result_rapel = array_merge($result_rapel, $this->hitung_gaji($rapel_request, $biodata_rapel, true));
        }

        return $result_rapel;
    }

    ## Relasi biodata untuk hitung gaji, dipakai posting_gaji dan hitung_rapel_gaji
    private function biodata_gaji_relations($date_posting, $date_posting_last_month, $curr_month, $curr_month_last_day)
    {
        return [
            'trn_penyesuaian_gaji' => function ($query) use ($date_posting, $date_posting_last_month) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereMonth('tanggal_periode', '=', $date_posting->month)->whereYear('tanggal_periode', '=', $date_posting->year);
                })->orWhere(function ($query) use ($date_posting_last_month) {
                    $query->whereMonth('tanggal_periode', '=', $date_posting_last_month->month)->whereYear('tanggal_periode', '=', $date_posting_last_month->year);
                });
            },
            'trn_tunjangan' => function ($query) use ($date_posting, $date_posting_last_month) {
                $query->with([
                    'grup_tunjangan' => function ($query) {
                        $query->with([
                            'tunjangan',
                            'komponen_tunjangan.komponen_gaji'
                        ]);
                    },
                    'detail'
                ])->where('tanggal_periode', '<=', $date_posting->format('Y-m-d'))->where('tanggal_periode', '>', $date_posting_last_month->format('Y-m-d'));
            },
            'trn_template_gaji' => function ($query) use ($date_posting, $date_posting_last_month) {
                $query->with([
                    'trn_komponen_gaji' => function ($query) use ($date_posting) {
                        $query->with('komponen_gaji')->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'));
                    },
                    'template_gaji.detail.komponen_gaji'
                ])->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc');
            },
            'trn_template_gaji_last_month' => function ($query) use ($date_posting_last_month) {
                $query->with('template_gaji.detail.komponen_gaji')->where('tanggal_efektif', '<=', $date_posting_last_month->format('Y-m-d'))->orderBy('tanggal_efektif', 'asc');
            },
            'trn_gaji_final' => function ($query) use ($date_posting) {
                $query->with('detail.komponen_gaji')->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            },
            'trn_gaji_final_pph' => function ($query) use ($date_posting) {
                $query->with('detail.komponen_gaji')->whereMonth('tanggal_periode', '<', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            },
            'pph_status_last',
            'trn_ptkp.ptkp_ter.pph_ter' => function ($query) use ($date_posting) {
                $query->berlaku($date_posting);
            },
            'trn_template_pph' => function ($query) use ($date_posting) {
                $query->with([
                    'template_pph.detail' => function ($query) {
                        $query->orderBy('kode_komponen_pph');
                    },
                ])->whereDate('tanggal_efektif', '<=', $date_posting)
                    ->orderBy('tanggal_efektif');
            },
            'trn_npp_bpjs_kes_one' => function ($query) use ($curr_month, $curr_month_last_day, $date_posting) {
                $query->with([
                    'bpjs.formula',
                    ## Rate of the posting month, the latest tanggal_efektif that has already started, first() is the one used
                    'bpjs.bpjs_kes_detail_date' => function ($query) use ($date_posting) {
                        $query->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc')->orderBy('id', 'desc');
                    },
                ])->where('tanggal_awal', '<=', $curr_month_last_day->format('Y-m-d'))->where('tanggal_akhir', '>=', $curr_month->format('Y-m-d'));
            },
            ## BPJS Kesehatan membership of the posting month (latest one), with its active attached people for BPJS Kesehatan Addition
            'trn_bpjs_kes_one' => function ($query) use ($curr_month, $curr_month_last_day) {
                $query->with([
                    'detail' => function ($query) {
                        $query->where('active', 1);
                    },
                ])->where('tanggal_membership', '<=', $curr_month_last_day->format('Y-m-d'))->where(function ($query) use ($curr_month) {
                    $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $curr_month->format('Y-m-d'));
                })->orderBy('tanggal_membership', 'desc')->orderBy('id', 'desc');
            },
            'trn_npp_bpjs_tk_one' => function ($query) use ($curr_month, $curr_month_last_day) {
                $query->with([
                    'bpjs' => function ($query) {
                        $query->with([
                            'bpjs_tk_formula',
                            'bpjs_tk_detail_date' => function ($query) {
                                $query->orderBy('tanggal_efektif', 'desc');
                            },
                            'bpjs_tk_job_level'
                        ]);
                    }
                ])->where('tanggal_awal', '<=', $curr_month_last_day->format('Y-m-d'))->where('tanggal_akhir', '>=', $curr_month->format('Y-m-d'));
            },

            'trn_last_spt' => function ($query) use ($date_posting) {
                $query->whereYear('spt_process', $date_posting->year);
            },

            'riwayat_detail_perusahaan_one' => function ($query) use ($date_posting) {
                $query->with(['detail_perusahaan'])->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                })->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_posisi_one' => function ($query) use ($date_posting) {
                $query->with(['trn_posisi.trn_department.lokasi.kota.umr'])->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                })->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_tingkat_jabatan_one' => function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                })->orderBy('tanggal_awal', 'desc');
            },
            'riwayat_tipe_karyawan_one'=> function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_akhir', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_akhir', $date_posting->year)->whereMonth('tanggal_akhir', '>=', $date_posting->month);
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_awal', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_awal', $date_posting->year)->whereMonth('tanggal_awal', '<=', $date_posting->month);
                    });
                })->orderBy('tanggal_awal', 'desc');
            },

            'riwayat_detail_perusahaan.detail_perusahaan' => function ($query) {
                $query->with([
                    'perusahaan',
                    'lokasi'
                ]);
            },
            'riwayat_posisi' => function ($query) {
                $query->with([
                    'trn_posisi' => function ($query) {
                        $query->with([
                            'trn_department' => function ($query) {
                                $query->with([
                                    'department',
                                    'lokasi'
                                ]);
                            },
                            'posisi'
                        ]);
                    }
                ]);
            },
            'riwayat_tingkat_jabatan',
            'riwayat_tipe_karyawan.tipe_karyawan',

            'riwayat_detail_perusahaan_first',
            'riwayat_posisi_first',
            'riwayat_tingkat_jabatan_first',
            'riwayat_tipe_karyawan_first',

            'riwayat_detail_perusahaan_all.detail_perusahaan',

            'trn_kpp_all' => function ($query) use ($date_posting) {
                $query->with('kpp.npwp_perusahaan')->orderBy('tanggal_awal', 'desc');
            },
            'trn_terminasi.terminasi',

            'trn_jadwal_gaji' => function ($query) use ($curr_month, $curr_month_last_day) {
                $query->where('tanggal_awal', '<=', $curr_month_last_day)->where(function ($query) use ($curr_month) {
                    $query->where('tanggal_akhir', '>=', $curr_month->format('Y-m-d'))
                        ->where(function ($query) use ($curr_month) {
                            $query->whereNull('tanggal_eliminasi')
                                ->orWhere('tanggal_eliminasi', '>=', $curr_month->format('Y-m-d'));
                        });
                });
            },
            'trn_pinjaman' => function ($query) use ($curr_month, $curr_month_last_day, $date_posting) {
                $query->with([
                    'tipe_pinjaman.pinjaman_komponen_gaji',
                    'detail_first_paid' => function ($query) use ($date_posting) {
                        $query->whereNull('tanggal_bayar')->whereMonth('periode_pembayaran', $date_posting->month)->whereYear('periode_pembayaran', $date_posting->year);
                    }
                ])->where('tanggal_efektif', '<=', $curr_month_last_day->format('Y-m-d'))->whereHas('detail_first_paid', function ($query) use ($date_posting) {
                    $query->whereNull('tanggal_bayar')->whereMonth('periode_pembayaran', $date_posting->month)->whereYear('periode_pembayaran', $date_posting->year);
                })->where(function ($query) use ($date_posting) {
                    $query->whereYear('tanggal_eliminasi', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                        ## Cicilan di bulan eliminasi dan sesudahnya ikut dieliminasi (tidak dipotong), sesuai UAT loan
                        $query->whereYear('tanggal_eliminasi', $date_posting->year)->whereMonth('tanggal_eliminasi', '>', $date_posting->month);
                    })->orWhereNull('tanggal_eliminasi');
                });
            },
            'trn_pelanggaran' => function ($query) use ($curr_month_last_day) {
                $query->with([
                    "tingkat_peringatan_detail.tingkat_peringatan"
                ])->where(function ($query) use ($curr_month_last_day) {
                    ## A violation with a deduction start month can start cutting before its tanggal_mulai
                    $query->where('tanggal_mulai', '<=', $curr_month_last_day->format('Y-m-d'))->orWhere('periode_potongan', '<=', $curr_month_last_day->format('Y-m-d'));
                })->whereNotNull('approved_at')->whereNull('canceled_at')->whereNull('rejected_at')->orderBy('tanggal_mulai', 'desc');
            },
        ];
    }

    ## $only_komponen = true dipakai hitung_rapel_gaji, hanya hitung komponen gaji (sampai penyesuaian gaji) tanpa BPJS, tunjangan, daily, dll
    private function hitung_gaji(Request $request, $biodata, $only_komponen = false)
    {
        $input = $request->all();

        $process_month = Carbon::parse($input["date"]);
        $curr_month = Carbon::parse($process_month->year . "-" . $process_month->month . "-01");
        $curr_month_last_day = $curr_month->copy()->endOfMonth();

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $process_month->copy()->addMonth(-1)->month)->whereYear('date', $process_month->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        $trn_template_gaji = $biodata->trn_template_gaji;

        ## Kalau ada baris ganda (komponen sama di tanggal efektif yang sama), ambil yang terbaru (id terbesar)
        ## supaya tidak dihitung dua kali (mis. dasar BPJS)
        $komponen_gaji_total = $biodata->trn_template_gaji->trn_komponen_gaji
            ->sortByDesc('tanggal_efektif')
            ->groupBy('tanggal_efektif')
            ->map(function ($group) {
                return $group->sortByDesc('id')->unique('kode_komponen_gaji')->sortBy('id')->values();
            })->values();

        $komponen_gaji = $komponen_gaji_total->first();

        $komponen_gaji_second = $komponen_gaji_total->get(1);

        $komponen_gaji_first = $komponen_gaji_total->last();

        ## Gaji yang berlaku di bulan lalu untuk rapel: grup dengan tanggal_efektif terbaru sampai akhir bulan lalu
        ## ($komponen_gaji_total sudah urut tanggal_efektif desc), bukan gaji bulan ini
        $end_of_last_month = $date_posting_last_month->copy()->endOfMonth()->startOfDay();
        $komponen_gaji_last_month = $komponen_gaji_total->first(function ($group) use ($end_of_last_month) {
            return Carbon::parse($group->first()->tanggal_efektif)->startOfDay()->lte($end_of_last_month);
        }) ?? $komponen_gaji;

        $penyesuaian_gaji = $biodata->trn_penyesuaian_gaji->sortByDesc('tanggal_periode')->unique('kode_komponen_gaji')->values();

        $tunjangan_prestasi = TunjanganPrestasiModel::where('tahun', '>=', $date_posting->year)->first();
        $tunjangan_prestasi_last_month = TunjanganPrestasiModel::where('tahun', '>=', $date_posting_last_month->year)->first();
        $bpjs_komponen_gaji = BPJSKomponenGajiModel::get();

        $rapel = false;
        $prorate = false;
        $prorate_month = false;
        $resign = false;

        $lowest = $komponen_gaji_first->pluck('tanggal_efektif')
            ->filter()
            ->map(fn($date) => Carbon::parse($date))
            ->min();

        $join_date = $lowest->copy();
        $resign_date = isset($biodata->tanggal_resign) ? Carbon::parse($biodata->tanggal_resign) : null;
        $birth_date = Carbon::parse($biodata->tanggal_lahir);

        $start_month = $date_posting->copy()->firstOfMonth();
        $end_month = $date_posting->copy()->lastOfMonth();

        ## Rapel > posting_date
        if ($join_date->gt($date_posting_last_month) && $join_date->month == $date_posting_last_month->month && $join_date->year == $date_posting_last_month->year) {
            $rapel = true;
            $prorate = true;

            $end_month_last_month = $date_posting_last_month->copy()->lastOfMonth();
        }

        ## Prorate <= posting_date
        if ($join_date->gte($date_posting->copy()->firstOfMonth()) && $join_date->lte($date_posting->copy()->lastOfMonth())) {
            $prorate = true;
            $prorate_month = true;
        }

        ## Kalau resign
        if (isset($resign_date) && $resign_date->month == $date_posting->month && $resign_date->year == $date_posting->year) {
            $prorate = true;
            $resign = true;
        }

        ## Terminasi yang di-approve dengan proporsional_payroll = 0: gaji bulan resign tidak di-prorate karena resign,
        ## walaupun komponen gaji prorate = 1. Perhitungan resign lain (Tunjangan Prestasi, dll) tetap jalan
        $terminasi = $biodata->trn_terminasi;
        $prorate_resign = !(
            $resign
            && isset($terminasi)
            && isset($terminasi->approved_at)
            && !isset($terminasi->canceled_at)
            && !isset($terminasi->rejected_at)
            && (int) $terminasi->proporsional_payroll === 0
            && Carbon::parse($terminasi->tanggal_efektif)->isSameMonth($date_posting)
        );

        foreach ($biodata->trn_template_gaji->template_gaji->detail as $detail) {
            $result_sk[] = (object) [
                "kode_template_gaji" => $detail->template_gaji,
                "kode_komponen_gaji" => $detail->kode_komponen_gaji,
                "prorate" => 1,
                "tanggal_pembayaran" => null,
                "periode" => $date_posting->format('Y-m-d'),
                "upah" => 0,
                "formula" => $detail->formula,
                "sk_gaji" => 0,
                "take_home_pay" => $detail->komponen_gaji->take_home_pay,
                "komponen_gaji" => $detail->komponen_gaji
            ];
        }

        ## Kebijakan pelanggaran perusahaan karyawan di bulan posting, key kode_komponen_gaji
        ## Komponen yang tidak ada di mst_pelanggaran_komponen_gaji tidak terpengaruh pelanggaran
        $kode_perusahaan = $biodata->riwayat_detail_perusahaan_one?->detail_perusahaan?->kode_perusahaan
            ?? $biodata->riwayat_detail_perusahaan?->detail_perusahaan?->kode_perusahaan;

        $pelanggaran_komponen_gaji = PelanggaranKomponenGajiModel::with('detail')
            ->where('kode_perusahaan', $kode_perusahaan)
            ->where('aktif', 1)
            ->get()
            ->keyBy('kode_komponen_gaji');

        ## Aturan pelanggaran untuk satu komponen: ["durasi_bulan", "pengali"] atau null kalau tidak berpengaruh
        ## - Pakai mst_pelanggaran_komponen_gaji perusahaan kalau ada kebijakan untuk komponen ini
        ## - Kalau perusahaan belum punya kebijakan sama sekali, Tunjangan Prestasi pakai aturan level mst_tingkat_peringatan
        ##   (level 4 => 0.5, level 5 ke atas => 0, selama period_month), level di bawah 4 (surat teguran) tidak mempengaruhi gaji
        $violation_rule = function ($pelanggaran, $kode_komponen_gaji, $tipe_komponen) use ($pelanggaran_komponen_gaji) {
            $tingkat_peringatan = $pelanggaran->tingkat_peringatan_detail?->tingkat_peringatan;

            if (!isset($tingkat_peringatan)) {
                return null;
            }

            $kebijakan = $pelanggaran_komponen_gaji->get($kode_komponen_gaji);

            if (isset($kebijakan)) {
                $detail = $kebijakan->detail->firstWhere('kode_tingkat_peringatan', $tingkat_peringatan->kode);

                return isset($detail) ? ["durasi_bulan" => (int)$detail->durasi_bulan, "pengali" => (float)$detail->pengali] : null;
            }

            if ($pelanggaran_komponen_gaji->isEmpty() && $tipe_komponen == "Tunjangan Prestasi") {
                if ($tingkat_peringatan->level >= 5) {
                    return ["durasi_bulan" => (int)$tingkat_peringatan->period_month, "pengali" => 0];
                } else if ($tingkat_peringatan->level == 4) {
                    return ["durasi_bulan" => (int)$tingkat_peringatan->period_month, "pengali" => 0.5];
                }
            }

            return null;
        };

        ## Rentang hari kerja karyawan di satu bulan (dipotong tanggal join / resign)
        $employed_range = function (Carbon $month_date) use ($join_date, $resign_date) {
            $from = $month_date->copy()->firstOfMonth()->startOfDay();
            $to = $month_date->copy()->lastOfMonth()->startOfDay();

            if ($join_date->copy()->startOfDay()->gt($from)) {
                $from = $join_date->copy()->startOfDay();
            }

            if (isset($resign_date) && $resign_date->copy()->startOfDay()->lt($to)) {
                $to = $resign_date->copy()->startOfDay();
            }

            return [$from, $to];
        };

        ## Pengali pelanggaran untuk satu komponen di rentang hari $from - $to (biasanya hari kerja di satu bulan)
        ## Pelanggaran aktif dari tanggal_mulai sampai akhir bulan ke-durasi_bulan sejak bulan mulai (lihat TrnPelanggaranModel::tanggalAkhir)
        ## Tidak di-prorate per hari: kalau pelanggaran aktif di salah satu hari dalam rentang, pengalinya berlaku penuh untuk rentang itu
        ## (SP1 1 bulan mulai 10 Nov berakhir 30 Nov => Tunjangan Prestasi November 50%, Desember normal)
        ## Kalau ada beberapa pelanggaran aktif di rentang yang sama, pakai pengali yang paling kecil (paling berat)
        $violation_factor = function ($kode_komponen_gaji, $tipe_komponen, Carbon $from, Carbon $to) use ($biodata, $violation_rule) {
            $from = $from->copy()->startOfDay();
            $to = $to->copy()->startOfDay();

            if ($from->gt($to)) {
                return 1;
            }

            $pengali_terkecil = 1;

            foreach ($biodata->trn_pelanggaran as $pelanggaran) {
                $rule = $violation_rule($pelanggaran, $kode_komponen_gaji, $tipe_komponen);

                if (!isset($rule) || $rule["durasi_bulan"] <= 0 || $rule["pengali"] >= 1) {
                    continue;
                }

                ## Deduction start (periode_potongan) set: the deduction runs durasi_bulan months from that month, else from tanggal_mulai
                [$tanggal_mulai_potongan, $tanggal_akhir_potongan] = TrnPelanggaranModel::jendelaPotongan($pelanggaran->tanggal_mulai, $pelanggaran->periode_potongan, $rule["durasi_bulan"]);
                $mulai = Carbon::parse($tanggal_mulai_potongan)->startOfDay();
                $selesai = Carbon::parse($tanggal_akhir_potongan)->startOfDay();

                if ($selesai->lt($from) || $mulai->gt($to)) {
                    continue;
                }

                $pengali_terkecil = min($pengali_terkecil, $rule["pengali"]);
            }

            return $pengali_terkecil;
        };

        ## Faktor Tunjangan Prestasi untuk satu bulan (persentase bulanan + peringatan yang sedang aktif)
        ## Persentase bulanan dipakai dulu, baru dikali pengali pelanggaran (prorate hari pelanggaran di rentang $from - $to)
        ## normal     => hanya dampak peringatan
        ## percentage => dampak peringatan + persentase bulanan
        $tp_factor = function (Carbon $month_date, $kode_komponen_gaji, ?Carbon $from = null, ?Carbon $to = null) use ($tunjangan_prestasi, $violation_factor, $employed_range) {
            $month_start = $month_date->copy()->firstOfMonth();
            $percentage = $tunjangan_prestasi[strtolower($month_start->format('F'))] ?? 0;

            if (!isset($from) || !isset($to)) {
                [$from, $to] = $employed_range($month_start);
            }

            $multiplier = $violation_factor($kode_komponen_gaji, "Tunjangan Prestasi", $from, $to);

            return [
                "normal" => $multiplier,
                "percentage" => (1 + $percentage / 100) * $multiplier,
            ];
        };

        ## Perubahan gaji di tengah bulan (tanggal_efektif di bulan posting dan bukan tanggal 1)
        ## - Ada di gaji lama dan baru   : lama * hari sebelum tanggal_efektif + baru * hari mulai tanggal_efektif
        ## - Hanya ada di gaji baru      : baru di-prorate sesuai rentang hari baru
        ## - Hanya ada di gaji lama      : lama di-prorate sesuai rentang hari lama
        ## Hasilnya disimpan di $komponen_gaji supaya perhitungan selanjutnya (formula, TP, prorate join/resign)
        ## tidak perlu diubah.
        ## Satu grup $komponen_gaji punya satu tanggal_efektif (hasil groupBy)
        $tanggal_efektif = isset($komponen_gaji) && $komponen_gaji->count() > 0 ? Carbon::parse($komponen_gaji->first()->tanggal_efektif) : null;

        if (isset($komponen_gaji_second) && isset($tanggal_efektif) && $tanggal_efektif->year == $date_posting->year && $tanggal_efektif->month == $date_posting->month && $tanggal_efektif->day != 1) {
            $days_in_month = $end_month->day;

            ## Hari yang dihitung kalau ada join / resign di bulan ini
            $employed_first_day = $prorate_month ? $join_date->day : 1;
            $employed_last_day = $resign && $prorate_resign ? $resign_date->day : $days_in_month;
            $employed_ratio = ($employed_last_day - $employed_first_day + 1) / $days_in_month;

            ## ini untuk perhitungan prorate dahulu
            $prorate_perubahan_gaji = function ($komponen, $upah_lama, $upah_baru) use ($tanggal_efektif, $days_in_month, $employed_first_day, $employed_last_day, $employed_ratio, $prorate) {
                ## Apakah nanti di-prorate lagi karena join / resign (lihat blok prorate di bawah)
                $prorated_later = $komponen->sk_gaji == 1 && $komponen->prorate == 1 && $prorate;

                $first_day = $prorated_later ? $employed_first_day : 1;
                $last_day = $prorated_later ? $employed_last_day : $days_in_month;

                $old_days = max(0, min($last_day, $tanggal_efektif->day - 1) - $first_day + 1);
                $new_days = max(0, $last_day - max($first_day, $tanggal_efektif->day) + 1);

                $upah_prorate = ($upah_lama * $old_days + $upah_baru * $new_days) / $days_in_month;

                ## Dibagi $employed_ratio karena nanti dikalikan lagi oleh prorate join / resign
                return $prorated_later ? $upah_prorate / $employed_ratio : $upah_prorate;
            };

            $tidak_di_prorate = function ($komponen) {
                return in_array($komponen->komponen_gaji->type, ["Editable", "Formula"]) || $komponen->komponen_gaji->metode == "Daily";
            };

            ## Ada di gaji baru (dengan atau tanpa gaji lama)
            foreach ($komponen_gaji as $index => $komponen_baru) {
                if ($tidak_di_prorate($komponen_baru)) {
                    continue;
                }

                $komponen_lama = $komponen_gaji_second->where('kode_komponen_gaji', $komponen_baru->kode_komponen_gaji)->first();

                $komponen_gaji[$index]->upah = $prorate_perubahan_gaji($komponen_baru, $komponen_lama->upah ?? 0, $komponen_baru->upah);
            }

            ## Hanya ada di gaji lama, ditambahkan ke $komponen_gaji dengan nilai sesuai rentang hari lama
            foreach ($komponen_gaji_second as $komponen_lama) {
                if ($tidak_di_prorate($komponen_lama)) {
                    continue;
                }

                if ($komponen_gaji->where('kode_komponen_gaji', $komponen_lama->kode_komponen_gaji)->isNotEmpty()) {
                    continue;
                }

                ## Harus ada di template gaji ($result_sk), kalau tidak tidak ada tempat untuk menyimpan hasilnya
                if (collect($result_sk)->where('kode_komponen_gaji', $komponen_lama->kode_komponen_gaji)->isEmpty()) {
                    continue;
                }

                $komponen_lama_prorate = clone $komponen_lama;
                $komponen_lama_prorate->upah = $prorate_perubahan_gaji($komponen_lama, $komponen_lama->upah, 0);

                $komponen_gaji->push($komponen_lama_prorate);
            }
        }

        $current_tp = 0;
        foreach ($komponen_gaji as $index => $komponen) {

            $komponen = clone $komponen_gaji[$index];

            $arr_idx = null;

            foreach ($result_sk as $res_idx => $item) {
                if ($item->kode_komponen_gaji == $komponen->kode_komponen_gaji) {
                    $arr_idx = $res_idx;
                    break;
                }
            }

            if ($komponen->kode_komponen_gaji == "I31") {
                $current_tp = $komponen_gaji[$index]->upah;
            }

            if ($komponen->sk_gaji == 1) {

                if ($komponen->komponen_gaji->type == "Formula" && (isset($biodata->tanggal_resign) && $resign_date->month != $date_posting_last_month->month || !isset($biodata->tanggal_resign))) {

                    preg_match_all('/([+-]?[^+-]+)/', $result_sk[$arr_idx]->formula, $formula_komponen);

                    $formula_komponen_clean = array_map(function ($item) {

                        $item = trim($item);

                        // Remove "+"
                        if (str_starts_with($item, '+')) {
                            return substr($item, 1);
                        }

                        return $item;
                    }, $formula_komponen[0]);

                    $total = 0;

                    while (count($formula_komponen_clean) > 0) {

                        $pengali = 1;
                        if ($formula_komponen_clean[0][0] == "-") {
                            $pengali = -1;
                            $formula_komponen_clean[0] = substr($formula_komponen_clean[0], 1);
                        }

                        $kg = $komponen_gaji->where('kode_komponen_gaji', $formula_komponen_clean[0])->first();

                        if (isset($kg)) {
                            $total += $kg->upah * $pengali;
                        }

                        $formula_komponen_clean = array_slice($formula_komponen_clean, 1);
                    }

                    if ($resign && $prorate_resign) {
                        $komponen->upah = round($total * (($resign_date->day - $start_month->day  + 1) / $end_month->day));
                    } else if ($prorate_month) {
                        $komponen->upah = round($total * (($end_month->day - $join_date->day + 1) / $end_month->day));
                    } else {
                        $komponen->upah = round($total);
                    }

                    $komponen_gaji[$index] = round($total);
                } else if ($komponen->komponen_gaji->type == "Tunjangan Prestasi" && (isset($biodata->tanggal_resign) && $resign_date->month != $date_posting_last_month->month || !isset($biodata->tanggal_resign))) {
                    $komponen->upah = $komponen_gaji[$index]->upah * $tp_factor($date_posting, $komponen->kode_komponen_gaji)["percentage"];
                } else if (isset($biodata->tanggal_resign) && $resign_date->month == $date_posting_last_month->month) {
                    $komponen->upah = 0;
                }

                if (($komponen->komponen_gaji->type != "Editable" && $komponen->komponen_gaji->metode != "Daily" && $komponen->komponen_gaji->metode != "Formula") && $prorate) {

                    if ($prorate) {

                        if ($rapel) {

                            $komponen_last_month = $komponen_gaji_last_month->where(function ($item) use ($komponen) {
                                return $item->kode_komponen_gaji == $komponen->kode_komponen_gaji;
                            })->first();

                            if (!isset($komponen_last_month)) {
                                $komponen_last_month = $komponen_gaji[$index];
                            }

                            if ($komponen->komponen_gaji->type == "Formula") {

                                preg_match_all('/([+-]?[^+-]+)/', $result_sk[$arr_idx]->formula, $formula_komponen);

                                $formula_komponen_clean = array_map(function ($item) {

                                    $item = trim($item);

                                    // Remove "+"
                                    if (str_starts_with($item, '+')) {
                                        return substr($item, 1);
                                    }

                                    return $item;
                                }, $formula_komponen[0]);

                                $total = 0;

                                while (count($formula_komponen_clean) > 0) {

                                    $pengali = 1;
                                    if ($formula_komponen_clean[0][0] == "-") {
                                        $pengali = -1;
                                        $formula_komponen_clean[0] = substr($formula_komponen_clean[0], 1);
                                    }

                                    $kg = $komponen_gaji_last_month->where('kode_komponen_gaji', $formula_komponen_clean[0])->first();

                                    if (isset($kg)) {
                                        $total += $kg->upah * $pengali;
                                    }

                                    $formula_komponen_clean = array_slice($formula_komponen_clean, 1);
                                }

                                $result_sk[] = (object) [
                                    "kode_template_gaji" => $komponen_last_month->kode_komponen_gaji,
                                    "kode_komponen_gaji" => $komponen_last_month->kode_komponen_gaji,
                                    "prorate" => $komponen_last_month->prorate,
                                    "tanggal_pembayaran" => null,
                                    "periode" => $date_posting_last_month->format('Y-m-d'),
                                    "upah" => round($total),
                                    "formula" => $komponen_last_month->formula,
                                    "sk_gaji" => $komponen_last_month->sk_gaji,
                                    "take_home_pay" => $komponen->komponen_gaji->take_home_pay,
                                    "komponen_gaji" => $komponen_last_month->komponen_gaji
                                ];
                            } else if ($komponen->komponen_gaji->type == "Tunjangan Prestasi") {
                                $result_sk[] = (object) [
                                    "kode_template_gaji" => $komponen_last_month->kode_template_gaji,
                                    "kode_komponen_gaji" => $komponen_last_month->kode_komponen_gaji,
                                    "prorate" => $komponen_last_month->prorate,
                                    "periode" => $date_posting_last_month->format('Y-m-d'),
                                    "upah" => isset($resign_date) && $resign_date->month == $date_posting_last_month->month ?
                                        ($join_date->month == $resign_date->month && $join_date->year == $resign_date->year ?
                                            round(($komponen_last_month->upah  + $komponen_last_month->upah * $tunjangan_prestasi_last_month[strtolower($date_posting_last_month->format('F'))] / 100) * (($resign_date->day - $join_date->day + 1) / $end_month_last_month->day)) :
                                            round(($komponen_last_month->upah  + $komponen_last_month->upah * $tunjangan_prestasi_last_month[strtolower($date_posting_last_month->format('F'))] / 100) * (($resign_date->day - $start_month->day + 1) / $end_month_last_month->day))) :
                                        round(($komponen_last_month->upah  + $komponen_last_month->upah * $tunjangan_prestasi_last_month[strtolower($date_posting_last_month->format('F'))] / 100) * (($end_month_last_month->day - $join_date->day + 1) / $end_month_last_month->day)),
                                    "formula" => $komponen_last_month->formula,
                                    "sk_gaji" => $komponen_last_month->sk_gaji,
                                    "take_home_pay" => $komponen->komponen_gaji->take_home_pay,
                                    "komponen_gaji" => $komponen_last_month->komponen_gaji,
                                ];
                            } else {

                                $result_sk[] = (object) [
                                    "kode_template_gaji" => $komponen_last_month->kode_template_gaji,
                                    "kode_komponen_gaji" => $komponen_last_month->kode_komponen_gaji,
                                    "prorate" => $komponen_last_month->prorate,
                                    "tanggal_pembayaran" => null,
                                    "periode" => $date_posting_last_month->format('Y-m-d'),
                                    "upah" => isset($resign_date) && $resign_date->month == $date_posting_last_month->month && $resign_date->year == $date_posting_last_month->year ?
                                        (
                                            $join_date->month == $resign_date->month && $join_date->year == $resign_date->year ?
                                            round($komponen_last_month->upah * (($resign_date->day - $join_date->day + 1) / $end_month_last_month->day)) :
                                            round($komponen_last_month->upah * (($resign_date->day - $start_month->day + 1) / $end_month_last_month->day))
                                        ) :
                                        round($komponen_last_month->upah * (($end_month_last_month->day - $join_date->day + 1) / $end_month_last_month->day)),
                                    "formula" => $komponen_last_month->formula,
                                    "sk_gaji" => $komponen_last_month->sk_gaji,
                                    "take_home_pay" => $komponen->komponen_gaji->take_home_pay,
                                    "komponen_gaji" => $komponen_last_month->komponen_gaji
                                ];
                            }

                            ## Rapel bulan lalu kena pengali pelanggaran bulan lalu
                            $rapel_sk = end($result_sk);
                            [$rapel_from, $rapel_to] = $employed_range($date_posting_last_month);
                            $rapel_sk->upah = round($rapel_sk->upah * $violation_factor($rapel_sk->kode_komponen_gaji, $rapel_sk->komponen_gaji->type ?? null, $rapel_from, $rapel_to));
                        }

                        if ($komponen->prorate == 1) {
                            if ($resign && $prorate_resign) {

                                if ($join_date->month == $resign_date->month && $join_date->year == $resign_date->year) {
                                    $komponen->upah = round($komponen->upah * (($resign_date->day - $join_date->day  + 1) / $end_month->day));
                                } else {
                                    $komponen->upah = round($komponen->upah * (($resign_date->day - $start_month->day  + 1) / $end_month->day));
                                }
                            } else if ($prorate_month) {
                                $komponen->upah = round($komponen->upah * (($end_month->day - $join_date->day + 1) / $end_month->day));
                            }
                        }

                        if ($komponen->komponen_gaji->type == "Tunjangan Prestasi" && $resign) {

                            $base_tp = $komponen_gaji[$index]->upah;
                            $joined_this_year = $join_date->year == $date_posting->year;
                            $start = $joined_this_year ? $join_date->month : 1;

                            $total_tp = 0;
                            $total_tp_percentage = 0;

                            for ($i = $start; $i <= $resign_date->month; $i++) {
                                $month_date = Carbon::create($date_posting->year, $i, 1);

                                // First day counted / last day counted in this month
                                $first_day = $joined_this_year && $i == $join_date->month ? $join_date->day : 1;
                                $last_day = $i == $resign_date->month ? $resign_date->day : $month_date->daysInMonth;

                                // Warning impact prorated over the counted days of this month
                                $factor = $tp_factor($month_date, $komponen->kode_komponen_gaji, Carbon::create($date_posting->year, $i, $first_day), Carbon::create($date_posting->year, $i, $last_day));
                                $ratio = ($last_day - $first_day + 1) / $month_date->daysInMonth;

                                // Normal month to month (with warning impact only), last month prorated
                                $total_tp += round($base_tp * $factor["normal"] * $ratio);

                                // Percentaged (with warning impact), last month prorated
                                $total_tp_percentage += round($base_tp * $factor["percentage"] * $ratio);
                            }

                            $komponen->upah = $komponen->upah + ($total_tp - $total_tp_percentage);
                        }
                    }
                }

                ## Pengali pelanggaran untuk bulan posting, setelah prorate (prorate hari pelanggaran di hari kerja bulan ini)
                ## Tunjangan Prestasi sudah kena lewat $tp_factor, Editable diisi dari penyesuaian gaji
                if (!in_array($komponen->komponen_gaji->type, ["Tunjangan Prestasi", "Editable"])) {
                    [$posting_from, $posting_to] = $employed_range($date_posting);
                    $komponen->upah = round($komponen->upah * $violation_factor($komponen->kode_komponen_gaji, $komponen->komponen_gaji->type, $posting_from, $posting_to));
                }
            }

            $result_sk[$arr_idx]->prorate = $komponen->prorate;
            $result_sk[$arr_idx]->upah = $komponen->upah;
            $result_sk[$arr_idx]->sk_gaji = $komponen->sk_gaji;
        }

        foreach ($result_sk as $index => $komponen) {
            if ($komponen->komponen_gaji->type == "Editable") {
                $pg = $penyesuaian_gaji->where(function ($item) use ($komponen, $rapel, $date_posting) {
                    if (!$rapel) {
                        $period_date = Carbon::parse($item->tanggal_periode);
                        return $item->kode_komponen_gaji == $komponen->kode_komponen_gaji && $period_date->month == $date_posting->month && $period_date->year == $date_posting->year;
                    } else {
                        return $item->kode_komponen_gaji == $komponen->kode_komponen_gaji;
                    }
                });

                if (count($pg) >= 1) {
                    $result_sk[$index]->upah = $pg->sum('upah');
                }
                else {
                    ## Tidak ada penyesuaian gaji, pakai upah dari trn_komponen_gaji kalau ada dan tidak 0
                    $trn_komponen = $komponen_gaji->where('kode_komponen_gaji', $komponen->kode_komponen_gaji)->first();

                    $upah = isset($trn_komponen) && (float) $trn_komponen->upah != 0 ? $komponen->upah : 0;

                    ## Upah dari SK gaji (sk_gaji = 1) ikut di-prorate kalau join / resign di bulan posting
                    ## Penyesuaian gaji (if di atas) tidak di-prorate, nilainya sudah final untuk periode tersebut
                    if ($upah != 0 && $komponen->sk_gaji == 1 && $komponen->prorate == 1 && $prorate) {
                        if ($resign && $prorate_resign) {
                            $first_day = $join_date->month == $resign_date->month && $join_date->year == $resign_date->year ? $join_date->day : $start_month->day;
                            $upah = round($upah * (($resign_date->day - $first_day + 1) / $end_month->day));
                        } else if ($prorate_month) {
                            $upah = round($upah * (($end_month->day - $join_date->day + 1) / $end_month->day));
                        }
                    }

                    $result_sk[$index]->upah = $upah;
                }
            }
        }

        if ($only_komponen) {
            return $result_sk;
        }

        ## Rapel 0 di-skip, lebih dari 0 dihitung sebanyak itu bulan ke belakang
        if (isset($biodata->trn_gaji_final) && $biodata->trn_gaji_final->rapel > 0) {
            $result_rapel = $this->hitung_rapel_gaji($request, $biodata);
            $result_sk = array_merge($result_sk, $result_rapel);
        }

        if (isset($biodata->trn_npp_bpjs_kes_one)) {
            $bpjs_kes_awal = Carbon::parse($biodata->trn_npp_bpjs_kes_one->tanggal_awal);
            ## premi_maks, perusahaan and karyawan moved from mst_bpjs_kes to mst_bpjs_kes_detail_date
            $bpjs_kes_rate = $biodata->trn_npp_bpjs_kes_one->bpjs?->bpjs_kes_detail_date?->first();
        } else {
            $bpjs_kes_awal = null;
            $bpjs_kes_rate = null;
        }

        if (isset($biodata->trn_npp_bpjs_tk_one)) {
            $bpjs_tk_awal = Carbon::parse($biodata->trn_npp_bpjs_tk_one->tanggal_awal);
        } else {
            $bpjs_tk_awal = null;
        }

        $sk_gaji = $komponen_gaji_total->first();

        ## Dasar BPJS Kesehatan: formula BPJS template ini (dari SK gaji kalau "by Current Salary", kalau tidak dari hasil hitung),
        ## dinaikkan ke min_gaji lalu dibatasi premi_maks (mst_bpjs_kes_detail_date)
        ## Dipakai BPJS Kesehatan by Company, by Employee dan Addition (by Company / by Employee), $result_sk dikirim karena isinya berubah selama loop
        $bpjs_kes_dasar = function (array $result_sk) use ($biodata, $trn_template_gaji, $sk_gaji, $bpjs_kes_rate): float {
            $formula = $biodata->trn_npp_bpjs_kes_one->bpjs->formula->where('kode_template_gaji', $trn_template_gaji->kode_template_gaji)->first();

            preg_match_all('/([+-]?[^+-]+)/', $formula->formula, $formula_komponen);

            $formula_komponen_clean = array_map(function ($item) {

                $item = trim($item);

                // Remove "+"
                if (str_starts_with($item, '+')) {
                    return substr($item, 1);
                }

                return $item;
            }, $formula_komponen[0]);

            $total = 0;

            while (count($formula_komponen_clean) > 0) {

                $pengali = 1;
                if ($formula_komponen_clean[0][0] == "-") {
                    $pengali = -1;
                    $formula_komponen_clean[0] = substr($formula_komponen_clean[0], 1);
                }

                if ($biodata->trn_npp_bpjs_kes_one->bpjs->tipe_bpjs == "by Current Salary") {
                    $kg = $sk_gaji->where('kode_komponen_gaji', $formula_komponen_clean[0]);
                } else {
                    $kg = collect($result_sk)->where('kode_komponen_gaji', $formula_komponen_clean[0]);
                }

                if (count($kg) > 0) {
                    foreach ($kg as $k) {
                        $total += $k->upah * $pengali;
                    }
                }

                $formula_komponen_clean = array_slice($formula_komponen_clean, 1);
            }

            ## min_gaji pindah dari mst_bpjs_kes_formula ke mst_bpjs_kes_detail_date, batas bawah sebelum dibatasi premi_maks
            $total = $total < $bpjs_kes_rate->min_gaji ? $bpjs_kes_rate->min_gaji : $total;
            $total = $bpjs_kes_rate->premi_maks <= $total ? $bpjs_kes_rate->premi_maks : $total;

            return (float) $total;
        };

        ## Syarat yang sama untuk semua BPJS Kesehatan: periode bulan ini, tidak resign bulan lalu, BPJS sudah mulai dan ada rate
        $bpjs_kes_berlaku = (isset($biodata->tanggal_resign) && $resign_date->month != $date_posting_last_month->month || !isset($biodata->tanggal_resign))
            && isset($biodata->trn_npp_bpjs_kes_one) && isset($bpjs_kes_awal)
            && ($bpjs_kes_awal->year < $date_posting->year || $bpjs_kes_awal->year == $date_posting->year && $bpjs_kes_awal->month <= $date_posting->month)
            && isset($bpjs_kes_rate);

        ## BPJS
        foreach ($result_sk as $index => $komponen) {

            if ($komponen->komponen_gaji->type == "BPJS Kesehatan by Company" && $komponen->periode == $date_posting->format('Y-m-d') && $bpjs_kes_berlaku) {
                $result_sk[$index]->upah = round($bpjs_kes_dasar($result_sk) * $bpjs_kes_rate->perusahaan / 100);
            } else if ($komponen->komponen_gaji->type == "BPJS Kesehatan by Employee" && $komponen->periode == $date_posting->format('Y-m-d') && $bpjs_kes_berlaku) {
                $result_sk[$index]->upah = round($bpjs_kes_dasar($result_sk) * $bpjs_kes_rate->karyawan / 100);
            } else if (
                ($komponen->komponen_gaji->type == "BPJS Kesehatan Addition by Company" || $komponen->komponen_gaji->type == "BPJS Kesehatan Addition by Employee")
                && $komponen->periode == $date_posting->format('Y-m-d') && $bpjs_kes_berlaku
            ) {
                ## Tambahan orang yang ikut BPJS Kesehatan karyawan: dasar yang sama x rate (perusahaan / karyawan) x jumlah orang aktif (trn_bpjs_kes_detail)
                $jumlah_tambahan = $biodata->trn_bpjs_kes_one?->detail?->count() ?? 0;
                $rate_tambahan = $komponen->komponen_gaji->type == "BPJS Kesehatan Addition by Company" ? $bpjs_kes_rate->perusahaan : $bpjs_kes_rate->karyawan;

                $result_sk[$index]->upah = $jumlah_tambahan > 0 ? round($bpjs_kes_dasar($result_sk) * $rate_tambahan / 100 * $jumlah_tambahan) : 0;
            } else if (
                $komponen->komponen_gaji->type == "BPJS Ketenagakerjaan" && $komponen->periode == $date_posting->format('Y-m-d') &&
                isset($biodata->trn_npp_bpjs_tk_one) && ($bpjs_tk_awal->year < $date_posting->year || $bpjs_tk_awal->year == $date_posting->year && $bpjs_tk_awal->month <= $date_posting->month) && isset($bpjs_tk_awal)
            ) {

                $bpjs_komponen = $bpjs_komponen_gaji->where('kode_komponen_gaji', $komponen->komponen_gaji->kode)->first();

                preg_match_all('/([+-]?[^+-]+)/', $bpjs_komponen->formula, $bpjs_formula);

                $bpjs_formula_clean = array_map(function ($item) {

                    $item = trim($item);

                    // Remove "+"
                    if (str_starts_with($item, '+')) {
                        return substr($item, 1);
                    }

                    return $item;
                }, $bpjs_formula[0]);

                ## Rate, min_gaji dan maks_gaji_jp yang berlaku di bulan posting
                $bpjs_tk_detail_date = $biodata->trn_npp_bpjs_tk_one->bpjs->bpjs_tk_detail_date->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'))->first();

                $bpjs_tk_pengali = [];
                while (count($bpjs_formula_clean) > 0) {

                    $pengali = 1;
                    if ($bpjs_formula_clean[0][0] == "-") {
                        $pengali = -1;
                        $bpjs_formula_clean[0] = substr($bpjs_formula_clean[0], 1);
                    }

                    if (Carbon::today('Asia/Jakarta')->gt($birth_date->copy()->addYear($bpjs_tk_detail_date->maks_umur_jp)) && ($bpjs_formula_clean[0] == "jp_p" || $bpjs_formula_clean[0] == "jp_tk")) {
                        $bpjs_formula_clean = array_slice($bpjs_formula_clean, 1);
                        continue;
                    }

                    $bpjs_tk_pengali[] = $bpjs_tk_detail_date->{$bpjs_formula_clean[0]} * $pengali;

                    $bpjs_formula_clean = array_slice($bpjs_formula_clean, 1);
                }

                $total = 0;
                if ($biodata->trn_npp_bpjs_tk_one->bpjs->formula == "Job Level") {
                    $premi_maks = $biodata->trn_npp_bpjs_tk_one->bpjs->bpjs_tk_job_level->where('kode_tingkat_jabatan', $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan)->where('kode_bpjs_tk', $biodata->trn_npp_bpjs_tk_one->bpjs->kode)->first()->formula;
                    $min_gaji = $biodata->trn_npp_bpjs_tk_one->bpjs->bpjs_tk_job_level->where('kode_tingkat_jabatan', $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan)->where('kode_bpjs_tk', $biodata->trn_npp_bpjs_tk_one->bpjs->kode)->first()->min_gaji;

                    if ($total <= $premi_maks) {
                        $total = $premi_maks;
                    }
                    if ($total <= $min_gaji) {
                        $total = $min_gaji;
                    }
                } else {
                    $bpjs_komponen = $bpjs_komponen_gaji->where('kode_komponen_gaji', $komponen->komponen_gaji->kode)->first();

                    preg_match_all('/([+-]?[^+-]+)/', $bpjs_komponen->formula, $bpjs_formula);

                    $bpjs_formula_clean = array_map(function ($item) {

                        $item = trim($item);

                        // Remove "+"
                        if (str_starts_with($item, '+')) {
                            return substr($item, 1);
                        }

                        return $item;
                    }, $bpjs_formula[0]);

                    $formula = $biodata->trn_npp_bpjs_tk_one->bpjs->bpjs_tk_formula->where('kode_template_gaji', $trn_template_gaji->kode_template_gaji)->first();

                    preg_match_all('/([+-]?[^+-]+)/', $formula->formula, $formula_komponen);

                    $formula_komponen_clean = array_map(function ($item) {

                        $item = trim($item);

                        // Remove "+"
                        if (str_starts_with($item, '+')) {
                            return substr($item, 1);
                        }

                        return $item;
                    }, $formula_komponen[0]);

                    $total_sk_gaji = 0;

                    while (count($formula_komponen_clean) > 0) {

                        $pengali = 1;
                        if ($formula_komponen_clean[0][0] == "-") {
                            $pengali = -1;
                            $formula_komponen_clean[0] = substr($formula_komponen_clean[0], 1);
                        }

                        $kg = collect($result_sk)->where('kode_komponen_gaji', $formula_komponen_clean[0]);

                        if (count($kg) > 0) {
                            foreach ($kg as $k) {
                                $total += $k->upah * $pengali;
                                $total_sk_gaji += $k->upah;
                            }
                        }

                        $formula_komponen_clean = array_slice($formula_komponen_clean, 1);
                    }

                    if ($biodata->trn_npp_bpjs_tk_one->bpjs->formula == "Highest UMP vs Salary") {
                        ## UMR yang berlaku di tanggal posting (bukan sembarang baris UMR kota)
                        $umr = UMRModel::on_date($biodata->riwayat_posisi->trn_posisi->trn_department->lokasi->kode_kota ?? null, $date_posting->format('Y-m-d'));
                        $premi_maks = $umr->upah ?? 0;

                        if ($total <= $premi_maks) {
                            $total = $premi_maks;
                        }
                    }

                    ## min_gaji dan maks_gaji_jp pindah dari mst_bpjs_tk_formula ke mst_bpjs_tk_detail_date
                    if ($total < $bpjs_tk_detail_date->min_gaji) {
                        $total = $bpjs_tk_detail_date->min_gaji;
                    }

                    ## ini untuk jp, maks_gaji_jp 0 dianggap belum diisi (tidak ada batas)
                    if (($komponen->komponen_gaji->kode == "D08" || $komponen->komponen_gaji->kode == "I60") && $bpjs_tk_detail_date->maks_gaji_jp > 0 && $total > $bpjs_tk_detail_date->maks_gaji_jp) {
                        $total = $bpjs_tk_detail_date->maks_gaji_jp;
                    }
                }

                foreach ($bpjs_tk_pengali as $tk_pengali) {
                    $result_sk[$index]->upah += round($total * $tk_pengali / 100);
                }
            }
        }

        ## Deduction komponen gaji
        foreach ($result_sk as $index => $komponen) {

            ## Disini hardcode dulu untuk I15 dikarenakan belum ada fiturnya
            if ($komponen->sk_gaji == 1 && $komponen->kode_komponen_gaji != "I15" && $komponen->komponen_gaji->type != "Editable" || $komponen->komponen_gaji->type == "BPJS Kesehatan by Company" || $komponen->komponen_gaji->type == "BPJS Kesehatan by Employee" || $komponen->komponen_gaji->type == "BPJS Kesehatan Addition by Company" || $komponen->komponen_gaji->type == "BPJS Kesehatan Addition by Employee" || $komponen->komponen_gaji->type == "BPJS Ketenagakerjaan") {
                continue;
            }

            if ($komponen->komponen_gaji->type == "Formula") {

                preg_match_all('/([+-]?[^+-]+)/', $komponen->formula, $formula_komponen);

                $formula_komponen_clean = array_map(function ($item) {

                    $item = trim($item);

                    // Remove "+"
                    if (str_starts_with($item, '+')) {
                        return substr($item, 1);
                    }

                    return $item;
                }, $formula_komponen[0]);

                $total = 0;

                while (count($formula_komponen_clean) > 0) {

                    $pengali = 1;
                    if ($formula_komponen_clean[0][0] == "-") {
                        $pengali = -1;
                        $formula_komponen_clean[0] = substr($formula_komponen_clean[0], 1);
                    }

                    $kg = collect($result_sk)->where('kode_komponen_gaji', $formula_komponen_clean[0])->where('periode', $date_posting->format('Y-m-d'))->first();

                    if (isset($kg)) {
                        $total += $kg->upah * $pengali;
                    }

                    $formula_komponen_clean = array_slice($formula_komponen_clean, 1);
                }

                $result_sk[$index]->upah = round($total);
            }

            if ($prorate && $komponen->komponen_gaji->type != "Editable") {

                if ($rapel) {

                    $komponen_last_month = $komponen_gaji_last_month->where('kode_komponen_gaji', $komponen->kode_komponen_gaji)->first();

                    if (!isset($komponen_last_month)) {
                        $komponen_last_month = $komponen;
                    }

                    if ($komponen->komponen_gaji->type == "Formula") {

                        preg_match_all('/([+-]?[^+-]+)/', $komponen_last_month->formula, $formula_komponen);

                        $formula_komponen_clean = array_map(function ($item) {

                            $item = trim($item);

                            // Remove "+"
                            if (str_starts_with($item, '+')) {
                                return substr($item, 1);
                            }

                            return $item;
                        }, $formula_komponen[0]);

                        $total = 0;

                        while (count($formula_komponen_clean) > 0) {

                            $pengali = 1;
                            if ($formula_komponen_clean[0][0] == "-") {
                                $pengali = -1;
                                $formula_komponen_clean[0] = substr($formula_komponen_clean[0], 1);
                            }

                            $kg = collect($result_sk)->where('kode_komponen_gaji', $formula_komponen_clean[0])->where('periode', $date_posting_last_month->format('Y-m-d'))->first();

                            if (isset($kg)) {
                                $total += $kg->upah * $pengali;
                            }

                            $formula_komponen_clean = array_slice($formula_komponen_clean, 1);
                        }

                        $result_sk[] = (object) [
                            "kode_template_gaji" => $komponen_last_month->kode_komponen_gaji,
                            "kode_komponen_gaji" => $komponen_last_month->kode_komponen_gaji,
                            "prorate" => $komponen_last_month->prorate,
                            "tanggal_pembayaran" => null,
                            "periode" => $date_posting_last_month->format('Y-m-d'),
                            "upah" => round($total),
                            "formula" => $komponen_last_month->formula,
                            "sk_gaji" => $komponen_last_month->sk_gaji,
                            "take_home_pay" => $komponen->komponen_gaji->take_home_pay,
                            "komponen_gaji" => $komponen_last_month->komponen_gaji
                        ];
                    }
                }

                if ($komponen->prorate == 1) {
                    if ($komponen->komponen_gaji->type != "Formula") {
                        if ($resign && $prorate_resign) {
                            $result_sk[$index]->upah = round($result_sk[$index]->upah * (($resign_date->day - $start_month->day + 1) / $end_month->day));
                        } else if ($prorate_month) {
                            $result_sk[$index]->upah = round($result_sk[$index]->upah * (($end_month->day - $join_date->day + 1) / $end_month->day));
                        }
                    }
                }
            }
        }

        $salary_schedule_id = [];
        ## Salary Schedule
        if (count($biodata->trn_jadwal_gaji) > 0) {
            foreach ($result_sk as $index => $komponen) {
                if ($komponen->komponen_gaji->type == "Items by Schedule") {
                    $salary = $biodata->trn_jadwal_gaji->where('kode_komponen_gaji', $komponen->kode_komponen_gaji);

                    $upah = 0;
                    if (count($salary) > 0) {
                        foreach ($salary as $s) {
                            $tanggal_awal = Carbon::parse($s->tanggal_awal);
                            $interval = $s->interval_per_periode;

                            $months = ($date_posting->year  - $tanggal_awal->year) * 12 + $date_posting->month - $tanggal_awal->month;

                            if ($months % $interval != 0) {
                                continue;
                            }

                            $salary_schedule_id[] = (object) [
                                "id" => $s->id,
                                "upah_per_periode" => $s->upah_per_periode
                            ];
                            $upah += $s->upah_per_periode;
                        }

                        $result_sk[$index]->upah = $upah;
                    }
                }
            }
        }

        ## Tambahan Bonus/THR, PPh dihitung bersama gaji di hitung_pajak
        if (isset($biodata->trn_tunjangan)) {
            foreach ($biodata->trn_tunjangan->detail as $detail) {
                ## PPh-21 / Tunjangan PPh-21 dihitung ulang di hitung_pajak, data lama dari posting bonus diabaikan
                if (in_array($detail->komponen_gaji->type, ["PPh-21", "Tunjangan PPh-21"])) {
                    continue;
                }

                $sk_idx = collect($result_sk)->search(fn($item) => $item->kode_komponen_gaji == $detail->kode_komponen_gaji && $item->periode == $date_posting->format('Y-m-d'));

                ## Komponen bonus/THR yang tidak ada di template gaji ditambahkan, supaya tidak menimpa komponen lain
                if ($sk_idx === false) {
                    $result_sk[] = (object) [
                        "kode_template_gaji" => $trn_template_gaji->kode_template_gaji,
                        "kode_komponen_gaji" => $detail->kode_komponen_gaji,
                        "prorate" => 0,
                        "tanggal_pembayaran" => null,
                        "periode" => $date_posting->format('Y-m-d'),
                        "upah" => 0,
                        "formula" => null,
                        "sk_gaji" => 0,
                        "take_home_pay" => $detail->take_home_pay,
                        "komponen_gaji" => $detail->komponen_gaji
                    ];
                    $sk_idx = array_key_last($result_sk);
                }

                $result_sk[$sk_idx]->upah = $detail->upah;
                if ($detail->komponen_gaji->type == "Bonus & Allowance Item") {
                    $result_sk[$sk_idx]->tanggal_pembayaran = $detail->tanggal_pembayaran;
                }
            }
        }

        ## Komponen gaji Daily
        $result_sk = $this->daily_hitung_gaji($request, $biodata, $result_sk);

        ## Ini untuk filter supaya proses kedepannya lebih cepat
        // $result_sk = array_filter($result_sk, function ($item) {
        //     return $item->upah != 0
        //     || in_array($item->komponen_gaji->type, [
        //         "Loan Installment",
        //         "Loan Subsidy",
        //         "PPh-21",
        //         "Tunjangan PPh-21",
        //     ]);
        // });

        return [
            "result" => $result_sk,
            "join_date" => $join_date,
            "salary_schedule_id" => $salary_schedule_id
        ];
    }

    ## Bandingkan kode perusahaan riwayat di bulan KPP berubah dengan riwayat 1 bulan sebelumnya (kecuali bulan 1)
    ## Return null kalau perusahaan sama (di-skip), selain itu return start month
    private function start_month_ganti_perusahaan($biodata, $kpp_date, $date_posting)
    {
        if ($kpp_date->month <= 1) {
            return null;
        }

        $riwayat_perusahaan = $biodata->riwayat_detail_perusahaan_all->sortBy('tanggal_awal');
        $kpp_month_end = $kpp_date->copy()->endOfMonth();
        $prev_month_end = $kpp_date->copy()->startOfMonth()->subDay();

        $riwayat_curr = $riwayat_perusahaan->filter(function ($item) use ($kpp_month_end) {
            return Carbon::parse($item->tanggal_awal)->lte($kpp_month_end);
        })->last();

        $riwayat_prev = $riwayat_perusahaan->filter(function ($item) use ($prev_month_end) {
            return Carbon::parse($item->tanggal_awal)->lte($prev_month_end);
        })->last();

        if (!isset($riwayat_curr) || !isset($riwayat_prev) || $riwayat_curr->detail_perusahaan->kode_perusahaan == $riwayat_prev->detail_perusahaan->kode_perusahaan) {
            return null;
        }

        return Carbon::parse($riwayat_curr->tanggal_awal)->year < $date_posting->year ? 1 : $kpp_date->month;
    }

    private function hitung_pajak($result,$biodata, $date_posting, $date_posting_last_month, $join_date, $biaya_jabatan_check, $ptkp, $pph_pajak_final, $nik)
    {
        $pph = [];

        $yearStart = $date_posting->copy()->startOfYear();
        $periodEnd = $date_posting->copy();

        $templates = $biodata->trn_template_pph->values();

        $template_pph_aktif = $templates->filter(function ($template, $index) use ($templates, $yearStart, $periodEnd) {
            $effectiveFrom = Carbon::parse($template->tanggal_efektif);

            // If this is the last template, it stays active indefinitely.
            if ($index == $templates->count() - 1) {
                $effectiveUntil = null;
            } else {
                $effectiveUntil = Carbon::parse(
                    $templates[$index + 1]->tanggal_efektif
                )->subDay();
            }

            return $effectiveFrom->lte($periodEnd)
                && (
                    is_null($effectiveUntil)
                    || $effectiveUntil->gte($yearStart)
                );
        })->values();

        $tanggal_resign = isset($biodata->tanggal_resign) ? Carbon::parse($biodata->tanggal_resign) : null;

        if ($date_posting->month == 12) {
            $pph_final_check = true;
        } else {
            $pph_final_check = false;
        }

        if (isset($tanggal_resign)) {
            $monthDiff = ($date_posting->year - $tanggal_resign->year) * 12 + ($date_posting->month - $tanggal_resign->month);
        } else {
            $monthDiff = 0;
        }

        $start_month = 1;
        if (isset($biodata->tanggal_resign) && ($tanggal_resign->month == $date_posting->month && ($tanggal_resign->year == $date_posting->year || $monthDiff == 1 && $tanggal_resign->gt($date_posting_last_month)))) {
            $pph_final_check = true;
        }

        $date_kpp = null;
        $curr_kpp = $biodata->trn_kpp_all->filter(function ($item) use ($date_posting) {
            $tanggal = Carbon::parse($item->tanggal_awal);

            return $tanggal->year < $date_posting->year
                || (
                    $tanggal->year == $date_posting->year
                    && $tanggal->month <= $date_posting->month
                );
        })->sortByDesc('tanggal_awal')->first();

        $next_kpp = $biodata->trn_kpp_all->filter(function ($item) use ($date_posting) {
            $tanggal = Carbon::parse($item->tanggal_awal);

            return $tanggal->year > $date_posting->year && $date_posting->month == 12
                || (
                    $tanggal->year == $date_posting->year
                    && $tanggal->month == $date_posting->month + 1
                );
        })->sortBy('tanggal_awal')->first();

        $change_kpp = false;
        ## KPP tanpa NPWP aktif dianggap NPWP kosong (tidak error)
        if (isset($curr_kpp) && isset($next_kpp) && substr($curr_kpp->kpp?->npwp_perusahaan?->npwp_coretax ?? '', 0, 10) != substr($next_kpp->kpp?->npwp_perusahaan?->npwp_coretax ?? '', 0, 10)) {
            $pph_final_check = true;
            if (isset($biodata->trn_last_spt)) {
                $date_kpp = $date_posting->copy();
            }
            else {
                $date_kpp = Carbon::parse($curr_kpp->tanggal_awal);
            }
            $change_kpp = true;
        }

        $segmentation = [];
        $curr_kpp_start_date = Carbon::parse($curr_kpp->tanggal_awal);

        $start_pph_date = isset($biodata->pph_status_last) ? Carbon::parse($biodata->pph_status_last->tanggal_awal) : $join_date->copy();

        ## Start month manipulation
        if ($join_date->year == $date_posting->year) {
            $start_month = $start_pph_date->year < $date_posting->year ? 1 : $start_pph_date->month;

            ## Kalau tanggal awal pph setelah cutoff bulan tersebut, dihitung mulai bulan berikutnya
            if ($start_pph_date->year == $date_posting->year) {
                $cutoff_pph = TrnCutoffDateModel::whereMonth('date', $start_pph_date->month)->whereYear('date', $start_pph_date->year)->first();
                if (isset($cutoff_pph) && $start_pph_date->gt(Carbon::parse($cutoff_pph->date))) {
                    $start_month = $start_pph_date->month + 1;
                }
            }
        } else if ($curr_kpp_start_date->year == $date_posting->year) {
            ## Kalau perusahaan tidak berganti di bulan KPP berubah, di-skip (mulai bulan 1)
            $start_month = $this->start_month_ganti_perusahaan($biodata, $curr_kpp_start_date, $date_posting) ?? 1;
        }

        ## Pengambilan pajak bulan berjalan
        foreach ($template_pph_aktif as $index => $template) {
            $tanggal_efektif_pph = Carbon::parse($template->tanggal_efektif);
            $segmentation_month = $tanggal_efektif_pph->year < $date_posting->year ? 1 : $tanggal_efektif_pph->month;

            ## Template pertama masuk bulan tanggal efektif hanya jika sebelum / sama dengan cutoff bulan tersebut, kalau lewat cutoff masuk bulan berikutnya
            if ($index == 0 && $tanggal_efektif_pph->year == $date_posting->year) {
                $cutoff_efektif = TrnCutoffDateModel::whereMonth('date', $tanggal_efektif_pph->month)->whereYear('date', $tanggal_efektif_pph->year)->first();

                if (isset($cutoff_efektif) && $tanggal_efektif_pph->gt(Carbon::parse($cutoff_efektif->date))) {
                    $segmentation_month = $tanggal_efektif_pph->month + 1;
                }
            }

            $segmentation[] = [
                "month" => $segmentation_month,
                "id_template" => $template->template_pph->id
            ];

            if ($index != count($template_pph_aktif) - 1) {
                continue;
            }

            foreach ($template->template_pph->detail as $indexxx => $detail) {

                if (!$pph_final_check && $detail->kode_komponen_pph > "07" && $detail->kode_komponen_pph != "10") {
                    continue;
                }

                $tgf = collect($result)->where("kode_komponen_gaji", $detail->kode_komponen_gaji);

                if (count($tgf) <= 0) {
                    continue;
                }

                $key_id =  "template_" . $template->template_pph->id;

                if (!isset($pph[$key_id][$detail->kode_komponen_pph])) {
                    $pph[$key_id][$detail->kode_komponen_pph] = [
                        "gross_up" => [],
                        "gross_up_total" => 0,
                        "netto" => [],
                        "netto_total" => 0,
                    ];
                }

                foreach ($tgf as $gf) {
                    if ($detail->tipe == "Netto") {
                        $pph[$key_id][$detail->kode_komponen_pph]["netto"][] = $gf;
                        if ($gf->komponen_gaji->iod == "Income") {
                            $pph[$key_id][$detail->kode_komponen_pph]["netto_total"] += $gf->upah;
                        } else {
                            $pph[$key_id][$detail->kode_komponen_pph]["netto_total"] -= $gf->upah;
                        }
                    } else {
                        $pph[$key_id][$detail->kode_komponen_pph]["gross_up"][] = $gf;
                        if ($gf->komponen_gaji->iod == "Income") {
                            $pph[$key_id][$detail->kode_komponen_pph]["gross_up_total"] += $gf->upah;
                        } else {
                            $pph[$key_id][$detail->kode_komponen_pph]["gross_up_total"] -= $gf->upah;
                        }
                    }
                }
            }
        }

        if (count($segmentation) <= 0) {
            $segmentation[] = [
                "month" => $start_month,
                "id_template" => null
            ];
        }

        ## ini untuk menambahkan segmentasi kalau misalnya KPP dia diganti baru bersamaan dengan dia resign
        ## Seharusnya di akhir tahun ada kasus yang sama tetap menjaga dapat bulan 12 saja dikarenakan 12 + 1 jadi 13
        $curr_kpp_date = Carbon::parse($curr_kpp->tanggal_awal);
        if (isset($tanggal_resign) && $curr_kpp_date->year == $tanggal_resign->year && !$change_kpp) {

            $date_kpp = Carbon::parse($curr_kpp->tanggal_awal);
            if ($curr_kpp_date->month != $tanggal_resign->month) {
                ## Kalau perusahaan tidak berganti di bulan KPP berubah, di-skip (start month tetap)
                $start_month = $this->start_month_ganti_perusahaan($biodata, $curr_kpp_date, $date_posting) ?? $start_month;
            }
            else {
                $start_month = $tanggal_resign->month;
            }
        }

        $segmentation[] = [
            "month" => $date_posting->month,
            "id_template" => null
        ];

        ## Ini untuk tambahin perhitungan gaji gaji sebelumnya final per tahun
        if ($pph_final_check && count($biodata->trn_gaji_final_pph) > 0) {
            foreach ($segmentation as $index => $s) {
                if (count($segmentation) - 1 == $index) {
                    break;
                }

                $pph_template_seg = PPHTemplateModel::with([
                    'detail' => function ($query) {
                        $query->orderBy('kode_komponen_pph');
                    }
                ])->where('id', $s["id_template"])->first();

                foreach ($pph_template_seg->detail as $detail) {
                    $curr_kpp_date = Carbon::parse($curr_kpp->tanggal_awal);

                    $trn_gf = [];
                    if ($index == count($segmentation) - 2) {

                        $trn_gf = $biodata->trn_gaji_final_pph->filter(function ($item) use ($segmentation, $index, $date_kpp, $start_month) {
                            $month = Carbon::parse($item->tanggal_periode)->month;

                            if (isset($date_kpp)) {
                                return $month >= $start_month;
                            }
                            else {
                                return $month >= $segmentation[$index]["month"] && $month < $segmentation[$index + 1]["month"];
                            }
                        });
                    }

                    foreach ($trn_gf as $trn) {

                        $trn_gfd = $trn->detail->where('kode_komponen_gaji', $detail->kode_komponen_gaji);

                        $key_id = "template_" . $segmentation[$index]["id_template"];

                        if (!isset($pph[$key_id][$detail->kode_komponen_pph])) {
                            $pph[$key_id][$detail->kode_komponen_pph] = [
                                "gross_up" => [],
                                "gross_up_total" => 0,
                                "netto" => [],
                                "netto_total" => 0,
                            ];
                        }

                        foreach ($trn_gfd as $gfd) {
                            if ($detail->tipe == "Netto") {
                                $pph[$key_id][$detail->kode_komponen_pph]["netto"][] = (object) [
                                    "kode_template_gaji" => $segmentation[$index]["id_template"],
                                    "kode_komponen_gaji" => $gfd->kode_komponen_gaji,
                                    "prorate" => null,
                                    "tanggal_pembayaran" => $gfd->tanggal_bayar,
                                    "periode" => $trn->tanggal_periode,
                                    "upah" => $gfd->upah,
                                    "formula" => null,
                                    "sk_gaji" => null,
                                    "take_home_pay" => $gfd->komponen_gaji->take_home_pay,
                                    "komponen_gaji" => $gfd->kode_komponen_gaji
                                ];

                                if ($gfd->komponen_gaji->iod == "Income") {
                                    $pph[$key_id][$detail->kode_komponen_pph]["netto_total"] += $gfd->upah;
                                } else {
                                    $pph[$key_id][$detail->kode_komponen_pph]["netto_total"] -= $gfd->upah;
                                }
                            } else {
                                $pph[$key_id][$detail->kode_komponen_pph]["gross_up"][] = (object) [
                                    "kode_template_gaji" => $segmentation[$index]["id_template"],
                                    "kode_komponen_gaji" => $gfd->kode_komponen_gaji,
                                    "prorate" => null,
                                    "tanggal_pembayaran" => $gfd->tanggal_bayar,
                                    "periode" => $trn->tanggal_periode,
                                    "upah" => $gfd->upah,
                                    "formula" => null,
                                    "sk_gaji" => null,
                                    "take_home_pay" => $gfd->komponen_gaji->take_home_pay,
                                    "komponen_gaji" => $gfd->kode_komponen_gaji
                                ];

                                if ($gfd->komponen_gaji->iod == "Income") {
                                    $pph[$key_id][$detail->kode_komponen_pph]["gross_up_total"] += $gfd->upah;
                                } else {
                                    $pph[$key_id][$detail->kode_komponen_pph]["gross_up_total"] -= $gfd->upah;
                                }
                            }
                        }
                    }
                }
            }
        }

        $total_netto = 0;
        $total_gross = 0;

        foreach ($segmentation as $index_seg => $seg) {

            if (count($segmentation) - 1 == $index_seg) {
                break;
            }

            if (!$pph_final_check && count($segmentation) - 2 > $index_seg) {
                continue;
            }

            if (count($segmentation) > 3 && count($segmentation) - 1 >= $index_seg) {
                $end_month = $segmentation[$index_seg + 1]["date"];
            } else if (isset($tanggal_resign)) {
                $end_month = $tanggal_resign->month;
            } else {
                $end_month = $segmentation[$index_seg + 1]["month"];
            }

            if (!isset($pph["template_" . $seg["id_template"]])) {
                continue;
            }

            foreach ($pph["template_" . $seg["id_template"]] as $key => $p) {
                if ($key > "07") {
                    break;
                }
                $total_gross += $p["gross_up_total"];
                $total_netto += $p["netto_total"];
            }

            $tunjangan_pph = 0;
            $pph_netto = 0;
            $pph_gross = 0;
            $check = false;
            $pph_last = 0;
            $pph_total_gaji_final = 0;

            if ($pph_final_check) {
                $biaya_jabatan_09 = 0;
                $iuran_pensiun_10 = 0;
                $pph_19 = 0;
                if (count($segmentation) >= 3) {
                    foreach ($pph as $p) {
                        $iuran_pensiun_10 += $p["10"]["netto_total"] + $p["10"]["gross_up_total"];
                    }
                } else {
                    $iuran_pensiun_10 = $pph["template_" . $seg["id_template"]]["10"]["netto_total"] + $pph["template_" . $seg["id_template"]]["10"]["gross_up_total"];
                }

                $curr_ptkp = $biodata->trn_ptkp->sortByDesc('tanggal_awal')->first();

                if ($total_gross > 0) {
                    $biaya_jabatan_09 = ($total_gross + $total_netto) * $biaya_jabatan_check->persentase / 100 > ($end_month - $start_month + 1) * $biaya_jabatan_check->maximum_biaya ? ($end_month - $start_month + 1) * $biaya_jabatan_check->maximum_biaya  : ($total_gross + $total_netto) * $biaya_jabatan_check->persentase / 100;

                    ## Untuk sementara zakat tidak dipakai karena tidak dipakai
                    $zakat_11 = 0;
                    $jumlah_pengurangan_12 = $biaya_jabatan_09 + $iuran_pensiun_10;

                    $ptkp_check = explode('/', $curr_ptkp->kode_tipe_ptkp);
                    $ptkp_16 = $ptkp->where('jenis_ptkp', "Wajib Pajak Sendiri")->first()->ptkp + ($ptkp_check[0] == "K" ? $ptkp->where('jenis_ptkp', "Wajib Pajak Menikah")->first()->ptkp : 0) + (int) $ptkp_check[1] * $ptkp->where('jenis_ptkp', "Jumlah Pajak per Tanggungan")->first()->ptkp;

                    while (!$check) {

                        $penghasilan_netto_13 = $total_netto;
                        $penghasilan_gross_13 = $total_gross + $tunjangan_pph;

                        $perhitungan_penghasilan_total_12 = $penghasilan_netto_13 + $penghasilan_gross_13 - $jumlah_pengurangan_12;
                        $spt_14 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt13 : 0;

                        $perhitungan_pph_tahunan_15 = $perhitungan_penghasilan_total_12 + $spt_14;

                        if (isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia") {
                            $perhitungan_pph_tahunan_15 += ($perhitungan_pph_tahunan_15 / ($end_month - $start_month + 1)) * 12;
                        }

                        $pendapatan_17 = floor(($perhitungan_pph_tahunan_15 - $ptkp_16) / 1000) * 1000;
                        $pendapatan_sudah_kena_pajak = 0;
                        $spt_19 = 0;

                        if ($pendapatan_17 > 0) {

                            foreach ($pph_pajak_final as $pph_pajak) {

                                $pendapatan_sisa = $pendapatan_17 - $pendapatan_sudah_kena_pajak;

                                if ($pendapatan_sisa <= 0) {
                                    break;
                                }

                                $batas_bawah = $pph_pajak->pendapatan_mulai;
                                $batas_atas = $pph_pajak->pendapatan_akhir;

                                $lapisan = min(
                                    $pendapatan_sisa,
                                    $batas_atas - $batas_bawah + 1
                                );

                                $spt_19 += $lapisan * $pph_pajak->persentase / 100;
                                $pendapatan_sudah_kena_pajak += $lapisan;
                            }

                            $pph_19 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt18 : 0;

                            if (isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia") {
                                $pph_gross = ($spt_19 / 12 * ($end_month - $start_month + 1)) - $pph_19;
                            }
                            else {
                                $pph_gross = $spt_19 - $pph_19;
                            }
                        }

                        $tunjangan_pph = $pph_gross;

                        if ($pph_last == $pph_gross) {
                            $check = true;
                        }

                        $pph_last = $pph_gross + $pph_netto;
                    }
                } else {
                    $biaya_jabatan_09 = round($total_netto * $biaya_jabatan_check->persentase / 100 > ($end_month - $start_month + 1) * $biaya_jabatan_check->maximum_biaya ? ($end_month - $start_month + 1) * $biaya_jabatan_check->maximum_biaya  : ($total_gross + $total_netto) * $biaya_jabatan_check->persentase / 100, 0);

                    ## Untuk sementara zakat tidak dipakai karena tidak dipakai
                    $zakat_11 = 0;
                    $jumlah_pengurangan_12 = $biaya_jabatan_09 + abs($iuran_pensiun_10) + $zakat_11;

                    $penghasilan_netto_13 = $total_netto - $jumlah_pengurangan_12;
                    $spt_14 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt13 : 0;

                    $perhitungan_pph_tahunan_15 = $penghasilan_netto_13 + $spt_14;
                    if (isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia") {
                        $perhitungan_pph_tahunan_15 = ($perhitungan_pph_tahunan_15 / ($end_month - $start_month + 1)) * 12;
                    }

                    $ptkp_check = explode('/', $curr_ptkp->kode_tipe_ptkp);

                    $ptkp_16 = $ptkp->where('jenis_ptkp', "Wajib Pajak Sendiri")->first()->ptkp + ($ptkp_check[0] == "K" ? $ptkp->where('jenis_ptkp', "Wajib Pajak Menikah")->first()->ptkp : 0) + (int) $ptkp_check[1] * $ptkp->where('jenis_ptkp', "Jumlah Pajak per Tanggungan")->first()->ptkp;

                    $pendapatan_17 = floor(($perhitungan_pph_tahunan_15 - $ptkp_16) / 1000) * 1000;

                    $pendapatan_sudah_kena_pajak = 0;
                    $spt_19 = 0;

                    if ($pendapatan_17 > 0) {
                        $tempp = [];
                        foreach ($pph_pajak_final as $pph_pajak) {

                            $pendapatan_sisa = $pendapatan_17 - $pendapatan_sudah_kena_pajak;

                            if ($pendapatan_sisa <= 0) {
                                break;
                            }

                            $batas_bawah = $pph_pajak->pendapatan_mulai;
                            $batas_atas = $pph_pajak->pendapatan_akhir;

                            $lapisan = min(
                                $pendapatan_sisa,
                                $batas_atas - $batas_bawah + ($batas_bawah == 0 ? 0 : 1)
                            );

                            $tempp[] = [
                                $lapisan,
                                $pph_pajak->persentase,
                                $pendapatan_sudah_kena_pajak,
                                $lapisan * $pph_pajak->persentase / 100
                            ];

                            $spt_19 += $lapisan * $pph_pajak->persentase / 100;
                            $pendapatan_sudah_kena_pajak += $lapisan;
                        }

                        $pph_19 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt18 : 0;

                        ### Apabila ada pajak sekalipun, harus ada flag yang menyatakan dia pengembalian pajak

                        if (isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia") {
                            $pph_netto = ($spt_19 / 12 * ($end_month - $start_month + 1)) - $pph_19;
                        }
                        else {
                            $pph_netto = $spt_19 - $pph_19;
                        }
                    }
                }

                $pph_pkp = $pph_gross + $pph_netto;

                ## Ini cek pengembalian pajak (hanya pada pph final),
                ## Apabila pajak yang dihitung lebih kecil dibandingkan dengan pajak yang dibayarkan per bulan maka pengembalian pajak
                if ($pph_final_check && count($segmentation) - 2 == $index_seg) {

                    $pph_total_final = $pph_netto + $pph_gross;
                    $trn_gf = $biodata->trn_gaji_final_pph->where(function ($item) use ($start_month) {
                        $tanggal_periode = Carbon::parse($item->tanggal_periode);

                        return $tanggal_periode->month >= $start_month;
                    })->pluck('detail')->flatten()->where('komponen_gaji.type', "PPh-21")->values();

                    // Nanti untuk save pph final
                    if (count($trn_gf) > 0) {
                        $pph_total_gaji = $trn_gf->pluck('upah')->sum();

                        if ($pph_total_gaji > $pph_total_final) {
                            $pph_total_gaji_final = $pph_total_gaji;
                            $pph_total_gaji = $pph_total_gaji - $pph_total_final;
                        }
                    } else {
                        $pph_total_gaji = 0;
                    }

                    $pph_netto = -$pph_total_gaji;
                }
            } else {
                if ($total_gross > 0) {
                    $index = 0;
                    while (!$check) {
                        $trn_ptkp = $biodata->trn_ptkp->filter(function ($item) use ($date_posting) {
                            $start_date = Carbon::parse($item->tanggal_awal);
                            return $start_date->lte($date_posting);
                        })->sortBy('tanggal_awal')->last();
                        $pph_ter = $trn_ptkp->ptkp_ter->pph_ter->where('pendapatan_mulai', '<=', $total_gross + $tunjangan_pph + $total_netto)->where('pendapatan_akhir', '>=', $total_gross + $tunjangan_pph + $total_netto)->first();
                        $pph_netto = round($total_netto * $pph_ter->persentase / 100);
                        $pph_gross = round(($total_gross + $tunjangan_pph) * $pph_ter->persentase / 100);
                        $tunjangan_pph = $pph_gross;

                        if ($pph_last == $pph_gross + $pph_netto) {
                            $check = true;
                        }

                        $pph_last = $pph_gross + $pph_netto;
                        $index += 1;
                    }
                } else {
                    $trn_ptkp = $biodata->trn_ptkp->filter(function ($item) use ($date_posting) {
                        $start_date = Carbon::parse($item->tanggal_awal);
                        return $start_date->lte($date_posting);
                    })->sortBy('tanggal_awal')->last();
                    $pph_ter = $trn_ptkp->ptkp_ter->pph_ter->where('pendapatan_mulai', '<=', $total_gross + $tunjangan_pph + $total_netto)->where('pendapatan_akhir', '>=', $total_gross + $tunjangan_pph + $total_netto)->first();
                    $pph_netto = round($total_netto * $pph_ter->persentase / 100);
                }
            }

            foreach ($result as $index => $r) {
                if ($r->komponen_gaji->type == "Tunjangan PPh-21") {
                    $result[$index]->upah += $tunjangan_pph;
                }

                if ($r->komponen_gaji->type == "PPh-21") {
                    $result[$index]->upah += $pph_gross + $pph_netto;
                }
            }
        }

        if ($total_netto > 0 || $total_gross > 0) {
            $trn_pph_monthly = new TrnPPhMonthlyModel();
            $trn_pph_monthly->nik = $biodata->nik;
            $trn_pph_monthly->tanggal_periode = $date_posting->format('Y-m-d');
            $trn_pph_monthly->type = "monthly";
            $trn_pph_monthly->created_by = $nik;
            $trn_pph_monthly->updated_by = $nik;
            $trn_pph_monthly->save();

            $pph_monthly_detail = [];
            $pph_monthly_for_final = [];

            foreach ($pph as $p) {
                foreach ($p as $key => $detail) {
                    if (!isset($pph_monthly_detail[$key])) {
                        $pph_monthly_detail[$key] = [
                            "kode_komponen_pph" => $key,
                            "upah" => $p[$key]["gross_up_total"] + $p[$key]["netto_total"]
                        ];

                        if ($pph_final_check) {

                            $gross_per_hari = array_filter($detail["gross_up"], function ($item) use ($date_posting, $date_posting_last_month) {
                                $periode = Carbon::parse($item->periode);

                                $end_of_month = $date_posting_last_month->copy()->lastOfMonth();

                                return $item->upah != 0 && ($periode->year == $date_posting->year && $periode->month == $date_posting->month ||
                                    $periode->year == $date_posting_last_month->year &&  $periode->month == $date_posting_last_month->month && $periode->gt($date_posting_last_month) && $periode->lte($end_of_month));
                            });

                            $netto_per_hari = array_filter($detail["netto"], function ($item) use ($date_posting, $date_posting_last_month) {
                                $periode = Carbon::parse($item->periode);

                                $end_of_month = $date_posting_last_month->copy()->lastOfMonth();

                                return $item->upah != 0 && ($periode->year == $date_posting->year && $periode->month == $date_posting->month ||
                                    $periode->year == $date_posting_last_month->year &&  $periode->month == $date_posting_last_month->month && $periode->gt($date_posting_last_month) && $periode->lte($end_of_month));
                            });

                            if (!isset($pph_monthly_for_final[$key])) {
                                $pph_monthly_for_final[$key]["gross_up"] = [];
                                $pph_monthly_for_final[$key]["gross_up_total"] = 0;
                                $pph_monthly_for_final[$key]["netto"] = [];
                                $pph_monthly_for_final[$key]["netto_total"] = 0;
                            }

                            foreach ($gross_per_hari as $gross) {
                                $pph_monthly_for_final[$key]["gross_up"] = $gross;
                                if ($gross->komponen_gaji->iod == "Income") {
                                    $pph_monthly_for_final[$key]["gross_up_total"] += $gross->upah;
                                } else {
                                    $pph_monthly_for_final[$key]["gross_up_total"] -= $gross->upah;
                                }
                            }

                            foreach ($netto_per_hari as $netto) {
                                $pph_monthly_for_final[$key]["netto"][] = $netto;
                                if ($netto->komponen_gaji->iod == "Income") {
                                    $pph_monthly_for_final[$key]["netto_total"] += $netto->upah;
                                } else {
                                    $pph_monthly_for_final[$key]["netto_total"] -= $netto->upah;
                                }
                            }
                        }
                    } else {
                        $pph_monthly_detail[$key]["upah"] += $p[$key]["gross_up_total"] + $p[$key]["netto_total"];
                        if ($pph_final_check) {
                            $gross_per_hari = array_filter($detail["gross_up"], function ($item) use ($date_posting, $date_posting_last_month) {
                                $periode = Carbon::parse($item->periode);

                                $end_of_month = $date_posting_last_month->copy()->lastOfMonth();

                                return $item->upah != 0 && ($periode->year == $date_posting->year && $periode->month == $date_posting->month ||
                                    $periode->year == $date_posting_last_month->year &&  $periode->month == $date_posting_last_month->month && $periode->gt($date_posting_last_month) && $periode->lte($end_of_month));
                            });

                            $netto_per_hari = array_filter($detail["netto"], function ($item) use ($date_posting, $date_posting_last_month) {
                                $periode = Carbon::parse($item->periode);

                                $end_of_month = $date_posting_last_month->copy()->lastOfMonth();

                                return $item->upah != 0 && ($periode->year == $date_posting->year && $periode->month == $date_posting->month ||
                                    $periode->year == $date_posting_last_month->year &&  $periode->month == $date_posting_last_month->month && $periode->gt($date_posting_last_month) && $periode->lte($end_of_month));
                            });

                            if (!isset($pph_monthly_for_final)) {
                                $pph_monthly_for_final[$key]["gross_up"] = [];
                                $pph_monthly_for_final[$key]["gross_up_total"] = 0;
                                $pph_monthly_for_final[$key]["netto"] = [];
                                $pph_monthly_for_final[$key]["netto_total"] = 0;
                            }

                            foreach ($gross_per_hari as $gross) {
                                $pph_monthly_for_final[$key]["gross_up"] = $gross;
                                if ($gross->komponen_gaji->iod == "Income") {
                                    $pph_monthly_for_final[$key]["gross_up_total"] += $gross->upah;
                                } else {
                                    $pph_monthly_for_final[$key]["gross_up_total"] -= $gross->upah;
                                }
                            }

                            foreach ($netto_per_hari as $netto) {
                                $pph_monthly_for_final[$key]["netto"][] = $netto;
                                if ($netto->komponen_gaji->iod == "Income") {
                                    $pph_monthly_for_final[$key]["netto_total"] += $netto->upah;
                                } else {
                                    $pph_monthly_for_final[$key]["netto_total"] -= $netto->upah;
                                }
                            }
                        }
                    }
                }
            }

            ## Komponen 01-07 boleh minus, selain itu (contoh 10 iuran pensiun) tetap absolut
            foreach ($pph_monthly_detail as $key => $detail) {
                $pph_monthly_detail[$key]["upah"] = abs($detail["upah"]);
            }

            ## Ini masukkin tunjangan pph
            if ($total_gross > 0) {
                $pph_monthly_detail["02"] = [
                    "kode_komponen_pph" => "02",
                    "upah" => $tunjangan_pph
                ];
            }

            ## Ini untuk PPh monthly
            if ($pph_final_check) {

                $total_gross_monthly = 0;
                $total_netto_monthly = 0;
                $tunjangan_pph_monthly = 0;
                foreach ($pph_monthly_for_final as $key => $p) {
                    if ($key > "07") {
                        break;
                    }
                    $total_gross_monthly += $p["gross_up_total"];
                    $total_netto_monthly += $p["netto_total"];
                }

                if ($total_gross_monthly > 0) {

                    $index = 0;
                    $pph_last = -1;
                    $check = false;

                    while (!$check) {
                        $trn_ptkp = $biodata->trn_ptkp->filter(function ($item) use ($date_posting) {
                            $start_date = Carbon::parse($item->tanggal_awal);
                            return $start_date->lte($date_posting);
                        })->sortBy('tanggal_awal')->last();

                        $pph_ter = $trn_ptkp->ptkp_ter->pph_ter->where('pendapatan_mulai', '<=', $total_gross_monthly + $tunjangan_pph_monthly + $total_netto_monthly)->where('pendapatan_akhir', '>=', $total_gross_monthly + $tunjangan_pph_monthly + $total_netto_monthly)->first();
                        $pph_netto_monthly = round($total_netto_monthly * $pph_ter->persentase / 100);
                        $pph_gross_monthly = round(($total_gross_monthly + $tunjangan_pph_monthly) * $pph_ter->persentase / 100);
                        $tunjangan_pph_monthly = $pph_gross_monthly;

                        if ($pph_last == $pph_gross_monthly + $pph_netto_monthly) {
                            $check = true;
                        }

                        $pph_last = $pph_gross_monthly + $pph_netto_monthly;
                        $index += 1;
                    }
                }

                if ($total_gross_monthly > 0) {
                    $pph_monthly_for_final["02"] = [
                        "gross_up" => [],
                        "gross_up_total" => $tunjangan_pph_monthly,
                        "netto" => [],
                        "netto_total" => 0
                    ];
                }

                foreach ($pph_monthly_for_final as $key => $detail) {
                    $pph_monthly_for_final = new TrnPPhMonthlyDetailModel();
                    $pph_monthly_for_final->id_trn_pph_monthly = $trn_pph_monthly->id;
                    $upah_final = $detail["gross_up_total"] + $detail["netto_total"];
                    $pph_monthly_for_final->upah = $key > "07" ? abs($upah_final) : $upah_final;
                    $pph_monthly_for_final->kode_komponen_pph = $key;
                    $pph_monthly_for_final->created_by = $nik;
                    $pph_monthly_for_final->updated_by = $nik;
                    $pph_monthly_for_final->save();
                }

                $trn_pph_yearly = new TrnPPhMonthlyModel();
                $trn_pph_yearly->nik = $biodata->nik;
                $trn_pph_yearly->tanggal_periode = $date_posting->format('Y-m-d');
                $trn_pph_yearly->type = "final";
                $trn_pph_yearly->created_by = $nik;
                $trn_pph_yearly->updated_by = $nik;
                $trn_pph_yearly->save();

                $pph_monthly_detail["08"] = [
                    "kode_komponen_pph" => "08",
                    "upah" => $total_netto + $total_gross
                ];

                $pph_monthly_detail["09"] = [
                    "kode_komponen_pph" => "09",
                    "upah" => abs($biaya_jabatan_09)
                ];

                $pph_monthly_detail["10"] = [
                    "kode_komponen_pph" => "10",
                    "upah" => abs($iuran_pensiun_10)
                ];

                ## Zakat 0
                $pph_monthly_detail["11"] = [
                    "kode_komponen_pph" => "11",
                    "upah" => 0
                ];


                $pph_monthly_detail["12"] = [
                    "kode_komponen_pph" => "12",
                    "upah" => $pph_monthly_detail["09"]["upah"] + $pph_monthly_detail["10"]["upah"] + $pph_monthly_detail["11"]["upah"]
                ];

                $pph_monthly_detail["13"] = [
                    "kode_komponen_pph" => "13",
                    "upah" => abs($pph_monthly_detail["08"]["upah"] - $pph_monthly_detail["12"]["upah"])
                ];

                $pph_monthly_detail["14"] = [
                    "kode_komponen_pph" => "14",
                    "upah" => $spt_14
                ];

                if (isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia") {

                    $pph_monthly_detail["15"] = [
                        "kode_komponen_pph" => "15",
                        "upah" => ($pph_monthly_detail["13"]["upah"] + $pph_monthly_detail["14"]["upah"]) / ($end_month - $start_month + 1) * 12
                    ];
                }
                else {
                    $pph_monthly_detail["15"] = [
                        "kode_komponen_pph" => "15",
                        "upah" => $pph_monthly_detail["13"]["upah"] + $pph_monthly_detail["14"]["upah"]
                    ];
                }

                $pph_monthly_detail["16"] = [
                    "kode_komponen_pph" => "16",
                    "upah" => $ptkp_16
                ];

                $pph_monthly_detail["17"] = [
                    "kode_komponen_pph" => "17",
                    "upah" => $pph_monthly_detail["15"]["upah"] - $pph_monthly_detail["16"]["upah"] <= 0 ? 0 : (floor(($pph_monthly_detail["15"]["upah"] - $pph_monthly_detail["16"]["upah"]) / 1000) * 1000)
                ];

                $pph_monthly_detail["18"] = [
                    "kode_komponen_pph" => "18",
                    "upah" => $spt_19
                ];

                $pph_monthly_detail["19"] = [
                    "kode_komponen_pph" => "19",
                    "upah" => $pph_19
                ];

                ## ini untuk yang covid sekarang sudah tidak dipakai
                $pph_monthly_detail["20"] = [
                    "kode_komponen_pph" => "20",
                    "upah" => 0
                ];

                $pph_monthly_detail["21"] = [
                    "kode_komponen_pph" => "21",
                    "upah" => $pph_pkp
                ];

                $pph_monthly_detail["22"] = [
                    "kode_komponen_pph" => "22",
                    "upah" => $pph_total_gaji_final
                ];

                $pph_monthly_detail["23"] = [
                    "kode_komponen_pph" => "23",
                    "upah" => $pph_gross + $pph_netto
                ];

                foreach ($pph_monthly_detail as $key => $detail) {
                    $trn_pph_yearly_detail = new TrnPPhMonthlyDetailModel();
                    $trn_pph_yearly_detail->id_trn_pph_monthly = $trn_pph_yearly->id;
                    $trn_pph_yearly_detail->upah = $detail["upah"];
                    $trn_pph_yearly_detail->kode_komponen_pph = $detail["kode_komponen_pph"];
                    $trn_pph_yearly_detail->created_by = $nik;
                    $trn_pph_yearly_detail->updated_by = $nik;
                    $trn_pph_yearly_detail->save();
                }
            } else {

                foreach ($pph_monthly_detail as $key => $detail) {
                    $trn_pph_monthly_detail = new TrnPPhMonthlyDetailModel();
                    $trn_pph_monthly_detail->id_trn_pph_monthly = $trn_pph_monthly->id;
                    $trn_pph_monthly_detail->upah = $detail["upah"];
                    $trn_pph_monthly_detail->kode_komponen_pph = $detail["kode_komponen_pph"];
                    $trn_pph_monthly_detail->created_by = $nik;
                    $trn_pph_monthly_detail->updated_by = $nik;
                    $trn_pph_monthly_detail->save();
                }
            }
        }

        return $result;
    }

    private function hitung_tambahan($result, $biodata, $date_posting, $date_posting_last_month)
    {
        $loan_detail_id = [];
        ## Loan Installment & Loan Subsidy
        if (count($biodata->trn_pinjaman) > 0) {
            foreach ($result as $index => $komponen) {
                if ($komponen->komponen_gaji->type == "Loan Installment") {

                    $harga = 0;

                    $salary = $biodata->trn_pinjaman->filter(function ($item) use ($komponen, $date_posting) {

                        if ($item->tenor == 1) {
                            $end_date = Carbon::parse($item->tanggal_efektif)->endOfMonth();
                        } else {
                            $end_date = Carbon::parse($item->tanggal_efektif)->addMonths($item->tenor)->endOfMonth();
                        }

                        return $item->tipe_pinjaman->pinjaman_komponen_gaji->kode_komponen_gaji == $komponen->kode_komponen_gaji && ($date_posting->year < $end_date->year || $date_posting->year == $end_date->year && $date_posting->month <= $end_date->month);
                    });

                    if (count($salary) > 0) {
                        foreach ($salary as $s) {
                            $loan_detail_id[] = $s->id;
                            $harga += $s->detail_first_paid->harga * $s->tipe_pinjaman->porsi_karyawan / ($s->tipe_pinjaman->porsi_karyawan + $s->tipe_pinjaman->subsidi_perusahaan);
                        }

                        $result[$index]->upah = $harga;
                    }
                }

                if ($komponen->komponen_gaji->type == "Loan Subsidy") {
                    $harga = 0;

                    $salary = $biodata->trn_pinjaman->where('tipe_pinjaman.pinjaman_komponen_gaji.kode_komponen_gaji', $komponen->kode_komponen_gaji);

                    if (count($salary) > 0) {
                        foreach ($salary as $s) {
                            $loan_detail_id[] = $s->id;
                            $harga += $s->detail_first_paid->harga * $s->tipe_pinjaman->subsidi_perusahaan / ($s->tipe_pinjaman->porsi_karyawan + $s->tipe_pinjaman->subsidi_perusahaan);
                        }

                        $result[$index]->upah = $harga;
                    }
                }
            }
        }

        return [
            "result_sk" => $result,
            "loan_detail_id" => $loan_detail_id
        ];
    }

    public function unposting_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $process_month = Carbon::parse($input["date"]);
        $curr_month = Carbon::parse($process_month->year . "-" . $process_month->month . "-01");
        $curr_month_last_day = $curr_month->copy()->endOfMonth();

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $process_month->copy()->addMonth(-1)->month)->whereYear('date', $process_month->copy()->addMonth(-1)->year)->first();
        $date_posting_last_month = Carbon::parse($cutoff_last_month->date);

        ## Take current period
        $trn_gaji_final = TrnGajiFinalModel::with([
            'biodata' => function ($query) use ($date_posting, $curr_month, $curr_month_last_day) {
                $query->with([
                    'riwayat_detail_perusahaan_one' => function ($query) use ($date_posting) {
                        $query->with(['detail_perusahaan'])->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_posisi_one' => function ($query) use ($date_posting) {
                        $query->with(['trn_posisi.trn_department.lokasi.kota.umr'])->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_tingkat_jabatan_one' => function ($query) use ($date_posting) {
                        $query->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_tipe_karyawan_one'=> function ($query) use ($date_posting) {
                        $query->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_detail_perusahaan_first',
                    'riwayat_posisi_first',
                    'riwayat_tingkat_jabatan_first',
                    'riwayat_tipe_karyawan_first',
                    'trn_jadwal_gaji' => function ($query) use ($curr_month, $curr_month_last_day) {
                        $query->where('tanggal_awal', '<=', $curr_month_last_day)->where(function ($query) use ($curr_month) {
                            $query->where('tanggal_akhir', '>=', $curr_month->format('Y-m-d'))
                                ->where(function ($query) use ($curr_month) {
                                    $query->whereNull('tanggal_eliminasi')
                                        ->orWhere('tanggal_eliminasi', '>=', $curr_month->format('Y-m-d'));
                                });
                        });
                    },
                    'trn_pinjaman' => function ($query) use ($curr_month_last_day, $date_posting) {
                        $query->with([
                            'tipe_pinjaman.pinjaman_komponen_gaji',
                            'detail_first' => function ($query) use ($date_posting) {
                                $query->whereNotNull('tanggal_bayar')->whereMonth('periode_pembayaran', $date_posting->month)->whereYear('periode_pembayaran', $date_posting->year);
                            }
                        ])->where('tanggal_efektif', '<=', $curr_month_last_day->format('Y-m-d'))->whereHas('detail_first', function ($query) use ($date_posting) {
                            $query->whereNotNull('tanggal_bayar')->whereMonth('periode_pembayaran', $date_posting->month)->whereYear('periode_pembayaran', $date_posting->year);
                        })->where(function ($query) use ($date_posting) {
                            $query->whereYear('tanggal_eliminasi', '>', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                                ## Ini untuk pinjaman tanggal 2026-08-31 bulan itu adalah bulan terakhir
                                $query->whereYear('tanggal_eliminasi', $date_posting->year)->whereMonth('tanggal_eliminasi', '>=', $date_posting->month);
                            })->orWhereNull('tanggal_eliminasi');
                        });
                    },
                ]);
            },
            'detail'
        ])->where(function ($query) use ($input) {
            if (count($input['nik']) > 0 && count($input["kode_perusahaan"]) > 0) {
                $query->whereHas('biodata', function ($query) use ($input) {
                    $query->whereIn('nik', $input['nik']);
                })->orWhereHas(
                    'biodata.riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                    }
                );
            } else if (count($input["nik"]) > 0) {
                $query->whereIn("nik", $input["nik"]);
            } else if (count($input["kode_perusahaan"]) > 0) {
                $query->whereHas(
                    'biodata.riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn(
                            'kode_perusahaan',
                            $input['kode_perusahaan']
                        );
                    }
                );
            }
        })->whereDoesntHave('detail', function ($query) {
            $query->whereNotNull('tanggal_bayar');
        })->where(function ($query) use ($date_posting, $date_posting_last_month) {
            $query->where(function ($query) use ($date_posting) {
                $query->where(function ($query) use ($date_posting) {
                    $query->whereNull('tanggal_resign')->orWhere(function ($query) use ($date_posting) {
                        $query->whereYear('tanggal_resign', '<', $date_posting->year)->orWhere(function ($query) use ($date_posting) {
                            $query->whereYear('tanggal_resign', '=', $date_posting->year)->whereMonth('tanggal_resign', '>=', $date_posting->month);
                        });
                    });
                })->where(function ($query) use ($date_posting) {
                    $query->where(function ($query) use ($date_posting) {
                        $query->whereHas('biodata.riwayat_detail_perusahaan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('biodata.riwayat_posisi_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('biodata.riwayat_tingkat_jabatan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        })->whereHas('biodata.riwayat_tipe_karyawan_first', function ($query) use ($date_posting) {
                            $query->where(function ($query) use ($date_posting) {
                                $query->whereMonth('tanggal_awal', "<", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhere(function ($query) use ($date_posting) {
                                $query->whereDay('tanggal_awal', "<=", $date_posting->day)->whereMonth('tanggal_awal', "=", $date_posting->month)->whereYear('tanggal_awal', $date_posting->year);
                            })->orWhereYear("tanggal_awal", "<", $date_posting->year);
                        });
                    });
                });
            })->orWhereHas('biodata', function ($query) use ($date_posting_last_month) {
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
        })->whereNotNull('tanggal_posting')->whereMonth('tanggal_periode', $process_month->month)->whereYear('tanggal_periode', $process_month->year)->get();

        $nik_rapel = [];

        $trn_jadwal_gaji_id = $trn_gaji_final->pluck('biodata.trn_jadwal_gaji')->flatten()->pluck('id')->toArray();
        $trn_pinjaman_id = $trn_gaji_final->pluck('biodata.trn_pinjaman')->flatten()->pluck('id')->toArray();

        foreach ($trn_gaji_final as $trn) {

            $lowest = collect([
                $trn->biodata->riwayat_detail_perusahaan_first->tanggal_awal,
                $trn->biodata->riwayat_posisi_first->tanggal_awal,
                $trn->biodata->riwayat_tingkat_jabatan_first->tanggal_awal,
                $trn->biodata->riwayat_detail_perusahaan_first->tanggal_awal,
            ])->min();

            $start_date = Carbon::parse($lowest);
            $end_of_last_month = $date_posting_last_month->copy()->lastOfMonth();

            if ($start_date->gt($date_posting_last_month) & $start_date->lte($end_of_last_month)) {
                $nik_rapel[] = $trn->nik;
            }
        }

        ## Take rapel period
        $trn_gaji_final_rapel = TrnGajiFinalModel::with([
            'biodata' => function ($query) use ($date_posting) {
                $query->with([
                    'riwayat_detail_perusahaan_one' => function ($query) use ($date_posting) {
                        $query->with(['detail_perusahaan'])->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_posisi_one' => function ($query) use ($date_posting) {
                        $query->with(['trn_posisi.trn_department.lokasi.kota.umr'])->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_tingkat_jabatan_one' => function ($query) use ($date_posting) {
                        $query->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_tipe_karyawan_one'=> function ($query) use ($date_posting) {
                        $query->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_detail_perusahaan_first',
                    'riwayat_posisi_first',
                    'riwayat_tingkat_jabatan_first',
                    'riwayat_tipe_karyawan_first'
                ]);
            },
            'detail'
        ])->where(function ($query) use ($input) {
            if (count($input['nik']) > 0 && count($input["kode_perusahaan"]) > 0) {
                $query->whereHas('biodata', function ($query) use ($input) {
                    $query->whereIn('nik', $input['nik']);
                })->orWhereHas(
                    'biodata.riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                    }
                );
            } else if (count($input["nik"]) > 0) {
                $query->whereIn("nik", $input["nik"]);
            } else if (count($input["kode_perusahaan"]) > 0) {
                $query->whereHas(
                    'biodata.riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn(
                            'kode_perusahaan',
                            $input['kode_perusahaan']
                        );
                    }
                );
            }
        })->whereDoesntHave('detail', function ($query) {
            $query->whereNotNull('tanggal_bayar');
        })->whereIn('nik', $nik_rapel)->whereMonth('tanggal_periode', $date_posting_last_month->month)->whereYear('tanggal_periode', $date_posting_last_month->year)->get();

        $trn_pph_monthly = TrnPPhMonthlyModel::with([
            'detail',
            'biodata' => function ($query) use ($date_posting) {
                $query->with([
                    'riwayat_detail_perusahaan_one' => function ($query) use ($date_posting) {
                        $query->with(['detail_perusahaan'])->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_posisi_one' => function ($query) use ($date_posting) {
                        $query->with(['trn_posisi.trn_department.lokasi.kota.umr'])->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_tingkat_jabatan_one' => function ($query) use ($date_posting) {
                        $query->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                    'riwayat_tipe_karyawan_one'=> function ($query) use ($date_posting) {
                        $query->where('tanggal_akhir', '>=', $date_posting)->where('tanggal_awal', '<=', $date_posting);
                    },
                ]);
            },
        ])->where(function ($query) use ($input) {
            if (count($input['nik']) > 0 && count($input["kode_perusahaan"]) > 0) {
                $query->whereHas('biodata', function ($query) use ($input) {
                    $query->whereIn('nik', $input['nik']);
                })->orWhereHas(
                    'biodata.riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                    }
                );
            } else if (count($input["nik"]) > 0) {
                $query->whereIn("nik", $input["nik"]);
            } else if (count($input["kode_perusahaan"]) > 0) {
                $query->whereHas(
                    'biodata.riwayat_detail_perusahaan_one.detail_perusahaan',
                    function ($query) use ($input) {
                        $query->whereIn(
                            'kode_perusahaan',
                            $input['kode_perusahaan']
                        );
                    }
                );
            }
        })->whereMonth('tanggal_periode', $process_month->month)->whereYear('tanggal_periode', $process_month->year)->get();

        try {
            DB::beginTransaction();

            $id_trn_gaji_final_detail = $trn_gaji_final->pluck('detail')->flatten()->pluck('id')->toArray();

            $id_trn_gaji_final = $trn_gaji_final->pluck('id')->toArray();

            $id_trn_gaji_final_rapel_detail = $trn_gaji_final_rapel->pluck('detail')->flatten()->pluck('id')->toArray();

            $id_trn_gaji_rapel_final = $trn_gaji_final_rapel->pluck('id')->toArray();

            $id_trn_pph_monthly_detail = $trn_pph_monthly->pluck('detail')->flatten()->pluck('id')->toArray();

            $id_trn_pph_monthly = $trn_pph_monthly->pluck('id')->toArray();

            collect($trn_jadwal_gaji_id)->unique()->chunk(1000)->each(function ($chunk) use ($date_posting) {
                TrnJadwalGajiDetailModel::whereIn('id_trn_jadwal_gaji', $chunk->values()->all())->whereMonth('tanggal_periode', $date_posting->month)
                    ->whereYear('tanggal_periode', $date_posting->year)->delete();
            });

            collect($trn_pinjaman_id)->unique()->chunk(1000)->each(function ($chunk) use ($date_posting, $nik) {
                TrnPinjamanDetailModel::whereIn('id_trn_pinjaman', $chunk->values()->all())->whereMonth('periode_pembayaran', $date_posting->month)
                    ->whereYear('periode_pembayaran', $date_posting->year)->update([
                        "tanggal_bayar" => null,
                        "id_detail_perusahaan" => null,
                        "id_trn_posisi" => null,
                        "kode_tingkat_jabatan" => null,
                        "kode_tipe_karyawan" => null,
                        "updated_at" => Carbon::now(),
                        "updated_by" => $nik
                    ]);
            });

            collect($id_trn_gaji_final_detail)->unique()->chunk(1000)->each(function ($chunk) {
                TrnGajiFinalDetailModel::whereIn('id', $chunk)->delete();
            });

            collect($id_trn_gaji_final_rapel_detail)->unique()->chunk(1000)->each(function ($chunk) {
                TrnGajiFinalDetailModel::whereIn('id', $chunk)->delete();
            });

            collect($id_trn_gaji_final)->unique()->chunk(1000)->each(function ($chunk) use ($nik) {
                TrnGajiFinalModel::whereIn('id', $chunk)->update([
                    "tanggal_posting" => null,
                    "total_income" => null,
                    "total_deduction" => null,
                    "total_thp" => null,
                    "total_thp_upah" => null,
                    "total_thp_non_upah" => null,
                    "total_thp_ik" => null,
                    "total_non_thp" => null,
                    "updated_at" => Carbon::now()->format('Y-m-d'),
                    "updated_by" => $nik
                ]);
            });

            collect($id_trn_gaji_rapel_final)->unique()->chunk(1000)->each(function ($chunk) use ($nik) {
                TrnGajiFinalModel::whereIn('id', $chunk)->update([
                    "tanggal_posting" => null,
                    "total_income" => null,
                    "total_deduction" => null,
                    "total_thp" => null,
                    "total_thp_upah" => null,
                    "total_thp_non_upah" => null,
                    "total_thp_ik" => null,
                    "total_non_thp" => null,
                    "updated_at" => Carbon::now()->format('Y-m-d'),
                    "updated_by" => $nik
                ]);
            });

            collect($id_trn_pph_monthly_detail)->unique()->chunk(1000)->each(function ($chunk) {
                TrnPPhMonthlyDetailModel::whereIn('id', $chunk)->delete();
            });

            collect($id_trn_pph_monthly)->unique()->chunk(1000)->each(function ($chunk) {
                TrnPPhMonthlyModel::whereIn('id', $chunk)->delete();
            });

            // TrnGajiFinalDetailModel::whereIn('id', $id_trn_gaji_final_detail)->orWhereIn('id', $id_trn_gaji_final_rapel_detail)->delete();
            // TrnGajiFinalModel::whereIn('id', $id_trn_gaji_final)->orWhereIn('id', $id_trn_gaji_rapel_final)->update([
            //     "tanggal_posting" => null,
            //     "total_income" => null,
            //     "total_deduction" => null,
            //     "total_thp" => null,
            //     "total_thp_upah" => null,
            //     "total_thp_non_upah" => null,
            //     "total_thp_ik" => null,
            //     "total_non_thp" => null,
            //     "updated_at" => Carbon::now()->format('Y-m-d'),
            //     "updated_by" => $nik
            // ]);

            // TrnPPhMonthlyDetailModel::whereIn('id', $id_trn_pph_monthly_detail)->delete();
            // TrnPPhMonthlyModel::whereIn('id', $id_trn_pph_monthly)->delete();

            DB::commit();
        } catch (Throwable $e) {
            DB::rollback();
            Log::info($e);
            $res["message"] = "There is an error unposting salary";
            $this->jsonFalse($res);
        }

        $res["message"] = "Sucessfully unposting salary";
        $this->jsonTrue($res);
    }

    public function pph_21_final(Request $request)
    {
        ## edit from here
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $process_month = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        ## Biaya jabatan yang berlaku di tanggal posting (tahun_berlaku sudah diganti tanggal_awal - tanggal_akhir)
        $biaya_jabatan_check = BiayaJabatanModel::where('aktif', 1)->berlaku($date_posting)->orderBy('tanggal_awal', 'desc')->first();
        $ptkp = PTKPModel::berlaku($date_posting)->get();
        $pph_pajak_final = PPHPajakModel::berlaku($date_posting)->orderBy('pendapatan_mulai')->get();

        $kandidat = $this->pph_21_final_kandidat($date_posting, isset($input["nik"]) && is_array($input["nik"]) ? $input["nik"] : []);
        $nik_sudah_final = $kandidat["nik_sudah_final"];
        $biodata_input = $kandidat["biodata"];

        $success = [];
        $failed = [];

        foreach ($biodata_input as $biodata) {
            try {
                $hasil = $this->pph_21_final_hitung($biodata, $date_posting, $biaya_jabatan_check, $ptkp, $pph_pajak_final);

                if (isset($hasil["failed"])) {
                    $failed[] = [
                        "nik" => $biodata->nik,
                        "message" => $hasil["failed"]
                    ];
                    continue;
                }

                ## The models use the default connection (cross-database table names), so the transaction must too
                DB::beginTransaction();

                $trn_pph_final = new TrnPPhMonthlyModel();
                $trn_pph_final->nik = $biodata->nik;
                $trn_pph_final->tanggal_periode = $date_posting->format('Y-m-d');
                $trn_pph_final->type = "final";
                $trn_pph_final->created_by = $nik;
                $trn_pph_final->updated_by = $nik;
                $trn_pph_final->save();

                foreach ($hasil["pph_detail"] as $key => $upah) {
                    $trn_pph_final_detail = new TrnPPhMonthlyDetailModel();
                    $trn_pph_final_detail->id_trn_pph_monthly = $trn_pph_final->id;
                    $trn_pph_final_detail->kode_komponen_pph = $key;
                    $trn_pph_final_detail->upah = $upah;
                    $trn_pph_final_detail->created_by = $nik;
                    $trn_pph_final_detail->updated_by = $nik;
                    $trn_pph_final_detail->save();
                }

                ## Hasil hitung disimpan dengan angka sebelum dan sesudah pembetulan, untuk layar PPh 21 final
                $this->simpan_pph_21_final($biodata, $date_posting, $hasil["curr_kpp"], $hasil["curr_ptkp"], $hasil["gaji_final_lalu"], $hasil["angka"], $nik);

                DB::commit();

                $success[] = $biodata->nik;
            } catch (Throwable $e) {
                Log::info($biodata->nik);
                Log::info($e->getMessage());
                Log::info($e->getFile());
                Log::info($e->getLine());
                DB::rollBack();

                $failed[] = [
                    "nik" => $biodata->nik,
                    "message" => "Terjadi kesalahan ketika menghitung PPh 21 final"
                ];
            }
        }

        ## Sudah punya pph final di bulan ini (misalnya dibuat saat posting gaji bulan resign), jadi tidak dihitung ulang
        /** @var array<int, string> $already_final */
        $already_final = collect($nik_sudah_final)->unique()
            ->when(isset($input["nik"]) && count($input["nik"]) > 0, function ($nik_list) use ($input) {
                return $nik_list->intersect($input["nik"]);
            })->sort()->values()->all();

        $res["message"] = count($success) > 0
            ? "Berhasil menghitung PPh 21 final"
            : "Tidak ada karyawan yang dihitung PPh 21 final";
        $res["data"] = [
            "success" => $success,
            "failed" => $failed,
            "already_final" => $already_final
        ];
        $this->jsonTrue($res);
        ## to here
    }

    ## Hitung pph_21_final satu karyawan. Tidak menyimpan apa pun, dipakai pph_21_final, generate_pph21_final dan save_pph_21_final
    ## supaya angka yang dilihat sama dengan angka yang disimpan
    /**
     * @param Collection $ptkp
     * @param Collection $pph_pajak_final
     * @return array<string, mixed> berisi "failed" (pesan) kalau tidak bisa dihitung, kalau bisa: penghasilan, curr_kpp, curr_ptkp, gaji_final_lalu, pph_detail (kode 01 - 23), angka (bruto / pph_21 / tunjangan_pph sebelum dan sesudah pembetulan)
     */
    private function pph_21_final_hitung(BiodataModel $biodata, Carbon $date_posting, BiayaJabatanModel $biaya_jabatan_check, Collection $ptkp, Collection $pph_pajak_final): array
    {
        $penghasilan = $this->pph_21_final_penghasilan($biodata, $date_posting);
        $curr_kpp = $penghasilan["curr_kpp"];
        $jumlah_bulan = $penghasilan["jumlah_bulan"];
        $gaji_final_lalu = $penghasilan["gaji_final_lalu"];
        $pph = $penghasilan["pph"];
        $total_gross = $penghasilan["total_gross"];
        $total_netto = $penghasilan["total_netto"];

        if ($total_gross <= 0 && $total_netto <= 0) {
            return ["failed" => "Tidak ada penghasilan sebelum bulan resign"];
        }

        $iuran_pensiun_10 = isset($pph["10"]) ? $pph["10"]["netto_total"] + $pph["10"]["gross_up_total"] : 0;

        $meninggal = isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia";
        $spt_14 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt13 : 0;
        $pph_19 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt18 : 0;

        $curr_ptkp = $biodata->trn_ptkp->sortByDesc('tanggal_awal')->first();
        $ptkp_check = explode('/', $curr_ptkp->kode_tipe_ptkp);
        $ptkp_16 = $ptkp->where('jenis_ptkp', "Wajib Pajak Sendiri")->first()->ptkp + ($ptkp_check[0] == "K" ? $ptkp->where('jenis_ptkp', "Wajib Pajak Menikah")->first()->ptkp : 0) + (int) $ptkp_check[1] * $ptkp->where('jenis_ptkp', "Jumlah Pajak per Tanggungan")->first()->ptkp;

        ## Pajak progresif per lapisan
        $hitung_spt_19 = function ($pendapatan_17) use ($pph_pajak_final) {
            $spt_19 = 0;
            $pendapatan_sudah_kena_pajak = 0;

            foreach ($pph_pajak_final as $pph_pajak) {
                $pendapatan_sisa = $pendapatan_17 - $pendapatan_sudah_kena_pajak;

                if ($pendapatan_sisa <= 0) {
                    break;
                }

                $lapisan = min(
                    $pendapatan_sisa,
                    $pph_pajak->pendapatan_akhir - $pph_pajak->pendapatan_mulai + ($pph_pajak->pendapatan_mulai == 0 ? 0 : 1)
                );

                $spt_19 += $lapisan * $pph_pajak->persentase / 100;
                $pendapatan_sudah_kena_pajak += $lapisan;
            }

            return $spt_19;
        };

        $tunjangan_pph = 0;
        $pph_gross = 0;
        $pph_netto = 0;
        $spt_19 = 0;

        if ($total_gross > 0) {
            $biaya_jabatan_09 = ($total_gross + $total_netto) * $biaya_jabatan_check->persentase / 100 > $jumlah_bulan * $biaya_jabatan_check->maximum_biaya ? $jumlah_bulan * $biaya_jabatan_check->maximum_biaya : ($total_gross + $total_netto) * $biaya_jabatan_check->persentase / 100;
            $jumlah_pengurangan_12 = $biaya_jabatan_09 + abs($iuran_pensiun_10);

            $check = false;
            $pph_last = 0;
            while (!$check) {
                $perhitungan_pph_tahunan_15 = $total_netto + $total_gross + $tunjangan_pph - $jumlah_pengurangan_12 + $spt_14;

                if ($meninggal) {
                    $perhitungan_pph_tahunan_15 = ($perhitungan_pph_tahunan_15 / $jumlah_bulan) * 12;
                }

                $pendapatan_17 = floor(($perhitungan_pph_tahunan_15 - $ptkp_16) / 1000) * 1000;
                $spt_19 = $pendapatan_17 > 0 ? $hitung_spt_19($pendapatan_17) : 0;

                if ($pendapatan_17 > 0) {
                    $pph_gross = $meninggal ? ($spt_19 / 12 * $jumlah_bulan) - $pph_19 : $spt_19 - $pph_19;
                }

                $tunjangan_pph = $pph_gross;

                if ($pph_last == $pph_gross) {
                    $check = true;
                }

                $pph_last = $pph_gross;
            }
        } else {
            $biaya_jabatan_09 = round($total_netto * $biaya_jabatan_check->persentase / 100 > $jumlah_bulan * $biaya_jabatan_check->maximum_biaya ? $jumlah_bulan * $biaya_jabatan_check->maximum_biaya : $total_netto * $biaya_jabatan_check->persentase / 100, 0);
            $jumlah_pengurangan_12 = $biaya_jabatan_09 + abs($iuran_pensiun_10);

            $perhitungan_pph_tahunan_15 = $total_netto - $jumlah_pengurangan_12 + $spt_14;

            if ($meninggal) {
                $perhitungan_pph_tahunan_15 = ($perhitungan_pph_tahunan_15 / $jumlah_bulan) * 12;
            }

            $pendapatan_17 = floor(($perhitungan_pph_tahunan_15 - $ptkp_16) / 1000) * 1000;

            if ($pendapatan_17 > 0) {
                $spt_19 = $hitung_spt_19($pendapatan_17);
                $pph_netto = $meninggal ? ($spt_19 / 12 * $jumlah_bulan) - $pph_19 : $spt_19 - $pph_19;
            }
        }

        ## PPh terutang setahun
        $pph_pkp = $pph_gross + $pph_netto;

        ## PPh-21 yang sudah dipotong di gaji bulan-bulan sebelumnya
        $pph_dipotong = $gaji_final_lalu->pluck('detail')->flatten()->where('komponen_gaji.type', "PPh-21")->sum('upah');

        ## Detail komponen 01 - 07 & 10
        $pph_detail = [];
        foreach ($pph as $key => $p) {
            $pph_detail[$key] = abs($p["gross_up_total"] + $p["netto_total"]);
        }

        if ($total_gross > 0) {
            $pph_detail["02"] = $tunjangan_pph;
        }

        $pph_detail["08"] = $total_netto + $total_gross;
        $pph_detail["09"] = abs($biaya_jabatan_09);
        $pph_detail["10"] = abs($iuran_pensiun_10);
        ## Zakat 0
        $pph_detail["11"] = 0;
        $pph_detail["12"] = $pph_detail["09"] + $pph_detail["10"] + $pph_detail["11"];
        $pph_detail["13"] = abs($pph_detail["08"] - $pph_detail["12"]);
        $pph_detail["14"] = $spt_14;
        $pph_detail["15"] = $meninggal ? ($pph_detail["13"] + $pph_detail["14"]) / $jumlah_bulan * 12 : $pph_detail["13"] + $pph_detail["14"];
        $pph_detail["16"] = $ptkp_16;
        $pph_detail["17"] = $pph_detail["15"] - $pph_detail["16"] <= 0 ? 0 : floor(($pph_detail["15"] - $pph_detail["16"]) / 1000) * 1000;
        $pph_detail["18"] = $spt_19;
        $pph_detail["19"] = $pph_19;
        ## Covid sudah tidak dipakai
        $pph_detail["20"] = 0;
        $pph_detail["21"] = $pph_pkp;
        $pph_detail["22"] = $pph_dipotong;
        ## Kurang (+) / lebih (-) bayar
        $pph_detail["23"] = $pph_pkp - $pph_dipotong;

        ## sebelum = yang sudah ada di gaji (gaji_final_lalu), sesudah = hasil hitung final ini
        $tunjangan_pph_sebelum = (int) round((float) $gaji_final_lalu->pluck('detail')->flatten()->where('komponen_gaji.type', "Tunjangan PPh-21")->sum('upah'));

        return [
            "penghasilan" => $penghasilan,
            "curr_kpp" => $curr_kpp,
            "curr_ptkp" => $curr_ptkp,
            "gaji_final_lalu" => $gaji_final_lalu,
            "pph_detail" => $pph_detail,
            "angka" => [
                "bruto_sebelum_pembetulan" => (int) round($total_gross + $total_netto + $tunjangan_pph_sebelum),
                "pph_21_sebelum_pembetulan" => (int) round((float) $pph_dipotong),
                "tunjangan_pph_sebelum_pembetulan" => $tunjangan_pph_sebelum,
                "bruto_setelah_pembetulan" => (int) round($total_gross + $total_netto + $tunjangan_pph),
                "pph_21_setelah_pembetulan" => (int) round($pph_pkp),
                "tunjangan_pph_setelah_pembetulan" => (int) round($tunjangan_pph)
            ]
        ];
    }

    ## Karyawan yang dilihat pph_21_final: resign di tahun proses dan belum punya pph final
    ## (bulan ini, atau di mana saja di tahun ini untuk resign yang telat diinput)
    /**
     * @param array<int, string> $nik hanya karyawan ini kalau tidak kosong
     * @return array{biodata: Collection, nik_sudah_final: array<int, string>}
     */
    private function pph_21_final_kandidat(Carbon $date_posting, array $nik): array
    {
        ## Yang sudah punya pph final di bulan ini tidak dihitung ulang
        $nik_sudah_final = TrnPPhMonthlyModel::where('type', 'final')->whereMonth('tanggal_periode', $date_posting->month)
            ->whereYear('tanggal_periode', $date_posting->year)->pluck('nik')->toArray();

        ## Untuk yang telat input resign, cek pph final di tahun berjalan
        $nik_sudah_final_tahun = TrnPPhMonthlyModel::where('type', 'final')->whereYear('tanggal_periode', $date_posting->year)
            ->pluck('nik')->toArray();

        $biodata = BiodataModel::with([
            'trn_gaji_final_pph' => function ($query) use ($date_posting) {
                $query->with('detail.komponen_gaji')->whereMonth('tanggal_periode', '<=', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year);
            },
            'trn_template_pph' => function ($query) use ($date_posting) {
                $query->with([
                    'template_pph.detail' => function ($query) {
                        $query->orderBy('kode_komponen_pph');
                    },
                ])->whereDate('tanggal_efektif', '<=', $date_posting)
                    ->orderBy('tanggal_efektif');
            },
            'trn_template_gaji' => function ($query) use ($date_posting) {
                $query->with([
                    'trn_komponen_gaji' => function ($query) use ($date_posting) {
                        $query->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'));
                    }
                ])->where('tanggal_efektif', '<=', $date_posting->format('Y-m-d'))->orderBy('tanggal_efektif', 'desc');
            },
            'pph_status_last',
            'trn_ptkp',
            'trn_last_spt' => function ($query) use ($date_posting) {
                $query->whereYear('spt_process', $date_posting->year);
            },
            'riwayat_detail_perusahaan_all.detail_perusahaan',
            'trn_kpp_all' => function ($query) {
                $query->orderBy('tanggal_awal', 'desc');
            },
            'trn_terminasi.terminasi',
        ])->whereYear('tanggal_resign', $date_posting->year)
        ->where(function ($query) use ($date_posting, $nik_sudah_final_tahun) {
            $query->whereMonth('tanggal_resign', $date_posting->month)
                ## Telat input resign: resign di bulan sebelumnya (tahun yang sama) tapi belum pernah diproses pph final
                ->orWhere(function ($query) use ($date_posting, $nik_sudah_final_tahun) {
                    $query->whereMonth('tanggal_resign', '<', $date_posting->month)->whereNotIn('nik', $nik_sudah_final_tahun);
                });
        })
        ->whereNotIn('nik', $nik_sudah_final)
        ->when(count($nik) > 0, function ($query) use ($nik) {
            $query->whereIn('nik', $nik);
        })->get();

        return [
            "biodata" => $biodata,
            "nik_sudah_final" => $nik_sudah_final
        ];
    }

    ## Penghasilan satu karyawan untuk pph final: bulan mulai sampai bulan resign, dan total penghasilan dari gaji final yang tersimpan
    ## Dipakai pph_21_final (hitung dan simpan) dan generate_pph21_final (hanya melihat siapa yang akan dihitung), supaya aturannya sama
    /**
     * @return array{tanggal_resign: Carbon, curr_kpp: ?TrnKPPModel, start_month: int, end_month: int, jumlah_bulan: int, gaji_final_lalu: Collection, pph: array<string, array{gross_up_total: float|int, netto_total: float|int}>, total_gross: float|int, total_netto: float|int}
     */
    private function pph_21_final_penghasilan(BiodataModel $biodata, Carbon $date_posting): array
    {
        $tanggal_resign = Carbon::parse($biodata->tanggal_resign);

        ## Join date sama seperti hitung_gaji (tanggal efektif komponen gaji paling awal)
        $join_date = isset($biodata->trn_template_gaji) ? $biodata->trn_template_gaji->trn_komponen_gaji->pluck('tanggal_efektif')
            ->filter()
            ->map(fn($date) => Carbon::parse($date))
            ->min() : null;
        $join_date = $join_date ?? Carbon::parse($biodata->tanggal_bergabung);

        ## KPP yang berlaku di bulan resign (untuk telat input, bulan resign bisa sebelum bulan proses)
        $curr_kpp = $biodata->trn_kpp_all->filter(function ($item) use ($tanggal_resign) {
            $tanggal = Carbon::parse($item->tanggal_awal);

            return $tanggal->year < $tanggal_resign->year
                || (
                    $tanggal->year == $tanggal_resign->year
                    && $tanggal->month <= $tanggal_resign->month
                );
        })->sortByDesc('tanggal_awal')->first();

        ## Start month sama seperti hitung_pajak
        $start_month = 1;
        $start_pph_date = isset($biodata->pph_status_last) ? Carbon::parse($biodata->pph_status_last->tanggal_awal) : $join_date->copy();

        if ($join_date->year == $date_posting->year) {
            $start_month = $start_pph_date->year < $date_posting->year ? 1 : $start_pph_date->month;

            ## Kalau tanggal awal pph setelah cutoff bulan tersebut, dihitung mulai bulan berikutnya
            if ($start_pph_date->year == $date_posting->year) {
                $cutoff_pph = TrnCutoffDateModel::whereMonth('date', $start_pph_date->month)->whereYear('date', $start_pph_date->year)->first();
                if (isset($cutoff_pph) && $start_pph_date->gt(Carbon::parse($cutoff_pph->date))) {
                    $start_month = $start_pph_date->month + 1;
                }
            }
        } else if (isset($curr_kpp) && Carbon::parse($curr_kpp->tanggal_awal)->year == $date_posting->year) {
            ## Kalau perusahaan tidak berganti di bulan KPP berubah, di-skip (mulai bulan 1)
            $start_month = $this->start_month_ganti_perusahaan($biodata, Carbon::parse($curr_kpp->tanggal_awal), $date_posting) ?? 1;
        }

        ## KPP berganti di tahun resign
        if (isset($curr_kpp) && Carbon::parse($curr_kpp->tanggal_awal)->year == $tanggal_resign->year) {
            $curr_kpp_date = Carbon::parse($curr_kpp->tanggal_awal);

            if ($curr_kpp_date->month != $tanggal_resign->month) {
                $start_month = $this->start_month_ganti_perusahaan($biodata, $curr_kpp_date, $date_posting) ?? $start_month;
            }
            else {
                $start_month = $tanggal_resign->month;
            }
        }

        $end_month = $tanggal_resign->month;
        $jumlah_bulan = $end_month - $start_month + 1;

        ## Gaji final bulan start_month sampai bulan resign (termasuk gaji bulan resign)
        $gaji_final_lalu = $biodata->trn_gaji_final_pph->filter(function ($item) use ($start_month, $end_month) {
            $bulan = Carbon::parse($item->tanggal_periode)->month;
            return $bulan >= $start_month && $bulan <= $end_month;
        })->values();

        $pph = [];
        foreach ($gaji_final_lalu as $trn) {
            $tanggal_periode = Carbon::parse($trn->tanggal_periode);

            ## Template pph yang berlaku pada periode gaji tersebut
            $template = $biodata->trn_template_pph->filter(function ($item) use ($tanggal_periode) {
                return Carbon::parse($item->tanggal_efektif)->lte($tanggal_periode->copy()->endOfMonth());
            })->last() ?? $biodata->trn_template_pph->first();

            if (!isset($template)) {
                continue;
            }

            foreach ($template->template_pph->detail as $detail) {
                $trn_gfd = $trn->detail->where('kode_komponen_gaji', $detail->kode_komponen_gaji);

                if (!isset($pph[$detail->kode_komponen_pph])) {
                    $pph[$detail->kode_komponen_pph] = [
                        "gross_up_total" => 0,
                        "netto_total" => 0,
                    ];
                }

                foreach ($trn_gfd as $gfd) {
                    $upah = $gfd->komponen_gaji->iod == "Income" ? $gfd->upah : -$gfd->upah;

                    if ($detail->tipe == "Netto") {
                        $pph[$detail->kode_komponen_pph]["netto_total"] += $upah;
                    } else {
                        $pph[$detail->kode_komponen_pph]["gross_up_total"] += $upah;
                    }
                }
            }
        }

        ksort($pph);

        $total_gross = 0;
        $total_netto = 0;
        foreach ($pph as $key => $p) {
            if ($key > "07") {
                break;
            }
            $total_gross += $p["gross_up_total"];
            $total_netto += $p["netto_total"];
        }

        return [
            "tanggal_resign" => $tanggal_resign,
            "curr_kpp" => $curr_kpp,
            "start_month" => $start_month,
            "end_month" => $end_month,
            "jumlah_bulan" => $jumlah_bulan,
            "gaji_final_lalu" => $gaji_final_lalu,
            "pph" => $pph,
            "total_gross" => $total_gross,
            "total_netto" => $total_netto
        ];
    }

    ## Hasil pph_21_final per karyawan per periode (satu baris, hitung ulang memperbarui baris yang sama)
    ## Identitas (nama, KPP, PTKP, template pph, jabatan, lokasi, perusahaan) disimpan sebagai salinan saat dihitung
    /**
     * @param array<string, int> $angka bruto / pph_21 / tunjangan_pph, sebelum dan sesudah pembetulan
     */
    /**
     * @param array<string, int> $angka bruto / pph_21 / tunjangan_pph, sebelum dan sesudah pembetulan
     * @return array<string, mixed> satu baris trn_pph_21_final (tanpa created_by / updated_by)
     */
    private function pph_21_final_baris(BiodataModel $biodata, Carbon $date_posting, ?TrnKPPModel $curr_kpp, TrnPTKPModel $curr_ptkp, Collection $gaji_final_lalu, array $angka): array
    {
        $template = $biodata->trn_template_pph->last();

        ## Jabatan dan perusahaan / lokasi payroll dari gaji final terakhir yang ikut dihitung
        $gaji_terakhir = $gaji_final_lalu->last();
        $detail_perusahaan = null;
        if (isset($gaji_terakhir)) {
            $gaji_terakhir->loadMissing('detail_perusahaan.perusahaan', 'detail_perusahaan.lokasi');
            $detail_perusahaan = $gaji_terakhir->detail_perusahaan;
        }

        return array_merge([
            "nik" => $biodata->nik,
            "nama" => $biodata->nama,
            "kode_kpp" => $curr_kpp?->kode_kpp,
            "nama_kpp" => $curr_kpp?->kpp?->nama,
            "tanggal_periode" => $date_posting->format('Y-m-d'),
            "kode_tipe_ptkp" => $curr_ptkp->kode_tipe_ptkp,
            "id_template_pph" => $template?->id_template_pph,
            "nama_template_pph" => $template?->template_pph?->nama,
            "kode_tingkat_jabatan" => $gaji_terakhir?->kode_tingkat_jabatan,
            "kode_lokasi_payroll" => $detail_perusahaan?->lokasi?->kode,
            "kode_perusahaan" => $detail_perusahaan?->perusahaan?->kode
        ], $angka);
    }

    ## Simpan satu baris trn_pph_21_final (hitung ulang memperbarui baris yang sama)
    /**
     * @param array<string, int> $angka bruto / pph_21 / tunjangan_pph, sebelum dan sesudah pembetulan
     */
    private function simpan_pph_21_final(BiodataModel $biodata, Carbon $date_posting, ?TrnKPPModel $curr_kpp, TrnPTKPModel $curr_ptkp, Collection $gaji_final_lalu, array $angka, mixed $nik): TrnPPh21FinalModel
    {
        $trn_pph_21_final = TrnPPh21FinalModel::where('nik', $biodata->nik)->whereDate('tanggal_periode', $date_posting->format('Y-m-d'))->first();
        if (!isset($trn_pph_21_final)) {
            $trn_pph_21_final = new TrnPPh21FinalModel();
            $trn_pph_21_final->created_by = $nik;
        }

        $trn_pph_21_final->forceFill(array_merge(
            $this->pph_21_final_baris($biodata, $date_posting, $curr_kpp, $curr_ptkp, $gaji_final_lalu, $angka),
            ["updated_by" => $nik]
        ))->save();

        return $trn_pph_21_final;
    }

    ## Hitung pph_21_final untuk semua karyawan yang bisa dihitung di bulan proses ini. Tidak menyimpan apa pun
    /**
     * @param array<string, mixed> $input date (wajib), nik (boleh kosong: semua yang bisa dihitung)
     * @return array{date_posting: Carbon, hasil: array<int, array{biodata: BiodataModel, hasil: array<string, mixed>}>, failed: array<int, array{nik: string, message: string}>}
     */
    private function pph_21_final_hitung_semua(array $input): array
    {
        $process_month = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();

        if (!isset($cutoff)) {
            $res["message"] = "Cutoff period not found";
            $this->jsonFalse($res);
        }

        $date_posting = Carbon::parse($cutoff->date);

        ## Biaya jabatan, PTKP dan tarif pajak yang berlaku di tanggal posting
        $biaya_jabatan_check = BiayaJabatanModel::where('aktif', 1)->berlaku($date_posting)->orderBy('tanggal_awal', 'desc')->first();

        if (!isset($biaya_jabatan_check)) {
            $res["message"] = "Biaya jabatan not found";
            $this->jsonFalse($res);
        }

        $ptkp = PTKPModel::berlaku($date_posting)->get();
        $pph_pajak_final = PPHPajakModel::berlaku($date_posting)->orderBy('pendapatan_mulai')->get();

        $nik_diminta = is_array($input["nik"] ?? null) ? $input["nik"] : [];
        $kandidat = $this->pph_21_final_kandidat($date_posting, $nik_diminta);

        $hasil = [];
        $failed = [];

        foreach ($kandidat["biodata"] as $biodata) {
            try {
                ## PTKP karyawan dibutuhkan untuk hitungnya
                if ($biodata->trn_ptkp->isEmpty()) {
                    $failed[] = ["nik" => $biodata->nik, "message" => "PTKP karyawan tidak ditemukan"];
                    continue;
                }

                $hitung = $this->pph_21_final_hitung($biodata, $date_posting, $biaya_jabatan_check, $ptkp, $pph_pajak_final);

                if (isset($hitung["failed"])) {
                    $failed[] = ["nik" => $biodata->nik, "message" => $hitung["failed"]];
                    continue;
                }

                $hasil[] = ["biodata" => $biodata, "hasil" => $hitung];
            } catch (Throwable $e) {
                Log::info($biodata->nik);
                Log::info($e->getMessage());
                Log::info($e->getFile());
                Log::info($e->getLine());

                $failed[] = ["nik" => $biodata->nik, "message" => "Terjadi kesalahan ketika menghitung PPh 21 final"];
            }
        }

        ## NIK yang diminta tapi tidak termasuk karyawan yang bisa dihitung (belum resign di tahun ini, atau sudah punya pph final)
        $nik_dilihat = $kandidat["biodata"]->pluck('nik')->all();
        foreach ($nik_diminta as $nik_minta) {
            if (!in_array($nik_minta, $nik_dilihat)) {
                $failed[] = ["nik" => (string) $nik_minta, "message" => "Karyawan tidak termasuk yang bisa dihitung PPh 21 final"];
            }
        }

        return ["date_posting" => $date_posting, "hasil" => $hasil, "failed" => $failed];
    }

    ## Hitung pph_21_final di bulan proses ini dan kembalikan hasilnya. Hanya membaca, tidak menyimpan apa pun (simpan lewat save_pph_21_final)
    public function generate_pph21_final(Request $request): void
    {
        $input = $request->all();

        $this->fieldValidation("PPh 21 final", $input, ["date" => "required|date", "nik" => "nullable|array"]);

        $proses = $this->pph_21_final_hitung_semua($input);

        $data = [];
        foreach ($proses["hasil"] as $item) {
            $biodata = $item["biodata"];
            $hasil = $item["hasil"];
            $penghasilan = $hasil["penghasilan"];

            $data[] = array_merge(
                $this->pph_21_final_baris($biodata, $proses["date_posting"], $hasil["curr_kpp"], $hasil["curr_ptkp"], $hasil["gaji_final_lalu"], $hasil["angka"]),
                [
                    "tanggal_resign" => $penghasilan["tanggal_resign"]->format('Y-m-d'),
                    "bulan_mulai" => $penghasilan["start_month"],
                    "bulan_akhir" => $penghasilan["end_month"]
                ]
            );
        }

        $res["data"] = $data;
        $res["failed"] = $proses["failed"];
        $this->jsonTrue($res);
    }

    ## Simpan hasil pph_21_final ke trn_pph_21_final. Dihitung ulang di server, angka dari client tidak dipakai
    ## Belum menulis trn_pph_monthly, itu dikerjakan saat posting
    public function save_pph_21_final(Request $request): void
    {
        $input = $request->all();
        $nik = $this->getNik($request->bearerToken());

        $this->fieldValidation("PPh 21 final", $input, ["date" => "required|date", "nik" => "required|array|min:1"]);

        $proses = $this->pph_21_final_hitung_semua($input);
        $failed = $proses["failed"];

        $data = [];
        foreach ($proses["hasil"] as $item) {
            $biodata = $item["biodata"];
            $hasil = $item["hasil"];

            try {
                $data[] = $this->simpan_pph_21_final($biodata, $proses["date_posting"], $hasil["curr_kpp"], $hasil["curr_ptkp"], $hasil["gaji_final_lalu"], $hasil["angka"], $nik);
            } catch (Throwable $e) {
                Log::info($biodata->nik);
                Log::info($e->getMessage());

                $failed[] = ["nik" => $biodata->nik, "message" => "Terjadi kesalahan ketika menyimpan PPh 21 final"];
            }
        }

        $res["message"] = count($data) > 0
            ? "Berhasil menyimpan PPh 21 final"
            : "Tidak ada PPh 21 final yang disimpan";
        $res["data"] = $data;
        $res["failed"] = $failed;
        $this->jsonTrue($res);
    }

    ## Hasil pph_21_final yang sudah dihitung (trn_pph_21_final), per periode
    public function get_pph_21_final(Request $request): void
    {
        $input = $request->all();

        $this->fieldValidation("PPh 21 final", $input, ["date" => "nullable|date", "text" => "nullable|string", "limit" => "nullable|integer|min:1"]);

        $data = TrnPPh21FinalModel::when(!empty($input["date"]), function ($query) use ($input) {
            $tanggal = Carbon::parse($input["date"]);
            $query->whereYear('tanggal_periode', $tanggal->year)->whereMonth('tanggal_periode', $tanggal->month);
        })->when(!empty($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nik', 'LIKE', '%' . $input["text"] . '%')->orWhere('nama', 'LIKE', '%' . $input["text"] . '%');
            });
        })->orderBy('tanggal_periode', 'desc')->orderBy('nik')->paginate($input["limit"] ?? 10);

        $res["total_page"] = $data->lastPage();
        $res["current_page"] = $data->currentPage();
        $res["data"] = $data->items();
        $this->jsonTrue($res);
    }

    public function payment_gaji(Request $request)
    {
        $input = $request->all();

        $process_month = Carbon::parse($input["date"]);

        $date_posting = Carbon::parse(TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first()->date);
        $date_posting_last_month = Carbon::parse(TrnCutoffDateModel::whereMonth('date', $process_month->copy()->addMonth(-1)->month)->whereYear('date', $process_month->copy()->addMonth(-1)->year)->first()->date);

        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $trn_gaji_final_detail = TrnGajiFinalDetailModel::with([
            'trn_gaji_final.biodata' => function ($query) {
                $query->with([
                    'riwayat_detail_perusahaan.detail_perusahaan',
                    'riwayat_posisi.trn_posisi',
                    'riwayat_tingkat_jabatan',
                    'riwayat_tipe_karyawan',
                ]);
            },
            'komponen_gaji'
        ])->whereHas('trn_gaji_final', function ($query) use ($process_month, $input) {
            $query->whereMonth('tanggal_periode', $process_month->month)->whereYear('tanggal_periode', $process_month->year)->where(function ($query) use ($input) {
                if (count($input['nik']) > 0 && count($input["kode_perusahaan"]) > 0) {
                    $query->whereIn('nik', $input['nik'])->orWhereHas(
                        'riwayat_detail_perusahaan_one.detail_perusahaan',
                        function ($query) use ($input) {
                            $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                        }
                    );
                } else if (count($input["nik"]) > 0) {
                    $query->whereIn("nik", $input["nik"]);
                } else if (count($input["kode_perusahaan"]) > 0) {
                    $query->whereHas(
                        'riwayat_detail_perusahaan_one.detail_perusahaan',
                        function ($query) use ($input) {
                            $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                        }
                    );
                }
            });
        })->whereHas('komponen_gaji', function ($query) use ($input) {
            $query->where('tipe_pembayaran', $input["payment_type"]);
        })->whereNull('tanggal_bayar')->get();

        if (count($trn_gaji_final_detail) <= 0) {
            $res["message"] = "Payment has been done. Please choose other option";
            $this->jsonFalse($res);
        }

        $trn_gaji_final_detail_rapel = TrnGajiFinalDetailModel::with([
            'trn_gaji_final.biodata' => function ($query) {
                $query->with([
                    'riwayat_detail_perusahaan.detail_perusahaan',
                    'riwayat_posisi.trn_posisi',
                    'riwayat_tingkat_jabatan',
                    'riwayat_tipe_karyawan',
                ]);
            },
            'komponen_gaji'
        ])->whereHas('trn_gaji_final', function ($query) use ($date_posting_last_month, $input) {
            $query->whereMonth('tanggal_periode', $date_posting_last_month->month)->whereYear('tanggal_periode', $date_posting_last_month->year)->where(function ($query) use ($input) {
                if (count($input['nik']) > 0 && count($input["kode_perusahaan"]) > 0) {
                    $query->whereHas('biodata', function ($query) use ($input) {
                        $query->whereIn('nik', $input['nik']);
                    })->orWhereHas(
                        'biodata.riwayat_detail_perusahaan.detail_perusahaan',
                        function ($query) use ($input) {
                            $query->whereIn('kode_perusahaan', $input['kode_perusahaan']);
                        }
                    );
                } else if (count($input["nik"]) > 0) {
                    $query->whereIn("nik", $input["nik"]);
                } else if (count($input["kode_perusahaan"]) > 0) {
                    $query->whereHas(
                        'riwayat_detail_perusahaan.detail_perusahaan',
                        function ($query) use ($input) {
                            $query->whereIn(
                                'kode_perusahaan',
                                $input['kode_perusahaan']
                            );
                        }
                    );
                }
            })->whereHas('biodata', function ($query) use ($date_posting_last_month) {
                $query->where(function ($query) use ($date_posting_last_month) {
                    $query->whereHas('riwayat_detail_perusahaan_first', function ($query) use ($date_posting_last_month) {
                        $query->where(function ($query) use ($date_posting_last_month) {
                            $query->whereMonth('tanggal_awal', "<=", $date_posting_last_month->month)->whereYear('tanggal_awal', $date_posting_last_month->year);
                        })->orWhereYear("tanggal_awal", "<", $date_posting_last_month->year);
                    })->whereHas('riwayat_posisi_first', function ($query) use ($date_posting_last_month) {
                        $query->where(function ($query) use ($date_posting_last_month) {
                            $query->whereMonth('tanggal_awal', "<=", $date_posting_last_month->month)->whereYear('tanggal_awal', $date_posting_last_month->year);
                        })->orWhereYear("tanggal_awal", "<", $date_posting_last_month->year);
                    })->whereHas('riwayat_tingkat_jabatan_first', function ($query) use ($date_posting_last_month) {
                        $query->where(function ($query) use ($date_posting_last_month) {
                            $query->whereMonth('tanggal_awal', "<=", $date_posting_last_month->month)->whereYear('tanggal_awal', $date_posting_last_month->year);
                        })->orWhereYear("tanggal_awal", "<", $date_posting_last_month->year);
                    })->whereHas('riwayat_tipe_karyawan_first', function ($query) use ($date_posting_last_month) {
                        $query->where(function ($query) use ($date_posting_last_month) {
                            $query->whereMonth('tanggal_awal', "<=", $date_posting_last_month->month)->whereYear('tanggal_awal', $date_posting_last_month->year);
                        })->orWhereYear("tanggal_awal", "<", $date_posting_last_month->year);
                    });
                });
            });
        })->whereHas('komponen_gaji', function ($query) use ($input) {
            $query->where('tipe_pembayaran', $input["payment_type"]);
        })->whereNull('tanggal_bayar')->get();

        ## Bank account of each paid employee, the aktif one first, else the latest, since most rows have aktif null
        $paid_detail = $trn_gaji_final_detail->concat($trn_gaji_final_detail_rapel);
        $bank_by_nik = TrnBankKaryawanModel::with('bank_perusahaan')->whereIn('nik', $paid_detail->pluck('trn_gaji_final.nik')->unique()->values())
            ->orderByDesc('aktif')->orderByDesc('id')->get()->unique('nik')->keyBy('nik');

        ## Models are on the default connection with database prefixed tables, so the transaction is opened there to cover every write below
        try {
            DB::beginTransaction();

            $id_trn_detail = $trn_gaji_final_detail->pluck('id');
            TrnGajiFinalDetailModel::whereIn('id', $id_trn_detail)->update([
                "tanggal_bayar" => $input["payment_date"],
                "updated_by" => $nik
            ]);

            $id_trn_detail_rapel = $trn_gaji_final_detail_rapel->pluck('id');
            TrnGajiFinalDetailModel::whereIn('id', $id_trn_detail_rapel)->update([
                "tanggal_bayar" => $input["payment_date"],
                "updated_by" => $nik
            ]);

            ## One trn_payment_final per nik per period, with one detail per komponen gaji summed from this month's and the rapel gaji final details
            ## tanggal_posting follows the gaji final of this month, or of the rapel when the nik only has rapel
            ## tanggal_periode is this month's period, so a rapel only nik is still recorded in the period it is paid
            ## When the payment of the period already exists, e.g. paid again after unposting or paid in another payment_type, only its header is updated
            ## Detail is always added, unposting payment deletes the detail the same way unposting gaji does
            $existing_payment = TrnPaymentFinalModel::whereIn('nik', $paid_detail->pluck('trn_gaji_final.nik')->unique()->values())
                ->whereMonth('tanggal_periode', $process_month->month)->whereYear('tanggal_periode', $process_month->year)->get()->keyBy('nik');

            foreach ($paid_detail->groupBy('trn_gaji_final.nik') as $nik_karyawan => $details) {
                $bank = $bank_by_nik->get($nik_karyawan);

                $payment = $existing_payment->get($nik_karyawan);
                if (!isset($payment)) {
                    $payment = new TrnPaymentFinalModel();
                    $payment->nik = $nik_karyawan;
                    $payment->tanggal_periode = $trn_gaji_final_detail->firstWhere('trn_gaji_final.nik', $nik_karyawan)?->trn_gaji_final->tanggal_periode ?? $process_month->format('Y-m-d');
                    $payment->created_at = Carbon::now()->format('Y-m-d H:i:s');
                    $payment->created_by = $nik;
                }

                $payment->tanggal_posting = $details->first()->trn_gaji_final->tanggal_posting;
                $payment->tanggal_payment = $input["payment_date"];
                $payment->nomor_rekening = $bank?->nomor_akun;
                $payment->nomor_rekening_perusahaan = $bank?->bank_perusahaan?->nomor_akun;
                $payment->updated_at = Carbon::now()->format('Y-m-d H:i:s');
                $payment->updated_by = $nik;
                $payment->save();

                foreach ($details->groupBy('kode_komponen_gaji') as $kode_komponen_gaji => $komponen_details) {
                    $payment_detail = new TrnPaymentFinalDetailModel();
                    $payment_detail->id_trn_payment_final = $payment->id;
                    $payment_detail->kode_komponen_gaji = $kode_komponen_gaji;
                    $payment_detail->upah = $komponen_details->sum('upah');
                    $payment_detail->created_at = Carbon::now()->format('Y-m-d H:i:s');
                    $payment_detail->updated_at = Carbon::now()->format('Y-m-d H:i:s');
                    $payment_detail->created_by = $nik;
                    $payment_detail->updated_by = $nik;
                    $payment_detail->save();
                }
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::info($e);
            $res["message"] = "There is an error processing salary payment";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully update payment";
        $this->jsonTrue($res);
    }

    ## Cancel one payment run, identified by the period (date) and the tanggal_payment (payment_date) of trn_payment_final
    ## Only the payment_type's komponen are unposted, since each payment_type is paid in its own run
    ## The header is kept, its detail of the payment_type is deleted, and the paid trn_gaji_final_detail of this month and the rapel get tanggal_bayar null again
    ## The header's tanggal_payment only holds its latest run, so an older run whose date was overwritten by another payment_type is not found
    public function unposting_payment_gaji(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (!isset($input["date"]) || !isset($input["payment_date"]) || !isset($input["payment_type"])) {
            $res["message"] = "Date, payment date, and payment type are required!";
            $this->jsonFalse($res);
        }

        $process_month = Carbon::parse($input["date"]);
        $last_month = $process_month->copy()->startOfMonth()->subMonth();
        $payment_date = Carbon::parse($input["payment_date"])->format('Y-m-d');
        $niks = $input["nik"] ?? [];
        $kode_perusahaan = $input["kode_perusahaan"] ?? [];

        $trn_payment_final = TrnPaymentFinalModel::with([
            'detail.komponen_gaji'
        ])->whereMonth('tanggal_periode', $process_month->month)->whereYear('tanggal_periode', $process_month->year)
            ->where('tanggal_payment', $payment_date)->where(function ($query) use ($niks, $kode_perusahaan) {
                if (count($niks) > 0) {
                    $query->orWhereIn('nik', $niks);
                }

                if (count($kode_perusahaan) > 0) {
                    $query->orWhereHas('biodata.riwayat_detail_perusahaan.detail_perusahaan', function ($query) use ($kode_perusahaan) {
                        $query->whereIn('kode_perusahaan', $kode_perusahaan);
                    });
                }
            })->get();

        ## Detail of the payment_type in the found headers
        $id_payment_detail = $trn_payment_final->flatMap(function ($payment) use ($input) {
            return $payment->detail->filter(function ($detail) use ($input) {
                return $detail->komponen_gaji?->tipe_pembayaran === $input["payment_type"];
            })->pluck('id');
        });

        if ($id_payment_detail->isEmpty()) {
            $res["message"] = "Payment not found. Please choose other option";
            $this->jsonFalse($res);
        }

        $payment_niks = $trn_payment_final->pluck('nik')->unique()->values();

        ## Gaji final detail paid in this run, this month's and the rapel of last month, same as what payment_gaji set
        $id_gaji_detail = TrnGajiFinalDetailModel::whereHas('trn_gaji_final', function ($query) use ($payment_niks, $process_month, $last_month) {
            $query->whereIn('nik', $payment_niks)->where(function ($query) use ($process_month, $last_month) {
                $query->where(function ($query) use ($process_month) {
                    $query->whereMonth('tanggal_periode', $process_month->month)->whereYear('tanggal_periode', $process_month->year);
                })->orWhere(function ($query) use ($last_month) {
                    $query->whereMonth('tanggal_periode', $last_month->month)->whereYear('tanggal_periode', $last_month->year);
                });
            });
        })->whereHas('komponen_gaji', function ($query) use ($input) {
            $query->where('tipe_pembayaran', $input["payment_type"]);
        })->where('tanggal_bayar', $payment_date)->pluck('id');

        try {
            DB::beginTransaction();

            collect($id_payment_detail)->chunk(1000)->each(function ($chunk) {
                TrnPaymentFinalDetailModel::whereIn('id', $chunk->values()->all())->delete();
            });

            collect($id_gaji_detail)->chunk(1000)->each(function ($chunk) use ($nik) {
                TrnGajiFinalDetailModel::whereIn('id', $chunk->values()->all())->update([
                    "tanggal_bayar" => null,
                    "updated_by" => $nik
                ]);
            });

            ## tanggal_payment of the header goes back to the latest payment still paid in this period, or null when nothing is left
            $latest_bayar = TrnGajiFinalDetailModel::join((new TrnGajiFinalModel())->getTable() . ' as gaji_final', 'gaji_final.id', '=', 'id_trn_gaji')
                ->whereIn('gaji_final.nik', $payment_niks)->whereMonth('gaji_final.tanggal_periode', $process_month->month)->whereYear('gaji_final.tanggal_periode', $process_month->year)
                ->whereNotNull('tanggal_bayar')->groupBy('gaji_final.nik')->selectRaw('gaji_final.nik, MAX(tanggal_bayar) as tanggal_bayar')->pluck('tanggal_bayar', 'nik');

            foreach ($trn_payment_final as $payment) {
                $has_detail = TrnPaymentFinalDetailModel::where('id_trn_payment_final', $payment->id)->exists();

                $payment->tanggal_payment = $has_detail ? ($latest_bayar[$payment->nik] ?? null) : null;
                $payment->updated_at = Carbon::now()->format('Y-m-d H:i:s');
                $payment->updated_by = $nik;
                $payment->save();
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            Log::info($e);
            $res["message"] = "There is an error unposting salary payment";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully unposting payment";
        $this->jsonTrue($res);
    }

    public function perusahaan_posting_gaji_final(Request $request)
    {
        $input = $request->all();

        $curr_date = Carbon::parse($input["date"]);

        $trn_gaji_final = TrnGajiFinalModel::with([
            'biodata' => function ($query) {
                $query->with([
                    'riwayat_detail_perusahaan.detail_perusahaan'
                ]);
            }
        ])->whereNotNull('tanggal_posting')->whereMonth('tanggal_periode', $curr_date->month)->whereYear('tanggal_periode', $curr_date->year)->get();

        $perusahaan = $trn_gaji_final->pluck('biodata.riwayat_detail_perusahaan.detail_perusahaan.kode_perusahaan')->toArray();

        $perusahaan_gaji_final = PerusahaanModel::whereIn('kode', $perusahaan)->get();

        $res["data"] = $perusahaan_gaji_final;
        $this->jsonTrue($res);
    }

    public function cutoff_check(Request $request)
    {
        $input = $request->all();

        if (!isset($input["date"])) {
            $res["message"] = "No date is inputted";
            $this->jsonFalse($res);
        }

        $curr_date = Carbon::parse($input["date"]);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $curr_date->month)->whereYear('date', $curr_date->year)->first();

        $res["data"] = [
            "cutoff_date" => isset($cutoff) ? $cutoff->date : null,
            "default_cutoff" => Carbon::parse($curr_date->year . "-" . $curr_date->month . "-" . resolve("cutoff"))->format('Y-m-d')
        ];
        $this->jsonTrue($res);
    }

    public function save_cutoff(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (!isset($input["date"])) {
            $res["message"] = "No date is inputted";
            $this->jsonFalse($res);
        }

        $cutoff = new TrnCutoffDateModel();
        $cutoff->date = $input["date"];
        $cutoff->created_by = $nik;
        $cutoff->updated_by = $nik;
        $cutoff->save();

        $res["message"] = "Successfully save cutoff date";
        $this->jsonTrue($res);
    }

    ## Upah komponen PPh income non staff bisa angka (netto) atau ["netto" => x, "gross_up" => y], sama seperti tipe di template pph detail
    private function pisah_upah_pph_income($upah)
    {
        if (is_array($upah)) {
            return [(int) ($upah["netto"] ?? 0), (int) ($upah["gross_up"] ?? 0)];
        }

        return [(int) $upah, 0];
    }

    ## Hitung PPh 21 per bulan untuk input PPh income non staff
    ## KPP bulan ini sama dengan bulan berikutnya -> TER, kalau beda KPP / desember / bulan resign -> final
    ## Gross up per komponen: komponen 02 (tunjangan PPh) dihitung ulang sampai stabil, sama seperti hitung_pajak
    private function hitung_pph_income_non_staff($row, $biodata, $months, $year, $biaya_jabatan_check, $ptkp, $pph_pajak_final)
    {
        $month_input = collect(array_diff(array_keys($row), ["nik"]))->sortBy(fn($month) => $months[$month])->values();
        $tanggal_resign = isset($biodata->tanggal_resign) && $biodata->tanggal_resign != "0000-00-00" ? Carbon::parse($biodata->tanggal_resign) : null;
        $meninggal = isset($biodata->trn_terminasi) && $biodata->trn_terminasi->terminasi->alasan_terminasi_pph == "Meninggal Dunia";
        $spt_14 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt13 : 0;
        $pph_19 = isset($biodata->trn_last_spt) ? $biodata->trn_last_spt->spt18 : 0;

        $kode_bruto = ["01", "02", "03", "04", "05", "06", "07"];

        ## PPh setahun dari bulan awal segment KPP sampai bulan terakhir segment, sama seperti pph_21_final
        ## Hasil komponen 01 - 21 (21 = PPh terutang), 22 & 23 dihitung di luar
        $hitung_final = function ($segment, $trn_ptkp) use ($kode_bruto, $meninggal, $spt_14, $pph_19, $biaya_jabatan_check, $ptkp, $pph_pajak_final) {
            $jumlah_bulan = end($segment)["month"] - $segment[0]["month"] + 1;

            $final_detail = [];
            foreach ($kode_bruto as $kode) {
                $final_detail[$kode] = array_sum(array_map(fn($s) => ($s["netto"][$kode] ?? 0) + ($s["gross_up"][$kode] ?? 0), $segment));
            }
            $total_setahun = array_sum($final_detail);
            $iuran_pensiun_10 = array_sum(array_column($segment, "iuran_pensiun"));

            $biaya_jabatan_09 = round($total_setahun * $biaya_jabatan_check->persentase / 100 > $jumlah_bulan * $biaya_jabatan_check->maximum_biaya ? $jumlah_bulan * $biaya_jabatan_check->maximum_biaya : $total_setahun * $biaya_jabatan_check->persentase / 100, 0);

            $perhitungan_pph_tahunan_15 = $total_setahun - $biaya_jabatan_09 - $iuran_pensiun_10 + $spt_14;

            if ($meninggal) {
                $perhitungan_pph_tahunan_15 = ($perhitungan_pph_tahunan_15 / $jumlah_bulan) * 12;
            }

            $ptkp_check = explode('/', $trn_ptkp->kode_tipe_ptkp);
            $ptkp_16 = $ptkp->where('jenis_ptkp', "Wajib Pajak Sendiri")->first()->ptkp + ($ptkp_check[0] == "K" ? $ptkp->where('jenis_ptkp', "Wajib Pajak Menikah")->first()->ptkp : 0) + (int) $ptkp_check[1] * $ptkp->where('jenis_ptkp', "Jumlah Pajak per Tanggungan")->first()->ptkp;

            $pendapatan_17 = floor(($perhitungan_pph_tahunan_15 - $ptkp_16) / 1000) * 1000;

            $pph_setahun = 0;
            $spt_19 = 0;
            if ($pendapatan_17 > 0) {
                $pendapatan_sudah_kena_pajak = 0;

                foreach ($pph_pajak_final as $pph_pajak) {
                    $pendapatan_sisa = $pendapatan_17 - $pendapatan_sudah_kena_pajak;

                    if ($pendapatan_sisa <= 0) {
                        break;
                    }

                    $lapisan = min(
                        $pendapatan_sisa,
                        $pph_pajak->pendapatan_akhir - $pph_pajak->pendapatan_mulai + ($pph_pajak->pendapatan_mulai == 0 ? 0 : 1)
                    );

                    $spt_19 += $lapisan * $pph_pajak->persentase / 100;
                    $pendapatan_sudah_kena_pajak += $lapisan;
                }

                $pph_setahun = $meninggal ? ($spt_19 / 12 * $jumlah_bulan) - $pph_19 : $spt_19 - $pph_19;
            }

            $final_detail["08"] = $total_setahun;
            $final_detail["09"] = abs($biaya_jabatan_09);
            $final_detail["10"] = $iuran_pensiun_10;
            ## Zakat 0
            $final_detail["11"] = 0;
            $final_detail["12"] = $final_detail["09"] + $final_detail["10"] + $final_detail["11"];
            $final_detail["13"] = abs($final_detail["08"] - $final_detail["12"]);
            $final_detail["14"] = $spt_14;
            $final_detail["15"] = $meninggal ? ($final_detail["13"] + $final_detail["14"]) / $jumlah_bulan * 12 : $final_detail["13"] + $final_detail["14"];
            $final_detail["16"] = $ptkp_16;
            $final_detail["17"] = $final_detail["15"] - $final_detail["16"] <= 0 ? 0 : floor(($final_detail["15"] - $final_detail["16"]) / 1000) * 1000;
            $final_detail["18"] = $spt_19;
            $final_detail["19"] = $pph_19;
            ## Covid sudah tidak dipakai
            $final_detail["20"] = 0;
            $final_detail["21"] = round($pph_setahun);

            return $final_detail;
        };

        $result = [];
        ## Bulan-bulan dengan KPP yang sama sejak perhitungan final terakhir
        $segment = [];

        foreach ($month_input as $index => $month) {
            $detail = $row[$month];
            $month_number = $months[$month];
            $periode_end = Carbon::create($year, $month_number, 1)->endOfMonth();
            $next_month = $month_input->get($index + 1);

            ## Penghasilan bruto komponen 01 - 07, dipisah netto dan gross up
            $netto = [];
            $gross_up = [];
            foreach ($detail as $kode => $upah) {
                if (in_array((string) $kode, $kode_bruto, true)) {
                    [$netto[(string) $kode], $gross_up[(string) $kode]] = $this->pisah_upah_pph_income($upah);
                }
            }

            ## Ada gross up -> komponen 02 adalah tunjangan PPh hasil hitung, input 02 diabaikan
            $is_gross_up = array_sum($gross_up) != 0;
            if ($is_gross_up) {
                $netto["02"] = 0;
                $gross_up["02"] = 0;
            }

            $segment[] = [
                "month" => $month_number,
                "netto" => $netto,
                "gross_up" => $gross_up,
                "iuran_pensiun" => abs(array_sum($this->pisah_upah_pph_income($detail["10"] ?? 0))),
                "pph_21" => 0
            ];
            $last = count($segment) - 1;
            $final_detail = null;
            $tunjangan_pph = 0;

            $is_final = $month_number == 12
                || (isset($tanggal_resign) && $tanggal_resign->year == $year && $tanggal_resign->month == $month_number)
                || (isset($next_month) && (string) $row[$next_month]["kpp"] !== (string) $detail["kpp"]);

            $trn_ptkp = $biodata->trn_ptkp->filter(function ($item) use ($periode_end) {
                return Carbon::parse($item->tanggal_awal)->lte($periode_end);
            })->sortBy('tanggal_awal')->last();

            if (!isset($trn_ptkp)) {
                $res["message"] = "PTKP is not found in " . $month . " for NIK " . $biodata->nik;
                $this->jsonFalse($res);
            }

            if (!$is_final) {
                ## TER sama seperti hitung_pajak (bulan biasa)
                $total_netto = array_sum($netto);
                $total_gross = array_sum($gross_up);
                $pph_ter_berlaku = $trn_ptkp->ptkp_ter->pph_ter->filter(function ($item) use ($periode_end) {
                    return $item->isBerlaku($periode_end);
                });

                $pph_last = null;
                ## Batas iterasi supaya tidak infinite loop kalau pembulatan bolak-balik
                for ($i = 0; $i < 100; $i++) {
                    $bruto = $total_netto + $total_gross + $tunjangan_pph;
                    $pph_ter = $pph_ter_berlaku->where('pendapatan_mulai', '<=', $bruto)->where('pendapatan_akhir', '>=', $bruto)->first();
                    $persentase = isset($pph_ter) ? $pph_ter->persentase : 0;

                    $pph_netto = round($total_netto * $persentase / 100);
                    $pph_gross = round(($total_gross + $tunjangan_pph) * $persentase / 100);
                    $pph_21 = $pph_netto + $pph_gross;

                    if (!$is_gross_up || $pph_last === $pph_21) {
                        break;
                    }

                    $tunjangan_pph = $pph_gross;
                    $pph_last = $pph_21;
                }
            }
            else {
                $pph_dipotong = array_sum(array_column($segment, "pph_21"));

                ## Gross up: tunjangan PPh bulan final = kurang bayar (23), dihitung ulang sampai stabil
                for ($i = 0; $i < 100; $i++) {
                    $segment[$last]["gross_up"]["02"] = $tunjangan_pph;
                    $final_detail = $hitung_final($segment, $trn_ptkp);
                    $kurang_bayar = $final_detail["21"] - $pph_dipotong;

                    if (!$is_gross_up || max($kurang_bayar, 0) == $tunjangan_pph) {
                        break;
                    }

                    $tunjangan_pph = max($kurang_bayar, 0);
                }

                $final_detail["22"] = $pph_dipotong;
                ## Kurang (+) / lebih (-) bayar
                $final_detail["23"] = $final_detail["21"] - $pph_dipotong;

                ## PPh 21 bulan final = PPh setahun dikurangi PPh yang sudah dipotong di bulan sebelumnya
                $pph_21 = $final_detail["23"];
            }

            if ($is_gross_up) {
                $segment[$last]["gross_up"]["02"] = $tunjangan_pph;
            }
            $segment[$last]["pph_21"] = $pph_21;

            ## Komponen monthly 01 - 07 & 10 (netto + gross up), 02 sudah termasuk tunjangan PPh hasil hitung
            $monthly_detail = [];
            foreach ($kode_bruto as $kode) {
                if (isset($segment[$last]["netto"][$kode]) || isset($segment[$last]["gross_up"][$kode])) {
                    $monthly_detail[$kode] = ($segment[$last]["netto"][$kode] ?? 0) + ($segment[$last]["gross_up"][$kode] ?? 0);
                }
            }
            if (isset($detail["10"])) {
                $monthly_detail["10"] = $segment[$last]["iuran_pensiun"];
            }

            $result[$month] = [
                "kpp" => $detail["kpp"],
                ## Sesuai enum type di trn_pph_income_non_staff_detail (monthly = TER)
                "type" => $is_final ? "final" : "monthly",
                "input" => (int) ($detail["21"] ?? 0),
                "calculated" => (int) $pph_21,
                ## Hanya kalau ada komponen gross up, tunjangan PPh (komponen 02) hasil hitung
                "tunjangan_pph" => $is_gross_up ? (int) $tunjangan_pph : null,
                "monthly_detail" => $monthly_detail,
                ## Hanya untuk bulan final, komponen 01 - 23 hasil hitung
                "final_detail" => $final_detail
            ];

            if ($is_final) {
                $segment = [];
            }
        }

        return $result;
    }

    private function pph_income_months()
    {
        return [
            "january" => 1,
            "february" => 2,
            "march" => 3,
            "april" => 4,
            "may" => 5,
            "june" => 6,
            "july" => 7,
            "august" => 8,
            "september" => 9,
            "october" => 10,
            "november" => 11,
            "december" => 12,
        ];
    }

    ## Metode per baris (NIK + bulan) dari template: "metode" = Netto / Gross Up, kosong = Netto.
    ## Gross Up -> komponen 01 - 07 yang berupa angka dijadikan {"gross_up": angka}, jadi tunjangan PPh (02) dihitung oleh hitung_pph_income_non_staff.
    ## Komponen yang sudah berupa {"netto", "gross_up"} tidak diubah. 10 dan 21 tetap angka. Key metode dibuang supaya validasi dan hitung tidak berubah
    private function terapkan_metode_pph_income(mixed $data): mixed
    {
        if (!is_array($data)) {
            return $data;
        }

        $kode_bruto = ["01", "02", "03", "04", "05", "06", "07"];

        foreach ($data as $index => $row) {
            if (!is_array($row)) {
                continue;
            }

            foreach ($row as $month => $detail) {
                if ($month === "nik" || !is_array($detail) || !array_key_exists("metode", $detail)) {
                    continue;
                }

                $metode = is_scalar($detail["metode"]) ? strtolower(str_replace(" ", "_", trim((string) $detail["metode"]))) : null;
                if ($metode === "") {
                    $metode = "netto";
                }
                if (!in_array($metode, ["netto", "gross_up"], true)) {
                    $res["message"] = "Metode must be Netto or Gross Up in " . $month . " for NIK " . ($row["nik"] ?? "");
                    $this->jsonFalse($res);
                }

                unset($detail["metode"]);
                if ($metode === "gross_up") {
                    foreach ($kode_bruto as $kode) {
                        if (isset($detail[$kode]) && !is_array($detail[$kode])) {
                            $detail[$kode] = ["gross_up" => $detail[$kode]];
                        }
                    }
                }

                $data[$index][$month] = $detail;
            }
        }

        return $data;
    }

    ## Tahun PPh income dari input, wajib 4 digit
    private function pph_income_tahun($input)
    {
        if (!isset($input["tahun"]) || filter_var($input["tahun"], FILTER_VALIDATE_INT) === false || strlen((string) $input["tahun"]) != 4) {
            $res["message"] = "Tahun must be inputted with format YYYY";
            $this->jsonFalse($res);
        }

        return (int) $input["tahun"];
    }

    ## Validasi input PPh income non staff, dipakai saat return (preview) dan save
    private function validasi_pph_income_non_staff($input, $months, $year)
    {
        if (!isset($input["data"]) || !is_array($input["data"]) || count($input["data"]) <= 0) {
            $res["message"] = "Data must be inputted";
            $this->jsonFalse($res);
        }

        $kode_kpp = KPPModel::pluck('kode')->toArray();
        ## Hanya komponen 01 - 07, 10 dan 21 yang diinput, sisanya dihitung
        $kode_komponen_pph = ["01", "02", "03", "04", "05", "06", "07", "10", "21"];

        $nik_input = [];
        foreach ($input["data"] as $index => $row) {
            $row_number = $index + 1;

            if (!is_array($row) || !isset($row["nik"]) || trim($row["nik"]) == "") {
                $res["message"] = "NIK must be inputted in data " . $row_number;
                $this->jsonFalse($res);
            }

            if (in_array($row["nik"], $nik_input)) {
                $res["message"] = "NIK " . $row["nik"] . " is duplicated";
                $this->jsonFalse($res);
            }
            $nik_input[] = $row["nik"];

            $month_input = array_diff(array_keys($row), ["nik"]);

            if (count($month_input) <= 0) {
                $res["message"] = "Month must be inputted for NIK " . $row["nik"];
                $this->jsonFalse($res);
            }

            foreach ($month_input as $month) {
                if (!isset($months[$month])) {
                    $res["message"] = "Month " . $month . " is not valid for NIK " . $row["nik"];
                    $this->jsonFalse($res);
                }

                $detail = $row[$month];

                if (!is_array($detail)) {
                    $res["message"] = "Data in " . $month . " is not valid for NIK " . $row["nik"];
                    $this->jsonFalse($res);
                }

                if (!isset($detail["kpp"]) || !in_array((string) $detail["kpp"], $kode_kpp, true)) {
                    $res["message"] = "KPP is not valid in " . $month . " for NIK " . $row["nik"];
                    $this->jsonFalse($res);
                }

                $komponen = array_diff_key($detail, ["kpp" => null]);

                if (count($komponen) <= 0) {
                    $res["message"] = "Komponen PPh must be inputted in " . $month . " for NIK " . $row["nik"];
                    $this->jsonFalse($res);
                }

                foreach ($komponen as $kode => $upah) {
                    ## Key "21" dari json jadi integer, jadi di-cast ke string
                    if (!in_array((string) $kode, $kode_komponen_pph, true)) {
                        $res["message"] = "Komponen PPh " . $kode . " is not valid in " . $month . " for NIK " . $row["nik"] . ", only komponen " . implode(", ", $kode_komponen_pph) . " can be inputted";
                        $this->jsonFalse($res);
                    }

                    ## Komponen 01 - 07 & 10 boleh dipisah {"netto": x, "gross_up": y}, 21 selalu angka
                    if (is_array($upah)) {
                        $metode_invalid = array_diff(array_map('strval', array_keys($upah)), ["netto", "gross_up"]);
                        $upah_invalid = array_filter($upah, fn($value) => isset($value) && filter_var($value, FILTER_VALIDATE_INT) === false);

                        if ((string) $kode == "21" || count($upah) <= 0 || count($metode_invalid) > 0 || count($upah_invalid) > 0) {
                            $res["message"] = "Value of komponen PPh " . $kode . " must be a number or {\"netto\": number, \"gross_up\": number} in " . $month . " for NIK " . $row["nik"];
                            $this->jsonFalse($res);
                        }
                    } else if (isset($upah) && filter_var($upah, FILTER_VALIDATE_INT) === false) {
                        $res["message"] = "Value of komponen PPh " . $kode . " must be a number in " . $month . " for NIK " . $row["nik"];
                        $this->jsonFalse($res);
                    }
                }
            }
        }

        $nik_not_found = array_values(array_diff($nik_input, BiodataModel::whereIn('nik', $nik_input)->pluck('nik')->toArray()));

        if (count($nik_not_found) > 0) {
            $res["message"] = "Biodata is not valid for NIK " . implode(", ", $nik_not_found);
            $this->jsonFalse($res);
        }

        ## Satu NIK hanya boleh punya satu data aktif (belum dibatalkan) di tahun berjalan
        $nik_exists = TrnPPhIncomeNonStaffModel::whereIn('nik', $nik_input)->whereNull('canceled_at')->whereHas('detail', function ($query) use ($year) {
            $query->whereYear('tanggal_periode', $year);
        })->pluck('nik')->unique()->values()->toArray();

        if (count($nik_exists) > 0) {
            $res["message"] = "PPh income " . $year . " already exists for NIK " . implode(", ", $nik_exists);
            $this->jsonFalse($res);
        }

        return $nik_input;
    }

    ## Hitung PPh 21 (monthly / final) per bulan untuk semua NIK, hasil di-key per NIK
    private function hitung_pph_income_non_staff_all($rows, $nik_input, $months, $year)
    {
        $awal_tahun = Carbon::create($year, 1, 1);
        $akhir_tahun = Carbon::create($year, 12, 31);

        ## TER per bulan, difilter lagi per bulan di hitung_pph_income_non_staff
        $biodata_input = BiodataModel::with([
            'trn_ptkp.ptkp_ter.pph_ter' => function ($query) use ($awal_tahun, $akhir_tahun) {
                $query->berlakuAntara($awal_tahun, $akhir_tahun);
            },
            'trn_last_spt' => function ($query) use ($year) {
                $query->whereYear('spt_process', $year);
            },
            'trn_terminasi.terminasi',
        ])->whereIn('nik', $nik_input)->get()->keyBy('nik');

        ## Biaya jabatan, PTKP dan tarif PPh tahunan yang berlaku di akhir tahun
        $biaya_jabatan_check = BiayaJabatanModel::where('aktif', 1)->berlaku($akhir_tahun)->orderBy('tanggal_awal', 'desc')->first();
        $ptkp = PTKPModel::berlaku($akhir_tahun)->get();
        $pph_pajak_final = PPHPajakModel::berlaku($akhir_tahun)->orderBy('pendapatan_mulai')->get();

        $result = [];
        foreach ($rows as $row) {
            $result[$row["nik"]] = $this->hitung_pph_income_non_staff($row, $biodata_input[$row["nik"]], $months, $year, $biaya_jabatan_check, $ptkp, $pph_pajak_final);
        }

        return $result;
    }

    ## Preview sebelum save: validasi input lalu kembalikan input dengan komponen 21 hasil hitung (monthly / final)
    public function pph_income_master_non_staff_return(Request $request)
    {
        $input = $request->all();

        $months = $this->pph_income_months();
        $year = $this->pph_income_tahun($input);

        $input["data"] = $this->terapkan_metode_pph_income($input["data"] ?? null);
        $nik_input = $this->validasi_pph_income_non_staff($input, $months, $year);
        $pph_21_all = $this->hitung_pph_income_non_staff_all($input["data"], $nik_input, $months, $year);

        $data = [];
        $pph_not_match = [];
        $final = [];
        foreach ($input["data"] as $row) {
            foreach ($pph_21_all[$row["nik"]] as $month => $pph) {
                if ($pph["input"] != $pph["calculated"]) {
                    $pph_not_match[] = [
                        "nik" => $row["nik"],
                        "month" => $month,
                        "kpp" => $pph["kpp"],
                        "type" => $pph["type"],
                        "komponen" => "21",
                        "input" => $pph["input"],
                        "calculated" => $pph["calculated"]
                    ];
                }

                ## Gross Up: tunjangan PPh (komponen 02) dari sistem lama dibandingkan dengan hasil hitung
                if (isset($pph["tunjangan_pph"])) {
                    $input_02 = $row[$month]["02"] ?? 0;
                    $input_02 = is_array($input_02) ? (int) array_sum(array_filter($input_02, 'is_numeric')) : (int) $input_02;

                    if ($input_02 != $pph["tunjangan_pph"]) {
                        $pph_not_match[] = [
                            "nik" => $row["nik"],
                            "month" => $month,
                            "kpp" => $pph["kpp"],
                            "type" => $pph["type"],
                            "komponen" => "02",
                            "input" => $input_02,
                            "calculated" => $pph["tunjangan_pph"]
                        ];
                    }
                }

                ## Komponen 21 diganti dengan hasil hitung
                $row[$month]["21"] = $pph["calculated"];

                ## Ada gross up -> komponen 02 diganti tunjangan PPh hasil hitung
                if (isset($pph["tunjangan_pph"])) {
                    $row[$month]["02"] = ["gross_up" => $pph["tunjangan_pph"]];
                }

                ## Komponen pph final 01 - 23 hasil hitung, dipisah supaya data tetap bisa dikirim ulang untuk save
                if (isset($pph["final_detail"])) {
                    $final[$row["nik"]][$month] = $pph["final_detail"];
                }
            }

            $data[] = $row;
        }

        $res["message"] = count($pph_not_match) > 0 ? "Komponen PPh 02 / 21 is adjusted to the calculated value" : "Data is valid";
        $res["tahun"] = $year;
        $res["data"] = $data;
        $res["difference"] = $pph_not_match;
        $res["final"] = $final;
        $this->jsonTrue($res);
    }

    public function pph_income_master_non_staff(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        $months = $this->pph_income_months();
        $year = $this->pph_income_tahun($input);

        $input["data"] = $this->terapkan_metode_pph_income($input["data"] ?? null);
        $nik_input = $this->validasi_pph_income_non_staff($input, $months, $year);
        $pph_21_all = $this->hitung_pph_income_non_staff_all($input["data"], $nik_input, $months, $year);

        try {
            DB::connection('payroll_2026')->beginTransaction();

            foreach ($input["data"] as $row) {
                $header = new TrnPPhIncomeNonStaffModel();
                $header->nik = $row["nik"];
                $header->created_by = $nik;
                $header->updated_by = $nik;
                $header->save();

                foreach (array_diff(array_keys($row), ["nik"]) as $month) {
                    ## Tahun dari input, bulan dari input, tanggal 01
                    $tanggal_periode = Carbon::create($year, $months[$month], 1)->format('Y-m-d');
                    $pph = $pph_21_all[$row["nik"]][$month];

                    ## Komponen 21 yang disimpan selalu hasil hitung, sama seperti preview
                    $row[$month]["21"] = $pph["calculated"];

                    ## Ada gross up -> komponen 02 disimpan tunjangan PPh hasil hitung
                    if (isset($pph["tunjangan_pph"])) {
                        $row[$month]["02"] = ["gross_up" => $pph["tunjangan_pph"]];
                    }

                    foreach (array_diff_key($row[$month], ["kpp" => null]) as $kode => $upah) {
                        ## Angka biasa disimpan sebagai netto, {"netto", "gross_up"} disimpan satu baris per metode
                        $upah_per_metode = is_array($upah) ? $upah : ["netto" => $upah];

                        foreach ($upah_per_metode as $metode => $upah_metode) {
                            if (!isset($upah_metode)) {
                                continue;
                            }

                            $detail = new TrnPPhIncomeNonStaffDetailModel();
                            $detail->id_trn_pph_income_non_staff = $header->id;
                            $detail->tanggal_periode = $tanggal_periode;
                            $detail->kode_kpp = $row[$month]["kpp"];
                            $detail->kode_komponen_pph = (string) $kode;
                            ## Enum metode sama seperti tipe template pph detail
                            $detail->metode = $metode == "gross_up" ? "Gross Up" : "Netto";
                            $detail->upah = (int) $upah_metode;
                            $detail->type = $pph["type"];
                            $detail->created_by = $nik;
                            $detail->updated_by = $nik;
                            $detail->save();
                        }
                    }
                }
            }

            DB::connection('payroll_2026')->commit();
        } catch (Throwable $e) {
            DB::connection('payroll_2026')->rollBack();
            Log::info($e);
            $res["message"] = "There is an error saving PPh income";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully save PPh income";
        $this->jsonTrue($res);
    }

    ## Approve PPh income non staff, lalu dipindah ke trn_pph_monthly per bulan sesuai type (monthly / final)
    public function approved_pph_income_master_non_staff(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (!isset($input["id"]) || !is_array($input["id"]) || count($input["id"]) <= 0) {
            $res["message"] = "ID must be inputted";
            $this->jsonFalse($res);
        }

        $id_input = array_values(array_unique($input["id"]));
        $pph_income_all = TrnPPhIncomeNonStaffModel::with('detail')->whereIn('id', $id_input)->get();

        $id_not_found = array_values(array_diff($id_input, $pph_income_all->pluck('id')->toArray()));
        if (count($id_not_found) > 0) {
            $res["message"] = "PPh income not found for ID " . implode(", ", $id_not_found);
            $this->jsonFalse($res);
        }

        $months = $this->pph_income_months();
        $month_names = array_flip($months);

        ## Validasi semua dulu, kalau ada satu yang gagal tidak ada yang di-approve
        $pph_21_income = [];
        foreach ($pph_income_all as $pph_income) {
            if (isset($pph_income->canceled_at)) {
                $res["message"] = "PPh income for NIK " . $pph_income->nik . " has been canceled";
                $this->jsonFalse($res);
            }

            if (isset($pph_income->approved_at)) {
                $res["message"] = "PPh income for NIK " . $pph_income->nik . " has been approved";
                $this->jsonFalse($res);
            }

            ## Hitung ulang dari input yang disimpan (bentuk sama seperti input), supaya komponen final 01 - 23 ikut dihitung
            $year = Carbon::parse($pph_income->detail->first()->tanggal_periode)->year;
            $row = ["nik" => $pph_income->nik];
            foreach ($pph_income->detail->groupBy('tanggal_periode') as $tanggal_periode => $details) {
                $row[$month_names[Carbon::parse($tanggal_periode)->month]] = ["kpp" => $details->first()->kode_kpp]
                    + $this->detail_pph_income_ke_input($details);
            }
            $pph_21_income[$pph_income->id] = $this->hitung_pph_income_non_staff_all([$row], [$pph_income->nik], $months, $year)[$pph_income->nik];

            ## PPh di bulan dan type yang sama sudah ada (misal dari hitung gaji)
            foreach ($pph_income->detail->groupBy('tanggal_periode') as $tanggal_periode => $details) {
                $pph = $pph_21_income[$pph_income->id][$month_names[Carbon::parse($tanggal_periode)->month]];
                $types = $pph["type"] == "final" ? ["monthly", "final"] : ["monthly"];

                foreach ($types as $type) {
                    $exists = TrnPPhMonthlyModel::where('nik', $pph_income->nik)->where('type', $type)
                        ->whereDate('tanggal_periode', $tanggal_periode)->exists();

                    if ($exists) {
                        $res["message"] = "PPh " . $type . " " . Carbon::parse($tanggal_periode)->format('F Y') . " already exists for NIK " . $pph_income->nik;
                        $this->jsonFalse($res);
                    }
                }
            }
        }

        try {
            DB::connection('payroll_2026')->beginTransaction();

            foreach ($pph_income_all as $pph_income) {
                foreach ($pph_income->detail->groupBy('tanggal_periode') as $tanggal_periode => $details) {
                    $pph = $pph_21_income[$pph_income->id][$month_names[Carbon::parse($tanggal_periode)->month]];

                    ## Sama seperti hitung_pajak, monthly selalu disimpan (komponen 01 - 07 & 10), bulan final juga disimpan pph final 01 - 23
                    $this->simpan_pph_income_monthly($pph_income->nik, $tanggal_periode, "monthly", $pph["monthly_detail"], $nik);

                    if ($pph["type"] == "final") {
                        $this->simpan_pph_income_monthly($pph_income->nik, $tanggal_periode, "final", $pph["final_detail"], $nik);
                    }
                }

                $pph_income->approved_at = Carbon::now();
                $pph_income->approved_by = $nik;
                $pph_income->updated_by = $nik;
                $pph_income->save();
            }

            DB::connection('payroll_2026')->commit();
        } catch (Throwable $e) {
            DB::connection('payroll_2026')->rollBack();
            Log::info($e);
            $res["message"] = "There is an error approving PPh income";
            $this->jsonFalse($res);
        }

        $res["message"] = "Successfully approve PPh income";
        $this->jsonTrue($res);
    }

    ## Detail PPh income per bulan dikembalikan ke bentuk input: angka kalau hanya netto, {"netto", "gross_up"} kalau ada gross up
    private function detail_pph_income_ke_input($details)
    {
        $komponen = [];
        foreach ($details->groupBy('kode_komponen_pph') as $kode => $per_metode) {
            ## Enum metode Netto / Gross Up, data lama sebelum ada kolom metode dianggap Netto
            $upah_per_metode = $per_metode->groupBy(fn($item) => $item->metode == "Gross Up" ? "gross_up" : "netto")->map(fn($items) => (int) $items->sum('upah'));

            $komponen[$kode] = $upah_per_metode->has("gross_up")
                ? ["netto" => $upah_per_metode->get("netto", 0), "gross_up" => $upah_per_metode->get("gross_up")]
                : $upah_per_metode->get("netto", 0);
        }

        return $komponen;
    }

    ## Simpan trn_pph_monthly + detail untuk approve PPh income non staff, $komponen = [kode_komponen_pph => upah]
    private function simpan_pph_income_monthly($nik_karyawan, $tanggal_periode, $type, $komponen, $nik)
    {
        $trn_pph_monthly = new TrnPPhMonthlyModel();
        $trn_pph_monthly->nik = $nik_karyawan;
        $trn_pph_monthly->tanggal_periode = $tanggal_periode;
        $trn_pph_monthly->type = $type;
        $trn_pph_monthly->created_by = $nik;
        $trn_pph_monthly->updated_by = $nik;
        $trn_pph_monthly->save();

        foreach ($komponen as $kode => $upah) {
            $trn_pph_monthly_detail = new TrnPPhMonthlyDetailModel();
            $trn_pph_monthly_detail->id_trn_pph_monthly = $trn_pph_monthly->id;
            ## Sama seperti hitung_pajak, komponen di atas 07 disimpan absolut
            $trn_pph_monthly_detail->upah = (string) $kode > "07" ? abs($upah) : $upah;
            $trn_pph_monthly_detail->kode_komponen_pph = (string) $kode;
            $trn_pph_monthly_detail->created_by = $nik;
            $trn_pph_monthly_detail->updated_by = $nik;
            $trn_pph_monthly_detail->save();
        }
    }

    public function cancel_pph_income_master_non_staff(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (!isset($input["id"]) || !is_array($input["id"]) || count($input["id"]) <= 0) {
            $res["message"] = "ID must be inputted";
            $this->jsonFalse($res);
        }

        if (!isset($input["reason"]) || trim($input["reason"]) == "") {
            $res["message"] = "Reason must be inputted";
            $this->jsonFalse($res);
        }

        $id_input = array_values(array_unique($input["id"]));
        $pph_income_all = TrnPPhIncomeNonStaffModel::whereIn('id', $id_input)->get();

        $id_not_found = array_values(array_diff($id_input, $pph_income_all->pluck('id')->toArray()));
        if (count($id_not_found) > 0) {
            $res["message"] = "PPh income not found for ID " . implode(", ", $id_not_found);
            $this->jsonFalse($res);
        }

        foreach ($pph_income_all as $pph_income) {
            if (isset($pph_income->canceled_at)) {
                $res["message"] = "PPh income for NIK " . $pph_income->nik . " has been canceled";
                $this->jsonFalse($res);
            }

            ## Yang sudah di-approve sudah masuk trn_pph_monthly, jadi tidak bisa dibatalkan
            if (isset($pph_income->approved_at)) {
                $res["message"] = "PPh income for NIK " . $pph_income->nik . " has been approved";
                $this->jsonFalse($res);
            }
        }

        TrnPPhIncomeNonStaffModel::whereIn('id', $id_input)->update([
            "canceled_at" => Carbon::now(),
            "canceled_by" => $nik,
            "canceled_reason" => $input["reason"],
            "updated_at" => Carbon::now(),
            "updated_by" => $nik
        ]);

        $res["message"] = "Successfully canceled PPh Income";
        $this->jsonTrue($res);
    }

    ## List PPh income non staff yang sudah disimpan, detail dikembalikan dengan bentuk yang sama seperti input (nik => bulan => kpp + komponen)
    ## Status: pending (belum approve / cancel), approved, canceled
    public function get_pph_income_master_non_staff(Request $request)
    {
        $input = $request->all();

        $months = array_flip($this->pph_income_months());
        $year = $input["tahun"] ?? $input["year"] ?? Carbon::now()->year;

        $data = TrnPPhIncomeNonStaffModel::with([
            'biodata',
            'detail' => function ($query) {
                $query->orderBy('tanggal_periode')->orderBy('kode_komponen_pph');
            }
        ])->whereHas('detail', function ($query) use ($year) {
            $query->whereYear('tanggal_periode', $year);
        })->when(isset($input["id"]), function ($query) use ($input) {
            $query->where('id', $input["id"]);
        })->when(isset($input["status"]), function ($query) use ($input) {
            if ($input["status"] == "pending") {
                $query->whereNull('approved_at')->whereNull('canceled_at');
            } else if ($input["status"] == "approved") {
                $query->whereNotNull('approved_at');
            } else if ($input["status"] == "canceled") {
                $query->whereNotNull('canceled_at');
            }
        })->when(isset($input["text"]), function ($query) use ($input) {
            $query->where(function ($query) use ($input) {
                $query->where('nik', 'LIKE', '%' . $input["text"] . '%')->orWhereHas('biodata', function ($query) use ($input) {
                    $query->where('nama', 'LIKE', '%' . $input["text"] . '%');
                });
            });
        })->orderBy('id', 'desc')->paginate($input["limit"] ?? 10);

        $data->setCollection(
            $data->getCollection()->map(function ($item) use ($months) {
                ## Per bulan: kpp, type (monthly / final) dan upah per komponen pph
                $detail = $item->detail->groupBy('tanggal_periode')->mapWithKeys(function ($details, $tanggal_periode) use ($months) {
                    $first = $details->first();

                    ## Pakai + bukan array_merge, key komponen "10", "21" jadi integer dan akan di-reindex oleh array_merge
                    return [
                        $months[Carbon::parse($tanggal_periode)->month] => [
                            "kpp" => $first->kode_kpp,
                            "type" => $first->type
                        ] + $this->detail_pph_income_ke_input($details)
                    ];
                });

                if (isset($item->canceled_at)) {
                    $status = "Canceled";
                } else if (isset($item->approved_at)) {
                    $status = "Approved";
                } else {
                    $status = "Pending";
                }

                return [
                    "id" => $item->id,
                    "nik" => $item->nik,
                    "nama" => $item->biodata->nama ?? null,
                    "status" => $status,
                    "approved_at" => $item->approved_at,
                    "approved_by" => $item->approved_by,
                    "canceled_at" => $item->canceled_at,
                    "canceled_by" => $item->canceled_by,
                    "canceled_reason" => $item->canceled_reason,
                    "created_at" => $item->created_at,
                    "created_by" => $item->created_by,
                    "detail" => $detail
                ];
            })
        );

        $res["data"] = $data;
        $this->jsonTrue($res);
    }

    ## Hitung komponen gaji dengan metode Daily, dipanggil dari hitung_gaji
    ## Sementara hanya type Attendance Penalty, Medical Claim dan Items by Criteria yang dihitung (masih menunggu konfirmasi untuk type lain)
    ## - Attendance Penalty : jumlah hari cuti tidak dibayar * basic salary (I01) / 25 (hard coded) (trn_cuti dengan approved_at di dalam range)
    ## - Items by Criteria  : upah * jumlah hari hadir
    ## Range Attendance Penalty dan Items by Criteria: tanggal cutoff bulan lalu + 1 s/d tanggal cutoff bulan ini (trn_cutoff_period)
    ## - Medical Claim      : total klaim yang di-approve HRD di antara tanggal cutoff medical bulan lalu + 1 s/d tanggal cutoff medical bulan ini (trn_cutoff_medical)
    private function daily_hitung_gaji(Request $request, $biodata, $result_sk)
    {
        $input = $request->all();

        $process_month = Carbon::parse($input["date"]);
        $last_month = $process_month->copy()->addMonth(-1);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_last_month = TrnCutoffDateModel::whereMonth('date', $last_month->month)->whereYear('date', $last_month->year)->first();
        $start_date = Carbon::parse($cutoff_last_month->date)->addDay();

        $daily_type = ["Attendance Penalty", "Medical Claim", "Items by Criteria"];

        $daily_idx = collect($result_sk)->filter(function ($item) use ($date_posting, $daily_type) {
            return $item->komponen_gaji->metode == "Daily" && in_array($item->komponen_gaji->type, $daily_type) && $item->periode == $date_posting->format('Y-m-d');
        })->keys();

        if ($daily_idx->isEmpty()) {
            return $result_sk;
        }

        ## SK gaji terakhir, pakai getOriginal karena upah di instance yang sama bisa sudah diubah hitung_gaji (prorate perubahan gaji / editable)
        $sk_gaji = $biodata->trn_template_gaji->trn_komponen_gaji
            ->sortByDesc('tanggal_efektif')
            ->groupBy('tanggal_efektif')->first();

        $sk_upah = function ($kode_komponen_gaji) use ($sk_gaji) {
            $komponen = isset($sk_gaji) ? $sk_gaji->where('kode_komponen_gaji', $kode_komponen_gaji)->first() : null;
            return isset($komponen) ? $komponen->getOriginal('upah') : 0;
        };

        $types = $daily_idx->map(fn($idx) => $result_sk[$idx]->komponen_gaji->type)->unique();

        $unpaid_days = 0;
        $present_days = 0;

        if ($types->contains("Attendance Penalty")) {
            ## Cuti tidak dibayar dari trn_cuti yang approved_at-nya di dalam range (bukan tanggal cutinya), yang ditolak / dibatalkan tidak dihitung
            $cuti_detail = TrnCutiDetailModel::with('activity')->whereHas('trn_cuti', function ($query) use ($biodata, $start_date, $date_posting) {
                $query->where('nik', $biodata->nik)->whereNull('rejected_at')->whereNull('canceled_at')->whereNull('cancel_approved_at')
                    ->whereBetween('approved_at', [$start_date->copy()->startOfDay()->format('Y-m-d H:i:s'), $date_posting->copy()->endOfDay()->format('Y-m-d H:i:s')]);
            })->get();

            $unpaid_days = $cuti_detail->filter(fn($item) => $item->tipe == "potong_gaji" || ($item->activity->is_cuti_tidak_dibayar ?? 0) == 1)->unique('date')->count();
        }

        if ($types->contains("Items by Criteria")) {
            $activity = TrnActivityModel::with('activity')->where('nik', $biodata->nik)
                ->whereBetween('date', [$start_date->format('Y-m-d'), $date_posting->format('Y-m-d')])->get();

            $present_days = $activity->filter(fn($item) => ($item->activity->is_present ?? 0) == 1)->unique('date')->count();
        }

        $medical_total = 0;

        if ($types->contains("Medical Claim")) {
            $cutoff_medical = TrnCutoffMedicalModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
            $cutoff_medical_last_month = TrnCutoffMedicalModel::whereMonth('date', $last_month->month)->whereYear('date', $last_month->year)->first();

            ## Kalau cutoff medical belum diisi, medical tidak dihitung
            if (isset($cutoff_medical) && isset($cutoff_medical_last_month)) {
                $medical_start = Carbon::parse($cutoff_medical_last_month->date)->addDay()->startOfDay();
                $medical_end = Carbon::parse($cutoff_medical->date)->endOfDay();

                $medical_total = TrnMedicalModel::where('nik', $biodata->nik)->whereNull('canceled_at')->whereNull('rejected_hrd_at')
                    ->whereBetween('approved_hrd_at', [$medical_start->format('Y-m-d H:i:s'), $medical_end->format('Y-m-d H:i:s')])
                    ->sum('klaim_total_penyesuaian');
            }
        }

        foreach ($daily_idx as $idx) {
            $komponen = $result_sk[$idx];

            if ($komponen->komponen_gaji->type == "Attendance Penalty") {
                ## Potong gaji per hari = basic salary / 25 (hard coded)
                $result_sk[$idx]->upah = round($unpaid_days * $sk_upah("I01") / 25);
            } else if ($komponen->komponen_gaji->type == "Items by Criteria") {
                $result_sk[$idx]->upah = round($sk_upah($komponen->kode_komponen_gaji) * $present_days);
            } else if ($komponen->komponen_gaji->type == "Medical Claim") {
                $result_sk[$idx]->upah = round($medical_total);
            }
        }

        return $result_sk;
    }

    ## Komponen gaji Daily untuk karyawan yang sudah resign sebelum bulan posting
    ## Cutoff tanggal 10, jadi karyawan yang resign setelah cutoff masih bisa klaim medical tapi sudah tidak ikut posting_gaji bulan berikutnya
    ## Sementara hanya type Medical Claim: total klaim yang di-approve HRD di antara tanggal cutoff medical bulan lalu + 1 s/d tanggal cutoff medical bulan ini (trn_cutoff_medical)
    ## Dibuatkan trn_gaji_final baru (langsung diposting) yang hanya berisi komponen gaji Medical Claim
    ## Karyawan yang sudah punya trn_gaji_final di bulan posting di-skip, medical-nya sudah dihitung lewat posting_gaji (daily_hitung_gaji)
    public function daily_hitung_gaji_resign(Request $request)
    {
        $input = $request->all();
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        if (!isset($input["date"])) {
            $res["message"] = "Date must be inputted";
            $this->jsonFalse($res);
        }

        $process_month = Carbon::parse($input["date"]);
        $last_month = $process_month->copy()->addMonth(-1);

        $cutoff = TrnCutoffDateModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        if (!isset($cutoff)) {
            $res["message"] = "Cutoff date for this month has not been set";
            $this->jsonFalse($res);
        }
        $date_posting = Carbon::parse($cutoff->date);

        $cutoff_medical = TrnCutoffMedicalModel::whereMonth('date', $process_month->month)->whereYear('date', $process_month->year)->first();
        $cutoff_medical_last_month = TrnCutoffMedicalModel::whereMonth('date', $last_month->month)->whereYear('date', $last_month->year)->first();
        if (!isset($cutoff_medical) || !isset($cutoff_medical_last_month)) {
            $res["message"] = "Medical cutoff date for this month or last month has not been set";
            $this->jsonFalse($res);
        }

        $medical_start = Carbon::parse($cutoff_medical_last_month->date)->addDay()->startOfDay();
        $medical_end = Carbon::parse($cutoff_medical->date)->endOfDay();

        $komponen_medical = KomponenGajiModel::where('type', 'Medical Claim')->where('metode', 'Daily')->where('aktif', 1)->first();
        if (!isset($komponen_medical)) {
            $res["message"] = "Salary component with type Medical Claim is not found";
            $this->jsonFalse($res);
        }

        ## Total medical per nik
        $medical_total = TrnMedicalModel::whereNull('canceled_at')->whereNull('rejected_hrd_at')
            ->whereBetween('approved_hrd_at', [$medical_start->format('Y-m-d H:i:s'), $medical_end->format('Y-m-d H:i:s')])
            ->when(isset($input["nik"]) && is_array($input["nik"]) && count($input["nik"]) > 0, function ($query) use ($input) {
                $query->whereIn('nik', $input["nik"]);
            })->groupBy('nik')->selectRaw('nik, SUM(klaim_total_penyesuaian) AS total')
            ->pluck('total', 'nik');

        ## Resign sebelum bulan posting, yang resign di bulan posting masih ikut posting_gaji
        $biodata_input = BiodataModel::with([
            'riwayat_detail_perusahaan',
            'riwayat_posisi',
            'riwayat_tingkat_jabatan',
            'riwayat_tipe_karyawan'
        ])->whereIn('nik', $medical_total->keys())
            ->whereNotNull('tanggal_resign')
            ->where('tanggal_resign', '<', $date_posting->copy()->firstOfMonth()->format('Y-m-d'))
            ->get();

        $processed = [];

        foreach ($biodata_input as $biodata) {
            $upah = round($medical_total[$biodata->nik] ?? 0);

            if ($upah == 0) {
                continue;
            }

            if (TrnGajiFinalModel::where('nik', $biodata->nik)->whereMonth('tanggal_periode', $date_posting->month)->whereYear('tanggal_periode', $date_posting->year)->exists()) {
                continue;
            }

            try {
                DB::connection('payroll_2026')->beginTransaction();

                $total = $komponen_medical->iod == "Income" ? $upah : -$upah;
                $thp = $komponen_medical->take_home_pay == 1;

                $trn_gaji_final = new TrnGajiFinalModel();
                $trn_gaji_final->nik = $biodata->nik;
                $trn_gaji_final->tanggal_posting = Carbon::now()->format('Y-m-d');
                $trn_gaji_final->tanggal_periode = $date_posting->format('Y-m-d');
                $trn_gaji_final->tanggal_bergabung = $biodata->tanggal_bergabung;
                $trn_gaji_final->tanggal_resign = $biodata->tanggal_resign;
                $trn_gaji_final->id_detail_perusahaan = $biodata->riwayat_detail_perusahaan->id_detail_perusahaan;
                $trn_gaji_final->id_trn_posisi = $biodata->riwayat_posisi->id_posisi;
                $trn_gaji_final->kode_tingkat_jabatan = $biodata->riwayat_tingkat_jabatan->kode_tingkat_jabatan;
                $trn_gaji_final->kode_tipe_karyawan = $biodata->riwayat_tipe_karyawan->kode_tipe_karyawan;
                $trn_gaji_final->total_income = $thp && $total > 0 ? $total : 0;
                $trn_gaji_final->total_deduction = $thp && $total < 0 ? -$total : 0;
                $trn_gaji_final->total_thp = $thp ? $total : 0;
                $trn_gaji_final->total_thp_upah = $thp && $komponen_medical->tipe_pembayaran == "Upah" ? $total : 0;
                $trn_gaji_final->total_thp_non_upah = $thp && $komponen_medical->tipe_pembayaran == "Non Upah" ? $total : 0;
                $trn_gaji_final->total_thp_ik = $thp && $komponen_medical->tipe_pembayaran == "Insentif Kinerja" ? $total : 0;
                $trn_gaji_final->total_non_thp = $thp ? 0 : $total;
                $trn_gaji_final->created_by = $nik;
                $trn_gaji_final->updated_by = $nik;
                $trn_gaji_final->save();

                $trn_gaji_final_detail = new TrnGajiFinalDetailModel();
                $trn_gaji_final_detail->id_trn_gaji = $trn_gaji_final->id;
                $trn_gaji_final_detail->kode_komponen_gaji = $komponen_medical->kode;
                $trn_gaji_final_detail->upah = $upah;
                $trn_gaji_final_detail->sk_gaji = 0;
                $trn_gaji_final_detail->created_by = $nik;
                $trn_gaji_final_detail->updated_by = $nik;
                $trn_gaji_final_detail->save();

                DB::connection('payroll_2026')->commit();

                $processed[] = $biodata->nik;
            } catch (Throwable $e) {
                Log::info($biodata->nik);
                Log::info($e->getMessage());
                Log::info($e->getFile());
                Log::info($e->getLine());
                DB::connection('payroll_2026')->rollback();
            }
        }

        $res["message"] = "Successfully posting medical claim for resigned employees";
        $res["nik"] = $processed;
        $this->jsonTrue($res);
    }
}
