<?php

namespace App\Http\Controllers;

use App\Services\PayslipPdfService;
use App\Services\PayslipService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

class PayslipController extends BaseController
{
    public function payslip_gaji(Request $request): void
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        [$month, $year] = $this->monthAndYear($request);

        $payslip = (new PayslipService())->forMonth((string) $nik, $year, $month);

        if ($payslip === null) {
            $this->jsonFalse(__('domain.payslip_not_found'), 404);
        }

        $res['message'] = __('domain.payslip_loaded');
        $res['data'] = $payslip;
        $this->jsonTrue($res);
    }

    /** The same slip as payslip_gaji, drawn as a PDF file. Errors stay JSON (jsonFalse). */
    public function payslip_gaji_pdf(Request $request): Response
    {
        $token = $request->bearerToken();
        $nik = $this->getNik($token);

        [$month, $year] = $this->monthAndYear($request);

        $pdf = (new PayslipPdfService())->render((string) $nik, $year, $month);

        if ($pdf === null) {
            $this->jsonFalse(__('domain.payslip_not_found'), 404);
        }

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="payslip-' . sprintf('%04d-%02d', $year, $month) . '.pdf"',
        ]);
    }

    /**
     * Validated month and year of the request; answers 422 and ends the request when they are wrong.
     *
     * @return array{0: int, 1: int} [month, year]
     */
    private function monthAndYear(Request $request): array
    {
        $validated = Validator::make($request->all(), [
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2000,2100',
        ]);

        if ($validated->fails()) {
            $this->jsonFalse([
                'success' => false,
                'message' => __('domain.validation_error_2aa2d0'),
                'errors'  => $validated->errors()
            ], 422);
        }

        return [(int) $request->input('month'), (int) $request->input('year')];
    }
}
