<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisteredController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
            ],
            [
                'name.required' => '名前を入力してください。',
                'name.max' => '名前は :max 文字以内で入力してください。',
                'email.required' => 'メールアドレスを入力してください。',
                'email.email' => 'メールアドレスの形式が正しくありません。',
                'email.unique' => 'このメールアドレスはすでに登録されています。',
                'password.required' => 'パスワードを入力してください。',
                'password.min' => 'パスワードは :min 文字以上で入力してください。',
                'password.confirmed' => 'パスワード（確認）が一致しません。',
            ],
            [
                'name' => '名前',
                'email' => 'メールアドレス',
                'password' => 'パスワード',
                'password_confirmation' => 'パスワード（確認）',
            ],
        );

        $user = User::create($validated);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('reservations.index')
            ->with('status', '登録が完了しました。これから予約できます。');
    }
}
