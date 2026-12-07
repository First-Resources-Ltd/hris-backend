<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoginResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'nik' => (String) $this->nik,
            'username' => (String) $this->username,
            'nama' => (String) ucwords(strtolower($this->nama)),
            'email' => (String) $this->email,
            'tgl_bergabung' => (String) $this->tgl_bergabung ?? '',
            'notification_id' => (String) $this->notification_id_care,

            'kode_group_perusahaan' => (String) $this->kode_group_perusahaan,
            'kode_wilayah_perusahaan' => (String) $this->kode_wilayah_perusahaan,
            'kode_perusahaan' => (String) $this->kode_perusahaan,
            'nama_perusahaan' => (String) $this->nama_perusahaan,
            'group_organisasi' => (String) $this->group_organisasi,
            'kode_jabatan' => (String) $this->kode_jabatan,
            'nama_jabatan' => (String) $this->nama_jabatan,
            'kode_tingkat_jabatan' => (String) $this->kode_tingkat_jabatan,
            'nama_tingkat_jabatan' => (String) $this->nama_tingkat_jabatan,
            'kode_lokasi' => (String) $this->kode_lokasi,
            'nama_lokasi' => (String) $this->nama_lokasi,
        ];
    }
}
