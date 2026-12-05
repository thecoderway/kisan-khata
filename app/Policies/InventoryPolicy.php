<?php

namespace App\Policies;

use App\Models\User;
use App\Modules\Inventory\Domain\Models\Product;
use App\Modules\Inventory\Domain\Models\ProductBarcode;
use App\Modules\Inventory\Domain\Models\ProductCategory;
use App\Modules\Inventory\Domain\Models\Unit;

class InventoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->activeShopUser($actor);
    }

    public function view(User $actor, Product $product): bool
    {
        return $this->sameShop($actor, $product);
    }

    public function create(User $actor): bool
    {
        return $this->manager($actor);
    }

    public function update(User $actor, Product $product): bool
    {
        return $this->manager($actor) && $this->sameShop($actor, $product);
    }

    public function manageCategories(User $actor): bool
    {
        return $this->manager($actor);
    }

    public function manageUnits(User $actor): bool
    {
        return $this->manager($actor);
    }

    public function manageBarcodes(User $actor, Product $product): bool
    {
        return $this->manager($actor) && $this->sameShop($actor, $product);
    }

    private function manager(User $actor): bool
    {
        return $this->activeShopUser($actor)
            && in_array($actor->role, [User::ROLE_OWNER, User::ROLE_MANAGER], true);
    }

    private function activeShopUser(User $actor): bool
    {
        return (bool) $actor->is_active
            && $actor->shop_id !== null
            && in_array($actor->role, [User::ROLE_OWNER, User::ROLE_MANAGER, User::ROLE_STAFF], true);
    }

    private function sameShop(User $actor, Product $product): bool
    {
        return $this->activeShopUser($actor)
            && (string) $actor->shop_id === (string) $product->shop_id;
    }
}
