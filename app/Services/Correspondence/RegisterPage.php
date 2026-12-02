<?php
namespace App\Services\Correspondence;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** All filters operate on the already-authorized project/document query. */
final class RegisterPage
{
    public const EXPORT_MAX = 5000;
    public const TAGS = ['Plot_No','Total_Amount','Paid_Amount','Short_Amount','Total_Fine','Due_Date'];
    public const MONEY = ['Total_Amount','Paid_Amount','Short_Amount','Total_Fine'];

    public static function read(Builder $base, Request $request, bool $notice): array
    {
        $columns = ['id','serial','recipient','subject','category','issue_date','status','courier','tracking'];
        $fields = $notice ? array_merge($columns,['plot_no'],array_slice(self::TAGS,1)) : array_merge($columns,['manual_no']);
        $rules = array_fill_keys(array_diff($fields,['id','issue_date']), 'nullable|string|max:250');
        $v = $request->validate($rules + [
            'issue_date'=>'nullable|date_format:Y-m-d',
            'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d',
            'page'=>'nullable|integer|min:1','per_page'=>'nullable|integer|in:10,25,50,100',
            'sort'=>['nullable',Rule::in($fields)],'direction'=>'nullable|in:asc,desc',
            'export'=>'nullable|boolean',
        ]);
        $q = clone $base;
        $grammar = $q->getGrammar();
        $expression = static function(string $key) use ($grammar): string {
            $tag = $key === 'plot_no' ? 'Plot_No' : $key;
            return in_array($tag,self::TAGS,true) ? $grammar->wrap('notice_data->variables->'.$tag) : $grammar->wrap($key);
        };
        foreach(array_diff($fields,['id','issue_date']) as $key) {
            if (!isset($v[$key]) || $v[$key] === '') continue;
            if (in_array($key,['category','status'],true)) $q->where($key,$v[$key]);
            else $q->whereRaw('LOWER(COALESCE('.$expression($key).", '')) LIKE ? ESCAPE '!'",[
                '%'.strtr(mb_strtolower($v[$key]),['!'=>'!!','%'=>'!%','_'=>'!_']).'%'
            ]);
        }
        if(isset($v['issue_date'])) $q->where('issue_date',$v['issue_date']);
        if(isset($v['from'])) $q->where('issue_date','>=',$v['from']);
        if(isset($v['to'])) $q->where('issue_date','<=',$v['to']);
        $sort=$v['sort']??'id';
        $expr=$expression($sort);
        if(in_array($sort,self::MONEY,true)) $expr="CAST(REPLACE(COALESCE($expr,'0'),',','') AS DECIMAL(24,2))";
        $q->orderByRaw($expr.' '.(($v['direction']??'desc')==='asc'?'ASC':'DESC'));
        if($sort!=='id') $q->orderByDesc('id');
        $select=array_merge($columns,$notice?['notice_booking_id','notice_data','snapshot']:['manual_no']);
        $present=static function($row) use ($notice) {
            if($notice){
                $data=json_decode($row->notice_data??'{}',true,512,JSON_THROW_ON_ERROR);
                foreach(self::TAGS as $tag) $row->{$tag==='Plot_No'?'plot_no':$tag}=$data['variables'][$tag]??null;
                unset($row->notice_data);
            }
            return $row;
        };
        if(!empty($v['export'])){
            $rows=$q->limit(self::EXPORT_MAX+1)->get($select);
            if($rows->count()>self::EXPORT_MAX) throw \Illuminate\Validation\ValidationException::withMessages(['export'=>'Narrow filters to at most 5,000 records before exporting.']);
            return ['data'=>$rows->map($present)->all()];
        }
        $page=$q->paginate((int)($v['per_page']??($notice?100:25)),$select,'page',(int)($v['page']??1))->through($present)->toArray();
        $page['categories']=(clone $base)->distinct()->orderBy('category')->pluck('category')->all();
        if($notice){
            $counts=(clone $base)->select('status')->selectRaw('COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate','status');
            $page['summary']=$counts->map(fn($n)=>(int)$n)->all()+['All'=>(int)$counts->sum()];
        }
        return $page;
    }
}
