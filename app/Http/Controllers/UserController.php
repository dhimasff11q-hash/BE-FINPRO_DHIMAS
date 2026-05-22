<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Role;
use App\Services\ActivityLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class UserController extends Controller
{
    /**
     * Display a listing of the users (Admin only).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        if (!$user->isAdmin()) {
            return response()->json(['message' => 'Unauthorized. Only admins can manage users.'], 403);
        }

        $query = User::with('role');

        // Optional filter by role name
        if ($request->has('role')) {
            $query->whereHas('role', function ($q) use ($request) {
                $q->where('name', $request->role);
            });
        }

        // Optional filter by status active
        if ($request->has('is_active')) {
            $query->where('is_active', $request->is_active == 'true' || $request->is_active == '1');
        }

        return response()->json($query->latest()->get());
    }

    /**
     * Update the specified user status or info (Admin only).
     */
    public function update(Request $request, User $user)
    {
        $admin = $request->user();
        if (!$admin->isAdmin()) {
            return response()->json(['message' => 'Unauthorized. Only admins can update user info.'], 403);
        }

        // Do not allow admin to modify their own active status/role to avoid lockout
        if ($user->id === $admin->id && ($request->has('is_active') || $request->has('role_id'))) {
            return response()->json(['message' => 'Anda tidak bisa mengubah status aktif atau peran akun Anda sendiri.'], 422);
        }

        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users,email,' . $user->id,
            'role_id' => 'required|exists:roles,id',
            'is_active' => 'required|boolean',
        ]);

        $oldValues = $user->toArray();
        $user->update([
            'name' => $request->name,
            'email' => $request->email,
            'role_id' => $request->role_id,
            'is_active' => $request->is_active,
        ]);

        ActivityLogService::log(
            'user.updated',
            User::class,
            $user->id,
            $oldValues,
            $user->toArray()
        );

        return response()->json([
            'message' => 'User berhasil diperbarui.',
            'user' => $user->load('role')
        ]);
    }

    /**
     * Remove the specified user (Admin only).
     */
    public function destroy(Request $request, User $user)
    {
        $admin = $request->user();
        if (!$admin->isAdmin()) {
            return response()->json(['message' => 'Unauthorized. Only admins can delete users.'], 403);
        }

        if ($user->id === $admin->id) {
            return response()->json(['message' => 'Anda tidak bisa menghapus akun Anda sendiri.'], 422);
        }

        $oldValues = $user->toArray();
        $user->delete(); // Soft delete

        ActivityLogService::log(
            'user.deleted',
            User::class,
            $user->id,
            $oldValues
        );

        return response()->json([
            'message' => 'User berhasil dinonaktifkan (dihapus secara halus).'
        ]);
    }

    /**
     * Get list of all workers (Admin only, helper for assignments).
     */
    public function listWorkers(Request $request)
    {
        $user = $request->user();
        if (!$user->isAdmin()) {
            return response()->json(['message' => 'Unauthorized.'], 403);
        }

        $workerRole = Role::where('name', Role::WORKER)->first();
        $workers = User::where('role_id', $workerRole->id)
            ->where('is_active', true)
            ->get();

        return response()->json($workers);
    }
}
