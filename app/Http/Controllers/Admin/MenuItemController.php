<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreMenuItemRequest;
use App\Models\MenuItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Throwable;

class MenuItemController extends Controller
{
    public function index(): View
    {
        return view('admin.menu-items.index', [
            'menuItems' => MenuItem::query()
                ->orderBy('category')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(),
            'categories' => config('cafeteria.categories'),
        ]);
    }

    public function create(): View
    {
        return view('admin.menu-items.create', [
            'menuItem' => new MenuItem(['sort_order' => 0, 'is_active' => true, 'price' => 0]),
            'categories' => config('cafeteria.categories'),
        ]);
    }

    public function store(StoreMenuItemRequest $request): RedirectResponse
    {
        $menuItem = MenuItem::create($request->validated());

        return redirect()
            ->route('admin.menu-items.index')
            ->with('status', "メニュー「{$menuItem->name}」を追加しました。");
    }

    public function edit(MenuItem $menuItem): View
    {
        $this->authorize('update', $menuItem);

        return view('admin.menu-items.edit', [
            'menuItem' => $menuItem,
            'categories' => config('cafeteria.categories'),
        ]);
    }

    public function update(StoreMenuItemRequest $request, MenuItem $menuItem): RedirectResponse
    {
        $this->authorize('update', $menuItem);

        $menuItem->update($request->validated());

        return redirect()
            ->route('admin.menu-items.index')
            ->with('status', "メニュー「{$menuItem->name}」を更新しました。");
    }

    public function destroy(MenuItem $menuItem): RedirectResponse
    {
        $this->authorize('delete', $menuItem);

        if ($menuItem->isReferenced()) {
            return redirect()
                ->route('admin.menu-items.index')
                ->with('error', "「{$menuItem->name}」は予約履歴で参照されているため削除できません。販売停止にしてください。");
        }

        try {
            $menuItem->delete();
        } catch (Throwable $exception) {
            report($exception);

            return redirect()
                ->route('admin.menu-items.index')
                ->with('error', "「{$menuItem->name}」を削除できませんでした。販売停止にしてください。");
        }

        return redirect()
            ->route('admin.menu-items.index')
            ->with('status', "メニュー「{$menuItem->name}」を削除しました。");
    }
}
