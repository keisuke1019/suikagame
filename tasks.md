# タスク一覧 — 食堂の注文予約システム

出典: `design.md`（承認済み）。実行順は依存関係の順（後続タスクは先行タスクの成果物に依存）。
状態記号: `[ ]` 未着手 / `[~]` 進行中 / `[x]` 完了

## フェーズ A: 基盤（依存の根）

### T1 環境・設定整備（優先度: 高 / 依存: なし）
- `npm install vue @vitejs/plugin-vue`（devDependencies には入れない: vue は実行依存）
- `vite.config.js` に `vue()` プラグイン追加
- `.env` / `.env.example` に `APP_TIMEZONE=Asia/Tokyo` 追加
- `config/cafeteria.php` 新設（design §4 の値）
- 完了条件: `npm install` 成功、`php artisan config:clear` 後 `config('cafeteria.slot_capacity')` が 40

### T2 マイグレーション（優先度: 高 / 依存: T1）
- `add_is_admin_to_users_table` / `create_menu_items_table` / `create_reservations_table` / `create_reservation_items_table`
- design §2 の列・index・FK をそのまま実装
- 完了条件: `php artisan migrate` 成功、`migrate:status` に 4 件が Ran

### T3 列挙型とモデル（優先度: 高 / 依存: T2）
- `app/Enums/ReservationStatus.php`（string backed, `label()`, `allowedTransitions()`, `options()`）
- `MenuItem` / `Reservation` / `ReservationItem`、`User` に `is_admin` cast と `reservations()` 追加
- 完了条件: `php -l` 全通過、`php artisan tinker` で関連取得可

### T4 サービス層（優先度: 高 / 依存: T3）
- `CafeteriaSchedule`（slots / slotStart / isBookable / isCancellable / remainingCapacity）
- `ReservationService`（create / cancel / updateStatus / usedCapacity、トランザクション・採番リトライ）
- `SlotFullException`
- 完了条件: `php -l` 全通過、単体テスト（T14）で緑

## フェーズ B: 認可・リクエスト

### T5 認可（優先度: 高 / 依存: T3）
- `app/Http/Middleware/EnsureIsAdmin.php`、`bootstrap/app.php` にエイリアス `admin`
- `ReservationPolicy` / `MenuItemPolicy`（design §6）
- 完了条件: 非管理者が `/admin/reservations` で 403

### T6 FormRequest（優先度: 高 / 依存: T3）
- `StoreReservationRequest` / `StoreMenuItemRequest` / `UpdateReservationStatusRequest`（日本語 messages / attributes）
- 完了条件: `php -l` 全通過

## フェーズ C: ルートと認証

### T7 ルート骨格（優先度: 高 / 依存: T5）
- `routes/web.php` を design §5 の構成へ差し替え（`welcome.blade.php` / `public/suika.html` は無変更）
- 完了条件: `php artisan route:list` に全ルートが表示

### T8 認証機能（優先度: 高 / 依存: T7）
- `Auth/RegisteredController` / `Auth/AuthenticatedController`、`auth/login` / `auth/register` 画面
- 完了条件: 登録 → ログイン → ログアウトが画面で動作

## フェーズ D: 画面

### T9 レイアウト（優先度: 高 / 依存: T8）
- `layouts/app.blade.php`（ナビ、flash、エラーサマリー、`@vite`、ログアウト POST）
- 完了条件: 全画面が共通レイアウトで描画

### T10 公開メニュー一覧（優先度: 中 / 依存: T9）
- `MenuItemController@index` + `menu/index.blade.php`（カテゴリ別、空状態）
- 完了条件: 未ログインでも `/menu` が閲覧可

### T11 予約一覧・詳細（優先度: 高 / 依存: T9）
- `ReservationController@index|show|cancel` + `reservations/index|show`（ステータスバッジ、締切前のみキャンセルボタン、空状態）
- 完了条件: 他人の予約は 403、`picked_up` はキャンセルボタン非表示

### T12 予約作成フォーム（Vue）（優先度: 高 / 依存: T11）
- `ReservationController@create|availability` + `reservations/create.blade.php`
- `resources/js/components/OrderForm.vue`（数量ステッパー、スロット選択と残枠表示、合計金額、エラー再表示）
- `resources/js/app.js` で `#order-form` マウント
- 完了条件: `npm run build` 成功、ブラウザで予約作成完了

## フェーズ E: 管理機能

### T13 管理者画面（優先度: 中 / 依存: T11, T6）
- `Admin/ReservationController@index|updateStatus` + `admin/reservations/index`（日付選択、スロット別残枠、ステータス操作）
- `Admin/MenuItemController` resource + `admin/menu-items/index|create|edit|_form`（削除は参照チェックして日本語メッセージ）
- 完了条件: メニュー CRUD とステータス遷移が画面で動作

## フェーズ F: データ・検証・文書

### T14 テスト（優先度: 高 / 依存: T12, T13）
- `tests/Unit/CafeteriaScheduleTest.php`
- `tests/Feature/{AuthTest,ReservationTest,MenuItemAdminTest,AdminReservationTest}.php`（design §11 のケース）
- 完了条件: `php artisan test` 全緑

### T15 シード（優先度: 中 / 依存: T2, T3）
- `DatabaseSeeder`（管理者 1 / 利用者 2 / メニュー 8 件、サンプル予約 2 件）
- 完了条件: `php artisan db:seed` 成功、ダッシュボードにデータ表示

### T16 総合検証（優先度: 高 / 依存: T14, T15）
- 全 PHP ファイルの `php -l`、`php artisan test`、`npm run build`、`php artisan serve` で主要導線の目視確認
- 完了条件: 失敗 0 件

### T17 README 更新（優先度: 中 / 依存: T16）
- 機能説明・起動手順・テスト実行方法・管理者/利用者アカウント・スロット設定の変更方法を追記
- 完了条件: README に本機能が日本語で記載

## 依存グラフ（実行順）
```
T1 → T2 → T3 → {T4, T5, T6} → T7 → T8 → T9 → T10
                              T9 → T11 → T12
                                     T11 → T13
{T12, T13} → T14 → T16 → T17      T2 → T15（T14 前に完了させる）
```
※ `.clinerules` の「複数タスクを並列実行しない」に従い、上記順に 1 タスクずつ実行し完了を `tasks.md` に記録する。

## 進捗

最終更新: 2026-12-21（T1〜T17 完了）

| タスク | 状態 | 主な成果物 / 検証結果 |
| --- | --- | --- |
| T1 環境・設定整備 | `[x]` | `vue` + `@vitejs/plugin-vue` 導入、`vite.config.js` に `vue()`、`.env` / `.env.example` に `APP_TIMEZONE=Asia/Tokyo`、`config/cafeteria.php` 新設（`slot_capacity` = 40 を確認） |
| T2 マイグレーション | `[x]` | 4 マイグレーション（`add_is_admin_to_users_table` / `menu_items` / `reservations` / `reservation_items`）Ran |
| T3 列挙型とモデル | `[x]` | `ReservationStatus`（`label()` / `allowedTransitions()` / `options()`）、`MenuItem` / `Reservation` / `ReservationItem`、`User::is_admin` cast と `reservations()` / `upcomingReservations()` |
| T4 サービス層 | `[x]` | `CafeteriaSchedule` / `ReservationService` / `SlotFullException`（トランザクション内で再集計、採番リトライ、SQLite のロック再試行） |
| T5 認可 | `[x]` | `EnsureIsAdmin`（middleware alias `admin`）、`ReservationPolicy` / `MenuItemPolicy`。非管理者の `/admin/*` は 403 を確認 |
| T6 FormRequest | `[x]` | `StoreReservationRequest` / `StoreMenuItemRequest` / `UpdateReservationStatusRequest`（日本語 messages / attributes） |
| T7 ルート骨格 | `[x]` | `route:list` に 20 ルート（`admin.menu-items.show` は `except('show')` で非生成）。`welcome.blade.php` / `public/suika.html` は無変更 |
| T8 認証機能 | `[x]` | `RegisteredController` / `AuthenticatedController` + `auth/login|register` 画面。登録→ログイン→ログアウト動作確認 |
| T9 レイアウト | `[x]` | `layouts/app.blade.php`（ナビ・flash・エラーサマリー・`@vite`・ログアウト POST） |
| T10 公開メニュー一覧 | `[x]` | `MenuItemController@index` + `menu/index`。未ログインで `/menu` 200 を確認 |
| T11 予約一覧・詳細 | `[x]` | `ReservationController@index|show|cancel` + 画面。他人の予約 403、締切超過でキャンセルボタン非表示を確認 |
| T12 予約作成フォーム（Vue） | `[x]` | `OrderForm.vue`（数量ステッパー・スロット残枠・合計金額・上限エラー）+ `GET /reservations/availability` JSON。`npm run build` 成功、実 POST で予約作成完了 |
| T13 管理者画面 | `[x]` | `Admin/ReservationController@index|updateStatus`、`Admin/MenuItemController` resource（`show` 不要のため `except('show')`）。参照中商品の削除は日本語メッセージで拒否 |
| T14 テスト | `[x]` | `tests/Unit/CafeteriaScheduleTest` + `tests/Feature/{AuthTest,ReservationTest,MenuItemAdminTest,AdminReservationTest}`。`php artisan test` = 40 passed / 112 assertions。Laravel 既定の `ExampleTest`（`/` が 200 を期待）は本アプリの `/` = マイ予約（認証必須）と衝突するため削除 |
| T15 シード | `[x]` | 管理者 1 / 利用者 2 / メニュー 8 件 / サンプル予約 2 件 |
| T16 総合検証 | `[x]` | 全 PHP `php -l` 通過、`php artisan test` 全緑、`npm run build` 成功、`php artisan serve` で導線確認（メニュー閲覧 → ログイン → 予約作成 → 詳細 → 管理者のステータス確定 → 参照中商品削除の拒否） |
| T17 README 更新 | `[x]` | 機能一覧・起動手順・デモアカウント・テスト実行方法・`config/cafeteria.php` の運用パラメータ表を追記 |

### 実装上の判断（design.md からの補足）

- `Reservation::$attributes['pickup_date']` は Laravel の `date` キャストに任せると保存値が `Y-m-d H:i:s` になり、SQLite で `pickup_date = 'Y-m-d'` の完全一致検索が成立しなかった。そのため `Attribute` キャスト（get: Carbon / set: `Y-m-d`）で保存形式を `Y-m-d` に固定した。
- 枠の消費は「予約件数」ではなく `reservation_items.quantity` の合計（キャンセル除く）で判定する。
- 予約締切は `<=`（締切ちょうど含む）、キャンセル締切は `<`（スロット開始直前まで）。


