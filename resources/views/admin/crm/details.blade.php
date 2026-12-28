@extends('admin.layouts.master')
@push('style')
<style>
.crm-workspace{height:calc(100dvh - 112px);min-height:0!important;overflow:hidden;display:flex;flex-direction:column}
.crm-workspace>.content-header{display:none}
.crm-workspace>.content,.crm-workspace>.content>.container-fluid,.crm-workspace>.content>.container-fluid>.row{display:flex;flex:1 1 0%;min-height:0;flex-direction:column}
.crm-workspace>.content{padding:12px 10px}
.crm-workspace>.content>.container-fluid>.row{flex-wrap:nowrap}
.crm-workspace>.content>.container-fluid>.row>.col-md-12{flex:0 0 auto;max-width:100%;min-height:0}
.crm-workspace>.content>.container-fluid>.row>.col-md-12:last-child{flex:1 1 0%;display:flex;flex-direction:column}
.crm-lead-summary,.crm-activity-card{border:1px solid #b9cbe0;border-top:3px solid #2563eb;border-radius:7px;color:#253f60}
.crm-lead-summary .card-header,.crm-activity-card .card-header{background:#f3f7fd;flex-shrink:0}
.crm-lead-summary .card-body{padding:12px 16px}
.crm-lead-summary .card-footer{padding:8px 16px;background:#fff}
.crm-activity-card{flex:1 1 0%;min-height:0;overflow:hidden;margin-bottom:0}
.crm-activity-card>.card-body{overflow:auto;min-height:0;overscroll-behavior:contain}
.crm-activity-card .timeline-item{border:1px solid #c4d2e3;border-radius:6px;background:#fff!important;box-shadow:none}
.crm-activity-card .timeline-header{background:#f4f8fd;color:#173a75!important}
.crm-activity-card .timeline-body{font-size:14px;overflow-wrap:anywhere;text-align:left;padding:14px 18px}
.crm-lead-summary .card-body{padding:10px 16px}.crm-lead-summary .card-footer{padding:6px 16px}
.crm-activity-card .timeline-header{display:flex;align-items:center;gap:12px;flex-wrap:wrap;background:#f4f8fd!important;color:#173a75!important;padding:10px 16px}
.crm-activity-card .timeline-header .badge{font-size:12px}.crm-activity-card .timeline-item>.time{float:none;display:block;text-align:right;padding:8px 16px;color:#53677c}
.crm-activity-card .timeline-body .description-block{text-align:left;margin:0;white-space:pre-wrap}
.crm-activity-card .timeline-item>.card-footer{display:none}
.crm-activity-card .timeline-item{margin-bottom:14px!important}
.crm-workspace .crm-lead-summary{margin-bottom:12px}
#modal-tambah select.tomselected,#modal-tambah select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#modal-tambah .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#modal-tambah .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
#modal-tambah .ts-wrapper.single .ts-control{padding-right:2rem}
#modal-tambah .ts-wrapper.single .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
#modal-tambah .ts-wrapper.focus .ts-control{border-color:#80bdff}
#modal-tambah .ts-wrapper .ts-control>input{font:inherit}
#modal-tambah .ts-wrapper.is-invalid .ts-control,#modal-tambah select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
#crm-share-modal select.tomselected,#crm-share-modal select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-share-modal .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#crm-share-modal .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
#crm-share-modal .ts-wrapper.single .ts-control{padding-right:2rem}
#crm-share-modal .ts-wrapper.single .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
#crm-share-modal .ts-wrapper.focus .ts-control{border-color:#80bdff}
#crm-share-modal .ts-wrapper .ts-control>input{font:inherit}
#crm-share-modal .ts-wrapper.is-invalid .ts-control,#crm-share-modal select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
#crm-delegation-modal select.tomselected,#crm-delegation-modal select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-delegation-modal .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#crm-delegation-modal .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
#crm-delegation-modal .ts-wrapper.single .ts-control{padding-right:2rem}
#crm-delegation-modal .ts-wrapper.single .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
#crm-delegation-modal .ts-wrapper.focus .ts-control{border-color:#80bdff}
#crm-delegation-modal .ts-wrapper .ts-control>input{font:inherit}
#crm-delegation-modal .ts-wrapper.is-invalid .ts-control,#crm-delegation-modal select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
</style>
@endpush
@section('content')

    <div class="content-wrapper crm-workspace">
        <!-- Content Header (Page header) -->
        <section class="content-header">
            <div class="container-fluid">

            </div><!-- /.container-fluid -->
        </section>

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-md-12">

                        <div class="card crm-lead-summary">
<div class="card-header d-flex align-items-center"><div><h5 class="mb-1">{{ $data->first_name }} {{ $data->last_name }}</h5><small>Lead #{{ $data->id }} · {{ $data->project?->project ?? 'No project' }}</small></div><a href="{{ url('admin/crm/lead') }}" class="btn btn-outline-primary btn-sm ml-auto">Back to Leads</a><button type="button" class="btn btn-outline-primary btn-sm ml-2" data-toggle="modal" data-target="#crm-delegation-modal">Delegation</button>
@if($user->can('lead search') && (int)$data->primary_owner_id!==(int)$user->id)<button type="button" class="btn btn-outline-primary btn-sm ml-2 crm-request-access" data-id="{{ $data->id }}">Request Access</button>
@endif
@if(\App\Support\Crm\LeadRecordAccess::allows($user,$data,'share'))<button type="button" class="btn btn-outline-primary btn-sm ml-2" data-toggle="modal" data-target="#crm-share-modal">Share access</button>
@endif
@if($data->primary_owner_id && ($transferEmployees??collect())->isNotEmpty())
<button type="button" class="btn btn-outline-warning btn-sm ml-2" data-toggle="modal" data-target="#crm-owner-transfer-modal">Transfer ownership</button>
<div class="modal fade" id="crm-owner-transfer-modal" tabindex="-1" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" id="crm-owner-transfer-form" action="{{ route('crm.lead.transfer-owner',['id'=>$data->id]) }}" method="POST">
@csrf<input type="hidden" name="expected_owner_id" value="{{ $data->primary_owner_id }}">
<div class="modal-header"><h5>Transfer primary ownership</h5><button type="button" class="close" data-dismiss="modal">×</button></div>
<div class="modal-body"><p class="small">The previous owner retains observer access and history.</p>
<label>New owner *</label><select class="form-control" name="target_id" required><option value="">Select employee</option>@foreach($transferEmployees as $employee) @if((int)$employee->id !== (int)$data->primary_owner_id)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endif @endforeach</select>
<label class="mt-2">Reason *</label><textarea name="reason" class="form-control" minlength="3" maxlength="1000" required></textarea></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-warning">Transfer</button></div></form></div></div>
@endif
</div>
<div class="card-body"><div class="row">
<div class="col-sm-4"><small class="text-muted">Phone number</small><div>{{ $data->phone_number }} @if(preg_match('/^[+0-9]+$/D',(string)$data->phone_number))<a class="btn btn-outline-primary btn-sm" href="tel:{{ $data->phone_number }}" title="Dial number" aria-label="Dial number"><i class="fas fa-phone"></i></a>
@endif
</div></div>
<div class="col-sm-4"><small class="text-muted">Assigned to</small><div>{{ $data->users->pluck('name')->implode(', ') ?: 'Unassigned' }}</div><small class="text-muted">Primary owner: {{ \App\Support\Crm\PrimaryLeadOwner::describe($data)['name'] ?? 'Review required' }}</small></div>
<div class="col-sm-4"><small class="text-muted">Registered</small><div>{{ \App\Services\Crm\FollowUpStatus::display($register_date) }}</div><small class="text-muted" id="crm-follow-up-summary">{{ \App\Services\Crm\FollowUpStatus::label((int)$data->follow_status,$data->follow_up ? \Carbon\Carbon::parse($data->follow_up) : null) }} @if($data->follow_up) · {{ \App\Services\Crm\FollowUpStatus::display($data->follow_up) }} @endif</small></div>
</div></div>
@if($user->can('create calllog') && (\App\Support\Crm\LeadRecordAccess::allows($user,$data,'conversation') || \App\Support\Crm\LeadRecordAccess::allows($user,$data,'follow_up')))
<div class="card-footer d-flex justify-content-end"><button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#modal-tambah" data-backdrop="static"><i class="fas fa-plus mr-1"></i> Add Activity</button></div>
@elseif($data->users->contains('id', $user->id))
<div class="card-footer text-muted small">Activity recording requires the Call Logs → Create Calllog permission and follow-up or conversation access to this lead. Ask your administrator for the appropriate access.</div>
@endif
</div>
</div>
                    <!-- /.col -->
                    <div class="col-md-12">
                        <div class="card crm-activity-card">
                            <div class="card-header p-2">
                                <ul class="nav nav-pills">
                                    <li class="nav-item"><a class="nav-link active" href="#timeline" data-toggle="tab">Time
                                            Line</a></li>
                                    @if(\App\Services\Communication\CrmWhatsAppInbox::mayRead(auth()->user(),$data))
                                    <li class="nav-item"><a class="nav-link" href="#crm-whatsapp-history" data-toggle="tab">WhatsApp</a></li>
                                    @endif
                                    @if(\App\Services\Communication\CrmEmail::mayRead(auth()->user(),$data))
                                    <li class="nav-item"><a class="nav-link" href="#crm-email" data-toggle="tab">Email</a></li>
                                    @endif
                                    @if($user->can('read booking proposal') && \App\Support\Crm\LeadRecordAccess::allows($user,$data,'proposal'))
                                    <li class="nav-item"><a class="nav-link" href="#settings" data-toggle="tab">Proposal</a></li>
                                    @endif
                                    @if(($purchaseSummary ?? null) !== null)
                                    <li class="nav-item"><a class="nav-link" href="#crm-purchases" data-toggle="tab">Purchase Summary</a></li>
                                    @endif
                                    @if(($recoverySummary ?? null) !== null)
                                    <li class="nav-item"><a class="nav-link" href="#crm-recovery" data-toggle="tab">Recovery</a></li>
                                    @endif
                                    @if(($commitments ?? null)!==null)
                                    <li class="nav-item"><a class="nav-link" href="#crm-commitments" data-toggle="tab">Reminders &amp; Commitments</a></li>
                                    @endif
                                    @if(($agencyProject ?? null)!==null)
                                    <li class="nav-item"><a class="nav-link" href="#crm-agency" data-toggle="tab">Agency Project</a></li>
                                    @endif
                                </ul>
                            </div><!-- /.card-header -->
                            <div class="card-body">
                                <div class="tab-content">

                                    <!-- /.tab-pane -->
                                    <div class="tab-pane active" id="timeline">
                                        @php($crmCalls=$data->comments->where('activity_type','call'))
                                        <div class="border rounded p-2 mb-3 small"><strong>Recorded call summary:</strong> {{ $crmCalls->count() }} structured calls · {{ $crmCalls->sum('call_duration') }} seconds total
                                        @if($crmCalls->isNotEmpty()) · Latest recorded call: {{ \App\Services\Crm\FollowUpStatus::display($crmCalls->sortByDesc('activity_at')->first()->activity_at) }} @endif
                                        <span class="text-muted"> (legacy unstructured entries excluded)</span></div>
                                        <!-- The timeline -->
                                        <div class="timeline timeline-inverse">

                                            <!-- timeline item -->

                                            @if($dealerEvents->isNotEmpty())
                                                <div class="alert alert-info">Automatic dealer activity ({{ $dealerEvents->count() }} events)</div>
                                            @foreach($dealerEvents as $event)
                                                <div><i class="fas fa-file-invoice bg-primary"></i><div class="timeline-item"><h3 class="timeline-header">System · Dealer <small>{{ $event->created_at }}</small></h3><div class="timeline-body">{{ $event->comment ?? 'Recorded event: '.$event->event_key }}</div></div></div>
                                            @endforeach
                                            @endif
                                            @foreach($crmProposals ?? [] as $createdProposal)
                                                <div><i class="fas fa-file-invoice bg-primary"></i><div class="timeline-item"><h3 class="timeline-header">Proposal · Created <small>{{ $createdProposal->created_at }}</small></h3><div class="timeline-body">{{ $createdProposal->number() }} · {{ $createdProposal->snapshot['plot']['name'] ?? '—' }}</div></div></div>
                                            @endforeach
                                            @foreach($crmProposalEvents ?? [] as $event)
                                                <div><i class="fas fa-file-invoice bg-primary"></i><div class="timeline-item"><h3 class="timeline-header">Proposal · {{ ucfirst($event->action) }} <small>{{ $event->created_at }}</small></h3><div class="timeline-body">PRP-{{ $data->project_id }}-{{ str_pad((string)($event->root_id ?? $event->proposal_id),8,'0',STR_PAD_LEFT) }}-R{{ $event->revision }} · {{ $event->reason }}</div></div></div>
                                            @endforeach
                                            @if($data->comments->isEmpty() && $dealerEvents->isEmpty() && ($crmProposalEvents ?? collect())->isEmpty() && ($crmProposals ?? collect())->isEmpty())
                                                <p class="text-muted ml-3">No recorded activity yet. Only new transactions after CRM integration generate automatic events.</p>
                                            @endif
                                            @foreach ($data->comments->whereNotIn('id',$dealerEvents->pluck('work_id')->all()) as $c)
                                                <div>
                                                    <i class="fas {{ Setting::getLogtype($c->type) }}"></i>

                                                    <div class="timeline-item">
                                                        <span class="time">
                                                            <i class="far fa-clock"></i> {{ $c->user?->name ?? 'System' }}
                                                        </span>

                                                        <h3 class="timeline-header"
                                                            style="{{ isset($c->call_status) && $c->call_status !== null ? Setting::getColorCard($c->call_status) : '' }}">
                                                            <span
                                                                class="badge {{ isset($c->call_status) && $c->call_status !== null ? Setting::getColorClass($c->call_status) : '' }}">
                                                                {{ isset($c->call_status) && $c->call_status !== null ? Setting::getCallStatus($c->call_status) : 'System activity' }}
                                                            </span>
                                                            <span
                                                                class="badge">{{ \App\Services\Crm\FollowUpStatus::display($c->created_at) }}</span>

                                                            @if (isset($c->call_status) && in_array($c->call_status, [2, 3, 7]) && !empty($c->follow_up))
                                                                <span
                                                                    class="badge {{ isset($c->call_status) && $c->call_status !== null ? Setting::getColorClass($c->call_status) : '' }} follow_time">
                                                                    {{ \App\Services\Crm\FollowUpStatus::display($c->follow_up) }}
                                                                </span>
                                                            @endif
                                                        </h3>

                                                        <div class="timeline-body">
                                                            @if($c->activity_type)
                                                                <div class="mb-2"><strong>{{ ucfirst($c->activity_type) }}</strong> · {{ \App\Services\Crm\FollowUpStatus::display($c->activity_at) }}</div>
                                                                <div><strong>Purpose:</strong> {{ $c->purpose }}</div>
                                                                <div><strong>Response:</strong> {{ $c->response }}</div>
                                                                @if($c->next_action)<div><strong>Next action:</strong> {{ $c->next_action }} · {{ \App\Services\Crm\FollowUpStatus::display($c->follow_up) }}</div>@endif
                                                                @if($c->activity_type==='call')<div><strong>Duration:</strong> {{ $c->call_duration }} seconds</div>@endif
                                                                @if($c->booking_proposal_id && ($linkedProposal=($crmProposals ?? collect())->firstWhere('id',$c->booking_proposal_id)))
                                                                <div><strong>Proposal:</strong> {{ $linkedProposal->number() }}</div>
                                                                @endif
                                                                @if($c->activity_attachment)<a href="{{ route('lead.work.attachment',$c->id) }}" class="btn btn-outline-primary btn-sm mt-2" title="Download attachment"><i class="fas fa-download"></i> Attachment</a>
@endif
                                                            @endif
                                                            <div class="description-block">{{ is_array($c->comment) ? implode(', ', $c->comment) : \App\Services\Crm\FollowUpStatus::timelineLabel($c->comment,$c->user?->name,$c->user_id ? (int)$c->user_id : null) }}</div>
                                                        </div>

                                                        <div class="card-footer">
                                                            <div class="row">
                                                                <div class="col-sm-3 col-6">
                                                                    {{-- {{ Setting::getCallStatus($c->call_status) }} --}}
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            @endforeach




                                            <div>
                                                <i class="far fa-clock bg-gray"></i>
                                            </div>
                                        </div>
                                    </div>
                                    <!-- /.tab-pane -->

                                    @if(\App\Services\Communication\CrmWhatsAppInbox::mayRead(auth()->user(),$data))
                                    <div class="tab-pane" id="crm-whatsapp-history">
                                      <p class="text-muted small">Incoming messages and private employee notes. No messages are sent from this tab. Eligible media downloads require sandbox configuration.</p>
                                      <div id="crm-wa-state" role="status"></div><div id="crm-wa-rows"></div>
                                      <button type="button" class="btn btn-outline-primary btn-sm" id="crm-wa-prev">Previous</button>
                                      <button type="button" class="btn btn-outline-primary btn-sm" id="crm-wa-next">Next</button>
                                      @can('create calllog')
                                      <form id="crm-wa-note" class="mt-3" data-ajax="off">@csrf
                                        <label for="crm-wa-body">Internal note (not sent)</label>
                                        <textarea id="crm-wa-body" name="body" class="form-control" maxlength="2000" required></textarea>
                                        <button type="submit" class="btn btn-primary btn-sm mt-2">Save internal note</button>
                                      </form>
                                      @endcan
                                    </div>
                                    @endif
                                    @if(\App\Services\Communication\CrmEmail::mayRead(auth()->user(),$data))
                                    @include('admin.crm.email_tab')
                                    @endif
                                    @if($user->can('read booking proposal') && \App\Support\Crm\LeadRecordAccess::allows($user,$data,'proposal'))
                                    <div class="tab-pane" id="settings">
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <h6 class="mb-0">Customer proposals</h6>
                                            <a class="btn btn-outline-primary btn-sm" href="{{ route('booking.workspace',['tab'=>'proposal','customer'=>$data->id]) }}">Manage proposals</a>
                                        </div>
                                        <div class="table-responsive"><table class="table table-sm table-bordered">
                                            <thead><tr><th>Proposal / revision</th><th>Plot</th><th>Validity</th><th>Total</th><th>Status</th><th>Document</th></tr></thead>
                                            <tbody>@forelse($crmProposals ?? [] as $proposal)
                                            <tr><td>{{ $proposal->number() }}</td><td>{{ $proposal->snapshot['plot']['name'] ?? '—' }}</td><td>{{ $proposal->valid_until?->toDateString() }}</td><td>{{ $proposal->total_price }}</td><td>{{ ucfirst(\App\Services\Booking\ProposalLifecycle::status($proposal)) }}</td><td>@can('print booking proposal')<a target="_blank" rel="noopener" href="{{ route('booking.documents.preview',['proposal',$proposal->id]) }}">Print / PDF</a>@endcan</td></tr>
                                            @empty<tr><td colspan="6" class="text-muted">No proposals recorded.</td></tr>@endforelse</tbody>
                                        </table></div>
                                    </div>
                                    @endif
                                    @if(($purchaseSummary ?? null) !== null)
                                    <div class="tab-pane" id="crm-purchases">
                                        @include('admin.crm.purchase_summary',['summary'=>$purchaseSummary])
                                    </div>
                                    @endif
                                    @if(($recoverySummary ?? null) !== null)
                                    <div class="tab-pane" id="crm-recovery">
                                        @include('admin.crm.recovery_summary',['summary'=>$recoverySummary])
                                    </div>
                                    @endif
                                    @if(($commitments ?? null)!==null)
                                    <div class="tab-pane" id="crm-commitments">
                                        @include('admin.crm.commitments')
                                    </div>
                                    @endif
                                    @if(($agencyProject ?? null)!==null)
                                    <div class="tab-pane" id="crm-agency">@include('admin.crm.agency_project')</div>
                                    @endif
                                    <!-- /.tab-pane -->
                                </div>
                                <!-- /.tab-content -->
                            </div><!-- /.card-body -->
                        </div>
                        <!-- /.card -->
                    </div>
                    <!-- /.col -->
                </div>
                <!-- /.row -->
            </div><!-- /.container-fluid -->
        </section>
        <!-- /.content -->
    </div>
@endsection

@section('js')
@include('admin.crm.delivery_script')
@include('admin.crm.commitment_script')
@if(\App\Services\Communication\CrmEmail::mayRead(auth()->user(),$data))
@include('admin.crm.email_script')
@endif
@if(\App\Services\Communication\CrmWhatsAppInbox::mayRead(auth()->user(),$data))
<script>
$(function(){
 const $pane=$('#crm-whatsapp-history'),$rows=$('#crm-wa-rows'),$state=$('#crm-wa-state'),$form=$('#crm-wa-note');
 let page=1,last=1,busy=false,key=null,fingerprint=null,sequence=0;
 function load(){
  const request=++sequence;$rows.empty();$state.text('Loading messages...');
  return $.getJSON(@json(route('crm.whatsapp.history',['lead'=>$data->id])),{page}).done(r=>{
   if(request!==sequence)return;
   page=r.page;last=r.last_page;$state.text(r.rows.length?'':'No messages or notes.');
   r.rows.forEach(a=>{
    const $item=$('<div class="border rounded p-2 mb-2">');
    $item.append($('<strong>').text(a.kind==='internal_note'?'Internal note':a.kind==='outbound'?'Outbound · '+a.status:'Incoming '+a.type),$('<small class="d-block text-muted">').text(a.at+' UTC'),
      $('<div>').css({'white-space':'pre-wrap','overflow-wrap':'anywhere'}).text(a.body));
    if(a.media_pending){
      @if(\App\Services\Communication\CrmWhatsAppInbox::enabled() && config('communication.whatsapp.crm_media_enabled')===true)
      $item.append($('<a class="btn btn-outline-primary btn-sm">').attr('href',@json(route('crm.whatsapp.media',['receipt'=>0])).replace(/0$/,String(a.media_receipt))).text('Download media'));
      @else
      $item.append($('<small class="text-muted">').text('Media received; download unavailable.'));
      @endif
    }
    $rows.append($item);
   });
   $('#crm-wa-prev').prop('disabled',page<=1);$('#crm-wa-next').prop('disabled',page>=last);
  }).fail(()=>{if(request===sequence){$rows.empty();$state.text('Conversation unavailable or access denied.');}});
 }
 $('a[href="#crm-whatsapp-history"]').on('shown.bs.tab',()=>load());
 $('#crm-wa-prev').on('click',()=>{if(page>1){page--;load();}});
 $('#crm-wa-next').on('click',()=>{if(page<last){page++;load();}});
 $form.on('submit',function(e){
  e.preventDefault();if(busy||!$.blueUiFeedback||!$.blueValidationFeedback||!$.blueUiFeedback.available())return;
  if(!$.blueUiFeedback.validate($form))return;
  const body=$form.find('[name=body]').val();
  if(!window.crypto?.randomUUID)return;
  if(fingerprint!==body){key=crypto.randomUUID();fingerprint=body;}
  busy=true;const $button=$form.find(':submit').prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save private internal note?',confirmText:'Save'}).then(ok=>{
   if(!ok)return;
   return $.ajax({url:@json(route('crm.whatsapp.note',['lead'=>$data->id])),method:'POST',
    data:{body,key,_token:@json(csrf_token())},headers:{Accept:'application/json'}}).then(()=>{
      $form[0].reset();key=null;fingerprint=null;page=1;load();$.blueUiFeedback.notify('success','Internal note saved.');
    },x=>$.blueUiFeedback.failure($form,x,'Note could not be saved.'));
  }).finally(()=>{busy=false;$button.prop('disabled',false);});
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-wa-history',()=> $pane.hasClass('active')?load():$.Deferred().resolve().promise(),()=>!busy);
});
</script>
@endif
@include('admin.crm.delegation_script')
@include('admin.crm.access_request_script')
<script>
$(function(){
 const $transfer=$('#crm-owner-transfer-form');
 $transfer.on('submit',function(e){
  e.preventDefault(); if($transfer.data('busy')||!$.blueUiFeedback.validate($transfer))return;
  const $button=$transfer.find(':submit').prop('disabled',true);$transfer.data('busy',true);
  $.blueUiFeedback.confirm({title:'Transfer primary ownership?',confirmText:'Transfer'}).then(ok=>{
   if(!ok)return;
   return $.ajax({url:$transfer.attr('action'),method:'POST',data:$transfer.serialize(),headers:{Accept:'application/json'}})
     .done(()=>window.location.reload()).fail(xhr=>$.blueUiFeedback.failure($transfer,xhr,'Ownership could not be transferred.'));
  }).finally(()=>{$transfer.data('busy',false);$button.prop('disabled',false);});
 });
 const $share=$('#crm-share-form');
 $('#crm-share-modal').on('shown.bs.modal',function(){if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($share.find('select'));});
 $share.on('submit',function(e){
  e.preventDefault();if($share.data('busy'))return;
  if(!$.blueUiFeedback||!window.Swal){$share.find(':submit').prop('disabled',true);$share.find('.modal-body').prepend($('<div class="alert alert-danger">').text('Action feedback unavailable. Reload the page.'));return;}
  if(!$share.find('[name=employee_id]').val()){$.blueValidationFeedback.showFields([{field:$share.find('[name=employee_id]')[0],message:'Select an employee.'}]);$.blueUiFeedback.notify('error','Select an employee.');return;}
  const $button=$share.find(':submit');$share.data('busy',true);$button.prop('disabled',true);
  const release=()=>{$share.data('busy',false);$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Change lead access?',confirmText:'Yes, Save'}).then(function(ok){
   if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url:$share.attr('action'),method:'POST',data:$share.serialize(),dataType:'json',headers:{Accept:'application/json'}})
   .done(function(resp){if(resp.success!==true){$.blueUiFeedback.notify('error','Access not saved.');return;}
    const $current=$('#crm-share-current').empty();resp.assignments.forEach(a=>$current.append($('<div>').text(a.name+' — '+a.level)));
    $('#crm-share-modal').modal('hide');$.blueUiFeedback.notify('success',resp.message);
   }).fail(xhr=>$.blueUiFeedback.failure($share,xhr,'Access could not be updated.')).always(release);
  },release);
 });
 const $form=$('#modal-tambah form').attr('novalidate',true);
 if($.blueModuleSync)$.blueModuleSync.register('crm-work-timeline',function(){
   return $.get(window.location.pathname+window.location.search).done(function(html){
     const $page=$('<div>').append($.parseHTML(html,document,false));
     const $next=$page.find('#timeline');
     if($next.length)$('#timeline').html($next.html());
     const $status=$page.find('#crm-follow-up-summary');
     if($status.length)$('#crm-follow-up-summary').text($status.text());
   });
 },()=>!$('.modal.show,.swal2-container:visible').length&&!$form.data('busy'));
 function syncActivity(){const call=$form.find('[name=activity_type]').val()==='call';$form.find('.crm-duration').toggle(call).find('input').prop('disabled',!call);}
 $form.on('change','[name=activity_type]',syncActivity);
 $('#modal-tambah').on('shown.bs.modal',function(){syncActivity();if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select'));});
 syncActivity();
 $form.on('submit.crmLog',function(e){
  e.preventDefault();if($form.data('busy'))return;
  const $button=$form.find(':submit'),kind=$form.find('[name=activity_type]').val(),status=Number($form.find('[name=call_status]').val());
  let required='[name=activity_type],[name=activity_at],[name=purpose],[name=response],[name=call_status],[name=comment]';
  if(kind==='call')required+=',[name=call_duration]';
  if([2,3,6,7,8].includes(status))required+=',[name=next_action],[name=follow_up]';
  const $bad=$form.find(required).filter(function(){
   const v=$.trim($(this).val()||'');return !v||(this.name==='call_duration'&&(!Number.isInteger(Number(v))||Number(v)<0||Number(v)>86400));
  });
  if($bad.length){$.blueValidationFeedback.showFields($bad.toArray().map(field=>({field:field,message:'Enter a valid value.'})));$.blueUiFeedback.notify('error','Please correct the highlighted fields.','Validation failed');return;}
  $form.data('busy',true);$button.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save activity?',confirmText:'Yes, Save'}).then(function(ok){
   if(!ok){$form.data('busy',false);$button.prop('disabled',false);return;}
   $.blueUiFeedback.processing();
   $.ajax({url:$form.attr('action'),method:'POST',data:new FormData($form[0]),processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json'}})
   .done(function(resp){
    if(resp.success!==true){$.blueUiFeedback.notify('error',resp.message);return;}
    $('#modal-tambah').modal('hide');$form[0].reset();$form.find('select').each(function(){if(this.tomselect)this.tomselect.sync();});syncActivity();
    $.get(window.location.href).done(function(html){
     const $page=$('<div>').append($.parseHTML(html,document,false));
     const $next=$page.find('#timeline');
     if($next.length)$('#timeline').html($next.html());
     const $status=$page.find('#crm-follow-up-summary');
     if($status.length)$('#crm-follow-up-summary').text($status.text());
     $.blueUiFeedback.notify('success',resp.message);
    }).fail(()=>$.blueUiFeedback.notify('warning','Activity saved. Refresh the timeline to view it.'));
   }).fail(xhr=>$.blueUiFeedback.failure($form,xhr,'Activity could not be saved.'))
   .always(()=>{$form.data('busy',false);$button.prop('disabled',false);});
  },function(){$form.data('busy',false);$button.prop('disabled',false);});
 });
});
</script>
    <script>
        $(document).ready(function() {
            $(document).on("click", '.btn-edit', function() {
                let id = $(this).attr("data-id");
                $('#modal-loading').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
                $.ajax({
                    url: "{{ route('user.show') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: {
                        id: id,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(data) {
                        console.log(data);
                        var data = data.data;
                        $("#name").val(data.name);
                        $("#email").val(data.email);
                        $("#old_email").val(data.email);
                        $("#role").val(data.role);
                        $("#gender").val(data.gender);
                        $("#nic_number").val(data.nic_number);
                        $("#phone_number").val(data.phone_number);
                        $("#department").val(data.department);
                        $("#address").val(data.address);
                        $("#follow_id").val(data.follow_id);

                        $("#id").val(data.id);
                        $('#modal-loading').modal('hide');
                        $('#modal-edit').modal({
                            backdrop: 'static',
                            keyboard: false,
                            show: true
                        });
                    },
                });
            });

            $(document).on("click", '.btn-delete', function() {
                let id = $(this).attr("data-id");
                let name = $(this).attr("data-name");
                $("#did").val(id);
                $("#delete-data").html(name);
                $('#modal-delete').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        });
    </script>
@endsection

@section('modal')
@include('admin.crm.delivery_modal')
@include('admin.crm.commitment_modals')
@include('admin.crm.delegation_modal')
@if($user->can('lead search'))
@include('admin.crm.access_request_modal')
@endif
@if(\App\Support\Crm\LeadRecordAccess::allows($user,$data,'share'))
<div class="modal fade" id="crm-share-modal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form id="crm-share-form" action="{{ route('crm.lead.share',$data->id) }}" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title">Share lead access</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body">
<div id="crm-share-current" class="mb-3">@foreach(\App\Support\Crm\LeadRecordAccess::assignments($data) as $assignment)<div>{{ $assignment['name'] }} — {{ $assignment['level'] }}</div>@endforeach</div>
<div class="form-group"><label>Employee</label><select class="form-control" name="employee_id"><option value="">Select employee</option>@foreach(\App\Models\User::where('project_id',$data->project_id)->where('status_id',1)->whereNull('deleted_at')->orderBy('name')->get() as $employee)@if($employee->can('read lead') && (int)$employee->id!==(int)$data->primary_owner_id && (int)$employee->id!==(int)$user->id)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endif @endforeach</select></div>
<div class="form-group"><label>Access level</label><select name="level" class="form-control"><option value="observer">Observer</option><option value="follow_up">Follow-up collaborator</option><option value="conversation">Conversation collaborator</option><option value="proposal">Proposal collaborator</option><option value="full">Full collaborator</option><option value="revoke">Revoke access</option></select></div></div>
<div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button><button type="submit" class="btn btn-primary">Save</button></div></form></div></div></div>
@endif
    {{-- Modal Add --}}
    @if($user->can('create calllog') && (\App\Support\Crm\LeadRecordAccess::allows($user,$data,'conversation') || \App\Support\Crm\LeadRecordAccess::allows($user,$data,'follow_up')))
    <div class="modal fade" id="modal-tambah">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Record Activity</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('lead.work.store') }}" method="POST" enctype="multipart/form-data" novalidate>
                @csrf
                <div class="modal-body">
                    <input type="hidden" name="lead_id" value="{{ $data->id }}">
                    <div class="row">
                        <div class="form-group col-md-3"><label>Activity Type *</label><select class="form-control" name="activity_type"><option value="">Select</option>@foreach(\App\Support\Crm\StructuredActivity::TYPES as $type)<option value="{{ $type }}">{{ ucfirst($type) }}</option>@endforeach</select></div>
                        <div class="form-group col-md-3"><label>Activity Time (PKT) *</label><input class="form-control" type="datetime-local" name="activity_at" value="{{ now()->format('Y-m-d\\TH:i') }}"></div>
                        <div class="form-group col-md-3"><label>Outcome *</label><select class="form-control" name="call_status"><option value="">Select</option>@foreach(\App\Services\Crm\FollowUpStatus::VALUES as $status)<option value="{{ $status }}">{{ Setting::getCallStatus($status) }}</option>@endforeach</select></div>
                        <div class="form-group col-md-3 crm-duration"><label>Call Duration (seconds) *</label><input class="form-control" type="number" min="0" max="86400" step="1" name="call_duration"></div>
                        <div class="form-group col-md-6"><label>Purpose *</label><input class="form-control" name="purpose" maxlength="160"></div>
                        <div class="form-group col-md-6"><label>Response *</label><input class="form-control" name="response" maxlength="1000"></div>
                        <div class="form-group col-12"><label>Details *</label><textarea class="form-control" name="comment" maxlength="4000" rows="3"></textarea></div>
                        @if(($crmProposals ?? collect())->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasColumn('works','booking_proposal_id'))
                        <div class="form-group col-12"><label>Related proposal revision (optional)</label><select class="form-control" name="booking_proposal_id"><option value="">None</option>@foreach($crmProposals as $proposal)<option value="{{ $proposal->id }}">{{ $proposal->number() }} · {{ $proposal->snapshot['plot']['name'] ?? '—' }}</option>@endforeach</select></div>
                        @endif
                        <div class="form-group col-md-6"><label>Next Action (required for open lead)</label><input class="form-control" name="next_action" maxlength="500"></div>
                        <div class="form-group col-md-6"><label>Next Follow-up Time (PKT; required for open lead)</label><input class="form-control" type="datetime-local" name="follow_up"></div>
                        <div class="form-group col-12"><label>Attachment (PDF/JPG/PNG, max 5 MB)</label><input class="form-control" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"></div>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
    {{-- Modal Update --}}
    @endif
    <div class="modal fade" id="modal-edit">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Edit User</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('crm.lead.update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="input-group">
                            <label>First Name</label>
                            <div class="input-group">
                                <input type="text" class="form-control @error('name') is-invalid @enderror"
                                    placeholder="Name" name="name" id="name" value="{{ old('name') }}">
                                @error('name')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="input-group">
                            <label>Email</label>
                            <div class="input-group">
                                <input type="email" class="form-control @error('email') is-invalid @enderror"
                                    placeholder="Email" name="email" id="email" value="{{ old('email') }}">
                                @error('email')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="input-group">
                            <label>Gender</label>
                            <div class="input-group">
                                <select class="form-control" name="gender" id="gender">
                                    <option value="male">Male</option>
                                    <option value="female">Female</option>
                                </select>
                                @error('gender')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="input-group">
                            <label>Nic Number</label>
                            <div class="input-group">
                                <input type="number" class="form-control @error('nic_number') is-invalid @enderror"
                                    placeholder="NIC " name="nic_number" id="nic_number"
                                    value="{{ old('nic_number') }}">
                                @error('nic_number')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="input-group">
                            <label>Phone Number</label>
                            <div class="input-group">
                                <input type="number" class="form-control @error('phone_number') is-invalid @enderror"
                                    placeholder="Phone Number" name="phone_number" id="phone_number"
                                    value="{{ old('phone_number') }}">
                                @error('phone_number')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="input-group">
                            <label>Department</label>
                            <div class="input-group">
                                <input type="text" class="form-control @error('department') is-invalid @enderror"
                                    placeholder="Department" name="department" id="department"
                                    value="{{ old('department') }}">
                                @error('department')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="input-group">
                            <label>Address</label>
                            <div class="input-group">
                                <input type="text" class="form-control @error('address') is-invalid @enderror"
                                    placeholder="Address" name="address" id="address" value="{{ old('address') }}">
                                @error('address')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="input-group">
                            <label>Profile Image</label>
                            <div class="input-group">
                                <input type="file" class="form-control @error('avatar') is-invalid @enderror"
                                    placeholder="avatar" name="avatar" value="{{ old('avatar') }}">
                                @error('avatar')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="input-group">
                            <label>Password</label>
                            <div class="input-group">
                                <input type="password" class="form-control @error('password') is-invalid @enderror"
                                    placeholder="Password" name="password" value="{{ old('password') }}">
                                @error('password')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                        <div class="input-group">
                            <label>Role</label>
                            <div class="input-group">
                                <select class="form-control" name="role" id="role">
                                    @foreach ($role as $i)
                                        <option value="{{ $i->name }}">{{ $i->name }}</option>
                                    @endforeach
                                </select>
                                @error('role')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <input type="hidden" name="id" id="id">
                    <input type="hidden" name="old_email" id="old_email">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
    {{-- Modal delete --}}
    <div class="modal fade" id="modal-delete">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Clear Data</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('user.destroy') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('DELETE')
                        <p class="modal-text">Are you sure you want to delete? <b id="delete-data"></b></p>
                        <input type="hidden" name="id" id="did">
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Save</button>
                </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
@endsection
