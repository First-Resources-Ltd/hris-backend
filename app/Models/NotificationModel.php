<?php

namespace App\Models;

use App\Enums\NotificationType;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The content of one notification (hr_master_2026.notification, see docs/api/notification/README.md). Written by App\Services\NotificationService. */
class NotificationModel extends ParentModel
{
	/** context: what it is about, a free string (cuti, dinas, ..., general); context_id: the id of that transaction, null for general */
	protected $fillable = ['type', 'context', 'context_id', 'title', 'subtitle', 'description', 'image_url', 'redirect_route', 'redirect_params', 'created_by', 'updated_by'];

	protected $casts = [
		'type' => NotificationType::class,
		'redirect_params' => 'array',
	];

	public function __construct(array $attributes = [])
	{
		parent::__construct($attributes);
		$this->table = $this->hr_mst . 'notification';
	}

	public function targets(): HasMany
	{
		return $this->hasMany(NotificationTargetModel::class, 'id_notification');
	}

	public function recipients(): HasMany
	{
		return $this->hasMany(NotificationRecipientModel::class, 'id_notification');
	}

	public function sender(): BelongsTo
	{
		return $this->belongsTo(BiodataModel::class, 'created_by', 'nik');
	}
}
