<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Exceptions\DailyLimitException;
use App\Exceptions\SlotFullException;
use App\Models\MenuItem;
use App\Models\Reservation;
use App\Models\ReservationItem;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * 予約の作成・キャンセル・ステータス変更を扱うサービス.
 *
 * 枠（キャパシティ）判定はトランザクション内で再集計して行う。
 * SQLite は SELECT ... FOR UPDATE 非対応のため、書き込みの直列化に依存する。
 */
class ReservationService
{
    private const MAX_CODE_ATTEMPTS = 5;

    private const MAX_LOCK_ATTEMPTS = 2;

    public function __construct(private readonly CafeteriaSchedule $schedule)
    {
    }

    /**
     * 予約を作成する.
     *
     * @param  array{pickup_date: string, pickup_slot: string, items: list<array{menu_item_id: int|string, quantity: int|string}>}  $data
     */
    public function create(User $user, array $data): Reservation
    {
        $date = $this->normalizeDate($data['pickup_date']);
        $slot = $this->normalizeSlot($data['pickup_slot']);

        if (! $this->schedule->isBookable($date, $slot)) {
            throw ValidationException::withMessages([
                'pickup_slot' => sprintf(
                    'この時間帯は予約締切（開始 %d 分前）を過ぎているため予約できません。',
                    (int) config('cafeteria.reserve_lead_minutes'),
                ),
            ]);
        }

        $requested = collect($data['items'])
            ->map(fn (array $item): array => [
                'menu_item_id' => (int) $item['menu_item_id'],
                'quantity' => (int) $item['quantity'],
            ])
            ->values();

        $menuItems = MenuItem::query()
            ->active()
            ->whereIn('id', $requested->pluck('menu_item_id'))
            ->get()
            ->keyBy('id');

        if ($menuItems->count() !== $requested->pluck('menu_item_id')->unique()->count()) {
            throw ValidationException::withMessages([
                'items' => '現在予約できない商品が含まれています。メニュー一覧をご確認ください。',
            ]);
        }

        for ($attempt = 1; $attempt <= self::MAX_LOCK_ATTEMPTS; $attempt++) {
            try {
                return DB::transaction(fn (): Reservation => $this->insertReservation(
                    $user,
                    $date,
                    $slot,
                    $requested,
                    $menuItems,
                ));
            } catch (SlotFullException $exception) {
                throw ValidationException::withMessages(['pickup_slot' => $exception->getMessage()]);
            } catch (DailyLimitException $exception) {
                throw ValidationException::withMessages([
                    "items.{$exception->itemIndex}.quantity" => $exception->getMessage(),
                ]);
            } catch (QueryException $exception) {
                if (! $this->isBusy($exception) || $attempt === self::MAX_LOCK_ATTEMPTS) {
                    throw ValidationException::withMessages([
                        'pickup_slot' => '予約が混み合っています。時間をおいて再度お試しください。',
                    ]);
                }
            }
        }

        throw ValidationException::withMessages([
            'pickup_slot' => '予約を作成できませんでした。時間をおいて再度お試しください。',
        ]);
    }

    /**
     * @param  Collection<int, array{menu_item_id: int, quantity: int}>  $requested
     * @param  Collection<int, MenuItem>  $menuItems
     */
    private function insertReservation(
        User $user,
        string $date,
        string $slot,
        Collection $requested,
        Collection $menuItems,
    ): Reservation {
        $capacity = $this->schedule->capacity();
        $used = $this->usedCapacity($date, $slot);
        $requestedQuantity = (int) $requested->sum('quantity');

        if ($used + $requestedQuantity > $capacity) {
            throw new SlotFullException(sprintf(
                'この時間帯の残り枠は %d 個です（上限 %d 個中 %d 個予約済み）。',
                max(0, $capacity - $used),
                $capacity,
                $used,
            ));
        }

        // 商品別の 1 日注文上限（キャンセル除く同一日の提供総数で判定）
        $usedByItem = $this->usedQuantitiesByItem($date);

        foreach ($requested as $index => $item) {
            $menuItem = $menuItems[$item['menu_item_id']];

            if (! $menuItem->isDailyLimited()) {
                continue;
            }

            $itemUsed = $usedByItem[$item['menu_item_id']] ?? 0;

            if ($itemUsed + $item['quantity'] > $menuItem->dailyLimit()) {
                throw new DailyLimitException(
                    (int) $index,
                    $menuItem,
                    (int) $menuItem->dailyLimit(),
                    $itemUsed,
                );
            }
        }

        $reservation = new Reservation([
            'user_id' => $user->id,
            'pickup_date' => $date,
            'pickup_slot' => $slot,
            'status' => ReservationStatus::Pending,
        ]);

        $reservation->code = $this->generateCode();
        $reservation->total_amount = (int) $requested->sum(
            fn (array $item): int => $menuItems[$item['menu_item_id']]->price * $item['quantity'],
        );
        $reservation->save();

        foreach ($requested as $item) {
            $reservation->items()->create([
                'menu_item_id' => $item['menu_item_id'],
                'quantity' => $item['quantity'],
                'unit_price' => $menuItems[$item['menu_item_id']]->price,
            ]);
        }

        return $reservation->load('items.menuItem');
    }

    /**
     * ユーザーキャンセル（締切前のみ）.
     */
    public function cancel(Reservation $reservation): void
    {
        if ($reservation->status === ReservationStatus::Cancelled) {
            throw ValidationException::withMessages([
                'status' => 'この予約はすでにキャンセル済みです。',
            ]);
        }

        if (! $this->schedule->isCancellable($reservation)) {
            throw ValidationException::withMessages([
                'status' => '受取開始時刻を過ぎているためキャンセルできません。直接カウンターでお申し出ください。',
            ]);
        }

        $this->updateStatus($reservation, ReservationStatus::Cancelled);
    }

    public function updateStatus(Reservation $reservation, ReservationStatus $target): void
    {
        if (! $reservation->status->canTransitionTo($target)) {
            throw ValidationException::withMessages([
                'status' => sprintf(
                    '「%s」から「%s」へは変更できません。',
                    $reservation->status->label(),
                    $target->label(),
                ),
            ]);
        }

        $reservation->status = $target;
        $reservation->save();
    }

    /**
     * 指定スロットで枠を消費している数量（受注待ち・確定）.
     */
    public function usedCapacity(string $date, string $slot): int
    {
        return (int) ReservationItem::query()
            ->whereHas('reservation', function ($query) use ($date, $slot): void {
                $query->where('pickup_date', $date)
                    ->where('pickup_slot', $slot)
                    ->whereIn('status', [
                        ReservationStatus::Pending->value,
                        ReservationStatus::Confirmed->value,
                    ]);
            })
            ->sum('quantity');
    }

    /**
     * 指定日付のスロット別残枠.
     *
     * @return list<array{slot: string, capacity: int, used: int, remaining: int, bookable: bool}>
     */
    public function availability(string $date): array
    {
        $capacity = $this->schedule->capacity();
        $now = now();

        return array_map(function (string $slot) use ($date, $capacity, $now): array {
            $used = $this->usedCapacity($date, $slot);

            return [
                'slot' => $slot,
                'capacity' => $capacity,
                'used' => $used,
                'remaining' => max(0, $capacity - $used),
                'bookable' => $this->schedule->isBookable($date, $slot, $now),
            ];
        }, $this->schedule->slots());
    }

    /**
     * 同一日の明細数量合計を商品別に取得（キャンセル除く）.
     *
     * @return array<int, int> menu_item_id => 使用済数量
     */
    public function usedQuantitiesByItem(string $date): array
    {
        $rows = ReservationItem::query()
            ->select('menu_item_id', DB::raw('SUM(quantity) as aggregate_used'))
            ->whereHas('reservation', function ($query) use ($date): void {
                $query->where('pickup_date', $date)
                    ->where('status', '!=', ReservationStatus::Cancelled->value);
            })
            ->groupBy('menu_item_id')
            ->get();

        $used = [];

        foreach ($rows as $row) {
            $used[(int) $row->menu_item_id] = (int) $row->aggregate_used;
        }

        return $used;
    }

    /**
     * 1 商品分の使用済数量（キャンセル除く）.
     */
    public function usedQuantityForItem(string $date, int $menuItemId): int
    {
        return $this->usedQuantitiesByItem($date)[$menuItemId] ?? 0;
    }

    /**
     * 指定日付の商品別 残枠.
     *
     * @return list<array{id: int, name: string, daily_limit: int|null, used: int, remaining: int|null}>
     */
    public function itemAvailability(string $date): array
    {
        $used = $this->usedQuantitiesByItem($date);

        return MenuItem::query()
            ->active()
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function (MenuItem $item) use ($used): array {
                $itemUsed = $used[$item->id] ?? 0;

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'daily_limit' => $item->dailyLimit(),
                    'used' => $itemUsed,
                    'remaining' => $item->remainingFor($itemUsed),
                ];
            })
            ->all();
    }


    private function generateCode(): string
    {
        for ($attempt = 1; $attempt <= self::MAX_CODE_ATTEMPTS; $attempt++) {
            $code = 'R-'.Str::upper(Str::random(6));

            if (! Reservation::query()->where('code', $code)->exists()) {
                return $code;
            }
        }

        throw new SlotFullException('予約番号を採番できませんでした。時間をおいて再度お試しください。');
    }

    private function normalizeDate(string $date): string
    {
        return $this->schedule->slotStart($date, '00:00')->toDateString();
    }

    private function normalizeSlot(string $slot): string
    {
        return $this->schedule->slotStart('1970-01-01', $slot)->format('H:i');
    }

    private function isBusy(QueryException $exception): bool
    {
        return str_contains($exception->getMessage(), 'database is locked')
            || str_contains($exception->getMessage(), 'deadlock');
    }
}

