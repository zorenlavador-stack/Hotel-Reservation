<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    use ApiResponse;

    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_SECONDS = 60;

    public function register(Request $request)
    {
        $data = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone'    => ['nullable', 'string', 'max:20'],
            'address'  => ['nullable', 'string', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)->mixedCase()->numbers()->symbols()],
        ]);

        // Suspicious: the request tries to choose its own role
        if ($request->has('role')) {
            $role = $request->input('role');

            Log::channel('security')->warning('Possible privilege escalation on register', [
                'email'          => Str::limit($data['email'], 100),
                'ip'             => $request->ip(),
                'requested_role' => is_scalar($role) ? Str::limit((string) $role, 30) : 'invalid',
            ]);
        }

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name'     => $data['name'],
                'email'    => $data['email'],
                'password' => Hash::make($data['password']),
            ]);

            $user->guestProfile()->create([
                'phone'   => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
            ]);

            return $user->refresh();
        });

        return $this->success([
            'user'  => new UserResource($user->load('guestProfile')),
            'token' => $user->createToken('mobile')->plainTextToken,
        ], 'Account created.', 201);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required'],
        ]);

        $email = Str::limit($credentials['email'], 100);
        $key   = Str::lower($credentials['email']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($key);

            Log::channel('security')->warning('Login blocked: too many attempts', [
                'email'       => $email,
                'ip'          => $request->ip(),
                'retry_after' => $seconds,
            ]);

            return $this->error("Too many login attempts. Try again in {$seconds} seconds.", 429, ['retry_after' => $seconds]);
        }

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            $left = RateLimiter::remaining($key, self::MAX_ATTEMPTS);

            Log::channel('security')->warning('Failed login', [
                'email'         => $email,
                'ip'            => $request->ip(),
                'attempts_left' => $left,
            ]);

            return $this->error("Email or password is incorrect. {$left} attempt(s) left.", 401);
        }

        RateLimiter::clear($key);

        return $this->success([
            'user'  => new UserResource($user->load('guestProfile')),
            'token' => $user->createToken('mobile')->plainTextToken,
        ], 'Logged in.');
    }

    public function me(Request $request)
    {
        return $this->success(new UserResource($request->user()->load('guestProfile')));
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->success(null, 'Logged out.');
    }
}