@extends('layouts.app')

@section('title', '予約する')

@php
    $oldItems = old('items', []);
    $quantities = [];

    foreach ($oldItems as $row) {
        if (isset($row['menu_item_id'])) {
            $quantities[(int) $row['menu_item_id']] = (int) ($row['quantity'] ?? 0);
        }
    }

    $menuData = $menuItems->map(fn ($item) => [
        'id' => $item->id,
        'name' => $item->name,
        'category' => $item->category,
        'price' => $item->price,
        'description' => $item->description,
        'photo_url' => $item->photoUrl(),
    ])->all();
@endphp

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">予約する</h1>
        <a href="{{ route('reservations.index') }}" class="text-sm text-sky-700 underline">マイ予約</a>
    </div>

    @if ($menuItems->isEmpty())
        <div class="mt-6 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
            現在予約できるメニューがありません。
        </div>
    @else
        <div id="order-form"
             data-menu='@json($menuData)'
             data-availability='@json($availability)'
             data-item-availability='@json($itemAvailability)'
             data-quantities='@json($quantities)'
             data-selected-date="{{ old('pickup_date', $selectedDate) }}"
             data-selected-slot="{{ old('pickup_slot', '') }}"
             data-min-date="{{ $minDate }}"
             data-max-date="{{ $maxDate }}"
             data-max-items="{{ $maxItems }}"
             data-max-quantity="{{ $maxQuantity }}"
             data-store-url="{{ route('reservations.store') }}"
             data-availability-url="{{ route('reservations.availability') }}"
             data-csrf="{{ csrf_token() }}"></div>
    @endif
@endsection
