<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MenuItemAdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create(['name' => '管理者']);

        return $user->forceFill(['is_admin' => true]);
    }

    public function test_admin_can_create_menu_item(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), [
            'name' => '唐揚げ定食',
            'category' => '定食',
            'price' => 850,
            'description' => '唐揚げ 5 個',
            'is_active' => '1',
            'sort_order' => 3,
            'daily_limit' => 15,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_items', [
            'name' => '唐揚げ定食',
            'price' => 850,
            'is_active' => true,
            'daily_limit' => 15,
        ]);
    }

    public function test_admin_can_update_menu_item(): void
    {
        $item = MenuItem::factory()->create(['is_active' => true, 'price' => 500]);

        $this->actingAs($this->admin())->put(route('admin.menu-items.update', $item), [
            'name' => $item->name,
            'category' => $item->category,
            'price' => 600,
            'description' => null,
            'is_active' => '0',
            'sort_order' => 1,
            'daily_limit' => 8,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('menu_items', [
            'id' => $item->id,
            'price' => 600,
            'is_active' => false,
            'daily_limit' => 8,
        ]);
    }

    public function test_invalid_menu_item_input_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), [
            'name' => '',
            'category' => '存在しないカテゴリ',
            'price' => -100,
            'is_active' => '1',
            'sort_order' => 0,
        ])->assertSessionHasErrors(['name', 'category', 'price']);
    }

    public function test_referenced_menu_item_cannot_be_deleted(): void
    {
        $item = MenuItem::factory()->create();

        $reservation = Reservation::factory()->create();

        ReservationItem::factory()->create([
            'reservation_id' => $reservation->id,
            'menu_item_id' => $item->id,
        ]);

        $this->actingAs($this->admin())
            ->delete(route('admin.menu-items.destroy', $item))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('menu_items', ['id' => $item->id]);
    }

    public function test_unreferenced_menu_item_can_be_deleted(): void
    {
        $item = MenuItem::factory()->create();

        $this->actingAs($this->admin())
            ->delete(route('admin.menu-items.destroy', $item))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('menu_items', ['id' => $item->id]);
    }

    public function test_public_menu_page_hides_inactive_items(): void
    {
        MenuItem::factory()->create(['name' => '販売中商品', 'is_active' => true]);
        MenuItem::factory()->create(['name' => '停止商品', 'is_active' => false]);

        $this->get(route('menu.index'))
            ->assertOk()
            ->assertSee('販売中商品')
            ->assertDontSee('停止商品');
    }
}
