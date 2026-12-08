<?php

namespace App\Http\Resources;

/**
 * The talent_development review tables only keep created_by/updated_by (nik), while informance stored
 * creator_name/creator_job_title/updater_* as columns. The name and job title are read from the
 * eager loaded created_nik/updated_nik relation (load '<relation>.riwayat_posisi.trn_posisi.posisi'
 * for the job title). Returns ['', ''] when the relation is not loaded so the sync payload stays unchanged.
 */
trait ResolvesReviewer
{
	protected function reviewer(string $relation): array
	{
		if (!$this->resource->relationLoaded($relation) || !$this->resource->$relation) {
			return ['', ''];
		}

		$biodata = $this->resource->$relation;
		$job_title = $biodata->relationLoaded('riwayat_posisi')
			? $biodata->riwayat_posisi?->trn_posisi?->posisi?->nama
			: null;

		return [(string)$biodata->nama, (string)$job_title];
	}
}
