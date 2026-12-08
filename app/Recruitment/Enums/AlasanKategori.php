<?php

namespace App\Recruitment\Enums;

/** Values of mst_alasan.kategori: which dropdown a reason belongs to. */
enum AlasanKategori: string
{
	case Umum = 'umum';
	case Offering = 'offering';
	/** Why a person goes to the candidate pool (UAT 2026-11-30). */
	case Pool = 'pool';
	/** Why the recruiter rejects an applicant (UAT 2026-11-30). */
	case Reject = 'reject';
}
