<?php
namespace Tests\Feature;
use App\Support\Finance\RolePermissionCatalog;
use Tests\TestCase;
final class CorrespondencePermissionContractTest extends TestCase
{
 public function test_correspondence_permissions_grouped_in_role_editor():void
 {
  foreach(['notice','letter','template','profile','category'] as $group){
   $this->assertSame('general',RolePermissionCatalog::category('correspondence '.$group.' view'));
   $this->assertSame('correspondence-'.$group,RolePermissionCatalog::generalModule('correspondence '.$group.' view'));
   $this->assertStringContainsString('Correspondence',RolePermissionCatalog::generalModuleLabel('correspondence-'.$group));
  }
 }
 public function test_notice_route_permissions():void
 {
  foreach(['page'=>'view','audience'=>'view','selection'=>'generate','variables'=>'generate','compose'=>'generate','register'=>'view','records'=>'view','record'=>'view','dispatch'=>'dispatch','recordPdf'=>'print','printBatch'=>'print','plotHistory'=>'history'] as $name=>$permission){
   $route=app('router')->getRoutes()->getByName('correspondence.notices.'.$name);
   $this->assertNotNull($route);
   $this->assertContains('permission:correspondence notice '.$permission,$route->gatherMiddleware());
   $this->assertNotContains('permission:update setting',$route->gatherMiddleware());
  }
 }
 public function test_letter_template_and_profile_write_routes_guarded():void
 {
  foreach([
   ['POST','admin/correspondence/letters/records','letter create'],
   ['PUT','admin/correspondence/letters/records/1','letter edit'],
   ['POST','admin/correspondence/letters/records/1/issue','letter issue'],
   ['POST','admin/correspondence/letters/records/1/status','letter dispatch|correspondence letter revoke'],
   ['POST','admin/correspondence/letters/categories','category manage'],
   ['POST','admin/correspondence/templates','template create'],
   ['PUT','admin/correspondence/templates/1','template edit'],
   ['DELETE','admin/correspondence/templates/1','template delete'],
   ['POST','admin/correspondence/profiles','profile create'],
   ['PUT','admin/correspondence/profiles/1','profile edit'],
   ['DELETE','admin/correspondence/profiles/1','profile delete'],
  ] as [$method,$uri,$permission]){
   $route=app('router')->getRoutes()->match(\Illuminate\Http\Request::create('/'.$uri,$method));
   $this->assertContains('permission:correspondence '.$permission,$route->gatherMiddleware());
   $this->assertNotContains('permission:update setting',$route->gatherMiddleware());
  }
 }
 public function test_editor_visibility_and_routes_use_shared_configuration():void
 {
  $sidebar=file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
  $routes=file_get_contents(base_path('routes/web.php'));
  $this->assertStringContainsString("config('correspondence.enabled') && auth()->user()->canAny",$sidebar);
  $this->assertSame(2,substr_count($routes,"abort_unless(config('correspondence.enabled'), 404);"));
  foreach(['correspondence.prototype','correspondence.prototype.frame'] as $name){
   $route=app('router')->getRoutes()->getByName($name);
   $this->assertNotNull($route);
   $this->assertContains('permission:correspondence template view|correspondence profile view|correspondence letter print',$route->gatherMiddleware());
  }
 }
}
