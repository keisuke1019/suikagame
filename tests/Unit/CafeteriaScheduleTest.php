<?php

namespace Tests\Unit;

use App\Models\Reservation;
use App\Services\CafeteriaSchedule;
use Carbon\Carbon;
use Tests\TestCase;

class CafeteriaScheduleTest extends TestCase
{
    private function schedule(): CafeteriaSchedule
    {
        return new CafeteriaSchedule();
    }

    public function test_slots_are_generated_from_config(): void
    {
        $slots = $this->schedule()->slots();

        $this->assertCount(7, $slots);
        $this->assertSame('11:00', $slots[0]);
        $this->assertSame('14:00', $slots[6]);
    }

    public function test_capacity_comes_from_config(): void
    {
        config(['cafeteria.slot_capacity' => 42]);

        $this->assertSame(42, $this->schedule()->capacity());
    }

    public function test_booking_is_allowed_until_the_deadline_inclusive(): void
    {
        $schedule = $this->schedule();

        // 12:00 スロットの締切は同日 10:00（reserve_lead_minutes = 120）
        $this->assertTrue($schedule->isBookable('2026-06-15', '12:00', Carbon::parse('2026-06-15 10:00')));
        $this->assertFalse($schedule->isBookable('2026-06-15', '12:00', Carbon::parse('2026-06-15 10:01')));
    }

    public function test_unknown_slot_is_never_bookable(): void
    {
        $this->assertFalse($this->schedule()->isBookable('2026-06-17', '23:30'));
    }

    public function test_bookable_slots_excludes_closed_slots(): void
    {
        $bookable = $this->schedule()->bookableSlots(
            '2026-06-15',
            Carbon::parse('2026-06-15 10:00'),
        );

        $this->assertSame(['12:00', '12:30', '13:00', '13:30', '14:00'], $bookable);
    }

    public function test_cancellation_is_allowed_strictly_before_the_slot_start(): void
    {
        $schedule = $this->schedule();

        $reservation = new Reservation([
            'pickup_date' => '2026-06-15',
            'pickup_slot' => '13:00',
        ]);

        $this->assertTrue($schedule->isCancellable($reservation, Carbon::parse('2026-06-15 12:59')));
        $this->assertFalse($schedule->isCancellable($reservation, Carbon::parse('2026-06-15 13:00')));
        $this->assertFalse($schedule->isCancellable($reservation, Carbon::parse('2026-06-15 13:01')));
    }

    public function test_booking_horizon_comes_from_config(): void
    {
        config(['cafeteria.booking_horizon_days' => 3]);

        $schedule = $this->schedule();

        $this->assertSame(now()->toDateString(), $schedule->earliestDate());
        $this->assertSame(now()->addDays(3)->toDateString(), $schedule->latestDate());
    }
}
