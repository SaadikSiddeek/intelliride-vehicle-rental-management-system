<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConversationAccess
{
    public function contacts(User $user): Builder
    {
        $query = User::query()->whereKeyNot($user->ID)->where('users_tb.status', true)->where('users_tb.must_change_password', false);
        if (app(PermissionService::class)->enabled()) {
            if (! Schema::hasTable('authorization_state_tb') || ! DB::table('authorization_state_tb')->where('ID', 1)->where('enabled', true)->exists()) {
                return $query->whereRaw('1 = 0');
            }
            return match ($user->user_type) {
                'super_admin' => $query->whereIn('user_type', ['admin', 'user']),
                'admin' => $query->where(fn ($q) => $q->where('user_type', 'super_admin')
                    ->orWhere(fn ($managed) => $managed->where('user_type', 'user')->where('managed_by_user_id', $user->ID))),
                'user' => $query->where(fn ($q) => $q->where('user_type', 'super_admin')
                    ->orWhere(fn ($manager) => $manager->where('user_type', 'admin')->where('users_tb.ID', $user->managed_by_user_id))),
                default => $query->whereRaw('1 = 0'),
            };
        }

        $roles = array_map(fn ($role) => mb_strtolower(trim($role)), config('access.administrator_roles', ['Admin']));
        $admins = User::query()->select('ID')
            ->whereIn('ID', config('access.administration_users') ?? config('customer_access.users', []))
            ->whereIn('role_id', fn ($q) => $q->select('ID')->from('roles_tb')->whereIn(DB::raw('LOWER(TRIM(role_name))'), $roles));

        return app(AccessService::class)->administration($user)
            ? $query->whereNotIn('users_tb.ID', $admins)
            : $query->whereIn('users_tb.ID', $admins);
    }
}
