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
<x-entro.sheet :id="$id" :title="$title" :show="$show" class="entro-confirm" :aria-describedby="$id.'-message'">
    <p id="{{ $id }}-message" class="entro-confirm__message">{{ $message }}</p>
    <div class="entro-confirm__actions">
        <x-entro.button x-on:click="{{ $show }} = false">{{ $cancelLabel ?? __('Cancel') }}</x-entro.button>
        <x-entro.button :variant="$danger ? 'danger' : 'primary'" {{ $attributes }}>{{ $confirmLabel }}</x-entro.button>
    </div>
</x-entro.sheet>
