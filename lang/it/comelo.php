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
        'unauthenticated' => 'Non autenticato.',
        'forbidden' => 'Questa azione non è consentita.',
        'not_found' => 'Non trovato.',
        'method_not_allowed' => 'Metodo non consentito.',
        'too_many_requests' => 'Troppe richieste.',
        'server_error' => 'Errore del server.',
        'last_member' => "Sei l'ultimo membro di questa casa: eliminala invece di uscire.",
        'already_member' => 'Fai già parte di questa casa.',
        'registration_closed' => 'La registrazione è chiusa su questo server.',
        'two_factor_required' => 'È richiesto un codice di autenticazione a due fattori.',
        'invalid_cursor' => 'Il cursore non è valido per questa casa.',
        'invalid_barcode' => 'Il codice a barre non è valido.',
        'restricted_barcode' => 'Questo codice a barre è usato solo all\'interno di un negozio e non identifica un prodotto.',
        'lookup_unavailable' => 'I dati del prodotto non sono disponibili in questo momento.',
        'search_unavailable' => 'La ricerca dei prodotti non è disponibile in questo momento.',
        'invalid_data' => 'I dati forniti non sono validi.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Accounts
    |--------------------------------------------------------------------------
    */

    'auth' => [
        'failed' => 'Le credenziali fornite non sono corrette.',
        'two_factor_code_required' => 'Il codice a due fattori è obbligatorio.',
        'two_factor_code_invalid' => 'Il codice a due fattori non è valido.',
    ],

    'invitations' => [
        'invalid' => 'Il token di invito non è valido o è scaduto.',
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
        'not_a_member' => 'La persona non è un membro di questa casa.',
        'default_name' => 'Casa mia',
    ],

    'places' => [
        'fridge' => 'Frigo',
        'freezer' => 'Freezer',
        'pantry' => 'Dispensa',
    ],

];
