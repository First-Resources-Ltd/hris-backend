<?php

namespace App\Services;

use App\Models\MedicalTypeModel;
use App\Models\SaldoMedicalLanjutanModel;
use App\Models\SaldoMedicalModel;
use App\Models\SaldoMedicalUsageModel;
use App\Models\TrnMedicalModel;
use App\Models\TrnPlafonMedicalModel;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Saldo medical karyawan (trn_saldo_medical), sama konsepnya dengan api-employee-self-service (lihat
 * docs/api/medical/README.md di repo itu). Saldo di-generate dari mst_medical_plafon; di sini saldo dibaca, dipotong saat
 * klaim dibuat, disesuaikan saat klaim diubah HRD, dan dikembalikan saat klaim ditolak.
 *
 * Klaim tipe gabungan (is_many, mis. "Frame+Lens" dari ESS) memakai saldo tiap komponennya.
 * Semua method yang menulis harus dipanggil di dalam transaksi koneksi ess_transaction milik pemanggil.
 */
class MedicalSaldoService
{
    // saldo yang aktif pada [date] per karyawan dan tipe medical. Hasil: [nik => [kode_medical => Collection saldo]]
    public function active($niks, string $date): array
    {
        return SaldoMedicalModel::whereIn('nik', collect($niks)->all())
            ->whereDate('start_date', '<=', $date)
            ->whereDate('exp_date', '>=', $date)
            ->orderBy('exp_date')
            ->get()
            ->groupBy('nik')
            ->map(function ($item) {
                return $item->groupBy('kode_medical');
            })->all();
    }

    // potong [amount] dari saldo [trn] dan catat di trn_saldo_medical_usage. Hasil: sisa [amount] yang tidak tertampung saldo, pemanggil harus rollback jika lebih dari 0
    public function consume(TrnMedicalModel $trn, float $amount, ?string $by): float
    {
        return $this->consume_from($trn, $this->saldo_for($trn), $amount, $by);
    }

    // ubah pemakaian saldo [trn] menjadi [amount] (penyesuaian HRD, ubah/hapus detail). Saldo yang dipakai tetap saldo semula. Hasil sama dengan consume()
    public function adjust(TrnMedicalModel $trn, float $amount, ?string $by): float
    {
        $saldo = $this->saldo_for($trn);
        $this->release_saldo($trn, $by);

        // saldo di-refresh karena used-nya baru saja dikembalikan
        return $this->consume_from($trn, $saldo->map->fresh(), $amount, $by);
    }

    // klaim ditolak / dibatalkan: kembalikan saldo dan kosongkan last_claim Frame / Lens. Aman dipanggil dua kali
    public function release(TrnMedicalModel $trn, ?string $by): void
    {
        $this->release_saldo($trn, $by);

        foreach ($this->components($trn->kode_medical_type) as $component) {
            if ($component->is_trn_plafon != 1) {
                continue;
            }

            TrnPlafonMedicalModel::where('nik', $trn->nik)->where('kode_medical', $component->kode)->update([
                'last_claim' => null,
                'updated_at' => Carbon::now()->format('Y-m-d H:i:s'),
                'updated_by' => $by,
            ]);
        }
    }

    private function release_saldo(TrnMedicalModel $trn, ?string $by): void
    {
        $usages = SaldoMedicalUsageModel::where('id_trn_medical', $trn->id)->get();
        if ($usages->isEmpty()) {
            return;
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');
        $saldo = SaldoMedicalModel::whereIn('id', $usages->pluck('id_saldo_medical')->unique()->all())->lockForUpdate()->get()->keyBy('id');
        foreach ($usages as $usage) {
            $s = $saldo[$usage->id_saldo_medical];
            $sebelum = $s->used;
            $s->used = max(0, $s->used - $usage->amount);
            $s->updated_at = $now;
            $s->updated_by = $by;
            $s->save();
            $this->lanjutkan($s->id, $s->used - $sebelum, $by);

            $usage->delete();
        }
    }

    // potong [amount] dari [saldo] berurutan (sudah terkunci oleh saldo_for)
    private function consume_from(TrnMedicalModel $trn, Collection $saldo, float $amount, ?string $by): float
    {
        $remaining = $amount;
        $now = Carbon::now()->format('Y-m-d H:i:s');
        foreach ($saldo as $s) {
            if ($remaining <= 0) {
                break;
            }

            $take = min($remaining, $s->amount - $s->used, $this->sisa_turunan($s->id));
            if ($take <= 0) {
                continue;
            }

            $usage = new SaldoMedicalUsageModel();
            $usage->id_saldo_medical = $s->id;
            $usage->id_trn_medical = $trn->id;
            $usage->amount = $take;
            $usage->created_at = $now;
            $usage->created_by = $by;
            $usage->updated_at = $now;
            $usage->updated_by = $by;
            $usage->save();

            $s->used = $s->used + $take;
            $s->updated_at = $now;
            $s->updated_by = $by;
            $s->save();
            $this->lanjutkan($s->id, $take, $by);

            $remaining -= $take;
        }

        return max(0, $remaining);
    }

    // sisa terkecil saldo pengganti [id_saldo] (klaim terlambat pada saldo yang sudah ditutup re-generate tidak boleh melebihi sisa saldo barunya),
    // INF kalau saldo belum pernah di-re-generate
    private function sisa_turunan(int $id_saldo): float
    {
        $id_turunan = SaldoMedicalLanjutanModel::turunan([$id_saldo]);
        if (empty($id_turunan)) {
            return INF;
        }

        return (float)SaldoMedicalModel::whereIn('id', $id_turunan)->lockForUpdate()->get()->min(function ($saldo) {
            return $saldo->amount - $saldo->used;
        });
    }

    // saldo yang sudah ditutup re-generate (PCN / perubahan keluarga) lalu used-nya berubah [delta] (klaim terlambat, klaim ditolak):
    // amount semua saldo penggantinya (trn_saldo_medical_lanjutan, sampai ujung rantai) berubah sebaliknya, supaya total satu periode tetap
    // jumlah baru dikurangi yang sudah terpakai. Saldo yang belum pernah di-re-generate hanya 1 query tanpa hasil
    private function lanjutkan(int $id_saldo, float $delta, ?string $by): void
    {
        if ($delta == 0) {
            return;
        }

        $id_turunan = SaldoMedicalLanjutanModel::turunan([$id_saldo]);
        if (empty($id_turunan)) {
            return;
        }

        $now = Carbon::now()->format('Y-m-d H:i:s');
        foreach (SaldoMedicalModel::whereIn('id', $id_turunan)->lockForUpdate()->get() as $turunan) {
            $turunan->amount = $turunan->amount - $delta;
            $turunan->updated_at = $now;
            $turunan->updated_by = $by;
            $turunan->save();
        }
    }

    // saldo untuk klaim baru (tanpa lock): saldo komponen [kode] yang periodenya mencakup tanggal kwitansi [tgl_dokumen], milik pasien [id_keluarga].
    // saldo per orang (id_keluarga = pasien) dipakai kalau ada, selain itu saldo karyawan / pooled / 2026 (id_keluarga kosong)
    public function for_claim(string $nik, string $kode, $id_keluarga, string $tgl_dokumen): Collection
    {
        return $this->saldo_claim($nik, $kode, $id_keluarga, $tgl_dokumen, false);
    }

    // saldo yang dipakai [trn]: saldo yang sudah tercatat di usage, selain itu saldo pasiennya pada tanggal kwitansi (lihat for_claim). Terkunci sampai transaksi selesai
    private function saldo_for(TrnMedicalModel $trn): Collection
    {
        $ids = SaldoMedicalUsageModel::where('id_trn_medical', $trn->id)->pluck('id_saldo_medical')->unique()->all();
        if (count($ids) > 0) {
            return SaldoMedicalModel::whereIn('id', $ids)->orderBy('exp_date')->lockForUpdate()->get();
        }

        $date = Carbon::parse($trn->tgl_dokumen ?? $trn->created_at ?? Carbon::now())->format('Y-m-d');

        return $this->saldo_claim($trn->nik, $trn->kode_medical_type, $trn->id_keluarga, $date, true);
    }

    private function saldo_claim(string $nik, string $kode, $id_keluarga, string $date, bool $lock): Collection
    {
        $kodes = $this->components($kode)->pluck('kode')->all();

        $query = SaldoMedicalModel::where('nik', $nik)
            ->whereIn('kode_medical', $kodes)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('exp_date', '>=', $date)
            ->where(function ($query) use ($id_keluarga) {
                $query->whereNull('id_keluarga');
                if (isset($id_keluarga)) {
                    $query->orWhere('id_keluarga', $id_keluarga);
                }
            });
        if ($lock) {
            $query->lockForUpdate();
        }
        $saldo = $query->get();

        // saldo per orang milik pasien lebih dulu dari saldo pooled
        if (isset($id_keluarga) && $saldo->contains('id_keluarga', (int)$id_keluarga)) {
            $saldo = $saldo->where('id_keluarga', (int)$id_keluarga);
        } else {
            $saldo = $saldo->whereNull('id_keluarga');
        }

        return $saldo->sortBy(function ($s) use ($kodes) {
            return array_search($s->kode_medical, $kodes) . '|' . $s->exp_date;
        })->values();
    }

    // tipe medical itu sendiri, atau untuk tipe gabungan ("Frame+Lens") tipe-tipe penyusunnya
    private function components(string $kode): Collection
    {
        $all_types = MedicalTypeModel::get();
        $type = $all_types->firstWhere('kode', $kode);
        if (!isset($type)) {
            return collect();
        }
        if ($type->is_many != 1) {
            return collect([$type]);
        }

        return $all_types->whereIn('medical_type', explode('+', $type->medical_type))->values();
    }
}
