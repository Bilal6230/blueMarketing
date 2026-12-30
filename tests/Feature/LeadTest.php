<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckUserStatus;
use App\Http\Controllers\LeadController;
use App\Models\Lead;
use App\Models\User;
use App\Repository\Lead\LeadRepository as lead_repo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Middlewares\PermissionMiddleware;
use Tests\TestCase;

class LeadTest extends TestCase
{
    protected User $user;
    protected int $projectId;
    protected int $otherProjectId;
    protected int $areaId;
    protected int $zoneId;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        $this->withoutMiddleware(CheckUserStatus::class);
        $this->withoutMiddleware(PermissionMiddleware::class);

        $this->createSchema();

        $this->user = User::factory()->create();
        $this->actingAs($this->user);

        $this->projectId = DB::table('projects')->insertGetId([
            'project' => 'Alpha Town',
            'address' => 'Alpha Address',
            'is_active' => 1,
            'create_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->otherProjectId = DB::table('projects')->insertGetId([
            'project' => 'Beta Town',
            'address' => 'Beta Address',
            'is_active' => 1,
            'create_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->user->forceFill(['project_id'=>$this->projectId,'status_id'=>1])->save();
        $this->grantLeadAccess($this->user);

        $this->areaId = DB::table('areas')->insertGetId([
            'name' => 'Central Area',
            'is_active' => 1,
            'create_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->zoneId = DB::table('zones')->insertGetId([
            'zone_name' => 'North Zone',
            'is_active' => 1,
            'create_by' => $this->user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_create_lead_uses_selected_town_and_does_not_require_projects_id(): void
    {
        $response = $this->callLeadController('store', 'POST', $this->leadPayload([
            'phone_number' => '3000000001',
            'mobile_number' => '03123456789',
        ]), $this->projectId);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertFalse($response->getSession()->has('errors'));

        $this->assertDatabaseHas('leads', [
            'phone_number' => '3000000001',
            'project_id' => $this->projectId,
        ]);
    }

    public function test_create_lead_saves_office_address_and_syncs_assigned_users(): void
    {
        $otherUser = User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($otherUser);

        $response = $this->callLeadController('store', 'POST', $this->leadPayload([
            'phone_number' => '3000000008',
            'mobile_number' => '03123456790',
            'office_address' => 'Saved Office Address',
            'assign_id' => [$this->user->id, $otherUser->id],
            'primary_owner_id' => $this->user->id,
        ]), $this->projectId);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertFalse($response->getSession()->has('errors'));

        $lead = Lead::where('phone_number', '3000000008')->firstOrFail();

        $this->assertSame('Saved Office Address', $lead->office_address);
        $this->assertSame($this->user->id,(int)$lead->primary_owner_id);
        $this->assertEqualsCanonicalizing(
            [$this->user->id, $otherUser->id],
            $lead->users()->pluck('users.id')->all()
        );
    }

    public function test_update_same_lead_without_changing_phone_number_passes(): void
    {
        $lead = $this->createLead([
            'phone_number' => '3000000002',
            'mobile_number' => '03123456780',
            'project_id' => $this->projectId,
        ]);

        $response = $this->callLeadController('update', 'PUT', $this->leadPayload([
            'id' => $lead->id,
            'phone_number' => '3000000002',
            'mobile_number' => '03123456780',
            'old_phone' => '3000000002',
            'projects_id' => $this->otherProjectId,
            'business' => 'Updated Business',
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertFalse($response->getSession()->has('errors'));

        $lead->refresh();
        $this->assertSame('Updated Business', $lead->business);
        $this->assertSame($this->projectId, $lead->project_id);
    }

    public function test_update_same_lead_without_old_phone_still_passes(): void
    {
        $lead = $this->createLead([
            'phone_number' => '3000000003',
            'mobile_number' => '03123456781',
        ]);

        $response = $this->callLeadController('update', 'PUT', $this->leadPayload([
            'id' => $lead->id,
            'phone_number' => '3000000003',
            'mobile_number' => '03123456781',
            'business' => 'No old phone required',
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertFalse($response->getSession()->has('errors'));

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'business' => 'No old phone required',
        ]);
    }

    public function test_update_same_lead_without_changing_mobile_number_passes(): void
    {
        $lead = $this->createLead([
            'phone_number' => '3000000010',
            'mobile_number' => '03123456791',
        ]);

        $response = $this->callLeadController('update', 'PUT', $this->leadPayload([
            'id' => $lead->id,
            'phone_number' => '3000000010',
            'mobile_number' => '03123456791',
            'office_address' => 'Updated Office Address',
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertFalse($response->getSession()->has('errors'));
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'office_address' => 'Updated Office Address',
        ]);
    }

    public function test_update_request_without_id_fails_validation(): void
    {
        $response = $this->callLeadController('update', 'PUT', $this->leadPayload([
            'phone_number' => '3000000011',
            'mobile_number' => '03123456792',
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue($response->getSession()->get('errors')->has('id'));
    }

    public function test_update_to_another_leads_phone_number_fails(): void
    {
        $takenLead = $this->createLead([
            'phone_number' => '3000000004',
            'mobile_number' => '03123456782',
        ]);

        $lead = $this->createLead([
            'phone_number' => '3000000005',
            'mobile_number' => '03123456783',
        ]);

        $response = $this->callLeadController('update', 'PUT', $this->leadPayload([
            'id' => $lead->id,
            'phone_number' => $takenLead->phone_number,
            'mobile_number' => '03123456784',
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue($response->getSession()->get('errors')->has('phone_number'));
    }

    public function test_update_to_another_leads_mobile_number_fails(): void
    {
        $takenLead = $this->createLead([
            'phone_number' => '3000000006',
            'mobile_number' => '03123456785',
        ]);

        $lead = $this->createLead([
            'phone_number' => '3000000007',
            'mobile_number' => '03123456786',
        ]);

        $response = $this->callLeadController('update', 'PUT', $this->leadPayload([
            'id' => $lead->id,
            'phone_number' => '3000000007',
            'mobile_number' => $takenLead->mobile_number,
        ]));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertTrue($response->getSession()->get('errors')->has('mobile_number'));
    }

    public function test_show_lead_returns_assigned_user_ids(): void
    {
        $otherUser = User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $lead = $this->createLead();
        $lead->users()->sync([$this->user->id, $otherUser->id]);

        $response = $this->callLeadController('show', 'POST', ['id' => $lead->id]);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertEqualsCanonicalizing(
            [(string) $this->user->id, (string) $otherUser->id],
            $payload['assigned_user_ids']
        );
        $this->assertSame('Existing Home', $payload['data']['home_address']);
        $this->assertSame('Existing Office', $payload['data']['office_address']);
        $this->assertCount(2, $payload['data']['users']);
    }

    public function test_dashboard_search_returns_active_lead_with_valid_project(): void
    {
        $lead = $this->createLead(['phone_number' => '03048471583']);

        $response = $this->callLeadController('search', 'POST', ['number' => '03048471583']);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($lead->id, $payload['data']['id']);
        $this->assertSame('Alpha Town', $payload['data']['project']);
        $this->assertSame('Already Register', $payload['data']['active']);
    }

    public function test_dashboard_search_returns_active_lead_with_null_project(): void
    {
        $lead = $this->createLead([
            'phone_number' => '03006792223',
            'project_id' => null,
        ]);

        $response = $this->callLeadController('search', 'POST', ['number' => '03006792223']);
        $payload = $response->getData(true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['error' => 'No Record Found'], $payload);
    }

    public function test_dashboard_search_returns_active_lead_with_missing_project(): void
    {
        $lead = $this->createLead([
            'phone_number' => '03006792224',
            'project_id' => 999999,
        ]);

        $response = $this->callLeadController('search', 'POST', ['number' => '03006792224']);
        $payload = $response->getData(true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['error' => 'No Record Found'], $payload);
    }

    public function test_dashboard_search_matches_active_secondary_mobile_number(): void
    {
        $lead = $this->createLead(['mobile_number' => '03001234567']);

        $response = $this->callLeadController('search', 'POST', ['number' => '03001234567']);
        $payload = $response->getData(true);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame($lead->id, $payload['data']['id']);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('inactiveSearchNumberProvider')]
    public function test_dashboard_search_does_not_return_inactive_lead(string $field, string $number): void
    {
        $this->createLead([$field => $number, 'is_active' => 0]);

        $response = $this->callLeadController('search', 'POST', ['number' => $number]);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['error' => 'No Record Found'], $response->getData(true));
    }

    public function test_dashboard_search_preserves_unknown_number_response(): void
    {
        $response = $this->callLeadController('search', 'POST', ['number' => '03999999999']);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(['error' => 'No Record Found'], $response->getData(true));
    }

    public static function inactiveSearchNumberProvider(): array
    {
        return [
            'primary phone' => ['phone_number', '03001111111'],
            'secondary mobile' => ['mobile_number', '03002222222'],
        ];
    }

    public function test_lead_page_js_prefers_assigned_user_ids_for_edit_modal(): void
    {
        $html = file_get_contents(resource_path('views/admin/crm/lead.blade.php'));

        $this->assertStringContainsString('data.assigned_user_ids', $html);
        $this->assertStringContainsString('trigger(\'change.select2\')', $html);
    }

    public function test_create_modal_does_not_render_project_field(): void
    {
        $html = file_get_contents(resource_path('views/admin/crm/lead.blade.php'));
        $createStart = strpos($html, '<div class="modal fade" id="modal-tambah">');
        $editStart = strpos($html, '<div class="modal fade" id="modal-edit">');
        $createModal = substr($html, $createStart, $editStart - $createStart);

        $this->assertStringContainsString('Add Customer Lead', $createModal);
        $this->assertStringContainsString('Create Lead', $createModal);
        $this->assertStringContainsString('name="form_context" value="create"', $createModal);
        $this->assertStringNotContainsString('name="projects_id"', $createModal);
        $this->assertStringNotContainsString('Project</label>', $createModal);
        $this->assertStringNotContainsString("@error('projects_id')", $createModal);
    }

    public function test_update_modal_does_not_render_project_field(): void
    {
        $html = file_get_contents(resource_path('views/admin/crm/lead.blade.php'));
        $editStart = strpos($html, '<div class="modal fade" id="modal-edit">');
        $deleteStart = strpos($html, '<div class="modal fade" id="modal-delete">');
        $editModal = substr($html, $editStart, $deleteStart - $editStart);

        $this->assertStringContainsString('Edit Customer Lead', $editModal);
        $this->assertStringContainsString('Update Lead', $editModal);
        $this->assertStringContainsString('name="form_context" value="edit"', $editModal);
        $this->assertStringContainsString('name="id"', $editModal);
        $this->assertStringNotContainsString('name="projects_id"', $editModal);
        $this->assertStringNotContainsString('Project</label>', $editModal);
        $this->assertStringNotContainsString("@error('projects_id')", $editModal);
    }

    public function test_lead_page_does_not_render_project_fields_or_project_js_in_modals(): void
    {
        $html = file_get_contents(resource_path('views/admin/crm/lead.blade.php'));

        $this->assertStringNotContainsString('name="projects_id"', $html);
        $this->assertStringNotContainsString("setVal('projects_id')", $html);
        $this->assertStringNotContainsString('find(\'[name="projects_id"]\')', $html);
    }

    public function test_discontinue_form_owns_validation_and_confirmation(): void
    {
        $blade=file_get_contents(resource_path('views/admin/crm/lead.blade.php'));
        $this->assertStringContainsString('id="lead-delete-form" novalidate data-ajax="off"',$blade);
        $this->assertStringNotContainsString('#lead-create-form,#lead-edit-form,#lead-delete-form',$blade);
        $start=strpos($blade,"deleteForm.on('submit.crmDiscontinue'");
        $this->assertNotFalse($start);
        $handler=substr($blade,$start,strpos($blade,"'.btn-edit'",$start)-$start);
        $this->assertStringContainsString('e.stopImmediatePropagation()',$handler);
        $this->assertStringNotContainsString('first_name',$handler);
        $this->assertStringContainsString('validation.showErrors($form,errors)',$handler);
        $this->assertLessThan(strpos($handler,'feedback.confirm('),strpos($handler,'validation.showErrors('));
        $this->assertLessThan(strpos($handler,'$.ajax('),strpos($handler,'if(!ok)return;'));
    }

    public function test_delete_modal_posts_to_lead_destroy_route(): void
    {
        $html = file_get_contents(resource_path('views/admin/crm/lead.blade.php'));
        $deleteStart = strpos($html, '<div class="modal fade" id="modal-delete">');
        $deleteModal = substr($html, $deleteStart);

        $this->assertStringContainsString("route('crm.lead.destroy')", $deleteModal);
        $this->assertStringNotContainsString("route('user.destroy')", $deleteModal);
        $this->assertStringContainsString('Discontinue Request', $deleteModal);
    }

    public function test_lead_page_renders_project_badge_with_valid_project(): void
    {
        $lead = $this->createLead([
            'project_id' => $this->projectId,
        ]);

        $leadRow = lead_repo::getLeadsList($this->user->id)->firstWhere('id', $lead->id);

        $this->assertSame('Alpha Town', $leadRow->project_name);

        $html = $this->renderLeadProjectBadge($leadRow);

        $this->assertStringContainsString('Alpha Town', $html);
        $this->assertStringContainsString((string) \Setting::getProjectColorClass($this->projectId), $html);
    }

    public function test_lead_page_does_not_crash_when_project_relation_is_missing(): void
    {
        $lead = $this->createLead([
            'project_id' => null,
        ]);

        $leadRow = lead_repo::getLeadsList($this->user->id)->firstWhere('id', $lead->id);

        $this->assertSame('No Project', $leadRow->project_name);

        $html = $this->renderLeadProjectBadge($leadRow);

        $this->assertStringContainsString('No Project', $html);
    }

    public function test_lead_page_does_not_crash_if_project_name_is_array(): void
    {
        $leadRow = (object) [
            'project_id' => [$this->projectId],
            'project_name' => ['Alpha Town', 'Beta Town'],
            'project' => null,
        ];

        $html = $this->renderLeadProjectBadge($leadRow);

        $this->assertStringContainsString('Alpha Town, Beta Town', $html);
        $this->assertStringNotContainsString('Array', $html);
    }

    public function test_lead_project_badge_shows_no_project_when_project_is_missing(): void
    {
        $leadRow = (object) [
            'project_id' => null,
            'project_name' => null,
            'project' => null,
        ];

        $html = $this->renderLeadProjectBadge($leadRow);

        $this->assertStringContainsString('No Project', $html);
    }

    public function test_deleting_existing_lead_marks_it_inactive_and_keeps_users(): void
    {
        $otherUser = User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $lead = $this->createLead();
        $lead->users()->sync([$this->user->id, $otherUser->id]);

        $response = $this->callLeadController('destroy', 'DELETE', ['id'=>$lead->id,'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('pending_updates',['record_id'=>$lead->id,'table_name'=>'crm_discontinue','status'=>'pending']);
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'is_active' => 1,
        ]);
        $this->assertDatabaseHas('users', ['id' => $this->user->id]);
        $this->assertDatabaseHas('users', ['id' => $otherUser->id]);
    }

    public function test_explicit_collaborators_cannot_delete_even_with_global_permission(): void
    {
        $lead=$this->createLead();
        foreach (\App\Support\Crm\LeadRecordAccess::LEVELS as $level) {
            DB::table('lead_user')->where('lead_id',$lead->id)->where('user_id',$this->user->id)
                ->update(['crm_access_level'=>$level]);
            try {
                $this->callLeadController('destroy','DELETE',['id'=>$lead->id,'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()]);
                $this->fail('Explicit collaborator was allowed to delete: '.$level);
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403,$e->getStatusCode());
            }
            $this->assertSame(1,(int)$lead->fresh()->is_active);
        }
    }

    public function test_deleting_with_invalid_id_fails_validation_gracefully(): void
    {
        try {
            $this->callLeadController('destroy', 'DELETE', ['id'=>999999,'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()]);
            $this->fail('Unknown lead accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(404,$exception->getStatusCode());
        }
        $this->assertDatabaseMissing('pending_updates',['table_name'=>'crm_discontinue']);
    }

    public function test_delete_regression_assigned_user_still_exists_after_lead_delete(): void
    {
        $assignedUser = User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $lead = $this->createLead();
        $lead->users()->sync([$assignedUser->id, $this->user->id]);

        $response = $this->callLeadController('destroy', 'DELETE', ['id'=>$lead->id,'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()]);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertDatabaseHas('users', ['id' => $assignedUser->id]);
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'is_active' => 1,
        ]);
    }

    public function test_cross_project_and_unassigned_records_cannot_be_opened_or_mutated(): void
    {
        $foreign = $this->createLead(['project_id'=>$this->otherProjectId,'phone_number'=>'03000000001','mobile_number'=>null]);
        $unassigned = $this->createLead(['phone_number'=>'03000000002','mobile_number'=>null]);
        $unassigned->users()->sync([]);
        foreach ([$foreign,$unassigned] as $lead) {
            foreach (['show'=>'POST','assign'=>'GET','update'=>'PUT','destroy'=>'DELETE'] as $action=>$method) {
                try {
                    $payload=['id'=>$lead->id];
                    if($action==='destroy')$payload+=['reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()];
                    $this->callLeadController($action,$method,$payload);
                    $this->fail('Unauthorized record accepted: '.$action);
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                    $this->assertNotSame('destroy',$action);
                    $this->assertSame(Lead::class,$e->getModel());
                } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                    $this->assertSame('destroy',$action);
                    $this->assertSame($lead->project_id==$this->otherProjectId?404:403,$e->getStatusCode());
                }
            }
            $this->assertSame(1,(int)$lead->fresh()->is_active);
        }
        $this->assertDatabaseMissing('pending_updates',['table_name'=>'crm_discontinue']);
        $response=$this->callLeadController('search','POST',['number'=>$foreign->phone_number]);
        $this->assertSame(404,$response->getStatusCode());
        $response=$this->callLeadController('search','POST',['number'=>$unassigned->phone_number]);
        $this->assertSame('Restricted lead',$response->getData(true)['data']['name']);
        $this->assertSame([],$response->getData(true)['data']['assignTo']);
    }

    public function test_foreign_project_cookie_and_spoofed_assignee_are_rejected(): void
    {
        try {
            $this->callLeadController('store','POST',$this->leadPayload(),$this->otherProjectId);
            $this->fail('Foreign project accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $foreign=User::factory()->create(['project_id'=>$this->otherProjectId,'status_id'=>1]);
        try {
            $this->callLeadController('store','POST',$this->leadPayload(['assign_id'=>[$foreign->id]]));
            $this->fail('Foreign employee accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assign_id',$e->errors());
        }
        $this->assertDatabaseCount('leads',0);
    }

    public function test_ordinary_edit_preserves_existing_collaborator(): void
    {
        $this->user->revokePermissionTo('assign lead');
        $other=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $lead=$this->createLead();
        $lead->users()->sync([$this->user->id,$other->id]);
        $response=$this->callLeadController('update','PUT',$this->leadPayload([
            'id'=>$lead->id,'phone_number'=>$lead->phone_number,'mobile_number'=>$lead->mobile_number,
        ]));
        $this->assertSame(302,$response->getStatusCode());
        $this->assertEqualsCanonicalizing([$this->user->id,$other->id],$lead->users()->pluck('users.id')->all());
    }

    public function test_legacy_api_rejects_spoofed_user_id(): void
    {
        $other=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $request=Request::create('/api/leads/summary','POST',['user_id'=>$other->id,'project_id'=>$this->projectId]);
        $request->attributes->set('verified_form_user',$this->user);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(\App\Http\Controllers\Api\LeadController::class)->leadSummary($request);
    }

    public function test_mobile_record_scope_rejects_unassigned_and_foreign_leads(): void
    {
        $own=$this->createLead(['phone_number'=>'03000000003','mobile_number'=>null]);
        $foreign=$this->createLead(['project_id'=>$this->otherProjectId,'phone_number'=>'03000000004','mobile_number'=>null]);
        $unassigned=$this->createLead(['phone_number'=>'03000000005','mobile_number'=>null]);
        $unassigned->users()->sync([]);
        $request=Request::create('/api/v1/mobile/crm/leads','GET');
        $request->setUserResolver(fn ()=>$this->user);
        $controller=app(\App\Http\Controllers\Api\V1\Mobile\MobileCrmController::class);
        $this->assertSame(200,$controller->show($request,$own)->getStatusCode());
        foreach ([$foreign,$unassigned] as $lead) {
            foreach (['show','update','history','followUp'] as $action) {
                try {
                    $controller->{$action}($request,$lead);
                    $this->fail('Unauthorized mobile record accepted: '.$action);
                } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                    $this->assertSame(Lead::class,$e->getModel());
                }
            }
        }
    }

    public function test_assigned_collaborator_can_log_without_create_lead_permission(): void
    {
        $other=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $lead=$this->createLead();
        $lead->users()->sync([$other->id,$this->user->id]);
        $this->user->revokePermissionTo('create lead');
        $response=$this->callLeadController('logUpdate','POST',[
            'lead_id'=>$lead->id,'call_status'=>2,'call_duration'=>10,'comment'=>'Test call','type'=>1,
        ]);
        $this->assertSame(302,$response->getStatusCode());
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id,'comment'=>'Test call']);
        $this->assertSame(2,(int)$lead->fresh()->follow_status);
        $this->user->revokePermissionTo('create calllog');
        try {
            $this->callLeadController('logUpdate','POST',[
                'lead_id'=>$lead->id,'call_status'=>2,'call_duration'=>10,'comment'=>'Denied','type'=>1,
            ]);
            $this->fail('Missing call-log permission accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->assertDatabaseMissing('works',['comment'=>'Denied']);
    }

    public function test_crm_source_is_required_and_profile_fields_are_persisted(): void
    {
        $response=$this->callLeadController('store','POST',$this->leadPayload(['crm_source'=>null]));
        $this->assertTrue($response->getSession()->get('errors')->has('crm_source'));
        $response=$this->callLeadController('store','POST',$this->leadPayload([
            'crm_source'=>'referral','crm_business_type'=>'digital_agency','crm_category'=>'business',
            'email'=>'customer@example.com','whatsapp_number'=>'+923001234567','city'=>'Lahore',
            'registration_number'=>'REG-001','customer_notes'=>'Requested a demo',
        ]));
        $this->assertSame(302,$response->getStatusCode());
        $this->assertDatabaseHas('leads',['crm_source'=>'referral','crm_business_type'=>'digital_agency',
            'crm_category'=>'business','email'=>'customer@example.com','city'=>'Lahore','customer_notes'=>'Requested a demo']);
    }

    public function test_catalog_deactivation_blocks_new_selection_but_preserves_existing_reference(): void
    {
        $catalog=app(\App\Support\Crm\LeadCatalog::class);
        $catalog->save(['kind'=>'source','code'=>'event','label'=>'Event','active'=>true]);
        $lead=$this->createLead(['crm_source'=>'event']);
        $catalog->save(['kind'=>'source','code'=>'event','label'=>'Event','active'=>false]);
        $this->assertFalse($catalog->all()['source']['event']['active']);
        $this->assertTrue(validator(['crm_source'=>'event'],$catalog->rules(true))->fails());
        $this->assertFalse(validator(['crm_source'=>'event'],$catalog->rules(false,$lead))->fails());
        $this->assertSame('event',$lead->fresh()->crm_source);
    }

    public function test_integrated_source_cannot_be_overwritten_or_cleared(): void
    {
        $lead=$this->createLead(['crm_source'=>'integration_meta']);
        $rules=app(\App\Support\Crm\LeadCatalog::class)->rules(false,$lead);
        $this->assertTrue(validator(['crm_source'=>'phone'],$rules)->fails());
        $this->assertTrue(validator(['crm_source'=>null],$rules)->fails());
        $this->assertFalse(validator(['city'=>'Lahore'],$rules)->fails());
        $this->assertTrue(validator(['crm_source'=>'integration_meta'],app(\App\Support\Crm\LeadCatalog::class)->rules(true))->fails());
    }

    public function test_ordinary_employee_cannot_manage_crm_catalog(): void
    {
        $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('update setting','web'));
        $request=Request::create('/admin/crm/catalog','POST',['kind'=>'source','code'=>'event','label'=>'Event','active'=>1]);
        $request->setUserResolver(fn ()=>$this->user);
        $request->cookies->set('selected_action',(string)$this->projectId);
        $this->app->instance('request',$request);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(LeadController::class)->saveCrmCatalog($request,app(\App\Support\Crm\LeadCatalog::class));
    }

    public function test_profile_migration_resumes_partial_schema_without_overwriting_email(): void
    {
        $lead=$this->createLead(['email'=>'existing@example.com']);
        Schema::table('leads',fn (Blueprint $table)=>$table->dropColumn(['whatsapp_number','city','customer_notes']));
        $migration=require database_path('migrations/2026_12_13_150000_add_crm_profile_fields_to_leads.php');
        $migration->up();
        $migration->up();
        $this->assertTrue(Schema::hasColumns('leads',\App\Support\Crm\LeadCatalog::FIELDS));
        $this->assertSame('existing@example.com',$lead->fresh()->email);
        $this->assertDatabaseCount('leads',1);
    }

    public function test_incomplete_profile_schema_returns_actionable_error_without_insert(): void
    {
        Schema::table('leads',fn (Blueprint $table)=>$table->dropColumn('customer_notes'));
        $request=Request::create('/admin/crm/lead','POST',$this->leadPayload(),[],[],['HTTP_ACCEPT'=>'application/json']);
        $request->setUserResolver(fn ()=>$this->user);
        $request->cookies->set('selected_action',(string)$this->projectId);
        $this->app->instance('request',$request);
        $response=app(LeadController::class)->store($request);
        $this->assertSame(503,$response->getStatusCode());
        $this->assertSame('CRM_SCHEMA_INCOMPLETE',$response->getData(true)['code']);
        $this->assertDatabaseCount('leads',0);
    }

    public function test_catalog_form_uses_shared_validation_before_confirmation(): void
    {
        $blade=file_get_contents(resource_path('views/admin/crm/lead.blade.php'));
        $this->assertStringContainsString('id="crm-catalog-form" novalidate',$blade);
        $this->assertStringContainsString('$.blueValidationFeedback.showErrors($catalogForm,errors)',$blade);
        $this->assertStringContainsString('Validation failed',$blade);
    }

    public function test_repeat_intake_preserves_original_identity_and_assignment(): void
    {
        $lead=$this->createLead(['first_name'=>'Test','last_name'=>'Lead','nic_number'=>'3520212345671',
            'phone_number'=>'03001234567','mobile_number'=>null,'crm_source'=>'phone']);
        $response=$this->callLeadController('store','POST',$this->leadPayload([
            'phone_number'=>'923001234567','mobile_number'=>null,'crm_source'=>'referral',
        ]));
        $this->assertFalse($response->getSession()->has('errors'));
        $this->assertDatabaseCount('leads',1);
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id,
            'comment'=>'Repeat inquiry | Source: referral']);
        $this->assertSame('phone',$lead->fresh()->crm_source);
        $this->assertSame('03001234567',$lead->fresh()->phone_number);
        $this->assertEquals([$this->user->id],$lead->users()->pluck('users.id')->all());
    }

    public function test_repeat_intake_rejects_foreign_or_unassigned_match_without_disclosure(): void
    {
        $lead=$this->createLead(['first_name'=>'Test','last_name'=>'Lead','nic_number'=>'3520212345671',
            'phone_number'=>'03001234567','project_id'=>$this->otherProjectId]);
        $response=$this->callLeadController('store','POST',$this->leadPayload(['phone_number'=>'923001234567']));
        $this->assertTrue($response->getSession()->get('errors')->has('phone_number'));
        $lead->update(['project_id'=>$this->projectId]);
        $lead->users()->sync([]);
        $response=$this->callLeadController('store','POST',$this->leadPayload(['phone_number'=>'923001234567']));
        $this->assertTrue($response->getSession()->get('errors')->has('phone_number'));
        $this->assertDatabaseCount('leads',1);
        $this->assertDatabaseCount('works',0);
    }

    public function test_ambiguous_intake_does_not_create_or_merge_records(): void
    {
        $this->createLead(['phone_number'=>'03001234567','mobile_number'=>null]);
        $this->createLead(['phone_number'=>'923001234567','mobile_number'=>null]);
        $response=$this->callLeadController('store','POST',$this->leadPayload(['phone_number'=>'3001234567']));
        $this->assertTrue($response->getSession()->get('errors')->has('phone_number'));
        $this->assertDatabaseCount('leads',2);
        $this->assertDatabaseCount('works',0);
    }

    public function test_identity_conflicts_are_attached_to_submitted_matching_fields(): void
    {
        $lead=$this->createLead(['phone_number'=>'03001234567','mobile_number'=>null,
            'email'=>'existing@example.com','whatsapp_number'=>'03009876543','nic_number'=>'3520212345672']);
        foreach ([
            ['email'=>'EXISTING@example.com'],
            ['whatsapp_number'=>'+923009876543'],
            ['nic_number'=>'35202-1234567-2'],
            ['mobile_number'=>'03001234567'],
        ] as $match) {
            $response=$this->callLeadController('store','POST',$this->leadPayload(array_merge([
                'phone_number'=>'03009999999','mobile_number'=>null,'nic_number'=>null,
            ],$match)));
            $errors=$response->getSession()->get('errors');
            $this->assertTrue($errors->has(array_key_first($match)));
            $this->assertFalse($errors->has('phone_number'));
        }
        $response=$this->callLeadController('store','POST',$this->leadPayload([
            'phone_number'=>'03009999999','mobile_number'=>null,'nic_number'=>'3520212345672',
            'email'=>'existing@example.com','whatsapp_number'=>'03009876543',
        ]));
        $errors=$response->getSession()->get('errors');
        foreach (['email','whatsapp_number','nic_number','first_name'] as $field) $this->assertTrue($errors->has($field));
        $this->assertFalse($errors->has('phone_number'));
        $this->assertDatabaseCount('leads',1);
        $this->assertDatabaseCount('works',0);
    }

    public function test_lead_editors_share_compact_grid_and_tom_select_adapter(): void
    {
        $blade=file_get_contents(resource_path('views/admin/crm/lead.blade.php'));
        $profile=file_get_contents(resource_path('views/admin/crm/profile_fields.blade.php'));
        $this->assertSame(2,substr_count($blade,'class="modal-body crm-compact-grid"'));
        $this->assertSame(4,substr_count($blade,'class="crm-compact-address"'));
        $this->assertStringContainsString('repeat(4,minmax(0,1fr))',$blade);
        $this->assertStringContainsString('financeVoucherFeedback.enhanceSelects($selects)',$blade);
        $this->assertStringContainsString('syncLeadSelects(editForm)',$blade);
        $this->assertStringContainsString('crm-compact-notes',$profile);
        $this->assertStringNotContainsString('select2-hidden-accessible',$blade);
        $this->assertSame(2,substr_count($blade,'class="crm-section-heading">Lead Information'));
        $this->assertSame(2,substr_count($blade,'class="crm-section-heading">CRM Profile'));
        $this->assertStringContainsString('select.ts-hidden-accessible',$blade);
        $this->assertSame(2,substr_count($blade,'multiple="" data-ts-removable'));
        $adapter=file_get_contents(public_path('js/finance-voucher-feedback.js'));
        $this->assertStringContainsString("element.multiple && element.hasAttribute('data-ts-removable')",$adapter);
        $this->assertStringContainsString('remove_button',$adapter);
        $this->assertStringContainsString('background:transparent!important;border:0!important',$blade);
    }

    public function test_repeat_notification_is_deduplicated_and_revoked_assignment_is_denied(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->string('type');
            $table->string('notifiable_type'); $table->unsignedBigInteger('notifiable_id');
            $table->text('data'); $table->timestamp('read_at')->nullable(); $table->timestamps();
        });
        $lead=$this->createLead();
        $work=\App\Models\Work::create(['lead_id'=>$lead->id,'user_id'=>$this->user->id,'comment'=>'Repeat inquiry','type'=>1]);
        $service=app(\App\Services\Communication\RepeatInquiryNotifications::class);
        DB::transaction(function () use ($service,$lead,$work) {
            $service->record($lead,$work);
            $service->record($lead,$work);
        });
        $this->assertDatabaseCount('notifications',1);
        $this->assertTrue(\App\Services\Communication\RepeatInquiryNotifications::mayRead($this->user,$lead));
        $lead->users()->sync([]);
        $this->assertFalse(\App\Services\Communication\RepeatInquiryNotifications::mayRead($this->user,$lead));
    }

    public function test_intake_key_replay_does_not_append_second_inquiry(): void
    {
        $payload=$this->leadPayload(['intake_key'=>(string)\Illuminate\Support\Str::uuid()]);
        $this->callLeadController('store','POST',$payload);
        $this->callLeadController('store','POST',$payload);
        $this->assertDatabaseCount('leads',1);
        $this->assertDatabaseCount('works',1);
        $this->assertDatabaseHas('works',['comment'=>'Primary owner established: employee #'.$this->user->id.' ('.$this->user->name.')']);
        $this->assertDatabaseCount('pending_updates',1);
        $payload['intake_key']=(string)\Illuminate\Support\Str::uuid();
        $this->callLeadController('store','POST',$payload);
        $this->callLeadController('store','POST',$payload);
        $this->assertDatabaseCount('works',2);
        $this->assertSame(1,DB::table('works')->where('comment','like','Primary owner established:%')->count());
        $this->assertDatabaseCount('pending_updates',2);
    }

    public function test_identity_review_is_durable_and_rejection_is_idempotent(): void
    {
        $lead=$this->createLead();
        $payload=$this->leadPayload(['phone_number'=>$lead->phone_number,'intake_key'=>(string)\Illuminate\Support\Str::uuid()]);
        $this->callLeadController('store','POST',$payload);
        $this->callLeadController('store','POST',$payload);
        $review=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->sole();
        $this->assertSame('pending',$review->status);
        $this->assertDatabaseCount('leads',1);
        $manager=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($manager);
        $manager->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        $workflow=app(\App\Support\Crm\IntakeWorkflow::class);
        $workflow->decide($manager,$this->projectId,$review->id,'reject',null,[]);
        $workflow->decide($manager,$this->projectId,$review->id,'reject',null,[]);
        $this->assertSame('rejected',$review->fresh()->status);
        $this->assertDatabaseCount('works',0);
    }

    public function test_authorized_review_links_without_repointing_original_records(): void
    {
        $a=$this->createLead(['phone_number'=>'03001234567','mobile_number'=>null]);
        $b=$this->createLead(['phone_number'=>'923001234567','mobile_number'=>null]);
        $this->callLeadController('store','POST',$this->leadPayload(['phone_number'=>'3001234567']));
        $review=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->sole();
        $manager=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($manager);
        $manager->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        $a->users()->syncWithoutDetaching([$manager->id]); $b->users()->syncWithoutDetaching([$manager->id]);
        $workflow=app(\App\Support\Crm\IntakeWorkflow::class);
        $workflow->decide($manager,$this->projectId,$review->id,'approve',$a->id,[$b->id]);
        $workflow->decide($manager,$this->projectId,$review->id,'approve',$a->id,[$b->id]);
        $this->assertSame($a->id,$workflow->root($b->id,$this->projectId));
        $this->assertDatabaseCount('leads',2);
        $this->assertDatabaseCount('works',1);
        $this->assertSame($this->user->id,\App\Models\Work::first()->user_id);
        $this->assertSame('923001234567',$b->fresh()->phone_number);
    }

    public function test_canonical_link_routes_alias_only_contact_without_granting_access(): void
    {
        $a=$this->createLead(['first_name'=>'Test','last_name'=>'Lead','phone_number'=>'03001234567','mobile_number'=>null,'email'=>'shared@example.com','nic_number'=>null]);
        $b=$this->createLead(['first_name'=>'Test','last_name'=>'Lead','phone_number'=>'03007654321','mobile_number'=>null,'email'=>'shared@example.com','nic_number'=>null]);
        $this->callLeadController('store','POST',$this->leadPayload(['email'=>'shared@example.com','nic_number'=>null,'mobile_number'=>null]));
        $review=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->sole();
        $manager=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($manager);
        $manager->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        $a->users()->syncWithoutDetaching([$manager->id]); $b->users()->syncWithoutDetaching([$manager->id]);
        $workflow=app(\App\Support\Crm\IntakeWorkflow::class);
        $workflow->decide($manager,$this->projectId,$review->id,'approve',$a->id,[$b->id]);
        $payload=$this->leadPayload(['phone_number'=>$b->phone_number,'email'=>null,'mobile_number'=>null,'nic_number'=>null]);
        $this->callLeadController('store','POST',$payload);
        $this->assertSame(2,\App\Models\Work::where('lead_id',$a->id)->count());
        $b->users()->sync([$manager->id]);
        $response=$this->callLeadController('store','POST',$payload);
        $this->assertTrue($response->getSession()->get('errors')->has('phone_number'));
        $this->assertDatabaseCount('works',2);
        $this->assertDatabaseCount('leads',2);
    }

    public function test_intake_key_reuse_with_changed_payload_is_conflict(): void
    {
        $payload=$this->leadPayload(['intake_key'=>(string)\Illuminate\Support\Str::uuid()]);
        $this->callLeadController('store','POST',$payload);
        try {
            $this->callLeadController('store','POST',array_merge($payload,['crm_source'=>'referral']));
            $this->fail('Changed replay accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409,$e->getStatusCode());
        }
        $this->assertDatabaseCount('leads',1);
        $this->assertDatabaseCount('works',1);
        $this->assertDatabaseHas('works',['comment'=>'Primary owner established: employee #'.$this->user->id.' ('.$this->user->name.')']);
    }

    public function test_cross_project_review_decision_and_self_approval_are_denied(): void
    {
        $lead=$this->createLead();
        $this->callLeadController('store','POST',$this->leadPayload(['phone_number'=>$lead->phone_number]));
        $review=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->sole();
        $workflow=app(\App\Support\Crm\IntakeWorkflow::class);
        try {
            $workflow->decide($this->user,$this->projectId,$review->id,'approve',$lead->id,[]);
            $this->fail('Ordinary reviewer decided own request.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $foreign=User::factory()->create(['project_id'=>$this->otherProjectId,'status_id'=>1]);
        $this->grantLeadAccess($foreign);
        $foreign->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        try {
            $workflow->decide($foreign,$this->otherProjectId,$review->id,'reject',null,[]);
            $this->fail('Cross-project review accepted.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(\App\Models\PendingUpdate::class,$e->getModel());
        }
        $this->assertSame('pending',$review->fresh()->status);
        $this->assertDatabaseCount('works',0);
    }

    public function test_employee_with_assignment_permissions_cannot_list_or_decide_identity_reviews(): void
    {
        $lead=$this->createLead();
        $this->callLeadController('store','POST',$this->leadPayload(['phone_number'=>$lead->phone_number]));
        $review=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->sole();
        $workflow=app(\App\Support\Crm\IntakeWorkflow::class);
        $employee=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($employee); // includes assign lead, read and update.
        $this->assertFalse($workflow->mayReview($employee,$this->projectId));
        $this->assertFalse(\App\Services\Communication\IdentityReviewNotifications::mayRead($employee,$review,'request'));
        $request=Request::create('/admin/crm/identity-reviews','GET');
        $request->cookies->set('selected_action',(string)$this->projectId);
        $request->setUserResolver(fn()=>$employee);
        $this->app->instance('request',$request);
        $this->actingAs($employee);
        try {
            app(LeadController::class)->identityReviews($request,$workflow);
            $this->fail('Employee accessed private review list.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        try {
            $workflow->decide($employee,$this->projectId,$review->id,'reject',null,[]);
            $this->fail('Employee rejected a review.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->assertSame('pending',$review->fresh()->status);
    }

    public function test_superadmin_can_record_activity_for_unassigned_lead_in_selected_project_only(): void
    {
        $lead=$this->createLead();
        $lead->users()->sync([]);
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $this->callLeadController('logUpdate','POST',[
            'lead_id'=>$lead->id,'call_status'=>2,'call_duration'=>10,'comment'=>'Admin call','type'=>1,
        ]);
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id,'comment'=>'Admin call']);
        $payload=['lead_id'=>$lead->id,'activity_type'=>'email','purpose'=>'Proposal','response'=>'Accepted',
            'activity_at'=>now()->subMinute()->toDateTimeString(),'comment'=>'Admin email','call_status'=>2,
            'next_action'=>'Call customer','follow_up'=>now()->addDay()->toDateTimeString()];
        $this->callLeadController('logUpdate','POST',$payload);
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id,'comment'=>'Admin email']);
        try {
            $this->callLeadController('logUpdate','POST',$payload,$this->otherProjectId);
            $this->fail('Admin activity crossed the selected project boundary.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(Lead::class,$e->getModel());
        }
    }

    public function test_superadmin_delegation_listing_works_with_selected_project_not_own_project(): void
    {
        $lead=$this->createLead();
        $lead->forceFill(['primary_owner_id'=>$this->user->id])->save();
        $target=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($target);
        $ids=app(\App\Support\Crm\LeadDelegation::class)->grant($this->user,$this->projectId,[
            'employee_id'=>$target->id,'scope'=>'selected','lead_ids'=>[$lead->id],
            'level'=>'observer','starts_at'=>now()->subMinute()->format('Y-m-d H:i:s'),
            'ends_at'=>now()->addHour()->format('Y-m-d H:i:s'),'request_key'=>(string)\Illuminate\Support\Str::uuid(),
        ]);
        $admin=User::factory()->create(['project_id'=>$this->otherProjectId,'status_id'=>1]);
        $this->grantLeadAccess($admin);
        $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $request=Request::create('/admin/crm/delegations','GET');
        $request->cookies->set('selected_action',(string)$this->projectId);
        $request->setUserResolver(fn()=>$admin);
        $this->app->instance('request',$request);
        $this->actingAs($admin);
        $response=app(\App\Http\Controllers\CrmDelegationController::class)->index($request);
        $data=$response->getData(true);
        $this->assertSame(200,$response->getStatusCode());
        $this->assertSame($ids[0],$data['data'][0]['id']);
        $this->assertFalse($data['data'][0]['may_revoke']); // Ownership stays unchanged.
        $request->cookies->set('selected_action',(string)$this->otherProjectId);
        $this->assertSame([],app(\App\Http\Controllers\CrmDelegationController::class)->index($request)->getData(true)['data']);
    }

    public function test_repeat_identity_accepts_different_name_split_and_optional_office_address(): void
    {
        $lead=$this->createLead(['first_name'=>'QA Customer','last_name'=>'Two','phone_number'=>'03001234567','mobile_number'=>null,'nic_number'=>null]);
        $this->callLeadController('store','POST',$this->leadPayload([
            'first_name'=>'QA','last_name'=>'Customer Two','phone_number'=>'03001234567','mobile_number'=>null,
            'nic_number'=>null,'office_address'=>null,
        ]));
        $this->assertDatabaseCount('leads',1);
        $this->assertDatabaseCount('pending_updates',0);
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id]);
        $this->callLeadController('store','POST',$this->leadPayload([
            'phone_number'=>'03112223333','mobile_number'=>null,'nic_number'=>null,'office_address'=>null,
        ]));
        $this->assertDatabaseHas('leads',['phone_number'=>'03112223333','office_address'=>null]);
    }

    public function test_dashboard_completed_activity_excludes_administrative_timeline_rows(): void
    {
        $lead=$this->createLead();
        \App\Models\Work::create(['lead_id'=>$lead->id,'user_id'=>$this->user->id,'type'=>1,'comment'=>'Lead edited']);
        \App\Models\Work::create(['lead_id'=>$lead->id,'user_id'=>$this->user->id,'type'=>1,'comment'=>'Actual customer call','call_status'=>2]);
        $request=Request::create('/admin/dashboard/crm-snapshot','GET',[
            'from'=>now()->toDateString(),'to'=>now()->toDateString(),'status'=>'completed',
        ],['selected_action'=>(string)$this->projectId]);
        $this->app->instance('request',$request);
        $this->actingAs($this->user);
        $response=app(\App\Http\Controllers\DashboardController::class)->crmSnapshot($request)->getData(true);
        $this->assertSame(1,$response['completed_followups']);
        $this->assertSame(1,$response['employee_summary'][0]['completed_followups']);
        $this->assertSame('Actual customer call',$response['rows'][0]['remarks']);
    }

    public function test_admin_ownership_transfer_preserves_old_owner_as_observer_and_records_named_audit(): void
    {
        $lead=$this->createLead();
        $lead->forceFill(['primary_owner_id'=>$this->user->id])->save();
        $target=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($target);
        $data=['target_id'=>$target->id,'expected_owner_id'=>$this->user->id,'reason'=>'New territory'];
        try {
            \App\Support\Crm\PrimaryLeadOwner::transfer($this->user,$this->projectId,$lead->id,$data);
            $this->fail('Ordinary employee transferred ownership.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        \App\Support\Crm\PrimaryLeadOwner::transfer($this->user,$this->projectId,$lead->id,$data);
        $this->assertSame((int)$target->id,(int)$lead->fresh()->primary_owner_id);
        $this->assertSame('observer',DB::table('lead_user')->where('lead_id',$lead->id)->where('user_id',$this->user->id)->value('crm_access_level'));
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'comment'=>"Primary owner transferred: {$this->user->name} (#{$this->user->id}) -> {$target->name} (#{$target->id}). Reason: New territory"]);
    }

    public function test_pending_identity_review_reuses_equivalent_contact_evidence(): void
    {
        $lead=$this->createLead(['phone_number'=>'03001234567','mobile_number'=>null,'nic_number'=>null]);
        $payload=$this->leadPayload(['phone_number'=>'03001234567','mobile_number'=>null,'nic_number'=>null,'office_address'=>null]);
        $this->callLeadController('store','POST',$payload);
        $this->callLeadController('store','POST',array_merge($payload,['phone_number'=>'923001234567','city'=>'Lahore']));
        $this->assertSame(1,\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\IntakeWorkflow::REVIEW)->count());
    }

    public function test_assignment_to_active_employee_without_lead_access_is_rejected(): void
    {
        $other=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        try {
            $this->callLeadController('store','POST',$this->leadPayload(['assign_id'=>[$this->user->id,$other->id], 'primary_owner_id'=>$this->user->id]));
            $this->fail('Ineligible employee assigned.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('assign_id',$e->errors());
        }
        $this->assertDatabaseCount('leads',0);
    }

    public function test_identity_edit_rejects_new_normalized_collision_and_preserves_record(): void
    {
        $other=$this->createLead(['phone_number'=>'03001234567','mobile_number'=>null,'email'=>'other@example.com','nic_number'=>null]);
        $lead=$this->createLead(['phone_number'=>'03007654321','mobile_number'=>null,'email'=>'own@example.com','nic_number'=>null]);
        $response=$this->callLeadController('update','PUT',$this->leadPayload([
            'id'=>$lead->id,'phone_number'=>$lead->phone_number,'mobile_number'=>null,'nic_number'=>null,
            'email'=>'OTHER@example.com',
        ]));
        $this->assertTrue($response->getSession()->get('errors')->has('email'));
        $this->assertSame('own@example.com',$lead->fresh()->email);
        $this->assertSame('other@example.com',$other->fresh()->email);
        $this->assertDatabaseCount('works',0);
    }

    public function test_customer_directory_groups_only_authorized_linked_records_and_searches_alias(): void
    {
        $a=$this->createLead(['first_name'=>'Canonical','phone_number'=>'03001234567','mobile_number'=>null]);
        $b=$this->createLead(['first_name'=>'Alias','phone_number'=>'03007654321','mobile_number'=>null]);
        \App\Models\PendingUpdate::create(['table_name'=>\App\Support\Crm\IntakeWorkflow::LINK,'record_id'=>$b->id,
            'status'=>'approved','submitted_by'=>$this->user->id,'approved_by'=>$this->user->id,
            'old_values'=>[],'new_values'=>['project_id'=>$this->projectId,'target_id'=>$a->id]]);
        $service=app(\App\Support\Crm\CustomerProfile::class);
        $result=$service->directory($this->user,$this->projectId,['q'=>'+923007654321']);
        $this->assertSame(1,$result['total']);$this->assertSame($a->id,$result['rows'][0]['id']);
        $this->assertSame(2,$service->profile($this->user,$this->projectId,$a->id,'leads',1)['total']);
        $b->users()->sync([]);
        $this->assertSame(0,$service->directory($this->user,$this->projectId,['q'=>'+923007654321'])['total']);
        $this->assertSame(1,$service->profile($this->user,$this->projectId,$a->id,'leads',1)['total']);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $service->profile($this->user,$this->projectId,$b->id,'overview',1);
    }

    public function test_customer_directory_choices_and_exact_selection_respect_assignment(): void
    {
        $a=$this->createLead(['first_name'=>'Alpha','last_name'=>'Customer','phone_number'=>'03001110001','mobile_number'=>'03111110001','nic_number'=>'3520212345601']);
        $b=$this->createLead(['first_name'=>'Alphabet','last_name'=>'Customer','phone_number'=>'03001110002','mobile_number'=>'03111110002','nic_number'=>'3520212345602']);
        $hidden=$this->createLead(['first_name'=>'Hidden','last_name'=>'Customer','phone_number'=>'03001110003','mobile_number'=>'03111110003','nic_number'=>'3520212345603']);
        $hidden->users()->sync([]);
        $service=app(\App\Support\Crm\CustomerProfile::class);
        $options=$service->directory($this->user,$this->projectId,['choice'=>1]);
        $this->assertEqualsCanonicalizing(['Alpha Customer','Alphabet Customer'],$options['values']);
        $this->assertFalse($options['more']);
        $this->assertSame(['Alphabet Customer'],$service->directory($this->user,$this->projectId,['choice'=>1,'choice_search'=>'alphabet'])['values']);
        $include=$service->directory($this->user,$this->projectId,['filters'=>[1=>['exclude'=>false,'values'=>['Alpha Customer']]]]);
        $this->assertSame([$a->id],array_column($include['rows'],'id'));
        $exclude=$service->directory($this->user,$this->projectId,['filters'=>[1=>['exclude'=>true,'values'=>['Alpha Customer']]]]);
        $this->assertSame([$b->id],array_column($exclude['rows'],'id'));
        $this->assertSame(0,$service->directory($this->user,$this->projectId,['filters'=>[1=>['exclude'=>false,'values'=>[]]]])['total']);
        $this->assertSame(2,$service->directory($this->user,$this->projectId,['filters'=>[1=>['exclude'=>true,'values'=>[]]]])['total']);
    }

    public function test_opportunity_fields_validate_and_preserve_legacy_identity(): void
    {
        $catalog=app(\App\Support\Crm\LeadCatalog::class);
        $catalog->save(['kind'=>'product','code'=>'demo','label'=>'Demo','active'=>true]);
        $catalog->save(['kind'=>'campaign','code'=>'winter','label'=>'Winter','active'=>true]);
        $payload=$this->leadPayload(['crm_product'=>'demo','crm_campaign'=>'winter','crm_priority'=>'high','crm_expected_value'=>'1234.5678']);
        $response=$this->callLeadController('store','POST',$payload);
        $this->assertFalse($response->getSession()->has('errors'));
        $lead=Lead::sole();
        $this->assertSame('demo',$lead->crm_product);
        $this->assertSame('winter',$lead->crm_campaign);
        $this->assertSame('high',$lead->crm_priority);
        $this->assertSame('1234.5678',(string)$lead->crm_expected_value);
        $this->assertSame($this->user->id,(int)$lead->create_by);
        $invalid=$this->callLeadController('update','PUT',array_merge($payload,['id'=>$lead->id,'crm_expected_value'=>'-1','crm_priority'=>'invalid']));
        $this->assertTrue($invalid->getSession()->get('errors')->has('crm_expected_value'));
        $this->assertTrue($invalid->getSession()->get('errors')->has('crm_priority'));
        $this->assertSame('high',$lead->fresh()->crm_priority);
    }

    public function test_status_change_records_actual_previous_status_and_actor(): void
    {
        $lead=$this->createLead(['follow_status'=>6]);
        $payload=['lead_id'=>$lead->id,'call_status'=>2,'call_duration'=>10,'comment'=>'Actual call','type'=>1];
        $this->callLeadController('logUpdate','POST',$payload);
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id,'comment'=>'Status changed: New Lead -> Interested']);
        $this->assertSame(2,(int)$lead->fresh()->follow_status);
        $this->callLeadController('logUpdate','POST',$payload);
        $this->assertSame(1,\App\Models\Work::where('lead_id',$lead->id)->where('comment','like','Status changed:%')->count());
        try {
            $this->callLeadController('logUpdate','POST',array_merge($payload,['call_status'=>99]));
            $this->fail('Invalid status accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('call_status',$e->errors());
        }
        $this->assertSame(2,(int)$lead->fresh()->follow_status);
    }

    public function test_opportunity_migration_adds_nullable_fields_without_overwriting_existing_data(): void
    {
        $lead=$this->createLead(['crm_product'=>'existing']);
        Schema::table('leads',fn(Blueprint $table)=>$table->dropColumn(['crm_campaign','crm_priority','crm_expected_value']));
        $migration=require database_path('migrations/2026_12_13_160000_add_crm_opportunity_fields_to_leads.php');
        $migration->up();$migration->up();
        $this->assertTrue(Schema::hasColumns('leads',['crm_product','crm_campaign','crm_priority','crm_expected_value']));
        $this->assertSame('existing',$lead->fresh()->crm_product);
        $this->assertNull($lead->fresh()->crm_expected_value);
    }

    public function test_structured_activity_requires_next_action_and_preserves_actor(): void
    {
        $lead=$this->createLead(['follow_status'=>6]);
        $payload=['lead_id'=>$lead->id,'activity_type'=>'email','purpose'=>'Proposal','response'=>'Interested',
            'activity_at'=>now()->subMinute()->toDateTimeString(),'comment'=>'Sent proposal','call_status'=>2];
        try {
            $this->callLeadController('logUpdate','POST',$payload);
            $this->fail('Missing next action accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('next_action',$e->errors());
        }
        $this->assertDatabaseCount('works',0);
        $payload+=['next_action'=>'Call customer','follow_up'=>now()->addDay()->toDateTimeString()];
        $this->callLeadController('logUpdate','POST',$payload);
        $this->assertDatabaseHas('works',['lead_id'=>$lead->id,'user_id'=>$this->user->id,'activity_type'=>'email','next_action'=>'Call customer']);
        $this->assertSame(2,(int)$lead->fresh()->follow_status);
        $this->assertSame(0,app(\App\Support\Crm\CustomerProfile::class)->profile($this->user,$this->projectId,$lead->id,'calls',1)['total']);
        $lead->users()->sync([]);
        try {
            $this->callLeadController('logUpdate','POST',$payload);
            $this->fail('Revoked assignment accepted.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame(Lead::class,$e->getModel());
        }
    }

    public function test_pipeline_approval_notifications_are_scoped_and_deduplicated(): void
    {
        config()->set('broadcasting.default','null');
        Schema::create('notifications',function(Blueprint $table){
            $table->uuid('id')->primary();$table->string('type');$table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');$table->text('data');$table->timestamp('read_at')->nullable();$table->timestamps();
        });
        $lead=$this->createLead();
        $manager=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($manager);
        $manager->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $outsider=User::factory()->create(['project_id'=>$this->otherProjectId,'status_id'=>1]);
        $this->grantLeadAccess($outsider);
        $outsider->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        $service=app(\App\Support\Crm\SalesPipeline::class);
        $data=['stage'=>'closed_won','version'=>0,'value'=>'100.0000','probability'=>100,'closing_date'=>now()->addDay()->toDateString(),
            'reason'=>'Accepted','request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $this->assertSame('pending',$service->transition($this->user,$this->projectId,$lead->id,$data)['status']);
        $service->transition($this->user,$this->projectId,$lead->id,$data);
        $this->assertDatabaseCount('notifications',1);
        $this->assertDatabaseHas('notifications',['notifiable_id'=>$manager->id]);
        $inbox=app(\App\Services\Communication\NotificationInbox::class);
        $this->assertSame(1,$inbox->unreadCount($manager,$this->projectId));
        $pending=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\SalesPipeline::REQUEST)->sole();
        $service->decide($manager,$this->projectId,$lead->id,$pending->id,'reject');
        $service->decide($manager,$this->projectId,$lead->id,$pending->id,'reject');
        $this->assertDatabaseCount('notifications',2);
        $this->assertSame(1,$inbox->unreadCount($this->user,$this->projectId));
        $data['request_key']=(string)\Illuminate\Support\Str::uuid();
        $service->transition($this->user,$this->projectId,$lead->id,$data);
        $pending=\App\Models\PendingUpdate::where('table_name',\App\Support\Crm\SalesPipeline::REQUEST)->where('status','pending')->sole();
        $service->decide($manager,$this->projectId,$lead->id,$pending->id,'approve');
        $service->decide($manager,$this->projectId,$lead->id,$pending->id,'approve');
        $this->assertDatabaseCount('notifications',4);
        $this->assertDatabaseCount('works',1);
        $this->assertSame(2,$inbox->unreadCount($this->user,$this->projectId));
        $lead->users()->sync([]);
        $this->assertSame(0,$inbox->unreadCount($this->user,$this->projectId));
    }

    public function test_crm_dashboard_counts_match_scoped_drilldown(): void
    {
        $lead=$this->createLead(['crm_source'=>'phone','follow_status'=>6]);
        $lead->forceFill(['crm_stage'=>'closed_won'])->save();
        $this->createLead(['phone_number'=>'03001119999','mobile_number'=>'03111119999','nic_number'=>'3520212345699','project_id'=>$this->otherProjectId]);
        $service=app(\App\Support\Crm\CrmDashboard::class);
        $result=$service->data($this->user,$this->projectId,['metric'=>'won','source'=>'phone']);
        $this->assertSame(1,$result['counts']['all']);
        $this->assertSame(1,$result['counts']['won']);
        $this->assertSame(1,$result['total']);
        $this->assertSame($lead->id,$result['rows'][0]['id']);
        $this->assertSame(0,$result['counts']['unscheduled']);
        $choices=$service->data($this->user,$this->projectId,['choice'=>'name']);
        $this->assertSame(['Existing Lead'],$choices['values']);
        $filtered=$service->data($this->user,$this->projectId,['filters'=>json_encode(['name'=>['exclude'=>false,'values'=>['Existing Lead']]]),'sort'=>'name']);
        $this->assertSame(1,$filtered['counts']['all']);
        $this->assertSame($filtered['counts']['all'],$filtered['total']);
        $empty=$service->data($this->user,$this->projectId,['filters'=>json_encode(['name'=>['exclude'=>false,'values'=>[]]])]);
        $this->assertSame(0,$empty['total']);
        $this->assertNull($result['counts']['recovery']);
        $this->assertSame(0,$service->data($this->user,$this->projectId,['from'=>'2000-01-01','to'=>'2000-01-02'])['total']);
        $lead->users()->sync([]);
        $this->assertSame(0,$service->data($this->user,$this->projectId,[])['total']);
    }

    public function test_crm_dashboard_distinguishes_same_day_past_due_and_future_followups(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-22 08:08:00','Asia/Karachi'));
        $past=$this->createLead(['follow_status'=>3,'follow_up'=>'2026-12-22 08:05:00']);
        $future=$this->createLead(['phone_number'=>'03001234567','mobile_number'=>'03111119999','nic_number'=>'3520212345699',
            'follow_status'=>3,'follow_up'=>'2026-12-22 09:00:00']);
        $service=app(\App\Support\Crm\CrmDashboard::class);
        $overdue=$service->data($this->user,$this->projectId,['metric'=>'overdue']);
        $this->assertSame(1,$overdue['counts']['overdue']);
        $this->assertSame(1,$overdue['counts']['due']);
        $this->assertSame([$past->id],array_column($overdue['rows'],'id'));
        $this->assertSame([$future->id],array_column($service->data($this->user,$this->projectId,['metric'=>'due'])['rows'],'id'));
    }

    public function test_new_lead_notifies_owner_collaborator_and_monitor_once(): void
    {
        config()->set('broadcasting.default','null');
        Schema::create('notifications',function(Blueprint $table){
            $table->uuid('id')->primary();$table->string('type');$table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');$table->text('data');$table->timestamp('read_at')->nullable();$table->timestamps();
        });
        $owner=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $collaborator=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $monitor=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $foreign=User::factory()->create(['project_id'=>$this->otherProjectId,'status_id'=>1]);
        foreach([$owner,$collaborator,$monitor,$foreign] as $user)$this->grantLeadAccess($user);
        $payload=$this->leadPayload(['assign_id'=>[$owner->id,$collaborator->id],
            'primary_owner_id'=>$owner->id,'follow_id'=>$monitor->id,'intake_key'=>(string)\Illuminate\Support\Str::uuid()]);
        $response=$this->callLeadController('store','POST',$payload);
        $this->assertFalse($response->getSession()->has('errors'));
        $lead=Lead::sole();
        $this->assertDatabaseCount('notifications',3);
        $inbox=app(\App\Services\Communication\NotificationInbox::class);
        foreach([$owner,$collaborator,$monitor] as $user)$this->assertSame(1,$inbox->unreadCount($user,$this->projectId));
        $this->assertFalse($lead->users()->where('users.id',$monitor->id)->exists());
        $this->assertDatabaseMissing('notifications',['notifiable_id'=>$foreign->id]);
        app(\App\Services\Communication\LeadApprovalNotifications::class)->created($lead,$this->user,true);
        $this->assertDatabaseCount('notifications',3);
        $lead->users()->detach($collaborator->id);
        $this->assertSame(0,$inbox->unreadCount($collaborator,$this->projectId));
        $lead->forceFill(['follow_id'=>$this->user->id])->save();
        $this->assertSame(0,$inbox->unreadCount($monitor,$this->projectId));
    }

    public function test_primary_owner_is_distinct_and_cannot_be_removed_by_assignment(): void
    {
        $lead=$this->createLead();
        \App\Support\Crm\PrimaryLeadOwner::establish($lead,$this->user,$this->user->id);
        $this->assertSame($this->user->id,(int)$lead->fresh()->primary_owner_id);
        $this->assertSame($this->user->id,(int)$lead->fresh()->create_by);
        $this->assertFalse(\App\Support\Crm\PrimaryLeadOwner::describe($lead->fresh())['review_required']);
        \App\Support\Crm\PrimaryLeadOwner::establish($lead->fresh(),$this->user,$this->user->id);
        $this->assertDatabaseCount('works',1);
        $this->expectException(ValidationException::class);
        \App\Support\Crm\PrimaryLeadOwner::preserve($lead->fresh(),[]);
    }

    public function test_pipeline_transition_is_scoped_and_idempotent(): void
    {
        $lead=$this->createLead();
        $service=app(\App\Support\Crm\SalesPipeline::class);
        $data=['stage'=>'qualified','version'=>0,'value'=>'150.0000','probability'=>50,
            'closing_date'=>now()->addDay()->toDateString(),'request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $this->assertSame('approved',$service->transition($this->user,$this->projectId,$lead->id,$data)['status']);
        $this->assertSame('approved',$service->transition($this->user,$this->projectId,$lead->id,$data)['status']);
        $this->assertSame(1,(int)$lead->fresh()->crm_pipeline_version);
        $this->assertDatabaseCount('works',1);
        try {
            $service->transition($this->user,$this->projectId,$lead->id,array_replace($data,['request_key'=>(string)\Illuminate\Support\Str::uuid()]));
            $this->fail('Stale transition accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409,$e->getStatusCode());
        }
        $lead->users()->sync([]);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $service->transition($this->user,$this->projectId,$lead->id,$data);
    }

    public function test_customer_profile_history_and_module_permissions(): void
    {
        $lead=$this->createLead();
        \App\Models\Work::create(['lead_id'=>$lead->id,'user_id'=>$this->user->id,'comment'=>'Actual inquiry','type'=>1]);
        $service=app(\App\Support\Crm\CustomerProfile::class);
        $history=$service->profile($this->user,$this->projectId,$lead->id,'timeline',1);
        $this->assertSame(1,$history['total']);
        $this->assertSame('Actual inquiry',$history['rows'][0]['comment']);
        $this->assertSame('restricted',$service->profile($this->user,$this->projectId,$lead->id,'purchases',1)['state']);
        $this->assertSame('not_integrated',$service->profile($this->user,$this->projectId,$lead->id,'tickets',1)['state']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->profile($this->user,$this->otherProjectId,$lead->id,'overview',1);
    }

    public function test_typed_access_request_replay_and_transfer_are_explicit(): void
    {
        $lead=$this->createLead();
        $lead->forceFill(['primary_owner_id'=>$this->user->id])->save();
        $target=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($target);
        $role=\Spatie\Permission\Models\Role::findOrCreate('admin','web');
        $this->user->assignRole($role);
        $service=app(\App\Support\Crm\LeadAccessRequest::class);
        $data=['request_type'=>'transfer','reason'=>'Authorized test transfer','request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $pending=$service->submit($target,$this->projectId,$lead->id,$data);
        $this->assertSame($pending->id,$service->submit($target,$this->projectId,$lead->id,$data)->id);
        $this->assertSame((int)$this->user->id,(int)$lead->fresh()->primary_owner_id);
        $service->decide($this->user,$this->projectId,$pending->id,'approved',['decision_reason'=>'Approved test transfer']);
        $this->assertSame((int)$target->id,(int)$lead->fresh()->primary_owner_id);
        $this->assertSame('observer',\App\Support\Crm\LeadRecordAccess::level($this->user,$lead->fresh()));
        $service->decide($this->user,$this->projectId,$pending->id,'approved',['decision_reason'=>'Approved test transfer']);
        $this->assertSame(1,\App\Models\Work::where('lead_id',$lead->id)->where('comment','like','CRM access request #'.$pending->id.' approved%')->count());
    }

    public function test_temporary_delegation_does_not_change_owner_or_assignment(): void
    {
        $lead=$this->createLead();
        $lead->forceFill(['primary_owner_id'=>$this->user->id])->save();
        $target=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($target);
        $service=app(\App\Support\Crm\LeadDelegation::class);
        $data=['employee_id'=>$target->id,'scope'=>'selected','lead_ids'=>[$lead->id],
            'level'=>'observer','starts_at'=>now()->subMinute()->format('Y-m-d H:i:s'),
            'ends_at'=>now()->addHour()->format('Y-m-d H:i:s'),'request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $ids=$service->grant($this->user,$this->projectId,$data);
        $this->assertSame($ids,$service->grant($this->user,$this->projectId,$data));
        $this->assertTrue(\App\Support\Crm\LeadRecordAccess::allows($target,$lead,'view'));
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($target,$lead,'update'));
        $this->assertFalse($lead->users()->where('users.id',$target->id)->exists());
        $this->assertSame((int)$this->user->id,(int)$lead->fresh()->primary_owner_id);
        $service->revoke($this->user,$this->projectId,$ids[0]);
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($target,$lead,'view'));
    }

    public function test_discontinue_missing_required_fields_and_bulk_unauthorized_are_atomic(): void
    {
        $lead=$this->createLead();
        try {
            $this->callLeadController('destroy','DELETE',['id'=>$lead->id]);
            $this->fail('Missing discontinue fields accepted.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach(['reason','remarks','request_key'] as $field)$this->assertArrayHasKey($field,$e->errors());
        }
        $other=$this->createLead(['phone_number'=>'03000000009','mobile_number'=>null]);
        $other->users()->sync([]);
        try {
            $this->callLeadController('destroy','DELETE',['lead_ids'=>[$lead->id,$other->id],'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()]);
            $this->fail('Unauthorized bulk request accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->assertDatabaseMissing('pending_updates',['table_name'=>'crm_discontinue']);
        $this->assertSame(1,(int)$lead->fresh()->is_active);
        $this->assertSame(1,(int)$other->fresh()->is_active);
    }

    public function test_discontinue_directory_marks_pending_without_removing_follow_status(): void
    {
        $lead=$this->createLead();
        $ids=app(\App\Support\Crm\LeadDiscontinue::class)->submit($this->user,$this->projectId,[
            'lead_ids'=>[$lead->id],'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()
        ]);
        $response=$this->callLeadController('index','GET',['lead_rows'=>1,'filter'=>'all']);
        $html=$response->getData(true)['html'];
        $this->assertStringContainsString('Pending Discontinue Approval',$html);
        $this->assertStringContainsString('Request #'.$ids[0],$html);
        $this->assertStringNotContainsString('btn-danger btn-delete',$html);
        $this->assertSame(1,(int)$lead->fresh()->is_active);
    }

    public function test_superadmin_can_decide_own_discontinue_but_other_roles_cannot(): void
    {
        $lead=$this->createLead();
        $lead->forceFill(['primary_owner_id'=>$this->user->id])->save();
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        $service=app(\App\Support\Crm\LeadDiscontinue::class);
        $ids=$service->submit($this->user,$this->projectId,[
            'lead_ids'=>[$lead->id],'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()
        ]);
        $row=\App\Models\PendingUpdate::findOrFail($ids[0]);
        $this->assertFalse(\App\Support\Crm\LeadDiscontinue::mayDecide($this->user,$row,$lead));
        try {
            $service->decide($this->user,$this->projectId,$row->id,'approved',['decision_reason'=>'Test decision']);
            $this->fail('Ordinary admin self approval accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $this->assertTrue(\App\Support\Crm\LeadDiscontinue::mayDecide($this->user,$row,$lead));
        $this->assertTrue(\App\Services\Communication\LeadDiscontinueNotifications::mayRead($this->user,$row,$lead,'request'));
        $service->decide($this->user,$this->projectId,$row->id,'approved',['decision_reason'=>'Super admin decision']);
        $this->assertSame(0,(int)$lead->fresh()->is_active);
        $this->assertSame((int)$this->user->id,(int)$row->fresh()->approved_by);
        $this->assertTrue(\App\Services\Communication\LeadDiscontinueNotifications::mayRead($this->user,$row->fresh(),$lead->fresh(),'approved'));
    }

    public function test_discontinue_approval_and_reopen_preserve_assignments(): void
    {
        $lead=$this->createLead();
        $lead->forceFill(['primary_owner_id'=>$this->user->id])->save();
        $manager=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($manager);
        $manager->assignRole(\Spatie\Permission\Models\Role::findOrCreate('admin','web'));
        $service=app(\App\Support\Crm\LeadDiscontinue::class);
        $data=['lead_ids'=>[$lead->id],'reason'=>'Test reason','remarks'=>'Test remarks','request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $ids=$service->submit($this->user,$this->projectId,$data);
        $this->assertSame($ids,$service->submit($this->user,$this->projectId,$data));
        $this->assertSame(1,(int)$lead->fresh()->is_active);
        $service->decide($manager,$this->projectId,$ids[0],'approved',['decision_reason'=>'Approved test']);
        $this->assertSame(0,(int)$lead->fresh()->is_active);
        $service->decide($manager,$this->projectId,$ids[0],'approved',['decision_reason'=>'Approved test']);
        $service->reopen($manager,$this->projectId,$lead->id,['reason'=>'Reopen test']);
        $this->assertSame(1,(int)$lead->fresh()->is_active);
        $this->assertSame((int)$this->user->id,(int)$lead->fresh()->primary_owner_id);
        $this->assertTrue($lead->users()->where('users.id',$this->user->id)->exists());
    }

    public function test_observation_revoke_prompt_stays_inside_bootstrap_focus_boundary(): void
    {
        $script=file_get_contents(resource_path('views/admin/crm/observation_script.blade.php'));
        $helper=file_get_contents(public_path('js/blue-ui-feedback.js'));
        $this->assertStringContainsString('$.blueUiFeedback.prompt({',$script);
        $this->assertStringContainsString('target:$modal[0],focusCancel:false',$script);
        $this->assertStringContainsString("target:options.target||'body'",$helper);
        $this->assertStringContainsString('submit:v=>$.ajax(',$script);
        $this->assertStringContainsString("if(r===null)return;",$script);
    }

    public function test_manager_observation_is_read_only_and_revocable(): void
    {
        $lead=$this->createLead();
        $target=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($target);
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $service=app(\App\Support\Crm\ManagerObservation::class);
        $data=['employee_id'=>$target->id,'employees'=>[$this->user->id],'reason'=>'Test observation','request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $row=$service->grant($this->user,$this->projectId,$data);
        $this->assertSame($row->id,$service->grant($this->user,$this->projectId,$data)->id);
        $this->assertTrue(\App\Support\Crm\LeadRecordAccess::allows($target,$lead,'view'));
        foreach(['update','delete','share','pipeline','conversation','proposal','follow_up'] as $op)
            $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($target,$lead,$op));
        $this->assertTrue(Lead::whereKey($lead->id)->crmAccessible((int)$target->id)->exists());
        $this->assertFalse($lead->users()->where('users.id',$target->id)->exists());
        $service->revoke($this->user,$this->projectId,$row->id,['reason'=>'Test revocation']);
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($target,$lead,'view'));
        $this->assertFalse(Lead::whereKey($lead->id)->crmAccessible((int)$target->id)->exists());
    }

    public function test_distribution_skips_inactive_members_and_preserves_project_scope(): void
    {
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $member=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($member);
        $service=app(\App\Support\Crm\LeadDistribution::class);
        $input=['name'=>'Website rotation','mode'=>'percentage','platform'=>'website',
            'starts_at'=>now()->subMinute()->toDateTimeString(),'members'=>[['employee_id'=>$member->id,'weight'=>100]],
            'fallback_id'=>$this->user->id,'request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $row=$service->save($this->user,$this->projectId,$input);
        $this->assertSame($row->id,$service->save($this->user,$this->projectId,$input)->id);
        $connector=['kind'=>'website','owner_id'=>$this->user->id];
        \Illuminate\Support\Facades\DB::transaction(function()use($service,$connector,$member,$row){
            app(\App\Support\Crm\IntakeWorkflow::class)->lock();
            [$owner,$rule]=$service->select($this->user,$this->projectId,$connector,[]);
            $this->assertSame((int)$member->id,(int)$owner->id);
            $this->assertSame($row->id,$rule);
        });
        $member->forceFill(['status_id'=>0])->save();
        \Illuminate\Support\Facades\DB::transaction(function()use($service,$connector){
            app(\App\Support\Crm\IntakeWorkflow::class)->lock();
            [$owner,,$reason]=$service->select($this->user,$this->projectId,$connector,[]);
            $this->assertSame((int)$this->user->id,(int)$owner->id);
            $this->assertSame('rule_fallback',$reason);
        });
        $service->revoke($this->user,$this->projectId,$row->id);
        \Illuminate\Support\Facades\DB::transaction(function()use($service,$connector){
            app(\App\Support\Crm\IntakeWorkflow::class)->lock();
            [,$rule,$reason]=$service->select($this->user,$this->projectId,$connector,[]);
            $this->assertNull($rule);
            $this->assertSame('connector_fallback',$reason);
        });
    }

    public function test_skill_distribution_filters_members_and_records_context(): void
    {
        $this->user->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $skilled=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $other=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $this->grantLeadAccess($skilled);$this->grantLeadAccess($other);
        $service=app(\App\Support\Crm\LeadDistribution::class);
        $input=['name'=>'Skilled website','mode'=>'combined','platform'=>'website',
            'starts_at'=>now()->subMinute()->toDateTimeString(),'service_category'=>'Property sales',
            'required_skills'=>'sales,urdu','skill_fallback'=>'hold',
            'members'=>[['employee_id'=>$other->id,'weight'=>90,'skills'=>'sales'],
                ['employee_id'=>$skilled->id,'weight'=>10,'skills'=>'sales,urdu']],
            'request_key'=>(string)\Illuminate\Support\Str::uuid()];
        $row=$service->save($this->user,$this->projectId,$input);
        $connector=['kind'=>'website','owner_id'=>$this->user->id];
        \Illuminate\Support\Facades\DB::transaction(function()use($service,$connector,$skilled,$row){
            app(\App\Support\Crm\IntakeWorkflow::class)->lock();
            [$owner,$rule,$reason,$context]=$service->select($this->user,$this->projectId,$connector,[]);
            $this->assertSame((int)$skilled->id,(int)$owner->id);
            $this->assertSame($row->id,$rule);
            $this->assertSame('skill_combined',$reason);
            $this->assertSame(['sales','urdu'],$context['required_skills']);
            $this->assertSame('Property sales',$context['service_category']);
        });
        $skilled->forceFill(['status_id'=>0])->save();
        try {
            \Illuminate\Support\Facades\DB::transaction(function()use($service,$connector){
                app(\App\Support\Crm\IntakeWorkflow::class)->lock();
                $service->select($this->user,$this->projectId,$connector,[]);
            });
            $this->fail('Unskilled owner must not be selected when hold is configured.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(409,$e->getStatusCode());
        }
    }

    public function test_sla_assignment_response_and_scheduler_deduplication(): void
    {
        config()->set('broadcasting.default','null');
        config()->set('crm_sla.enabled',true);
        config()->set('crm_sla.projects',[$this->projectId=>['timezone'=>'UTC','days'=>[1,2,3,4,5,6,7],
            'opens'=>'00:00','closes'=>'23:59','response_minutes'=>60,'warning_minutes'=>15]]);
        Schema::create('notifications',function(Blueprint $table){
            $table->uuid('id')->primary();$table->string('type');$table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');$table->text('data');$table->timestamp('read_at')->nullable();$table->timestamps();
        });
        $this->travelTo(\Carbon\Carbon::parse('2026-12-14 10:00:00 UTC'));
        try{
            $lead=$this->createLead();
            $sla=app(\App\Support\Crm\LeadSla::class);
            DB::transaction(function()use($lead){
                \App\Support\Crm\PrimaryLeadOwner::establish($lead,$this->user,$this->user->id,false);
            });
            $row=\App\Models\PendingUpdate::where('table_name',$sla::TYPE)->sole();
            $this->assertSame('awaiting_response',$row->new_values['state']);
            $this->assertSame(0,$sla->scan());
            $this->travel(45)->minutes();
            $this->assertSame(1,$sla->scan());
            $this->assertSame(0,$sla->scan());
            $this->travel(16)->minutes();
            $this->assertSame(1,$sla->scan());
            $this->assertSame(0,$sla->scan());
            $this->assertDatabaseCount('notifications',2);
            $this->assertSame(2,app(\App\Services\Communication\NotificationInbox::class)->unreadCount($this->user,$this->projectId));
            $work=\App\Models\Work::create(['lead_id'=>$lead->id,'user_id'=>$this->user->id,'type'=>1,
                'activity_type'=>'call','purpose'=>'Discuss service','response'=>'Customer replied','comment'=>'Discussed request',
                'call_status'=>2,'call_duration'=>0,'activity_at'=>now()]);
            DB::transaction(fn()=>$sla->respond($lead,$this->user,$work));
            $this->assertSame('breached',$row->fresh()->new_values['state']);
            $work->update(['call_duration'=>30]);
            DB::transaction(fn()=>$sla->respond($lead,$this->user,$work));
            $this->assertSame('responded_late',$row->fresh()->new_values['state']);
            $this->assertSame(0,$sla->scan());
        }finally{$this->travelBack();}
    }

    private function crmWhatsAppFixture(): Lead
    {
        (require database_path('migrations/2026_12_09_171000_create_whatsapp_outbox_table.php'))->up();
        (require database_path('migrations/2026_12_09_190000_create_whatsapp_consent_events_table.php'))->up();
        config(['communication.whatsapp.enabled'=>true,'communication.whatsapp.mode'=>'api',
            'communication.whatsapp.api_enabled'=>true,'communication.whatsapp.api_delivery_enabled'=>true,
            'communication.whatsapp.crm_sandbox_enabled'=>true,'communication.whatsapp.crm_template_approved'=>true,
            'communication.whatsapp.project_overrides'=>json_encode([(string)$this->projectId=>['allow_api'=>true]]),
            'communication.whatsapp.sandbox_recipients'=>'["+923111111111"]',
            'communication.whatsapp.api'=>['business_account_id'=>'123','phone_number_id'=>'456','graph_version'=>'v23.0',
                'access_token'=>'fixture-token','app_secret'=>'fixture-secret','webhook_verify_token'=>'fixture-verify'],
            'cache.default'=>'array']);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $lead=$this->createLead(['mobile_number'=>'03111111111']);
        app(\App\Services\Communication\WhatsAppService::class)->recordConsent($this->projectId,$lead->id,$this->user->id,true,'fixture-opt-in','+923111111111');
        return $lead;
    }

    public function test_crm_whatsapp_preparation_and_fake_delivery_are_idempotent(): void
    {
        $lead=$this->crmWhatsAppFixture();
        $service=app(\App\Services\Communication\CrmWhatsAppIntents::class);
        $key=(string)\Illuminate\Support\Str::uuid();
        $id=$service->prepare($this->projectId,$lead->id,$this->user->id,$key);
        $this->assertSame($id,$service->prepare($this->projectId,$lead->id,$this->user->id,$key));
        $this->assertDatabaseCount('whatsapp_outbox',1);
        $this->assertDatabaseHas('whatsapp_outbox',['id'=>$id,'status'=>'prepared','attempts'=>0]);
        \Illuminate\Support\Facades\Http::fake(['https://graph.facebook.com/*'=>\Illuminate\Support\Facades\Http::response(['messages'=>[['id'=>'wamid.crm-fixture']]],200)]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release($this->projectId,$id,$this->user->id);
        $delivery=app(\App\Services\Communication\WhatsAppCloudDelivery::class);
        $delivery->deliver($this->projectId,$id);
        $delivery->deliver($this->projectId,$id);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(fn($r)=>str_ends_with($r->url(),'/messages')&&$r['template']['name']==='crm_follow_up');
        $this->assertDatabaseHas('whatsapp_outbox',['id'=>$id,'status'=>'accepted','attempts'=>1,'provider_message_id'=>'wamid.crm-fixture']);
    }

    public function test_crm_whatsapp_opt_out_blocks_worker_and_foreign_scope_is_denied(): void
    {
        $lead=$this->crmWhatsAppFixture();
        $service=app(\App\Services\Communication\CrmWhatsAppIntents::class);
        $key=(string)\Illuminate\Support\Str::uuid();
        try{
            $service->prepare($this->otherProjectId,$lead->id,$this->user->id,$key);
            $this->fail('Foreign scope accepted.');
        }catch(\Illuminate\Auth\Access\AuthorizationException){$this->assertDatabaseCount('whatsapp_outbox',0);}
        $id=$service->prepare($this->projectId,$lead->id,$this->user->id,$key);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release($this->projectId,$id,$this->user->id);
        app(\App\Services\Communication\WhatsAppService::class)->recordConsent($this->projectId,$lead->id,$this->user->id,false,'fixture-opt-out');
        \Illuminate\Support\Facades\Http::fake();
        app(\App\Services\Communication\WhatsAppCloudDelivery::class)->deliver($this->projectId,$id);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertDatabaseHas('whatsapp_outbox',['id'=>$id,'status'=>'queued','attempts'=>0]);
    }

    public function test_crm_whatsapp_unknown_provider_outcome_is_not_retried(): void
    {
        $lead=$this->crmWhatsAppFixture();
        $id=app(\App\Services\Communication\CrmWhatsAppIntents::class)->prepare($this->projectId,$lead->id,$this->user->id,(string)\Illuminate\Support\Str::uuid());
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release($this->projectId,$id,$this->user->id);
        \Illuminate\Support\Facades\Http::fake(['https://graph.facebook.com/*'=>\Illuminate\Support\Facades\Http::response([],503)]);
        $delivery=app(\App\Services\Communication\WhatsAppCloudDelivery::class);
        $delivery->deliver($this->projectId,$id);$delivery->deliver($this->projectId,$id);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_outbox',['id'=>$id,'status'=>'uncertain','attempts'=>1,'next_attempt_at'=>null]);
    }

    public function test_crm_whatsapp_rejects_attachment_and_disabled_scope(): void
    {
        $lead=$this->crmWhatsAppFixture();
        $service=app(\App\Services\Communication\CrmWhatsAppIntents::class);
        $key=(string)\Illuminate\Support\Str::uuid();
        try{
            $service->prepare($this->projectId,$lead->id,$this->user->id,$key,$service::TEMPLATE,'untrusted.pdf');
            $this->fail('Attachment accepted.');
        }catch(\DomainException){$this->assertDatabaseCount('whatsapp_outbox',0);}
        config(['communication.whatsapp.crm_sandbox_enabled'=>false]);
        $this->expectException(\DomainException::class);
        $service->prepare($this->projectId,$lead->id,$this->user->id,$key);
    }

    public function test_crm_incoming_whatsapp_signed_replay_and_private_history(): void
    {
        $lead=$this->crmWhatsAppFixture();
        config(['broadcasting.default'=>'null','communication.whatsapp.webhook_enabled'=>true,
            'communication.whatsapp.crm_inbox_enabled'=>true,'communication.whatsapp.crm_inbox_project'=>$this->projectId,
            'communication.whatsapp.crm_inbox_actor'=>$this->user->id]);
        Schema::create('notifications',function(Blueprint $t){
            $t->uuid('id')->primary();$t->string('type');$t->string('notifiable_type');$t->unsignedBigInteger('notifiable_id');
            $t->text('data');$t->timestamp('read_at')->nullable();$t->timestamps();
        });
        $payload=['object'=>'whatsapp_business_account','entry'=>[['id'=>'123','changes'=>[['field'=>'messages','value'=>[
            'messaging_product'=>'whatsapp','metadata'=>['phone_number_id'=>'456'],'messages'=>[
                ['id'=>'wamid.incoming.fixture','from'=>'923111111111','timestamp'=>(string)now()->timestamp,'type'=>'text','text'=>['body'=>'Private fixture message']]
            ]]]]]]];
        $body=json_encode($payload,JSON_THROW_ON_ERROR);
        $send=fn($secret)=>$this->call('POST','/api/v1/whatsapp/webhook',[],[],[],['CONTENT_TYPE'=>'application/json',
            'HTTP_X_HUB_SIGNATURE_256'=>'sha256='.hash_hmac('sha256',$body,$secret)],$body);
        $send('wrong')->assertForbidden();
        $send('fixture-secret')->assertOk();$send('fixture-secret')->assertOk();
        $service=app(\App\Services\Communication\CrmWhatsAppInbox::class);
        $receipt=\App\Models\PendingUpdate::where('table_name',$service::TYPE)->sole();
        $this->assertSame((int)$lead->id,$receipt->new_values['lead_id']);
        $this->assertStringNotContainsString('Private fixture message',json_encode($receipt->new_values));
        $this->assertSame('Private fixture message',$service->history($this->user,$this->projectId,$lead->id,1)['rows'][0]['body']);
        $key=(string)\Illuminate\Support\Str::uuid();
        $service->note($this->user,$this->projectId,$lead->id,'Private note',$key);
        $service->note($this->user,$this->projectId,$lead->id,'Private note',$key);
        $this->assertSame('internal_note',$service->history($this->user,$this->projectId,$lead->id,1)['rows'][0]['kind']);
        $this->assertDatabaseCount('whatsapp_outbox',0);
        $this->assertDatabaseCount('notifications',1);
        $lead->users()->detach($this->user->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->history($this->user,$this->projectId,$lead->id,1);
    }

    public function test_crm_incoming_whatsapp_outbound_history_and_template_gate(): void
    {
        $lead=$this->crmWhatsAppFixture();
        $service=app(\App\Services\Communication\CrmWhatsAppIntents::class);
        $service->prepare($this->projectId,$lead->id,$this->user->id,(string)\Illuminate\Support\Str::uuid());
        $rows=app(\App\Services\Communication\CrmWhatsAppInbox::class)->history($this->user,$this->projectId,$lead->id,1)['rows'];
        $this->assertSame('outbound',$rows[0]['kind']);
        $this->assertSame('prepared',$rows[0]['status']);
        $this->expectException(\DomainException::class);
        $service->prepare($this->projectId,$lead->id,$this->user->id,(string)\Illuminate\Support\Str::uuid(),$service::OFF_HOURS);
    }

    public function test_crm_email_signed_inbound_replay_and_scoped_thread(): void
    {
        $lead=$this->createLead(['email'=>'customer@example.test']);
        config(['mail.default'=>'array','mail.from.address'=>'crm@example.test','crm_email.project'=>$this->projectId,'crm_email.actor'=>$this->user->id,'crm_email.inbound_secret'=>str_repeat('s',32),'broadcasting.default'=>'null']);
        Schema::create('notifications',function(Blueprint $t){
            $t->uuid('id')->primary();$t->string('type');$t->string('notifiable_type');$t->unsignedBigInteger('notifiable_id');
            $t->text('data');$t->timestamp('read_at')->nullable();$t->timestamps();
        });
        $payload=['message_id'=>'test-inbound@example.test','from'=>'customer@example.test','to'=>'crm@example.test',
            'subject'=>'Inquiry','body'=>'Private test email'];
        $raw=json_encode($payload,JSON_THROW_ON_ERROR);
        $send=fn($secret)=>$this->call('POST','/api/v1/crm/email/inbound',[],[],[],['CONTENT_TYPE'=>'application/json',
            'HTTP_X_CRM_SIGNATURE'=>'sha256='.hash_hmac('sha256',$raw,$secret)],$raw);
        $send('wrong')->assertForbidden();$send(str_repeat('s',32))->assertOk();$send(str_repeat('s',32))->assertOk();
        $service=app(\App\Services\Communication\CrmEmail::class);
        $row=\App\Models\PendingUpdate::where('table_name',$service::TYPE)->sole();
        $this->assertSame((int)$lead->id,$row->new_values['lead_id']);
        $this->assertStringNotContainsString('Private test email',json_encode($row->new_values));
        $this->assertDatabaseCount('notifications',1);
        $data=['key'=>(string)\Illuminate\Support\Str::uuid(),'template'=>'follow_up','subject'=>'Re: Inquiry','reply_to'=>$row->id];
        $id=$service->prepare($this->user,$this->projectId,$lead->id,$data);
        $this->assertSame($id,$service->prepare($this->user,$this->projectId,$lead->id,$data));
        $out=\App\Models\PendingUpdate::findOrFail($id);
        $this->assertSame($row->new_values['thread'],$out->new_values['thread']);
        $this->assertSame('prepared',$out->new_values['delivery']);
        $service->sandboxSend($this->user,$this->projectId,$id);
        $service->sandboxSend($this->user,$this->projectId,$id);
        $this->assertSame('sandbox_sent',$out->fresh()->new_values['delivery']);
        $this->assertCount(2,$service->history($this->user,$this->projectId,$lead->id,1)['rows']);
        $lead->users()->detach($this->user->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->history($this->user,$this->projectId,$lead->id,1);
    }

    public function test_crm_email_disabled_and_invalid_attachment_are_rejected(): void
    {
        $lead=$this->createLead(['email'=>'customer@example.test']);
        $service=app(\App\Services\Communication\CrmEmail::class);
        config(['mail.default'=>'unsupported']);
        $data=['key'=>(string)\Illuminate\Support\Str::uuid(),'template'=>'custom','subject'=>'Test','body'=>'Test'];
        try{$service->prepare($this->user,$this->projectId,$lead->id,$data);$this->fail('Disabled email accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
        config(['mail.default'=>'array','mail.from.address'=>'crm@example.test']);
        try{$service->prepare($this->user,$this->projectId,$lead->id,$data+['attachments'=>[['content'=>base64_encode('<script>bad</script>')]]]);$this->fail('Unsafe attachment accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        $this->assertSame(0,\App\Models\PendingUpdate::where('table_name',$service::TYPE)->count());
    }

    public function test_crm_email_saved_recipient_and_transport_binding(): void
    {
        $lead=$this->createLead(['email'=>'employee@example.test']);
        config(['mail.default'=>'array','mail.from.address'=>'sender@example.test']);
        $service=app(\App\Services\Communication\CrmEmail::class);
        $data=['key'=>(string)\Illuminate\Support\Str::uuid(),'template'=>'custom','subject'=>'Test','body'=>'Test only'];
        $id=$service->prepare($this->user,$this->projectId,$lead->id,$data);
        $transport=\Mockery::mock(\App\Services\Communication\CrmEmailTransport::class)->makePartial();
        $transport->shouldReceive('deliver')->once()->with('array',\Mockery::on(fn($p)=>$p['to']==='employee@example.test'));
        $this->app->instance(\App\Services\Communication\CrmEmailTransport::class,$transport);
        try{$service->send($this->user,$this->projectId,$id,'smtp');$this->fail('Transport mismatch accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $service->send($this->user,$this->projectId,$id,'array');
        $service->send($this->user,$this->projectId,$id,'array');
        $this->assertSame('sandbox_sent',\App\Models\PendingUpdate::findOrFail($id)->new_values['delivery']);
        $lead->users()->detach($this->user->id);
        $data['key']=(string)\Illuminate\Support\Str::uuid();
        try{$service->prepare($this->user,$this->projectId,$lead->id,$data);$this->fail('Revoked access accepted.');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame(1,\App\Models\PendingUpdate::where('table_name',$service::TYPE)->count());
    }

    public function test_crm_email_real_smtp_is_blocked_in_automated_tests(): void
    {
        config(['mail.default'=>'smtp']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        \App\Services\Communication\CrmEmailTransport::assertAllowed('smtp','sender@gmail.com','employee@example.test');
    }

    public function test_retest_new_lead_uses_pakistan_day_without_immediate_overdue_and_search_labels(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-27 01:06:00','Asia/Karachi'));
        $this->callLeadController('store','POST',$this->leadPayload());
        $lead=Lead::sole();
        $this->assertSame('2026-12-27 23:59:59',$lead->follow_up);
        $this->assertSame('Due Today',\App\Services\Crm\FollowUpStatus::label((int)$lead->follow_status,\Carbon\Carbon::parse($lead->follow_up,'Asia/Karachi')));
        $result=$this->callLeadController('search','POST',['number'=>$lead->phone_number])->getData(true)['data'];
        $this->assertSame('New Lead',$result['follow_status_label']);
        $this->assertStringContainsString('27-Dec-2026 01:06 am PKT',$result['updated_at_label']);
        $this->assertSame('Invalid Number',\Setting::getCallStatus(1));
        $this->assertSame('Outside Meeting',\Setting::getCallStatus(8));
        $this->assertSame('Status changed: New Lead -> Interested',\App\Services\Crm\FollowUpStatus::timelineLabel('Status changed: New Lead (6) -> Interested (2)'));
        $this->assertSame('Repeat inquiry | Identity review #201 approved by Jane',\App\Services\Crm\FollowUpStatus::timelineLabel('Repeat inquiry | Identity review #201 approved by user #56','Jane',56));
    }

    public function test_retest_monitor_scope_transfer_notifications_reports_and_cross_project_guard(): void
    {
        config(['broadcasting.default'=>'null']);
        Schema::create('notifications',function(Blueprint $table){
            $table->uuid('id')->primary();$table->string('type');$table->string('notifiable_type');
            $table->unsignedBigInteger('notifiable_id');$table->text('data');$table->timestamp('read_at')->nullable();$table->timestamps();
        });
        $this->travelTo(\Carbon\Carbon::parse('2026-12-27 01:06:00','Asia/Karachi'));
        $admin=$this->user;
        $admin->assignRole(\Spatie\Permission\Models\Role::findOrCreate('superadmin','web'));
        $owner=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $target=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $monitor=User::factory()->create(['project_id'=>$this->projectId,'status_id'=>1]);
        $foreignMonitor=User::factory()->create(['project_id'=>$this->otherProjectId,'status_id'=>1]);
        foreach([$owner,$target,$monitor,$foreignMonitor] as $employee)$this->grantLeadAccess($employee);
        $lead=$this->createLead(['first_name'=>'Monitored','last_name'=>'Lead','follow_id'=>$monitor->id,
            'follow_up'=>'2026-12-27 12:00:00','crm_priority'=>'high']);
        $lead->users()->sync([$owner->id=>['crm_access_level'=>'full']]);
        $lead->forceFill(['primary_owner_id'=>$owner->id])->save();
        $hidden=$this->createLead(['first_name'=>'Private','last_name'=>'Lead','phone_number'=>'03010000001','mobile_number'=>'03110000001','nic_number'=>'3520212345601','follow_id'=>$admin->id,'follow_up'=>'2026-12-26 01:00:00']);
        $foreign=$this->createLead(['first_name'=>'Foreign','last_name'=>'Lead','phone_number'=>'03010000002','mobile_number'=>'03110000002','nic_number'=>'3520212345602','project_id'=>$this->otherProjectId,
            'follow_id'=>$monitor->id,'follow_up'=>'2026-12-25 01:00:00']);
        $foreign->users()->sync([$foreignMonitor->id]);

        \App\Support\Crm\PrimaryLeadOwner::transfer($admin,$this->projectId,$lead->id,[
            'target_id'=>$target->id,'expected_owner_id'=>$owner->id,'reason'=>'New territory']);
        $lead->refresh();
        $this->assertSame($target->id,(int)$lead->primary_owner_id);
        $this->assertSame('observer',\App\Support\Crm\LeadRecordAccess::level($owner,$lead));
        $this->assertTrue(\App\Support\Crm\LeadRecordAccess::allows($monitor,$lead,'view'));
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($monitor,$lead,'update'));
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($monitor,$foreign,'view'));
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($monitor,$hidden,'view'));
        $this->assertSame([$lead->id],Lead::crmAccessible($monitor->id)->pluck('id')->all());
        $this->assertDatabaseHas('notifications',['notifiable_id'=>$target->id,'type'=>'App\\Notifications\\PrimaryOwnerTransferred']);
        $this->assertSame(1,app(\App\Services\Communication\NotificationInbox::class)->unreadCount($target,$this->projectId));

        $req=function(User $actor,array $input=[]) {
            $request=Request::create('/admin/reports','GET',$input,['selected_action'=>(string)$this->projectId]);
            $request->setUserResolver(fn()=>$actor);$this->app->instance('request',$request);$this->actingAs($actor);return $request;
        };
        $controller=app(\App\Http\Controllers\DashboardController::class);
        $report=$controller->todayLeadWorkReport($req($admin))->getData();
        $this->assertSame(1,$report['rowsByUser']->sum(fn($group)=>count($group['rows'])));
        $this->assertSame([$target->id],$report['rowsByUser']->keys()->all());
        $monitorReport=$controller->todayLeadWorkReport($req($monitor))->getData();
        $this->assertSame($lead->id,$monitorReport['rowsByUser']->get($monitor->id)['rows']->sole()['lead_id']);
        $crmReport=app(\App\Http\Controllers\ReportController::class);
        $rows=$crmReport->index($req($monitor,['filter'=>'all']))->getData()['data'];
        $this->assertSame([$lead->id],$rows->pluck('id')->all());
        $this->assertSame([$lead->id],array_column(app(\App\Support\Crm\CrmDashboard::class)->data($monitor,$this->projectId,[])['rows'],'id'));
        $all=$crmReport->index($req($admin,['filter'=>'all']))->getData()['data'];
        $this->assertEqualsCanonicalizing([$lead->id,$hidden->id],$all->pluck('id')->all());
        $this->assertSame(route('dashboard.leads_by_users_report'),$crmReport->users_report($req($monitor))->getTargetUrl());
        $print=$controller->printLeadsByUsersReport($req($monitor))->getData();
        $this->assertSame($lead->id,$print['leadsByUsers']->sole()['leads']->sole()->id);

        // Four-day overdue alerts survive the old one-day cutoff. Revocation
        // and resolving the obligation remove the now-ineligible inbox entry.
        $lead->forceFill(['follow_up'=>'2026-12-23 12:00:00','follow_status'=>3])->save();
        $scan=app(\App\Support\Crm\OverdueFollowUpNotifications::class);
        $scan->scan();
        $this->assertSame(0,$scan->scan());
        $this->assertDatabaseHas('notifications',['notifiable_id'=>$monitor->id,'type'=>$scan::TYPE]);
        $this->assertDatabaseHas('notifications',['notifiable_id'=>$admin->id,'type'=>$scan::TYPE]);
        $this->assertFalse(DB::table('notifications')->where('notifiable_id',$foreignMonitor->id)->where('type',$scan::TYPE)->where('data->project_id',$this->projectId)->exists());
        $this->assertTrue(DB::table('notifications')->where('notifiable_id',$foreignMonitor->id)->where('type',$scan::TYPE)->where('data->project_id',$this->otherProjectId)->exists());
        $lead->forceFill(['follow_id'=>$admin->id])->save();
        $this->assertFalse(\App\Support\Crm\LeadRecordAccess::allows($monitor,$lead,'view'));
        $this->assertSame([],Lead::crmAccessible($monitor->id)->pluck('id')->all());
        $this->assertSame(0,app(\App\Services\Communication\NotificationInbox::class)->unreadCount($monitor,$this->projectId));
    }

    public function test_retest_default_new_sales_role_call_log_permission_does_not_change_existing_role():void
    {
        $existing=\App\Models\Role::create(['name'=>'Sales Executive & Recovery','guard_name'=>'web']);
        app(\Database\Seeders\RoleSeeder::class)->run();
        $new=\App\Models\Role::where('name','SALE Executive + Party Report')->firstOrFail();
        $this->assertFalse($existing->fresh()->hasPermissionTo('create calllog'));
        $this->assertTrue($new->hasPermissionTo('create calllog'));
        $new->revokePermissionTo('create calllog');
        app(\Database\Seeders\RoleSeeder::class)->run();
        $this->assertFalse($new->fresh()->hasPermissionTo('create calllog'));
    }

    private function grantLeadAccess(User $user): void
    {
        foreach (['read lead','create lead','update lead','delete lead','lead search','assign lead','create calllog'] as $name) {
            $permission = \Spatie\Permission\Models\Permission::findOrCreate($name, 'web');
            $user->givePermissionTo($permission);
        }
    }

    protected function leadPayload(array $overrides = []): array
    {
        return array_merge([
            'crm_source' => 'phone',
            'first_name' => 'Test',
            'last_name' => 'Lead',
            'relate' => 'S/O',
            'father_name' => 'Parent Lead',
            'gender' => 1,
            'nic_number' => '3520212345671',
            'phone_number' => '3000000000',
            'mobile_number' => '03123456788',
            'area_id' => $this->areaId,
            'type' => 1,
            'business' => 'Distribution',
            'zone_id' => $this->zoneId,
            'home_address' => 'Home Address',
            'office_address' => 'Office Address',
            'designation' => 'Owner',
            'is_active' => 1,
            'follow_id' => $this->user->id,
            'assign_id' => [$this->user->id],
        ], $overrides);
    }

    protected function createLead(array $overrides = []): Lead
    {
        $lead = Lead::create(array_merge([
            'first_name' => 'Existing',
            'last_name' => 'Lead',
            'relate' => 'S/O',
            'father_name' => 'Existing Parent',
            'gender' => 1,
            'nic_number' => '3520212345672',
            'phone_number' => '3999999999',
            'mobile_number' => '03111111111',
            'area_id' => $this->areaId,
            'type' => 1,
            'business' => 'Existing Business',
            'zone_id' => $this->zoneId,
            'home_address' => 'Existing Home',
            'office_address' => 'Existing Office',
            'designation' => 'Existing Designation',
            'follow_id' => $this->user->id,
            'project_id' => $this->projectId,
            'is_active' => 1,
            'create_by' => $this->user->id,
        ], $overrides));

        $lead->users()->sync([$this->user->id]);

        return $lead;
    }

    protected function createSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('gender')->nullable();
            $table->string('nic_number')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('department')->nullable();
            $table->string('address')->nullable();
            $table->string('avatar')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->integer('status_id')->default(1);
            $table->softDeletes();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('project');
            $table->softDeletes();
            $table->string('address');
            $table->integer('is_active');
            $table->integer('create_by');
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->integer('is_active');
            $table->integer('create_by');
            $table->timestamps();
        });

        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->string('zone_name');
            $table->integer('is_active');
            $table->integer('create_by');
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id(); $table->string('key')->unique(); $table->text('value');
            $table->string('name'); $table->string('type'); $table->string('category')->nullable();
            $table->timestamps(); $table->softDeletes();
        });
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
            foreach (\App\Support\Crm\LeadCatalog::FIELDS as $field) $table->text($field)->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('relate')->nullable();
            $table->string('father_name')->nullable();
            $table->integer('gender')->nullable();
            $table->string('nic_number')->nullable();
            $table->string('phone_number')->nullable()->unique();
            $table->string('mobile_number')->nullable()->unique();
            $table->integer('area_id')->nullable();
            $table->integer('type')->nullable();
            $table->string('business')->nullable();
            $table->string('designation')->nullable();
            $table->integer('zone_id')->nullable();
            $table->longText('home_address')->nullable();
            $table->longText('office_address')->nullable();
            $table->integer('follow_id')->default(1);
            $table->timestamp('follow_up')->nullable();
            $table->integer('follow_status')->default(6);
            $table->unsignedBigInteger('primary_owner_id')->nullable();
            $table->string('crm_stage')->nullable();$table->integer('crm_probability')->nullable();$table->date('crm_closing_date')->nullable();$table->integer('crm_pipeline_version')->default(0);
            $table->unsignedBigInteger('project_id')->nullable();
            $table->integer('is_active');
            $table->integer('create_by');
            $table->timestamps();
        });

        Schema::create('lead_user', function (Blueprint $table) {
            $table->string('crm_access_level',24)->nullable();
            $table->softDeletes();
            $table->increments('id');
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('user_id');
            $table->timestamps();
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('permission_id'); $table->unsignedBigInteger('model_id'); $table->string('model_type');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('model_id'); $table->string('model_type');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->softDeletes();
            $table->unsignedBigInteger('permission_id'); $table->unsignedBigInteger('role_id');
        });
        Schema::create('pending_updates', function (Blueprint $table) {
            $table->id(); $table->string('table_name'); $table->unsignedBigInteger('record_id');
            $table->text('old_values'); $table->text('new_values'); $table->string('status');
            $table->unsignedBigInteger('submitted_by'); $table->unsignedBigInteger('approved_by')->nullable(); $table->timestamps();
        });
        Schema::create('works', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lead_id');
            $table->longText('comment')->nullable();
            $table->string('call_duration')->nullable();
            $table->integer('call_status')->nullable();
            $table->string('recording_path')->nullable();
            foreach (\App\Support\Crm\StructuredActivity::FIELDS as $field) $table->string($field)->nullable();
            $table->integer('type')->default(1);
            $table->integer('user_id')->nullable();
            $table->timestamp('follow_up')->nullable();
            $table->timestamps();
        });
    }

    protected function callLeadController(string $action, string $method, array $payload, ?int $selectedProjectId = null)
    {
        $request = Request::create('/admin/crm/lead', $method, $payload);

        $request->cookies->set('selected_action', (string) ($selectedProjectId ?? $this->projectId));
        $request->setUserResolver(fn () => $this->user);

        $session = app('session.store');
        $session->start();
        $session->setPreviousUrl('/admin/crm/lead');
        $request->setLaravelSession($session);

        $this->app->instance('request', $request);
        auth()->setUser($this->user);

        return app(LeadController::class)->{$action}($request);
    }

    protected function renderLeadProjectBadge(object $leadRow): string
    {
        return trim(Blade::render(<<<'BLADE'
@php
    $projectId = is_array($i->project_id) ? null : $i->project_id;

    $projectClass = Setting::getProjectColorClass($projectId);
    $projectClass = is_array($projectClass)
        ? implode(' ', array_filter($projectClass))
        : (string) ($projectClass ?? '');

    $projectName = $i->project_name ?? optional($i->project)->project ?? 'No Project';
    $projectName = is_array($projectName)
        ? implode(', ', array_filter($projectName))
        : (string) ($projectName ?? 'No Project');

    if (trim($projectName) === '') {
        $projectName = 'No Project';
    }
@endphp

<span class="btn btn-sm {{ $projectClass }}">
    {{ $projectName }}
</span>
BLADE, ['i' => $leadRow]));
    }
}
