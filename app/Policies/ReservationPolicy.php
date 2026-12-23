<?php

namespace App\Policies;

use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * 本人または管理者のみ閲覧できる.
     */
    public function view(User $user, Reservation $reservation): bool
    {
        return $user->id === $reservation->user_id || $user->is_admin;
    }

    /**
     * キャンセルは本人または管理者.
     */
    public function cancel(User $user, Reservation $reservation): bool
    {
        return $user->id === $reservation->user_id || $user->is_admin;
    }

    /**
     * ステータス変更（提供側操作）は管理者のみ.
     */
    public function updateStatus(User $user, Reservation $reservation): bool
    {
        return $user->is_admin;
    }
}
