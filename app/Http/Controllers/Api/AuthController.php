<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        return DB::transaction(function () use ($validated) {
            $user = User::create([
                ...$validated,
                'password' => Hash::make($validated['password']),
                'role' => 'customer',
            ]);
            $user->loginEvents()->create([
                'provider' => 'password',
                'logged_in_at' => now(),
            ]);

            return response()->json([
                'token' => $user->createToken('web')->plainTextToken,
                'user' => $user,
            ], 201);
        });
    }

    public function login(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();
        if (!$user || !$user->password || !Hash::check($validated['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }

        return DB::transaction(function () use ($user) {
            $user->loginEvents()->create([
                'provider' => 'password',
                'logged_in_at' => now(),
            ]);

            return response()->json([
                'token' => $user->createToken('web')->plainTextToken,
                'user' => $user,
            ]);
        });
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();
        return response()->json(['message' => 'Berhasil keluar']);
    }
}
