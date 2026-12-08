<?php

namespace App\Enums;

/** notification.type: in_app is shown in the app's inbox only, push is shown there and sent to the phone (FCM). */
enum NotificationType: string
{
	case InApp = 'in_app';
	case Push = 'push';
}
