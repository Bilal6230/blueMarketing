@extends('admin.layouts.master')
@section('title','Dealer Definition')
@push('style')
<style>
.dealer-directory{height:calc(100dvh - 145px);min-height:260px;display:flex;flex-direction:column}
.dealer-scroll{flex:1;min-height:0;overflow:auto}.dealer-directory table{font-size:14px;white-space:nowrap}
.dealer-directory th,.dealer-directory td{border:1px solid #c4d1df;padding:9px 12px}
.dealer-directory thead{position:sticky;top:0;background:#eaf1f9;z-index:1}
.dealer-directory .card-footer{flex-shrink:0}.dealer-form label{font-weight:600;font-size:14px}
</style>
@endpush
@section('content')
<div class="container-fluid pt-2"><div class="card dealer-directory">
<div class="card-header d-flex align-items-center"><h5 class="mb-0 mr-auto font-weight-bold">Dealer Definition</h5>
@if($mayCreate)<button class="btn btn-primary btn-sm" data-toggle="modal" data-target="#dealer-add"><i class="fas fa-plus mr-1"></i> Add Dealer</button>@endif</div>
@if(session('success'))<div class="alert alert-success m-2">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger m-2">{{ $errors->first() }}</div>@endif
<div class="dealer-scroll"><table class="table table-striped table-hover mb-0"><thead>
<tr><th>Dealer ID</th><th>Dealer Name / Agency</th><th>Phone</th><th>Permanent Account</th><th>CRM Account</th><th>Status</th><th>Actions</th></tr>
<tr><th colspan="7"><form method="get" class="form-inline"><input name="q" class="form-control form-control-sm mr-2" placeholder="Search ID, name, agency or phone" value="{{ request('q') }}">
<select name="status" class="form-control form-control-sm mr-2" onchange="this.form.submit()"><option value="">All statuses</option><option value="active" @selected(request('status')==='active')>Active</option><option value="inactive" @selected(request('status')==='inactive')>Inactive</option></select><button class="btn btn-sm btn-outline-primary mr-2">Search</button><a href="{{ route('dealers.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a></form></th></tr></thead>
<tbody>@forelse($dealers as $dealer)<tr><td>{{ $dealer->code }}</td><td>{{ $dealer->name }}<small class="d-block text-muted">{{ $dealer->agency_name }}</small></td><td>{{ $dealer->phone }}</td><td>{{ $dealer->account?->subheadAccounting?->name ?? 'Unavailable' }}</td><td>{{ $dealer->lead?->first_name }} {{ $dealer->lead?->last_name }} (#{{ $dealer->lead_id }})</td>
<td><span class="badge {{ $dealer->is_active?'badge-success':'badge-secondary' }}">{{ $dealer->is_active?'Active':'Inactive' }}</span></td>
<td><button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#dealer-view-{{ $dealer->id }}">View</button>
@can('read accounting')<a class="btn btn-sm btn-outline-secondary" href="{{ route('dealers.history',$dealer->id) }}">History</a>@endcan
@can('update dealer')<button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#dealer-edit-{{ $dealer->id }}">Edit</button>@endcan
@can('dealer status')<form method="post" action="{{ route('dealers.status',$dealer->id) }}" class="d-inline">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $dealer->is_active?0:1 }}"><button class="btn btn-sm btn-outline-secondary">{{ $dealer->is_active?'Deactivate':'Activate' }}</button></form>@endcan</td></tr>
@empty<tr><td colspan="7" class="text-center py-4 text-muted">No dealers found.</td></tr>@endforelse</tbody></table></div>
<div class="card-footer d-flex flex-wrap align-items-center justify-content-between"><span>Showing {{ $dealers->firstItem()??0 }}–{{ $dealers->lastItem()??0 }} of {{ $dealers->total() }} records</span>{{ $dealers->links('pagination::bootstrap-4') }}</div></div></div>
@if($mayCreate) @include('admin.dealers.form',['dealer'=>null,'modalId'=>'dealer-add']) @endif
@foreach($dealers as $dealer)
@can('update dealer') @include('admin.dealers.form',['modalId'=>'dealer-edit-'.$dealer->id]) @endcan
<div class="modal fade" id="dealer-view-{{ $dealer->id }}" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5>{{ $dealer->code }} — {{ $dealer->name }}</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body"><dl class="row">
@foreach(['agency_name'=>'Agency','phone'=>'Phone','whatsapp'=>'WhatsApp','address'=>'Address','cnic'=>'CNIC','ntn_number'=>'NTN','remarks'=>'Remarks'] as $field=>$label)<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $dealer->{$field} ?? '—' }}</dd>@endforeach
<dt class="col-sm-4">Permanent Account</dt><dd class="col-sm-8">{{ $dealer->account?->subheadAccounting?->name }}</dd><dt class="col-sm-4">CRM Account</dt><dd class="col-sm-8">#{{ $dealer->lead_id }} {{ $dealer->lead?->first_name }}</dd>
@foreach(['visiting_card'=>'Visiting Card','photograph'=>'Photograph','agreement'=>'Commission Agreement'] as $field=>$label)@if($dealer->{$field})<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8"><a href="{{ route('dealers.document',[$dealer->id,$field]) }}">Download</a></dd>@endif @endforeach
</dl></div><div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div></div>
@endforeach
@endsection

@push('script')
<script>
document.addEventListener('DOMContentLoaded', function(){
    const url=@json(route('dealers.options'));
    const oldForm=@json(old('dealer_form_id'));
    const oldMode=@json(old('account_mode'));
    const oldAccount=@json(old('account_id'));
    const oldLead=@json(old('lead_id'));
    const add=document.getElementById('dealer-add');
    if(add && typeof TomSelect==='function'){
        const form=add.querySelector('form'), mode=form.elements.account_mode;
        function init(select,kind){
            return new TomSelect(select,{
                valueField:'value',labelField:'text',searchField:['text'],maxOptions:30,
                preload:'focus',loadThrottle:300,shouldLoad:()=>true,
                load(query,callback){
                    fetch(url+'?'+new URLSearchParams({kind:kind,q:query}),{headers:{Accept:'application/json'}})
                        .then(r=>{if(!r.ok)throw Error('Lookup failed');return r.json();})
                        .then(r=>callback(r.items)).catch(()=>callback());
                }
            });
        }
        const account=init(form.elements.account_id,'account'), crm=init(form.elements.lead_id,'crm');
        function sync(){
            const existing=mode.value==='existing';
            form.elements.account_id.required=existing;
            if(existing)account.enable();else{account.clear(true);account.disable();}
            account.refreshState();
        }
        function restore(control,kind,id){
            if(!id)return;
            fetch(url+'?'+new URLSearchParams({kind:kind,id:id}),{headers:{Accept:'application/json'}})
                .then(r=>r.ok?r.json():{items:[]}).then(r=>{if(r.items.length){control.addOption(r.items[0]);control.setValue(String(id));}}).catch(()=>{});
        }
        mode.addEventListener('change',sync);
        if(oldForm==='dealer-add'){mode.value=oldMode==='existing'?'existing':'new';sync();if(mode.value==='existing')restore(account,'account',oldAccount);restore(crm,'crm',oldLead);}
        else sync();
    } else if(add){
        const form=add.querySelector('form');
        form.querySelector('button[type=submit]').disabled=true;
        const msg=document.createElement('p');msg.className='alert alert-warning';msg.textContent='Account search could not load. Refresh the page and try again.';form.querySelector('.modal-body').prepend(msg);
    }
    if(oldForm && /^dealer-(add|edit-[0-9]+)$/.test(oldForm) && document.getElementById(oldForm) && window.jQuery){
        window.jQuery('#'+oldForm).modal('show');
    }
});
</script>
@endpush
