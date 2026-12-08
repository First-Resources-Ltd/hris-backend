<?php

namespace App\Http\Controllers\Hris\Bridge;

use App\Http\Controllers\Controller;
use App\Services\Hris\Bridge\EssPayslip;
use Illuminate\Http\Request;

/**
 * The payslip in ESS (the user, 08-12-2026): only the own payslip of the logged-in employee (the NIK of the ESS login,
 * api-users-new app ess_mobile; BridgeToken :ess refuses a leaver or an unknown NIK). The salaries stay encrypted in HRIS.
 * Answers in the ESS shape {success, message, data}; data is null when that month and the month before have no posted payslip
 * (200, so it is not mistaken for a refused or switched-off bridge).
 */
class EssPayslipController extends Controller
{
    public function __construct(private EssPayslip $payslip)
    {
    }

    public function show(Request $request)
    {
        $v = validator($request->query(), ['month' => ['required', 'integer', 'between:1,12'], 'year' => ['required', 'integer', 'between:2000,2100']]);
        if ($v->fails()) {
            return response()->json(['success' => false, 'message' => $v->errors()->first(), 'errors' => $v->errors(), 'data' => []], 422);
        }
        $slip = $this->payslip->forMonth($request->attributes->get('hris_employee'), (int) $request->query('year'), (int) $request->query('month'));
        if ($slip === null) {
            return response()->json(['success' => true, 'message' => 'No posted payslip for this month.', 'data' => null], 200, ['Cache-Control' => 'no-store']);
        }

        return response()->json(['success' => true, 'message' => 'OK', 'data' => $slip], 200, ['Cache-Control' => 'no-store']);
    }
}
