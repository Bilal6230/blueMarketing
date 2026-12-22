<?php

namespace Tests\Feature;

use App\Http\Controllers\LandingPageAdminController;
use App\Models\LandingPage;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LandingPageDraftWorkflowTest extends TestCase
{
    public function test_latest_draft_survives_reload_is_previewed_and_publishes_explicitly(): void
    {
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('landing_pages', function (Blueprint $t) {
            $t->id();
            $t->string('theme')->nullable();
            $t->string('projects_mode')->nullable();
            foreach (['content','sections','project_ids','draft_payload','section_order','project_overrides'] as $column) $t->json($column)->nullable();
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
        });
        LandingPage::create(['theme'=>'corporate','content'=>['hero_title'=>'Public original','contact_phone'=>'03001234567']]);
        $controller = new LandingPageAdminController();
        foreach (['Draft one','Latest saved draft'] as $title) {
            $request = Request::create('/landing-page','POST',[
                'theme'=>'luxury','projects_mode'=>'default','content'=>['hero_title'=>$title],
            ],[],[],['HTTP_ACCEPT'=>'application/json']);
            $response=$controller->update($request);
            self::assertSame($title,$response->getData(true)['content']['hero_title']);
            self::assertSame('Public original',LandingPage::first()->content['hero_title']);
        }
        self::assertSame('Latest saved draft',LandingPage::first()->draft_payload['content']['hero_title']);
        self::assertSame('03001234567',LandingPage::first()->draft_payload['content']['contact_phone']);
        $preview=(new LandingPageAdminController())->preview();
        self::assertStringContainsString('Latest saved draft',$preview->getContent());
        self::assertStringNotContainsString('Public original',$preview->getContent());
        self::assertStringContainsString('no-store',$preview->headers->get('Cache-Control'));
        $controller->publish($request);
        $published=LandingPage::first();
        self::assertSame('Latest saved draft',$published->content['hero_title']);
        self::assertNull($published->draft_payload);
        self::assertNotNull($published->published_at);
    }
}
