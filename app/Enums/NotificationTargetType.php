<?php

namespace App\Enums;

/**
 * notification_target.target_type: a group of employees a notification can go to. A new group is a new case here plus its
 * column() and master(); the table does not change. Every group reads the employee's current data (App\Services\NotificationService).
 */
enum NotificationTargetType: string
{
	/** every active employee, stored for a target without any condition ({} in the request) */
	case All = 'all';
	case Nik = 'nik';
	/** every subordinate of this nik, any depth (not the superior themselves) */
	case Superior = 'superior';
	case Perusahaan = 'perusahaan';
	case GrupBisnis = 'grup_bisnis';
	/** mst_department.kode in every lokasi, not its sub departments */
	case Department = 'department';
	case Posisi = 'posisi';
	case TingkatJabatan = 'tingkat_jabatan';
	case GrupTingkatJabatan = 'grup_tingkat_jabatan';
	case TipeKaryawan = 'tipe_karyawan';
	case Lokasi = 'lokasi';
	case LokasiGrup = 'lokasi_grup';
	case TipeLokasi = 'tipe_lokasi';
	case Kota = 'kota';
	case Provinsi = 'provinsi';
	case Negara = 'negara';

	/** The column of NotificationService's employee query holding this group's code; null for All and Superior. */
	public function column(): ?string
	{
		return match ($this) {
			self::All, self::Superior => null,
			self::Nik => 'bio.nik',
			self::Perusahaan => 'dp.kode_perusahaan',
			self::GrupBisnis => 'per.kode_grup_bisnis',
			self::Department => 'td.kode_department',
			self::Posisi => 'tp.kode_posisi',
			self::TingkatJabatan => 'rtj.kode_tingkat_jabatan',
			self::GrupTingkatJabatan => 'tj.kode_grup_tingkat_jabatan',
			self::TipeKaryawan => 'rtk.kode_tipe_karyawan',
			self::Lokasi => 'td.kode_lokasi',
			self::LokasiGrup => 'lok.kode_lokasi_grup',
			self::TipeLokasi => 'lok.kode_tipe_lokasi',
			self::Kota => 'lok.kode_kota',
			self::Provinsi => 'kota.kode_provinsi',
			self::Negara => 'prov.kode_negara',
		};
	}

	/** [table in hr master, key column] a value of this group must exist in; null for All. */
	public function master(): ?array
	{
		return match ($this) {
			self::All => null,
			self::Nik, self::Superior => ['mst_biodata', 'nik'],
			self::Perusahaan => ['mst_perusahaan', 'kode'],
			self::GrupBisnis => ['mst_grup_bisnis', 'kode'],
			self::Department => ['mst_department', 'kode'],
			self::Posisi => ['mst_posisi', 'kode'],
			self::TingkatJabatan => ['mst_tingkat_jabatan', 'kode'],
			self::GrupTingkatJabatan => ['mst_grup_tingkat_jabatan', 'kode'],
			self::TipeKaryawan => ['mst_tipe_karyawan', 'kode'],
			self::Lokasi => ['mst_lokasi', 'kode'],
			self::LokasiGrup => ['mst_lokasi_grup', 'kode'],
			self::TipeLokasi => ['mst_tipe_lokasi', 'kode'],
			self::Kota => ['mst_kota', 'kode'],
			self::Provinsi => ['mst_provinsi', 'kode'],
			self::Negara => ['mst_negara', 'kode'],
		};
	}
}
