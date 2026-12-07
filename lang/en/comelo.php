<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API errors
    |--------------------------------------------------------------------------
    |
    | Messages of the error bodies returned by the API, keyed by error code.
    |
    */

    'errors' => [
        'unauthenticated' => 'Unauthenticated.',
        'forbidden' => 'This action is not allowed.',
        'not_found' => 'Not found.',
        'method_not_allowed' => 'Method not allowed.',
        'too_many_requests' => 'Too many requests.',
        'server_error' => 'Server error.',
        'last_member' => 'You are the last member of this household: delete it instead of leaving.',
        'already_member' => 'You are already a member of this household.',
        'registration_closed' => 'Registration is closed on this server.',
        'two_factor_required' => 'A two-factor authentication code is required.',
        'invalid_cursor' => 'The cursor is not valid for this household.',
        'invalid_barcode' => 'The barcode is not valid.',
        'restricted_barcode' => 'This barcode is used only inside a store and does not identify a product.',
        'lookup_unavailable' => 'Product data is not available right now.',
        'search_unavailable' => 'The product search is not available right now.',
        'invalid_data' => 'The given data is not valid.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Accounts
    |--------------------------------------------------------------------------
    */

    'auth' => [
        'failed' => 'The provided credentials are incorrect.',
        'two_factor_code_required' => 'The two-factor code is required.',
        'two_factor_code_invalid' => 'The two-factor code is invalid.',
    ],

    'invitations' => [
        'invalid' => 'The invitation token is invalid or has expired.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Households
    |--------------------------------------------------------------------------
    |
    | Names given to the household and places created with a new account.
    |
    */

    'households' => [
        'not_a_member' => 'The person is not a member of this household.',
        'default_name' => 'My home',
    ],

    'places' => [
        'fridge' => 'Fridge',
        'freezer' => 'Freezer',
        'pantry' => 'Pantry',
    ],

];
