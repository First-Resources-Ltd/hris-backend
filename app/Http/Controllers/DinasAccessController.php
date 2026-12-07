<?php

namespace App\Http\Controllers;

use App\Services\DinasAccessPermissionService;
use App\Services\DinasConfigurationService;
use App\Services\DinasSpecialAccessService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class DinasAccessController extends BaseController
{
    public function employee_option(Request $request): void
    {
        $this->respond(function () use ($request): array {
            $input = $request->validate([
                'text' => 'sometimes|nullable|string|max:100', 'page' => 'sometimes|integer|min:1',
                'limit' => 'sometimes|integer|min:1|max:100',
            ]);
            $actor = (string) $request->attributes->get('nik', '');
            if ($actor === '') {
                throw new HttpException(401, 'Authentication is required');
            }
            $data = app(DinasSpecialAccessService::class)->options_for(
                $actor, $input['text'] ?? '', (int) ($input['page'] ?? 1), (int) ($input['limit'] ?? 50),
            );

            return ['data' => $data->items(), 'current_page' => $data->currentPage(), 'total_page' => $data->lastPage(), 'total' => $data->total()];
        });
    }

    public function special_access(Request $request, ?int $id = null): void
    {
        // The permission feature keeps its old name (dinas_target_access) so stored role grants still match.
        $this->configuration($request, 'special_access', 'dinas_target_access', $id);
    }

    public function golden_ticket(Request $request, ?int $id = null): void
    {
        $this->configuration($request, 'golden_ticket', 'dinas_golden_ticket', $id);
    }

    private function configuration(Request $request, string $resource, string $feature, ?int $id = null): void
    {
        $this->respond(function () use ($request, $resource, $feature, $id): array {
            $actor = (string) $request->attributes->get('nik', '');
            $action = match ($request->method()) {
                'GET', 'HEAD' => 'view', 'POST' => 'create', 'PUT' => 'edit', 'DELETE' => 'delete',
                default => throw new HttpException(405, 'Method not allowed'),
            };
            $prefix = (string) config('dinas.access_prefix');
            app(DinasAccessPermissionService::class)->require_key($actor, (string) $request->bearerToken(), $prefix.'.'.$feature.'.'.$action);
            $service = app(DinasConfigurationService::class);
            $data = match ($action) {
                'view' => $id === null ? $service->listing($resource, $request->query()) : $service->find($resource, $id),
                'create' => $service->create($resource, $request->all(), $actor),
                'edit' => $service->update($resource, $id ?? 0, $request->all(), $actor),
                'delete' => $this->deactivate($service, $resource, $id ?? 0, $actor),
            };

            return ['data' => $data];
        });
    }

    private function respond(callable $work): void
    {
        try {
            $payload = $work();
        } catch (ValidationException $e) {
            $this->jsonFalse(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);

            return;
        } catch (HttpExceptionInterface $e) {
            $this->jsonFalse($e->getMessage(), $e->getStatusCode());

            return;
        }
        $this->jsonTrue($payload);
    }

    private function deactivate(DinasConfigurationService $service, string $resource, int $id, string $actor): null
    {
        $service->deactivate($resource, $id, $actor);

        return null;
    }
}
