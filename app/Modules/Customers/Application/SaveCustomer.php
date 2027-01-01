<?php

namespace App\Modules\Customers\Application;

use App\Models\Customer;
use App\Models\User;
use App\Support\AuditRecordWriter;
use Illuminate\Support\Facades\DB;

class SaveCustomer
{
    private const AUDITED_FIELDS = [
        'name_original',
        'name_original_language',
        'name_hi',
        'name_en',
        'mobile',
        'village_code',
    ];

    public function create(User $actor, array $data, ?string $ipAddress, ?string $userAgent): Customer
    {
        return DB::transaction(function () use ($actor, $data, $ipAddress, $userAgent): Customer {
            $customer = new Customer;
            $customer->fill($data);
            $customer->forceFill([
                'created_by' => $actor->getKey(),
                'status' => Customer::STATUS_ACTIVE,
            ]);
            $customer->save();

            app(AuditRecordWriter::class)->createAuditLog([
                'user_id' => $actor->getKey(),
                'action' => 'customer.created',
                'entity_type' => 'customer',
                'entity_id' => $customer->getKey(),
                'new_values' => $customer->only(self::AUDITED_FIELDS),
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
            ]);

            return $customer;
        });
    }

    public function update(
        User $actor,
        Customer $customer,
        array $data,
        ?string $ipAddress,
        ?string $userAgent,
    ): Customer {
        return DB::transaction(function () use ($actor, $customer, $data, $ipAddress, $userAgent): Customer {
            $oldValues = $customer->only(self::AUDITED_FIELDS);
            $customer->fill($data);

            $dirtyFields = array_keys(array_intersect_key(
                $customer->getDirty(),
                array_flip(self::AUDITED_FIELDS),
            ));

            if ($dirtyFields === []) {
                return $customer;
            }

            $newValues = $customer->only($dirtyFields);
            $customer->save();

            app(AuditRecordWriter::class)->createAuditLog([
                'user_id' => $actor->getKey(),
                'action' => 'customer.updated',
                'entity_type' => 'customer',
                'entity_id' => $customer->getKey(),
                'old_values' => array_intersect_key($oldValues, array_flip($dirtyFields)),
                'new_values' => $newValues,
                'ip_address' => $ipAddress,
                'user_agent' => $userAgent,
            ]);

            return $customer->refresh();
        });
    }
}
