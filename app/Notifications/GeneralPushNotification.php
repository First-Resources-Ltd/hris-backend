<?php

// Keep in sync with api-employee-self-service/app/Notifications/GeneralPushNotification.php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use NotificationChannels\Fcm\FcmChannel;
use NotificationChannels\Fcm\FcmMessage;
use NotificationChannels\Fcm\Resources\Notification as FcmNotification;

/** A push notification with a title, a body, an optional image and data for the app. Sent by App\Services\PushNotificationService. */
class GeneralPushNotification extends Notification
{
	/**
	 * @param string|null $image public HTTPS url, shown big on Android (iOS needs a Notification Service Extension in the app)
	 * @param array $data handed to the app on tap, e.g. ['mobile_route' => '/approval']
	 */
	public function __construct(
		public string $title,
		public string $body,
		public ?string $image = null,
		public array $data = [],
	) {
	}

	public function via($notifiable): array
	{
		return [FcmChannel::class];
	}

	public function toFcm($notifiable): FcmMessage
	{
		return (new FcmMessage(notification: new FcmNotification(
			title: $this->title,
			body: $this->body,
			image: $this->image,
		)))
			// FCM rejects data values that are not strings
			->data(array_map(fn($value) => is_scalar($value) ? (string)$value : json_encode($value), $this->data))
			->custom([
				'android' => [
					'priority' => 'high',
					'notification' => ['sound' => 'default'],
				],
				'apns' => [
					// mutable-content lets the iOS Notification Service Extension download the image
					'payload' => ['aps' => array_filter(['sound' => 'default', 'mutable-content' => $this->image ? 1 : null])],
				],
			]);
	}
}
