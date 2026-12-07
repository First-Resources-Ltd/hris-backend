<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

trait DinasRequestValidation
{
    protected function validated_request(Request $request, array $rules): array
    {
        try {
            return Validator::make($request->all(), $rules)->validate();
        } catch (ValidationException $e) {
            $this->jsonFalse(['message' => $e->getMessage(), 'errors' => $e->errors()], 422);

            return [];
        }
    }
}
