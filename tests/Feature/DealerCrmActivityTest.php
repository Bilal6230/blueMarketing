<?php
namespace Tests\Feature;

use App\Services\Booking\DealerCrmActivity;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class DealerCrmActivityTest extends TestCase
{
    public function test_automatic_activity_is_transactional_idempotent_and_project_scoped():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('projects',fn(Blueprint $t)=>$t->id());
        Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');});
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('lead_id');});
        Schema::create('works',function(Blueprint $t){$t->id();$t->integer('lead_id');$t->integer('user_id');$t->text('comment');$t->timestamps();});
        (require database_path('migrations/2026_12_07_120000_create_dealer_crm_activity_events.php'))->up();
        DB::table('projects')->insert([['id'=>1],['id'=>2]]);
        DB::table('leads')->insert([['id'=>10,'project_id'=>1],['id'=>20,'project_id'=>2]]);
        DB::table('dealers')->insert([['id'=>1,'project_id'=>1,'lead_id'=>10],['id'=>2,'project_id'=>2,'lead_id'=>20]]);
        $service=app(DealerCrmActivity::class);
        DB::transaction(function()use($service){
            $service->record(1,1,'cv:1:approved','Approved CV',7);
            $service->record(1,1,'cv:1:approved','Approved CV',7);
        });
        self::assertSame(1,DB::table('works')->count());
        self::assertSame(1,DB::table('dealer_crm_activity_events')->count());
        self::assertSame(10,(int)DB::table('works')->value('lead_id'));
        try{
            DB::transaction(function()use($service){
                $service->record(1,1,'payment:1:posted','Payment posted',7);
                throw new \RuntimeException('Rollback');
            });
        }catch(\RuntimeException $e){self::assertSame('Rollback',$e->getMessage());}
        self::assertSame(1,DB::table('works')->count());
        self::assertSame(1,DB::table('dealer_crm_activity_events')->count());
        try{
            DB::transaction(fn()=>$service->record(1,2,'foreign','Foreign dealer',7));
            self::fail('Cross-project activity must be blocked.');
        }catch(\DomainException $e){self::assertStringContainsString('outside project',$e->getMessage());}
        self::assertSame(1,DB::table('works')->count());
        DB::transaction(fn()=>$service->record(2,2,'cv:1:approved','Approved CV',7));
        self::assertSame(2,DB::table('works')->count());
        self::assertSame(2,DB::table('dealer_crm_activity_events')->count());
    }
}
