@extends('layouts.app')

@section('title', 'メニュー管理')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-xl font-semibold">メニュー管理</h1>
        <a href="{{ route('admin.menu-items.create') }}"
           class="rounded bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700">
            商品を追加
        </a>
    </div>

    @if ($menuItems->isEmpty())
        <div class="mt-6 rounded border border-slate-200 bg-white p-6 text-sm text-slate-600">
            メニューがまだありません。「商品を追加」から登録してください。
        </div>
    @else
        <div class="mt-4 overflow-hidden rounded border border-slate-200 bg-white">
            <table class="w-full text-sm">
                <thead class="bg-slate-100 text-left text-slate-600">
                    <tr>
                        <th class="px-4 py-2 font-medium">写真</th>
                        <th class="px-4 py-2 font-medium">商品名</th>
                        <th class="px-4 py-2 font-medium">カテゴリ</th>
                        <th class="px-4 py-2 text-right font-medium">価格</th>
                        <th class="px-4 py-2 text-right font-medium">1日上限</th>
                        <th class="px-4 py-2 text-right font-medium">表示順</th>
                        <th class="px-4 py-2 font-medium">状態</th>
                        <th class="px-4 py-2 font-medium">操作</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($menuItems as $item)
                        <tr class="border-t border-slate-100 align-middle">
                            <td class="px-4 py-2">
                                @include('menu-items._photo', ['item' => $item, 'size' => 'h-12 w-12'])
                            </td>
                            <td class="px-4 py-2">
                                <span class="font-medium">{{ $item->name }}</span>
                                @if ($item->description)
                                    <span class="block text-xs text-slate-500">{{ $item->description }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-2">{{ $item->category }}</td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ number_format($item->price) }} 円</td>
                            <td class="px-4 py-2 text-right tabular-nums">
                                {{ $item->daily_limit === null ? '上限なし' : $item->daily_limit.' 個' }}
                            </td>
                            <td class="px-4 py-2 text-right tabular-nums">{{ $item->sort_order }}</td>
                            <td class="px-4 py-2">
                                @if ($item->is_active)
                                    <span class="rounded border border-emerald-300 bg-emerald-50 px-2 py-0.5 text-xs text-emerald-700">販売中</span>
                                @else
                                    <span class="rounded border border-slate-300 bg-slate-100 px-2 py-0.5 text-xs text-slate-500">販売停止</span>
                                @endif
                            </td>
                            <td class="px-4 py-2 whitespace-nowrap">
                                <a href="{{ route('admin.menu-items.edit', $item) }}"
                                   class="text-sky-700 underline">編集</a>

                                <form method="POST" class="ml-2 inline"
                                      action="{{ route('admin.menu-items.destroy', $item) }}"
                                      onsubmit="return confirm('「{{ $item->name }}」を削除しますか？');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-red-700 underline">削除</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
