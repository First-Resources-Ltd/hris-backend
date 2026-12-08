<?php

namespace App\Recruitment\Enums;

/** How a C&B form line is filled in. Each type uses only its own columns of trn_candidate_cnb_item. */
enum CnbType: string
{
	/** basis (nett/gross) + jumlah (Rupiah) */
	case Amount = 'amount';
	case YaTidak = 'ya_tidak';
	/** a number of days */
	case Hari = 'hari';
	case Teks = 'teks';

	/** The trn_candidate_cnb_item columns this type may fill (keterangan is added for Tunjangan Lainnya). */
	public function columns(): array
	{
		return match ($this) {
			self::Amount => ['basis', 'jumlah'],
			self::YaTidak => ['ya_tidak'],
			self::Hari => ['hari'],
			self::Teks => ['keterangan'],
		};
	}
}
