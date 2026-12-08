<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrnTalentDevelopmentTargetResource extends JsonResource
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
			"id" => (string)$this->id,
			"talent_development_id" => (string)$this->talent_development_id,
			"nik_leader" => (string)$this->nikLeader ? $this->nikLeader : "",
			"nama_leader" => (string)$this->namaLeader ? $this->namaLeader : "",
			"nik_staff" => (string)$this->nikStaff ? $this->nikStaff : "",
			"nama_staff" => (string)$this->namaStaff ? $this->namaStaff : "",
			"target" => (string)$this->target,
			"due_date" => (string)$this->due_date,
			"deskripsi" => (string)$this->deskripsi,
			"periode" => (string)$this->periode,
			"talent_development_actuals" => $this->tdActuals ? $this->tdActuals->map(fn($value) => new TrnTalentDevelopmentActualResource($value, $this->nikLeader, $this->namaLeader, $this->nikStaff, $this->namaStaff, $this->talentDevelopmentId)) : [],
		];
	}
}
