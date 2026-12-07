<?php

namespace App\Http\Controllers;

use App\Models\TrnTemplateReportPdcModel;
use App\Services\PdcReportService;
use Illuminate\Http\Request;

/**
 * PDC report builder: one row per employee, fields picked from the Personal Data Center catalog.
 * Design: docs/superpowers/specs/2026-11-14-pdc-report-builder-design.md, API: docs/api/report/pdc_report_builder.md
 */
class PdcReportController extends BaseController
{
    ## Categories, subcategories and fields the user can pick, and the criteria operators
    public function get_pdc_report_catalog(): void
    {
        $catalog = PdcReportService::make()->catalog();

        $this->jsonTrue([
            'message' => 'PDC report catalog retrieved successfully',
            'data' => [
                'categories' => $catalog->tree(),
                'operators' => $catalog->operators(),
            ],
        ]);
    }

    ## One page of a report, from a config in the body or from a saved template (id_template_report_pdc).
    ## as_at in the body replaces the as_at of the config, so a saved report can be read at another date.
    public function pdc_report_preview(Request $request): void
    {
        $input = $request->all();
        $service = PdcReportService::make();

        $idTemplate = $input['id_template_report_pdc'] ?? null;
        if ($idTemplate !== null && $idTemplate !== '') {
            /** @var ?TrnTemplateReportPdcModel $template */
            $template = TrnTemplateReportPdcModel::find($idTemplate);
            if (! $template) {
                $this->jsonFalse(['message' => 'Template report not found']);
            }
            $config = $this->decode_config($template->config);
        } else {
            $config = $this->decode_config($input['config'] ?? null);
        }
        if ($config === null) {
            $this->jsonFalse(['message' => 'config is required and must be a JSON object!']);
        }
        if (isset($input['as_at'])) {
            $config['as_at'] = $input['as_at'];
        }

        $prepared = $service->prepare($config, $reason);
        if ($prepared === null) {
            $this->jsonFalse(['message' => $reason]);
        }

        $page = max(1, (int) ($input['page'] ?? 1));
        $limit = (int) ($input['limit'] ?? 0);
        $limit = $limit < 1 ? PdcReportService::PAGE_SIZE : min($limit, PdcReportService::MAX_PAGE_SIZE);

        $data = $service->run($prepared, $page, $limit, $reason);
        if ($data === null) {
            $this->jsonFalse(['message' => $reason]);
        }

        $this->jsonTrue(['message' => 'Report preview retrieved successfully', 'data' => $data]);
    }

    ## Saved reports, newest first. The config is read with get_template_pdc_report_detail
    public function get_template_pdc_report(): void
    {
        $templates = TrnTemplateReportPdcModel::orderByDesc('id')->get(['id', 'nama', 'created_by', 'created_at', 'updated_by', 'updated_at']);

        $this->jsonTrue(['message' => 'Template report retrieved successfully', 'data' => $templates]);
    }

    public function get_template_pdc_report_detail(Request $request): void
    {
        /** @var ?TrnTemplateReportPdcModel $template */
        $template = TrnTemplateReportPdcModel::find($request->input('id'));
        if (! $template) {
            $this->jsonFalse(['message' => 'Template report not found']);
        }

        $this->jsonTrue([
            'message' => 'Template report retrieved successfully',
            'data' => [
                'id' => $template->id,
                'nama' => $template->nama,
                'config' => $this->decode_config($template->config),
                'created_by' => $template->created_by,
                'created_at' => $template->created_at,
                'updated_by' => $template->updated_by,
                'updated_at' => $template->updated_at,
            ],
        ]);
    }

    public function insert_template_pdc_report(Request $request): void
    {
        $input = $request->all();
        $nama = $this->template_name($input['nama'] ?? null);
        $config = $this->checked_config($input['config'] ?? null);
        $nik = $this->getNik($request->bearerToken());

        if (TrnTemplateReportPdcModel::where('nama', $nama)->where('created_by', $nik)->exists()) {
            $this->jsonFalse(['message' => 'nama already exists!']);
        }

        $model = new TrnTemplateReportPdcModel;
        $model->nama = $nama;
        $model->config = json_encode($config);
        $model->created_by = $nik;
        $model->updated_by = $nik;
        $model->save();

        $this->jsonTrue(['message' => 'Template report created successfully', 'data' => ['id' => $model->id]]);
    }

    public function update_template_pdc_report(Request $request): void
    {
        $input = $request->all();

        /** @var ?TrnTemplateReportPdcModel $model */
        $model = TrnTemplateReportPdcModel::find($input['id'] ?? null);
        if (! $model) {
            $this->jsonFalse(['message' => 'Template report not found']);
        }
        $nama = $this->template_name($input['nama'] ?? $model->nama);
        $config = $this->checked_config($input['config'] ?? $this->decode_config($model->config));
        $nik = $this->getNik($request->bearerToken());

        if (TrnTemplateReportPdcModel::where('nama', $nama)->where('created_by', $model->created_by)->where('id', '!=', $model->id)->exists()) {
            $this->jsonFalse(['message' => 'nama already exists!']);
        }

        $model->nama = $nama;
        $model->config = json_encode($config);
        $model->updated_by = $nik;
        $model->save();

        $this->jsonTrue(['message' => 'Template report updated successfully', 'data' => ['id' => $model->id]]);
    }

    public function delete_template_pdc_report(Request $request): void
    {
        /** @var ?TrnTemplateReportPdcModel $model */
        $model = TrnTemplateReportPdcModel::find($request->input('id'));
        if (! $model) {
            $this->jsonFalse(['message' => 'Template report not found']);
        }
        $model->delete();

        $this->jsonTrue(['message' => 'Template report deleted successfully']);
    }

    //# config comes as an object, or as a JSON text (a saved one). Null when it is neither
    /** @return ?array<string, mixed> */
    private function decode_config(mixed $config): ?array
    {
        if (is_string($config)) {
            $config = json_decode($config, true);
        }

        return is_array($config) ? $config : null;
    }

    private function template_name(mixed $nama): string
    {
        if (! is_string($nama) || trim($nama) === '' || mb_strlen($nama) > 100) {
            $this->jsonFalse(['message' => 'nama is required (max 100 characters)!']);
        }

        return trim($nama);
    }

    //# A config is saved only when it passes the same check as a run. Only the keys of the format are kept
    /** @return array<string, mixed> */
    private function checked_config(mixed $config): array
    {
        $config = $this->decode_config($config);
        if ($config === null) {
            $this->jsonFalse(['message' => 'config is required and must be a JSON object!']);
        }
        $prepared = PdcReportService::make()->prepare($config, $reason);
        if ($prepared === null) {
            $this->jsonFalse(['message' => $reason]);
        }

        return [
            'version' => 1,
            //# an empty as_at is saved as null: the report is read as at today each time
            'as_at' => ($config['as_at'] ?? '') === '' ? null : $config['as_at'],
            'mode' => $prepared['mode'],
            'status' => $prepared['status'],
            'fields' => array_map(fn (array $pick): array => array_filter(
                ['id' => $pick['def']['id'], 'label' => $pick['label'], 'mode' => $pick['mode']],
                fn (mixed $value): bool => $value !== null
            ), $prepared['fields']),
            'criteria' => array_map(fn (array $item): array => array_filter(
                ['field' => $item['def']['id'], 'operator' => $item['operator'], 'value' => $item['value']],
                fn (mixed $value): bool => $value !== null
            ), $prepared['criteria']),
            'sort' => array_map(fn (array $item): array => ['field' => $item['def']['id'], 'dir' => $item['dir']], $prepared['sort']),
        ];
    }
}
