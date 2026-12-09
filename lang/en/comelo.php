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

    /*
    |--------------------------------------------------------------------------
    | Privacy policy
    |--------------------------------------------------------------------------
    |
    | Text of the public /privacy page. Each section has a title and its paragraphs.
    |
    */

    'privacy' => [
        'title' => 'Privacy policy',
        'updated' => 'Last updated: 9 December 2026',
        'intro' => [
            'This policy covers the Comelo service hosted at comeloapp.com, used through the website and the Android app.',
            'Comelo is open source software (AGPL-3.0). Anyone can run it on their own server: whoever runs another instance is responsible for the data stored there, and this policy does not apply to it.',
        ],
        'delete_link' => 'Delete your account',
        'sections' => [
            'controller' => [
                'title' => 'Who is responsible',
                'body' => [
                    'The data controller for comeloapp.com is Andrea Crescentini, a private individual based in Italy.',
                    'For any question about your data, write to privacy@comeloapp.com.',
                ],
            ],
            'collected' => [
                'title' => 'What we collect',
                'body' => [
                    'Your account: name, email address, password (stored only as a one-way hash), your preferences (such as language, time zone and appearance) and, if you turn it on, the two-factor authentication secret.',
                    'Your pantry: products, expiry dates, places, households, their members and the invitations you create. They are stored on the server of the service, so that you can find them on every device and share them with the people in your households.',
                    'Technical data: while you are signed in on the website, the server keeps your session together with the IP address and the browser identification (user agent). The server may also record requests in its logs. Server logs and backups are kept for 48 hours, then deleted.',
                    'Administrators of the service can see, for each person, the name, the email address, whether the email is verified, whether two-factor authentication is on, whether the person is an administrator, the registration date and the number of households.',
                    'They can also review the barcodes of products that Open Food Facts does not know, with the name, brand, quantity and shape typed in households, without knowing which household they belong to. This is done to improve the products database. Nothing is sent to Open Food Facts without a review.',
                ],
            ],
            'camera' => [
                'title' => 'Camera, barcodes and reminders',
                'body' => [
                    'The app uses the camera only to read barcodes, on the phone itself. No image is saved or sent anywhere.',
                    'To find out which product a barcode belongs to, the app sends the barcode to our server, which looks it up on Open Food Facts, an open food products database; searches by product name work the same way. Open Food Facts receives only the barcode or the search words from our server, not your identity or your pantry.',
                    'Expiry reminders are computed and scheduled on your phone: no push notification service is used.',
                ],
            ],
            'open_food_facts' => [
                'title' => 'Open Food Facts',
                'body' => [
                    'The administrator of the service can send to Open Food Facts the name, brand and quantity of a product with a barcode that Open Food Facts does not know, after reviewing them. The data sent becomes public under the Open Database License (ODbL) and does not include any data about people or households.',
                ],
            ],
            'purposes' => [
                'title' => 'Why we use your data',
                'body' => [
                    'Only to provide the service: to let you sign in, keep your pantry in sync between your devices and with the members of your households, send the emails your account needs (such as address verification and password reset) and keep the service secure.',
                    'The legal basis is the performance of the service you asked for (Art. 6(1)(b) GDPR) and, for security and logs, our legitimate interest in protecting the service (Art. 6(1)(f) GDPR).',
                ],
            ],
            'not_done' => [
                'title' => 'What we do not do',
                'body' => [
                    'No tracking, no advertising, no analytics. Your data is not sold, rented or shared with anyone for their own purposes.',
                    'The website uses only the cookies strictly needed to keep you signed in and to protect forms. There are no profiling or third-party cookies.',
                ],
            ],
            'processors' => [
                'title' => 'Who else handles your data',
                'body' => [
                    'Hosting: the server is run directly by the data controller, in Italy; no hosting provider processes your data.',
                    'Cloudflare: the website is reached through Cloudflare, a network that protects the site and delivers it faster. It handles the traffic between you and the server, including your IP address, on our behalf.',
                    'Email: account emails are sent through Migadu, an email provider based in Switzerland, a country the European Union recognises as offering adequate data protection.',
                    'The people you share a household with see its contents and its members.',
                ],
            ],
            'security' => [
                'title' => 'Security',
                'body' => [
                    'All traffic between the app or the browser and the server is encrypted (HTTPS). Passwords are never stored in readable form.',
                ],
            ],
            'retention' => [
                'title' => 'How long we keep it',
                'body' => [
                    'Your data is kept as long as your account exists. When you delete your account, it is removed at once, together with your access from every device; you leave your households, and a household left without members is deleted and permanently removed after 30 days. Households you share with others stay with them.',
                ],
            ],
            'rights' => [
                'title' => 'Your rights',
                'body' => [
                    'You can see and change your name and email in Settings → Account, and delete your account from the same page, on the website or from the app.',
                    'Under the GDPR you also have the right to access, correct, delete and receive a copy of your data, to restrict or object to its use, and to lodge a complaint with a supervisory authority (in Italy, the Garante per la protezione dei dati personali). To exercise them, write to the contact above.',
                ],
            ],
            'changes' => [
                'title' => 'Changes',
                'body' => [
                    'If this policy changes, the new version is published on this page with its date.',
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
        'sent_filter' => 'Sent',
    ],

];
