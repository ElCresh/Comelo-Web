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

    'required' => 'Il campo :attribute è obbligatorio.',
    'type' => [
        'string' => 'Il campo :attribute deve essere una stringa.',
        'integer' => 'Il campo :attribute deve essere un numero intero.',
        'number' => 'Il campo :attribute deve essere un numero.',
        'boolean' => 'Il campo :attribute deve essere vero o falso.',
        'object' => 'Il campo :attribute deve essere un oggetto.',
        'array' => 'Il campo :attribute deve essere un array.',
        'null' => 'Il campo :attribute deve essere nullo.',
    ],
    'minLength' => 'Il campo :attribute deve contenere almeno :min caratteri.',
    'maxLength' => 'Il campo :attribute non può superare :max caratteri.',
    'minimum' => 'Il campo :attribute deve essere almeno :min.',
    'maximum' => 'Il campo :attribute non può essere maggiore di :max.',
    'exclusiveMinimum' => 'Il campo :attribute deve essere maggiore di :min.',
    'exclusiveMaximum' => 'Il campo :attribute deve essere minore di :max.',
    'enum' => 'Il valore selezionato per :attribute non è valido.',
    'format' => [
        'email' => 'Il campo :attribute deve essere un indirizzo email valido.',
        'uuid' => 'Il campo :attribute deve essere un UUID valido.',
        'date' => 'Il campo :attribute deve essere una data valida (AAAA-MM-GG).',
        'date-time' => 'Il campo :attribute deve essere una data e ora valida (ISO 8601).',
        'default' => 'Il formato del campo :attribute non è valido.',
    ],
    'pattern' => 'Il formato del campo :attribute non è valido.',
    'additionalProperties' => 'Il campo :attribute non è ammesso.',
    'minItems' => 'Il campo :attribute deve contenere almeno :min elementi.',
    'maxItems' => 'Il campo :attribute non può contenere più di :max elementi.',
    'dependentRequired' => 'Il campo :attribute è obbligatorio quando è presente :other.',
    'anyOf' => 'Il campo :attribute non è valido.',
    'invalid' => 'Il campo :attribute non è valido.',

];
