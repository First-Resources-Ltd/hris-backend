<?php

namespace App\Http\Requests;

use App\Http\Controllers\BaseController;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Validation\Validator;

class LoginRequest extends FormRequest
{
    protected $base;
    protected $allowed_app;

    public function __construct()
    {
        $this->base = new BaseController;
        $this->allowed_app = $this->base->get_allowed_app();
    }
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => 'required|string',
            'password' => 'required|string',
            'app_name' => [
                Rule::in($this->allowed_app)
            ],
            'notification_id' => 'present',
        ];
    }


    public function messages(): array
    {
        $allowed_app_str = $this->base->generateStringInSql($this->allowed_app);
        return [
            'app_name.in' => "App Name Only allowed ('$allowed_app_str')",
        ];
    }


    /**
     * Handle a failed validation attempt.
     *
     * @param  \Illuminate\Contracts\Validation\Validator  $validator
     * @return void
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    protected function failedValidation(Validator $validator)
    {
        $message = $validator->errors()->first();
        $this->base->jsonFalse($message);
    }
}
