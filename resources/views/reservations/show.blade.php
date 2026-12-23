@extends('layouts.app')

@section('title', '予約詳細')

@php
    $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
@endphp

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">
            予約詳細 <span class="ml-2 font-mono text-base text-slate-500">{{ $reservation->code }}</span>
        </h1>
        <a href="{{ route('reservations.index') }}" class="text-sm text-sky-700 underline">予約一覧へ</a>
    </div>

    <div class="mt-4 rounded border border-slate-200 bg-white p-4">
        <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-slate-500">予約者</dt>
                <dd class="mt-1">{{ $reservation->user->name }}</dd>
            </div>
            <div>
                <dt class="text-slate-500">受取日時</dt>
                <dd class="mt-1">
                    {{ $reservation->pickup_date->format('Y/m/d') }}（{{ $weekdays[$reservation->pickup_date->dayOfWeek] }}）
                    {{ $reservation->pickup_slot }}
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">状態</dt>
                <dd class="mt-1">
                    @include('reservations._status', ['status' => $reservation->status])
                </dd>
            </div>
            <div>
                <dt class="text-slate-500">予約作成日時</dt>
                <dd class="mt-1">{{ $reservation->created_at->format('Y/m/d H:i') }}</dd>
            </div>
        </dl>
    </div>

    <div class="mt-4 overflow-hidden rounded border border-slate-200 bg-white">
        <table class="w-full text-sm">
            <thead class="bg-slate-100 text-left text-slate-600">
                <tr>
                    <th class="px-4 py-2 font-medium">商品</th>
                    <th class="px-4 py-2 text-right font-medium">単価</th>
                    <th class="px-4 py-2 text-right font-medium">数量</th>
                    <th class="px-4 py-2 text-right font-medium">小計</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($reservation->items as $item)
                    <tr class="border-t border-slate-100">
                        <td class="px-4 py-2">
                            {{ $item->menuItem?->name ?? '（削除された商品）' }}
                        </td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ number_format($item->unit_price) }} 円</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $item->quantity }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">
                            {{ number_format($item->unit_price * $item->quantity) }} 円
                        </td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-slate-200 bg-slate-50">
                <tr>
                    <th class="px-4 py-2 text-right font-medium" colspan="3">合計（{{ $reservation->totalQuantity() }} 個）</th>
                    <td class="px-4 py-2 text-right font-semibold tabular-nums">
                        {{ number_format($reservation->total_amount) }} 円
                    </td>
                </tr>
            </tfoot>
        </table>
    </div>

    <div class="mt-4 flex flex-wrap items-center gap-3">
        @if ($canCancel)
            <form method="POST" action="{{ route('reservations.cancel', $reservation) }}"
                  onsubmit="return confirm('予約 {{ $reservation->code }} をキャンセルしますか？');">
                @csrf
                <button type="submit"
                        class="rounded border border-red-300 bg-red-50 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-100">
                    この予約をキャンセル
                </button>
            </form>
            <p class="text-xs text-slate-500">
                キャンセル締切: {{ $cancelDeadline->format('Y/m/d H:i') }} まで
            </p>
        @elseif ($reservation->status === \App\Enums\ReservationStatus::Cancelled)
            <p class="text-sm text-slate-500">この予約はキャンセル済みです。</p>
        @else
            <p class="text-sm text-slate-500">
                キャンセル締切（{{ $cancelDeadline->format('Y/m/d H:i') }}）を過ぎたためキャンセルできません。
            </p>
        @endif
    </div>
@endsection
