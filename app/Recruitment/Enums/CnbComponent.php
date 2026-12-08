<?php

namespace App\Recruitment\Enums;

/**
 * The lines of the C&B form (trn_candidate_cnb_item.kode_komponen), in form order. Each has a current and an expected
 * side. Section B (take-home pay) lives on the form's header, not here.
 */
enum CnbComponent: string
{
	// A. Penghasilan bulanan (cash)
	case GajiPokok = 'gaji_pokok';
	case TunjanganKinerjaJabatan = 'tunjangan_kinerja_jabatan';
	case TunjanganMakan = 'tunjangan_makan';
	case TunjanganTransportasi = 'tunjangan_transportasi';
	case TunjanganKomunikasi = 'tunjangan_komunikasi';
	case TunjanganPajak = 'tunjangan_pajak';
	case Lembur = 'lembur';
	case TunjanganLainnya = 'tunjangan_lainnya';
	// C. Penghasilan tahunan (cash)
	case Thr = 'thr';
	case Bonus = 'bonus';
	case BantuanPerjalananCuti = 'bantuan_perjalanan_cuti';
	case TunjanganCuti = 'tunjangan_cuti';
	case TunjanganTahunanLainnya = 'tunjangan_tahunan_lainnya';
	// D. Benefit (non cash)
	case BpjsKetenagakerjaan = 'bpjs_ketenagakerjaan';
	case BpjsKesehatan = 'bpjs_kesehatan';
	case MedicalRawatJalan = 'medical_rawat_jalan';
	case RawatInapTarifKamar = 'rawat_inap_tarif_kamar';
	case RawatInapBatasKlaim = 'rawat_inap_batas_klaim';
	case Asuransi = 'asuransi';
	case HariCuti = 'hari_cuti';
	case KendaraanOperasional = 'kendaraan_operasional';
	case CarOwnershipProgram = 'car_ownership_program';
	case BenefitLainnya = 'benefit_lainnya';

	/** The template input type (mst_recruitment_form_field.cnb_isian) of this line: its type plus its extra columns. */
	public function isian(): string
	{
		return match (true) {
			$this === self::KendaraanOperasional => 'ya_tidak_teks',
			$this === self::CarOwnershipProgram => 'ya_tidak_amount_tenor',
			default => $this->type()->value,
		};
	}

	public function section(): string
	{
		return match ($this) {
			self::Thr, self::Bonus, self::BantuanPerjalananCuti, self::TunjanganCuti, self::TunjanganTahunanLainnya => 'C',
			self::GajiPokok, self::TunjanganKinerjaJabatan, self::TunjanganMakan, self::TunjanganTransportasi,
			self::TunjanganKomunikasi, self::TunjanganPajak, self::Lembur, self::TunjanganLainnya => 'A',
			default => 'D',
		};
	}

	public function type(): CnbType
	{
		return match ($this) {
			self::BpjsKetenagakerjaan, self::BpjsKesehatan, self::Asuransi, self::KendaraanOperasional,
			self::CarOwnershipProgram => CnbType::YaTidak,
			self::HariCuti => CnbType::Hari,
			self::BenefitLainnya => CnbType::Teks,
			default => CnbType::Amount,
		};
	}

	/**
	 * Columns a line of this component may fill: its type's, plus a description on Tunjangan Lainnya and Tunjangan Tahunan Lainnya
	 * (the allowance's name) and on Kendaraan Operasional (vehicle type / plafon), the plafon and tenor on the Car Ownership Program,
	 * and the benefit's name (nama) on Benefit Lainnya, whose keterangan is the text of each side.
	 */
	public function columns(): array
	{
		$columns = $this->type()->columns();
		if (in_array($this, [self::TunjanganLainnya, self::TunjanganTahunanLainnya, self::KendaraanOperasional], true)) $columns[] = 'keterangan';
		if ($this === self::BenefitLainnya) $columns[] = 'nama';
		if ($this === self::CarOwnershipProgram) array_push($columns, 'jumlah', 'tenor_tahun');

		return $columns;
	}

	/** How many lines of this component a side may have (urutan 1 to this); the "lainnya" components repeat, one line per allowance or benefit. */
	public function maxLines(): int
	{
		return match ($this) {
			self::TunjanganLainnya, self::TunjanganTahunanLainnya, self::BenefitLainnya => 7,
			default => 1,
		};
	}

	/**
	 * The nett/gross the business's Excel form prints, per line (urutan 1 to maxLines()): [['current' => , 'expected' => ], ...], or
	 * null when the line has no basis. A hint for the screen: the candidate chooses, and the API never fills it in.
	 */
	public function defaultBasis(): ?array
	{
		[$n, $g] = ['nett', 'gross'];
		$pair = fn(string $current, string $expected) => ['current' => $current, 'expected' => $expected];

		return match ($this) {
			self::GajiPokok, self::TunjanganKinerjaJabatan, self::TunjanganKomunikasi, self::Lembur, self::Thr, self::Bonus => [$pair($g, $g)],
			self::TunjanganMakan, self::TunjanganTransportasi => [$pair($g, $n)],
			self::TunjanganPajak, self::BantuanPerjalananCuti, self::TunjanganCuti, self::MedicalRawatJalan,
			self::RawatInapTarifKamar, self::RawatInapBatasKlaim => [$pair($n, $n)],
			self::TunjanganLainnya => [$pair($g, $g), $pair($n, $n), $pair($g, $n), $pair($n, $n), $pair($g, $g), $pair($n, $n), $pair($n, $n)],
			default => null,
		};
	}
}
