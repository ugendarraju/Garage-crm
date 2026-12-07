<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActionLogService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class UserController extends Controller
{
    private function authorizeSuperAdmin(): void
    {
        if (!auth()->check() || auth()->user()->role !== 'super_admin') {
            abort(403, 'Unauthorized access.');
        }
    }

    private function isOrphanedUser(User $user): bool
    {
        if ($user->role === 'customer') {
            return $user->customerProfile === null;
        }

        if (in_array($user->role, ['owner', 'mechanic', 'manager'], true)) {
            return $user->garage === null;
        }

        return false;
    }

    public function index(Request $request)
    {
        $this->authorizeSuperAdmin();

        $users = User::with(['garage:id,name', 'customerProfile:id,user_id,garage_id'])
            ->latest()
            ->get()
            ->map(function (User $user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role,
                    'is_active' => (bool) $user->is_active,
                    'garage_name' => $user->garage?->name ?? ($user->customerProfile?->garage?->name ?? null),
                    'is_orphaned' => $this->isOrphanedUser($user),
                    'created_at' => $user->created_at?->toDateTimeString(),
                ];
            });

        return Inertia::render('SuperAdmin/Users/Index', [
            'users' => $users,
        ]);
    }

    public function destroy(User $user)
    {
        $this->authorizeSuperAdmin();

        if ($user->id === auth()->id()) {
            return redirect()->back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->role === 'super_admin') {
            return redirect()->back()->with('error', 'Super Admin accounts cannot be deleted here.');
        }

        $userName = $user->name;
        $userEmail = $user->email;
        $userRole = $user->role;

        if ($user->customerProfile) {
            $user->customerProfile->delete();
        }

        $user->delete();

        ActionLogService::log(
            action: 'deleted',
            module: 'users',
            description: "Super Admin deleted user '{$userName}' ({$userEmail}, role: {$userRole})"
        );

        return redirect()->back()->with('success', "User '{$userName}' deleted successfully.");
    }

    public function cleanupOrphaned()
    {
        $this->authorizeSuperAdmin();

        $orphans = User::with(['garage', 'customerProfile'])
            ->where('role', '!=', 'super_admin')
            ->get()
            ->filter(fn (User $u) => $this->isOrphanedUser($u));

        $count = $orphans->count();
        foreach ($orphans as $orphan) {
            $orphan->delete();
        }

        if ($count > 0) {
            ActionLogService::log(
                action: 'cleanup',
                module: 'users',
                description: "Super Admin cleaned up {$count} orphaned user account(s)"
            );
        }

        return redirect()->back()->with(
            'success',
            $count > 0 ? "Cleaned up {$count} orphaned user account(s)." : 'No orphaned user accounts found.'
        );
    }
}
