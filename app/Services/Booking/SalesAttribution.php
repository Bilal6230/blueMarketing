<?php

namespace App\Services\Booking;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Explicit sales credit is distinct from the operator who created the record. */
final class SalesAttribution
{
    public static function options(User $actor, int $project)
    {
        $key='booking-sales-employees:'.$actor->id.':'.$project;
        $cache=request()->isMethod('GET');
        if($cache&&request()->attributes->has($key))return request()->attributes->get($key);
        $users=User::where('project_id',$project)->where('status_id',1)
            ->when(!$actor->hasRole('superadmin') && !$actor->can('assign lead'),fn($q)=>$q->whereKey($actor->id))
            ->orderBy('name')->get(['id','name']);
        if($cache)request()->attributes->set($key,$users);
        return $users;
    }

    public static function resolve(User $actor, int $project, mixed $requested, ?array $previous): ?array
    {
        $id=$requested===null || $requested==='' ? null : (int)$requested;
        if ($id===($previous['user_id']??null)) return $previous;
        // A non-assigner cannot overwrite or erase another employee's sales credit.
        if (!$actor->hasRole('superadmin') && !$actor->can('assign lead')
            && (($previous && (int)$previous['user_id']!==(int)$actor->id) || ($id && $id!==(int)$actor->id))) {
            abort(403,'You do not have permission to change another employee’s sales attribution.');
        }
        if ($id===null) return null;
        $user=User::where('project_id',$project)->where('status_id',1)->lockForUpdate()->find($id,['id','name']);
        if (!$user) throw ValidationException::withMessages(['sales_employee_id'=>'Select an active employee in the selected project.']);
        return ['user_id'=>(int)$user->id,'name'=>$user->name,'recorded_by'=>(int)$actor->id,'recorded_at'=>now()->toDateTimeString()];
    }
}
