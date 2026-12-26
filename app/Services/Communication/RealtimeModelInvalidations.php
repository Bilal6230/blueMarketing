<?php

namespace App\Services\Communication;

use App\Models\{Booking, EmployeeTaskRecurrence, HoldPlot, Lead, PendingUpdate, Plot, Project};

/** Close the invalidation gaps in pages that previously depended on timed
 * refreshes. Business writes and existing permissions are unchanged. */
final class RealtimeModelInvalidations
{
    public static function register(): void
    {
        EmployeeTaskRecurrence::saved(static function (EmployeeTaskRecurrence $rule): void {
            if ($rule->wasRecentlyCreated||$rule->wasChanged(['project_id','assigned_to','employee_profile_id','title','description','priority','repeat_every','repeat_unit','next_run_at','ends_at','last_run_at','is_active','due_after_days'])) {
                app(NotificationRealtime::class)->recurrenceChanged((int)$rule->project_id);
            }
        });

        $plotChanged=static function (Plot $plot): void {
            $realtime=app(NotificationRealtime::class);
            foreach(array_unique([(int)$plot->project_id,(int)$plot->getOriginal('project_id')]) as $project){
                $realtime->plotChanged($project);
            }
        };
        Plot::saved(static function (Plot $plot) use($plotChanged): void {
            if($plot->wasRecentlyCreated||$plot->wasChanged(['name','size','unit','is_active','sold','map_polygon','project_id','deleted_at']))$plotChanged($plot);
        });
        Plot::deleted($plotChanged);

        $holdChanged=static function (HoldPlot $hold): void {
            $realtime=app(NotificationRealtime::class);
            if($realtime->configuration()===null)return;
            try {
                foreach(array_unique([(int)$hold->plot_id,(int)$hold->getOriginal('plot_id')]) as $id){
                    if(!$id)continue;
                    $project=(int)Plot::withTrashed()->whereKey($id)->value('project_id');
                    if($project)$realtime->plotChanged($project);
                }
            }catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Plot hold realtime invalidation unavailable.');}
        };
        HoldPlot::saved(static function(HoldPlot $hold) use($holdChanged): void {
            if($hold->wasRecentlyCreated||$hold->wasChanged(['plot_id','deleted_at']))$holdChanged($hold);
        });
        HoldPlot::deleted($holdChanged);

        $bookingChanged=static function(Booking $booking): void {
            $realtime=app(NotificationRealtime::class);
            foreach(array_unique([(int)$booking->project_id,(int)$booking->getOriginal('project_id')]) as $project){
                $realtime->plotChanged($project);
            }
        };
        Booking::saved(static function(Booking $booking) use($bookingChanged): void {
            if($booking->wasRecentlyCreated||$booking->wasChanged(['project_id','plot_id','customer_id','cancel_status','lifecycle_status','deleted_at']))$bookingChanged($booking);
            if(!$booking->wasChanged('lifecycle_status')&&in_array($booking->lifecycle_status,[null,'approved'],true)
                &&($booking->wasRecentlyCreated||$booking->wasChanged(['project_id','plot_id','customer_id','total_price','booking_date','status','cancel_status','deleted_at']))){
                app(NotificationRealtime::class)->erpChanged((int)$booking->project_id,'read booking');
            }
        });
        Booking::deleted(static function(Booking $booking) use($bookingChanged): void {
            $bookingChanged($booking);
            if(in_array($booking->lifecycle_status,[null,'approved'],true))app(NotificationRealtime::class)->erpChanged((int)$booking->project_id,'read booking');
        });

        // These private admin datasets previously refreshed on the generic
        // timer; their existing PendingUpdate writes now emit a typed signal.
        PendingUpdate::saved(static function(PendingUpdate $row): void {
            if(!$row->wasRecentlyCreated&&!$row->wasChanged(['status','new_values']))return;
            $topic=match($row->table_name){
                \App\Support\Crm\LeadDistribution::RULE,\App\Support\Crm\LeadDistribution::HISTORY=>'distribution',
                \App\Support\Crm\CaptureSettings::TYPE,\App\Support\Crm\CaptureRetry::TYPE,
                \App\Support\Crm\ExternalLeadCapture::TYPE=>'capture',
                default=>null,
            };
            if($topic!==null)app(NotificationRealtime::class)->crmAdminChanged((int)$row->record_id,$topic);
        });
        Project::saved(static function(Project $project): void {
            if($project->wasChanged('master_map_path'))app(NotificationRealtime::class)->plotChanged((int)$project->id);
        });
        Lead::updated(static function(Lead $lead): void {
            $realtime=app(NotificationRealtime::class);
            if($realtime->configuration()===null||!$lead->wasChanged(['first_name','last_name']))return;
            try {
                if(Booking::query()->where('project_id',$lead->project_id)->where('customer_id',$lead->id)->exists()){
                    $realtime->plotChanged((int)$lead->project_id,true);
                }
            }catch(\Throwable){\Illuminate\Support\Facades\Log::warning('Plot buyer-label realtime invalidation unavailable.');}
        });
    }
}
