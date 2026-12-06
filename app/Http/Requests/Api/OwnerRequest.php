<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/** A request with no body that only the owner of the household may make. */
class OwnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('householdId')->pivot->role === 'owner';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
