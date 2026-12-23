<?php

namespace App\Policies;

use App\Models\MenuItem;
use App\Models\User;

class MenuItemPolicy
{
    /**
     * メニュー閲覧は誰でも可能.
     */
    public function view(?User $user, MenuItem $menuItem): bool
    {
        return true;
    }

    /**
     * 作成・更新・削除は管理者のみ.
     */
    public function create(User $user): bool
    {
        return $user->is_admin;
    }

    public function update(User $user, MenuItem $menuItem): bool
    {
        return $user->is_admin;
    }

    public function delete(User $user, MenuItem $menuItem): bool
    {
        return $user->is_admin;
    }
}
