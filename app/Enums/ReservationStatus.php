<?php

namespace App\Enums;

/**
 * 予約ステータス。
 *
 * 遷移: pending -> confirmed -> picked_up / cancelled
 * （picked_up・cancelled からは遷移しない）
 */
enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case PickedUp = 'picked_up';
    case Cancelled = 'cancelled';

    /**
     * 日本語ラベル.
     */
    public function label(): string
    {
        return match ($this) {
            self::Pending => '受注待ち',
            self::Confirmed => '確定',
            self::PickedUp => '受取済',
            self::Cancelled => 'キャンセル',
        };
    }

    /**
     * 提供側にカウントすべき状態か（枠を消費しているか）.
     */
    public function consumesCapacity(): bool
    {
        return $this === self::Pending || $this === self::Confirmed;
    }

    /**
     * 許可された遷移先.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::PickedUp, self::Cancelled],
            self::Confirmed => [self::PickedUp, self::Cancelled],
            self::PickedUp => [],
            self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    /**
     * value => label の一覧（セレクトボックス用）.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    /**
     * @return list<self>
     */
    public static function casesExceptCancel(): array
    {
        return [self::Pending, self::Confirmed, self::PickedUp];
    }
}
