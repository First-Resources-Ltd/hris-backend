<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\TrnApprovalNudgeModel;
use App\Models\TrnUserLanguageModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * "Remind my superior": the owner of a pending request asks the superior who can decide it now to look at it, at most once per
 * request per day. Push and email.
 *
 * Flow of nudge():
 *   1. the type is supported and the request is the caller's own (anything else answers "not found", so nobody can probe ids);
 *   2. it still waits for a superior (RequestDecisionService::refusal() === null for that superior);
 *   3. claim today's row in trn_approval_nudge (the unique key is the limit; a second press the same day is refused);
 *   4. push to each such superior, in their own language, with the owner as sender;
 *   5. none delivered: release the claim so the owner can press again; else send the Approve / Reject email and keep the row.
 *
 * Throws ApprovalRefusal for every refusal, so the controller answers with its message and nothing here calls exit().
 * Claim first, then send: the push and the email cannot be taken back (same order as ApprovalLinkService).
 */
class ApprovalNudgeService
{
    /** Types that can be nudged. The push is sent for all of them, the email for EMAIL_TYPES only. */
    const TYPES = [ApprovalEmailService::CUTI, ApprovalEmailService::IZIN, ApprovalEmailService::MEDICAL, ApprovalEmailService::ATTENDANCE];

    /** The types whose superior gets the Approve / Reject email (ApprovalEmailService::REQUESTS). Attendance has none. */
    const EMAIL_TYPES = ApprovalEmailService::REQUESTS;

    const FALLBACK_LOCALE = 'id';

    public function __construct(private NotificationService $notifications, private ApprovalEmailService $emails)
    {
    }

    /**
     * @param string $type one of TYPES
     * @param string $id the request id
     * @param string $nik the caller, from the token: must own the request
     * @return array{reminded: int} how many superiors got the push
     * @throws ApprovalRefusal
     */
    public function nudge(string $type, string $id, string $nik): array
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new ApprovalRefusal(__('messages.approval_nudge.type_not_supported'), 422);
        }

        $trn = $this->find_request($type, $id);
        if (!$trn || (string)$trn->nik !== $nik) {
            throw new ApprovalRefusal(__('messages.approval_nudge.not_found'), 404);
        }

        $superiors = $this->current_approvers($type, $trn);
        if (!$superiors) {
            throw new ApprovalRefusal(__('messages.approval_nudge.not_waiting'), 409);
        }

        $row = $this->claim($type, $id, $nik);
        if (!$row) {
            throw new ApprovalRefusal(__('messages.approval_nudge.already_today'), 429);
        }

        $reminded = $this->push($type, $trn, $nik, $superiors);
        if ($reminded === 0) {
            $this->release($row);
            throw new ApprovalRefusal(__('messages.approval_nudge.not_sent'), 502);
        }

        $emailed = in_array($type, self::EMAIL_TYPES, true);
        if ($emailed) {
            $this->emails->send_request($type, $id);
        }
        $this->record($row, $emailed);

        return ['reminded' => $reminded];
    }

    /** The request, or null. A seam for tests. */
    protected function find_request(string $type, string $id): ?Model
    {
        return (new RequestApprovalDescriber())->find($type, $id);
    }

    /**
     * The superiors of the owner who may decide [trn] now (mst_biodata.nik_superior_01 / _02 that RequestDecisionService does not
     * refuse): the same rule as ApprovalEmailService::send_request, so the push and the email reach the same people.
     *
     * @return array<int, string>
     */
    protected function current_approvers(string $type, Model $trn): array
    {
        $owner = BiodataModel::where('nik', (string)$trn->nik)->first(['nik', 'nik_superior_01', 'nik_superior_02']);
        if (!$owner) return [];

        $decisions = new RequestDecisionService();
        $niks = array_values(array_unique(array_filter([(string)$owner->nik_superior_01, (string)$owner->nik_superior_02])));

        return array_values(array_filter($niks, fn(string $superior) => $superior !== (string)$trn->nik && $decisions->refusal($type, $trn, $superior) === null));
    }

    /** Today's row, or null when this request was already nudged today (the unique key refused it). */
    protected function claim(string $type, string $id, string $nik): ?TrnApprovalNudgeModel
    {
        try {
            return TrnApprovalNudgeModel::create([
                'request_type' => $type,
                'request_id' => $id,
                'nudge_date' => Carbon::now()->toDateString(),
                'requester_nik' => $nik,
            ]);
        } catch (QueryException $e) {
            // 1062: duplicate entry on the unique key. Anything else is a real failure and surfaces as an error.
            if (($e->errorInfo[1] ?? null) === 1062) return null;
            throw $e;
        }
    }

    /** Gives today's press back, so the owner can try again. Never throws. */
    protected function release(TrnApprovalNudgeModel $row): void
    {
        try {
            $row->delete();
        } catch (Throwable $e) {
            Log::error("Approval nudge claim {$row->getKey()} not released, the owner is blocked until tomorrow: {$e->getMessage()}");
        }
    }

    /** Remembers what went out. Never throws: the superior already has the reminder. */
    protected function record(TrnApprovalNudgeModel $row, bool $emailed): void
    {
        try {
            $row->update(['sent_push' => true, 'sent_email' => $emailed]);
        } catch (Throwable $e) {
            Log::warning("Approval nudge {$row->getKey()} not marked as sent: {$e->getMessage()}");
        }
    }

    /**
     * One push per superior, in their language, sent as the owner (notification.created_by is a foreign key to mst_biodata).
     * A superior that fails does not stop the other.
     *
     * @param array<int, string> $superiors
     * @return int how many superiors it was saved for
     */
    protected function push(string $type, Model $trn, string $nik, array $superiors): int
    {
        $name = (string)BiodataModel::where('nik', $nik)->value('nama');
        $reminded = 0;

        foreach ($superiors as $superior) {
            try {
                $locale = $this->locale($superior);
                $label = TransactionNotificationService::LABELS[$type] ?? ucfirst($type);
                $sent = $this->notifications->send([
                    'type' => 'push',
                    'title' => __('messages.approval_nudge.title', ['label' => $label], $locale),
                    'subtitle' => mb_substr(__('messages.approval_nudge.subtitle', ['name' => $name !== '' ? $name : $nik, 'label' => strtolower($label)], $locale), 0, 255),
                    'payload' => ['type' => $type, 'id' => (string)$trn->getKey()],
                ], [['nik' => [$superior]]], $nik);

                // null: not saved. id null: not an active employee, so nobody got it.
                if ($sent !== null && $sent['id'] !== null) $reminded++;
            } catch (Throwable $e) {
                Log::error("Approval nudge push failed for $superior: {$e->getMessage()}");
            }
        }

        return $reminded;
    }

    /** The superior's saved language (id or en), Indonesian when unknown or when the lookup fails. */
    protected function locale(string $nik): string
    {
        try {
            $locale = (string)TrnUserLanguageModel::where('nik', $nik)->value('locale');
        } catch (Throwable $e) {
            return self::FALLBACK_LOCALE;
        }

        return in_array($locale, ['id', 'en'], true) ? $locale : self::FALLBACK_LOCALE;
    }
}
