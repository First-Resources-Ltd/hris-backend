<?php

namespace App\Services;

use App\Support\PositionName;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The payslip of PayslipService as a PDF. The numbers and component names come from PayslipService::forMonth,
 * this class only adds the header (name, position, department) and the footer (bank, payment date) and draws it.
 *
 * - Position is the title PositionName gives for the employee today; department is the one of their current position.
 * - Bank is the newest active row of trn_bank_karyawan. The account number is masked to its last 4 digits.
 * - Payment date is the date the slip was posted (tanggal_posting).
 * - Labels are fixed English text in resources/views/payslip/pdf.blade.php.
 */
class PayslipPdfService
{
    /**
     * @return ?string the PDF file content, or null when PayslipService finds no posted slip
     */
    public function render(string $nik, int $year, int $month): ?string
    {
        $payslip = (new PayslipService())->forMonth($nik, $year, $month);
        if ($payslip === null) {
            return null;
        }

        $hrMst = resolve('db_prefix') . resolve('db_hr_master');
        $hrTrn = resolve('db_prefix') . resolve('db_hr_transaksi');

        $view = [
            'payslip' => $payslip,
            'nik' => $nik,
            'periode' => Carbon::parse((string) $payslip['periode'])->format('F Y'),
            'paymentDate' => Carbon::parse((string) $payslip['tanggal_posting'])->format('F j, Y'),
            'name' => $this->employeeName($hrMst, $nik),
            'position' => PositionName::forNiks([$nik])[$nik] ?? '-',
            'department' => $this->department($hrMst, $hrTrn, $nik),
            'bank' => $this->bank($hrMst, $hrTrn, $nik),
            'rows' => max(count($payslip['income']), count($payslip['deduction'])),
        ];

        return Pdf::loadView('payslip.pdf', $view)->setPaper('a4')->output();
    }

    private function employeeName(string $hrMst, string $nik): string
    {
        /** @var ?object $row */
        $row = DB::selectOne("SELECT nama FROM {$hrMst}mst_biodata WHERE nik = ? LIMIT 1", [$nik]);

        return $row === null ? '-' : (string) $row->nama;
    }

    private function department(string $hrMst, string $hrTrn, string $nik): string
    {
        /** @var ?object $row */
        $row = DB::selectOne(
            "SELECT d.nama
            FROM {$hrTrn}trn_riwayat_posisi rp
            JOIN {$hrTrn}trn_posisi tp ON tp.id = rp.id_posisi
            JOIN {$hrTrn}trn_department td ON td.id = tp.id_trn_department
            JOIN {$hrMst}mst_department d ON d.kode = td.kode_department
            WHERE rp.nik = ?
            AND (rp.tanggal_akhir IS NULL OR rp.tanggal_akhir = '0000-00-00' OR rp.tanggal_akhir >= NOW())
            ORDER BY rp.tanggal_awal DESC, rp.id DESC LIMIT 1",
            [$nik]
        );

        return $row === null ? '-' : (string) $row->nama;
    }

    /** "<bank> - <account holder>" and the masked account number, or '-' when the employee has no active bank row. */
    private function bank(string $hrMst, string $hrTrn, string $nik): string
    {
        /** @var ?object $row */
        $row = DB::selectOne(
            "SELECT b.nama AS bank, k.atas_nama, k.nomor_akun
            FROM {$hrTrn}trn_bank_karyawan k
            LEFT JOIN {$hrMst}mst_bank b ON b.kode = k.kode_bank
            WHERE k.nik = ? AND k.aktif = 1
            ORDER BY k.id DESC LIMIT 1",
            [$nik]
        );
        if ($row === null) {
            return '-';
        }

        return trim($row->bank . ' - ' . $row->atas_nama) . ' ' . $this->maskAccount((string) $row->nomor_akun);
    }

    private function maskAccount(string $account): string
    {
        $account = trim($account);
        if (strlen($account) <= 4) {
            return $account;
        }

        return str_repeat('*', strlen($account) - 4) . substr($account, -4);
    }
}
