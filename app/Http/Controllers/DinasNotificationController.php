<?php

namespace App\Http\Controllers;

use App\Services\DinasBookingService;
use App\Services\DinasInboxService;
use Illuminate\Http\Request;

/** The caller's own inbox: person events for them, plus OM events while they hold an OM seat. */
class DinasNotificationController extends DinasOMController
{
    public function index(Request $request): void
    {
        $nik = (string) $this->getNik($request->bearerToken());
        $inbox = new DinasInboxService();
        $visible = $inbox->visible($nik, (new DinasBookingService())->is_om($nik));
        $unread_count = $inbox->unread(clone $visible, $nik)->count();
        $query = (clone $visible)->orderByDesc('id');
        if ($request->query('unread') === '1') {
            $inbox->unread($query, $nik);
        }
        $page = $query->paginate(20);
        $this->jsonTrue(['data' => $inbox->present($page->getCollection(), $nik), 'unread_count' => $unread_count,
            'current_page' => $page->currentPage(), 'total_page' => $page->lastPage()]);
    }

    /** Body: ids (list of notification ids) or all = true. Only this user's read state changes. */
    public function read(Request $request): void
    {
        $nik = (string) $this->getNik($request->bearerToken());
        $input = $request->all();
        $all = ($input['all'] ?? false) === true;
        $ids = $input['ids'] ?? null;
        if (! $all && (! is_array($ids) || $ids === [] || array_filter($ids, fn ($id): bool => ! is_int($id)) !== [])) {
            $this->jsonFalse(['message' => 'Ids must be a list of notification ids, or all must be true!']);
        }
        $inbox = new DinasInboxService();
        $count = $inbox->mark_read($inbox->visible($nik, (new DinasBookingService())->is_om($nik)), $nik, $all ? null : $ids);
        $this->jsonTrue(['message' => 'Notifications marked as read', 'marked' => $count]);
    }
}
