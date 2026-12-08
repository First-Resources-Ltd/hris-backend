<?php

namespace App\Recruitment\Http\Requests;

use App\Recruitment\Enums\AlasanKategori;
use App\Recruitment\Models\TrnCnbProposalModel;
use Illuminate\Validation\Rule;

/**
 * {jawaban: setuju|nego|tolak, catatan?, kode_alasan?, tanggal_bergabung?} — the candidate's answer to the approved C&B proposal, taken
 * by payroll by phone. Nego needs a note (what the candidate asks for); Tolak needs an active offering reason; Setuju needs the join date
 * agreed on the call (UAT 2026-12-02: picked here, no longer on the C&B proposal header).
 */
class CnbAnswerRequest extends ApiRequest
{
	protected string $label = 'Candidate answer';

	public function rules(): array
	{
		return [
			'jawaban' => ['required', Rule::in([TrnCnbProposalModel::JAWABAN_SETUJU, TrnCnbProposalModel::JAWABAN_NEGO, TrnCnbProposalModel::JAWABAN_TOLAK])],
			'catatan' => ['nullable', 'string', 'max:2000', 'required_if:jawaban,' . TrnCnbProposalModel::JAWABAN_NEGO],
			'kode_alasan' => ['nullable', 'string', 'required_if:jawaban,' . TrnCnbProposalModel::JAWABAN_TOLAK,
				Rule::exists('talent_recruitment.mst_alasan', 'kode')->where('aktif', 1)->where('kategori', AlasanKategori::Offering->value)],
			'tanggal_bergabung' => ['nullable', 'date_format:Y-m-d', 'required_if:jawaban,' . TrnCnbProposalModel::JAWABAN_SETUJU,
				'after_or_equal:' . now(resolve('app_timezone'))->toDateString()],
		];
	}

	public function messages(): array
	{
		return [
			'tanggal_bergabung.required_if' => 'Pick the join date the candidate agreed to.',
			'tanggal_bergabung.after_or_equal' => 'The join date cannot be before today.',
			'catatan.required_if' => 'Write what the candidate asks for.',
			'kode_alasan.required_if' => 'Pick the reason the candidate declined.',
			'kode_alasan.exists' => 'The reason must be an active offering reason.',
		];
	}

	public function after(): array
	{
		return [$this->reasonNoteRule()];
	}
}
