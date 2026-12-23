<?php

namespace Database\Seeders;

use App\Enums\ReservationStatus;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * 管理者 1 名・利用者 2 名・メニュー 8 件・サンプル予約 2 件を作成する。
     */
    public function run(): void
    {
        $admin = User::factory()->create([
            'name' => '食堂スタッフ',
            'email' => 'admin@example.com',
            'password' => 'password',
        ]);

        // is_admin は mass assignment 不可のため forceFill で昇格させる。
        $admin->forceFill(['is_admin' => true])->save();

        $users = [
            User::factory()->create([
                'name' => '山田 太郎',
                'email' => 'user1@example.com',
                'password' => 'password',
            ]),
            User::factory()->create([
                'name' => '佐藤 花子',
                'email' => 'user2@example.com',
                'password' => 'password',
            ]),
        ];

        $menuItems = [
            ['name' => '日替わり定食', 'category' => '定食', 'price' => 750, 'sort_order' => 1, 'daily_limit' => 20, 'description' => '主菜・副菜2品・ご飯・味噌汁付き'],
            ['name' => '生姜焼き定食', 'category' => '定食', 'price' => 800, 'sort_order' => 2, 'daily_limit' => 15, 'description' => '豚の生姜焼きと小鉢セット'],
            ['name' => 'カレーライス', 'category' => '定食', 'price' => 600, 'sort_order' => 3, 'daily_limit' => 25, 'description' => '中辛。トッピングはカウンターで'],
            ['name' => 'うどん（熱い）', 'category' => '麺類', 'price' => 450, 'sort_order' => 1, 'daily_limit' => 20, 'description' => 'つゆは少なめにもできます'],
            ['name' => 'そば（冷たい）', 'category' => '麺類', 'price' => 480, 'sort_order' => 2, 'daily_limit' => 15, 'description' => null],
            ['name' => 'ポテトサラダ', 'category' => '軽食', 'price' => 250, 'sort_order' => 1, 'daily_limit' => 10, 'description' => '単品注文はこちら'],
            ['name' => 'プリン', 'category' => 'デザート', 'price' => 200, 'sort_order' => 1, 'daily_limit' => 12, 'description' => '日持ちするため予約推奨'],
            ['name' => '麦茶（500ml）', 'category' => '飲料', 'price' => 150, 'sort_order' => 1, 'daily_limit' => null, 'description' => '冷たい'],
        ];

        foreach ($menuItems as $item) {
            MenuItem::create($item + ['is_active' => true]);
        }

        $pickupDate = now()->addDay()->toDateString();

        foreach ($users as $index => $user) {
            $reservation = new Reservation([
                'user_id' => $user->id,
                'pickup_date' => $pickupDate,
                'pickup_slot' => $index === 0 ? '12:00' : '12:30',
                'status' => ReservationStatus::Pending,
            ]);

            $reservation->code = 'R-'.Str::upper(Str::random(6));
            $reservation->total_amount = 0;
            $reservation->save();

            $lines = $index === 0
                ? [['name' => '日替わり定食', 'quantity' => 2], ['name' => '麦茶（500ml）', 'quantity' => 2]]
                : [['name' => 'カレーライス', 'quantity' => 1], ['name' => 'プリン', 'quantity' => 1]];

            $total = 0;

            foreach ($lines as $line) {
                $menuItem = MenuItem::query()->where('name', $line['name'])->firstOrFail();

                $reservation->items()->create([
                    'menu_item_id' => $menuItem->id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $menuItem->price,
                ]);

                $total += $menuItem->price * $line['quantity'];
            }

            $reservation->update(['total_amount' => $total]);
        }
    }
}

