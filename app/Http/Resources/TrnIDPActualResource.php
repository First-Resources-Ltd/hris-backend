<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrnIDPActualResource extends JsonResource
{
	protected $nik_leader;
	protected $nik_staff;
	protected $nik_pic;

	public function __construct($resource, $nik_leader, $nik_staff, $nik_pic)
	{
		parent::__construct($resource);
		$this->nik_leader = $nik_leader;
		$this->nik_staff = $nik_staff;
		$this->nik_pic = $nik_pic;
	}

	public function toArray(Request $request): array
	{
		return [
			'id' => (string)$this->id,
			'idp_id' => $this->idpTarget ? (string)$this->idpTarget->idp_id : "",
			'idp_target_id' => (string)$this->idp_target_id,
			'actual_date' => (string)$this->actual_date,
			'keterangan_actual' => (string)$this->keterangan_actual,
			"nik_leader" => $this->nik_leader,
			"nik_staff" => $this->nik_staff,
			"nik_pic" => $this->nik_pic,
			"idp_actual_reviews" => $this->idpActualReviews ? $this->idpActualReviews->map(fn($value) => new TrnIDPActualReviewResource($value)) : [],
			'created_by' => $this->created_by ? $this->created_by : "",
			// sync sends photos through sync/idpPhoto, so paths are only returned when the files are loaded
			'file_actual' => $this->resource->relationLoaded('idpActualFiles') ? $this->idpActualFiles->pluck('file_path')->values() : [],
		];
	}
}
