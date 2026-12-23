<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    /** ゲストは予約画面にアクセスできず、ログインへ誘導される */
    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('reservations.create'))
            ->assertRedirect(route('login'));

        $this->get(route('reservations.index'))
            ->assertRedirect(route('login'));
    }

    /** 公開メニューはログイン不要で閲覧できる */
    public function test_menu_is_public(): void
    {
        $this->get(route('menu.index'))->assertOk();
    }

    /** 新規登録できる */
    public function test_user_can_register(): void
    {
        $response = $this->post(route('register'), [
            'name' => 'テスト ユーザー',
            'email' => 'new@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertRedirect(route('reservations.index'));
        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'is_admin' => false]);
    }

    /** 重複メールは登録できない */
    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'dup@example.com']);

        $this->post(route('register'), [
            'name' => '重複ユーザー',
            'email' => 'dup@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /** ログインできる */
    public function test_user_can_login(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertRedirect(route('reservations.index'));

        $this->assertAuthenticatedAs($user);
    }

    /** 誤ったパスワードではログインできない */
    public function test_login_fails_with_wrong_password(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    /** ログアウトできる */
    public function test_user_can_logout(): void
    {
        $user = User::factory()->create(['password' => 'password123']);

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('menu.index'));

        $this->assertGuest();
    }
}
