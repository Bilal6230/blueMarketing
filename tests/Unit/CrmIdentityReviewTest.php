<?php

namespace Tests\Unit;

use App\Support\Crm\IdentityReview;
use PHPUnit\Framework\TestCase;

final class CrmIdentityReviewTest extends TestCase
{
    private function lead(int $id, ?int $project, ?string $phone, ?string $mobile = null, ?string $cnic = null): object
    {
        return (object) ['id'=>$id,'project_id'=>$project,'phone_number'=>$phone,'mobile_number'=>$mobile,'nic_number'=>$cnic];
    }

    public function test_duplicate_fields_on_one_record_do_not_make_a_group(): void
    {
        self::assertSame([], (new IdentityReview)->candidates([
            $this->lead(1,1,'03001234567','+923001234567'),
        ]));
    }

    public function test_cross_field_match_is_deterministic_and_does_not_expose_contact_values(): void
    {
        $records = [$this->lead(9,1,null,'+923001234567'),$this->lead(2,1,'03001234567')];
        $expected = [['kind'=>'mobile','lead_ids'=>[2,9],'scope_review'=>false]];
        self::assertSame($expected,(new IdentityReview)->candidates($records));
        self::assertSame($expected,(new IdentityReview)->candidates(array_reverse($records)));
        self::assertStringNotContainsString('3001234567',json_encode($expected));
    }

    public function test_cross_project_and_missing_project_candidates_require_scope_review(): void
    {
        $groups = (new IdentityReview)->candidates([
            $this->lead(1,1,'03001234567',null,'35202-1234567-1'),
            $this->lead(2,2,'03001234567',null,'3520212345671'),
            $this->lead(3,null,'03001234567'),
        ]);
        self::assertSame([
            ['kind'=>'cnic','lead_ids'=>[1,2],'scope_review'=>true],
            ['kind'=>'mobile','lead_ids'=>[1,2,3],'scope_review'=>true],
        ],$groups);
        self::assertTrue((new IdentityReview)->candidates([
            $this->lead(4,null,'03001234567'),$this->lead(5,null,'03001234567'),
        ])[0]['scope_review']);
    }

    public function test_invalid_values_never_create_candidate_groups(): void
    {
        self::assertSame([], (new IdentityReview)->candidates([
            $this->lead(1,1,'123',null,'00000-0000000-0'),
            $this->lead(2,1,'123',null,'0000000000000'),
        ]));
    }
}
