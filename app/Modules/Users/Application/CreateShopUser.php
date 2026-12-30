<?php

namespace App\Modules\Users\Application;

use App\Models\User;
use App\Support\AuditRecordWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CreateShopUser
{
    public function __construct(
        private readonly ShopUserCapacity $capacity,
        private readonly AuditRecordWriter $auditWriter,
    ) {}

    /**
     * Create a Manager or Staff account for the authenticated Owner's shop.
     *
     * @param  array{name: string, email: string, mobile: string, role: string, temporary_password: string}  $attributes
     */
    public function handle(User $actor, array $attributes): User
    {
        return DB::transaction(function () use ($actor, $attributes): User {
            $role = $attributes['role'];

            $currentActor = User::query()->whereKey($actor->getKey())->firstOrFail();
            Gate::forUser($currentActor)->authorize('create', [User::class, $role]);

            $shop = $this->capacity->lockActiveShop($currentActor->shop_id);
            $lockedActor = User::query()->whereKey($currentActor->getKey())->lockForUpdate()->firstOrFail();

            if ((string) $lockedActor->shop_id !== (string) $shop->getKey()) {
                Gate::forUser($lockedActor)->authorize('create', [User::class, $role]);
                abort(403, 'The user is not authorized to manage this shop.');
            }

            Gate::forUser($lockedActor)->authorize('create', [User::class, $role]);
            $this->capacity->assertCanAdd($shop, $role);

            $user = new User;
            $user->forceFill([
                'shop_id' => $shop->getKey(),
                'name' => trim($attributes['name']),
                'email' => mb_strtolower(trim($attributes['email'])),
                'mobile' => trim($attributes['mobile']),
                'password' => $attributes['temporary_password'],
                'role' => $role,
                'preferred_language' => $lockedActor->preferred_language ?: 'hi',
                'is_active' => true,
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);
            $user->save();

            $this->auditWriter->createUserAuditLog([
                'shop_id' => $shop->getKey(),
                'actor_user_id' => $lockedActor->getKey(),
                'target_user_id' => $user->getKey(),
                'action' => 'user.created',
                'old_values' => null,
                'new_values' => json_encode([
                    'role' => $user->role,
                    'is_active' => $user->is_active,
                ], JSON_THROW_ON_ERROR),
                'reason' => null,
                'created_at' => now(),
            ]);

            return $user;
        });
    }
}
