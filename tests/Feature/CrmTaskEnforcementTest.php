<?php
namespace Tests\Feature;
use App\Models\EmployeeTask;
use App\Support\Crm\TaskEnforcement;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CrmTaskEnforcementTest extends TestCase
{
    public function test_completion_requires_note_and_evidence(): void
    {
        $task=new EmployeeTask(['status'=>'in_progress']);
        try {
            TaskEnforcement::status($task,1,false,['status'=>'completed']);
            self::fail('Missing completion note accepted');
        } catch(ValidationException $e) { self::assertArrayHasKey('completion_note',$e->errors()); }
        try {
            TaskEnforcement::status($task,1,false,['status'=>'completed','completion_note'=>'Done']);
            self::fail('Missing evidence accepted');
        } catch(ValidationException $e) { self::assertArrayHasKey('proof',$e->errors()); }
    }
    public function test_late_completion_requires_reason(): void
    {
        $task=new EmployeeTask(['status'=>'in_progress','due_date'=>now()->subDay()->toDateString()]);
        try {
            TaskEnforcement::status($task,1,false,['status'=>'completed','completion_note'=>'Done','proof'=>'Evidence reference']);
            self::fail('Missing delay reason accepted');
        } catch(ValidationException $e) { self::assertArrayHasKey('delay_reason',$e->errors()); }
    }
    public function test_finalized_and_running_tasks_are_guarded(): void
    {
        $task=new EmployeeTask(['status'=>'completed']);
        self::assertFalse(TaskEnforcement::status($task,1,false,['status'=>'completed']));
        try {
            TaskEnforcement::status($task,1,false,['status'=>'rework','completion_note'=>'Review']);
            self::fail('Unauthorized rework accepted');
        } catch(ValidationException $e) { self::assertArrayHasKey('status',$e->errors()); }
        $task->status='in_progress';$task->timer_started_at=now();
        try {
            TaskEnforcement::status($task,1,true,['status'=>'completed']);
            self::fail('Running timer accepted');
        } catch(ValidationException $e) { self::assertArrayHasKey('status',$e->errors()); }
    }
    public function test_manager_cannot_rework_incomplete_task(): void
    {
        foreach(['new','pending','in_progress','cancelled'] as $status){
            $task=new EmployeeTask(['status'=>$status]);
            try {
                TaskEnforcement::status($task,1,true,['status'=>'rework','completion_note'=>'Review']);
                self::fail('Rework accepted for '.$status);
            } catch(ValidationException $e) { self::assertArrayHasKey('status',$e->errors()); }
        }
    }

    public function test_timer_ownership_and_duplicate_start(): void
    {
        $task=new EmployeeTask(['status'=>'in_progress']);
        $task->timer_started_at=now();$task->timer_actor_id=2;
        foreach(['start','stop','manual'] as $action){
            try {
                TaskEnforcement::timer($task,1,['action'=>$action,'request_key'=>'fixture','minutes'=>5]);
                self::fail('Invalid timer action accepted');
            } catch(ValidationException $e) { self::assertArrayHasKey('action',$e->errors()); }
        }
    }
}
