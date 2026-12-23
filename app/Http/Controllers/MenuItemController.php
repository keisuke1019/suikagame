<?php

namespace App\Http\Controllers;

use App\Models\MenuItem;
use Illuminate\View\View;

class MenuItemController extends Controller
{
    /**
     * 公開メニュー一覧（ログイン不要）.
     */
    public function index(): View
    {
        $grouped = MenuItem::query()
            ->active()
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->groupBy('category');

        return view('menu.index', [
            'grouped' => $grouped,
            'total' => $grouped->sum(fn ($items) => $items->count()),
        ]);
    }
}
