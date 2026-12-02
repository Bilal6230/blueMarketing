<?php
namespace App\Services\Correspondence;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Current sold-plot audience only. No financial estimates or writes. */
final class NoticeAudience
{
    public const SORTS = ['booking_id'=>'b.id','plot_no'=>'p.name','customer_name'=>'c.first_name','phone'=>'c.mobile_number','booking_date'=>'b.booking_date','plot_size'=>'p.size'];

    public function query(int $project): Builder
    {
        $q = DB::table('bookings as b')
            ->join('plots as p','p.id','=','b.plot_id')
            ->join('leads as c','c.id','=','b.customer_id')
            ->where('b.project_id',$project)->where('p.project_id',$project)->where('c.project_id',$project)
            ->where('b.status','active')->where('b.cancel_status','0')
            ->whereNull('b.deleted_at')->whereNull('p.deleted_at')
            ->where('p.sold',1)->where('p.is_active',1)->where('c.is_active',1)
            ->whereNotExists(function(Builder $other){
                $other->selectRaw('1')->from('bookings as other')
                    ->whereColumn('other.project_id','b.project_id')->whereColumn('other.plot_id','b.plot_id')
                    ->whereColumn('other.id','<>','b.id')->where('other.status','active')
                    ->where('other.cancel_status','0')->whereNull('other.deleted_at');
            });
        if(Schema::hasColumn('leads','deleted_at'))$q->whereNull('c.deleted_at');
        return $q;
    }

    public function listing(int $project,array $filters): Builder
    {
        $q=$this->query($project);
        foreach(['plot_no'=>'p.name','phone'=>'c.mobile_number','plot_size'=>'p.size'] as $key=>$column){
            if(isset($filters[$key]) && $filters[$key]!==''){
                $value=$filters[$key];
                if($key==='phone')$q->where(fn($x)=>$x->where('c.mobile_number','like','%'.$value.'%')->orWhere('c.phone_number','like','%'.$value.'%'));
                else $q->where($column,'like','%'.$value.'%');
            }
        }
        if(!empty($filters['customer_name'])){
            foreach(preg_split('/\s+/u',trim($filters['customer_name']),-1,PREG_SPLIT_NO_EMPTY) as $word)
                $q->where(fn($x)=>$x->where('c.first_name','like','%'.$word.'%')->orWhere('c.last_name','like','%'.$word.'%'));
        }
        if(isset($filters['booking_id']))$q->where('b.id',$filters['booking_id']);
        if(!empty($filters['from']))$q->whereDate('b.booking_date','>=',$filters['from']);
        if(!empty($filters['to']))$q->whereDate('b.booking_date','<=',$filters['to']);
        $sort=self::SORTS[$filters['sort']??'booking_id']??'b.id';
        $direction=($filters['direction']??'desc')==='asc'?'asc':'desc';
        return $q->orderBy($sort,$direction)->orderBy('b.id',$direction)
            ->select(['b.id as booking_id','b.plot_id','b.booking_date','p.name as plot_no','p.size as plot_size','p.unit',
                'c.first_name','c.last_name','c.mobile_number','c.phone_number']);
    }

    public function present(object $row):array
    {
        return [
            'booking_id'=>(int)$row->booking_id,'plot_id'=>(int)$row->plot_id,
            'plot_no'=>(string)$row->plot_no,'plot_size'=>trim((string)$row->plot_size.' '.([1=>'Square Feet',2=>'Marla',3=>'Kanal'][(int)$row->unit]??'')),
            'customer_name'=>trim($row->first_name.' '.$row->last_name),
            'phone'=>(string)($row->mobile_number?:$row->phone_number),'booking_date'=>substr((string)$row->booking_date,0,10),
        ];
    }
}
