<?php

namespace App\Http\Requests\Api;

use App\Domain\Households\RequireOwner;
use Illuminate\Foundation\Http\FormRequest;

/** A request with no body that only the owner of the household may make. */
class OwnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Runs before validation, so a non-owner gets 403 whatever the body.
        app(RequireOwner::class)($this->route('householdId'), $this->user());

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
