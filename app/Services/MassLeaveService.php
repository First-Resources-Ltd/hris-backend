<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\MstMassLeaveTanggalModel;
use Throwable;

/**
 * Mass leave (cuti bersama) set up in web-hris, tables in ess_master (api-hris docs/sql/2026-11-25-mst-mass-leave.sql).
 * Only the perusahaan + lokasi rows with potong_cuti = 0 matter here: their dates are a holiday for every employee whose current
 * workplace (latest trn_riwayat_detail_perusahaan) is that perusahaan + lokasi, except the employees on the row's exception list,
 * for whom the date stays a normal working day. potong_cuti = 1 rows are a record only and change nothing.
 */
class MassLeaveService
{
    /**
     * Holiday dates of one employee from mass leave, [Y-m-d => mass leave name], sorted. [from] / [to] are Y-m-d, null = no bound.
     *
     * @return array<string, string>
     */
    public function forNik(string $nik, ?string $from = null, ?string $to = null): array
    {
        $entries = $this->load($from, $to);
        if (!$entries) return [];

        $workplace = $this->workplace($nik);

        return self::forWorkplace($entries, $nik, $workplace?->kode_perusahaan, $workplace?->kode_lokasi);
    }

    /**
     * Holiday entries of the potong_cuti = 0 rows with a date in the range, keyed "kode_perusahaan|kode_lokasi":
     * [{tanggal, nama, exception: [nik => true]}]. Empty when the tables do not exist yet (SQL not run), so ESS keeps working.
     *
     * @return array<string, list<array{tanggal: string, nama: string, exception: array<string, bool>}>>
     */
    public function load(?string $from = null, ?string $to = null): array
    {
        try {
            $rows = MstMassLeaveTanggalModel::with(['mass_leave.detail' => fn($q) => $q->where('potong_cuti', 0)->with('exception')])
                ->when($from !== null, fn($q) => $q->where('tanggal', '>=', $from))
                ->when($to !== null, fn($q) => $q->where('tanggal', '<=', $to))
                ->get();
        } catch (Throwable $e) {
            return [];
        }

        $entries = [];
        foreach ($rows as $row) {
            foreach ($row->mass_leave?->detail ?? [] as $detail) {
                $entries[$detail->kode_perusahaan . '|' . $detail->kode_lokasi][] = [
                    'tanggal' => substr((string)$row->tanggal, 0, 10),
                    'nama' => (string)$row->mass_leave->nama,
                    'exception' => $detail->exception->mapWithKeys(fn($e) => [(string)$e->nik => true])->all(),
                ];
            }
        }

        return $entries;
    }

    /**
     * The dates of [entries] (from load) that are a holiday for [nik] working at [perusahaan] + [lokasi], [Y-m-d => name], sorted.
     *
     * @param array<string, list<array{tanggal: string, nama: string, exception: array<string, bool>}>> $entries
     * @return array<string, string>
     */
    public static function forWorkplace(array $entries, string $nik, ?string $perusahaan, ?string $lokasi): array
    {
        if ($perusahaan === null || $lokasi === null) return [];

        $dates = [];
        foreach ($entries[$perusahaan . '|' . $lokasi] ?? [] as $entry) {
            if (isset($entry['exception'][$nik])) continue;
            $dates[$entry['tanggal']] = $entry['nama'];
        }
        ksort($dates);

        return $dates;
    }

    /** Current perusahaan + lokasi of the employee (trn_detail_perusahaan of the latest riwayat), like LeaveSaldoService. */
    private function workplace(string $nik): mixed
    {
        return BiodataModel::with('riwayat_detail_perusahaan.detail_perusahaan')->where('nik', $nik)->first()
            ?->riwayat_detail_perusahaan?->detail_perusahaan;
    }
}
