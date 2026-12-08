<?php

namespace App\Recruitment\Enums;

/** Values of trn_candidate_detail.jenis_kelamin (same codes as hr_master mst_biodata). */
enum Gender: string
{
	case LakiLaki = 'L';
	case Perempuan = 'P';
}
