<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\CandidateForm;
use App\Recruitment\Enums\CnbComponent;
use App\Recruitment\Enums\CnbType;
use App\Recruitment\Enums\RecruitmentStep;

/**
 * What the form builder may use (GET /recruitment-form-templates/catalog): the field types, the option lists a select can read, and
 * per kind of form (jenis_form, App\Recruitment\Enums\CandidateForm) the system columns a field can be bound to. The forms themselves live in
 * mst_recruitment_form*; only this list of binding targets is code, because each target is a column some later step reads
 * (onboarding, offering, the transfer to HRIS). A form with no jenis_form is a custom form: its answers are only stored.
 *
 * A binding is "<group>.<column>". Bindings of a repeatable group (family, training, ...) belong in a repeatable section bound to
 * that group. A system binding (sistem) is one a later step needs: its field cannot be removed, deactivated or made optional.
 */
class RecruitmentFormCatalog
{
	public const FIELD_TYPES = [
		'text' => 'Text', 'textarea' => 'Long text', 'number' => 'Number', 'currency' => 'Amount (Rp)',
		'currency_basis' => 'Amount (Rp) + Nett/Gross', 'date' => 'Date', 'email' => 'Email', 'phone' => 'Phone',
		'select' => 'Dropdown', 'radio' => 'Radio', 'checkbox' => 'Checkbox (multiple)', 'yes_no' => 'Yes / No', 'file' => 'File upload',
	];

	/** Types that pick from options (manual or sumber_opsi). */
	public const CHOICE_TYPES = ['select', 'radio', 'checkbox'];

	/** Lists a choice field can read instead of manual options (served to the portal by the masters endpoints). */
	public const OPTION_SOURCES = [
		'jenis_kelamin' => 'Sex', 'jenjang' => 'Education level', 'agama' => 'Religion', 'status_pernikahan' => 'Marital status',
		'negara' => 'Country', 'provinsi' => 'Province', 'kota' => 'City', 'kecamatan' => 'Kecamatan', 'hubungan' => 'Relationship',
		'institusi' => 'Education institution', 'jurusan' => 'Major', 'tipe_ptkp' => 'Tax status (PTKP)', 'posisi' => 'Position',
	];

	public const CONDITION_OPERATORS = ['=' => 'equals', '!=' => 'not equals', 'filled' => 'is filled'];

	/** Where each kind is filled in: Portal 1 = with the application, Portal 2 = after the candidate logs in. */
	public const FILLED_IN = ['portal_1' => 'Portal 1 (application)', 'portal_2' => 'Portal 2 (candidate login)'];

	/** Repeatable groups: a section bound to one is repeatable and its fields use the group's bindings. */
	public const GROUPS = [
		'family' => 'Family members', 'training' => 'Trainings / certificates', 'job_experience' => 'Job experiences', 'reference' => 'References',
	];

	public static function filledIn(?string $jenis): string
	{
		return $jenis === CandidateForm::ProfileForm->value ? 'portal_1' : 'portal_2';
	}

	/** Steps a kind of form may sit on by default (null = any); a form can narrow it further. The C&B form may sit on any step. */
	public static function allowedSteps(?string $jenis): ?array
	{
		return null;
	}

	/**
	 * The binding targets of one kind: [binding => ['label', 'tipe', 'sistem', 'group'?, 'sumber_opsi'?]]. A custom form (null) has
	 * none.
	 */
	public static function bindings(?string $jenis): array
	{
		return match ($jenis) {
			CandidateForm::ProfileForm->value => self::profile(),
			CandidateForm::ApplicationForm->value => self::application(),
			CandidateForm::CnbForm->value => self::cnb(),
			CandidateForm::AdministrationForm->value => self::documents(),
			default => [],
		};
	}

	/** Bindings every form of this kind must keep (system fields). */
	public static function systemBindings(?string $jenis): array
	{
		return array_keys(array_filter(self::bindings($jenis), fn($target) => $target['sistem']));
	}

	/** The whole catalog for the builder. */
	public static function all(): array
	{
		$kinds = [];
		foreach (CandidateForm::cases() as $kind) {
			$targets = [];
			foreach (self::bindings($kind->value) as $binding => $target) $targets[] = ['binding' => $binding, ...$target];
			$kinds[] = [
				'jenis_form' => $kind->value,
				'nama' => self::kindLabel($kind->value),
				'diisi_di' => self::filledIn($kind->value),
				'tahapan_diizinkan' => self::allowedSteps($kind->value),
				'bindings' => $targets,
			];
		}

		return [
			'field_types' => self::pairs(self::FIELD_TYPES),
			'choice_types' => self::CHOICE_TYPES,
			'option_sources' => self::pairs(self::OPTION_SOURCES),
			'condition_operators' => self::pairs(self::CONDITION_OPERATORS),
			'filled_in' => self::pairs(self::FILLED_IN),
			'groups' => self::pairs(self::GROUPS),
			'steps' => array_map(fn(RecruitmentStep $step) => $step->value, RecruitmentStep::templateSteps()),
			'jenis_form' => $kinds,
		];
	}

	public static function kindLabel(?string $jenis): string
	{
		return match ($jenis) {
			CandidateForm::ProfileForm->value => 'Profile Form',
			CandidateForm::ApplicationForm->value => 'Application Form',
			CandidateForm::CnbForm->value => 'C&B Form',
			CandidateForm::AdministrationForm->value => 'Administration Form',
			default => 'Custom form',
		};
	}

	private static function pairs(array $map): array
	{
		return array_map(fn($kode, $nama) => ['kode' => $kode, 'nama' => $nama], array_keys($map), $map);
	}

	private static function t(string $label, string $tipe, bool $sistem = false, array $extra = []): array
	{
		return ['label' => $label, 'tipe' => $tipe, 'sistem' => $sistem, ...$extra];
	}

	// trn_applied_candidate, filled with the application (POST /apply)
	private static function profile(): array
	{
		return [
			'applied.email' => self::t('Email', 'email', true),
			'applied.no_hp' => self::t('Phone number', 'phone', true),
			'applied.nama_depan' => self::t('First name', 'text', true),
			'applied.nama_belakang' => self::t('Last name', 'text'),
			'applied.tanggal_lahir' => self::t('Birth date', 'date', true),
			'applied.kode_domisili' => self::t('Domicile', 'select', true, ['sumber_opsi' => 'provinsi']),
			'applied.is_fresh_graduate' => self::t('Fresh graduate', 'yes_no'),
			'applied.pendidikan_terakhir' => self::t('Last education', 'select', true, ['sumber_opsi' => 'jenjang']),
			'applied.tahun_pengalaman' => self::t('Years of experience', 'number', true),
			'applied.posisi_pengalaman' => self::t('Last position', 'text'),
			'applied.perusahaan_terakhir' => self::t('Last company', 'text'),
			'applied.cv' => self::t('Curriculum vitae', 'file', true),
		];
	}

	// trn_candidate + trn_candidate_detail: the candidate's data, also what onboarding sends to HRIS
	private static function personal(): array
	{
		return [
			'candidate.nama_depan' => self::t('First name', 'text', true),
			'candidate.nama_belakang' => self::t('Last name', 'text'),
			'candidate.email' => self::t('Email', 'email', true),
			'candidate.no_hp' => self::t('Phone number', 'phone', true),
			'candidate.kode_domisili' => self::t('Domicile', 'select', false, ['sumber_opsi' => 'provinsi']),
			'candidate.cv' => self::t('Curriculum vitae', 'file'),
			'detail.jenis_kelamin' => self::t('Sex', 'radio', true, ['sumber_opsi' => 'jenis_kelamin']),
			'detail.kewarganegaraan' => self::t('Nationality', 'select', false, ['sumber_opsi' => 'negara']),
			'detail.tempat_lahir' => self::t('Place of birth', 'select', true, ['sumber_opsi' => 'kota']),
			'detail.tanggal_lahir' => self::t('Date of birth', 'date', true),
			'detail.kode_status_pernikahan' => self::t('Marital status', 'select', true, ['sumber_opsi' => 'status_pernikahan']),
			'detail.kode_agama' => self::t('Religion', 'select', true, ['sumber_opsi' => 'agama']),
			'detail.alamat_saat_ini' => self::t('Current address', 'textarea', true),
			'detail.kode_kecamatan_saat_ini' => self::t('Current address – kecamatan', 'select', false, ['sumber_opsi' => 'kecamatan']),
			'detail.kode_kota_saat_ini' => self::t('Current address – city / regency', 'select', false, ['sumber_opsi' => 'kota']),
			'detail.kode_provinsi_saat_ini' => self::t('Current address – province', 'select', false, ['sumber_opsi' => 'provinsi']),
			'detail.kode_pos_saat_ini' => self::t('Current address – postal code', 'text', false, ['max_panjang' => 10]),
			'detail.kode_negara_saat_ini' => self::t('Current address – country', 'select', false, ['sumber_opsi' => 'negara']),
			'detail.alamat_ktp_sama' => self::t('KTP address is the same', 'yes_no'),
			'detail.alamat_ktp' => self::t('KTP address', 'textarea'),
			'detail.kode_kecamatan_ktp' => self::t('KTP address – kecamatan', 'select', false, ['sumber_opsi' => 'kecamatan']),
			'detail.kode_kota_ktp' => self::t('KTP address – city / regency', 'select', false, ['sumber_opsi' => 'kota']),
			'detail.kode_provinsi_ktp' => self::t('KTP address – province', 'select', false, ['sumber_opsi' => 'provinsi']),
			'detail.kode_pos_ktp' => self::t('KTP address – postal code', 'text', false, ['max_panjang' => 10]),
			'detail.kode_negara_ktp' => self::t('KTP address – country', 'select', false, ['sumber_opsi' => 'negara']),
			'detail.no_identitas' => self::t('ID number (KTP)', 'text', true),
			'detail.media_sosial' => self::t('Social media', 'text'),
			'detail.tinggi_badan' => self::t('Height (cm)', 'number'),
			'detail.berat_badan' => self::t('Weight (kg)', 'number'),
			'detail.jenjang' => self::t('Education level', 'select', true, ['sumber_opsi' => 'jenjang']),
			'detail.kode_institusi_pendidikan' => self::t('Institution', 'select', false, ['sumber_opsi' => 'institusi']),
			'detail.kode_jurusan_pendidikan' => self::t('Major', 'select', false, ['sumber_opsi' => 'jurusan']),
			'detail.fakultas' => self::t('Faculty', 'text', false, ['max_panjang' => 100]),
			'detail.pendidikan_tertinggi' => self::t('Highest education', 'yes_no'),
			'detail.tahun_mulai' => self::t('Start year', 'number'),
			'detail.tahun_selesai' => self::t('Finish year', 'number'),
			'detail.ipk' => self::t('GPA', 'number'),
		];
	}

	private static function jobExperience(): array
	{
		$group = ['group' => 'job_experience'];

		return [
			'job_experience.nama_perusahaan' => self::t('Company name', 'text', false, $group),
			'job_experience.tanggal_mulai' => self::t('Start', 'date', false, $group),
			'job_experience.tanggal_selesai' => self::t('Finish (empty = still working)', 'date', false, $group),
			'job_experience.lokasi_kerja' => self::t('Work location', 'text', false, $group),
			'job_experience.posisi_terakhir' => self::t('Last position', 'text', false, $group),
			'job_experience.posisi_dalam_struktur' => self::t('Position in organization structure', 'text', false, $group),
			'job_experience.tanggung_jawab' => self::t('Responsibilities', 'textarea', false, $group),
			'job_experience.alasan_keluar' => self::t('Reason for leaving', 'text', false, $group),
		];
	}

	private static function application(): array
	{
		$family = ['group' => 'family'];
		$training = ['group' => 'training'];
		$reference = ['group' => 'reference'];

		return [
			...self::personal(),
			'family.nama' => self::t('Name', 'text', false, $family),
			'family.kode_hubungan' => self::t('Relation', 'select', false, [...$family, 'sumber_opsi' => 'hubungan']),
			'family.jenis_kelamin' => self::t('Sex', 'radio', false, [...$family, 'sumber_opsi' => 'jenis_kelamin']),
			'family.tanggal_lahir' => self::t('Date of birth', 'date', false, $family),
			'family.pekerjaan' => self::t('Occupation', 'text', false, $family),
			'family.masih_hidup' => self::t('Still alive', 'yes_no', false, $family),
			'family.kode_status_pernikahan' => self::t('Marital status', 'select', false, [...$family, 'sumber_opsi' => 'status_pernikahan']),
			'training.subjek' => self::t('Training subject', 'text', false, $training),
			'training.penyelenggara' => self::t('Provider', 'text', false, $training),
			'training.durasi' => self::t('Duration', 'text', false, $training),
			'training.periode' => self::t('Period', 'text', false, $training),
			...self::jobExperience(),
			'detail.pernah_melamar' => self::t('Have you ever applied?', 'yes_no'),
			'detail.keterangan_pernah_melamar' => self::t('When and which position', 'text'),
			'detail.punya_usaha_sampingan' => self::t('Do you have a business or other business activity outside work (incl. land, plantations)?', 'yes_no'),
			'detail.keterangan_usaha_sampingan' => self::t('Explain the side job or business (old answer)', 'text'),
			'detail.jenis_usaha' => self::t('Kind of business / ownership', 'text', false, ['max_panjang' => 150]),
			'detail.lokasi_usaha' => self::t('Location of the business / land', 'text', false, ['max_panjang' => 255]),
			'detail.skala_usaha' => self::t('Land size / business scale', 'text', false, ['max_panjang' => 100, 'placeholder' => 'Ha / m² / unit']),
			'detail.peran_usaha' => self::t('Your role', 'radio', false, ['options' => [
				['nilai' => 'pemilik', 'label' => 'Owner'], ['nilai' => 'pengelola', 'label' => 'Manager'],
				['nilai' => 'mitra', 'label' => 'Partner'], ['nilai' => 'lainnya', 'label' => 'Other'],
			]]),
			'detail.peran_usaha_lainnya' => self::t('Other role', 'text', false, ['max_panjang' => 100]),
			'detail.punya_kerabat_di_perusahaan' => self::t('Have relatives/friends in our company?', 'yes_no'),
			'detail.nama_kerabat' => self::t('Relative/friend name', 'text'),
			'detail.kode_hubungan_kerabat' => self::t('Relationship with them', 'select', false, ['sumber_opsi' => 'hubungan']),
			'reference.nama' => self::t('Name', 'text', false, $reference),
			'reference.kode_hubungan' => self::t('Relation', 'select', false, [...$reference, 'sumber_opsi' => 'hubungan']),
			'reference.no_hp' => self::t('Contact number', 'phone', false, $reference),
			'reference.perusahaan' => self::t('Company', 'text', false, $reference),
			'detail.darurat_nama' => self::t('Emergency contact name', 'text'),
			'detail.darurat_kode_hubungan' => self::t('Emergency contact relation', 'select', false, ['sumber_opsi' => 'hubungan']),
			'detail.darurat_no_hp' => self::t('Emergency contact number', 'phone'),
			'detail.darurat_alamat' => self::t('Emergency contact address', 'textarea'),
		];
	}

	// trn_candidate_cnb (header) and trn_candidate_cnb_item (one line per component, current and expected = the table columns)
	private static function cnb(): array
	{
		$targets = [
			'cnb.posisi_saat_ini' => self::t('Current position', 'text'),
			'cnb.perusahaan_saat_ini' => self::t('Current company name', 'text'),
			'cnb.kode_tipe_ptkp' => self::t('Tax status', 'select', true, ['sumber_opsi' => 'tipe_ptkp']),
			'cnb.thp' => self::t('Take home pay / month (Nett)', 'currency', true),
		];
		foreach (CnbComponent::cases() as $component) {
			$tipe = match ($component->type()) {
				CnbType::Amount => 'currency_basis',
				CnbType::YaTidak => 'yes_no',
				CnbType::Hari => 'number',
				CnbType::Teks => 'text',
			};
			$targets['cnb_item.' . $component->value] = self::t(self::cnbLabel($component), $tipe, $component === CnbComponent::GajiPokok);
		}

		return $targets;
	}

	public static function cnbLabel(CnbComponent $component): string
	{
		return match ($component) {
			CnbComponent::GajiPokok => 'Gaji Pokok',
			CnbComponent::TunjanganKinerjaJabatan => 'Tunjangan Kinerja/Jabatan',
			CnbComponent::TunjanganMakan => 'Tunjangan Makan',
			CnbComponent::TunjanganTransportasi => 'Tunjangan Transportasi',
			CnbComponent::TunjanganKomunikasi => 'Tunjangan Komunikasi/Pulsa',
			CnbComponent::TunjanganPajak => 'Tunjangan Pajak',
			CnbComponent::Lembur => 'Lembur',
			CnbComponent::TunjanganLainnya => 'Tunjangan Lainnya',
			CnbComponent::Thr => 'THR',
			CnbComponent::Bonus => 'Bonus',
			CnbComponent::BantuanPerjalananCuti => 'Bantuan Perjalanan Cuti/Tiket',
			CnbComponent::TunjanganCuti => 'Tunjangan Cuti',
			CnbComponent::TunjanganTahunanLainnya => 'Tunjangan Tahunan Lainnya',
			CnbComponent::BpjsKetenagakerjaan => 'BPJS Ketenagakerjaan',
			CnbComponent::BpjsKesehatan => 'BPJS Kesehatan',
			CnbComponent::MedicalRawatJalan => 'Medical Rawat Jalan (Plafon/Tahun)',
			CnbComponent::RawatInapTarifKamar => 'Rawat Inap - Tarif Kamar/Hari',
			CnbComponent::RawatInapBatasKlaim => 'Rawat Inap - Batas Klaim 1 Tahun',
			CnbComponent::Asuransi => 'Asuransi',
			CnbComponent::HariCuti => 'Hari Cuti',
			CnbComponent::KendaraanOperasional => 'Kendaraan Operasional',
			CnbComponent::CarOwnershipProgram => 'Car Ownership Program',
			CnbComponent::BenefitLainnya => 'Benefit Lainnya',
		};
	}

	// one upload per document of mst_dokumen (HR still picks which ones a request asks for)
	private static function documents(): array
	{
		$targets = [];
		foreach (\App\Recruitment\Models\MstDokumenModel::orderBy('kode')->get(['kode', 'nama']) as $dokumen) {
			$targets['document.' . $dokumen->kode] = self::t($dokumen->nama, 'file');
		}

		return $targets;
	}
}
