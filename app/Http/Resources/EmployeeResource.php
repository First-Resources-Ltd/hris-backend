<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			'id_job_history' => (int)($this->id_job_history ?? 0),
			'nik' => (string)$this->nik,
			'nama' => (string)ucwords(strtolower($this->nama)) ?? '',
			'email_pribadi' => (string)$this->email_pribadi ?? '',
			'email_kantor' => (string)$this->email_kantor ?? '',
			'jenis_kelamin' => (string)$this->jenis_kelamin ?? '',
			'tgl_lahir' => (string)$this->tgl_lahir ?? '',
			'tgl_resign' => (string)$this->tgl_resign ?? '',
			'tgl_bergabung' => (string)$this->tgl_bergabung ?? '',
			'nama_jabatan' => (string)$this->nama_jabatan ?? '',
			'nama_lokasi' => (string)$this->nama_lokasi ?? '',
			'kode_tingkat_jabatan' => (string)$this->kode_tingkat_jabatan ?? '',
			'path' => (string)$this->photo_url ?? '',
			'has_photo' => (bool)$this->has_photo ? true : false,
			'allow_access' => (bool)$this->is_team == 1 ? true : false
		];
	}
}
