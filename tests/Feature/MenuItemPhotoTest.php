<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MenuItemPhotoTest extends TestCase
{
    use RefreshDatabase;

    /** 1x1 の実 JPEG バイト列（gd 未導入のため fake()->image() は使えない） */
    private const JPEG_BASE64 = '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0a'
        .'HBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAAAAAAAAAAAAAACf/EABQQAQ'
        .'AAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AVN//2Q==';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    private function admin(): User
    {
        return User::factory()->create(['name' => '管理者'])->forceFill(['is_admin' => true]);
    }

    private function jpeg(string $name = 'curry.jpg'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, base64_decode(self::JPEG_BASE64));
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'テスト商品',
            'category' => '定食',
            'price' => 700,
            'is_active' => '1',
            'sort_order' => 1,
            'daily_limit' => 10,
        ], $overrides);
    }

    public function test_admin_can_upload_photo(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg(),
        ]))->assertSessionHasNoErrors();

        $item = MenuItem::firstWhere('name', 'テスト商品');

        $this->assertNotNull($item->photo_path);
        $this->assertStringStartsWith('menu-items/', $item->photo_path);
        Storage::disk('public')->assertExists($item->photo_path);
        $this->assertNotNull($item->photoUrl());
        $this->assertTrue($item->hasPhoto());
    }

    public function test_photo_is_optional(): void
    {
        $this->actingAs($this->admin())
            ->post(route('admin.menu-items.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $item = MenuItem::firstWhere('name', 'テスト商品');

        $this->assertNull($item->photo_path);
        $this->assertFalse($item->hasPhoto());
        $this->assertNull($item->photoUrl());
    }

    public function test_non_image_content_is_rejected_and_no_file_is_saved(): void
    {
        // 実ファイル（中身はテキスト）を .jpg として偽装して finfo による検出を検証する
        $path = tempnam(sys_get_temp_dir(), 'fake-photo');
        file_put_contents($path, 'this is not an image');

        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), $this->payload([
            'photo' => new UploadedFile($path, 'fake.jpg', null, null, true),
        ]))->assertSessionHasErrors('photo');

        $this->assertSame([], Storage::disk('public')->files('menu-items'));
        $this->assertSame(0, MenuItem::query()->count());
    }

    public function test_disallowed_extension_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), $this->payload([
            'photo' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ]))->assertSessionHasErrors('photo');

        $this->assertSame([], Storage::disk('public')->files('menu-items'));
    }

    public function test_oversized_photo_is_rejected(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), $this->payload([
            'photo' => UploadedFile::fake()->create('big.jpg', 5000, 'image/jpeg'),
        ]))->assertSessionHasErrors('photo');

        $this->assertSame([], Storage::disk('public')->files('menu-items'));
    }

    public function test_replacing_photo_removes_the_old_file(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg('first.jpg'),
        ]));

        $item = MenuItem::firstWhere('name', 'テスト商品');
        $oldPath = $item->photo_path;

        $this->actingAs($admin)->put(route('admin.menu-items.update', $item), $this->payload([
            'photo' => $this->jpeg('second.jpg'),
        ]))->assertSessionHasNoErrors();

        $item->refresh();

        $this->assertNotSame($oldPath, $item->photo_path);
        Storage::disk('public')->assertExists($item->photo_path);
        Storage::disk('public')->assertMissing($oldPath);
        $this->assertCount(1, Storage::disk('public')->files('menu-items'));
    }

    public function test_remove_photo_flag_clears_path_and_file(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg(),
        ]));

        $item = MenuItem::firstWhere('name', 'テスト商品');
        $path = $item->photo_path;

        $this->actingAs($admin)->put(route('admin.menu-items.update', $item), $this->payload([
            'remove_photo' => '1',
        ]))->assertSessionHasNoErrors();

        $item->refresh();

        $this->assertNull($item->photo_path);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_update_without_photo_changes_keeps_existing_photo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg(),
        ]));

        $item = MenuItem::firstWhere('name', 'テスト商品');
        $path = $item->photo_path;

        $this->actingAs($admin)->put(route('admin.menu-items.update', $item), $this->payload([
            'price' => 900,
        ]))->assertSessionHasNoErrors();

        $item->refresh();

        $this->assertSame($path, $item->photo_path);
        $this->assertSame(900, $item->price);
        Storage::disk('public')->assertExists($path);
    }

    public function test_deleting_item_removes_its_photo(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg(),
        ]));

        $item = MenuItem::firstWhere('name', 'テスト商品');
        $path = $item->photo_path;

        $this->actingAs($admin)
            ->delete(route('admin.menu-items.destroy', $item))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('menu_items', ['id' => $item->id]);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_non_admin_cannot_upload_photo(): void
    {
        $this->actingAs(User::factory()->create())->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg(),
        ]))->assertForbidden();

        $this->assertSame([], Storage::disk('public')->files('menu-items'));
    }

    public function test_public_menu_page_renders_photo(): void
    {
        $this->actingAs($this->admin())->post(route('admin.menu-items.store'), $this->payload([
            'photo' => $this->jpeg(),
        ]));

        $item = MenuItem::firstWhere('name', 'テスト商品');

        $this->get(route('menu.index'))
            ->assertOk()
            ->assertSee($item->photo_path, false);
    }

    public function test_missing_photo_file_is_not_rendered(): void
    {
        $item = MenuItem::factory()->create([
            'name' => '欠損商品',
            'photo_path' => 'menu-items/does-not-exist.jpg',
        ]);

        $this->assertFalse($item->hasPhoto());

        $this->get(route('menu.index'))
            ->assertOk()
            ->assertSee('欠損商品')
            ->assertDontSee('menu-items/does-not-exist.jpg', false);
    }
}

