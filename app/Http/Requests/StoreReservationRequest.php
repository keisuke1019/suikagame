<?php

namespace App\Http\Requests;

use App\Services\CafeteriaSchedule;
use Illuminate\Foundation\Http\FormRequest;

class StoreReservationRequest extends FormRequest
{
    /**
     * 認証は auth ミドルウェアで担保するため、ここでは許可する.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $schedule = app(CafeteriaSchedule::class);

        return [
            'pickup_date' => [
                'required',
                'date',
                'after_or_equal:'.$schedule->earliestDate(),
                'before_or_equal:'.$schedule->latestDate(),
            ],
            'pickup_slot' => [
                'required',
                'string',
                'in:'.implode(',', $schedule->slots()),
            ],
            'items' => [
                'required',
                'array',
                'min:1',
                'max:'.(int) config('cafeteria.max_items_per_reservation'),
            ],
            'items.*.menu_item_id' => [
                'required',
                'integer',
                'distinct',
                'exists:menu_items,id',
            ],
            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
                'max:'.(int) config('cafeteria.max_quantity_per_item'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'pickup_date' => '受取日',
            'pickup_slot' => '受取時間',
            'items' => '注文内容',
            'items.*.menu_item_id' => '商品',
            'items.*.quantity' => '数量',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pickup_date.required' => '受取日を選択してください。',
            'pickup_date.after_or_equal' => '受取日は今日以降の日付を選択してください。',
            'pickup_date.before_or_equal' => '受取日は予約可能な期間（:date まで）で指定してください。',
            'pickup_slot.required' => '受取時間を選択してください。',
            'pickup_slot.in' => '受取時間が不正です。選択可能な時間帯から選んでください。',
            'items.required' => '商品を 1 つ以上選択してください。',
            'items.min' => '商品を 1 つ以上選択してください。',
            'items.max' => '1 回の予約で注文できる商品は :max 品までです。',
            'items.*.menu_item_id.required' => '商品を選択してください。',
            'items.*.menu_item_id.exists' => '選択された商品が見つかりません。',
            'items.*.menu_item_id.distinct' => '同一商品は 1 行にまとめて数量を入力してください。',
            'items.*.quantity.required' => '数量を入力してください。',
            'items.*.quantity.min' => '数量は 1 以上で入力してください。',
            'items.*.quantity.max' => '1 商品につき :max 個まで注文できます。',
        ];
    }
}
