<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyLimitTest extends TestCase
{
    use RefreshDatabase;

    private const NOW = '2026-06-15 10:00';

    private const DATE_A = '2026-06-17';

    private const DATE_B = '2026-06-18';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse(self::NOW));
    }

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    private function menuItem(?int $dailyLimit, string $name = '限定商品'): MenuItem
    {
        return MenuItem::factory()->create([
            'name' => $name,
            'price' => 500,
            'category' => '定食',
            'is_active' => true,
            'daily_limit' => $dailyLimit,
        ]);
    }

    private function existingReservation(MenuItem $item, int $quantity, string $date, string $slot, ReservationStatus $status): Reservation
    {
        $reservation = Reservation::factory()->create([
            'pickup_date' => $date,
            'pickup_slot' => $slot,
            'status' => $status,
        ]);

        $reservation->items()->create([
            'menu_item_id' => $item->id,
            'quantity' => $quantity,
            'unit_price' => $item->price,
        ]);

        return $reservation;
    }

    private function payload(MenuItem $item, int $quantity, string $date = self::DATE_A, string $slot = '12:00'): array
    {
        return [
            'pickup_date' => $date,
            'pickup_slot' => $slot,
            'items' => [
                ['menu_item_id' => $item->id, 'quantity' => $quantity],
            ],
        ];
    }

    public function test_reservation_over_daily_limit_is_rejected(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(5);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 6))
            ->assertSessionHasErrors('items.0.quantity');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_reservation_exactly_at_daily_limit_succeeds(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(5);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 5))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('reservations', 1);
    }

    public function test_daily_limit_aggregates_across_slots_and_reservations(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(5);

        $this->existingReservation($item, 3, self::DATE_A, '12:00', ReservationStatus::Pending);

        // 残り 2 個なので 2 個は成功
        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 2, self::DATE_A, '13:00'))
            ->assertSessionHasNoErrors();

        // 合算で上限超過になるため拒否（スロットは違う）
        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 1, self::DATE_A, '13:30'))
            ->assertSessionHasErrors('items.0.quantity');
    }

    public function test_daily_limit_is_evaluated_per_day(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(5);

        $this->existingReservation($item, 5, self::DATE_A, '12:00', ReservationStatus::Confirmed);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 5, self::DATE_B, '12:00'))
            ->assertSessionHasNoErrors();
    }

    public function test_picked_up_reservations_count_toward_daily_limit(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(5);

        $this->existingReservation($item, 3, self::DATE_A, '11:00', ReservationStatus::PickedUp);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 3))
            ->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 2))
            ->assertSessionHasNoErrors();
    }

    public function test_cancelled_reservations_do_not_count_toward_daily_limit(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(5);

        $this->existingReservation($item, 5, self::DATE_A, '12:00', ReservationStatus::Cancelled);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 5))
            ->assertSessionHasNoErrors();
    }

    public function test_item_without_daily_limit_is_unlimited(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(null);

        $this->existingReservation($item, 30, self::DATE_A, '12:00', ReservationStatus::Confirmed);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 10))
            ->assertSessionHasNoErrors();
    }

    public function test_reservation_is_rejected_when_any_item_exceeds_limit(): void
    {
        $user = User::factory()->create();
        $limited = $this->menuItem(1, '限定A');
        $unlimited = $this->menuItem(null, '通常B');

        $this->existingReservation($limited, 1, self::DATE_A, '12:00', ReservationStatus::Pending);

        $this->actingAs($user)->post(route('reservations.store'), [
            'pickup_date' => self::DATE_A,
            'pickup_slot' => '12:30',
            'items' => [
                ['menu_item_id' => $unlimited->id, 'quantity' => 2],
                ['menu_item_id' => $limited->id, 'quantity' => 1],
            ],
        ])->assertSessionHasErrors('items.1.quantity');

        // 部分成立しない
        $this->assertDatabaseCount('reservations', 1);
        $this->assertDatabaseCount('reservation_items', 1);
    }

    public function test_availability_exposes_item_remaining_capacity(): void
    {
        $user = User::factory()->create();
        $limited = $this->menuItem(10, '限定A');
        $unlimited = $this->menuItem(null, '通常B');

        $this->existingReservation($limited, 4, self::DATE_A, '12:00', ReservationStatus::Confirmed);

        $response = $this->actingAs($user)
            ->getJson(route('reservations.availability', ['date' => self::DATE_A]))
            ->assertOk()
            ->assertJsonStructure(['date', 'capacity', 'availability', 'items'])
            ->assertJsonPath('capacity', 40);

        $items = collect($response->json('items'));

        $limitedEntry = $items->firstWhere('id', $limited->id);
        $unlimitedEntry = $items->firstWhere('id', $unlimited->id);

        $this->assertSame(4, $limitedEntry['used']);
        $this->assertSame(10, $limitedEntry['daily_limit']);
        $this->assertSame(6, $limitedEntry['remaining']);

        $this->assertNull($unlimitedEntry['daily_limit']);
        $this->assertNull($unlimitedEntry['remaining']);
    }

    public function test_admin_can_set_and_clear_daily_limit(): void
    {
        $admin = User::factory()->create(['name' => '管理者'])->forceFill(['is_admin' => true]);
        $item = $this->menuItem(10);

        $this->actingAs($admin)->put(route('admin.menu-items.update', $item), [
            'name' => $item->name,
            'category' => $item->category,
            'price' => $item->price,
            'is_active' => '1',
            'sort_order' => $item->sort_order,
            'daily_limit' => 3,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_items', ['id' => $item->id, 'daily_limit' => 3]);

        // 空欄 = 無制限（NULL）
        $this->actingAs($admin)->put(route('admin.menu-items.update', $item), [
            'name' => $item->name,
            'category' => $item->category,
            'price' => $item->price,
            'is_active' => '1',
            'sort_order' => $item->sort_order,
            'daily_limit' => '',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_items', ['id' => $item->id, 'daily_limit' => null]);
    }

    public function test_invalid_daily_limit_is_rejected(): void
    {
        $admin = User::factory()->create(['name' => '管理者'])->forceFill(['is_admin' => true]);
        $item = $this->menuItem(10);

        $this->actingAs($admin)->put(route('admin.menu-items.update', $item), [
            'name' => $item->name,
            'category' => $item->category,
            'price' => $item->price,
            'is_active' => '1',
            'sort_order' => $item->sort_order,
            'daily_limit' => 0,
        ])->assertSessionHasErrors('daily_limit');

        $this->assertDatabaseHas('menu_items', ['id' => $item->id, 'daily_limit' => 10]);
    }
}

