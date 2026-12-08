<?php

namespace App\Recruitment\Models;

/**
 * Table mst_talent_request_rule in the talent_recruitment database: the PTK rule of one company (read-only here, edited in
 * api-hris). jumlah_approver people must approve a PTK; min_level_atas is how many grade-group letters above the requester a
 * person must be to count as an approver; min_grup_requester is the lowest grade group (A-J) that may request a PTK (only
 * api-employee-self-service uses it). A company without a row uses the defaults below.
 * Same rule and defaults as App\Recruitment\Models\TalentRequestRuleModel in api-employee-self-service: change both together.
 */
class TalentRequestRuleModel extends ParentModel
{
	public const DEFAULT_APPROVERS = 2;
	public const DEFAULT_LEVELS_ABOVE = 2;
	public const DEFAULT_REQUESTER_GROUP = 'E';

	protected $primaryKey = 'kode_perusahaan';
	protected $keyType = 'string';
	public $incrementing = false;

	protected $fillable = ['kode_perusahaan', 'jumlah_approver', 'min_level_atas', 'min_grup_requester', 'created_by', 'updated_by'];

	protected $casts = [
		'jumlah_approver' => 'integer',
		'min_level_atas' => 'integer',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'mst_talent_request_rule';
	}

	/**
	 * The rule of a company as [approvers, levels above, lowest requester group]. Falls back to the defaults when the company
	 * has no row, no company is known, or a stored value is out of range.
	 *
	 * @return array{0: int, 1: int, 2: string}
	 */
	public static function forCompany(?string $kode_perusahaan): array
	{
		$rule = $kode_perusahaan !== null ? static::find($kode_perusahaan) : null;
		$group = strtoupper((string) ($rule?->min_grup_requester ?? self::DEFAULT_REQUESTER_GROUP));

		return [
			max(1, (int) ($rule?->jumlah_approver ?? self::DEFAULT_APPROVERS)),
			max(1, (int) ($rule?->min_level_atas ?? self::DEFAULT_LEVELS_ABOVE)),
			preg_match('/^[A-J]$/', $group) ? $group : self::DEFAULT_REQUESTER_GROUP,
		];
	}
}
