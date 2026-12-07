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
        if ($user->trashed()) {
            return true;
        }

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

        $garages = \App\Models\Garage::pluck('name', 'id');

        $users = User::withTrashed()
            ->with(['garage:id,name', 'customerProfile:id,user_id,garage_id'])
            ->latest()
            ->get()
            ->map(function (User $user) use ($garages) {
                $garageName = $user->garage?->name;
                if (!$garageName && $user->customerProfile?->garage_id) {
                    $garageName = $garages[$user->customerProfile->garage_id] ?? null;
                }

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role,
                    'is_active' => (bool) $user->is_active,
                    'is_trashed' => $user->trashed(),
                    'garage_name' => $garageName,
                    'is_orphaned' => $this->isOrphanedUser($user),
                    'created_at' => $user->created_at?->toDateTimeString(),
                ];
            });

        return Inertia::render('SuperAdmin/Users/Index', [
            'users' => $users,
        ]);
    }

    public function destroy($id)
    {
        $this->authorizeSuperAdmin();

        $user = User::withTrashed()->findOrFail($id);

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

        $user->forceDelete();

        ActionLogService::log(
            action: 'deleted',
            module: 'users',
            description: "Super Admin permanently deleted user '{$userName}' ({$userEmail}, role: {$userRole})"
        );

        return redirect()->back()->with('success', "User '{$userName}' permanently deleted.");
    }

    public function cleanupOrphaned()
    {
        $this->authorizeSuperAdmin();

        $orphans = User::withTrashed()
            ->with(['garage', 'customerProfile'])
            ->where('role', '!=', 'super_admin')
            ->get()
            ->filter(fn (User $u) => $this->isOrphanedUser($u));

        $count = $orphans->count();
        foreach ($orphans as $orphan) {
            if ($orphan->customerProfile) {
                $orphan->customerProfile->delete();
            }
            $orphan->forceDelete();
        }

        if ($count > 0) {
            ActionLogService::log(
                action: 'cleanup',
                module: 'users',
                description: "Super Admin permanently cleaned up {$count} orphaned user account(s)"
            );
        }

        return redirect()->back()->with(
            'success',
            $count > 0 ? "Permanently cleaned up {$count} orphaned user account(s)." : 'No orphaned user accounts found.'
        );
    }
}
