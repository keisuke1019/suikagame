<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## 食堂の注文予約システム

このリポジトリの Laravel アプリ（`html/laravel-app`）は、食堂の注文を**事前予約**するための Web アプリです。

### 主要機能

| 機能 | 内容 | ルート |
| --- | --- | --- |
| メニュー閲覧 | カテゴリ別の商品一覧（価格・説明・写真）。**ログイン不要** | `GET /menu` |
| 予約作成 | 日付と受取スロットを選び、数量を Vue フォームで入力（商品別の本日残り数を表示） | `GET /reservations/create` → `POST /reservations` |
| 残枠取得 | 指定日のスロット別「予約済 / 上限 / 残り / 受付可否」と商品別 1 日上限の残数を JSON で返す | `GET /reservations/availability?date=Y-m-d` |
| マイ予約 | 自分の予約一覧（今後の予約 / 履歴）と詳細、締切前ならキャンセル | `GET /`・`GET /reservations/{id}`・`POST /reservations/{id}/cancel` |
| 予約管理（管理者） | 日別のスロット別枠状況、商品別の予約数 / 上限、予約一覧とステータス遷移（受注待ち → 確定 → 受取済 / キャンセル） | `GET /admin/reservations`・`POST /admin/reservations/{id}/status` |
| メニュー管理（管理者） | 商品の追加・編集・販売停止・削除（予約履歴で参照中の商品は削除不可）、写真のアップロード / 差し替え / 削除、1 日注文上限の設定 | `/admin/menu-items` |
| 認証 | 新規登録 / ログイン / ログアウト | `/register`・`/login`・`POST /logout` |

### 動作要件

- PHP 8.4 / Composer / Node.js（Vite + Vue 3）
- データベース: デフォルトは SQLite（`database/database.sqlite`）。MySQL を使う場合は `.env` の `DB_*` を `docker-compose.yml` の MariaDB 向けに切り替えてください。

### 起動手順

```bash
cd html/laravel-app

composer install
npm install

cp .env.example .env        # 既に .env がある場合はスキップ
php artisan key:generate

php artisan migrate --seed  # テーブル作成 + デモデータ投入
php artisan storage:link    # 写真の配信に必要（public/storage -> storage/app/public）
npm run build               # 本番用（開発中は `npm run dev`）

php artisan serve           # http://127.0.0.1:8000
```

Docker でまとめて起動する場合:

```bash
docker compose up -d --build
docker compose exec app bash -lc "cd /var/www/html/laravel-app && composer install && npm install && php artisan migrate --seed && php artisan storage:link && php artisan serve --host=0.0.0.0 --port=8000"
```

### デモアカウント（`php artisan db:seed` 投入分）

| 種別 | メールアドレス | パスワード |
| --- | --- | --- |
| 管理者 | `admin@example.com` | `password` |
| 利用者 | `user1@example.com` | `password` |
| 利用者 | `user2@example.com` | `password` |

新規登録したアカウントは一般利用者になります。管理者への昇格は `users.is_admin = 1` を設定してください（例: `php artisan tinker --execute="\App\Models\User::where('email','admin@example.com')->first()->forceFill(['is_admin' => true])->save();"`）。

### テスト実行

```bash
php artisan test        # 全 63 ケース（Unit + Feature）
npm run build           # Vite ビルド確認
```

### 運用パラメータの変更（スロット・枠・締切）

すべて `config/cafeteria.php` に集約しています（DB 管理はしません）。変更後は `php artisan config:clear` を推奨します。

| キー | 既定値 | 意味 |
| --- | --- | --- |
| `open_time` / `close_time` | `11:00` / `14:00` | 受取スロットの開始・最終開始時刻 |
| `slot_minutes` | `30` | スロット間隔（11:00〜14:00 = 7 スロット） |
| `slot_capacity` | `40` | 1 スロットあたりの提供個数上限（明細数量の合計） |
| `reserve_lead_minutes` | `120` | スロット開始の何分前まで予約可能か |
| `cancel_lead_minutes` | `0` | スロット開始の何分前までキャンセル可能か |
| `booking_horizon_days` | `14` | 何先まで予約を受け付けるか |
| `max_items_per_reservation` | `5` | 1 予約で注文できる商品数（品数）上限 |
| `max_quantity_per_item` | `10` | 1 商品あたりの数量上限 |
| `categories` | 定食 / 麺類 / 軽食 / デザート / 飲料 | メニュー管理のカテゴリ選択肢 |

### メニュー写真（管理者）

| 項目 | 仕様 |
| --- | --- |
| 登録数 | 1 商品につき 1 枚（アップロードで差し替え） |
| 対応形式 | JPEG / PNG / WebP（拡張子ではなく finfo による内容判定で検証） |
| サイズ上限 | 4 MB（4096 KB） |
| 保存先 | `storage/app/public/menu-items/`（`public` ディスク）。DB には相対パスを保存 |
| 配信 | `public/storage` 経由（`php artisan storage:link` が必要） |
| 画像加工 | リサイズ・トリミング・サムネイル生成は行わない（PHP の `gd` / `imagick` 未導入）。表示サイズは CSS で制御 |
| 表示箇所 | 公開メニュー一覧、予約フォーム（Vue）、管理者の商品一覧・編集画面 |
| 画像なし | 商品名 1 文字のプレースホルダーを表示 |
| ファイル欠損 | DB にパスが残っていても実ファイルがなければ画像を出さない（編集画面に警告） |

- 写真のアップロード・削除ができるのは管理者だけです（`admin` ミドルウェア + Policy）。
- 商品を削除した場合のみ、写真ファイルも合わせて削除されます。

### 1 日注文上限（`menu_items.daily_limit`）

| 項目 | 仕様 |
| --- | --- |
| 意味 | 1 商品あたりの 1 日あたり注文上限（個数） |
| 空欄（NULL） | 上限なし（無制限） |
| 設定範囲 | 1〜9999（0 は不可。受付を止めたい場合は「販売停止」を使う） |
| 集計対象 | 同一日の `pending`（受注待ち）・`confirmed`（確定）・`picked_up`（受取済）の明細数量合計 |
| 集計外 | `cancelled`（キャンセル）のみ。キャンセルすると即座に枠が戻ります |
| 時間枠との関係 | スロット枠（`slot_capacity`）とは**独立**。両方を満たす予約のみ成立します |
| 超過時 | 予約全体を拒否（部分成立なし）。該当商品に「予約上限 n 個のうち m 個が予約済み（残り k 個）」を表示 |
| 上限引き下げ | 既存予約は自動キャンセルしません。管理者の予約管理画面で「予約済 / 上限」が超過表示になります |

### 補足

- 枠は「予約件数」ではなく「明細数量の合計」で消費します。キャンセル済みの予約は枠を消費しません。
- 予約締切は「スロット開始 − `reserve_lead_minutes`」の**ちょうどその時刻まで**受付、キャンセル締切は「スロット開始 − `cancel_lead_minutes`」の**直前まで**受付します。
- 予約番号（`R-XXXXXX`）は一意制約付きで採番し、衝突時はリトライします。
- 時刻は `APP_TIMEZONE=Asia/Tokyo` で扱います。
- 商品は削除せず「販売停止（`is_active = false`）」にすると、既存予約の履歴はそのまま保持されます。
- 写真の URL はリクエストのホストから組み立てるため、`php artisan serve` のホスト / ポートが変わっても画像は正しい URL で配信されます。
- 写真のアップロードは `php artisan storage:link` 後に `/storage/menu-items/...` として配信されます（`storage/app/public` 以下は `.gitignore` 対象です）。

---

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework. You can also check out [Laravel Learn](https://laravel.com/learn), where you will be guided through building a modern Laravel application.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com)**
- **[Tighten Co.](https://tighten.co)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Redberry](https://redberry.international/laravel-development)**
- **[Active Logic](https://activelogic.com)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
