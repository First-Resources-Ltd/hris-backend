<?php

namespace App\Recruitment\Support;

use App\Recruitment\Enums\RecruitmentStatus;
use App\Recruitment\Models\TrnAppliedCandidateModel;
use App\Recruitment\Models\TrnCandidateDetailModel;
use App\Recruitment\Models\TrnCandidateModel;
use App\Recruitment\Models\TrnTalentPoolModel;
use Illuminate\Support\Facades\DB;

/**
 * One person is processed for one PTK at a time (the user's call, 2026-11-06): an applicant cannot be picked while the same person
 * is a candidate in process, or completed, for another application. Failed or withdrawn frees them. The person is recognised by
 * the KTP number when both sides have one, else by the email. An applicant has only an email; their KTP number is taken from
 * an earlier candidate with that email (or typed by HR when entering them by hand).
 */
class CandidateElsewhere
{
	/** The candidate holding this applicant's person, or null: {kode, nama, kode_talent_request, status_rekrutmen, recruiter}. */
	public static function of(TrnAppliedCandidateModel $applicant, ?string $noIdentitas = null): ?array
	{
		$email = trim((string) $applicant->email) === '' ? null : TrnTalentPoolModel::normaliseEmail($applicant->email);
		$ktp = TrnTalentPoolModel::normaliseIdentity($noIdentitas) ?? self::identityOfEmail($email);
		if ($email === null && $ktp === null) return null;

		$normalised = "UPPER(REPLACE(REPLACE(REPLACE(d.no_identitas, ' ', ''), '-', ''), '.', ''))";
		$row = DB::table((new TrnCandidateModel)->getTable() . ' as c')
			->leftJoin((new TrnCandidateDetailModel)->getTable() . ' as d', 'd.kode_candidate', '=', 'c.kode')
			->whereIn('c.status_rekrutmen', [RecruitmentStatus::InProcess->value, RecruitmentStatus::Completed->value])
			->where(fn($q) => $q->whereNull('c.kode_applied_candidate')->orWhere('c.kode_applied_candidate', '!=', $applicant->kode))
			->where(function ($q) use ($ktp, $email, $normalised) {
				// both have a KTP number: it alone decides
				if ($ktp !== null) $q->whereRaw("NULLIF(d.no_identitas, '') IS NOT NULL AND $normalised = ?", [$ktp]);
				// either side without one: the email
				if ($email !== null) {
					$q->orWhere(fn($q) => $q->whereRaw('LOWER(TRIM(c.email)) = ?', [$email])
						->when($ktp !== null, fn($q) => $q->whereRaw("NULLIF(d.no_identitas, '') IS NULL")));
				}
			})
			->orderByDesc('c.created_at')
			->first(['c.kode', 'c.nama_depan', 'c.nama_belakang', 'c.kode_talent_request', 'c.status_rekrutmen']);
		if (!$row) return null;

		$recruiter = TalentRequest::recruiterOf($row->kode_talent_request);

		return [
			'kode' => $row->kode,
			'nama' => trim("{$row->nama_depan} {$row->nama_belakang}"),
			'kode_talent_request' => $row->kode_talent_request,
			'status_rekrutmen' => $row->status_rekrutmen,
			'recruiter' => $recruiter === null ? null : ['nik' => $recruiter, 'nama' => ScreeningReview::names([$recruiter])[$recruiter] ?? null],
		];
	}

	/** The KTP number of the newest candidate with this email who has one, normalised. */
	private static function identityOfEmail(?string $email): ?string
	{
		if ($email === null) return null;
		$ktp = DB::table((new TrnCandidateModel)->getTable() . ' as c')
			->join((new TrnCandidateDetailModel)->getTable() . ' as d', 'd.kode_candidate', '=', 'c.kode')
			->whereRaw('LOWER(TRIM(c.email)) = ?', [$email])->whereRaw("NULLIF(d.no_identitas, '') IS NOT NULL")
			->orderByDesc('c.created_at')->value('d.no_identitas');

		return TrnTalentPoolModel::normaliseIdentity($ktp);
	}

	/** Serialises picks of one person: a MySQL named lock on the KTP number, else the email (released by release()). */
	public static function lock(TrnAppliedCandidateModel $applicant, ?string $noIdentitas): ?string
	{
		$email = trim((string) $applicant->email) === '' ? null : TrnTalentPoolModel::normaliseEmail($applicant->email);
		$key = TrnTalentPoolModel::normaliseIdentity($noIdentitas) ?? self::identityOfEmail($email) ?? $email;
		if ($key === null) return null;
		$name = 'pick:' . sha1($key);
		DB::select('SELECT GET_LOCK(?, 10) AS l', [$name]);

		return $name;
	}

	public static function release(?string $name): void
	{
		if ($name !== null) DB::select('SELECT RELEASE_LOCK(?) AS l', [$name]);
	}
}
