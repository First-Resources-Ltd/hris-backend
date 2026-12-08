<?php

namespace App\Recruitment\Models;

/**
 * Table trn_interview_form_review in the talent_recruitment database: every approve / reject of a user interview form by its
 * reviewer (the reason is required on a reject), kept as the history of the review (the current state is on the form filler's
 * trn_interview_interviewer row).
 */
class TrnInterviewFormReviewModel extends ParentModel
{
	public const UPDATED_AT = null;

	protected $fillable = ['kode_interview', 'nik_pengisi', 'nik_penyetuju', 'keputusan', 'alasan', 'review_ip', 'review_ua'];

	protected $hidden = ['review_ip', 'review_ua'];

	protected $casts = ['created_at' => 'datetime:Y-m-d H:i:s'];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_interview_form_review';
	}
}
