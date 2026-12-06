<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API contract validation
    |--------------------------------------------------------------------------
    |
    | Messages for request bodies that do not match the API contract, one per
    | JSON Schema keyword. ":attribute" is the field path, e.g. "data.count".
    |
    */

    'required' => 'The :attribute field is required.',
    'type' => [
        'string' => 'The :attribute field must be a string.',
        'integer' => 'The :attribute field must be an integer.',
        'number' => 'The :attribute field must be a number.',
        'boolean' => 'The :attribute field must be true or false.',
        'object' => 'The :attribute field must be an object.',
        'array' => 'The :attribute field must be an array.',
        'null' => 'The :attribute field must be null.',
    ],
    'minLength' => 'The :attribute field must be at least :min characters.',
    'maxLength' => 'The :attribute field must not be greater than :max characters.',
    'minimum' => 'The :attribute field must be at least :min.',
    'maximum' => 'The :attribute field must not be greater than :max.',
    'exclusiveMinimum' => 'The :attribute field must be greater than :min.',
    'exclusiveMaximum' => 'The :attribute field must be less than :max.',
    'enum' => 'The selected :attribute is invalid.',
    'format' => [
        'email' => 'The :attribute field must be a valid email address.',
        'uuid' => 'The :attribute field must be a valid UUID.',
        'date' => 'The :attribute field must be a valid date (YYYY-MM-DD).',
        'date-time' => 'The :attribute field must be a valid date and time (ISO 8601).',
        'default' => 'The :attribute field format is invalid.',
    ],
    'pattern' => 'The :attribute field format is invalid.',
    'additionalProperties' => 'The :attribute field is not allowed.',
    'minItems' => 'The :attribute field must have at least :min items.',
    'maxItems' => 'The :attribute field must not have more than :max items.',
    'dependentRequired' => 'The :attribute field is required when :other is present.',
    'anyOf' => 'The :attribute field is invalid.',
    'invalid' => 'The :attribute field is invalid.',

];
