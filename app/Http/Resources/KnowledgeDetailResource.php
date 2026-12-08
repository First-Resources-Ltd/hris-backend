<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

class KnowledgeDetailResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @param  \Illuminate\Http\Request  $request
	 * @return array
	 */
	public function toArray($request)
	{
		return [
			"id" => (int)!isset($this->id) ? 0 : (int)$this->id,
			"knowledge_id_01" => (string)$this->knowledge_id_01,
			"nik" => (string)$this->nik,
			"view" => (bool)$this->view == 1 ? true : false,
			"love" => (bool)$this->love == 1 ? true : false,
			"is_upload" => (bool)!isset($this->is_upload) ? true : (bool)$this->is_upload
		];
	}
}
