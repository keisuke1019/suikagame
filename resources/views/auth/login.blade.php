@extends('layouts.app')

@section('title', 'ログイン')

@section('content')
    <div class="mx-auto max-w-sm rounded border border-slate-200 bg-white p-6">
        <h1 class="text-lg font-semibold">ログイン</h1>

        <form method="POST" action="{{ route('login') }}" class="mt-4 space-y-4">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium">メールアドレス</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">パスワード</label>
                <input id="password" name="password" type="password" required
                       class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                ログイン状態を保持する
            </label>

            <button type="submit" class="w-full rounded bg-sky-600 px-4 py-2 font-medium text-white hover:bg-sky-700">
                ログイン
            </button>
        </form>

        <p class="mt-4 text-sm text-slate-600">
            アカウントをお持ちでない方は
            <a href="{{ route('register') }}" class="text-sky-700 underline">新規登録</a>
        </p>
    </div>
@endsection
