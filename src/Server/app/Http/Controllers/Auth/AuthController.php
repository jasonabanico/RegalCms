<?php

namespace App\Http\Controllers\Auth;

use App\Auth\JwtTokens;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/** POST /api/auth/register and /api/auth/login. Both answer { token, email }. */
class AuthController extends Controller
{
    public function __construct(private readonly JwtTokens $tokens) {}

    public function register(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            // ASP.NET Identity's default password rules.
            'password' => ['required', 'string', Password::min(6)->mixedCase()->numbers()->symbols()],
        ]);

        // A flat { field: [messages] } object, which the admin's register() reads.
        if ($validator->fails()) {
            return response()->json($validator->errors()->messages(), 400);
        }

        $user = User::create([
            'name' => $request->string('email'),
            'email' => $request->string('email'),
            'password' => Hash::make($request->string('password')),
        ]);
        Log::info("User registered: {$user->email}");

        return response()->json(['token' => $this->tokens->issue($user), 'email' => $user->email]);
    }

    public function login(Request $request): JsonResponse
    {
        $user = User::query()->where('email', (string) $request->input('email'))->first();
        if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
            return response()->json(['error' => 'Invalid email or password.'], 401);
        }
        Log::info("User logged in: {$user->email}");

        return response()->json(['token' => $this->tokens->issue($user), 'email' => $user->email]);
    }
}
