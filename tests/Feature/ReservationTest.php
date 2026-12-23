<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReservationTest extends TestCase
{
    use RefreshDatabase;

    /** テスト中の現在時刻（JST）。11:00 / 11:30 は締切超過、12:00 以降は受付中 */
    private const NOW = '2026-06-15 10:00';

    private const BOOKABLE_DATE = '2026-06-17';

    private const BOOKABLE_SLOT = '12:00';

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

    private function menuItem(int $price = 500, bool $active = true): MenuItem
    {
        return MenuItem::factory()->create([
            'price' => $price,
            'is_active' => $active,
            'category' => '定食',
        ]);
    }

    private function payload(MenuItem $item, int $quantity, ?string $date = null, ?string $slot = null): array
    {
        return [
            'pickup_date' => $date ?? self::BOOKABLE_DATE,
            'pickup_slot' => $slot ?? self::BOOKABLE_SLOT,
            'items' => [
                ['menu_item_id' => $item->id, 'quantity' => $quantity],
            ],
        ];
    }

    public function test_user_can_create_reservation(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(600);

        $response = $this->actingAs($user)->post(route('reservations.store'), $this->payload($item, 2));

        $response->assertSessionHasNoErrors();
        $response->assertRedirect();

        $reservation = Reservation::query()->firstOrFail();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'user_id' => $user->id,
            'pickup_date' => self::BOOKABLE_DATE,
            'pickup_slot' => self::BOOKABLE_SLOT,
            'status' => ReservationStatus::Pending->value,
            'total_amount' => 1200,
        ]);

        $this->assertDatabaseHas('reservation_items', [
            'reservation_id' => $reservation->id,
            'menu_item_id' => $item->id,
            'quantity' => 2,
            'unit_price' => 600,
        ]);
    }

    public function test_reservation_within_capacity_succeeds_but_exceeding_is_rejected(): void
    {
        config(['cafeteria.slot_capacity' => 5]);

        $user = User::factory()->create();
        $item = $this->menuItem(500);

        $existing = Reservation::factory()->create([
            'user_id' => $user->id,
            'pickup_date' => self::BOOKABLE_DATE,
            'pickup_slot' => self::BOOKABLE_SLOT,
            'status' => ReservationStatus::Pending,
        ]);

        $existing->items()->create([
            'menu_item_id' => $item->id,
            'quantity' => 4,
            'unit_price' => $item->price,
        ]);

        // 残り 1 個なので 1 個は成功する
        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 1))
            ->assertSessionHasNoErrors();

        // 残り 0 個になったため拒否される
        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 1))
            ->assertSessionHasErrors('pickup_slot');
    }

    public function test_cancelled_reservations_do_not_consume_capacity(): void
    {
        config(['cafeteria.slot_capacity' => 2]);

        $user = User::factory()->create();
        $item = $this->menuItem();

        $cancelled = Reservation::factory()->create([
            'user_id' => $user->id,
            'pickup_date' => self::BOOKABLE_DATE,
            'pickup_slot' => self::BOOKABLE_SLOT,
            'status' => ReservationStatus::Cancelled,
        ]);

        $cancelled->items()->create([
            'menu_item_id' => $item->id,
            'quantity' => 2,
            'unit_price' => $item->price,
        ]);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 2))
            ->assertSessionHasNoErrors();
    }

    public function test_slot_after_deadline_is_rejected(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem();

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 1, '2026-06-15', '11:00'))
            ->assertSessionHasErrors('pickup_slot');

        $this->assertDatabaseCount('reservations', 0);
    }

    public function test_past_date_is_rejected(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem();

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 1, '2026-06-14', self::BOOKABLE_SLOT))
            ->assertSessionHasErrors('pickup_date');
    }

    public function test_inactive_menu_item_is_rejected(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem(500, false);

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 1))
            ->assertSessionHasErrors('items');
    }

    public function test_quantity_out_of_range_is_rejected(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem();

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 0))
            ->assertSessionHasErrors('items.0.quantity');

        $this->actingAs($user)
            ->post(route('reservations.store'), $this->payload($item, 11))
            ->assertSessionHasErrors('items.0.quantity');
    }

    public function test_duplicate_menu_item_rows_are_rejected(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem();

        $this->actingAs($user)->post(route('reservations.store'), [
            'pickup_date' => self::BOOKABLE_DATE,
            'pickup_slot' => self::BOOKABLE_SLOT,
            'items' => [
                ['menu_item_id' => $item->id, 'quantity' => 1],
                ['menu_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertSessionHasErrors('items.1.menu_item_id');
    }

    public function test_too_many_items_in_one_reservation_is_rejected(): void
    {
        $user = User::factory()->create();

        $items = collect(range(1, 6))
            ->map(fn () => $this->menuItem())
            ->map(fn (MenuItem $item) => ['menu_item_id' => $item->id, 'quantity' => 1])
            ->all();

        $this->actingAs($user)->post(route('reservations.store'), [
            'pickup_date' => self::BOOKABLE_DATE,
            'pickup_slot' => self::BOOKABLE_SLOT,
            'items' => $items,
        ])->assertSessionHasErrors('items');
    }

    public function test_user_can_cancel_before_deadline(): void
    {
        $user = User::factory()->create();
        $item = $this->menuItem();

        $reservation = Reservation::factory()->create([
            'user_id' => $user->id,
            'pickup_date' => '2026-06-15',
            'pickup_slot' => '13:00',
            'status' => ReservationStatus::Pending,
        ]);

        $reservation->items()->create([
            'menu_item_id' => $item->id,
            'quantity' => 1,
            'unit_price' => $item->price,
        ]);

        $this->actingAs($user)
            ->post(route('reservations.cancel', $reservation))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Cancelled->value,
        ]);
    }

    public function test_user_cannot_cancel_after_deadline(): void
    {
        $user = User::factory()->create();

        $reservation = Reservation::factory()->create([
            'user_id' => $user->id,
            'pickup_date' => '2026-06-15',
            'pickup_slot' => '11:00',
            'status' => ReservationStatus::Confirmed,
        ]);

        // 受取開始時刻ちょうどではキャンセル不可
        $this->travelTo(Carbon::parse('2026-06-15 11:00'));

        $this->actingAs($user)
            ->post(route('reservations.cancel', $reservation))
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('reservations', [
            'id' => $reservation->id,
            'status' => ReservationStatus::Confirmed->value,
        ]);
    }

    public function test_user_cannot_view_other_users_reservation(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $reservation = Reservation::factory()->create(['user_id' => $owner->id]);

        $this->actingAs($other)
            ->get(route('reservations.show', $reservation))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('reservations.show', $reservation))
            ->assertOk();
    }

    public function test_availability_endpoint_reports_remaining_capacity(): void
    {
        config(['cafeteria.slot_capacity' => 10]);

        $user = User::factory()->create();
        $item = $this->menuItem();

        $reservation = Reservation::factory()->create([
            'user_id' => $user->id,
            'pickup_date' => self::BOOKABLE_DATE,
            'pickup_slot' => self::BOOKABLE_SLOT,
            'status' => ReservationStatus::Confirmed,
        ]);

        $reservation->items()->create([
            'menu_item_id' => $item->id,
            'quantity' => 3,
            'unit_price' => $item->price,
        ]);

        $response = $this->actingAs($user)
            ->getJson(route('reservations.availability', ['date' => self::BOOKABLE_DATE]))
            ->assertOk()
            ->assertJsonStructure([
                'date',
                'capacity',
                'availability' => [['slot', 'capacity', 'used', 'remaining', 'bookable']],
            ]);

        $slot = collect($response->json('availability'))->firstWhere('slot', self::BOOKABLE_SLOT);

        $this->assertSame(3, $slot['used']);
        $this->assertSame(7, $slot['remaining']);
        $this->assertTrue($slot['bookable']);
    }
}

