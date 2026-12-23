# 設計 — 食堂の注文予約システム

前提: `requirements.md` の F-1〜F-12、Q1〜Q7 の提案値を承認済み（認証あり / 管理者あり / 時間スロット枠あり）。

## 1. アーキテクチャ方針と検討結果
| 論点 | 採用案 | 却下案と理由 |
| --- | --- | --- |
| 認証 | 自前の Auth コントローラ 4 ルート（`Auth` ファサードのみ使用） | Breeze / Fortify → 新規依存の追加と既存挙動変更リスク |
| フロント | Blade レイアウト + 注文フォームのみ Vue で部分マウント | Inertia / SPA → 要件に対して過剰、既存 Vite 構成を壊す |
| 枠（キャパシティ） | `config/cafeteria.php` の固定値 + 予約明細の**前集計**で判定 | 在庫テーブル（menu×date×slot）や容量編集 CRUD → スコープ超過 |
| 排他制御 | `DB::transaction()` 内の再集計（SQLite の書き込み直列化に依存） | `lockForUpdate()` → SQLite 非対応 |
| 履歴整合性 | 明細に `unit_price` をスナップショット、メニュー削除は `restrictOnDelete` | Soft delete → 参照整合性は restrict で担保できるため不要 |
| ドメインロジック | Service 層（`ReservationService` / `CafeteriaSchedule`）に集約、コントローラは薄く保つ | コントローラ直書き → 排他ロジックの再利用・テストが困難 |

## 2. データモデル

### users（既存 + 追加列）
| 列 | 型 | 備考 |
| --- | --- | --- |
| is_admin | boolean default false | 管理者フラグ。編集 UI は作らない（自己降格事故を避ける） |

### menu_items
| 列 | 型 | 備考 |
| --- | --- | --- |
| id | id | |
| name | string(100) | |
| description | text nullable | |
| category | string(50) | 定食 / 麺類 / 軽食 / デザート / 飲料 |
| price | unsignedInteger | 円（税別表示、0 円 = サービス品許容） |
| is_active | boolean default true | 販売停止は削除ではなくこれで行う |
| sort_order | unsignedInteger default 0 | 一覧の表示順 |
| timestamps | | |

index: `(is_active, category, sort_order)`

### reservations
| 列 | 型 | 備考 |
| --- | --- | --- |
| id | id | |
| user_id | foreignId → users `cascadeOnDelete` | |
| code | string(12) unique | 予約番号 `R-XXXXXX`（受け渡し照合用） |
| pickup_date | date | |
| pickup_slot | time | `11:30` 形式（スロット開始時刻） |
| status | string default `pending` | enum 値を保存 |
| total_amount | unsignedInteger | 明細合計のスナップショット |
| timestamps | | |

index: `(pickup_date, pickup_slot, status)`

### reservation_items
| 列 | 型 | 備考 |
| --- | --- | --- |
| id | id | |
| reservation_id | foreignId → reservations `cascadeOnDelete` | |
| menu_item_id | foreignId → menu_items `restrictOnDelete` | 参照中のメニュー削除を DB レベルで防止 |
| quantity | unsignedInteger | |
| unit_price | unsignedInteger | 注文時点価格のスナップショット |

index: `(reservation_id)`, `(menu_item_id)`

## 3. ステータス状態遷移
`App\Enums\ReservationStatus`（string backed enum、`label()` と `allowedTransitions()` を持つ）

```
pending ──> confirmed ──> picked_up
   │            │
   └──> cancelled <──┘        picked_up からの cancelled は禁止
```
- ユーザー操作: `pending|confirmed` かつ **スロット開始前** なら `cancelled` 可
- 管理者操作: 上記遷移マップに従い `confirmed` / `picked_up` / `cancelled` へ変更可（締切無制限）

## 4. ドメインロジック

### config/cafeteria.php（単一の設定源）
```php
'open_time' => '11:00', 'close_time' => '14:00', 'slot_minutes' => 30,   // 11:00〜14:00 = 7スロット
'slot_capacity' => 40,          // 1スロットあたりの提供個数上限（明細数量の合計）
'reserve_lead_minutes' => 120,  // 開始の2時間前まで予約可
'cancel_lead_minutes' => 0,     // 開始直前までキャンセル可
'booking_horizon_days' => 14,   // 予約可能期間
'max_items_per_reservation' => 5,
'max_quantity_per_item' => 10,
```

### App\Services\CafeteriaSchedule（状態なし・純粋ロジック）
- `slots(): list<string>` — open〜close を slot_minutes で刻んだ `H:i` 一覧
- `slotStart(string $date, string $slot): Carbon` — `Asia/Tokyo` で解決
- `isBookable(Carbon $now, string $date, string $slot): bool` — `now <= start - reserve_lead`
- `isCancellable(Carbon $now, Reservation $r): bool`
- `remainingCapacity(int $used): int`

### App\Services\ReservationService
- `create(User $user, array $data): Reservation`
  1. `DB::transaction()` 内で実行
  2. 締切チェック（`isBookable`）→ 違反なら `ValidationException`（`pickup_slot` に日本語エラー）
  3. 同一 `(pickup_date, pickup_slot)` の `status in (pending, confirmed)` の明細数量合計 `used` を集計
  4. `used + 新規合計 > slot_capacity` → `ValidationException`（`pickup_slot` に「この時間帯の枠が埋まっています（残り n 個）」）
  5. `code` を衝突リトライ付きで採番し、予約 + 明細を作成（`total_amount` を確定）
- `cancel(Reservation $r): void` — 所有権は Policy、締切とステータスはここで検証
- `updateStatus(Reservation $r, ReservationStatus $to): void` — 遷移マップ外は `ValidationException`
- `usedCapacity(string $date, string $slot): int` — 一覧・フォームの残り枠表示用

例外: `App\Exceptions\SlotFullException`（`ValidationException` に変換してフォーム上部に表示）

## 5. ルート一覧（routes/web.php）
| Method | URI | Action | Middleware |
| --- | --- | --- | --- |
| GET | `/` | `ReservationController@index`（自分の予約一覧） | `auth` |
| GET | `/menu` | `MenuItemController@index`（公開メニュー一覧） | — |
| GET | `/reservations/create` | `ReservationController@create`（Vue フォーム） | `auth` |
| GET | `/reservations/availability` | `ReservationController@availability`（JSON: 日付の残り枠） | `auth` |
| POST | `/reservations` | `ReservationController@store` | `auth` |
| GET | `/reservations/{reservation}` | `ReservationController@show` | `auth` + policy |
| POST | `/reservations/{reservation}/cancel` | `ReservationController@cancel` | `auth` + policy |
| GET | `/admin/reservations` | `Admin\ReservationController@index`（日付・スロット別の集計と一覧） | `auth`, `admin` |
| POST | `/admin/reservations/{reservation}/status` | `Admin\ReservationController@updateStatus` | `auth`, `admin` |
| GET/POST/PUT/DELETE | `/admin/menu-items` | `Admin\MenuItemController`（resource） | `auth`, `admin` |
| GET/POST | `/register` | `Auth\RegisteredController@create|store` | `guest` |
| GET/POST | `/login` | `Auth\AuthenticatedController@create|store` | `guest` |
| POST | `/logout` | `Auth\AuthenticatedController@destroy` | `auth` |

- `{reservation}` は `{reservation}`（implicit binding）。`/` は既存 `welcome` へのルート差し替え（`welcome.blade.php` と `public/suika.html` は無変更）。
- `bootstrap/app.php` の `withMiddleware` にエイリアス `admin` → `EnsureIsAdmin` を登録。

## 6. 認可
- `EnsureIsAdmin`（`abort(403, '管理者のみがアクセスできます。')`）
- `ReservationPolicy`: `view` = 本人 or 管理者 / `update`（ステータス変更）= 管理者 / `cancel` = 本人 or 管理者
- `MenuItemPolicy`: `view` = 誰でも / `create|update|delete` = 管理者
- ゲストは `/login` へリダイレクト（Laravel 標準 `auth` ミドルウェア）

## 7. 画面構成（Blade + Vue + Tailwind）
```
resources/views/
  layouts/app.blade.php        ナビ（予約一覧 / メニュー / 予約する / 管理）+ flash + @vite
  auth/login.blade.php  auth/register.blade.php
  reservations/index.blade.php  今後の予約 / 履歴、ステータスバッジ、空状態
  reservations/create.blade.php Vue <order-form> をマウント
  reservations/show.blade.php   予約番号・明細・合計・キャンセルボタン
  menu/index.blade.php          カテゴリ別一覧（公開）
  admin/reservations/index.blade.php  日付選択 + スロット別残枠 + ステータス操作
  admin/menu-items/index|create|edit.blade.php + _form partial
resources/js/
  app.js                       #order-form があれば Vue をマウント（axios は既存維持）
  components/OrderForm.vue     数量ステッパー / スロット選択（残枠表示） / 合計金額 / CSRF
```
- Vue は `props`（`menuItems`, `slots`, `availability`, `errors`）を Blade の `data-*`（`@json`）で受け取る SPA でない構成。スロット変更時は `GET /reservations/availability?date=...` を axios で取得して残枠を反映。
- `vite.config.js` に `@vitejs/plugin-vue` を追加、依存は `vue` と `@vitejs/plugin-vue` のみ追加。
- 時刻の一貫性のため `.env` / `.env.example` に `APP_TIMEZONE=Asia/Tokyo` を追加（既存データなし、テストは `:memory:` のため影響なし）。

## 8. バリデーション（FormRequest・日本語メッセージ）
`StoreReservationRequest`
- `pickup_date`: `required|date|after_or_equal:today|before_or_equal:` + horizon
- `pickup_slot`: `required|in:` 設定のスロット
- `items`: `required|array|min:1|max:5`
- `items.*.menu_item_id`: `required|integer|distinct|exists:menu_items,id` ＋ Service 側で `is_active` を検証
- `items.*.quantity`: `required|integer|min:1|max:10`

`MenuItemRequest`（create/update 共用）
- `name` required max:100 / `category` required in 設定カテゴリ / `price` required integer 0..100000 / `description` nullable max:500 / `is_active` boolean / `sort_order` integer 0..9999

## 9. 排他制御（SQLite の制約を明示）
1. SQLite は `SELECT ... FOR UPDATE` 非対応 → `lockForUpdate()` は使わない。
2. 予約作成は `DB::transaction()` 内で「残枠集計 → 挿入」を行い、SQLite の書き込み直列化に依存する。
3. `database is locked`（`SQLSTATE[HY000] [2094]` 等）は 1 回だけ再試行し、以降は「混み合っています。時間をおいて再度お試しください。」を表示。
4. 機能テストで「上限ちょうどまで成功 → 超過は拒否」を検証する。

## 10. エッジケースと対処
| ケース | 対処 |
| --- | --- |
| 過去日付 / 締切超過スロット | フォームの選択肢から除外 + サーバー側で拒否 |
| 全スロット満杯 | フォームに満杯表示、作成不可（エラーは `pickup_slot`） |
| メニュー 0 件 | 空状態表示、予約フォームは「現在予約できるメニューがありません」 |
| 非アクティブ商品のリクエスト | Service で拒否（改ざん対策） |
| 同一商品の重複行 | `distinct` で拒否 |
| 他人の予約へのアクセス | Policy により 403 |
| `picked_up` のキャンセル | 遷移マップ外 → 日本語エラー |
| 参照中メニューの削除 | `restrictOnDelete` の例外を捕捉し「予約履歴があるため削除できません。販売停止にしてください」 |
| 日付境界（深夜） | `APP_TIMEZONE=Asia/Tokyo` で解消 |
| 0 円商品 | 価格 0 を許容 |
| 予約番号採番の衝突 | 最大 5 回リトライ、それでも衝突時は 500 ではなく再試行メッセージ |

## 11. テスト計画（`php artisan test`）
- Feature `AuthTest`: 登録 → ログイン → ログアウト、ゲストの `/reservations/create` は `/login` へ
- Feature `ReservationTest`: 作成成功（合計金額・code）、残枠ちょうどまで成功、超過拒否（日本語メッセージ）、過去スロット拒否、非アクティブ拒否、数量 0 / 11 拒否、締切前キャンセル成功、開始後キャンセル拒否、他人の予約 403
- Feature `AdminReservationTest`: `pending→confirmed→picked_up` 成功、`picked_up→cancelled` 拒否、非管理者の `/admin/*` は 403
- Feature `MenuItemAdminTest`: 作成・更新・販売停止、参照中メニューの削除拒否、一般ユーザーの `/admin/menu-items` 403
- Unit `CafeteriaScheduleTest`: スロット数 7、締切計算（2 時間前境界）、キャンセル可否境界
- 実行前に各 PHP ファイルで `php -l`、最後に `npm run build`

## 12. 成果物ファイル一覧
```
config/cafeteria.php
database/migrations/xxxx_add_is_admin_to_users_table.php
database/migrations/xxxx_create_menu_items_table.php
database/migrations/xxxx_create_reservations_table.php
database/migrations/xxxx_create_reservation_items_table.php
database/seeders/DatabaseSeeder.php（管理者・利用者・メニューのシード）
app/Enums/ReservationStatus.php
app/Models/{MenuItem,Reservation,ReservationItem}.php、app/Models/User.php（is_admin cast + relations）
app/Services/{CafeteriaSchedule,ReservationService}.php
app/Exceptions/SlotFullException.php
app/Http/Middleware/EnsureIsAdmin.php
app/Http/Controllers/Auth/{RegisteredController,AuthenticatedController}.php
app/Http/Controllers/{ReservationController,MenuItemController}.php
app/Http/Controllers/Admin/{ReservationController,MenuItemController}.php
app/Http/Requests/{StoreReservationRequest,StoreMenuItemRequest,UpdateReservationStatusRequest}.php
app/Policies/{ReservationPolicy,MenuItemPolicy}.php
routes/web.php、bootstrap/app.php（admin エイリアス）
resources/views/**、resources/js/app.js、resources/js/components/OrderForm.vue
vite.config.js、package.json（vue / @vitejs/plugin-vue）
tests/{Feature,Unit}/**、README.md（使い方・起動手順を追記）
```
