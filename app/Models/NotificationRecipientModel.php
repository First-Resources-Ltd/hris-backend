<?php

namespace App\Models;

use App\Enums\PushStatus;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** One employee's copy of a notification: their inbox row. deleted_at is the employee removing it from their inbox. */
class NotificationRecipientModel extends ParentModel
{
	use SoftDeletes;

	protected $fillable = ['id_notification', 'nik', 'read_at', 'push_status'];

	protected $casts = [
		'read_at' => 'datetime',
		'push_status' => PushStatus::class,
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'notification_recipient';
	}

	public function notification(): BelongsTo
	{
		return $this->belongsTo(NotificationModel::class, 'id_notification');
	}
}
