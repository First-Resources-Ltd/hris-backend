<?php

namespace App\Http\Controllers\Hris\Bridge;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Hris\HrisStop;
use App\Http\Controllers\Hris\NewEmployeeController;
use App\Services\Hris\AccessService;
use App\Services\Hris\Bridge\RecruitmentNewEmployee;
use App\Services\Hris\NewEmployeeService;
use App\Services\Hris\SchemaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The calls the recruitment portal made to the old api-hris, answered by HRIS New Employee (the user, 04-12-2026):
 * POST new_employee_form_validation_stage_1 / _2 check the candidate, POST new_employee_form saves the draft (Open, then HR
 * approves and posts it in HRIS as any new employee), GET new_employee/{id} gives its state. The answers keep the old shape:
 * {success, message, errors|data}, 400 when the data is refused. New Employee itself is not changed.
 */
class RecruitmentBridgeController extends Controller
{
    public function __construct(private RecruitmentNewEmployee $map, private NewEmployeeService $service, private AccessService $access, private SchemaService $schema)
    {
    }

    public function stage(Request $request, string $stage)
    {
        $type = config('hris_new_employee.type');
        if (! $this->access->canUse($request->attributes->get('hris_user'), $this->schema->menus($type)['edit'], 'Add')) {
            return $this->refused('You have no access to New Employee in HRIS.', null, 403);
        }
        try {
            $this->service->check($this->map->map($request->all()), [], $request->attributes->get('hris_user'), null);
        } catch (ValidationException $e) {
            return $this->refused("Stage $stage data is not valid", $e->errors());
        }

        return response()->json(['success' => true, 'message' => "Stage $stage data is valid"]);
    }

    public function store(Request $request)
    {
        $data = $this->map->map($request->all());
        // the same transfer sent again (a time-out on the portal side) gives the same draft
        $hash = md5(json_encode([$request->attributes->get('hris_user')->id, $request->all()]));
        $id = substr($hash, 0, 8).'-'.substr($hash, 8, 4).'-4'.substr($hash, 13, 3).'-a'.substr($hash, 17, 3).'-'.substr($hash, 20, 12);
        $answer = $this->call($request, 'store', ['request_id' => $id, 'data' => $data]);
        if ($answer instanceof JsonResponse) {
            return $answer;
        }

        return response()->json(['success' => true, 'message' => 'Save new employee successful', 'data' => ['id' => $answer['id'], 'number' => $answer['number'] ?? null]]);
    }

    public function show(Request $request, string $id)
    {
        if (! ctype_digit($id)) {
            return $this->refused('New employee not found');
        }
        $answer = $this->call($request, 'show', [], $id);
        if ($answer instanceof JsonResponse) {
            return $answer;
        }
        $status = match ($answer['status']) { 'Approved', 'Posted' => 'approved', 'Canceled' => 'canceled', default => 'open' };

        return response()->json(['success' => true, 'data' => ['id' => $answer['id'], 'status' => $status, 'hris_status' => $answer['status'],
            'number' => $answer['number'] ?? null, 'employee_no' => $answer['employee_no'] ?? null]]);
    }

    /** New Employee as HR would use it, with the rights of the HRIS user of the token. */
    private function call(Request $request, string $method, array $body, ?string $id = null): array|JsonResponse
    {
        $inner = Request::create('/hris-api/new-employees'.($id ? "/$id" : ''), $method === 'store' ? 'POST' : 'GET', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode($body));
        $inner->attributes->add($request->attributes->all());
        $inner->setJson(new \Symfony\Component\HttpFoundation\InputBag($body));
        try {
            $response = $id === null ? app(NewEmployeeController::class)->store($inner) : app(NewEmployeeController::class)->show($inner, $id);
        } catch (ValidationException $e) {
            return $this->refused('New employee data is not valid', $e->errors());
        } catch (HrisStop $e) {
            return $this->refused($e->status === 404 ? 'New employee not found' : $e->getMessage(), null, $e->status === 403 ? 403 : 400);
        }

        return $response->getData(true)['data'];
    }

    /** the old answer: 400 with the message and the errors per field */
    private function refused(string $message, ?array $errors = null, int $status = 400): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $status);
    }
}
