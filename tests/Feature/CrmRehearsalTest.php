<?php

namespace Tests\Feature;

use App\Support\Crm\RehearsalSnapshot;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CrmRehearsalTest extends TestCase
{
    public function test_snapshot_detects_content_and_identity_changes_without_exposing_values(): void
    {
        self::assertSame('sqlite',DB::connection()->getDriverName());
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        foreach(RehearsalSnapshot::TABLES as $table=>$columns){
            Schema::create($table,function(Blueprint $t)use($columns){
                $t->id();
                foreach(array_diff($columns,['id']) as $column)$t->text($column)->nullable();
            });
            DB::table($table)->insert(['id'=>1]);
        }
        DB::table('leads')->where('id',1)->update(['phone_number'=>'private-fixture']);
        $service=app(RehearsalSnapshot::class);$key=str_repeat('a',32);
        $before=$service->capture(DB::connection(),$key);
        self::assertStringNotContainsString('private-fixture',json_encode($before));
        self::assertSame([],RehearsalSnapshot::differences($before,$service->capture(DB::connection(),$key)));
        DB::table('leads')->where('id',1)->update(['phone_number'=>'changed']);
        self::assertSame(['leads.content'],RehearsalSnapshot::differences($before,$service->capture(DB::connection(),$key)));
        DB::table('works')->where('id',1)->update(['id'=>2]);
        $changes=RehearsalSnapshot::differences($before,$service->capture(DB::connection(),$key));
        self::assertContains('works.ids',$changes);
        self::assertContains('works.content',$changes);
    }

    public function test_rehearsal_requires_explicit_isolation_confirmation(): void
    {
        $this->artisan('crm:rehearsal',['mode'=>'snapshot','file'=>'test.json'])->assertExitCode(1);
    }
}
