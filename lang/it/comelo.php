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

    /*
    |--------------------------------------------------------------------------
    | Privacy policy
    |--------------------------------------------------------------------------
    */

    'privacy' => [
        'title' => 'Informativa sulla privacy',
        'updated' => 'Ultimo aggiornamento: 9 dicembre 2026',
        'intro' => [
            'Questa informativa riguarda il servizio Comelo ospitato su comeloapp.com, usato dal sito e dall\'app Android.',
            'Comelo è software open source (AGPL-3.0). Chiunque può installarlo sul proprio server: chi gestisce un\'altra istanza è responsabile dei dati che vi sono conservati, e questa informativa non vale per essa.',
        ],
        'delete_link' => 'Elimina il tuo account',
        'sections' => [
            'controller' => [
                'title' => 'Chi è responsabile',
                'body' => [
                    'Il titolare del trattamento per comeloapp.com è Andrea Crescentini, persona fisica, in Italia.',
                    'Per qualsiasi domanda sui tuoi dati, scrivi a privacy@comeloapp.com.',
                ],
            ],
            'collected' => [
                'title' => 'Cosa raccogliamo',
                'body' => [
                    'Il tuo account: nome, indirizzo email, password (conservata solo come hash non reversibile), le tue preferenze (come lingua, fuso orario e aspetto) e, se la attivi, la chiave dell\'autenticazione a due fattori.',
                    'La tua dispensa: prodotti, scadenze, posti, case, i loro membri e gli inviti che crei. Sono conservati sul server del servizio, così li ritrovi su ogni dispositivo e li condividi con le persone delle tue case.',
                    'Dati tecnici: mentre hai fatto l\'accesso al sito, il server conserva la sessione insieme all\'indirizzo IP e all\'identificativo del browser (user agent). Il server può anche registrare le richieste nei suoi log. I log e i backup del server sono conservati per 48 ore, poi cancellati.',
                    'Chi gestisce il servizio può vedere, per ogni persona, il nome, l\'indirizzo email, se l\'email è verificata, se l\'autenticazione a due fattori è attiva, se la persona è amministratore, la data di registrazione e il numero di case.',
                    'Può anche rivedere i codici a barre dei prodotti che Open Food Facts non conosce, con il nome, la marca, la quantità e la forma della confezione scritti nelle case, senza sapere a quale casa appartengano. Lo fa per migliorare il database dei prodotti. Nulla viene inviato a Open Food Facts senza una revisione.',
                ],
            ],
            'camera' => [
                'title' => 'Fotocamera, codici a barre e promemoria',
                'body' => [
                    'L\'app usa la fotocamera solo per leggere i codici a barre, sul telefono stesso. Nessuna immagine viene salvata o inviata.',
                    'Per sapere a quale prodotto corrisponde un codice, l\'app invia il codice al nostro server, che lo cerca su Open Food Facts, una banca dati aperta di prodotti alimentari; la ricerca per nome del prodotto funziona allo stesso modo. Open Food Facts riceve dal nostro server solo il codice o le parole cercate, non la tua identità né la tua dispensa.',
                    'I promemoria delle scadenze sono calcolati e programmati sul telefono: non si usa alcun servizio di notifiche push.',
                ],
            ],
            'open_food_facts' => [
                'title' => 'Open Food Facts',
                'body' => [
                    'Chi gestisce il servizio può inviare a Open Food Facts il nome, la marca e la quantità di un prodotto con codice a barre che Open Food Facts non conosce, dopo averli rivisti. I dati inviati diventano pubblici con licenza Open Database License (ODbL) e non comprendono nessun dato delle persone o delle case.',
                ],
            ],
            'purposes' => [
                'title' => 'Perché usiamo i tuoi dati',
                'body' => [
                    'Solo per fornire il servizio: farti accedere, tenere allineata la dispensa tra i tuoi dispositivi e con i membri delle tue case, inviare le email necessarie all\'account (come la verifica dell\'indirizzo e il ripristino della password) e mantenere il servizio sicuro.',
                    'La base giuridica è l\'esecuzione del servizio che hai richiesto (art. 6, par. 1, lett. b GDPR) e, per la sicurezza e i log, il nostro legittimo interesse a proteggere il servizio (art. 6, par. 1, lett. f GDPR).',
                ],
            ],
            'not_done' => [
                'title' => 'Cosa non facciamo',
                'body' => [
                    'Nessun tracciamento, nessuna pubblicità, nessun servizio di analisi. I tuoi dati non vengono venduti, affittati o condivisi con nessuno per scopi propri.',
                    'Il sito usa solo i cookie strettamente necessari per mantenere l\'accesso e proteggere i moduli. Non ci sono cookie di profilazione o di terze parti.',
                ],
            ],
            'processors' => [
                'title' => 'Chi altro tratta i tuoi dati',
                'body' => [
                    'Hosting: il server è gestito direttamente dal titolare, in Italia; nessun fornitore di hosting tratta i tuoi dati.',
                    'Cloudflare: il sito è raggiunto attraverso Cloudflare, una rete che protegge il sito e lo rende più veloce. Gestisce per nostro conto il traffico tra te e il server, compreso il tuo indirizzo IP.',
                    'Email: le email dell\'account sono inviate tramite Migadu, un fornitore di posta con sede in Svizzera, paese che l\'Unione europea riconosce come adeguato per la protezione dei dati.',
                    'Le persone con cui condividi una casa ne vedono il contenuto e i membri.',
                ],
            ],
            'security' => [
                'title' => 'Sicurezza',
                'body' => [
                    'Tutto il traffico tra l\'app o il browser e il server è cifrato (HTTPS). Le password non sono mai conservate in forma leggibile.',
                ],
            ],
            'retention' => [
                'title' => 'Per quanto tempo li conserviamo',
                'body' => [
                    'I tuoi dati sono conservati finché esiste il tuo account. Quando elimini l\'account, viene rimosso subito, insieme agli accessi da ogni dispositivo; esci dalle tue case, e una casa rimasta senza membri viene eliminata e rimossa definitivamente dopo 30 giorni. Le case che condividi con altri restano a loro.',
                ],
            ],
            'rights' => [
                'title' => 'I tuoi diritti',
                'body' => [
                    'Puoi vedere e modificare nome ed email in Impostazioni → Account, ed eliminare l\'account dalla stessa pagina, sul sito o dall\'app.',
                    'In base al GDPR hai anche il diritto di accedere ai tuoi dati, correggerli, cancellarli e riceverne una copia, di limitarne o opporti al loro uso, e di proporre reclamo a un\'autorità di controllo (in Italia, il Garante per la protezione dei dati personali). Per esercitarli, scrivi al contatto indicato sopra.',
                ],
            ],
            'changes' => [
                'title' => 'Modifiche',
                'body' => [
                    'Se questa informativa cambia, la nuova versione viene pubblicata su questa pagina con la sua data.',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Administration panel
    |--------------------------------------------------------------------------
    |
    | Texts whose English collides with another meaning in the JSON translations.
    |
    */

    'admin' => [
        // The filter choice listing the codes sent to Open Food Facts (plural in Italian).
        'sent_filter' => 'Inviati',
    ],

];
