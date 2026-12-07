@props([
    'label',
    'name',
    'id' => null,
    'error' => null,
    'hint' => null,
])

<x-comelo.field type="time" :label="$label" :name="$name" :id="$id" :error="$error" :hint="$hint" {{ $attributes }} />
