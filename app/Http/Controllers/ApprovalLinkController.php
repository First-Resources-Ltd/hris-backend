<?php

namespace App\Http\Controllers;

use App\Mail\ESSEmail;
use App\Services\ApprovalEmailService;
use App\Services\ApprovalLinkService;
use App\Services\ApprovalRefusal;
use App\Services\DinasRefusal;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Public pages behind the Approve / Reject buttons of an approval request email. The token in the URL is the only credential.
 * Approve applies on GET (owner decision), so HEAD and browser prefetch requests never act. Reject asks for a reason (POST).
 */
class ApprovalLinkController extends Controller
{
    public function __construct(private ApprovalLinkService $links = new ApprovalLinkService())
    {
    }

    // GET approval/{token}: Approve applies the approval now; Reject shows the reason form.
    public function show(Request $request, string $token)
    {
        if ($request->isMethod('HEAD')) {
            return $this->secure(response('', 200));
        }
        if ($this->is_prefetch($request)) {
            return $this->result(null, __('email.approval.page.open_link'), __('email.approval.page.open_link_text'));
        }

        try {
            $row = $this->links->open($token);
            if ($row->action === 'reject') {
                $this->links->precheck($row);

                return $this->form($row);
            }
            $this->links->claim($row, $request);

            return $this->result(true, __('email.approval.page.approved'), $this->links->decide($row, null));
        } catch (DinasRefusal|ApprovalRefusal $e) {
            return $this->result(false, __('email.approval.page.not_done'), $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e);
        }
    }

    // POST approval/{token}: the reject button's page, with the reason.
    public function reject(Request $request, string $token)
    {
        try {
            $row = $this->links->open($token);
            if ($row->action !== 'reject') {
                throw DinasRefusal::key('approval_link_invalid');
            }
            $this->links->precheck($row);
            $reason = trim((string) $request->input('reason', ''));
            if ($reason === '') {
                return $this->form($row, __('email.approval.page.reason_required'));
            }
            $this->links->claim($row, $request);

            return $this->result(true, __('email.approval.page.rejected'), $this->links->decide($row, $reason));
        } catch (DinasRefusal|ApprovalRefusal $e) {
            return $this->result(false, __('email.approval.page.not_done'), $e->getMessage());
        } catch (Throwable $e) {
            return $this->failed($e);
        }
    }

    private function form($row, ?string $error = null): Response
    {
        $described = (new ApprovalEmailService())->describe($row->request_type, $row->request_id, ESSEmail::normalize_locale(app()->getLocale()), $row->step);
        if (! $described) {
            throw DinasRefusal::key('approval_request_not_found');
        }
        [$title, , $details] = $described;

        return $this->secure(response()->view('approval.reject', ['title' => $title, 'details' => $details, 'error' => $error]));
    }

    private function result(?bool $ok, string $title, string $message): Response
    {
        return $this->secure(response()->view('approval.result', ['ok' => $ok, 'title' => $title, 'message' => $message]));
    }

    private function failed(Throwable $e): Response
    {
        Log::error("Approval link failed: {$e->getMessage()}", ['exception' => $e]);

        return $this->result(false, __('email.approval.page.failed'), __('email.approval.page.failed_text'));
    }

    // Mail scanners and browsers prefetch links in the background; that must not approve anything.
    private function is_prefetch(Request $request): bool
    {
        return str_contains(strtolower($request->header('Purpose', '').$request->header('Sec-Purpose', '').$request->header('X-Moz', '')), 'prefetch');
    }

    // The token is in the URL: keep it out of Referer headers, search indexes, caches and frames.
    private function secure(Response $response): Response
    {
        return $response->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow',
            'X-Frame-Options' => 'DENY',
            'Content-Security-Policy' => "frame-ancestors 'none'",
        ]);
    }
}
