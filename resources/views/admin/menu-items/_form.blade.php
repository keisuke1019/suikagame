@php
    $active = old('is_active', $menuItem->is_active ? '1' : '0');
    $isExisting = $menuItem->exists();
@endphp

<div class="space-y-4">
    <div>
        <label class="block text-sm font-medium" for="name">商品名</label>
        <input id="name" name="name" type="text" value="{{ old('name', $menuItem->name) }}" required maxlength="100"
               class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div>
            <label class="block text-sm font-medium" for="category">カテゴリ</label>
            <select id="category" name="category" required class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
                @foreach ($categories as $category)
                    <option value="{{ $category }}" @selected(old('category', $menuItem->category) === $category)>
                        {{ $category }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-sm font-medium" for="price">価格（円）</label>
            <input id="price" name="price" type="number" min="0" max="100000" step="10"
                   value="{{ old('price', $menuItem->price) }}" required
                   class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
        </div>

        <div>
            <label class="block text-sm font-medium" for="sort_order">表示順</label>
            <input id="sort_order" name="sort_order" type="number" min="0" max="9999" step="1"
                   value="{{ old('sort_order', $menuItem->sort_order) }}" required
                   class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
        </div>
    </div>

    <div>
        <label class="block text-sm font-medium" for="is_active">販売状態</label>
        <select id="is_active" name="is_active" class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            <option value="1" @selected($active === '1')>販売中</option>
            <option value="0" @selected($active === '0')>販売停止</option>
        </select>
    </div>

    <div>
        <label class="block text-sm font-medium" for="description">説明（任意）</label>
        <textarea id="description" name="description" rows="3" maxlength="500"
                  class="mt-1 w-full rounded border border-slate-300 px-3 py-2">{{ old('description', $menuItem->description) }}</textarea>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
            <label class="block text-sm font-medium" for="daily_limit">1 日注文上限（個数）</label>
            <input id="daily_limit" name="daily_limit" type="number" min="1" max="9999" step="1"
                   value="{{ old('daily_limit', $menuItem->daily_limit) }}"
                   class="mt-1 w-full rounded border border-slate-300 px-3 py-2">
            <p class="mt-1 text-xs text-slate-500">空欄の場合は上限なし（無制限）です。</p>
        </div>

        <div>
            <label class="block text-sm font-medium" for="photo">写真（JPEG・PNG・WebP / 4 MB まで）</label>
            <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp"
                   class="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm">

            @if ($isExisting)
                <label class="mt-2 flex items-center gap-2 text-sm">
                    <input type="checkbox" name="remove_photo" value="1" class="rounded border-slate-300">
                    写真を削除する
                </label>
            @endif
        </div>
    </div>

    @if ($isExisting)
        <div>
            <span class="block text-sm font-medium">現在の写真</span>
            <div class="mt-1">
                @include('menu-items._photo', ['item' => $menuItem, 'size' => 'h-24 w-24'])
            </div>

            @if ($menuItem->photo_path !== null && ! $menuItem->hasPhoto())
                <p class="mt-1 text-xs text-red-700">
                    画像ファイルが見つかりません。写真をアップロードし直してください。
                </p>
            @endif
        </div>
    @endif
</div>
