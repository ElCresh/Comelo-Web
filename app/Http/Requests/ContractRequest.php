<?php

namespace App\Http\Requests;

use App\Domain\Contract\ContractValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use stdClass;

/**
 * A request whose JSON body is validated against a schema of the API contract.
 *
 * Failures are reported in Laravel's validation format (422, "message", "errors"),
 * with messages from lang/{locale}/contract.php keyed by dot path.
 */
abstract class ContractRequest extends FormRequest
{
    /**
     * Name of the schema in components.schemas, e.g. "HouseholdCreate".
     */
    abstract protected function schema(): string;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Shape rules come from the contract; subclasses add only what a schema cannot express.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $result = $this->container->make(ContractValidator::class)->validate($this->body(), $this->schema());

                foreach ($result->errors as $key => $messages) {
                    foreach ($messages as $message) {
                        $validator->errors()->add($key, $message);
                    }
                }
            },
        ];
    }

    /**
     * The request body as decoded JSON, keeping objects distinct from arrays.
     * A missing body is an empty object.
     */
    protected function body(): mixed
    {
        $content = $this->getContent();
        $input = $this->getInputSource()->all();

        if (trim($content) === '') {
            return $input === [] ? new stdClass : $input;
        }

        if ($this->isJson()) {
            $decoded = json_decode($content, false);

            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        return $input;
    }
}
