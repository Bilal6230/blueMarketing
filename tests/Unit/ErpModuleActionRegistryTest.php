<?php

namespace Tests\Unit;

use App\Services\Assistant\ErpModuleActionRegistry;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class ErpModuleActionRegistryTest extends TestCase
{
    private function registry(): ErpModuleActionRegistry
    {
        // Field parsing is independent from database navigation/authorization.
        return (new \ReflectionClass(ErpModuleActionRegistry::class))->newInstanceWithoutConstructor();
    }

    private function fields(): array
    {
        return [
            'name'=>['name'=>'name','type'=>'text','label'=>'Name','required'=>true],
            'quantity'=>['name'=>'quantity','type'=>'number','label'=>'Quantity'],
            'opening'=>['name'=>'opening','type'=>'date','label'=>'Opening'],
            'appointment'=>['name'=>'appointment','type'=>'datetime-local','label'=>'Appointment'],
            'category'=>['name'=>'category_id','type'=>'select','label'=>'Category'],
            'active'=>['name'=>'active','type'=>'checkbox','label'=>'Active'],
            'email'=>['name'=>'email','type'=>'email','label'=>'Email'],
        ];
    }

    public function test_valid_primitive_values_remain_exact_and_select_is_a_label(): void
    {
        $result=$this->registry()->validateDefinitionFields($this->fields(),[
            'name'=>'New item','quantity'=>'999999999.99','opening'=>'2026-12-31',
            'appointment'=>'2027-01-01T09:30','category'=>'Construction materials',
            'active'=>false,'email'=>null,
        ]);
        self::assertSame([
            'name'=>'New item','quantity'=>'999999999.99','opening'=>'2026-12-31',
            'appointment'=>'2027-01-01T09:30','category'=>'Construction materials',
            'active'=>false,
        ],$result);
    }

    public function test_invalid_values_and_nonallowlisted_fields_are_rejected_atomically(): void
    {
        try {
            $this->registry()->validateDefinitionFields($this->fields(),[
                'name'=>['bad'],'quantity'=>'1e4','opening'=>'2026-02-30','appointment'=>"\x00",
                'category'=>42,'active'=>['yes'],'email'=>'not an email',
                '_method'=>'DELETE','__proto__'=>'pollution','url'=>'https://example.test',
            ]);
            self::fail('Invalid fields must never be accepted.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('fields',$e->errors());
            foreach (['name','quantity','opening','appointment','category','active','email'] as $key)
                self::assertArrayHasKey('fields.'.$key,$e->errors());
        }
    }
}
