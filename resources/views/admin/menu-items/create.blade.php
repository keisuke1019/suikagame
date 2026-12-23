@extends('layouts.app')

@section('title', 'メニュー追加')

@section('content')
    <h1 class="text-xl font-semibold">商品を追加</h1>

    <form method="POST" action="{{ route('admin.menu-items.store') }}" enctype="multipart/form-data"
          class="mt-4 rounded border border-slate-200 bg-white p-4">
        @csrf

        @include('admin.menu-items._form')

        <div class="mt-4 flex items-center gap-3">
            <button type="submit" class="rounded bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700">
                追加する
            </button>
            <a href="{{ route('admin.menu-items.index') }}" class="text-sm text-slate-600 underline">戻る</a>
        </div>
    </form>
@endsection
