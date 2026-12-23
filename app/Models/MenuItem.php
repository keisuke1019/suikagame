<?php

namespace App\Models;

use Database\Factories\MenuItemFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;
use Throwable;

class MenuItem extends Model
{
    /** @use HasFactory<MenuItemFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'description',
        'category',
        'price',
        'is_active',
        'sort_order',
        'photo_path',
        'daily_limit',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
            'daily_limit' => 'integer',
        ];
    }

    /**
     * 販売中のメニューのみに絞り込む.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function reservationItems(): HasMany
    {
        return $this->hasMany(ReservationItem::class);
    }

    /**
     * 予約履歴から参照されているか（削除可否の判定に使う）.
     */
    public function isReferenced(): bool
    {
        return $this->reservationItems()->exists();
    }

    /**
     * 表示できる写真があるか（パスがあり、実ファイルも存在する）.
     */
    public function hasPhoto(): bool
    {
        return $this->photoUrl() !== null;
    }

    /**
     * 写真の公開 URL。パスなし・ファイル欠損時は null.
     */
    public function photoUrl(): ?string
    {
        if ($this->photo_path === null) {
            return null;
        }

        $disk = Storage::disk('public');

        if (! $disk->exists($this->photo_path)) {
            return null;
        }

        return asset('storage/'.$this->photo_path);
    }

    /**
     * 写真ファイルを削除する（差し替え・削除・商品削除で呼ぶ）.
     *
     * @param  string|null  $path  削除対象パス。省略時は現在の photo_path
     */
    public function deletePhoto(?string $path = null): void
    {
        $path ??= $this->photo_path;

        if ($path === null) {
            return;
        }

        try {
            Storage::disk('public')->delete($path);
        } catch (Throwable $exception) {
            // DB 状態を優先する。孤発ファイルは運用で回収する。
            report($exception);
        }
    }

    /**
     * 1 日あたりの注文上限（null = 無制限）.
     */
    public function dailyLimit(): ?int
    {
        return $this->daily_limit;
    }

    public function isDailyLimited(): bool
    {
        return $this->daily_limit !== null;
    }

    /**
     * 使用済数量を踏まえた本日残り数（無制限なら null）.
     */
    public function remainingFor(int $used): ?int
    {
        if ($this->daily_limit === null) {
            return null;
        }

        return max(0, $this->daily_limit - $used);
    }
}

