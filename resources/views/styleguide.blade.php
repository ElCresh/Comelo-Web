<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Style guide - {{ config('app.name', 'Comelo') }}</title>
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    <style>
        .styleguide {
            margin: 0;
            background: var(--comelo-color-wood-dark-bottom);
            color: var(--comelo-color-cream);
            font-family: var(--comelo-font-body), ui-sans-serif, system-ui, sans-serif;
        }

        .styleguide-intro {
            max-width: 80rem;
            margin: 0 auto;
            padding: 1.5rem 1rem 0.5rem;
        }

        .styleguide-intro h1 {
            margin: 0 0 0.25rem;
            font-family: var(--comelo-font-title), Georgia, serif;
            font-size: 1.5rem;
            font-weight: 600;
        }

        .styleguide-intro p {
            margin: 0;
            font-size: 0.9375rem;
        }

        .styleguide-columns {
            display: grid;
            gap: 1.5rem;
            max-width: 80rem;
            margin: 0 auto;
            padding: 1rem;
        }

        @media (min-width: 64rem) {
            .styleguide-columns {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        .styleguide-column {
            display: grid;
            align-content: start;
            gap: 1rem;
            min-width: 0;
        }

        .styleguide-caption {
            margin: 0;
            font-family: var(--comelo-font-title), Georgia, serif;
            font-size: 1.25rem;
            font-weight: 600;
            color: var(--comelo-color-cream);
        }

        .styleguide-screen {
            overflow: hidden;
            border-radius: var(--comelo-radius-sheet);
            box-shadow: 0 6px 18px var(--comelo-color-sheet-handle);
        }

        .styleguide-pantry {
            display: grid;
            padding: 0.75rem 0.625rem 0;
        }

        .styleguide-tabs {
            display: none;
        }

        /* Wide: the place tabs stick out of the pad's left edge; narrow: only the dividers. */
        @container styleguide (min-width: 34rem) {
            .styleguide-pantry {
                grid-template-columns: 8rem minmax(0, 1fr);
            }

            .styleguide-tabs {
                display: grid;
                align-content: start;
                gap: 0.25rem;
                padding-top: 3.5rem;
            }
        }

        .styleguide-screen > .comelo-wall {
            container: styleguide / inline-size;
        }

        .styleguide-panel {
            padding: 0.75rem 0.75rem 1rem;
            border-radius: var(--comelo-radius-sheet);
        }

        .styleguide-subtitle {
            margin: 0 0 0.5rem;
            font-family: var(--comelo-font-title), Georgia, serif;
            font-size: 1rem;
            font-weight: 600;
            color: var(--comelo-color-cream);
            text-shadow: var(--comelo-shadow-engrave-on-dark);
        }

        .styleguide-tab-strip {
            display: grid;
            gap: 0.25rem;
            max-width: 12rem;
            padding: 0.5rem 0;
            border-right: 0.375rem solid var(--comelo-color-paper);
        }

        .styleguide-details {
            margin: 0;
            color: var(--comelo-color-ink-muted);
        }

        .styleguide-actions {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 0.625rem;
        }

        .styleguide-actions .is-wide {
            grid-column: 1 / -1;
        }

        .styleguide-settings .comelo-page,
        .styleguide-settings .comelo-settings {
            min-height: 0;
        }

        .styleguide-door {
            display: flex;
        }

        .styleguide-door .comelo-door {
            flex: 1;
            min-height: 34rem;
        }

        .styleguide-stack {
            display: grid;
            gap: 1rem;
        }

        .styleguide-hint {
            margin: 1rem 0 0;
        }
    </style>
</head>
<body class="styleguide">
@php
    use App\Models\Place;

    // Ids carry the column, so the tabs of each column scroll to their own pad.
    $placesFor = fn (string $mode) => [
        new Place(['id' => $mode.'-fridge', 'name' => 'Frigo cucina', 'type' => 'fridge']),
        new Place(['id' => $mode.'-freezer', 'name' => 'Freezer', 'type' => 'freezer']),
        new Place(['id' => $mode.'-pantry', 'name' => 'Despensa de la cocina', 'type' => 'pantry']),
        new Place(['id' => $mode.'-other', 'name' => 'Cantina', 'type' => 'other']),
    ];

    $inDays = fn (int $days) => __('in :count days', ['count' => $days]);

    // Every shape and every urgency, with long Italian and Spanish names to stress the labels.
    $showcase = [
        ['name' => 'Yogurt greco', 'urgency' => 'expired', 'shape' => 'tray', 'label' => null],
        ['name' => 'Latte intero fresco di alta qualità', 'urgency' => 'today', 'shape' => 'carton', 'label' => null],
        ['name' => 'Mermelada de naranja amarga ecológica', 'urgency' => 'tomorrow', 'shape' => 'jar', 'label' => null],
        ['name' => 'Uova fresche', 'urgency' => 'soon', 'shape' => 'egg-carton', 'label' => $inDays(3)],
        ['name' => 'Aceite de oliva virgen extra', 'urgency' => 'soon', 'shape' => 'bottle', 'label' => $inDays(5)],
        ['name' => 'Garbanzos cocidos con espinacas', 'urgency' => 'later', 'shape' => 'can', 'label' => 'mar 2027'],
        ['name' => 'Galletas integrales de avena y miel', 'urgency' => 'later', 'shape' => 'box', 'label' => '14 giu 2027'],
        ['name' => 'Insalata mista lavata', 'urgency' => 'soon', 'shape' => 'bag', 'label' => $inDays(6)],
        ['name' => 'Pane', 'urgency' => 'none', 'shape' => 'generic', 'label' => null],
    ];

    $rows = [
        'fridge' => [
            ['name' => 'Yogurt greco', 'quantity' => '2 × 150 g', 'urgency' => 'expired', 'label' => null],
            ['name' => 'Latte intero fresco di alta qualità', 'quantity' => '1 l', 'urgency' => 'today', 'label' => null],
            ['name' => 'Mozzarella di bufala campana DOP', 'quantity' => '125 g', 'urgency' => 'tomorrow', 'label' => null],
        ],
        'freezer' => [
            ['name' => 'Piselli finissimi surgelati', 'quantity' => '450 g', 'urgency' => 'later', 'label' => 'gen 2027'],
            ['name' => 'Gambas peladas congeladas del Atlántico', 'quantity' => '400 g', 'urgency' => 'soon', 'label' => $inDays(4)],
        ],
        'pantry' => [
            ['name' => 'Passata di pomodoro biologica con basilico fresco', 'quantity' => '700 g', 'urgency' => 'later', 'label' => 'mar 2027'],
            ['name' => 'Arroz bomba para paella', 'quantity' => '1 kg', 'urgency' => 'none', 'label' => null],
        ],
        'other' => [
            ['name' => 'Vino rosso', 'quantity' => '6 × 750 ml', 'urgency' => 'none', 'label' => null],
        ],
    ];
@endphp

<header class="styleguide-intro">
    <h1>Comelo style guide</h1>
    <p>Every pantry component in day light and in evening light, side by side. Only available locally or with debug enabled.</p>
</header>

<main class="styleguide-columns">
    @foreach (['day' => 'Day', 'evening' => 'Evening'] as $mode => $caption)
        @php($places = $placesFor($mode))
        <section class="styleguide-column {{ $mode === 'evening' ? 'dark' : '' }}" aria-labelledby="sg-{{ $mode }}" x-data="{ open: false, confirm: false }">
            <h2 id="sg-{{ $mode }}" class="styleguide-caption">{{ $caption }}</h2>

            <div class="styleguide-screen">
                <x-comelo.wood-bar :title="__('Use soon')" settings-href="#settings" :heading-level="3" />

                <x-comelo.wall>
                    <x-comelo.shelf :label="__('Use soon')">
                        @foreach ($showcase as $i => $item)
                            <x-comelo.package
                                :name="$item['name']"
                                :urgency="$item['urgency']"
                                :expiry-label="$item['label']"
                                :shape="$item['shape']"
                                :uid="$mode.'-pkg-'.$i"
                                x-on:click="open = true"
                            />
                        @endforeach
                    </x-comelo.shelf>

                    <div class="styleguide-pantry">
                        <nav class="styleguide-tabs" aria-label="Places">
                            @foreach ($places as $place)
                                <x-comelo.place-tab :place="$place" :active="$loop->first" />
                            @endforeach
                        </nav>

                        <x-comelo.pad :title="__('The whole pantry')" :heading-level="3">
                            @foreach ($places as $place)
                                <x-comelo.place-divider :place="$place" :count="count($rows[$place->type])" :heading-level="4" />
                                @foreach ($rows[$place->type] as $row)
                                    <x-comelo.pad-row
                                        :name="$row['name']"
                                        :quantity="$row['quantity']"
                                        :urgency="$row['urgency']"
                                        :expiry-label="$row['label']"
                                        href="#item"
                                        edit-href="#edit"
                                    />
                                @endforeach
                            @endforeach

                            <x-slot:footer>
                                <x-comelo.button variant="primary">+ {{ __('Add product') }}</x-comelo.button>
                            </x-slot:footer>
                        </x-comelo.pad>
                    </div>
                </x-comelo.wall>
            </div>

            <x-comelo.wall class="styleguide-panel">
                <h3 class="styleguide-subtitle">Empty showcase</h3>
                <x-comelo.shelf />
            </x-comelo.wall>

            <x-comelo.wall class="styleguide-panel">
                <h3 class="styleguide-subtitle">Place tabs</h3>
                <div class="styleguide-tab-strip">
                    @foreach ($places as $place)
                        <x-comelo.place-tab :place="$place" :active="$loop->index === 1" />
                    @endforeach
                </div>
            </x-comelo.wall>

            <x-comelo.wall class="styleguide-panel">
                <h3 class="styleguide-subtitle">Product sheet</h3>
                <x-comelo.sheet title="Passata di pomodoro biologica con basilico fresco" inline>
                    <p class="styleguide-details">31 marzo 2027 · 700 g</p>

                    <x-comelo.notice type="info">Il prodotto è stato aggiornato.</x-comelo.notice>
                    <x-comelo.notice type="warning">La quantità era già cambiata su un altro dispositivo.</x-comelo.notice>
                    <x-comelo.notice type="error">Questa azione non è consentita.</x-comelo.notice>

                    <x-comelo.field label="Nombre del producto" name="{{ $mode }}-name" value="Mermelada de naranja amarga" />
                    <x-comelo.field label="Codice a barre" name="{{ $mode }}-barcode" value="12345" error="Il codice a barre non è valido." />
                    <x-comelo.field label="Ricerca" name="{{ $mode }}-search" type="search" placeholder="{{ __('Search a product…') }}" hint="Nome o codice a barre" />

                    <div class="styleguide-actions">
                        <x-comelo.button variant="primary" class="is-wide">{{ __('Used up') }}</x-comelo.button>
                        <x-comelo.button>{{ __('Use some') }}</x-comelo.button>
                        <x-comelo.button>{{ __('Thrown away') }}</x-comelo.button>
                        <x-comelo.button href="#move">{{ __('Move') }}</x-comelo.button>
                        <x-comelo.button disabled>{{ __('Edit') }}</x-comelo.button>
                    </div>
                </x-comelo.sheet>

                <p class="styleguide-hint">
                    <x-comelo.button x-on:click="open = true">Open the sheet as a dialog</x-comelo.button>
                </p>
            </x-comelo.wall>

            <div class="styleguide-screen styleguide-settings">
                <x-comelo.settings-layout :title="__('Appearance')" back-href="#settings" :back-label="__('Settings')">
                    <x-slot:menu>
                        <x-comelo.settings-menu
                            :items="[['account', __('Account'), '#account'], ['security', __('Security'), '#security'], ['appearance', __('Appearance'), '#appearance'], ['preferences', __('Preferences'), '#preferences'], ['households', __('Households'), '#households']]"
                            active="appearance"
                        />
                    </x-slot:menu>

                    <div class="styleguide-stack">
                        <x-comelo.choice-group :name="$mode.'-appearance'" label="Appearance" :options="['light' => 'Day', 'dark' => 'Evening', 'system' => 'Automatic']" value="dark" />
                        <x-comelo.choice-group :name="$mode.'-language'" label="Language" :options="['en' => 'English', 'it' => 'Italiano']" value="it" error="Pick a language." />
                        <x-comelo.switch :name="$mode.'-reminders'" label="Daily reminder" hint="A notification when something expires soon." :checked="true" />
                        <x-comelo.switch :name="$mode.'-digest'" label="Weekly summary" />
                        <x-comelo.time-field :name="$mode.'-time'" label="Reminder time" value="08:30" />
                        <x-comelo.time-field :name="$mode.'-time-bad'" label="Quiet hours until" value="25:00" error="Enter a valid time." />

                        <div>
                            <x-comelo.list-row title="Casa di Andrea" subtitle="Proprietaria, 3 membri">
                                <x-slot:actions>
                                    <x-comelo.button>Open</x-comelo.button>
                                </x-slot:actions>
                            </x-comelo.list-row>
                            <x-comelo.list-row title="Mariana Fernández-Castellanos de la Vega" subtitle="Invito: scade tra 5 giorni">
                                <x-slot:actions>
                                    <x-comelo.button>Cancel</x-comelo.button>
                                    <x-comelo.button variant="danger" x-on:click="confirm = true">Remove</x-comelo.button>
                                </x-slot:actions>
                            </x-comelo.list-row>
                        </div>
                    </div>
                </x-comelo.settings-layout>
            </div>

            <div class="styleguide-screen styleguide-door">
                <x-comelo.shelf-card label="Sign in" :uid="$mode.'-door'">
                    <x-comelo.field label="Email" name="{{ $mode }}-door-email" type="email" value="andrea@example.com" />
                    <x-comelo.field label="Password" name="{{ $mode }}-door-password" type="password" />
                    <x-comelo.button variant="primary">Sign in</x-comelo.button>
                </x-comelo.shelf-card>
            </div>

            <x-comelo.wall class="styleguide-panel">
                <h3 class="styleguide-subtitle">Confirmation</h3>
                <x-comelo.sheet title="Remove this member?" inline>
                    <p class="comelo-confirm__message">They will lose access to the pantry of this household straight away.</p>
                    <div class="comelo-confirm__actions">
                        <x-comelo.button>Cancel</x-comelo.button>
                        <x-comelo.button variant="danger">Remove</x-comelo.button>
                    </div>
                </x-comelo.sheet>
            </x-comelo.wall>

            <x-comelo.confirm-sheet :id="'confirm-'.$mode" title="Remove this member?" message="They will lose access to the pantry of this household straight away." confirm-label="Remove" danger show="confirm" x-on:click="confirm = false" />

            <x-comelo.sheet title="Latte intero fresco di alta qualità" show="open" :id="'sheet-'.$mode">
                <p class="styleguide-details">{{ __('Today') }} · 1 l</p>
                <div class="styleguide-actions">
                    <x-comelo.button variant="primary" class="is-wide" x-on:click="open = false">{{ __('Used up') }}</x-comelo.button>
                    <x-comelo.button x-on:click="open = false">{{ __('Use some') }}</x-comelo.button>
                    <x-comelo.button x-on:click="open = false">{{ __('Thrown away') }}</x-comelo.button>
                </div>
            </x-comelo.sheet>
        </section>
    @endforeach
</main>

@livewireScripts
</body>
</html>
