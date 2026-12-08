<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrnTalentDevelopmentResource extends JsonResource
{
	/**
	 * Transform the resource into an array.
	 *
	 * @return array<string, mixed>
	 */
	public function toArray(Request $request): array
	{
		return [
			"id" => (string)$this->id,
			"id_job_history_leader_posisi" => (string)($this->leader_job->id_riwayat_posisi ?? ""),
			"id_job_history_leader_tingkat_jabatan" => (string)($this->leader_job->id_riwayat_tingkat_jabatan ?? ""),
			"id_job_history_leader_tipe_karyawan" => (string)($this->leader_job->id_riwayat_tipe_karyawan ?? ""),
			"id_job_history_leader_detail_perusahaan" => (string)($this->leader_job->id_riwayat_detail_perusahaan ?? ""),
			"nik_leader" => (string)($this->leader_job->nik ?? ""),
			"jabatan_leader" => (string)($this->leader_job->nama_jabatan ?? ""),
			"nama_leader" => (string)($this->leader_job->nama ?? ""),
			"id_job_history_staff_posisi" => (string)($this->staff_job->id_riwayat_posisi ?? ""),
			"id_job_history_staff_tingkat_jabatan" => (string)($this->staff_job->id_riwayat_tingkat_jabatan ?? ""),
			"id_job_history_staff_tipe_karyawan" => (string)($this->staff_job->id_riwayat_tipe_karyawan ?? ""),
			"id_job_history_staff_detail_perusahaan" => (string)($this->staff_job->id_riwayat_detail_perusahaan ?? ""),
			"nik_staff" => (string)($this->staff_job->nik ?? ""),
			"jabatan_staff" => (string)($this->staff_job->nama_jabatan ?? ""),
			"nama_staff" => (string)($this->staff_job->nama ?? ""),
			"deskripsi" => (string)$this->deskripsi ? $this->deskripsi : "",
			"penilaian" => $this->penilaian->map(function ($item) {
				return [
					"id" => (string)$item->id,
					"talent_development_id" => $item->talent_development_id,
					"nilai" => (string)$item->nilai,
					"deskripsi" => $item->deskripsi,
					"actual_date" => $item->actual_date,
					"creator_nik" => $item->creator_nik,
					"creator_name" => $item->creator_name,
					"creator_position" => $item->creator_position
				];
			}),
			"talent_development_targets" => $this->tdTargets ? $this->tdTargets->map(fn($value) => new TrnTalentDevelopmentTargetResource($value, (string)($this->leader_job->nik ?? ""), (string)($this->leader_job->nama ?? ""), (string)($this->staff_job->nik ?? ""), (string)($this->staff_job->nama ?? ""), $this->id)) : []
		];
	}
}
