<?php
namespace Tests\Unit\Crm;
use App\Support\Crm\LeadDistribution;
use PHPUnit\Framework\TestCase;

final class LeadDistributionTest extends TestCase
{
    public function test_percentage_and_combined_reach_exact_hundred_lead_allocation(): void
    {
        foreach(['percentage','combined'] as $mode){
            $state=[];$actual=[1=>0,2=>0,3=>0,4=>0];
            for($i=0;$i<100;$i++){
                [$id,$state]=LeadDistribution::next([1=>40,2=>30,3=>20,4=>10],$mode,$state);
                $actual[$id]++;
            }
            self::assertSame([1=>40,2=>30,3=>20,4=>10],$actual);
        }
    }
    public function test_skill_codes_are_normalized_and_all_required_skills_must_match(): void
    {
        self::assertSame(['sales','urdu'],LeadDistribution::skills(' Urdu, SALES, sales '));
        self::assertTrue(LeadDistribution::matchesSkills(['sales','urdu'],['urdu','sales','pos']));
        self::assertFalse(LeadDistribution::matchesSkills(['sales','urdu'],['sales']));
        self::assertTrue(LeadDistribution::matchesSkills([],[]));
    }
    public function test_round_robin_and_changed_pool(): void
    {
        $state=[];$actual=[];
        for($i=0;$i<5;$i++){
            [$id,$state]=LeadDistribution::next([1=>1,2=>1],'round_robin',$state);$actual[]=$id;
        }
        self::assertSame([1,2,1,2,1],$actual);
        [$id,$state]=LeadDistribution::next([2=>1],'round_robin',$state);
        self::assertSame(2,$id);
        self::assertSame(1,$state['cursor']);
    }
}
