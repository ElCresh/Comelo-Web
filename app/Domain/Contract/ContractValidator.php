<?php

namespace App\Domain\Contract;

use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;
use Opis\JsonSchema\Errors\ValidationError;
use Opis\JsonSchema\JsonPointer;
use Opis\JsonSchema\Validator;
use stdClass;

/**
 * Validates values against the JSON Schemas of the contract (components.schemas of openapi.yaml).
 */
class ContractValidator
{
    /**
     * Base URI under which the contract components are registered, so that the
     * document's local references (#/components/schemas/...) resolve.
     */
    public const BASE_ID = 'https://comelo.invalid/contract';

    private const MAX_ERRORS = 100;

    private ?Validator $validator = null;

    /**
     * @var array<string, string>|null Operation type => schema name.
     */
    private ?array $operationSchemas = null;

    public function __construct(private readonly Contract $contract) {}

    /**
     * Validates a value against a schema of components.schemas, e.g. "SyncRequest".
     *
     * Arrays are read as JSON: lists become arrays, other arrays objects; an empty
     * array at the top level is an empty object. Pass decoded JSON objects to be exact.
     */
    public function validate(mixed $value, string $schema): ContractResult
    {
        if (! array_key_exists($schema, $this->contract->document()['components']['schemas'] ?? [])) {
            throw new InvalidArgumentException("Unknown contract schema [{$schema}].");
        }

        return $this->run($value === [] ? new stdClass : $value, (object) ['$ref' => self::BASE_ID.'#/components/schemas/'.$schema]);
    }

    /**
     * Validates a value against the schema found at a JSON pointer of the document,
     * e.g. a response schema under /paths. Pass decoded JSON (objects as stdClass).
     */
    public function validateAt(mixed $value, string $pointer): ContractResult
    {
        $parsed = JsonPointer::parse($pointer);
        $schema = $parsed?->isAbsolute() ? $parsed->data($this->contract->documentObject(), null, $this) : $this;

        if ($schema === $this || ! (is_object($schema) || is_bool($schema))) {
            throw new InvalidArgumentException("No contract schema at [{$pointer}].");
        }

        return $this->run($value, is_bool($schema) ? $schema : $this->absoluteRefs($schema));
    }

    /**
     * Validates an operation against the schema of its type (discriminator of Operation).
     *
     * Pass the decoded JSON object to tell an empty object from an empty list in "data".
     *
     * @param  array<string, mixed>|object  $operation
     */
    public function validateOperation(array|object $operation): ContractResult
    {
        $type = is_array($operation) ? ($operation['type'] ?? null) : ($operation->type ?? null);

        if (! is_string($type) || ! $this->knowsOperationType($type)) {
            return ContractResult::invalid(['type' => [$this->message('enum', 'type')]]);
        }

        return $this->validate($operation, $this->operationSchemas()[$type]);
    }

    public function knowsOperationType(string $type): bool
    {
        return array_key_exists($type, $this->operationSchemas());
    }

    /**
     * @return array<string, string>
     */
    private function operationSchemas(): array
    {
        if ($this->operationSchemas !== null) {
            return $this->operationSchemas;
        }

        $mapping = $this->contract->document()['components']['schemas']['Operation']['discriminator']['mapping'] ?? [];
        $schemas = [];

        foreach ($mapping as $type => $ref) {
            $schemas[(string) $type] = substr($ref, strlen('#/components/schemas/'));
        }

        return $this->operationSchemas = $schemas;
    }

    private function run(mixed $value, bool|stdClass $schema): ContractResult
    {
        $result = $this->validator()->validate($this->toJson($value), $schema);

        if ($result->isValid()) {
            return ContractResult::valid();
        }

        $errors = [];
        $this->collect($result->error(), $errors);

        return ContractResult::invalid($errors);
    }

    private function validator(): Validator
    {
        if ($this->validator !== null) {
            return $this->validator;
        }

        $validator = new Validator(max_errors: self::MAX_ERRORS, stop_at_first_error: false);

        // "default" documents the server's value; it must not fill in a missing required property.
        $validator->parser()->setOption('allowDefaults', false);

        $validator->resolver()->registerRaw((object) [
            '$schema' => 'https://json-schema.org/draft/2020-12/schema',
            '$id' => self::BASE_ID,
            'components' => $this->contract->documentObject()->components,
        ], self::BASE_ID);

        return $this->validator = $validator;
    }

    /**
     * Converts PHP arrays into the JSON data model used by the validator.
     */
    private function toJson(mixed $value): mixed
    {
        if (is_array($value) || is_object($value)) {
            return json_decode(json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION), false, flags: JSON_THROW_ON_ERROR);
        }

        return $value;
    }

    /**
     * Rewrites the document's local references (#/...) of an inline schema to the registered base.
     */
    private function absoluteRefs(mixed $schema): mixed
    {
        if (is_array($schema)) {
            return array_map($this->absoluteRefs(...), $schema);
        }

        if (! $schema instanceof stdClass) {
            return $schema;
        }

        $copy = new stdClass;

        foreach (get_object_vars($schema) as $key => $item) {
            $copy->{$key} = $key === '$ref' && is_string($item) && str_starts_with($item, '#')
                ? self::BASE_ID.$item
                : $this->absoluteRefs($item);
        }

        return $copy;
    }

    /**
     * Flattens opis errors into translated messages keyed by dot path.
     *
     * Errors that only wrap others (properties, items, $ref, ...) are unfolded; anyOf
     * and oneOf report one generic message instead of the errors of every branch.
     *
     * @param  array<string, list<string>>  $errors
     */
    private function collect(ValidationError $error, array &$errors): void
    {
        $keyword = $error->keyword();

        if ($error->subErrors() !== [] && ! in_array($keyword, ['anyOf', 'oneOf'], true)) {
            foreach ($error->subErrors() as $subError) {
                $this->collect($subError, $errors);
            }

            return;
        }

        $path = $error->data()->fullPath();
        $args = $error->args();

        switch ($keyword) {
            case 'required':
            case 'additionalProperties':
                foreach ($args[$keyword === 'required' ? 'missing' : 'properties'] as $property) {
                    $this->add($errors, [...$path, $property], $keyword);
                }
                break;
            case 'properties':
                $this->add($errors, [...$path, $args['property']], 'additionalProperties');
                break;
            case 'dependentRequired':
                $this->add($errors, [...$path, $args['missing']], $keyword, ['other' => $args['property']]);
                break;
            default:
                $this->add($errors, $path, $keyword, $args);
        }
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  list<string|int>  $path
     * @param  array<string, mixed>  $args
     */
    private function add(array &$errors, array $path, string $keyword, array $args = []): void
    {
        $key = $path === [] ? 'body' : implode('.', $path);
        $message = $this->message($keyword, $key, $args);

        if (! in_array($message, $errors[$key] ?? [], true)) {
            $errors[$key][] = $message;
        }
    }

    /**
     * @param  array<string, mixed>  $args
     */
    private function message(string $keyword, string $key, array $args = []): string
    {
        $replace = ['attribute' => str_replace('_', ' ', $key)];

        [$line, $replace] = match ($keyword) {
            'type' => ['type.'.$this->expectedType($args['expected'] ?? null), $replace],
            'format' => ['format.'.($args['format'] ?? 'default'), $replace],
            'const' => ['enum', $replace],
            'oneOf' => ['anyOf', $replace],
            'minLength', 'minimum', 'exclusiveMinimum', 'minItems' => [$keyword, $replace + ['min' => $args['min'] ?? '']],
            'maxLength', 'maximum', 'exclusiveMaximum', 'maxItems' => [$keyword, $replace + ['max' => $args['max'] ?? '']],
            'dependentRequired' => [$keyword, $replace + ['other' => str_replace('_', ' ', (string) ($args['other'] ?? ''))]],
            default => [$keyword, $replace],
        };

        if (str_starts_with($line, 'format.') && ! Lang::has('contract.'.$line)) {
            $line = 'format.default';
        }

        if (! Lang::has('contract.'.$line)) {
            $line = 'invalid';
        }

        return __('contract.'.$line, array_map(fn ($value) => (string) $value, $replace));
    }

    private function expectedType(mixed $expected): string
    {
        $types = array_values(array_diff((array) $expected, ['null']));

        return $types[0] ?? 'null';
    }
}
