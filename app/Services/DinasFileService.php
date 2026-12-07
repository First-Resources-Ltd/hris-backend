<?php

// Keep in sync with api-employee-self-service/app/Services/DinasFileService.php

namespace App\Services;

use App\Models\TrnDinasFileModel;
use Illuminate\Support\Collection;

// Booking / ticket files of a Dinas, one trn_dinas_file row per file. Names on disk follow the dinas id:
// DNS/2026/11/00007 + seq 3 -> "DNS/2026/11/00007_3" (the extension is added by validate_upload_path()).
class DinasFileService
{
    // First free number for the next upload of this owner type on this dinas.
    public function next_seq(string $id_dinas, string $owner_type): int
    {
        return (int) TrnDinasFileModel::where('id_dinas', $id_dinas)->where('owner_type', $owner_type)->max('seq') + 1;
    }

    // The id passed to BaseController::replace_trn_file(): keeps the dinas id folders, ends in {suffix}_{seq}.
    public function file_id(string $id_dinas, int $seq): string
    {
        return $id_dinas.'_'.$seq;
    }

    // Saves the row of one stored file. $path is what replace_trn_file() returned; $id_round is the booking round it belongs to.
    public function record(string $id_dinas, int $id_round, string $owner_type, int $owner_id, int $seq, string $path, ?string $file_name, string $by): TrnDinasFileModel
    {
        $file = new TrnDinasFileModel();
        $file->id_dinas = $id_dinas;
        $file->id_round = $id_round;
        $file->owner_type = $owner_type;
        $file->owner_id = $owner_id;
        $file->seq = $seq;
        $file->file_path = $path;
        $file->file_name = $file_name;
        $file->created_at = now();
        $file->created_by = $by;
        $file->save();

        return $file;
    }

    /** @return Collection<int, TrnDinasFileModel> files of one owner in upload order */
    public function list(string $owner_type, int $owner_id): Collection
    {
        return TrnDinasFileModel::where('owner_type', $owner_type)->where('owner_id', $owner_id)->orderBy('seq')->get();
    }

    /** @return array<int, string> every stored path made in one round (booking and tickets), for the allowed-file checks */
    public function round_paths(int $id_round): array
    {
        return TrnDinasFileModel::where('id_round', $id_round)->pluck('file_path')->all();
    }
}
