<?php

namespace App\Recruitment\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Table trn_candidate_account in the talent_recruitment database: a candidate's Portal 2 login.
 * Created and reset by HR here (CandidateAccountController); api-recruitment-login logs the candidate in and owns
 * the migration.
 */
class TrnCandidateAccountModel extends ParentModel
{
	protected $fillable = [
		'email', 'password', 'is_password_temporary', 'kode_candidate', 'expired_at', 'delete_at', 'last_login_at',
		'created_by', 'updated_by',
	];

	protected $hidden = ['password'];

	protected $casts = [
		'is_password_temporary' => 'boolean',
		'expired_at' => 'datetime:Y-m-d H:i:s',
		'delete_at' => 'datetime:Y-m-d H:i:s',
		'last_login_at' => 'datetime:Y-m-d H:i:s',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->talent_recruitment . 'trn_candidate_account';
	}

	public static function normalizeEmail(?string $email): string
	{
		return strtolower(trim((string) $email));
	}

	public function candidate(): BelongsTo
	{
		return $this->belongsTo(TrnCandidateModel::class, 'kode_candidate', 'kode');
	}

	public function tokens(): HasMany
	{
		return $this->hasMany(TrnCandidatePersonalAccessTokenModel::class, 'id_candidate_account');
	}

	/** Not expired, and not past the deletion date (a failed candidate may still log in until then). */
	public function isUsable(): bool
	{
		$now = now(resolve('app_timezone'));

		return $this->expired_at->gte($now) && (!$this->delete_at || $this->delete_at->gt($now));
	}

	/** The moment the account stops working: the expiry, or the deletion date if that comes first. */
	public function usableUntil(): \Carbon\Carbon
	{
		return $this->delete_at && $this->delete_at->lt($this->expired_at) ? $this->delete_at : $this->expired_at;
	}
}
