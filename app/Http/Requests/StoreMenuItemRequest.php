<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreMenuItemRequest extends FormRequest
{
    /**
     * admin ミドルウェアと併用するが、二重チェックとして管理者のみ許可する.
     */
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->is_admin;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            'category' => ['required', 'string', 'in:'.implode(',', config('cafeteria.categories'))],
            'price' => ['required', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,webp', 'max:4096'],
            'remove_photo' => ['nullable', 'boolean'],
            'daily_limit' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '商品名',
            'description' => '説明',
            'category' => 'カテゴリ',
            'price' => '価格',
            'is_active' => '販売状態',
            'sort_order' => '表示順',
            'photo' => '写真',
            'remove_photo' => '写真削除',
            'daily_limit' => '1 日注文上限',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => '商品名を入力してください。',
            'name.max' => '商品名は :max 文字以内で入力してください。',
            'description.max' => '説明は :max 文字以内で入力してください。',
            'category.required' => 'カテゴリを選択してください。',
            'category.in' => 'カテゴリが不正です。',
            'price.required' => '価格を入力してください。',
            'price.integer' => '価格は整数で入力してください。',
            'price.min' => '価格は 0 以上で入力してください。',
            'price.max' => '価格は :max 以下で入力してください。',
            'is_active.required' => '販売状態を選択してください。',
            'is_active.boolean' => '販売状態が不正です。',
            'sort_order.required' => '表示順を入力してください。',
            'sort_order.integer' => '表示順は整数で入力してください。',
            'sort_order.min' => '表示順は 0 以上で入力してください。',
            'sort_order.max' => '表示順は :max 以下で入力してください。',
            'photo.required' => '写真を選択してください。',
            'photo.image' => '写真は画像ファイル（JPEG・PNG・WebP）で指定してください。',
            'photo.mimes' => '写真は JPEG・PNG・WebP のいずれかで指定してください。',
            'photo.max' => '写真のサイズは :max KB 以下で指定してください。',
            'remove_photo.boolean' => '写真削除の指定が不正です。',
            'daily_limit.integer' => '1 日注文上限は整数で入力してください。',
            'daily_limit.min' => '1 日注文上限は 1 以上で入力してください（受付を止めたい場合は販売停止にしてください）。',
            'daily_limit.max' => '1 日注文上限は :max 以下で入力してください。',
        ];
    }
}
