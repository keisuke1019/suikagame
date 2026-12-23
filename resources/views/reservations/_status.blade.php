@php
    $classes = match ($status) {
        \App\Enums\ReservationStatus::Pending => 'bg-slate-100 text-slate-700 border-slate-300',
        \App\Enums\ReservationStatus::Confirmed => 'bg-emerald-50 text-emerald-700 border-emerald-300',
        \App\Enums\ReservationStatus::PickedUp => 'bg-sky-50 text-sky-700 border-sky-300',
        \App\Enums\ReservationStatus::Cancelled => 'bg-red-50 text-red-700 border-red-300',
    };
@endphp

<span class="inline-block rounded border px-2 py-0.5 text-xs font-medium {{ $classes }}">
    {{ $status->label() }}
</span>
