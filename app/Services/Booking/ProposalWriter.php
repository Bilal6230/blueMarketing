<?php
namespace App\Services\Booking;

use App\Models\BookingProposal;
use App\Models\Lead;
use App\Models\Plot;
use App\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ProposalWriter
{
    public function create(int $project,array $input,$actor): BookingProposal
    {
        return $this->save($project,$input,$actor,null);
    }

    public function update(int $project,int $id,array $input,$actor): BookingProposal
    {
        return $this->save($project,$input,$actor,$id);
    }

    public static function version(BookingProposal $proposal): string
    {
        return hash('sha256',json_encode($proposal->getAttributes(),JSON_THROW_ON_ERROR));
    }

    private function save(int $project,array $input,$actor,?int $id): BookingProposal
    {
        abort_unless($actor && $actor->can($id===null?'create booking proposal':'update booking proposal') && $actor->can('read booking proposal'),403);
        abort_unless($project>0 && ($actor->hasRole('superadmin') || (int)$actor->project_id===$project),403);
        $data=Validator::make($input,[
            'customer_id'=>'required|integer|min:1','plot_id'=>'required|integer|min:1',
            'valid_until'=>'required|date_format:Y-m-d|after_or_equal:today',
            'expected_version'=>$id===null?'prohibited':'required|string|size:64',
            'project_id'=>'prohibited','dealer_id'=>'prohibited','dealers'=>'prohibited',
            'converted_booking_id'=>'prohibited','status'=>'prohibited',
            'sales_employee_id'=>'nullable|integer|min:1',
        ])->validate();
        return DB::transaction(function()use($project,$input,$actor,$data,$id){
            $town=Project::whereKey($project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $existing=$id===null?null:BookingProposal::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            if($existing){
                abort_unless((int)$existing->customer_id===(int)$data['customer_id'],422,'Create a separate proposal for a different customer.');
                abort_unless($existing->status==='draft' && !$existing->converted_booking_id,409,'Only unissued drafts may be edited.');
                abort_unless(hash_equals(self::version($existing),$data['expected_version']),409,'Proposal changed. Reopen the editor.');
            }
            $plot=Plot::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($data['plot_id']);
            if($plot->sold || $plot->holdPlots()->exists())throw ValidationException::withMessages(['plot_id'=>'Select an available plot. Sold or held plots cannot be used for a proposal.']);
            $buyer=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($data['customer_id']);
            \App\Support\Crm\LeadRecordAccess::requireProposal($actor,$buyer);
            if($existing && (int)$existing->customer_id!==(int)$buyer->id) \App\Support\Crm\LeadRecordAccess::requireProposal($actor,Lead::where('project_id',$project)->lockForUpdate()->findOrFail($existing->customer_id));
            $rate=InventoryBookingPricing::defaultRate($plot,$town->booking_sale_rates);
            $rates=ProjectPropertyChargeRates::resolve($project,now()->toDateString());
            $inventory=InventoryBookingPricing::resolve($plot,$input,$rate,$rates,$actor);
            $terms=ProposalTerms::calculate(array_replace($input,$inventory),(string)$plot->size,$actor);
            $snapshot=$terms+[
                'buyer'=>['name'=>trim($buyer->first_name.' '.$buyer->last_name)]+BookingAgreementFields::snapshot($buyer),
                'plot'=>['name'=>$plot->name,'type'=>$plot->type,'size'=>(string)$plot->size,'unit'=>$plot->unit,'is_corner'=>$plot->is_corner,'facing_id'=>$plot->facing_id,'road_id'=>$plot->road_id,
                    'block'=>$plot->block_id && \Illuminate\Support\Facades\Schema::hasTable('blocks')?DB::table('blocks')->where('project_id',$project)->where('id',$plot->block_id)->value('name'):null,
                    'sector'=>$plot->sector_id && \Illuminate\Support\Facades\Schema::hasTable('zones')?DB::table('zones')->where('id',$plot->sector_id)->value('zone_name'):null],
                'charge_rates'=>$rates,
                'availability_at_creation'=>!$plot->sold && !$plot->holdPlots()->exists(),
                'rate_source'=>$inventory['rate_source'],
                'facing_charge_name'=>$inventory['facing_name'],
            ];
            $prior=$existing?->snapshot['sales_employee']??null;
            $snapshot['sales_employee']=array_key_exists('sales_employee_id',$data)
                ? SalesAttribution::resolve($actor,$project,$data['sales_employee_id'],$prior) : $prior;
            $values=['project_id'=>$project,'customer_id'=>$buyer->id,'plot_id'=>$plot->id,
                'valid_until'=>$data['valid_until'],'total_price'=>$terms['pricing']['total_price'],
                'snapshot'=>$snapshot];
            if($existing){$existing->fill($values)->save();$proposal=$existing;}
            else $proposal=BookingProposal::create($values+['created_by'=>$actor->id]);
            if(!$existing || $proposal->wasChanged()) app(\App\Services\Communication\NotificationRealtime::class)->erpChanged($project,'read booking proposal');
            return $proposal;
        },3);
    }
}
