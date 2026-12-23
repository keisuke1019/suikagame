@extends('layouts.app')

@section('title', '予約管理')

@php
    $weekdays = ['日', '月', '火', '水', '木', '金', '土'];
    $weekday = $weekdays[(int) date('w', (int) strtotime($date))];
@endphp

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">予約管理</h1>
        <a href="{{ route('admin.menu-items.index') }}" class="text-sm text-amber-700 underline">メニュー管理</a>
    </div>

    <form method="GET" action="{{ route('admin.reservations.index') }}"
          class="mt-4 flex flex-wrap items-end gap-3 rounded border border-slate-200 bg-white p-4">
        <div>
            <label class="block text-sm font-medium" for="date">対象日</label>
            <input id="date" name="date" type="date" value="{{ $date }}"
                   min="{{ $minDate }}" max="{{ $maxDate }}"
                   class="mt-1 rounded border border-slate-300 px-3 py-2">
        </div>

        <div>
            <label class="block text-sm font-medium" for="status">状態</label>
            <select id="status" name="status" class="mt-1 rounded border border-slate-300 px-3 py-2">
                <option value="">すべて</option>
                @foreach ($statusOptions as $value => $label)
                    <option value="{{ $value }}" @selected($status !== null && $status->value === $value)>
                        {{ $label }}
                    </option>
                @endforeach
            </select>
        </div>

        <button type="submit" class="rounded bg-slate-800 px-4 py-2 text-sm font-medium text-white hover:bg-slate-900">
            絞り込む
        </button>

        <p class="ml-auto text-sm text-slate-600">
            {{ $date }}（{{ $weekday }}）の提供予定:
            <span class="font-semibold">{{ $totalQuantity }}</span> 個
        </p>
    </form>

    <section class="mt-6">
        <h2 class="text-base font-semibold text-slate-700">スロット別の枠状況</h2>

        <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead class="bg-slate-100 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-2 font-medium">スロット</th>
                        <th class="px-4 py-2 text-right font-medium">予約済</th>
                        <th class="px-4 py-2 text-right font-medium">上限</th>
                        <th class="px-4 py-2 text-right font-medium">残り</th>
                        <th class="px-4 py-2 font-medium">受付</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($availability as $entry)
                        <tr class="border-t border-slate-100">
                            <td class="px-4 py-2 font-medium">{{ $entry['slot'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $entry['used'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $entry['capacity'] }}</td>
                            <td class="px-4 py-2 text-right tabular-nums {{ $entry['remaining'] === 0 ? 'font-semibold text-red-700' : '' }}">
                                {{ $entry['remaining'] }}
                            </td>
                            <td class="px-4 py-2">
                                @if ($entry['bookable'])
                                    <span class="rounded border border-emerald-300 bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">受付中</span>
                                @else
                                    <span class="rounded border border-slate-300 bg-slate-100 px-2 py-0.5 text-xs text-slate-500">締切済</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-6">
        <h2 class="text-base font-semibold text-slate-700">商品別の予約数 / 上限</h2>

        @if (count($itemAvailability) === 0)
            <div class="mt-2 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
                販売中のメニューがありません。
            </div>
        @else
            <div class="mt-2 overflow-x-auto rounded border border-slate-200 bg-white">
                <table class="w-full text-sm">
                    <thead class="bg-slate-100 text-left text-slate-600">
                        <tr>
                            <th class="px-4 py-2 font-medium">商品</th>
                            <th class="px-4 py-2 text-right font-medium">1日上限</th>
                            <th class="px-4 py-2 text-right font-medium">予約済</th>
                            <th class="px-4 py-2 text-right font-medium">残り</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($itemAvailability as $entry)
                            @php
                                $overLimit = $entry['remaining'] !== null && $entry['used'] > $entry['daily_limit'];
                            @endphp
                            <tr class="border-t border-slate-100">
                                <td class="px-4 py-2 font-medium">{{ $entry['name'] }}</td>
                                <td class="px-4 py-2 text-right tabular-nums">
                                    {{ $entry['daily_limit'] === null ? '上限なし' : $entry['daily_limit'].' 個' }}
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums {{ $overLimit ? 'font-semibold text-red-700' : '' }}">
                                    {{ $entry['used'] }}
                                </td>
                                <td class="px-4 py-2 text-right tabular-nums {{ $entry['remaining'] === 0 ? 'font-semibold text-red-700' : '' }}">
                                    {{ $entry['remaining'] === null ? '制限なし' : $entry['remaining'] }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="mt-8">
        <h2 class="text-base font-semibold text-slate-700">予約一覧</h2>

        @if ($reservations->isEmpty())
            <div class="mt-2 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
                この日の予約はありません。
            </div>
        @else
            @foreach ($groupedBySlot as $slot => $slotReservations)
                <div class="mt-4">
                    <h3 class="text-sm font-semibold text-slate-600">
                        {{ $slot }} 〜（{{ $slotReservations->count() }} 件）
                    </h3>

                    <div class="mt-2 overflow-hidden rounded border border-slate-200 bg-white">
                        <table class="w-full text-sm">
                            <thead class="bg-slate-100 text-left text-slate-600">
                                <tr>
                                    <th class="px-4 py-2 font-medium">予約番号</th>
                                    <th class="px-4 py-2 font-medium">予約者</th>
                                    <th class="px-4 py-2 font-medium">注文</th>
                                    <th class="px-4 py-2 text-right font-medium">合計</th>
                                    <th class="px-4 py-2 font-medium">状態</th>
                                    <th class="px-4 py-2 font-medium">操作</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($slotReservations as $reservation)
                                    <tr class="border-t border-slate-100 align-top">
                                        <td class="px-4 py-2 font-mono">
                                            <a href="{{ route('reservations.show', $reservation) }}"
                                               class="text-sky-700 underline">{{ $reservation->code }}</a>
                                        </td>
                                        <td class="px-4 py-2">{{ $reservation->user->name }}</td>
                                        <td class="px-4 py-2 text-slate-600">
                                            <ul class="space-y-0.5">
                                                @foreach ($reservation->items as $item)
                                                    <li>
                                                        {{ $item->menuItem?->name ?? '（削除済み）' }} × {{ $item->quantity }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </td>
                                        <td class="px-4 py-2 text-right tabular-nums">
                                            {{ number_format($reservation->total_amount) }} 円
                                        </td>
                                        <td class="px-4 py-2">
                                            @include('reservations._status', ['status' => $reservation->status])
                                        </td>
                                        <td class="px-4 py-2">
                                            @forelse ($reservation->status->allowedTransitions() as $target)
                                                <form method="POST" class="mb-1 inline-block"
                                                      action="{{ route('admin.reservations.status', $reservation) }}">
                                                    @csrf
                                                    <input type="hidden" name="status" value="{{ $target->value }}">
                                                    <button type="submit"
                                                            class="rounded border border-slate-300 px-2 py-1 text-xs hover:bg-slate-100">
                                                        {{ $target->label() }}へ
                                                    </button>
                                                </form>
                                            @empty
                                                <span class="text-xs text-slate-400">変更不可</span>
                                            @endforelse
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif
    </section>
@endsection

