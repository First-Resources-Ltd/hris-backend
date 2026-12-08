<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrnTalentDevelopmentActualResource extends JsonResource
{
	protected $nikLeader;
	protected $namaLeader;
	protected $nikStaff;
	protected $namaStaff;
	protected $talentDevelopmentId;

	public function __construct($resource, $nikLeader, $namaLeader, $nikStaff, $namaStaff, $td_id)
	{
		parent::__construct($resource);
		$this->nikLeader = $nikLeader;
		$this->namaLeader = $namaLeader;
		$this->nikStaff = $nikStaff;
		$this->namaStaff = $namaStaff;
		$this->talentDevelopmentId = $td_id;
	}

	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			'id' => (string)$this->id,
			'talent_development_id' => $this->talentDevelopmentId,
			'talent_development_target_id' => (string)$this->talent_development_target_id,
			"nik_leader" => (string)$this->nikLeader ? $this->nikLeader : "",
			"nama_leader" => (string)$this->namaLeader ? $this->namaLeader : "",
			"nik_staff" => (string)$this->nikStaff ? $this->nikStaff : "",
			"nama_staff" => (string)$this->namaStaff ? $this->namaStaff : "",
			'actual_date' => (string)$this->actual_date,
			'deskripsi' => (string)$this->deskripsi,
			"talent_development_actual_reviews" => $this->tdActualReviews ? $this->tdActualReviews->map(fn($value) => new TrnTalentDevelopmentActualReviewResource($value)) : [],
			// sync sends photos through sync/talentDevelopmentPhoto, so paths are only returned when the files are loaded
			'talent_development_actual_files' => $this->resource->relationLoaded('tdActualFiles') ? $this->tdActualFiles->pluck('file_path')->values() : [],
			'created_by' => $this->created_by ? $this->created_by : "",
		];
	}
}
