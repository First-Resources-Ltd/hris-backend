<?php

// Keep in sync with api-employee-self-service/app/Models/PersonalAccessTokenDetailModel.php

namespace App\Models;

use App\Enums\Platform;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** FCM device token of one login (hr_master_2026.personal_access_token_details). api-hris only reads and prunes it; the mobile app registers devices through api-employee-self-service. */
class PersonalAccessTokenDetailModel extends ParentModel
{
	protected $fillable = ['personal_access_token_id', 'fcm_token', 'platform', 'last_seen_at'];

	protected $casts = [
		'platform' => Platform::class,
	];

	public function __construct()
	{
		parent::__construct();
		$this->table = $this->hr_mst . 'personal_access_token_details';
	}

	public function personalAccessToken(): BelongsTo
	{
		return $this->belongsTo(PersonalAccessTokenModel::class, 'personal_access_token_id');
	}
}
