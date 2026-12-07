<?php

namespace App\Http\Controllers;

use App\Models\TrnDinasChangeLogModel;
use App\Services\DinasBookingService;
use App\Services\DinasChangeLogService;
use Carbon\Carbon;
use Illuminate\Http\Request;

class DinasChangeLogController extends DinasOMController
{
    public function index(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $this->answer_refusal(fn () => (new DinasBookingService())->refuse_unless_om($by));
        $trip = $this->find_trip($request->query('id_dinas', ''));
        $logs = TrnDinasChangeLogModel::where('id_dinas', $trip->id)->orderByDesc('id')->paginate(20);
        $this->jsonTrue(['data' => (new DinasChangeLogService())->present($logs->getCollection()), 'current_page' => $logs->currentPage(), 'total_page' => $logs->lastPage()]);
    }

    public function seen(Request $request): void
    {
        $by = (string) $this->getNik($request->bearerToken());
        $this->answer_refusal(fn () => (new DinasBookingService())->refuse_unless_om($by));
        $this->in_transaction(function () use ($request, $by): void {
            $trip = $this->lock_trip($request->input('id_dinas', ''));
            TrnDinasChangeLogModel::where('id_dinas', $trip->id)->whereNull('seen_by_om_at')
                ->update(['seen_by_om_at' => Carbon::now(), 'seen_by_om_by' => $by]);
        }, 'Failed to mark dinas changes as seen');
        $this->jsonTrue(['message' => 'Dinas changes marked as seen']);
    }
}
