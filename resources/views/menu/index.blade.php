@extends('layouts.app')

@section('title', 'メニュー')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">メニュー</h1>
        @auth
            <a href="{{ route('reservations.create') }}"
               class="rounded bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">
                予約する
            </a>
        @else
            <a href="{{ route('login') }}"
               class="rounded bg-sky-600 px-4 py-2 text-sm font-medium text-white hover:bg-sky-700">
                ログインして予約
            </a>
        @endauth
    </div>

    @if ($total === 0)
        <div class="mt-6 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
            現在表示できるメニューがありません。
        </div>
    @else
        @foreach ($grouped as $category => $items)
            <section class="mt-6">
                <h2 class="text-base font-semibold text-slate-700">{{ $category }}</h2>

                <div class="mt-2 overflow-hidden rounded border border-slate-200 bg-white">
                    <table class="w-full text-sm">
                        <thead class="bg-slate-100 text-left text-slate-600">
                            <tr>
                                <th class="px-4 py-2 font-medium">商品名</th>
                                <th class="px-4 py-2 font-medium">説明</th>
                                <th class="px-4 py-2 text-right font-medium">価格（税別）</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr class="border-t border-slate-100 align-top">
                                    <td class="px-4 py-2">
                                        <div class="flex items-center gap-3">
                                            @include('menu-items._photo', ['item' => $item, 'size' => 'h-12 w-12'])
                                            <span class="font-medium">{{ $item->name }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-2 text-slate-600">
                                        {{ $item->description ?: '—' }}
                                    </td>
                                    <td class="px-4 py-2 text-right tabular-nums">
                                        {{ number_format($item->price) }} 円
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endforeach
    @endif
@endsection
