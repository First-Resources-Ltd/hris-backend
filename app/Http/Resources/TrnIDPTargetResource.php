<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TrnIDPTargetResource extends JsonResource
{
	protected $nik_leader;
	protected $nama_leader;
	protected $nik_staff;
	protected $nama_staff;

	public function __construct($resource, $nik_leader, $nama_leader, $nik_staff, $nama_staff)
	{
		parent::__construct($resource);
		$this->nik_leader = $nik_leader;
		$this->nama_leader = $nama_leader;
		$this->nik_staff = $nik_staff;
		$this->nama_staff = $nama_staff;
	}

	public function toArray(Request $request)
	{
		return [
			"id" => (string)$this->id,
			"idp_id" => (string)$this->idp_id,
			"kode_kompetensi" => (string)$this->kode_kompetensi,
			"nama_kompetensi" => (string)$this->kompetensi ? $this->kompetensi->nama_kompetensi : "",
			"group_kompetensi" => (string)$this->kompetensi ? $this->kompetensi->group_kompetensi : "",
			"target" => (string)$this->target,
			"quantity" => (string)$this->quantity,
			"uom" => (string)$this->uom,
			"due_date" => (string)$this->due_date,
			"kode_development" => (string)$this->kode_development,
			"nama_development" => (string)$this->developmentType ? $this->developmentType->nama_development : "",
			"id_job_history_pic_posisi" => (string)($this->pic_job->id_riwayat_posisi ?? ""),
			"id_job_history_pic_tingkat_jabatan" => (string)($this->pic_job->id_riwayat_tingkat_jabatan ?? ""),
			"id_job_history_pic_tipe_karyawan" => (string)($this->pic_job->id_riwayat_tipe_karyawan ?? ""),
			"id_job_history_pic_detail_perusahaan" => (string)($this->pic_job->id_riwayat_detail_perusahaan ?? ""),
			"nik_leader" => $this->nik_leader,
			"nama_leader" => $this->nama_leader,
			"nik_staff" => $this->nik_staff,
			"nama_staff" => $this->nama_staff,
			"nik_pic" => (string)($this->pic_job->nik ?? ""),
			"jabatan_pic" => (string)($this->pic_job->nama_jabatan ?? ""),
			"nama_pic" => (string)($this->pic_job->nama ?? ""),
			"keterangan_target" => (string)$this->keterangan_target,
			"periode" => (string)$this->periode,
			"allow_mentor" => $this->allow_mentor == 1 ? true : false,
			"allow_mentee" => $this->allow_mentee == 1 ? true : false,
			"allow_pic" => $this->allow_pic == 1 ? true : false,
			"idp_actuals" => $this->idpactuals ? $this->idpactuals->map(fn($value) => new TrnIDPActualResource($value, $this->nik_leader, $this->nik_staff, $this->nik_pic)) : [],
		];
	}
}
