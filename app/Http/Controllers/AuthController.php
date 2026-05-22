<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Authenticate user and return token.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if (!$user || !Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Kredensial yang diberikan tidak cocok.'],
            ]);
        }

        if (!$user->is_active) {
            return response()->json([
                'message' => 'Akun Anda telah dinonaktifkan. Silakan hubungi admin.'
            ], 403);
        }

        // Generate Sanctum token
        $token = $user->createToken('auth_token')->plainTextToken;

        // Log login
        ActivityLogService::log(
            'auth.login',
            User::class,
            $user->id,
            null,
            ['email' => $user->email]
        );

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->load('role'),
        ]);
    }

    /**
     * Get authenticated user profile.
     */
    public function me(Request $request)
    {
        return response()->json($request->user()->load('role'));
    }

    /**
     * Log user out (revoke token).
     */
    public function logout(Request $request)
    {
        $user = $request->user();
        
        // Revoke the token that was used to authenticate the request
        $user->currentAccessToken()->delete();

        // Log logout
        ActivityLogService::log(
            'auth.logout',
            User::class,
            $user->id
        );

        return response()->json([
            'message' => 'Berhasil logout.'
        ]);
    }

    /**
     * Register a new worker user (Admin only).
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
            'role_id' => 'nullable|exists:roles,id',
        ]);

        // Default to worker role if not specified
        $roleId = $request->role_id;
        if (!$roleId) {
            $workerRole = Role::where('name', Role::WORKER)->first();
            $roleId = $workerRole->id;
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $roleId,
            'is_active' => true,
        ]);

        // Log registration
        ActivityLogService::log(
            'auth.register_worker',
            User::class,
            $user->id,
            null,
            ['name' => $user->name, 'email' => $user->email, 'role_id' => $user->role_id]
        );

        return response()->json([
            'message' => 'Worker berhasil didaftarkan.',
            'user' => $user->load('role')
        ], 201);
    }

    /**
     * Register a new user publicly and return token (Worker by default).
     */
    public function registerPublic(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'password' => 'required|string|min:8',
        ]);

        $workerRole = Role::where('name', Role::WORKER)->first();
        if (!$workerRole) {
            return response()->json([
                'message' => 'Role worker tidak ditemukan.'
            ], 500);
        }

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'role_id' => $workerRole->id,
            'is_active' => true,
        ]);

        // Generate Sanctum token for immediate login
        $token = $user->createToken('auth_token')->plainTextToken;

        // Log registration
        ActivityLogService::log(
            'auth.register',
            User::class,
            $user->id,
            null,
            ['name' => $user->name, 'email' => $user->email, 'role_id' => $user->role_id]
        );

        return response()->json([
            'access_token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->load('role'),
        ], 201);
    }
}
