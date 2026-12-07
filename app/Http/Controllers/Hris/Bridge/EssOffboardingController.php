<?php

namespace App\Http\Controllers\Hris\Bridge;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Hris\HrisStop;
use App\Services\Hris\ModuleStore;
use App\Services\Hris\Offboarding;
use App\Services\Hris\OffboardingTasks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The exit clearance and the exit interview in ESS (the user, 05-12-2026): the leaver sees the own checklist and answers
 * the own interview; a PIC writes the comment of the activity and submits it (one person for all, who submitted is recorded); the direct
 * superior fills the completion date when every activity is submitted; the HRD PIC answers the HRD part of the interview.
 * The employee is the NIK of the ESS login (api-users-new, app ess_mobile).
 */
class EssOffboardingController extends Controller
{
    public function __construct(private ModuleStore $store, private OffboardingTasks $tasks)
    {
    }

    /** the employee may still use ESS: the bridge (BridgeToken :ess) already refused a leaver or an unknown NIK */
    public function access(Request $request)
    {
        return response()->json(['success' => true, 'data' => ['active' => true]]);
    }

    public function tasks(Request $request)
    {
        return $this->ok($this->tasks->tasks($this->me($request)));
    }

    /** a PIC submits the activity with a comment; it is Done on the day of the submit */
    public function submit(Request $request, int $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1'], 'kegiatan_no' => ['required', 'integer', 'min:1'], 'comment' => ['required', 'string', 'max:2000']]);
        $x = $this->me($request);

        return DB::connection('hris')->transaction(function () use ($v, $x, $id) {
            [$row, $f, $l] = $this->sheet($id, $v['version']);
            $items = json_decode((string) ($f['items'] ?? '[]'), true) ?: [];
            if (! array_filter($items, fn ($i) => $this->tasks->isPic($x, $i, $l))) {
                throw new HrisStop(403, 'NOT_PIC', 'You are not a PIC of this exit clearance.');
            }
            $items = $this->tasks->submit($items, (int) $v['kegiatan_no'], $v['comment'], ['no' => $x->employee_no, 'name' => (string) $x->full_name, 'via' => 'ESS'], fn ($i) => $this->tasks->isPic($x, $i, $l));

            return $this->ok(['status' => $this->tasks->saveSheet($row, $f, $items, (object) ['id' => null]), 'progress' => OffboardingTasks::progress($items)]);
        });
    }

    public function confirm(Request $request, int $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1'], 'completion_date' => ['required', 'date_format:Y-m-d']]);
        $x = $this->me($request);

        return DB::connection('hris')->transaction(function () use ($v, $x, $id) {
            [$row, $f, $l] = $this->sheet($id, $v['version']);
            if (! \App\Services\Hris\DirectSuperior::is($x, $l)) {
                throw new HrisStop(403, 'NOT_SUPERIOR', 'Only the direct superior of the employee fills the completion date.');
            }
            $items = json_decode((string) ($f['items'] ?? '[]'), true) ?: [];
            if (array_filter($items, fn ($i) => $i['status'] === 'Pending')) {
                throw new HrisStop(409, 'NOT_DONE', 'Some items of the exit clearance are not signed yet.');
            }
            $f = ['completion_date' => $v['completion_date'], 'confirmed_by' => $x->employee_no, 'confirmed_name' => (string) $x->full_name, 'confirmed_via' => 'ESS'] + $f;

            return $this->ok(['status' => $this->tasks->saveSheet($row, $f, $items, (object) ['id' => null])]);
        });
    }

    public function answers(Request $request, int $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1'], 'part' => ['required', 'in:employee,hrd'], 'answers' => ['present', 'array', 'max:200'],
            'answers.*' => ['nullable'], 'answers.*.*' => ['nullable', 'string', 'max:1000']]);
        $x = $this->me($request);

        return DB::connection('hris')->transaction(function () use ($v, $x, $id) {
            $row = $this->store->query(Offboarding::INTERVIEW)->where('id', $id)->where('status', 'Open')->lockForUpdate()->first();
            if (! $row) {
                throw new HrisStop(404, 'NOT_FOUND', 'This exit interview is not open.');
            }
            if ((int) $row->version !== (int) $v['version']) {
                throw new HrisStop(409, 'CHANGED', 'Someone else changed this record. Reload it and try again.');
            }
            $f = $this->store->fields($row);
            $two = ($f['responden'] ?? '') === 'Employee and HRD';
            $mine = (int) $row->employee_id === (int) $x->id;
            $may = $v['part'] === 'employee' ? $mine && ($f['employee_done'] ?? '') === '' : $two && ! $mine && ($f['hrd_done'] ?? '') === '' && $this->tasks->isInterviewer($x, $f);
            if (! $may) {
                throw new HrisStop(403, 'NOT_YOURS', 'This exit interview is not yours to answer.');
            }

            return $this->ok(['status' => $this->tasks->answer($row, $f, $v['part'], $v['answers'], date('Y-m-d'), (string) $x->full_name, (object) ['id' => null])]);
        });
    }

    /** the open clearance sheet of the setup form, locked, with its fields and the leaver */
    private function sheet(int $id, int $version): array
    {
        $row = $this->store->query(Offboarding::SHEET)->where('id', $id)->where('status', 'Open')->lockForUpdate()->first();
        if (! $row) {
            throw new HrisStop(404, 'NOT_FOUND', 'This exit clearance is not open.');
        }
        if ((int) $row->version !== $version) {
            throw new HrisStop(409, 'CHANGED', 'Someone else changed this record. Reload it and try again.');
        }

        return [$row, $this->store->fields($row), DB::connection('hris')->table('employees')->where('id', $row->employee_id)->first()];
    }

    /** answers in the ESS shape {success, message, errors}: a refused change is not a server error */
    public function callAction($method, $parameters)
    {
        try {
            return parent::callAction($method, $parameters);
        } catch (ValidationException $e) {
            return response()->json(['success' => false, 'message' => collect($e->errors())->flatten()->first() ?? 'Not valid', 'errors' => $e->errors(), 'data' => []], 422);
        } catch (HrisStop $e) {
            return response()->json(['success' => false, 'code' => $e->errorCode, 'message' => $e->getMessage(), 'data' => []], $e->status);
        }
    }

    private function me(Request $request): object
    {
        return $request->attributes->get('hris_employee');
    }

    private function ok(array $data)
    {
        return response()->json(['success' => true, 'message' => 'OK', 'data' => $data]);
    }
}
