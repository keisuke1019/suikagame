<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * 指定スロットの提供枠が不足している場合の例外.
 * コントローラ層で ValidationException に変換してフォームへ返す.
 */
class SlotFullException extends RuntimeException
{
}
