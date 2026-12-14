<?php

namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Models\Booking;
use App\Models\BookingProposal;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only projection of authorized CRM identities and their original records. */
final class CustomerProfile
{
    public function authorize(User $actor,int $project): void
    {
        abort_unless($actor->can('read lead') && LeadApprovalNotifications::projectAccess($actor,$project),403);
    }

    public function scope(User $actor,int $project)
    {
        $this->authorize($actor,$project);
        $query=Lead::query()->where('project_id',$project)->where('is_active',1)->whereNull('deleted_at');
        if (!$actor->hasRole('superadmin')) $query->whereRelation('users','user_id',$actor->id);
        return $query;
    }

    private function links(int $project): array
    {
        $links=[];
        foreach (PendingUpdate::query()->where('table_name',IntakeWorkflow::LINK)->where('status','approved')
            ->where('new_values->project_id',$project)->orderBy('id')->cursor() as $row) {
            $target=(int)($row->new_values['target_id']??0);
            if ($target>0 && $target!==(int)$row->record_id) $links[(int)$row->record_id]=$target;
        }
        return $links;
    }

    private function row(Lead $lead): array
    {
        return ['id'=>(int)$lead->id,'name'=>trim($lead->first_name.' '.$lead->last_name),
            'phone'=>(string)$lead->phone_number,'email'=>(string)$lead->email,
            'business'=>(string)$lead->crm_business_type,'source'=>(string)$lead->crm_source,'city'=>(string)$lead->city];
    }

    private function matches(Lead $lead,string $q): bool
    {
        if ($q==='') return true;
        $q=mb_strtolower($q);
        $mobile=LegacyIdentity::mobile($q);
        if ($mobile!==null) {
            foreach (['phone_number','mobile_number','whatsapp_number'] as $field)
                if (LegacyIdentity::mobile($lead->{$field})===$mobile) return true;
        }
        foreach ([$lead->id,$lead->first_name.' '.$lead->last_name,$lead->phone_number,$lead->mobile_number,$lead->whatsapp_number,$lead->email] as $value)
            if (str_contains(mb_strtolower((string)$value),$q)) return true;
        return false;
    }

    public function directory(User $actor,int $project,array $input): array
    {
        $links=$this->links($project);
        $groups=[];$matched=[];
        $q=trim($input['q']??'');
        // Only authorized records are grouped. Never expose an inaccessible root ID.
        foreach ($this->scope($actor,$project)->select('id','first_name','last_name','phone_number','mobile_number',
            'whatsapp_number','email','crm_business_type','crm_source','city')->lazyById(500) as $lead) {
            $id=(int)$lead->id;$root=$links[$id]??$id;
            if (!isset($groups[$root]) || $id===$root) $groups[$root]=$this->row($lead);
            if ($this->matches($lead,$q)) $matched[$root]=true;
        }
        $rows=array_values(array_intersect_key($groups,$matched));
        $columns=['id','name','phone','email','business','source','city'];
        if (isset($input['choice'])) {
            $field=$columns[$input['choice']];
            $search=mb_strtolower(trim($input['choice_search']??''));
            $values=array_values(array_unique(array_map(fn($row)=>(string)$row[$field],$rows),SORT_STRING));
            $values=array_values(array_filter($values,fn($value)=>$search==='' || str_contains(mb_strtolower($value),$search)));
            usort($values,fn($a,$b)=>strnatcasecmp($a,$b)?:strcmp($a,$b));
            $offset=(($input['choice_page']??1)-1)*100;
            return ['values'=>array_slice($values,$offset,100),'more'=>count($values)>$offset+100];
        }
        foreach ($input['filters']??[] as $col=>$term) {
            $field=$columns[(int)$col]??null;
            if ($field===null) continue;
            if (is_string($term)) {
                $rows=array_values(array_filter($rows,fn($row)=>str_contains(mb_strtolower((string)$row[$field]),mb_strtolower($term))));
            } elseif (is_array($term) && in_array((int)$col,[1,4,5,6],true)) {
                $rows=array_values(array_filter($rows,fn($row)=>in_array((string)$row[$field],$term['values'],true)!==(bool)$term['exclude']));
            }
        }
        $field=$columns[$input['sort']??0]??'id';$direction=($input['dir']??'asc')==='desc'?-1:1;
        usort($rows,fn($a,$b)=>$direction*(($field==='id'?($a['id']<=>$b['id']):strnatcasecmp($a[$field],$b[$field]))?:($a['id']<=>$b['id'])));
        $total=count($rows);$length=$input['length']??25;$page=min($input['page']??1,max(1,(int)ceil($total/$length)));
        return ['rows'=>array_slice($rows,($page-1)*$length,$length),'total'=>$total,'page'=>$page,'length'=>$length];
    }

    public function members(User $actor,int $project,int $id): array
    {
        $scope=$this->scope($actor,$project);
        $selected=(clone $scope)->findOrFail($id);
        $links=$this->links($project);$root=$links[$id]??$id;
        $ids=[$root,$id];
        foreach ($links as $alias=>$target) if ($target===$root) $ids[]=$alias;
        $members=(clone $scope)->whereIn('id',array_unique($ids))->orderBy('id')->get();
        $primary=$members->firstWhere('id',$root)??$selected;
        return [$primary,$members];
    }

    public function profile(User $actor,int $project,int $id,string $tab,int $page,array $options=[]): array
    {
        [$primary,$members]=$this->members($actor,$project,$id);
        $ids=$members->pluck('id')->all();
        $base=['customer'=>$this->row($primary),'tab'=>$tab,'rows'=>[],'total'=>0,'page'=>1,'last_page'=>1,'state'=>'available'];
        if ($tab==='overview') {
            $base['details']=['Secondary phone'=>$primary->mobile_number,'WhatsApp'=>$primary->whatsapp_number,
                'Category'=>$primary->crm_category,'Registration number'=>$primary->registration_number,
                'Business'=>$primary->business,'Designation'=>$primary->designation,'Office address'=>$primary->office_address,
                'Home address'=>$primary->home_address,'Customer notes'=>$primary->customer_notes,
                'Interested product/service'=>$primary->crm_product,'Campaign'=>$primary->crm_campaign,
                'Priority'=>$primary->crm_priority,'Expected value'=>$primary->crm_expected_value,
                'Primary owner'=>\App\Support\Crm\PrimaryLeadOwner::describe($primary)['name']??'Review required','Created by user ID'=>$primary->create_by,'Current status'=>\Setting::getCallStatus($primary->follow_status)];
            $base['counts']=['Authorized lead records'=>count($ids),'Activities'=>DB::table('works')->whereIn('lead_id',$ids)->count()];
            return $base;
        }
        if ($tab==='leads') {
            $base['rows']=$members->map(fn($lead)=>$this->row($lead)+['status'=>\Setting::getCallStatus($lead->follow_status),
                'work_url'=>route('lead.work',['id'=>$lead->id,'status'=>1],false)])->values()->all();
            return $this->profileRows($base,$base['rows'],$page,$options);
        }
        if (in_array($tab,['activities','calls','timeline'],true)) {
            $query=DB::table('works as w')->leftJoin('users as u','u.id','=','w.user_id')->whereIn('w.lead_id',$ids)
                ->select('w.id','w.lead_id','w.created_at','w.comment','w.call_status','w.call_duration','u.name as actor');
            if (Schema::hasColumns('works',\App\Support\Crm\StructuredActivity::FIELDS)) {
                $query->addSelect('w.activity_type','w.purpose','w.response','w.activity_at','w.next_action','w.follow_up');
                if ($tab==='calls') $query->where(fn($q)=>$q->where('w.activity_type','call')->orWhere(fn($legacy)=>$legacy->whereNull('w.activity_type')->whereNotNull('w.call_status')));
            } elseif ($tab==='calls') $query->whereNotNull('w.call_status');
            return $this->page($base,$query,$page,'w.id',null,$options);
        }
        if ($tab==='purchases' || $tab==='recovery') {
            if (!$actor->can('read booking') || ($tab==='recovery' && (!$actor->can('view booking report') || !$actor->can('read accounting'))))
                return $this->unavailable($base,'restricted');
            if (!Schema::hasTable('bookings')) return $this->unavailable($base,'unavailable');
            $query=Booking::query()->where('project_id',$project)->whereIn('customer_id',$ids);
            if ($tab==='purchases') return $this->page($base,$query->toBase()->select('id','customer_id','plot_id','booking_date','total_price','status','cancel_status'),$page,'id',null,$options);
            $query->where('status','active')->where('cancel_status','0')->whereNull('cancel_posted_at');
            $result=$this->page($base,$query,$page,'id',function($booking){
                $row=['id'=>$booking->id,'customer_id'=>$booking->customer_id,'plot_id'=>$booking->plot_id,
                    'sale'=>(string)$booking->total_price,'received'=>null,'outstanding'=>null,'state'=>'Verified'];
                try {
                    $paid=app(\App\Services\Booking\BookingRecoveryReport::class)->paid($booking);
                    $net=bcsub((string)$booking->total_price,$paid,2);
                    $row['received']=$paid;$row['outstanding']=bccomp($net,'0',2)>0?$net:'0.00';
                } catch (\DomainException) {$row['state']='Attribution requires review';}
                return $row;
            },$options);
            return $result;
        }
        if ($tab==='proposals') {
            if (!$actor->can('read booking proposal')) return $this->unavailable($base,'restricted');
            if (!Schema::hasTable('booking_proposals')) return $this->unavailable($base,'unavailable');
            return $this->page($base,BookingProposal::query()->where('project_id',$project)->whereIn('customer_id',$ids)
                ->toBase()->select('id','customer_id','plot_id','revision','status','valid_until','total_price'),$page,'id',null,$options);
        }
        // Do not guess relations by customer name/phone or bypass provider/module gates.
        return $this->unavailable($base,'not_integrated');
    }

    private function unavailable(array $base,string $state): array
    {
        $base['state']=$state;return $base;
    }

    private function profileRows(array $base,array $rows,int $page,array $options): array
    {
        if (isset($options['choice'])) {
            $key=$options['choice'];$search=mb_strtolower($options['search']??'');
            $values=array_values(array_unique(array_map(fn($row)=>(string)($row[$key]??''),$rows),SORT_STRING));
            $values=array_values(array_filter($values,fn($v)=>str_contains(mb_strtolower($v),$search)));
            usort($values,'strnatcasecmp');$offset=(($options['choice_page']??1)-1)*100;
            return ['values'=>array_slice($values,$offset,100),'more'=>count($values)>$offset+100];
        }
        foreach ($options['filters']??[] as $key=>$filter) {
            $rows=array_values(array_filter($rows,function($row)use($key,$filter){
                $value=(string)($row[$key]??'');
                if(is_string($filter))return str_contains(mb_strtolower($value),mb_strtolower($filter));
                if(isset($filter['values']))return in_array($value,$filter['values'],true)!==(bool)$filter['exclude'];
                $date=substr($value,0,10);
                return (empty($filter['from'])||($date!==''&&$date>=$filter['from']))&&(empty($filter['to'])||($date!==''&&$date<=$filter['to']));
            }));
        }
        if (!empty($options['sort'])) {
            $key=$options['sort'];$dir=($options['dir']??'asc')==='desc'?-1:1;
            usort($rows,fn($a,$b)=>$dir*strnatcasecmp((string)($a[$key]??''),(string)($b[$key]??'')));
        }
        $length=$options['length']??25;$total=count($rows);$last=max(1,(int)ceil($total/$length));$page=min($page,$last);
        return array_replace($base,['rows'=>array_slice($rows,($page-1)*$length,$length),'total'=>$total,'page'=>$page,'last_page'=>$last]);
    }

    private function page(array $base,$query,int $page,string $order,?callable $map=null,array $options=[]): array
    {
        $length=$options['length']??25;
        if (!empty($options['filters']) || !empty($options['sort']) || isset($options['choice'])) {
            $rows=$query->orderByDesc($order)->cursor()->map($map??fn($row)=>(array)$row)->all();
            return $this->profileRows($base,$rows,$page,$options);
        }
        $total=(clone $query)->count();$last=max(1,(int)ceil($total/$length));$page=min($page,$last);
        $rows=$query->orderByDesc($order)->forPage($page,$length)->get();
        $base['rows']=$rows->map($map??fn($row)=>(array)$row)->values()->all();
        $base['total']=$total;$base['page']=$page;$base['last_page']=$last;return $base;
    }
}
