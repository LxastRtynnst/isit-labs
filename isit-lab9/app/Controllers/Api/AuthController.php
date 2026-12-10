<?php
// app/Controllers/Api/AuthController.php — вход и выход.

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\Auth;
use App\Models\UserRepository;

final class AuthController
{
    private UserRepository $users;

    public function __construct()
    {
        $this->users = new UserRepository();
    }

        public function login(): void
    {
        $data = json_input();
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';

        $errors = [];
        if ($email === '') {
            $errors['email'] = 'Email обязателен';
        }
        if ($password === '') {
            $errors['password'] = 'Пароль обязателен';
        }
        if ($errors) {
            json_error('Ошибка проверки данных', 422, $errors);
        }

        $user = $this->users->findByEmail($email);

        if ($user === null || !password_verify($password, $user['password_hash'])) {
            json_error('Неверный email или пароль', 401);
        }

        $tokenData = Auth::issueToken($user['id']);

        json_response([
            'token' => $tokenData['token'],
            'expires_at' => $tokenData['expires_at'],
            'user' => public_user($user)
        ]);
    }

    public function me(): void
    {
        json_response(public_user(require_auth()));
    }

    public function logout(): void
    {
        $token = bearer_token();
        if ($token !== null) {
            Auth::revoke($token);
        }
        no_content();
    }
}