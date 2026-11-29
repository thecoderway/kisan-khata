<?php

namespace Tests\Feature\Customers;

use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CustomerNameFormTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        $shop = Shop::factory()->create();

        return User::factory()->create([
            'shop_id' => $shop->id,
            'role' => User::ROLE_OWNER,
            'is_active' => true,
        ]);
    }

    public function test_customer_form_hides_language_and_customer_code_fields_and_removes_optional_name_fields(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('customers.create'))
            ->assertOk()
            ->assertSee('name="name_original_language" value="hi"', false)
            ->assertDontSee('नाम किस भाषा में लिखा है?')
            ->assertDontSee('customer_code')
            ->assertDontSee('name="name_hi"', false)
            ->assertDontSee('name="name_en"', false)
            ->assertSee('name="name_original"', false);
    }

    public function test_edit_form_preserves_existing_name_language_in_hidden_field(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post(route('customers.store'), [
            'name_original' => 'Ramlal',
            'name_original_language' => 'en',
        ])->assertRedirect();

        $customer = DB::table('customers')->where('shop_id', $owner->shop_id)->firstOrFail();

        $this->get(route('customers.edit', $customer->id))
            ->assertOk()
            ->assertSee('name="name_original_language" value="en"', false)
            ->assertDontSee('name="name_hi"', false)
            ->assertDontSee('name="name_en"', false);
    }

    public function test_create_without_optional_translations_stores_hindi_default_and_null_translations(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post(route('customers.store'), [
            'name_original' => 'रामलाल',
            'name_original_language' => 'hi',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'shop_id' => $owner->shop_id,
            'name_original' => 'रामलाल',
            'name_original_language' => 'hi',
            'name_hi' => null,
            'name_en' => null,
        ]);
    }

    public function test_update_without_optional_translation_fields_preserves_existing_values(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->post(route('customers.store'), [
            'name_original' => 'रामलाल',
            'name_original_language' => 'hi',
            'name_hi' => 'पुराना हिंदी नाम',
            'name_en' => 'Old English Name',
        ])->assertRedirect();

        $customer = DB::table('customers')->where('shop_id', $owner->shop_id)->firstOrFail();

        $this->put(route('customers.update', $customer->id), [
            'name_original' => 'रामलाल सिंह',
            'name_original_language' => 'hi',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'name_original' => 'रामलाल सिंह',
            'name_original_language' => 'hi',
            'name_hi' => 'पुराना हिंदी नाम',
            'name_en' => 'Old English Name',
        ]);
    }
}
