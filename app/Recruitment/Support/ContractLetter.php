<?php

namespace App\Recruitment\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;

/**
 * The contract letter of an onboarding as a PDF (UAT 2026-11-26), made from the letter content (OnboardingController::letterContent)
 * each time it is downloaded, with the number given once at Generate. HR's templates, word for word:
 * - PKWTT ("New Emp - 23. PKWTT - Trainee to Permanent"): Permanent (PMN) and Probation (PRB) employees, view letters.pkwtt;
 * - PKWT ("02. PKWT"): every other employee type, view letters.pkwt.
 * The fields keep the template's merge-field names («No_SPK», «Nama_Emp», ...). The place on the signature line is the city of the
 * work location, not the location's name.
 */
class ContractLetter
{
	private const MONTHS = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

	private const SHORT = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

	/** "10 Desember 2026". */
	private static function longDate(?string $date): ?string
	{
		if (!$date) return null;
		$d = Carbon::parse($date);

		return $d->day . ' ' . self::MONTHS[$d->month - 1] . ' ' . $d->year;
	}

	/** «..._ddmmmyy»: "23-Mar-00". */
	private static function shortDate(?string $date): ?string
	{
		if (!$date) return null;
		$d = Carbon::parse($date);

		return sprintf('%02d-%s-%s', $d->day, self::SHORT[$d->month - 1], $d->format('y'));
	}

	private static function rupiah(mixed $amount): ?string
	{
		return $amount === null || $amount === '' ? null : number_format((float) $amount, 0, ',', '.');
	}

	/**
	 * The template's merge fields from the letter content.
	 *
	 * @return array<string, ?string>
	 */
	public static function fields(array $c): array
	{
		$p1 = $c['pihak_pertama'] ?? [];
		$p2 = $c['pihak_kedua'] ?? [];
		$tugas = $c['tugas'] ?? [];
		$boss = $tugas['melapor_kepada'] ?? null;
		$notice = $c['pemberitahuan_resign'] ?? null;
		$start = Carbon::parse($c['tanggal_mulai'] ?? $c['tanggal_pembuatan'] ?? now())->locale('id');

		return [
			'No_SPK' => $c['nomor_spk'] ?? null,
			'Hari_Surat' => $c['hari_pembuatan'] ?? null,
			'Tgl_Surat' => self::longDate($c['tanggal_pembuatan'] ?? null),
			// the place in the opening lines: the work location; the signature line: its city
			'Tempat' => $p1['lokasi_perusahaan'] ?? null,
			'Kota' => $p1['kota'] ?? $p1['lokasi_perusahaan'] ?? null,
			'PT' => $p1['perusahaan']['nama'] ?? null,
			'Nama_Pihak_Perusahaan' => $p1['nama'] ?? null,
			'Jabatan1' => $p1['jabatan'] ?? null,
			'Nama_Emp' => $p2['nama'] ?? null,
			'Jenis_Kelamin' => match (($g = $p2['jenis_kelamin'] ?? null) instanceof \BackedEnum ? $g->value : $g) {
				'L' => 'Laki-laki', 'P' => 'Perempuan', default => null,
			},
			'Tempat_Lahir' => $p2['tempat_lahir'] ?? null,
			'Tanggal_Lahir_ddmmmyy' => self::shortDate($p2['tanggal_lahir'] ?? null),
			'Agama' => $p2['agama'] ?? null,
			'Original_Address_KTP' => $p2['alamat_ktp'] ?? null,
			'No_KTP' => $p2['no_ktp'] ?? null,
			'Hari' => $start->translatedFormat('l'),
			'Tanggal_Mulai' => self::longDate($c['tanggal_mulai'] ?? null),
			'Tanggal_Akhir_Kontrak' => self::longDate($c['tanggal_akhir'] ?? null),
			'Lama_Kontrak_Bulan' => isset($c['lama_kontrak_bulan']) ? (string) $c['lama_kontrak_bulan'] : null,
			'Bidang_Pekerjaan' => $tugas['bidang_pekerjaan'] ?? null,
			'Jabatan' => $tugas['jabatan'] ?? null,
			'Grade' => $tugas['grade'] ?? null,
			'Melapor_Kepada' => $boss ? trim(($boss['nama'] ?? '') . (!empty($boss['jabatan']) ? " ({$boss['jabatan']})" : '')) : null,
			'BS' => self::rupiah($c['kompensasi']['gaji_pokok'] ?? null),
			'TP' => self::rupiah($c['kompensasi']['tunjangan_prestasi'] ?? null),
			'Lama_Waktu_Resign' => $notice ? (string) $notice['hari'] : null,
			'Terbilang_Lama_Waktu_Resign' => $notice['terbilang'] ?? null,
		];
	}

	public static function fileName(array $c): string
	{
		$name = preg_replace('/[^A-Za-z0-9]+/', '_', (string) ($c['pihak_kedua']['nama'] ?? 'kandidat'));

		return ($c['jenis_kontrak'] ?? 'Kontrak') . '_' . trim($name, '_') . '.pdf';
	}

	/** The PDF bytes. */
	public static function output(array $c): string
	{
		return self::pdf($c)->output();
	}

	/** The PDF as a download response. */
	public static function response(array $c): Response
	{
		return self::pdf($c)->download(self::fileName($c));
	}

	private static function pdf(array $c)
	{
		$view = ($c['jenis_kontrak'] ?? null) === 'PKWT' ? 'letters.pkwt' : 'letters.pkwtt';

		return Pdf::loadView($view, ['f' => self::fields($c)])->setPaper('a4');
	}
}
