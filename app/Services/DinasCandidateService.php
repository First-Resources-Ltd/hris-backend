<?php

namespace App\Services;

use App\Models\TrnCandidateFamilyModel;
use App\Models\TrnCandidateModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnDinasPassengerModel;
use App\Models\TrnMcuModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// Candidate relocation trip (docs/superpowers/specs/2026-11-02-dinas-candidate-trip-design.md). api-hris only: it reads talent_recruitment.
class DinasCandidateService
{
    private const PICKER_LIMIT = 50;

    private const FAMILY_RELATIONSHIPS = ['HB03', 'HB04', 'HB05'];

    #### ELIGIBILITY ####
    // Why this candidate cannot get a new trip, or null when they can. The one place a future MCU "buy ticket" setting belongs.
    public function refuse_reason(string $kode, bool $candidate_travels = true): ?string
    {
        $candidate = $this->candidate_of($kode);
        if (! $candidate) {
            return 'Candidate not found';
        }

        return $this->reason($candidate, $this->trips_of([$kode]), $candidate_travels);
    }

    // Eligible candidates for the picker. MCU, onboarding and trips are loaded once for the whole list.
    public function eligible(string $text): Collection
    {
        $candidates = TrnCandidateModel::with(['mcu', 'onboarding', 'family'])
            ->where(fn (Builder $query): Builder => $query->where('active', 1)->orWhereHas('onboarding', fn (Builder $onboarding): Builder => $onboarding->where('status', 'posted')))
            ->whereHas('mcu', fn (Builder $q): Builder => $q->whereIn('hasil', ['fit', 'fit_with_note']))
            ->when($text !== '', fn (Builder $q): Builder => $q->where(fn (Builder $q): Builder => $q->where('kode', 'like', "%$text%")
                ->orWhere('nama_depan', 'like', "%$text%")->orWhere('nama_belakang', 'like', "%$text%")))
            ->orderBy('nama_depan')->get();
        $trips = $this->trips_of($candidates->pluck('kode')->all());

        return $candidates->filter(function (TrnCandidateModel $candidate) use ($trips): bool {
            $candidate->can_travel = $this->reason($candidate, $trips) === null;

            return $candidate->can_travel || ($this->reason($candidate, $trips, false) === null
                && $candidate->family->where('masih_hidup', 1)->whereIn('kode_hubungan', self::FAMILY_RELATIONSHIPS)->isNotEmpty());
        })->take(self::PICKER_LIMIT)->values();
    }

    private function reason(TrnCandidateModel $candidate, Collection $trips, bool $candidate_travels = true): ?string
    {
        $posted = $candidate->onboarding->contains('status', 'posted');
        if ((! $candidate->active && ! ($posted && ! $candidate_travels)) || in_array($candidate->status_rekrutmen, ['failed', 'withdrawn'], true)) {
            return 'Candidate is no longer in recruitment';
        }
        if (! $this->passed_mcu($candidate->mcu)) {
            return 'Candidate has not passed MCU';
        }
        if (! $candidate_travels) {
            return null;
        }
        if ($posted) {
            return 'Candidate already has a NIK, create a normal dinas instead';
        }

        $live = $trips->where('kode_candidate', $candidate->kode)
            ->first(fn (TrnDinasNewModel $trip): bool => ($trip->candidate_travels ?? 1) === 1 && ! $trip->canceled_at && ! $trip->rejected_at);
        if ($live) {
            return 'Candidate already has dinas '.$live->id;
        }

        return null;
    }

    private function trips_of(array $kodes): Collection
    {
        return TrnDinasNewModel::whereIn('kode_candidate', $kodes)->get();
    }

    protected function candidate_of(string $kode): ?TrnCandidateModel
    {
        return TrnCandidateModel::with(['mcu', 'onboarding'])->where('kode', $kode)->first();
    }

    #### PASSENGERS ####
    // The candidate's passenger row, copied from recruitment. Only the name and KTP can be longer than the dinas columns.
    public function fill_candidate(TrnDinasPassengerModel $passenger, TrnCandidateModel $candidate): void
    {
        $ktp = trim((string) $candidate->detail?->no_identitas);
        if (mb_strlen($ktp) > 20) {
            throw DinasRefusal::key('candidate_id_number_too_long');
        }
        $passenger->passenger_type = 'guest';
        $passenger->is_candidate = 1;
        $passenger->guest_name = mb_substr($this->name($candidate), 0, 150);
        $passenger->guest_ktp = $ktp === '' ? null : $ktp;
        $passenger->guest_phone = $candidate->no_hp;
        $passenger->guest_gender = $candidate->detail?->jenis_kelamin;
        $passenger->guest_birth_date = $candidate->detail?->tanggal_lahir;
    }

    // A relative's passenger row: a living relative of this candidate, once per trip. A removed relative can be added again.
    public function fill_relative(TrnDinasPassengerModel $passenger, TrnDinasNewModel $trip, mixed $id_family): void
    {
        if ((! is_int($id_family) && ! is_string($id_family)) || ! ctype_digit((string) $id_family) || (int) $id_family < 1) {
            throw DinasRefusal::key('recruitment_family_id_required');
        }
        $relative = $this->relative_of($trip->kode_candidate, (int) $id_family);
        if (! $relative) {
            throw DinasRefusal::key('family_member_not_found');
        }
        if (! in_array($relative->kode_hubungan, self::FAMILY_RELATIONSHIPS, true)) {
            throw DinasRefusal::key('candidate_family_only');
        }
        if ($this->relative_on_trip($trip->id, $relative->id)) {
            throw DinasRefusal::key('relative_already_on_trip', ['name' => $relative->nama]);
        }
        $passenger->passenger_type = 'guest';
        $passenger->id_candidate_family = $relative->id;
        $passenger->guest_name = $relative->nama;
        $passenger->guest_gender = $relative->jenis_kelamin;
        $passenger->guest_birth_date = $relative->tanggal_lahir;
    }

    protected function relative_of(string $kode, int $id): ?TrnCandidateFamilyModel
    {
        return TrnCandidateFamilyModel::where('id', $id)->where('kode_candidate', $kode)->where('masih_hidup', 1)->first();
    }

    protected function relative_on_trip(string $id_trip, int $id_family): bool
    {
        return TrnDinasPassengerModel::where('id_dinas', $id_trip)->where('id_candidate_family', $id_family)->whereNull('canceled_at')->exists();
    }

    // Previous assignments are informational. They never remove a spouse or child from the available options.
    public function family_options(TrnCandidateModel $candidate): array
    {
        $history = $this->family_assignments($candidate->kode)->groupBy('id_candidate_family');

        return $candidate->family->where('masih_hidup', 1)->whereIn('kode_hubungan', self::FAMILY_RELATIONSHIPS)
            ->map(fn (TrnCandidateFamilyModel $relative): array => [
                'id' => $relative->id,
                'nama' => $relative->nama,
                'kode_hubungan' => $relative->kode_hubungan,
                'nama_hubungan' => $relative->hubungan?->nama,
                'jenis_kelamin' => $relative->jenis_kelamin,
                'tanggal_lahir' => $relative->tanggal_lahir,
                'dinas_history' => $history->get($relative->id, collect())->map(fn (TrnDinasPassengerModel $passenger): array => [
                    'id_dinas' => $passenger->id_dinas,
                    'id_passenger' => $passenger->id,
                    'nama' => $passenger->guest_name,
                    'start_date' => $passenger->dinas->start_date,
                    'end_date' => $passenger->dinas->end_date,
                    'status' => $passenger->dinas->status,
                    'created_at' => $passenger->getRawOriginal('created_at'),
                    'passenger_removed_at' => $passenger->canceled_at,
                ])->values()->all(),
            ])->values()->all();
    }

    protected function family_assignments(string $kode): Collection
    {
        return TrnDinasPassengerModel::with(['dinas.approvals', 'dinas.destinations', 'dinas.route_type'])
            ->whereNotNull('id_candidate_family')
            ->whereHas('dinas', fn (Builder $query): Builder => $query->where('kode_candidate', $kode))
            ->orderByDesc('created_at')->orderByDesc('id')->get();
    }

    public function name(TrnCandidateModel $candidate): string
    {
        return trim($candidate->nama_depan.' '.$candidate->nama_belakang);
    }

    #### RESPONSES ####
    // Adds candidate {kode, nama, email, no_hp} to list rows of candidate trips. One query for the whole page.
    public function with_candidate(array $rows): array
    {
        $kodes = array_values(array_filter(array_column($rows, 'kode_candidate')));
        $candidates = $kodes ? TrnCandidateModel::whereIn('kode', $kodes)->get()->keyBy('kode') : collect();

        return array_map(fn ($row) => $row + ['candidate' => $this->candidate_block($candidates[$row['kode_candidate'] ?? ''] ?? null)], $rows);
    }

    // Detail of one trip: the candidate block and whether OM can still add to it (the FE explains a refusal with these).
    public function with_candidate_detail(array $detail, TrnDinasNewModel $trip): array
    {
        if ($trip->kode_candidate === null) {
            return $detail + ['candidate' => null];
        }
        $open = ! $trip->finished_at && ! $trip->canceled_at && ! $trip->rejected_at && $this->passed_mcu_of($trip->kode_candidate);

        return $detail + [
            'candidate' => $this->candidate_block($this->candidate_of($trip->kode_candidate)),
            'booking_closes_on' => null,
            'can_add' => $open,
        ];
    }

    private function candidate_block(?TrnCandidateModel $candidate): ?array
    {
        return $candidate ? [
            'kode' => $candidate->kode,
            'nama' => $this->name($candidate),
            'email' => $candidate->email,
            'no_hp' => $candidate->no_hp,
        ] : null;
    }

    #### DATES ####
    /**
     * The leg/start date follow the candidate's earliest intercity transport, or the family's on a family-only request.
     * The end date follows the latest live transport or check-out.
     * Saves the leg, the caller saves the trip. With no such transport nothing changes and the rules refuse it.
     */
    public function sync_dates(TrnDinasNewModel $trip): void
    {
        $leg = $trip->destinations->whereNull('canceled_at')->sortBy('seq')->first();
        $transports = $leg ? $leg->transports->whereNull('canceled_at') : collect();
        $candidate_travels = ($trip->candidate_travels ?? 1) === 1;
        $start = $transports
            ->filter(fn (mixed $row): bool => (bool) $row->transport_type?->is_intercity
                && $row->passengers->contains(fn (mixed $link): bool => $link->passenger && ! $link->passenger->canceled_at
                    && ($candidate_travels ? (bool) $link->passenger->is_candidate : (bool) $link->passenger->id_candidate_family)))
            ->map(fn (mixed $row): string => $this->date($row->departure_at))->min();
        if (! $start) {
            return;
        }

        $leg->departure_date = $start;
        if ($leg->isDirty()) {
            $leg->save();
        }
        $trip->start_date = $start;
        $trip->end_date = $transports->map(fn (mixed $row): string => $this->date($row->departure_at))
            ->concat($leg->hotels->whereNull('canceled_at')->map(fn (mixed $row): string => $this->date($row->check_out)))
            ->push($start)->max();
        $trip->end_date_estimated = 0;
    }

    private function date(mixed $value): string
    {
        return Carbon::parse($value)->format('Y-m-d');
    }

    #### ADDITIONS ####
    // The latest non-canceled MCU must be a pass; passing results have no booking deadline.
    private function passed_mcu(Collection $mcu): bool
    {
        $latest = $mcu->where('hasil', '!=', 'cancelled')->sortBy([['tanggal', 'desc'], ['id', 'desc']])->first();

        return $latest && in_array($latest->hasil, ['fit', 'fit_with_note'], true);
    }

    protected function passed_mcu_of(string $kode_candidate): bool
    {
        return $this->passed_mcu(TrnMcuModel::where('kode_candidate', $kode_candidate)->get());
    }

    /**
     * Refuses additions to a closed trip or when the latest MCU is not a pass. No-op on a normal trip.
     */
    public function refuse_if_add_closed(TrnDinasNewModel $trip): void
    {
        if ($trip->kode_candidate === null) {
            return;
        }
        if ($trip->finished_at || $trip->canceled_at || $trip->rejected_at) {
            throw DinasRefusal::key('trip_closed_nothing_to_add');
        }
        if (! $this->passed_mcu_of($trip->kode_candidate)) {
            throw DinasRefusal::key('candidate_mcu_not_pass');
        }
    }
}
