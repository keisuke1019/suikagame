<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReservationTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['name' => '管理者']);

        return $user->forceFill(['is_admin' => true]);
    }

    public function test_admin_can_view_daily_reservations(): void
    {
        $admin = $this->admin();

        Reservation::factory()->create([
            'pickup_date' => now()->toDateString(),
            'pickup_slot' => '12:00',
            'status' => ReservationStatus::Pending,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.reservations.index', ['date' => now()->toDateString()]))
            ->assertOk()
            ->assertSee('12:00');
    }

    public function test_admin_can_transition_reservation_status(): void
    {
        $admin = $this->admin();
        $reservation = Reservation::factory()->create(['status' => ReservationStatus::Pending]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.status', $reservation), ['status' => ReservationStatus::Confirmed->value])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.status', $reservation), ['status' => ReservationStatus::PickedUp->value])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::PickedUp->value,
        ]);
    }

    public function test_picked_up_reservation_cannot_be_cancelled(): void
    {
        $admin = $this->admin();
        $reservation = Reservation::factory()->create(['status' => ReservationStatus::PickedUp]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.status', $reservation), ['status' => ReservationStatus::Cancelled->value])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::PickedUp->value,
        ]);
    }

    public function test_invalid_status_value_is_rejected(): void
    {
        $admin = $this->admin();
        $reservation = Reservation::factory()->create(['status' => ReservationStatus::Pending]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.status', $reservation), ['status' => 'done'])
            ->assertSessionHasErrors('status');
    }

    public function test_admin_can_cancel_users_reservation(): void
    {
        $admin = $this->admin();
        $reservation = Reservation::factory()->create([
            'pickup_date' => now()->addDay()->toDateString(),
            'pickup_slot' => '13:00',
            'status' => ReservationStatus::Confirmed,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.reservations.status', $reservation), ['status' => ReservationStatus::Cancelled->value])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Cancelled->value,
        ]);
    }

    public function test_non_admin_cannot_access_admin_pages(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.reservations.index'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.menu-items.index'))->assertForbidden();
        $this->actingAs($user)->post(route('admin.menu-items.store'), [])->assertForbidden();
    }

    public function test_guest_cannot_access_admin_pages(): void
    {
        $this->get(route('admin.reservations.index'))->assertRedirect(route('login'));
    }
}
