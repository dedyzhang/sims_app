<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Isian POST /api/mobile/auth/login dari APK Android (kontrak FL 07-12-2026):
 * credential, method ("password"|"pin"), password ATAU pin sesuai method, remember (hanya
 * berlaku utk password), fcm_token (opsional), enroll_biometric (opsional).
 */
class MobileLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'credential' => ['required', 'string', 'max:191'],
            'method' => ['required', Rule::in(['password', 'pin'])],
            'password' => ['exclude_unless:method,password', 'required', 'string', 'max:255'],
            'pin' => ['exclude_unless:method,pin', 'required', 'digits:6'],
            'remember' => ['nullable', 'boolean'],
            'fcm_token' => ['nullable', 'string', 'max:512'],
            'enroll_biometric' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'credential.required' => 'Username / NIK / NIS wajib diisi.',
            'method.required' => 'Metode login wajib diisi.',
            'method.in' => 'Metode login harus password atau pin.',
            'password.required' => 'Password wajib diisi.',
            'pin.required' => 'PIN wajib diisi.',
            'pin.digits' => 'PIN harus 6 digit angka.',
            'fcm_token.max' => 'Token notifikasi terlalu panjang.',
        ];
    }
}
