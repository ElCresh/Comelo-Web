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

                if ($result->valid && $validator->errors()->isEmpty()) {
                    $this->afterContract($validator);
                }
            },
        ];
    }

    /**
     * Checks what the schema cannot express (uniqueness, passwords, ...). Runs only when the
     * body matches the contract, so validated() has the documented shape.
     */
    protected function afterContract(Validator $validator): void
    {
        //
    }

    /**
     * The decoded body as an array (objects become associative arrays).
     *
     * @param  array-key|null  $key
     */
    public function validated($key = null, $default = null): mixed
    {
        $body = json_decode(json_encode($this->body(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);

        return data_get(is_array($body) ? $body : [], $key, $default);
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
