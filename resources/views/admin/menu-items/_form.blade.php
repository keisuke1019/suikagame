@php
    $active = old('is_active', $menuItem->is_active ? '1' : '0');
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
</div>
