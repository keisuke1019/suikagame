<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Carbon\Carbon;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'code',
        'pickup_date',
        'pickup_slot',
        'status',
        'total_amount',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReservationStatus::class,
            'total_amount' => 'integer',
        ];
    }

    /**
     * pickup_date は 'Y-m-d' 文字列として保存し、読み出し時は Carbon で返す.
     *
     * Laravel の date キャストに任せると保存時に 'Y-m-d H:i:s' になるため、
     * SQLite では 'Y-m-d' による完全一致検索が成立しなくなる。
     */
    protected function pickupDate(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value): ?Carbon => $value === null ? null : Carbon::parse($value)->startOfDay(),
            set: fn (mixed $value): ?string => $value === null ? null : Carbon::parse($value)->toDateString(),
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReservationItem::class);
    }

    /**
     * 受取スロットの合計個数.
     */
    public function totalQuantity(): int
    {
        return (int) $this->items->sum('quantity');
    }

    public function isCancellableBy(User $user): bool
    {
        return $user->id === $this->user_id || $user->is_admin;
    }
}
