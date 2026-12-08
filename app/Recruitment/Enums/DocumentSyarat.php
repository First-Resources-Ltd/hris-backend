<?php

namespace App\Recruitment\Enums;

/**
 * Values of mst_dokumen.syarat: who is asked for a document of the Administration Form template, and when it is required.
 * The template's field decides whether it is asked at all and, for selalu / berpengalaman / manual, whether it is wajib.
 */
enum DocumentSyarat: string
{
	case Selalu = 'selalu';
	case Berpengalaman = 'berpengalaman';
	case Menikah = 'menikah';
	case Manual = 'manual';

	/** Whether the candidate is asked for it at all: a fresh graduate has no paklaring. */
	public function applies(bool $isFreshGraduate): bool
	{
		return $this !== self::Berpengalaman || !$isFreshGraduate;
	}

	/** Whether it must be approved to pass the step; $wajib = the template field's own flag. */
	public function required(bool $wajib, bool $isMarried): bool
	{
		return $this === self::Menikah ? $isMarried : $wajib;
	}
}
