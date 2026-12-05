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
        abort_unless($actor && $actor->can('create booking proposal') && $actor->can('read booking proposal'),403);
        abort_unless($project>0 && ($actor->hasRole('superadmin') || (int)$actor->project_id===$project),403);
        $data=Validator::make($input,[
            'customer_id'=>'required|integer|min:1','plot_id'=>'required|integer|min:1',
            'valid_until'=>'required|date_format:Y-m-d|after_or_equal:today',
            'project_id'=>'prohibited','dealer_id'=>'prohibited','dealers'=>'prohibited',
            'converted_booking_id'=>'prohibited','status'=>'prohibited',
        ])->validate();
        return DB::transaction(function()use($project,$input,$actor,$data){
            $town=Project::whereKey($project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $plot=Plot::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($data['plot_id']);
            $buyer=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($data['customer_id']);
            $rate=ProjectBookingRates::resolve($town->booking_sale_rates,(int)$plot->type,(string)$plot->unit);
            if($rate!==null){
                $submitted=Validator::make($input,['plot_rate'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99'])->validate();
                if(bccomp($rate,(string)$submitted['plot_rate'],2)!==0)
                    throw ValidationException::withMessages(['plot_rate'=>'Configured rate changed. Review current pricing.']);
            }
            $terms=ProposalTerms::calculate($input,(string)$plot->size,$actor);
            $snapshot=$terms+[
                'buyer'=>['name'=>trim($buyer->first_name.' '.$buyer->last_name),'phone'=>$buyer->phone_number,'mobile'=>$buyer->mobile_number],
                'plot'=>['name'=>$plot->name,'type'=>$plot->type,'size'=>(string)$plot->size,'unit'=>$plot->unit,'is_corner'=>$plot->is_corner],
                'availability_at_creation'=>!$plot->sold && !$plot->holdPlots()->exists(),
                'rate_source'=>$rate!==null?'project_current':'manual',
            ];
            return BookingProposal::create(['project_id'=>$project,'customer_id'=>$buyer->id,'plot_id'=>$plot->id,
                'valid_until'=>$data['valid_until'],'total_price'=>$terms['pricing']['total_price'],
                'snapshot'=>$snapshot,'created_by'=>$actor->id]);
        },3);
    }
}
