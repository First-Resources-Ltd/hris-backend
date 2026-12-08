<?php

namespace App\Recruitment\Support;

use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateDetailModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Support\Facades\DB;

/**
 * "Is this person new, already known, or blacklisted?" by KTP number + birth date (and the email when given), for HR
 * before entering someone by hand. The KTP number and the birth date are only on record once the person is a candidate
 * (trn_candidate_detail) or was released to the talent pool; an applicant has an email and nothing else, so applicants
 * only match by email. The answer never contains the KTP number or the birth date.
 */
class CandidateIdentity
{
	/** @return array{status: string, candidate?: array, reason?: ?string} */
	public static function check(?string $email, string $noIdentitas, string $tanggalLahir): array
	{
		$noIdentitas = TrnTalentPoolModel::normaliseIdentity($noIdentitas);
		$email = $email === null || trim($email) === '' ? null : TrnTalentPoolModel::normaliseEmail($email);

		// a. blacklisted: any blacklisted pool row of this person (the newest one answers)
		$blacklisted = TrnTalentPoolModel::ofPerson($email, $noIdentitas, $tanggalLahir)
			->whereNotNull('blacklisted_at')->with('alasan')->orderByDesc('created_at')->first();
		if ($blacklisted) {
			return ['status' => 'blacklisted',
				'candidate' => collect(self::summary($blacklisted->only(['id', 'nama', 'email', 'talent_request_id', 'created_at']), 'talent_pool'))->except('created_at')->all(),
				'reason' => $blacklisted->alasan?->nama];
		}

		// b. exists: a candidate whose detail has the same pair, a released (not blacklisted) pool row, an applicant with the email
		$matches = collect();

		$detail = (new TrnCandidateDetailModel)->getTable();
		$candidate = (new TrnCandidateModel)->getTable();
		DB::table("$detail as d")->join("$candidate as c", 'c.kode', '=', 'd.kode_candidate')
			->whereRaw("REPLACE(REPLACE(REPLACE(d.no_identitas, ' ', ''), '-', ''), '.', '') = ?", [$noIdentitas])
			->where('d.tanggal_lahir', $tanggalLahir)
			->get(['c.kode', 'c.nama_depan', 'c.nama_belakang', 'c.email', 'c.kode_talent_request', 'c.created_at'])
			->each(fn($row) => $matches->push(self::summary([
				'id' => $row->kode, 'nama' => trim("{$row->nama_depan} {$row->nama_belakang}"), 'email' => $row->email,
				'talent_request_id' => $row->kode_talent_request, 'created_at' => $row->created_at,
			], 'candidate')));

		TrnTalentPoolModel::ofPerson($email, $noIdentitas, $tanggalLahir)->whereNull('blacklisted_at')->get()
			->each(fn($row) => $matches->push(self::summary($row->only(['id', 'nama', 'email', 'talent_request_id', 'created_at']), 'talent_pool')));

		if ($email !== null) {
			DB::table((new TrnAppliedCandidateModel)->getTable())->where('email', $email)
				->get(['kode', 'nama_depan', 'nama_belakang', 'email', 'kode_talent_request', 'created_at'])
				->each(fn($row) => $matches->push(self::summary([
					'id' => $row->kode, 'nama' => trim("{$row->nama_depan} {$row->nama_belakang}"), 'email' => $row->email,
					'talent_request_id' => $row->kode_talent_request, 'created_at' => $row->created_at,
				], 'applicant')));
		}

		$newest = $matches->sortByDesc('created_at')->first();

		// c. otherwise new
		return $newest ? ['status' => 'exists', 'candidate' => collect($newest)->except('created_at')->all()] : ['status' => 'new'];
	}

	/** The short description of a match; created_at is only there to pick the newest and is dropped afterwards. */
	private static function summary(array $row, string $source): array
	{
		return [
			'source' => $source,
			'kode' => $row['id'],
			'nama' => $row['nama'],
			'email' => $row['email'],
			'kode_talent_request' => $row['talent_request_id'],
			'created_at' => (string) ($row['created_at'] ?? ''),
		];
	}
}
