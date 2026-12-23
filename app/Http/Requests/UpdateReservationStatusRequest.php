<?php

namespace App\Http\Requests;

use App\Enums\ReservationStatus;
use Illuminate\Foundation\Http\FormRequest;

class UpdateReservationStatusRequest extends FormRequest
{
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
            'status' => [
                'required',
                'string',
                'in:'.implode(',', [
                    ReservationStatus::Confirmed->value,
                    ReservationStatus::PickedUp->value,
                    ReservationStatus::Cancelled->value,
                ]),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['status' => 'ステータス'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'ステータスを選択してください。',
            'status.in' => 'ステータスが不正です。',
        ];
    }

    public function status(): ReservationStatus
    {
        return ReservationStatus::from($this->validated()['status']);
    }
}
