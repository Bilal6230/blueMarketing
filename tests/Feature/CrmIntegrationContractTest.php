<?php
namespace Tests\Feature;

use App\Support\Crm\IntegrationContract;
use Tests\TestCase;

final class CrmIntegrationContractTest extends TestCase
{
    public function test_digest_is_order_independent_and_changed_reference_conflicts(): void
    {
        $a=['kind'=>'lead','reference_id'=>5];
        self::assertSame(IntegrationContract::digest($a),IntegrationContract::digest(array_reverse($a,true)));
        self::assertNotSame(IntegrationContract::digest($a),IntegrationContract::digest(['kind'=>'lead','reference_id'=>6]));
    }
    public function test_guest_cannot_access_integration_routes(): void
    {
        $base='/api/v1/crm/integration/1/pos/';
        $this->getJson($base.'references')->assertUnauthorized();
        $this->getJson($base.'logs')->assertUnauthorized();
        $this->postJson($base.'customers',[])->assertUnauthorized();
        $this->postJson($base.'webhook',[])->assertUnauthorized();
    }
}
