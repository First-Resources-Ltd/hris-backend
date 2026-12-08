<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\CnbComponent;

/**
 * The content of the Default Form Template: the forms of the brief (docs/brief/forms), bound to the columns they always filled.
 * Used once by the migration that creates the form tables. Shape per form: {nama, deskripsi, jenis_form, sections: [{judul,
 * deskripsi?, berulang, min_baris, max_baris, binding (group), tampilan, kolom, tampil_jika, fields: [{kode_field, label, tipe, wajib,
 * sistem, binding, sumber_opsi, lebar, tampil_jika, max_panjang, file_tipe, file_max_kb, options}]}]}.
 */
class DefaultRecruitmentForms
{
	public static function forms(): array
	{
		return [self::administration(), self::application(), self::cnb(), self::profile()];
	}

	/** A field bound to a catalog target; kode_field = the column (or the C&B component / document). */
	private static function bound(string $jenis, string $binding, array $extra = []): array
	{
		$target = RecruitmentFormCatalog::bindings($jenis)[$binding];
		// a C&B form line gets today's input type, repeats and nett/gross hint (spec 2026-11-18-cnb-form-from-template-design.md)
		$line = str_starts_with($binding, 'cnb_item.') ? \App\Recruitment\Enums\CnbComponent::tryFrom(substr($binding, strlen('cnb_item.'))) : null;
		$cnb = $line ? [
			'cnb_isian' => $line->isian(),
			'cnb_berulang' => $line->maxLines() > 1,
			'cnb_basis_default' => $line->defaultBasis(),
		] : [];

		return [
			...$cnb,
			'kode_field' => substr($binding, strpos($binding, '.') + 1),
			'label' => $target['label'],
			'tipe' => $target['tipe'],
			'wajib' => $target['sistem'],
			'sistem' => $target['sistem'],
			'binding' => $binding,
			'sumber_opsi' => $target['sumber_opsi'] ?? null,
			'lebar' => in_array($target['tipe'], ['textarea', 'file'], true) ? 'full' : 'half',
			'tampil_jika' => null,
			'max_panjang' => null,
			'file_tipe' => $target['tipe'] === 'file' ? 'pdf,jpg,jpeg,png' : null,
			'file_max_kb' => $target['tipe'] === 'file' ? 2048 : null,
			// a choice field with its own options in the catalog (detail.peran_usaha)
			'options' => $target['options'] ?? [],
			...(isset($target['placeholder']) ? ['placeholder' => $target['placeholder']] : []),
			...$extra,
		];
	}

		private static function section(string $judul, array $fields, array $extra = []): array
	{
		return [
			'judul' => $judul, 'deskripsi' => null, 'berulang' => false, 'min_baris' => null, 'max_baris' => null, 'binding' => null,
			'tampilan' => 'fields', 'kolom' => null, 'tampil_jika' => null, 'fields' => $fields, ...$extra,
		];
	}

	private static function repeat(string $judul, string $group, array $fields, int $min = 0, ?int $max = 10): array
	{
		return self::section($judul, $fields, ['berulang' => true, 'min_baris' => $min, 'max_baris' => $max, 'binding' => $group]);
	}

	private static function when(string $field, string $operator = '=', ?string $nilai = '1'): array
	{
		return ['tampil_jika' => ['field' => $field, 'operator' => $operator, 'nilai' => $nilai]];
	}

	private static function form(string $jenis, string $deskripsi, array $sections): array
	{
		return ['nama' => RecruitmentFormCatalog::kindLabel($jenis), 'deskripsi' => $deskripsi, 'jenis_form' => $jenis, 'sections' => $sections];
	}

	private static function profile(): array
	{
		$j = CandidateForm::ProfileForm->value;
		$b = fn(string $binding, array $extra = []) => self::bound($j, $binding, $extra);

		return self::form($j, 'Filled in with the application on the career site.', [
			self::section('Profile', [
				$b('applied.email'), $b('applied.no_hp'), $b('applied.nama_depan'), $b('applied.nama_belakang'),
				$b('applied.tanggal_lahir'), $b('applied.kode_domisili'), $b('applied.is_fresh_graduate'),
				$b('applied.pendidikan_terakhir'), $b('applied.tahun_pengalaman'),
				$b('applied.posisi_pengalaman', [...self::when('is_fresh_graduate', '!=', '1'), 'wajib' => true]),
				$b('applied.perusahaan_terakhir', [...self::when('is_fresh_graduate', '!=', '1'), 'wajib' => true]),
				$b('applied.cv', ['file_tipe' => 'pdf']),
			]),
		]);
	}

	private static function application(): array
	{
		$j = CandidateForm::ApplicationForm->value;
		$b = fn(string $binding, array $extra = []) => self::bound($j, $binding, $extra);
		$req = ['wajib' => true];

		return self::form($j, 'Filled in by the candidate in Portal 2.', [
			self::section('A. General Information', [
				$b('candidate.nama_depan'), $b('candidate.nama_belakang'), $b('detail.jenis_kelamin'), $b('detail.kewarganegaraan', $req),
				$b('detail.tempat_lahir'), $b('detail.tanggal_lahir'), $b('detail.kode_status_pernikahan'), $b('detail.alamat_saat_ini'),
				$b('detail.alamat_ktp_sama'), $b('detail.alamat_ktp', [...self::when('alamat_ktp_sama', '!=', '1'), 'wajib' => true]),
				$b('candidate.email'), $b('detail.no_identitas'), $b('detail.media_sosial'), $b('candidate.no_hp'),
				$b('detail.tinggi_badan'), $b('detail.berat_badan'), $b('detail.kode_agama'),
			]),
			self::repeat('B. Family Information', 'family', [
				$b('family.nama', $req), $b('family.kode_hubungan', $req), $b('family.jenis_kelamin'), $b('family.tanggal_lahir'),
				$b('family.pekerjaan'), $b('family.masih_hidup'), $b('family.kode_status_pernikahan'),
			], 1),
			self::section('C. Education Background (last education)', [
				$b('detail.jenjang'), $b('detail.kode_institusi_pendidikan', $req),
				$b('detail.fakultas'), $b('detail.pendidikan_tertinggi'),
				$b('detail.kode_jurusan_pendidikan'), $b('detail.tahun_mulai'), $b('detail.tahun_selesai'), $b('detail.ipk'),
			]),
			self::repeat('Training / Course / Certificate', 'training', [
				$b('training.subjek', $req), $b('training.penyelenggara'), $b('training.durasi'), $b('training.periode'),
			]),
			self::repeat('D. Job Experiences', 'job_experience', [
				$b('job_experience.nama_perusahaan', $req), $b('job_experience.tanggal_mulai', $req), $b('job_experience.tanggal_selesai'),
				$b('job_experience.lokasi_kerja'), $b('job_experience.posisi_terakhir', $req), $b('job_experience.posisi_dalam_struktur'),
				$b('job_experience.tanggung_jawab'), $b('job_experience.alasan_keluar'),
			]),
			// compensation is asked in the C&B form (UAT 2026-11-30)
			self::section('E. Others', [
				$b('detail.pernah_melamar', $req),
				$b('detail.keterangan_pernah_melamar', [...self::when('pernah_melamar'), 'wajib' => true]),
				$b('detail.punya_usaha_sampingan', $req),
				$b('detail.jenis_usaha', [...self::when('punya_usaha_sampingan'), 'wajib' => true]),
				$b('detail.lokasi_usaha', [...self::when('punya_usaha_sampingan'), 'wajib' => true]),
				$b('detail.skala_usaha', [...self::when('punya_usaha_sampingan'), 'wajib' => true]),
				$b('detail.peran_usaha', [...self::when('punya_usaha_sampingan'), 'wajib' => true]),
				$b('detail.peran_usaha_lainnya', [...self::when('peran_usaha', '=', 'lainnya'), 'wajib' => true]),
				$b('detail.punya_kerabat_di_perusahaan', $req),
				$b('detail.nama_kerabat', [...self::when('punya_kerabat_di_perusahaan'), 'wajib' => true]),
				$b('detail.kode_hubungan_kerabat', [...self::when('punya_kerabat_di_perusahaan'), 'wajib' => true]),
			]),
			self::repeat('References', 'reference', [
				$b('reference.nama', $req), $b('reference.kode_hubungan'), $b('reference.no_hp', $req), $b('reference.perusahaan'),
			], 0, 3),
			self::section('Emergency Contact (Family)', [
				$b('detail.darurat_nama', $req), $b('detail.darurat_kode_hubungan', $req), $b('detail.darurat_no_hp', $req),
				$b('detail.darurat_alamat'),
			]),
		]);
	}

	private static function cnb(): array
	{
		$j = CandidateForm::CnbForm->value;
		$b = fn(string $binding, array $extra = []) => self::bound($j, $binding, $extra);
		$sides = ['tampilan' => 'table', 'kolom' => [['kode' => 'current', 'label' => 'Current'], ['kode' => 'expected', 'label' => 'Expected']]];
		$lines = fn(string $section) => array_map(
			fn(CnbComponent $component) => $b('cnb_item.' . $component->value, ['lebar' => 'full']),
			array_values(array_filter(CnbComponent::cases(), fn(CnbComponent $component) => $component->section() === $section)),
		);

		return self::form($j, 'Filled in by the candidate; HR confirms it before the offer proposal.', [
			self::section('Candidate', [$b('cnb.posisi_saat_ini'), $b('cnb.perusahaan_saat_ini'), $b('cnb.kode_tipe_ptkp')]),
			self::section('A. Penghasilan Bulanan (Cash)', $lines('A'), $sides),
			self::section('B. Take Home Pay / Month (Nett)', [$b('cnb.thp', ['lebar' => 'full'])], $sides),
			self::section('C. Penghasilan Tahunan (Cash)', $lines('C'), $sides),
			self::section('D. Benefit (Non Cash)', $lines('D'), $sides),
		]);
	}

	private static function administration(): array
	{
		$j = CandidateForm::AdministrationForm->value;

		return self::form($j, 'Documents HR asks for; each request picks which of these the candidate uploads.', [
			self::section('Documents', array_map(
				fn(string $binding) => self::bound($j, $binding),
				array_keys(RecruitmentFormCatalog::bindings($j)),
			)),
		]);
	}
}
