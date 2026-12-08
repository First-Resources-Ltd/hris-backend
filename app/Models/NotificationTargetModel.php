<?php

namespace App\Models;

use App\Enums\NotificationTargetType;

/**
 * One value of what the sender chose for a notification. In one target_group different types are AND and values of the same
 * type are OR; target_groups are OR.
 */
class NotificationTargetModel extends ParentModel
{
	const UPDATED_AT = null;

	protected $fillable = ['id_notification', 'target_group', 'target_type', 'target_value'];

	protected $casts = [
		'target_type' => NotificationTargetType::class,
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'notification_target';
	}
}
