<?php

namespace App\Exceptions;

use App\Models\MenuItem;
use RuntimeException;

/**
 * 商品別 1 日注文上限を超過している場合の例外.
 * コントローラ層で ValidationException（items.{index}.quantity）に変換する.
 */
class DailyLimitException extends RuntimeException
{
    public function __construct(
        public readonly int $itemIndex,
        public readonly MenuItem $menuItem,
        public readonly int $limit,
        public readonly int $used,
    ) {
        parent::__construct(sprintf(
            '「%s」はこの日の予約上限 %d 個のうち %d 個が予約済みです（残り %d 個）。',
            $menuItem->name,
            $limit,
            $used,
            max(0, $limit - $used),
        ));
    }
}
