@extends('layouts.app')

@section('title', '新規登録')

@section('content')
    <div class="mx-auto max-w-sm rounded border border-slate-200 bg-white p-6">
        <h1 class="text-lg font-semibold">新規登録</h1>

        <form method="POST" action="{{ route('register') }}" class="mt-4 space-y-4">
            @csrf

            <div>
                <label for="name" class="block text-sm font-medium">名前</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required autofocus
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <div>
                <label for="email" class="block text-sm font-medium">メールアドレス</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">パスワード（8 文字以上）</label>
                <input id="password" name="password" type="password" required
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium">パスワード（確認）</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <button type="submit" class="w-full rounded bg-sky-600 px-4 py-2 font-medium text-white hover:bg-sky-700">
                登録する
            </button>
        </form>

        <p class="mt-4 text-sm text-slate-600">
            すでにアカウントをお持ちの方は
            <a href="{{ route('login') }}" class="text-sky-700 underline">ログイン</a>
        </p>
    </div>
@endsection
