<?php

// Keep in sync with api-employee-self-service/app/Enums/PushStatus.php

namespace App\Enums;

/** notification_recipient.push_status: what happened to the push for one employee. */
enum PushStatus: string
{
	/** reached at least one of the employee's devices */
	case Sent = 'sent';
	/** the employee has devices, none was reached */
	case Failed = 'failed';
	/** the employee has no device saved (never logged in on the app, or logged out) */
	case NoDevice = 'no_device';
}
