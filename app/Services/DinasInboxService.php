<?php

namespace App\Services;

use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasNotificationModel;
use App\Models\TrnDinasNotificationReadModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Persisted dinas notification events and each user's own read state. Read state never changes a booking. */
class DinasInboxService
{
    /** True when the event was new; a retry with the same key inserts nothing and returns false. */
    public function record(string $key, string $id_dinas, string $kind, string $audience, ?string $nik, string $change, string $next, ?string $item_type = null, ?int $item_id = null): bool
    {
        return TrnDinasNotificationModel::query()->insertOrIgnore([
            'event_key' => $key, 'id_dinas' => $id_dinas, 'kind' => $kind, 'audience' => $audience, 'recipient_nik' => $nik,
            'item_type' => $item_type, 'item_id' => $item_id, 'change_text' => Str::limit($change, 250, ''),
            'next_action' => Str::limit($next, 100, ''), 'created_at' => Carbon::now()->format('Y-m-d H:i:s'),
        ]) > 0;
    }

    /** What this user may see now. The OM audience is only visible while the user still holds an OM seat. */
    public function visible(string $nik, bool $is_om): Builder
    {
        return TrnDinasNotificationModel::query()->where(function (Builder $q) use ($nik, $is_om): void {
            $q->where(fn (Builder $p): Builder => $p->where('audience', 'person')->where('recipient_nik', $nik));
            if ($is_om) {
                $q->orWhere('audience', 'om');
            }
        });
    }

    public function unread(Builder $query, string $nik): Builder
    {
        return $query->whereDoesntHave('reads', fn (Builder $r): Builder => $r->where('nik', $nik));
    }

    /** Marks only this user's own read state. $visible comes from visible(); $ids null = everything visible. */
    public function mark_read(Builder $visible, string $nik, ?array $ids): int
    {
        $query = $this->unread($visible, $nik);
        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }
        $now = Carbon::now()->format('Y-m-d H:i:s');
        $rows = $query->pluck('id')->map(fn ($id): array => ['id_notification' => $id, 'nik' => $nik, 'read_at' => $now])->all();
        if ($rows !== []) {
            TrnDinasNotificationReadModel::query()->insertOrIgnore($rows);
        }

        return count($rows);
    }

    /** @param Collection<int, TrnDinasNotificationModel> $notes @return array<int, array<string, mixed>> */
    public function present(Collection $notes, string $nik): array
    {
        $trips = TrnDinasNewModel::with(DinasTripFormatter::LIST_WITH)->whereIn('id', $notes->pluck('id_dinas')->unique())->get();
        $listed = collect((new DinasTripFormatter())->list($trips))->keyBy('id');
        $read = TrnDinasNotificationReadModel::query()->where('nik', $nik)->whereIn('id_notification', $notes->pluck('id'))->pluck('id_notification')->flip();

        return $notes->map(function (TrnDinasNotificationModel $note) use ($listed, $read): array {
            $trip = $listed[$note->id_dinas] ?? [];

            return ['id' => $note->id, 'kind' => $note->kind, 'id_dinas' => $note->id_dinas, 'nik' => $trip['nik'] ?? null,
                'nama_employee' => $trip['nama_employee'] ?? null, 'route' => $trip['route'] ?? null,
                'start_date' => $trip['start_date'] ?? null, 'end_date' => $trip['end_date'] ?? null,
                'item_type' => $note->item_type, 'change' => $note->change_text, 'next_action' => $note->next_action,
                'created_at' => $note->created_at?->format('Y-m-d H:i:s'), 'read' => isset($read[$note->id]),
                // Opening the link goes through the normal trip endpoints, which check access and capabilities again.
                'link' => ['id_dinas' => $note->id_dinas, 'tab' => $note->item_type ?? 'trip']];
        })->values()->all();
    }
}
