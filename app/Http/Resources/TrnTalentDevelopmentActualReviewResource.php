<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrnTalentDevelopmentActualReviewResource extends JsonResource
{
	use ResolvesReviewer;

	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		[$creator_name, $creator_job_title] = $this->reviewer('created_nik');
		[$updater_name, $updater_job_title] = $this->reviewer('updated_nik');

		return [
			'id' => (string)$this->id,
			'talent_development_actual_id' => (string)$this->talent_development_actual_id,
			'people_comment' => (string)$this->people_comment,
			'review' => (string)$this->review,
			'last_ip_address' => (string)$this->last_ip_address,
			'creator_name' => $creator_name,
			'creator_job_title' => $creator_job_title,
			'created_at' => (string)$this->created_at,
			'updater_name' => $updater_name,
			'updater_job_title' => $updater_job_title,
			'updated_at' => (string)$this->updated_at,
		];
	}
}
