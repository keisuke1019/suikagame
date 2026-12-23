# タスク一覧 — メニュー写真とメニュー別 1 日注文上限

出典: `design.md`（承認済み）。状態記号: `[ ]` 未着手 / `[~]` 進行中 / `[x]` 完了

前提: 第 1 弾（予約システム本体）は T1〜T17 完了済み・`php artisan test` 40 passed。本タスクは追加機能 U1〜U14 のみ扱う。

## フェーズ A: データとドメイン

### U1 追加マイグレーション（優先度: 高 / 依存: なし）
- `add_photo_and_daily_limit_to_menu_items_table` を作成
  - `photo_path` string(255) nullable / `daily_limit` unsignedInteger nullable
- `php artisan migrate`（既存データは保持）
- 完了条件: `migrate:status` に Ran、既存 8 商品の `photo_path` / `daily_limit` が NULL

### U2 MenuItem モデル拡張（優先度: 高 / 依存: U1）
- `fillable` に `photo_path` / `daily_limit`、`casts` に `daily_limit => integer`
- `hasPhoto()` / `photoUrl()`（`Storage::disk('public')->exists()` を確認してから URL）/ `dailyLimit()` / `remainingFor(string $date, int $used)`
- 完了条件: `php -l` 通過、tinker で `photoUrl()` が NULL を返すことを確認

### U3 上限ロジック（優先度: 高 / 依存: U2）
- `app/Exceptions/DailyLimitException.php`（商品名・上限・使用済・残り・行 index を保持）
- `ReservationService`
  - `usedQuantitiesByItem(string $date): array`（`pending`/`confirmed`/`picked_up` を groupBy 1 クエリ）
  - `usedQuantityForItem(string $date, int $menuItemId): int`
  - `insertReservation()` 内でスロット枠チェック後に商品別上限チェック（同一トランザクション）
  - `itemAvailability(string $date): array`（active 商品 × 使用済 → `daily_limit` / `used` / `remaining`）
  - `availability()` の既存キーは変更しない
- 既存 `usedCapacity()`（pending / confirmed のみ）は**変更しない**
- 完了条件: `php -l` 通過、tinker で集計値が確認できる

## フェーズ B: 管理者入力

### U4 StoreMenuItemRequest 拡張（優先度: 高 / 依存: U1）
- `photo`（`nullable|image|mimes:jpeg,png,webp|max:4096`）/ `remove_photo`（`nullable|boolean`）/ `daily_limit`（`nullable|integer|min:1|max:9999`）
- attributes・messages を日本語で追加
- 完了条件: `php -l` 通過

### U5 Admin\MenuItemController の写真処理（優先度: 高 / 依存: U3, U4）
- `store`: `safe()->except(['photo','remove_photo'])` で作成 → `photo` ありなら `store('menu-items','public')` を `photo_path` に
- `update`: 差し替え（新保存 → 旧削除）/ `remove_photo`（削除して NULL）/ 変更なし の 3 系統
- `destroy`: 削除成功後にファイルも削除（失敗時は `report()`）
- 完了条件: 画面で追加・差し替え・削除が動作し、旧ファイルが残らない

## フェーズ C: 画面

### U6 写真表示 partial（優先度: 中 / 依存: U2）
- `resources/views/menu-items/_photo.blade.php`（`$item`, `$size`）
- 画像ありは `<img>`（`object-cover`）、なしは商品名 1 文字のプレースホルダー
- 完了条件: 一覧・フォーム・管理画面で同じ partial を使える

### U7 管理者メニュー画面（優先度: 高 / 依存: U5, U6）
- `_form.blade.php`: 現在の写真サムネイル（欠損時は「画像ファイルが見つかりません」）、`photo` file input、`remove_photo` チェックボックス（編集時のみ）、`daily_limit` 入力（空欄 = 無制限）
- `create.blade.php` / `edit.blade.php`: `enctype="multipart/form-data"`
- `index.blade.php`: サムネイル列・上限列（`上限なし` 表示）
- 完了条件: 写真と上限を画面から変更できる

### U8 公開一覧・予約フォームの Blade（優先度: 高 / 依存: U6, U3）
- `menu/index.blade.php`: 商品名セルにサムネイル
- `reservations/create.blade.php`: `data-item-availability`（`itemAvailability`）を追加
- `ReservationController@create` / `@availability` から `items` を渡す
- 完了条件: 未ログインの `/menu` に写真が出、予約フォームに初期残数が出る

### U9 OrderForm.vue 拡張（優先度: 高 / 依存: U8）
- props `itemAvailability` 追加、`refreshAvailability()` で `items` も更新
- 数量入力の `max = min(maxQuantity, remaining ?? maxQuantity)`、`remaining === 0` は入力不可
- 行内に「本日 残り n / 上限 m 個」または「本日受付終了」バッジ、サムネイル表示
- `overDailyLimit` を `canSubmit` に織り込む。日付変更時に超過数量を丸める
- `resources/js/app.js` の props 追加
- 完了条件: `npm run build` 成功、ブラウザで残数が反映され上限超えを入力できない

### U10 管理者の日別画面（優先度: 中 / 依存: U3）
- `admin/reservations/index.blade.php` に「商品別の予約数 / 上限」テーブル（予約済 / 上限 / 残り、超過は赤）
- 完了条件: 上限なしは「上限なし」、超過状態が見える

## フェーズ D: データ・検証・文書

### U11 storage:link とシード（優先度: 中 / 依存: U5）
- `php artisan storage:link`（`public/storage` → `storage/app/public`）
- `MenuItemFactory` に `daily_limit` / `photo_path` の既定値
- `DatabaseSeeder` に既定上限（数量限定品を 10〜20 個）
- 完了条件: 画像 URL がブラウザで取得できる、シード商品に上限が入る

### U12 テスト（優先度: 高 / 依存: U9, U10）
- `tests/Feature/MenuItemPhotoTest.php`（design §10 のケース。`gd` 未導入のため `UploadedFile::fake()->createWithContent()` で実 JPEG バイトを使う）
- `tests/Feature/DailyLimitTest.php`（design §10 のケース）
- 既存 `MenuItemAdminTest` のペイロードに `daily_limit` を追記、`ReservationTest` は無変更で通ることを確認
- 完了条件: `php artisan test` 全緑（既存 40 件 + 新規）

### U13 総合検証（優先度: 高 / 依存: U12）
- 全 PHP の `php -l`、`php artisan test`、`npm run build`
- `php artisan serve` で実導線: 管理者が写真を登録 → 公開一覧と予約フォームに写真表示 → 上限到達で予約拒否と残数表示 → 管理者日別画面で商品別予約数確認
- 完了条件: 失敗 0 件

### U14 README 更新（優先度: 中 / 依存: U13）
- `php artisan storage:link` を起動手順に追加
- 写真の仕様（1 商品 1 枚 / JPEG・PNG・WebP / 4 MB まで / リサイズなし）と `daily_limit` の意味（NULL = 無制限、キャンセルのみ集計外）を追記
- 完了条件: README に日本語で記載

## 依存グラフ（実行順）
```
U1 → U2 → {U3, U4} → U5 → U7
U2 → U6 → {U7, U8} → U9
U3 → {U10, U8}
U5 → U11
{U9, U10, U11} → U12 → U13 → U14
```
※ `.clinerules` に従い 1 タスクずつ実行し、完了を下の「進捗」に記録する。

## 進捗

| タスク | 状態 | 検証 |
| --- | --- | --- |
| U1 追加マイグレーション | `[x]` | `2026_12_23_121600_add_photo_and_daily_limit_to_menu_items_table` Ran（既存 8 商品は NULL で追加） |
| U2 MenuItem モデル拡張 | `[x]` | `hasPhoto()` / `photoUrl()` / `deletePhoto()` / `dailyLimit()` / `remainingFor()`、tinker で NULL 確認 |
| U3 上限ロジック | `[x]` | `usedQuantitiesByItem('2026-12-22')` = `{1:2, 3:1, 7:1, 8:2}`（シードと一致）、`itemAvailability` 動作 |
| U4 StoreMenuItemRequest 拡張 | `[x]` | `photo` / `remove_photo` / `daily_limit` のルールと日本語メッセージ |
| U5 写真の保存・差し替え・削除 | `[x]` | 追加 302 → `menu-items/<hash>.jpg` 保存、`/storage/...` が 200 image/jpeg |
| U6 写真表示 partial | `[x]` | `menu-items/_photo.blade.php`（画像なしは商品名 1 文字） |
| U7 管理者メニュー画面 | `[x]` | 一覧に写真列・1日上限列、編集画面に現在の写真と削除チェックボックス |
| U8 公開一覧・予約フォーム | `[x]` | `/menu` に `<img src="http://127.0.0.1:8123/storage/menu-items/...">`、`data-item-availability` 出力 |
| U9 OrderForm.vue 拡張 | `[x]` | `npm run build` 成功（app-*.js 138.21 kB）、`max` / 残り表示 / `overDailyLimit` |
| U10 管理者の日別画面 | `[x]` | 「商品別の予約数 / 上限」に `限定カレー 2 個 / 2 / 0`、上限なし表示 |
| U11 storage:link とシード | `[x]` | `public/storage` シンク作成、既定上限 10〜25 個（麦茶は上限なし） |
| U12 テスト | `[x]` | `MenuItemPhotoTest` 12 件 + `DailyLimitTest` 11 件、既存 `MenuItemAdminTest` 追随 |
| U13 総合検証 | `[x]` | `php -l` 全通過 / `php artisan test` **63 passed (191 assertions)** / `npm run build` 成功 / 実導線確認 |
| U14 README 更新 | `[x]` | 起動手順に `storage:link`、写真と 1 日上限の仕様表を追記 |

### 実装中に判明した設計修正
- `Storage::disk('public')->url()` は `APP_URL`（既定 `http://localhost`）を使うため、`php artisan serve` のポートと一致せず画像が 404 になった → `asset('storage/'.$path)`（リクエストのホスト / ポート基準）に変更。design §2 に反映済み。
- `UploadedFile::fake()->createWithContent('fake.jpg', 'テキスト')` は `File::getMimeType()` が**ファイル名**から MIME を導くため `image` ルールを通過してしまう。偽装検出のテストは実ファイルを `Illuminate\Http\UploadedFile` で渡して finfo 検出を検証した（`MenuItemPhotoTest::test_non_image_content_is_rejected_and_no_file_is_saved`）。

