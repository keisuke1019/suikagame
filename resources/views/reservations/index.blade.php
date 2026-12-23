@extends('layouts.app')

@section('title', 'マイ予約')

@php
    $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
@endphp

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">マイ予約</h1>
        <a href="{{ route('reservations.create') }}"
           class="rounded bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">
            予約する
        </a>
    </div>

    <section class="mt-6">
        <h2 class="text-base font-semibold text-slate-700">今後の予約</h2>

        @if ($upcoming->isEmpty())
            <div class="mt-2 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
                今後の予約はありません。
                <a href="{{ route('reservations.create') }}" class="text-sky-700 underline">予約する</a>
            </div>
        @else
            <div class="mt-2 overflow-hidden rounded border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-slate-100 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-2 font-medium">予約番号</th>
                            <th class="px-4 py-2 font-medium">受取</th>
                            <th class="px-4 py-2 font-medium">注文</th>
                            <th class="px-4 py-2 text-right font-medium">合計</th>
                            <th class="px-4 py-2 font-medium">状態</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($upcoming as $reservation)
                            <tr class="border-t border-slate-100 align-top">
                                <td class="px-4 py-2 font-mono">{{ $reservation->code }}</td>
                                <td class="px-4 py-2">
                                    {{ $reservation->pickup_date->format('m/d') }}（{{ $weekdays[$reservation->pickup_date->dayOfWeek] }}）
                                    {{ $reservation->pickup_slot }}
                                </td>
                                <td class="px-4 py-2 text-slate-600">
                                    {{ $reservation->items->count() }} 品 / 計 {{ $reservation->totalQuantity() }} 個
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ number_format($reservation->total_amount) }} 円
                                </td>
                                <td class="px-4 py-2">
                                    @include('reservations._status', ['status' => $reservation->status])
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('reservations.show', $reservation) }}"
                                       class="text-sky-700 underline">詳細</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mt-8">
        <h2 class="text-base font-semibold text-slate-700">予約履歴（直近 20 件）</h2>

        @if ($history->isEmpty())
            <div class="mt-2 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
                履歴はありません。
            </div>
        @else
            <div class="mt-2 overflow-hidden rounded border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-slate-100 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-2 font-medium">予約番号</th>
                            <th class="px-4 py-2 font-medium">受取</th>
                            <th class="px-4 py-2 text-right font-medium">合計</th>
                            <th class="px-4 py-2 font-medium">状態</th>
                            <th class="px-4 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $reservation)
                            <tr class="border-t border-slate-100 align-top">
                                <td class="px-4 py-2 font-mono">{{ $reservation->code }}</td>
                                <td class="px-4 py-2">
                                    {{ $reservation->pickup_date->format('Y/m/d') }} {{ $reservation->pickup_slot }}
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ number_format($reservation->total_amount) }} 円
                                </td>
                                <td class="px-4 py-2">
                                    @include('reservations._status', ['status' => $reservation->status])
                                </td>
                                <td class="px-4 py-2 text-right">
                                    <a href="{{ route('reservations.show', $reservation) }}"
                                       class="text-sky-700 underline">詳細</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
