<?php

namespace App\Http\Controllers;

use App\Models\AccountType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountTypeController extends Controller
{
    private function projectId(): int
    {
        $id = (int) getSelectedTown();
        abort_unless($id > 0, 400, 'Select a project first.');
        if (!auth()->user()->hasRole('superadmin')) {
            abort_unless((int) auth()->user()->project_id === $id, 403);
        }
        return $id;
    }

    public function index()
    {
        $id = $this->projectId();
        return response()->json(['types' => AccountType::query()
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $id))
            ->orderByRaw('project_id IS NOT NULL')->orderBy('name')->get()
            // Retained obsolete baseline types remain in DB for historical
            // compatibility but must not clutter the new client chart UI.
            ->filter(fn ($type) => !(
                $type->project_id === null && !$type->default_code
                && (int)$type->status === 0
                && in_array($type->name,
                    ['Assets','Owner','Recovery','Expense','Amanat Payments'], true)
            ))
            ->values()
            ->map(fn ($type) => [
                'id' => $type->id, 'name' => $type->name, 'status' => (int) $type->status,
                'global' => $type->project_id === null,
            ])]);
    }

    public function store(Request $request)
    {
        $projectId = $this->projectId();
        $data = $request->validate([
            'name' => ['required','string','max:80','not_in:Pending', 'not_regex:/^please\\s+update$/i'],
        ]);
        $name = trim($data['name']);
        abort_if($name === '', 422, 'Enter a type name.');
        $exists = AccountType::query()
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $projectId))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists();
        abort_if($exists, 422, 'This type already exists for the project.');
        $type = DB::transaction(function () use ($name, $projectId) {
            // Legacy account_types uses explicit numeric IDs; serialize allocation
            // against the highest row, without altering existing primary keys.
            $last = AccountType::query()->orderByDesc('id')->lockForUpdate()->first(['id']);
            return AccountType::create([
                'id' => (int) ($last?->id ?? 0) + 1,
                'name' => $name, 'status'=>1, 'project_id'=>$projectId,
            ]);
        });
        return response()->json(['message'=>'Type created.','type'=>$type],201);
    }

    public function update(Request $request, AccountType $type)
    {
        $id = $this->projectId();
        // Global defaults are editable from any authorized project; their scope
        // stays NULL, so edits intentionally apply to all projects.
        abort_unless($type->project_id === null || (int) $type->project_id === $id,
            403, 'You cannot edit another project\'s account type.');
        $data = $request->validate([
            'name' => ['required','string','max:80','not_in:Pending', 'not_regex:/^please\\s+update$/i'],
            'status' => ['required','boolean'],
        ]);
        $name=trim($data['name']);
        abort_if($name === '',422,'Enter a type name.');
        abort_if(AccountType::query()->where('id', '!=', $type->id)
            ->where(fn($q)=>$q->whereNull('project_id')->orWhere('project_id',$id))
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists(),422,'This type already exists.');
        $type->update(['name'=>$name,'status'=>$data['status']]);
        return response()->json(['message'=>'Type updated.','type'=>$type]);
    }

    public function destroy(AccountType $type)
    {
        $projectId = $this->projectId();
        abort_unless((int) $type->project_id === $projectId,403,'Global types cannot be deleted.');
        $used = DB::table('project_head_account_types')->where('account_type_id',$type->id)->exists()
            || DB::table('head_accountings')->where('acct_type',$type->id)->exists();
        abort_if($used,409,'This type is assigned to accounts. Deactivate it instead.');
        $type->delete();
        return response()->json(['message'=>'Unused type deleted.']);
    }
}
