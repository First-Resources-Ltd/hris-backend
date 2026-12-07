<?php

// Keep in sync with api-employee-self-service/app/Enums/Platform.php

namespace App\Enums;

/** Mobile platform of a device (personal_access_token_details.platform). */
enum Platform: string
{
	case Android = 'android';
	case Ios = 'ios';
}
