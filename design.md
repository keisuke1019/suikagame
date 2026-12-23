# 設計 — メニュー写真とメニュー別 1 日注文上限

前提: `requirements.md` の F-A / F-B、Q1〜Q7 の提案値を承認済み（1 商品 1 画像 / `daily_limit` null = 無制限 / `picked_up` を算入 / 超過は予約全体を拒否 / 単位は個数）。

## 1. 方針と検討結果
| 論点 | 採用案 | 却下案と理由 |
| --- | --- | --- |
| 画像保存 | `public` ディスク（`storage/app/public/menu-items/`）に `UploadedFile::store()`、DB には相対パス | DB BLOB 保存 → 配信・キャッシュで不利 |
| 画像加工 | 加工しない。形式・サイズ検証と CSS 表示制御のみ | `gd` / `imagick` 未導入。拡張導入や `intervention/image` 追加は新規依存でスコープ外 |
| 上限の保持 | `menu_items.daily_limit`（nullable）に 1 列追加 | 日付別テーブル（`menu_item_daily_limits`）→ 要件は「毎日同じ上限」なので過剰 |
| 上限なしの表現 | `NULL` = 無制限、値は 1〜9999 | `0` = 受付停止 → `is_active` と意味が重複し 0/NULL の二重表現になる |
| 上限超過時 | 予約全体を拒否（該当行にエラー） | 超過商品だけ除外する部分成立 → 注文内容の暗黙の改変で予測可能性に反する |
| 集計単位 | `reservation_items.quantity` の合計（キャンセル除く） | 予約件数ベース → 1 予約 10 個と 1 予約 1 個を同列に扱ってしまう |
| 変更範囲 | 既存マイグレーションは変更せず、追加マイグレーション 1 本 | 既存マイグレーション書き換え → 既存 DB で再移行が必要になる |

## 2. データモデル変更

### menu_items（追加列のみ）
| 列 | 型 | 意味 |
| --- | --- | --- |
| photo_path | string(255) nullable | `public` ディスクからの相対パス（例 `menu-items/9Ax3KfQb.jpg`）。NULL = 画像なし |
| daily_limit | unsignedInteger nullable | 1 日あたりの注文上限（個数）。NULL = 無制限 |

- マイグレーション: `add_photo_and_daily_limit_to_menu_items_table`（`up` で 2 列追加、`down` で削除）
- 既存データはそのまま（`photo_path` / `daily_limit` は NULL で追加される）

### MenuItem の追加要素
```php
// fillable に photo_path / daily_limit を追加、casts に 'daily_limit' => 'integer'

public function hasPhoto(): bool          // photo_path があり、かつ実ファイルが存在するか
public function photoUrl(): ?string       // Storage::disk('public')->url($path) or null
public function dailyLimit(): ?int        // null = 無制限
public function remainingFor(string $date, int $used): ?int   // 上限 - 使用済（無制限なら null）
```
- `photoUrl()` は `Storage::disk('public')->exists()` を確認してから URL を返す（ファイル欠損時に 404 画像を出さない）
- URL は `asset('storage/'.$path)` で組み立てる（リクエストのホスト / ポートから生成）。`Storage::url()` は `APP_URL` 依存になるため、`php artisan serve` のポートと一致せず画像が 404 になる（実装時に確認）

## 3. 写真アップロード（管理者のみ）

### 入力
`admin/menu-items` の create・edit フォームに追加（`enctype="multipart/form-data"`）
- `photo`: file input（`accept="image/jpeg,image/png,image/webp"`）
- `remove_photo`: checkbox（編集時のみ表示）
- 編集画面には現在の写真をサムネイル表示（欠損時は「画像ファイルが見つかりません」）

### 保存ロジック（`Admin\MenuItemController`）
| 状況 | 挙動 |
| --- | --- |
| create + `photo` あり | `$request->file('photo')->store('menu-items', 'public')` を `photo_path` に保存 |
| update + `photo` あり | 新ファイルを保存 → 旧 `photo_path` を削除 → 新パスへ差し替え |
| update + `remove_photo=1` かつ `photo` なし | 旧ファイルを削除 → `photo_path = null` |
| update + どちらもなし | 写真に変更なし |
| destroy（削除成功時） | 商品レコード削除後に `photo_path` のファイルも削除 |

- ファイル名は `store()` のハッシュ名に任せる（衝突なし・日本語/空白ファイル名問題を回避・拡張子は `image` ルール通過済みのもののみ）
- 保存は `MenuItem` 保存成功後に行う（バリデーション失敗時はファイルを触らない）
- ファイル削除失敗は `report()` して画面には出さない（DB 状態を優先。孤発ファイルは運用で回収）
- 検証は `StoreMenuItemRequest` で実施（`image` ルールは finfo による内容判定。拡張子偽装は拒否される）
- 配信には `php artisan storage:link` が必要（README の起動手順に追加）

## 4. 1 日注文上限のドメインロジック

### 集計（`ReservationService`）
```php
/** 同一日の明細数量合計（キャンセル除く）を商品別に取得 */
public function usedQuantitiesByItem(string $date): array   // [menu_item_id => used]  // 1 クエリ（groupBy）

/** 1 商品分の使用済数量 */
public function usedQuantityForItem(string $date, int $menuItemId): int
```
- 集計対象ステータス: `pending` / `confirmed` / `picked_up`（`cancelled` のみ除外）
  - 既存のスロット枠集計（`usedCapacity`）は `pending` / `confirmed` のまま**変更しない**（意味が異なる: 枠は「未受取の在庫」、日次上限は「その日の提供総数」）

### 予約作成時のチェック（`insertReservation` 内・同一トランザクション）
1. （既存）スロット枠: `used + requested > slot_capacity` → `SlotFullException`
2. （新規）商品別日次上限: `quantity > 0` の各行について
   `usedQuantity[menu_item_id] + quantity > daily_limit` なら `DailyLimitException`
   - 例外は「該当行の index」「商品名」「上限」「使用済」「残り」を保持
3. コントローラ側へは `ValidationException::withMessages(["items.{$index}.quantity" => …])` に変換
   - メッセージ例: `「カレーライス」はこの日の予約上限 10 個のうち 8 個が予約済みです（残り 2 個）。`
4. 上限なし（`daily_limit === null`）の商品はチェック対象外

### 管理者のステータス変更との関係
- `pending → confirmed → picked_up` は集計対象のままなので上限は維持される
- `cancelled` にすると集計から外れ、その分の枠は戻る（既存 `cancel()` で自動的に反映）
- 管理者がステータスを変更した後に上限を引き下げた場合、**自動キャンセルはしない**（上限は予約受付時のゲート。是正は管理者操作に委ねる）

## 5. `GET /reservations/availability` の拡張

```json
{
  "date": "2026-12-24",
  "capacity": 40,
  "availability": [{ "slot": "11:00", "capacity": 40, "used": 0, "remaining": 40, "bookable": true }],
  "items": [
    { "id": 3, "name": "カレーライス", "daily_limit": 10, "used": 8, "remaining": 2 },
    { "id": 7, "name": "プリン", "daily_limit": null, "used": 1, "remaining": null }
  ]
}
```
- `items` は `is_active = true` の商品のみ（予約フォームに出さない商品は返さない）
- `remaining` は `daily_limit` が NULL なら `null`（無制限）
- 既存キー（`date` / `capacity` / `availability`）は変更しない → 既存テストと後方互換
- 実装: `ReservationService::itemAvailability(string $date): array`
  - `MenuItem::active()` の一覧 + `usedQuantitiesByItem()` の 1 クエリ結果をマージ（N+1 回避）
- `ReservationController@availability` と `@create` の両方で `items` を渡す（初回描画でも残数を表示するため）

## 6. Vue（`OrderForm.vue`）の変更
| 変更 | 内容 |
| --- | --- |
| 新 props | `itemAvailability`（初期値: Blade から）、`availability` 取得時に `items` も更新 |
| 数量入力の上限 | `max = min(maxQuantity, remaining ?? maxQuantity)`。`remaining === 0` なら入力不可（数量 0 に丸め） |
| 行内の表示 | 上限ありの商品は「本日 残り n / 上限 m 個」、`remaining === 0` は「本日受付終了」バッジ |
| サムネイル | 商品名セルに 48px 角（`h-12 w-12 object-cover rounded`）の写真を表示、画像なしは商品名 1 文字のプレースホルダー |
| 送信可否 | `overDailyLimit`（選択数量が残りを超える行が 1 つでもある）を追加し `canSubmit` に織り込む |
| 日付変更時 | `refreshAvailability()` で `availability` と `itemAvailability` を同時に更新、上限を超えた数量は丸める |

## 7. 画面（Blade）の変更
| ファイル | 変更 |
| --- | --- |
| `admin/menu-items/_form.blade.php` | 現在の写真サムネイル、`photo` file input、`remove_photo` チェックボックス、`daily_limit` 数値入力（空欄 = 無制限、`min=1 max=9999`） |
| `admin/menu-items/create.blade.php` / `edit.blade.php` | `enctype="multipart/form-data"` 追加 |
| `admin/menu-items/index.blade.php` | 写真サムネイル列、上限列（`上限なし` 表示）、参照中削除メッセージは既存のまま |
| `menu/index.blade.php` | 商品名セルにサムネイル（画像なしはプレースホルダー） |
| `reservations/create.blade.php` | `data-item-availability` を追加、Vue に渡す |
| `admin/reservations/index.blade.php` | 「商品別の予約数 / 上限」テーブル（予約済 / 上限 / 残り）を追加 |
| `reservations/show.blade.php` | 変更なし（明細は既存のまま） |
| `reservations/_status.blade.php` | 変更なし |

- 画像なしプレースホルダーは共通 partial `menu-items/_photo.blade.php`（`$item`, `$size`）に集約し、一覧・フォーム・管理画面で使い回す

## 8. バリデーション（`StoreMenuItemRequest` の追加）
```php
'photo'        => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:4096'],  // KB
'remove_photo' => ['nullable', 'boolean'],
'daily_limit'  => ['nullable', 'integer', 'min:1', 'max:9999'],
```
- attributes: `photo` = 写真 / `remove_photo` = 写真削除 / `daily_limit` = 1 日注文上限
- messages（例）
  - `photo.image` → 「写真は画像ファイル（JPEG・PNG・WebP）で指定してください。」
  - `photo.max` → 「写真のサイズは :max KB 以下で指定してください。」
- `MenuItem::create()` / `update()` には `$request->safe()->except(['photo', 'remove_photo'])` を渡す（UploadedFile をカラムに混ぜない）
- `daily_limit` は空欄（`null`）を許容するため、フォーム側は `required` にしない

## 9. エッジケースと対処
| ケース | 対処 |
| --- | --- |
| 画像なしの商品 | プレースホルダー（商品名 1 文字の角丸枠）を出し、`<img>` は出さない |
| DB にパスがあるがファイルが無い（手動削除等） | `photoUrl()` が `null` を返し、画像なし扱い（壊れた画像・404 を出さない） |
| `public/storage` シンクが無い | README の起動手順に `php artisan storage:link` を明記。タスク実行時に作成 |
| 拡張子だけ `.jpg` に偽装した .txt | `image` ルール（finfo による内容判定）で拒否 |
| 4 MB 超 / 0 バイト | `max:4096` と `image` で拒否（日本語メッセージ） |
| バリデーション失敗 | ファイルは保存しない（FormRequest で拒否後に保存処理へ進む） |
| 上限 0 を入れたい | 不可（`min:1`）。受付を止めたい場合は `is_active = false`（販売停止）を使う |
| 1 予約で上限を超える数量 | 拒否（`items.{index}.quantity` に残り数入りのメッセージ） |
| 上限超過商品を quantity 0 で除外 | 可能（数量 0 の行は検証・集計対象外） |
| 同一日の別スロット・別予約に分散 | 日次集計なので合算して判定（スロット枠とは独立） |
| キャンセル後 | `cancelled` は集計外なので即座に枠が戻る |
| 管理者が `daily_limit` を引き下げて既存予約が超過 | 自動キャンセルしない。管理者画面の「予約済 / 上限」で超過が見える（超過は赤表示） |
| 上限 10 に対し `max_quantity_per_item`（10）との関係 | 両方の厳しい方を Vue の `max` に反映、サーバー側でも両方検証 |
| 過去日の集計 | 予約可能期間は未来のみなので影響しない（集計は日付指定で正確に行う） |
| 商品削除 | 既存どおり予約履歴がある場合は削除不可。削除できた場合のみ写真ファイルも削除 |

## 10. テスト計画（`php artisan test`）
新規 Feature: `tests/Feature/MenuItemPhotoTest.php`
- 管理者は写真をアップロードでき、`photo_path` とファイルが保存される（`Storage::fake('public')`）
  - ⚠️ `UploadedFile::fake()->image()` は画像生成に `gd` を要する。**`createWithContent()` で実 JPEG バイト列を使ってテストする**（`gd` 未導入のため）
- 不正内容（.jpg にリネームしたテキスト）は `photo` エラーで拒否され、ファイルは保存されない
- 4 MB 超は拒否
- 差し替えで旧ファイルが消え、新ファイルだけが残る
- `remove_photo=1` で `photo_path` が NULL になりファイルも消える
- 商品削除（参照なし）でファイルも消える
- 非管理者のアップロードは 403
- 管理者一覧・公開メニュー一覧に画像 URL（またはプレースホルダー）が反映される

新規 Feature: `tests/Feature/DailyLimitTest.php`
- 上限 5 の商品に 6 個予約 → `items.0.quantity` エラーで拒否、予約は作られない
- 同一日の別スロットに分散しても合算で拒否
- 別日は影響しない
- `picked_up` も算入される（受取済 3 + 新規 3 > 上限 5 なら拒否）
- `cancelled` は算入されない（キャンセル後は再予約可）
- `daily_limit = null` の商品は無制限
- `availability` が `items` を返し、`used` / `remaining` が正しい（無制限は `remaining: null`）
- 管理者が `daily_limit` を数値 ↔ 空欄（NULL）で更新できる
- 上限 1 の商品へ 2 品目を混ぜた予約は全体が拒否される（部分成立しない）

既存テストへの追随
- `MenuItemAdminTest` の作成/更新ペイロードに `daily_limit` を追加（既存ケースの挙動は変わらない）
- `ReservationTest` は `daily_limit` 未設定（NULL = 無制限）のままなので既存ケースは無変更で通ることを確認

## 11. 成果物ファイル一覧
```
database/migrations/xxxx_add_photo_and_daily_limit_to_menu_items_table.php   (新規)
app/Models/MenuItem.php                                    (列・accessor 追加)
app/Exceptions/DailyLimitException.php                     (新規)
app/Services/ReservationService.php                        (商品別集計・上限チェック・itemAvailability)
app/Http/Requests/StoreMenuItemRequest.php                 (photo / remove_photo / daily_limit)
app/Http/Controllers/Admin/MenuItemController.php          (保存・差し替え・削除)
app/Http/Controllers/ReservationController.php             (create / availability に items)
resources/views/menu-items/_photo.blade.php                (新規 partial)
resources/views/admin/menu-items/_form.blade.php           (写真・上限入力)
resources/views/admin/menu-items/{create,edit}.blade.php   (enctype)
resources/views/admin/menu-items/index.blade.php           (サムネイル・上限列)
resources/views/menu/index.blade.php                       (サムネイル)
resources/views/reservations/create.blade.php              (data-item-availability)
resources/views/admin/reservations/index.blade.php         (商品別 予約数/上限)
resources/js/components/OrderForm.vue                      (残数表示・上限・サムネイル)
resources/js/app.js                                        (props 追加)
database/factories/MenuItemFactory.php                     (daily_limit / photo_path)
database/seeders/DatabaseSeeder.php                        (既定上限の設定)
tests/Feature/{MenuItemPhotoTest,DailyLimitTest}.php       (新規)
tests/Feature/MenuItemAdminTest.php                        (追随)
README.md                                                  (storage:link・上限の説明)
```

## 12. 移行・運用手順
1. `php artisan migrate`（列追加のみ。既存データ保持）
2. `php artisan storage:link`（初回のみ。`public/storage` → `storage/app/public`）
3. `php artisan db:seed` は既存データを消さないので、上限を反映させる場合は `migrate:fresh --seed` を明示実行
4. `npm run build`（Vue 変更の反映）


