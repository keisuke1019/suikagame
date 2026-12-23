<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', '予約一覧') | 食堂 注文予約システム</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-50 text-slate-800">
<header class="bg-white border-b border-slate-200">
    <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-x-5 gap-y-2 px-4 py-3">
        <a href="{{ route('menu.index') }}" class="text-lg font-semibold text-slate-900">
            食堂 注文予約
        </a>

        <nav class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
            <a href="{{ route('menu.index') }}" class="text-sky-700 hover:underline">メニュー</a>

            @auth
                <a href="{{ route('reservations.index') }}" class="text-sky-700 hover:underline">マイ予約</a>
                <a href="{{ route('reservations.create') }}" class="text-sky-700 hover:underline">予約する</a>

                @if (auth()->user()->is_admin)
                    <a href="{{ route('admin.reservations.index') }}" class="text-amber-700 hover:underline">予約管理</a>
                    <a href="{{ route('admin.menu-items.index') }}" class="text-amber-700 hover:underline">メニュー管理</a>
                @endif
            @else
                <a href="{{ route('login') }}" class="text-sky-700 hover:underline">ログイン</a>
                <a href="{{ route('register') }}" class="text-sky-700 hover:underline">新規登録</a>
            @endauth
        </nav>

        @auth
            <form method="POST" action="{{ route('logout') }}" class="ml-auto">
                @csrf
                <button type="submit" class="rounded border border-slate-300 px-3 py-1 text-sm hover:bg-slate-100">
                    {{ auth()->user()->name }}（ログアウト）
                </button>
            </form>
        @endauth
    </div>
</header>

<main class="mx-auto max-w-5xl px-4 py-6">
    @if (session('status'))
        <div class="mb-4 rounded border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800">
            <p class="font-medium">入力内容を確認してください。</p>
            <ul class="mt-1 list-disc space-y-1 pl-5">
                @foreach ($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>
</body>
</html>
