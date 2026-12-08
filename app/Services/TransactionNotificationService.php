<?php

namespace App\Services;

use App\Services\AccessKeyService;
use App\Models\BiodataModel;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Push notifications about an ESS transaction (cuti, izin, dinas, medical, attendance, transport, akomodasi), sent by its
 * endpoints after the transaction is saved: what the employee did goes to their superiors (mst_biodata.nik_superior_01 /
 * _02), what was decided goes to the employee. All the texts are here. Never throws, like NotificationService::send().
 * Call it before jsonTrue(), which exits.
 */
class TransactionNotificationService
{
	/** context => name shown in the texts */
	const LABELS = [
		'cuti' => 'Cuti',
		'izin' => 'Izin',
		'dinas' => 'Dinas',
		'medical' => 'Medical',
		'attendance' => 'Kehadiran',
		'transport' => 'Transport',
		'akomodasi' => 'Akomodasi',
	];

	/** Contexts that also get an email next to the push (English texts, see EMAIL_EVENTS). Add more here later. */
	const EMAIL_CONTEXTS = ['cuti', 'izin', 'medical', 'attendance'];

	const LABELS_EN = ['cuti' => 'Leave', 'izin' => 'Permit', 'medical' => 'Medical Claim', 'attendance' => 'Attendance'];

	/**
	 * Position (mst_posisi.nama) of Office Management: its current holders in trn_struktur_organisasi are emailed when a
	 * medical claim is approved by the superior, or canceled after that.
	 */
	const OM_EMAIL_KEY = 'hris_web.ess.ess_medical_claim.send_email';

	/** event => [subject suffix, body]; {owner}, {actor} and {label} are replaced */
	const EMAIL_EVENTS = [
		'submitted' => ['Request Submitted', '{owner} has submitted a {label} request. Please review it.'],
		'canceled' => ['Request Canceled', '{owner} has canceled a {label} request.'],
		'cancelRequested' => ['Cancellation Request', '{owner} has asked to cancel an approved {label} request. Your approval is needed.'],
		'updated' => ['Request Updated', '{owner} has changed a {label} request. Your approval is needed again.'],
		'approved' => ['Request Approved', 'Your {label} request has been approved by {actor}.'],
		'approvedBySuperior' => ['Approved by Superior', 'Your {label} request has been approved by {actor} and is waiting for unpaid leave approval.'],
		'approvalNeeded' => ['Unpaid Leave Approval Needed', '{owner} submitted a {label} request with unpaid leave. It has been approved by their superior and needs your approval.'],
		'rejected' => ['Request Rejected', 'Your {label} request has been rejected by {actor}.'],
		'cancelApproved' => ['Cancellation Approved', 'The cancellation of your {label} request has been approved by {actor}. The request is now canceled.'],
		'cancelRejected' => ['Cancellation Rejected', 'The cancellation of your {label} request was rejected by {actor}. The request remains approved.'],
		'confirmed' => ['Request Confirmed', 'Your {label} request has been confirmed by {actor}.'],
		'omApproved' => ['Approved by Superior', '{owner} submitted a {label} request that has been approved by {actor}.'],
		'omApprovedByTicket' => ['Approved Automatically', '{owner} submitted a {label} request that was approved automatically by their golden ticket. Please review it.'],
		'omCanceled' => ['Request Canceled', '{owner} has canceled a {label} request that was already approved by their superior.'],
	];

	/** Events about the owner's own request, written as a letter: intro, Date | Description table, "Has been {verb} by ...". */
	const LETTER_VERBS = ['approved' => 'approved', 'approvedBySuperior' => 'approved', 'rejected' => 'rejected', 'confirmed' => 'confirmed', 'cancelApproved' => 'approved for cancellation', 'cancelRejected' => 'rejected for cancellation'];


	const MONTHS = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

	public function __construct(protected NotificationService $notifications)
	{
	}

	/**
	 * [trn]'s owner submitted it: tells their superiors. Cuti / izin / medical push only: their superior gets the email with the
	 * Approve / Reject buttons from ApprovalEmailService::send_request, so this email would be a second one for the same request.
	 */
	public function submitted(string $context, Model $trn, string $actor_nik): void
	{
		$event = in_array($context, ['cuti', 'izin', 'medical'], true) ? null : 'submitted';
		$this->to_superiors($context, $trn, $actor_nik, 'Pengajuan', 'mengajukan', null, '', $event);
	}

	/** [trn]'s owner canceled it: tells their superiors, also when it was already approved. */
	public function canceled(string $context, Model $trn, string $actor_nik, ?string $reason = null): void
	{
		$this->to_superiors($context, $trn, $actor_nik, 'Pembatalan', 'membatalkan', $reason, '', 'canceled');
		if ($context == 'medical' && isset($trn->approved_superior_at)) {
			$this->email($context, $trn, $actor_nik, $this->om_niks(), 'omCanceled', $reason);
		}
	}

	/**
	 * [trn]'s owner asks to cancel an approved cuti / izin: tells their superiors, who have to approve the cancellation. Push only
	 * for the types in EMAIL_CONTEXTS: their superior gets the email with the Approve / Reject buttons from
	 * ApprovalEmailService::send_cancel_request, so this email would be a second one for the same request.
	 */
	public function cancelRequested(string $context, Model $trn, string $actor_nik, ?string $reason = null): void
	{
		$event = in_array($context, self::EMAIL_CONTEXTS, true) ? null : 'cancelRequested';
		$this->to_superiors($context, $trn, $actor_nik, 'Permintaan Pembatalan', 'meminta pembatalan', $reason, ', perlu approval', $event);
	}

	/** The superior approved the cancellation: tells the owner, the request is now canceled. A medical claim the superior had approved also tells OM. */
	public function cancelApproved(string $context, Model $trn, string $actor_nik): void
	{
		$this->to_owner($context, $trn, $actor_nik, 'Pembatalan Disetujui', 'dibatalkan', null, '', 'cancelApproved');
		if ($context == 'medical' && isset($trn->approved_superior_at)) {
			$this->email($context, $trn, $actor_nik, $this->om_niks(), 'omCanceled', null);
		}
	}

	/** The superior rejected the cancellation: tells the owner, the request stays approved. */
	public function cancelRejected(string $context, Model $trn, string $actor_nik, ?string $reason = null): void
	{
		$this->to_owner($context, $trn, $actor_nik, 'Pembatalan Ditolak', 'tetap berlaku, pembatalan ditolak', $reason, '', 'cancelRejected');
	}

	/** [trn]'s owner changed it, its approval is reset: tells their superiors. */
	public function updated(string $context, Model $trn, string $actor_nik): void
	{
		$this->to_superiors($context, $trn, $actor_nik, 'Perubahan', 'mengubah', null, ', perlu approval ulang', 'updated');
	}

	/**
	 * [trn] was approved: tells its owner. Medical is approved here by the superior only, OM (Office Management) still has
	 * to approve it. Attendance is final after the superior.
	 */
	public function approved(string $context, Model $trn, string $actor_nik): void
	{
		$superior_stage = $context == 'medical';
		$this->to_owner($context, $trn, $actor_nik, $superior_stage ? 'Disetujui Atasan' : 'Disetujui', 'disetujui',
			null, $superior_stage ? ', menunggu approval OM' : '', 'approved');
		if ($context == 'medical') {
			$this->email($context, $trn, $actor_nik, $this->om_niks(), 'omApproved', null);
		}
	}

	/**
	 * [trn] was approved on submit by its owner's golden ticket: tells the owner, nobody else has to act. Not routed
	 * through send(), which leaves the actor out and the owner is the actor here. Medical still has to be approved by OM,
	 * who is emailed.
	 */
	public function approvedByTicket(string $context, Model $trn): void
	{
		try {
			$label = self::LABELS[$context] ?? ucfirst($context);
			$this->notifications->send([
				'type' => 'push',
				'title' => mb_substr("$label Disetujui Otomatis", 0, 100),
				'subtitle' => mb_substr(trim('Pengajuan ' . strtolower($label) . ' ' . $this->dates($context, $trn)) . ' disetujui otomatis (golden ticket)' . ($context == 'medical' ? ', menunggu approval OM' : ''), 0, 255),
				'description' => null,
				'payload' => ['type' => $context, 'id' => (string)$trn->getKey()],
			], [['nik' => [(string)$trn->nik]]], (string)$trn->nik);
		} catch (Throwable $e) {
			Log::error("Transaction notification not sent: {$e->getMessage()}", ['context' => $context, 'id' => $trn->getKey()]);
		}

		if ($context == 'medical') {
			$this->email($context, $trn, '', $this->om_niks(), 'omApprovedByTicket', null);
		}
	}

	/**
	 * [trn] (cuti dengan hari potong gaji) was approved by the superior and now waits for [final_nik]: tells its owner, and
	 * asks [final_nik] to approve it.
	 */
	public function approvedBySuperior(string $context, Model $trn, string $actor_nik, string $final_nik): void
	{
		$final_name = BiodataModel::where('nik', $final_nik)->value('nama');
		$this->to_owner($context, $trn, $actor_nik, 'Disetujui Atasan', 'disetujui', null,
			', menunggu approval ' . ($final_name ?? 'potong gaji'), 'approvedBySuperior');

		try {
			$owner = BiodataModel::where('nik', (string)$trn->nik)->value('nama');
			$label = self::LABELS[$context] ?? ucfirst($context);
			$this->send($context, $trn, $actor_nik, [$final_nik],
				"Approval $label Potong Gaji",
				trim("$owner mengajukan " . strtolower($label) . ' ' . $this->dates($context, $trn)) . ', sudah disetujui atasan',
				null, 'approvalNeeded');
		} catch (Throwable $e) {
			Log::error("Transaction notification not sent: {$e->getMessage()}", ['context' => $context, 'id' => $trn->getKey()]);
		}
	}

	public function rejected(string $context, Model $trn, string $actor_nik, ?string $reason = null): void
	{
		$this->to_owner($context, $trn, $actor_nik, 'Ditolak', 'ditolak', $reason, '', 'rejected');
	}

	public function confirmed(string $context, Model $trn, string $actor_nik): void
	{
		$this->to_owner($context, $trn, $actor_nik, 'Dikonfirmasi', 'dikonfirmasi', null, '', 'confirmed');
	}

	/** e.g. "Pengajuan Cuti" / "Budi mengajukan cuti 14–16 Okt 2026" */
	private function to_superiors(string $context, Model $trn, string $actor_nik, string $title, string $verb, ?string $reason = null, string $suffix = '', ?string $event = null): void
	{
		try {
			$owner = BiodataModel::where('nik', (string)$trn->nik)->first(['nik', 'nama', 'nik_superior_01', 'nik_superior_02']);
			if (!$owner) return;

			$label = self::LABELS[$context] ?? ucfirst($context);
			$this->send($context, $trn, $actor_nik, [$owner->nik_superior_01, $owner->nik_superior_02],
				"$title $label",
				trim("$owner->nama $verb " . strtolower($label) . ' ' . $this->dates($context, $trn)) . $suffix,
				$reason, $event);
		} catch (Throwable $e) {
			Log::error("Transaction notification not sent: {$e->getMessage()}", ['context' => $context, 'id' => $trn->getKey()]);
		}
	}

	/** e.g. "Cuti Disetujui" / "Pengajuan cuti 14–16 Okt 2026 disetujui oleh Budi" */
	private function to_owner(string $context, Model $trn, string $actor_nik, string $title, string $verb, ?string $reason = null, string $suffix = '', ?string $event = null): void
	{
		try {
			$actor = BiodataModel::where('nik', $actor_nik)->value('nama');

			$label = self::LABELS[$context] ?? ucfirst($context);
			$this->send($context, $trn, $actor_nik, [$trn->nik],
				"$label $title",
				trim('Pengajuan ' . strtolower($label) . ' ' . $this->dates($context, $trn)) . " $verb" . ($actor ? " oleh $actor" : '') . $suffix,
				$reason, $event);
		} catch (Throwable $e) {
			Log::error("Transaction notification not sent: {$e->getMessage()}", ['context' => $context, 'id' => $trn->getKey()]);
		}
	}

	/** Pushes to [niks] without the actor, nothing when no one is left. */
	private function send(string $context, Model $trn, string $actor_nik, array $niks, string $title, string $subtitle, ?string $reason, ?string $event = null): void
	{
		$niks = array_values(array_unique(array_filter(array_map(fn($nik) => trim((string)$nik), $niks), fn($nik) => $nik !== '' && $nik !== $actor_nik)));
		if (!$niks) return;

		$reason = trim((string)$reason);
		$this->notifications->send([
			'type' => 'push',
			'title' => mb_substr($title, 0, 100),
			'subtitle' => mb_substr($subtitle, 0, 255),
			'description' => $reason !== '' ? "Alasan: $reason" : null,
			'payload' => ['type' => $context, 'id' => (string)$trn->getKey()],
		], [['nik' => $niks]], $actor_nik);

		$this->email($context, $trn, $actor_nik, $niks, $event, $reason);
	}

	/**
	 * Who gets the medical emails meant for OM: the holders of the HRIS web "Send Email OM" action of Medical Process
	 * (role, not the "OM Officer" seat in the organization structure).
	 */
	private function om_niks(): array
	{
		return app(AccessKeyService::class)->holders(self::OM_EMAIL_KEY);
	}

	/**
	 * Emails [niks] (mst_biodata.email_kantor, else email_pribadi; no address = skipped) about [event] on [trn], in English,
	 * only for EMAIL_CONTEXTS. Never throws, a failed email must not break the transaction.
	 */
	private function email(string $context, Model $trn, string $actor_nik, array $niks, ?string $event, ?string $reason): void
	{
		if (!$event || !isset(self::EMAIL_EVENTS[$event]) || !in_array($context, self::EMAIL_CONTEXTS)) return;

		try {
			$label = self::LABELS_EN[$context] ?? ucfirst($context);
			$owner = BiodataModel::where('nik', (string)$trn->nik)->value('nama');
			$actor = BiodataModel::where('nik', $actor_nik)->value('nama');
			[$title, $text] = self::EMAIL_EVENTS[$event];
			$body = strtr($text, ['{owner}' => '**' . ($owner ?? 'An employee') . '**', '{actor}' => '**' . ($actor ?? 'your superior') . '**', '{label}' => '**' . strtolower($label) . '**']);

			// Medical masih menunggu OM; attendance sudah final di atasan
			if ($event == 'approved' && $context == 'medical') {
				$body .= ' It is now waiting for OM approval.';
			}

			$dates = strtr($this->dates($context, $trn), ['Mei' => 'May', 'Agu' => 'Aug', 'Okt' => 'Oct', 'Des' => 'Dec', ' hari,' => ' days,']);
			$reason = trim((string)$reason);
			$type = $context == 'cuti' ? ($trn->loadMissing('cuti_detail.activity')->cuti_detail->pluck('activity.nama')->filter()->unique()->implode(', ') ?: $label) : $label;
			$details = array_filter([
				'Employee' => $owner,
				'Type' => $type,
				'Date' => $dates,
				'Status' => $title,
				'Action By' => $actor,
				'Reason' => $reason,
			], fn($value) => $value !== null && $value !== '');

			$outro = null;
			if (isset(self::LETTER_VERBS[$event])) {
				$body = 'Your **' . strtolower($label) . '** application for **' . $type . '** which consists of :';
				$outro = 'Has been **' . self::LETTER_VERBS[$event] . '** by **' . ($actor ?? 'your superior') . '** with the reason of ' . $reason . '.';
				if ($event == 'approvedBySuperior') $outro .= ' It is now waiting for unpaid leave approval.';
				if ($event == 'approved' && $context == 'medical') $outro .= ' It is now waiting for OM approval.';
				$details = array_filter(['Date' => $dates]);
			}

			(new StaffEmailService())->send($niks, "$label $title", $body, $details, ['context' => $context, 'id' => $trn->getKey(), 'event' => $event],
				['description' => trim((string)$trn->reason), 'outro' => $outro]);
		} catch (Throwable $e) {
			Log::error("Transaction email not sent: {$e->getMessage()}", ['context' => $context, 'id' => $trn->getKey()]);
		}
	}

	/** The dates of [trn] as text, e.g. "14 Okt 2026", "14–16 Okt 2026", "2 hari, 14–20 Okt 2026"; "" when it has none. */
	private function dates(string $context, Model $trn): string
	{
		$valid = fn($date) => $date && !str_starts_with((string)$date, '0000-00-00');
		$dates = match ($context) {
			'cuti' => $trn->loadMissing('cuti_detail')->cuti_detail->pluck('date')->all(),
			'izin' => $trn->loadMissing('izin_detail')->izin_detail->pluck('date')->all(),
			'dinas', 'akomodasi' => $valid($trn->start_date) && $valid($trn->end_date)
				? array_map(fn(Carbon $date) => $date->toDateString(), CarbonPeriod::create(Carbon::parse($trn->start_date)->startOfDay(), Carbon::parse($trn->end_date)->startOfDay())->toArray())
				: [],
			'medical' => [$trn->tgl_dokumen],
			'attendance' => [$trn->date],
			'transport' => [$trn->departure_date],
			default => [],
		};
		$dates = array_values(array_unique(array_map(fn($date) => Carbon::parse($date)->toDateString(), array_filter($dates, $valid))));
		if (!$dates) return '';
		sort($dates);

		$first = Carbon::parse($dates[0]);
		$last = Carbon::parse(end($dates));
		$range = $this->range($first, $last);
		$consecutive = (int)$first->diffInDays($last) + 1 === count($dates);
		return $consecutive ? $range : count($dates) . " hari, $range";
	}

	/** "14 Okt 2026", "14–16 Okt 2026", "30 Sep – 2 Okt 2026" or "30 Des 2026 – 2 Jan 2027" */
	private function range(Carbon $first, Carbon $last): string
	{
		$day = fn(Carbon $date, bool $year = true) => $date->day . ' ' . self::MONTHS[$date->month] . ($year ? " $date->year" : '');
		if ($first->isSameDay($last)) return $day($first);
		if ($first->year !== $last->year) return $day($first) . ' – ' . $day($last);
		if ($first->month !== $last->month) return $day($first, false) . ' – ' . $day($last);
		return "{$first->day}–" . $day($last);
	}
}
