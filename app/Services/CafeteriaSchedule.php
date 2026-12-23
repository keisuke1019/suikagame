<?php

namespace App\Services;

use App\Models\Reservation;
use Carbon\Carbon;

/**
 * 食堂の受取スロット（締切・予約可能期間）を扱う状態なしサービス.
 */
class CafeteriaSchedule
{
    /**
     * @var list<string>
     */
    private array $slots;

    public function __construct()
    {
        $this->slots = $this->buildSlots();
    }

    /**
     * 受取スロットの開始時刻一覧（'H:i'）.
     *
     * @return list<string>
     */
    public function slots(): array
    {
        return $this->slots;
    }

    public function capacity(): int
    {
        return (int) config('cafeteria.slot_capacity');
    }

    /**
     * 予約可能な最初の日付.
     */
    public function earliestDate(): string
    {
        return now()->toDateString();
    }

    /**
     * 予約可能な最後の日付.
     */
    public function latestDate(): string
    {
        return now()->addDays((int) config('cafeteria.booking_horizon_days'))->toDateString();
    }

    public function slotStart(string $date, string $slot): Carbon
    {
        return Carbon::parse($date.' '.$slot);
    }

    public function reservationDeadline(string $date, string $slot): Carbon
    {
        return $this->slotStart($date, $slot)->subMinutes((int) config('cafeteria.reserve_lead_minutes'));
    }

    public function cancelDeadline(string $date, string $slot): Carbon
    {
        return $this->slotStart($date, $slot)->subMinutes((int) config('cafeteria.cancel_lead_minutes'));
    }

    public function isValidSlot(string $slot): bool
    {
        return in_array($slot, $this->slots, true);
    }

    /**
     * 指定日付・スロットが予約可能か（締切前か）.
     */
    public function isBookable(string $date, string $slot, ?Carbon $now = null): bool
    {
        if (! $this->isValidSlot($slot)) {
            return false;
        }

        return ($now ?? now())->lte($this->reservationDeadline($date, $slot));
    }

    /**
     * 指定予約をキャンセル可能か（締切前か）.
     */
    public function isCancellable(Reservation $reservation, ?Carbon $now = null): bool
    {
        $date = $reservation->pickup_date instanceof Carbon
            ? $reservation->pickup_date->toDateString()
            : (string) $reservation->pickup_date;

        return ($now ?? now())->lt($this->cancelDeadline($date, $reservation->pickup_slot));
    }

    /**
     * 指定日付で予約可能なスロット.
     *
     * @return list<string>
     */
    public function bookableSlots(string $date, ?Carbon $now = null): array
    {
        return array_values(array_filter(
            $this->slots,
            fn (string $slot): bool => $this->isBookable($date, $slot, $now),
        ));
    }

    /**
     * @return list<string>
     */
    private function buildSlots(): array
    {
        $slots = [];
        $cursor = Carbon::parse('1970-01-01 '.config('cafeteria.open_time'));
        $end = Carbon::parse('1970-01-01 '.config('cafeteria.close_time'));
        $minutes = max(1, (int) config('cafeteria.slot_minutes'));

        while ($cursor->lte($end)) {
            $slots[] = $cursor->format('H:i');
            $cursor = $cursor->addMinutes($minutes);
        }

        return $slots;
    }
}
