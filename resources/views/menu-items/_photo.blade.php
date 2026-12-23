@php
    $size = $size ?? 'h-12 w-12';
    $photoUrl = $item->photoUrl();
@endphp

@if ($photoUrl !== null)
    <img src="{{ $photoUrl }}" alt="{{ $item->name }}"
         class="{{ $size }} rounded border border-slate-200 object-cover">
@else
    <span class="{{ $size }} inline-flex items-center justify-center rounded border border-slate-200 bg-slate-100 text-xs font-semibold text-slate-400"
          title="{{ $item->name }}">
        {{ mb_substr($item->name, 0, 1) }}
    </span>
@endif
