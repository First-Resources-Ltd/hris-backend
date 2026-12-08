<?php

namespace App\Recruitment\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * One MSS notification through api-employee-self-service (POST {ESS_API_URL}/internal/notification, header X-Internal-Key), which
 * saves it in the employees' inbox and, for a push, sends it to their phones. 3 tries a minute apart; with no ESS URL or key it is
 * skipped and logged. On the sync connection a failure is only logged, never thrown (see SendCandidateEmail).
 */
class SendEssPush implements ShouldQueue
{
	use Dispatchable, InteractsWithQueue, Queueable;

	public int $tries = 3;
	public int $backoff = 60;

	public function __construct(public array $niks, public string $title, public string $subtitle, public array $payload, public string $actor, public bool $push = true)
	{
	}

	public function handle(): void
	{
		try {
			self::send($this->niks, $this->title, $this->subtitle, $this->payload, $this->actor, $this->push);
		} catch (Throwable $e) {
			if ($this->job?->getConnectionName() !== 'sync') throw $e;
			$this->failed($e);
		}
	}

	public static function send(array $niks, string $title, string $subtitle, array $payload, string $actor, bool $push): void
	{
		$url = config('recruitment.ess_api_url');
		$key = (string) config('recruitment.internal_api_key');
		if (!$url || $key === '') {
			Log::info('MSS notification skipped: ESS_API_URL or INTERNAL_API_KEY is not set.', ['niks' => $niks, 'title' => $title]);
			return;
		}
		if (!$niks) return;

		$response = Http::withHeaders(['X-Internal-Key' => $key, 'User-Agent' => 'api-portal-recruitment'])->acceptJson()->timeout(20)
			->post("$url/internal/notification", [
				'niks' => array_values($niks), 'title' => mb_substr($title, 0, 100), 'subtitle' => mb_substr($subtitle, 0, 255),
				'payload' => $payload, 'created_by' => $actor, 'type' => $push ? 'push' : 'in_app',
			]);
		if (!$response->successful()) throw new RuntimeException("ESS answered {$response->status()}: " . mb_substr($response->body(), 0, 300));
	}

	public function failed(Throwable $e): void
	{
		Log::warning("MSS notification failed: {$e->getMessage()}", ['niks' => $this->niks, 'title' => $this->title]);
	}
}
