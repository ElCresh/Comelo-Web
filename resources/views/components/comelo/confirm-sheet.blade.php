@props([
    'id',
    'title',
    'message',
    'confirmLabel',
    'cancelLabel' => null,
    'danger' => false,
    'show' => 'open',
])

{{-- The confirm button takes the caller's wire:click or x-on:click; the sheet closes with the cancel button, the close button or Escape. --}}
<x-comelo.sheet :id="$id" :title="$title" :show="$show" class="comelo-confirm" :aria-describedby="$id.'-message'">
    <p id="{{ $id }}-message" class="comelo-confirm__message">{{ $message }}</p>
    <div class="comelo-confirm__actions">
        <x-comelo.button x-on:click="{{ $show }} = false">{{ $cancelLabel ?? __('Cancel') }}</x-comelo.button>
        <x-comelo.button :variant="$danger ? 'danger' : 'primary'" {{ $attributes }}>{{ $confirmLabel }}</x-comelo.button>
    </div>
</x-comelo.sheet>
