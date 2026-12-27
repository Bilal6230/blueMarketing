@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}">
<style>
/* Lead header only: preserve shared directory styling and allow whole actions to wrap. */
.bm-lead-directory .bm-lead-header{display:flex;align-items:center;gap:8px 16px;flex-wrap:wrap;min-width:0}
.bm-lead-directory .bm-lead-header h1{flex:0 0 auto;white-space:nowrap}
.bm-lead-directory .bm-lead-toolbar{display:flex;flex:1 1 auto;min-width:0;max-width:100%;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:6px}
.bm-lead-directory .bm-lead-toolbar>.btn{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;white-space:nowrap;min-height:31px;font-size:12px;line-height:1.5}
.bm-lead-directory .bm-lead-toolbar>.form-control{flex:0 0 140px;width:140px;max-width:100%;min-height:31px}
@media(max-width:767.98px){.bm-lead-directory .bm-lead-toolbar{flex-basis:100%;justify-content:flex-start}}
#modal-tambah .modal-dialog,#modal-edit .modal-dialog{max-width:1280px;width:calc(100% - 32px);margin:12px auto}
#modal-tambah .modal-content,#modal-edit .modal-content{max-height:calc(100dvh - 40px)}
.lead-form{display:flex;flex-direction:column;min-height:0;max-height:calc(100dvh - 40px)}
.lead-form .modal-body{overflow:auto;min-height:0}
.lead-form .modal-header,.lead-form .modal-footer{flex-shrink:0}
.lead-form .crm-compact-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:6px 12px;padding:10px 14px;align-content:start;align-items:start}
.lead-form .crm-compact-field,.lead-form .crm-compact-address{min-width:0}
.lead-form .crm-compact-address{grid-column:span 2}
.lead-form .crm-compact-notes{grid-column:1/-1}
.lead-form .crm-compact-grid .form-group{margin-bottom:0}
.lead-form .crm-compact-grid label{display:block;width:100%;margin-bottom:3px;font-size:.875rem}
.lead-form .crm-compact-grid .input-group{width:100%}
.lead-form .crm-compact-grid select.tomselected,.lead-form .crm-compact-grid select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
/* Tom Select copies form-control onto its wrapper. Only the inner control
   paints the field, matching the existing finance modal convention. */
.lead-form .crm-compact-grid .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
.lead-form .crm-compact-grid .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
/* The review modal uses the same one-border Tom Select contract. */
#crm-identity-review-modal select.tomselected,#crm-identity-review-modal select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-identity-review-modal .ts-wrapper{display:block!important;width:100%!important;border:0!important;padding:0!important;height:auto!important;min-height:0!important;background:transparent!important;box-shadow:none!important}
#crm-identity-review-modal .ts-wrapper .ts-control{border:1px solid #ced4da;border-radius:.25rem;padding:.375rem .75rem;min-height:calc(2.25rem + 2px);background:#fff}
#crm-identity-review-modal .ts-wrapper.is-invalid .ts-control,#crm-identity-review-modal select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
.lead-form .crm-compact-grid .ts-wrapper.single .ts-control{padding-right:2rem}
.lead-form .crm-compact-grid .ts-wrapper.single .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
.lead-form .crm-compact-grid .ts-wrapper.focus .ts-control{border-color:#80bdff}
.lead-form .crm-compact-grid .ts-wrapper .ts-control>input{font:inherit}
.lead-form .crm-compact-grid .ts-wrapper.plugin-remove_button .item{max-width:100%;white-space:normal;overflow-wrap:anywhere}
.lead-form .crm-compact-grid .ts-wrapper.plugin-remove_button .item .remove{display:inline-block;min-width:20px;padding:0 5px;text-align:center;color:#495057;font-weight:600;cursor:pointer;border-left:1px solid #ced4da;text-decoration:none}
.lead-form .crm-compact-grid .ts-wrapper.plugin-remove_button .item .remove:hover,.lead-form .crm-compact-grid .ts-wrapper.plugin-remove_button .item .remove:focus{color:#b91c1c;background:#fee2e2}
.lead-form .crm-section-heading{grid-column:1/-1;margin:0;padding:5px 0 3px;font-size:.875rem;font-weight:600;border-bottom:1px solid #e4e8ed}
.lead-form .crm-section-heading:not(:first-child){margin-top:4px}
.lead-form .crm-compact-grid .ts-wrapper.is-invalid .ts-control,.lead-form .crm-compact-grid select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
.lead-form .crm-compact-grid textarea{min-height:46px;resize:vertical}
.lead-form .modal-header,.lead-form .modal-footer{padding:10px 14px}
@media(max-width:991px){.lead-form .crm-compact-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:575px){.lead-form .crm-compact-grid{grid-template-columns:minmax(0,1fr)}.lead-form .crm-compact-address{grid-column:1/-1}}

@keyframes blueValidationShake{0%,100%{transform:translateX(0)}20%,60%{transform:translateX(-5px)}40%,80%{transform:translateX(5px)}}
.blue-validation-shake{animation:blueValidationShake .38s ease-in-out}
@media(prefers-reduced-motion:reduce){.blue-validation-shake{animation:none}}
#crm-observations select.tomselected,#crm-observations select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-observations .ts-wrapper{display:block!important;width:100%!important;border:0!important;padding:0!important;height:auto!important;min-height:0!important;background:transparent!important;box-shadow:none!important}
#crm-observations .ts-wrapper .ts-control{border:1px solid #ced4da;border-radius:.25rem;padding:.375rem .75rem;min-height:calc(2.25rem + 2px);background:#fff}
#crm-observations .ts-wrapper.is-invalid .ts-control,#crm-observations select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
</style>
@endpush
@section('content')
    <div class="content-wrapper bm-modern-accounts bm-lead-directory" data-account-kind="lead">
<div class="content-header"><div class="container-fluid"><div class="bm-lead-header"><h1 class="m-0">Lead Setup</h1><div class="bm-lead-toolbar">
<select class="form-control form-control-sm"  id="filter" aria-label="Lead scope">@foreach(['all'=>'All Leads','schedule'=>'Schedule Now','today'=>'Add Today'] as $key=>$label)<option value="{{ $key }}" @selected(request('filter','all')===$key)>{{ $label }}</option>@endforeach</select>
@if(\App\Services\Communication\LeadApprovalNotifications::mayApprove(auth()->user(),(int)getSelectedTown()))
<a href="{{ route('approvals.leads.index') }}" class="btn btn-outline-primary btn-sm">Lead Approvals</a>
@endif
<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#crm-observations">Observation</button>
<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#crm-my-discontinue">Discontinue Requests</button>
@if(auth()->user()->hasRole('superadmin'))
<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#crm-distribution">Distribution</button>
<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#crm-capture-settings">Lead Integrations</button>
@endif
@if(auth()->user()->hasRole('superadmin'))<a href="{{ route('crm.whatsapp.review') }}" class="btn btn-outline-primary btn-sm">WhatsApp Reviews</a>@endif
<a href="{{ route('crm.dashboard') }}" class="btn btn-outline-primary btn-sm">CRM Dashboard</a>
<a href="{{ route('crm.pipeline') }}" class="btn btn-outline-primary btn-sm">Sales Pipeline</a>
@if(auth()->user()->hasRole('superadmin') && auth()->user()->can('update setting'))<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#crm-catalog-modal">CRM Settings</button>@endif
@if(app(\App\Support\Crm\IntakeWorkflow::class)->mayReview(auth()->user(),(int)getSelectedTown()))<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#crm-identity-review-modal">Identity Reviews</button>@endif
<a href="{{ route('crm.customers.index') }}" class="btn btn-outline-primary btn-sm">Customers</a>
@can('create lead')<button type="button" class="btn btn-primary btn-sm bm-account-new" data-toggle="modal" data-target="#modal-tambah"><i class="fas fa-plus mr-1"></i> Add Lead</button>@endcan
</div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-lead-query-filters="{{ request('lead_filters','{}') }}" data-lead-query-dates="{{ request('lead_dates','{}') }}" data-lead-total="{{ $total }}" data-lead-page="{{ $page }}" data-lead-length="{{ $length }}" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory"><thead><tr>@foreach(['#','Name','1st Mobile Number','Status','Project','Assign To','Business','Schedule Date'] as $label)<th @if(in_array($label,['Name','Project','Assign To'],true)) data-filter="choices" @endif>{{ $label }}</th>@endforeach @canany(['update lead','delete lead'])<th>Action</th>@endcanany</tr></thead>
<tbody>
                                        @include('admin.crm.lead_rows')
                                    </tbody>
</table></div><div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small>Loading records...</small></div></div>
</div></div></div></div></section></div>
@endsection

@section('js')
@if(auth()->user()->hasRole('superadmin'))
@include('admin.crm.capture_settings_script')
@include('admin.crm.distribution_script')
@endif
@include('admin.crm.observation_script')
<script src="{{ asset('js/modern-account-directory.js') }}?v=retest-crm-labels"></script>
    <script>
        $(document).ready(function() {
            const createForm = $('#lead-create-form');
            let intakeFingerprint=null,intakeKey=null;
            function intakeData($form){
                const data=new FormData($form[0]);
                if($form[0].id==='lead-create-form'){
                    const fingerprint=JSON.stringify($form.serializeArray());
                    if(fingerprint!==intakeFingerprint){
                        intakeFingerprint=fingerprint;
                        intakeKey=window.crypto.randomUUID ? window.crypto.randomUUID() :
                            '10000000-1000-4000-8000-100000000000'.replace(/[018]/g,c=>(Number(c)^window.crypto.getRandomValues(new Uint8Array(1))[0]&15>>Number(c)/4).toString(16));
                    }
                    data.append('intake_key',intakeKey);
                }
                return data;
            }
            const $reviewModal=$('#crm-identity-review-modal'),$reviewRows=$reviewModal.find('.crm-review-rows');
            let reviewPage=1;
            function loadReviews(page){
                $reviewRows.find('select').each(function(){if(this.tomselect)this.tomselect.destroy();});
                $reviewRows.empty().append($('<p>').text('Loading identity reviews...'));
                return $.getJSON(@json(route('crm.identity.reviews')),{page:page}).then(function(resp){
                    reviewPage=resp.page;$reviewRows.empty();
                    $reviewModal.find('.crm-review-page').text(resp.page+' / '+resp.last_page);
                    $reviewModal.find('.crm-review-prev').prop('disabled',resp.page<=1);
                    $reviewModal.find('.crm-review-next').prop('disabled',resp.page>=resp.last_page);
                    if(!resp.rows.length)$reviewRows.append($('<p>').text('No pending identity reviews.'));
                    $.each(resp.rows,function(_,r){
                        const $form=$('<form>',{class:'border rounded p-3 mb-2 crm-review-form',novalidate:true}).data('id',r.id);
                        $form.append($('<h6>').text('Review #'+r.id+' — '+r.submitted_at));
                        const $details=$('<div>',{class:'small mb-2'});
                        $.each(r.submitted,function(k,value){if(value)$details.append($('<div>').text(k.replace(/_/g,' ')+': '+value));});
                        $form.append($details);
                        const $target=$('<select>',{name:'target_id',class:'form-control mb-2'}).append($('<option>',{value:'',text:'Choose canonical customer'}));
                        const $aliases=$('<div>',{class:'form-group'});
                        $.each(r.candidates,function(_,c){
                            const label='#'+c.id+' '+c.name+' | '+(c.phone||'')+' | '+(c.email||'')+' | '+(c.cnic||'');
                            if(c.id===c.canonical_id)$target.append($('<option>',{value:c.id,text:label}));
                            if(c.id===c.canonical_id)$aliases.append($('<label>',{class:'d-block'}).append($('<input>',{type:'checkbox',name:'aliases[]',value:c.id}),' '+label));
                        });
                        $form.append($('<label>').text('Record inquiry on'),$target,$('<label>').text('Optional: link other verified duplicate records (original history stays intact)'),$aliases);
                        $form.append($('<button>',{type:'button',class:'btn btn-success btn-sm mr-2 crm-review-action',text:'Approve',disabled:r.own||!r.candidates.length}).data('decision','approve'),
                            $('<button>',{type:'button',class:'btn btn-outline-danger btn-sm crm-review-action',text:'Reject',disabled:r.own}).data('decision','reject'));
                        if(r.own)$form.append($('<p>',{class:'small text-muted'}).text('Another authorized reviewer must decide.'));
                        $reviewRows.append($form);
                        if($.financeVoucherFeedback)$.financeVoucherFeedback.enhanceSelects($target);
                    });
                },function(xhr){$reviewRows.empty().append($('<p>',{class:'text-danger'}).text('Identity reviews could not be loaded.'));
                    if($.blueUiFeedback)$.blueUiFeedback.failure($reviewModal,xhr,'Identity reviews could not be loaded.');});
            }
            $reviewModal.on('show.bs.modal',()=>loadReviews(1));
            if($reviewModal.length && @json(request('identity_reviews')==='1'))$reviewModal.modal('show');
            $reviewModal.on('click','.crm-review-prev',()=>loadReviews(reviewPage-1));
            $reviewModal.on('click','.crm-review-next',()=>loadReviews(reviewPage+1));
            $reviewModal.on('click','.crm-review-action',function(){
                const $button=$(this),$form=$button.closest('form'),decision=$button.data('decision');
                if($form.data('busy'))return;
                if(!$.blueUiFeedback || !$.blueValidationFeedback || !$.blueUiFeedback.available()){
                    $form.find('.crm-review-feedback-error').remove();
                    $form.prepend($('<div>',{class:'alert alert-danger crm-review-feedback-error'}).text('Required validation feedback is unavailable. Refresh before saving.'));
                    return;
                }
                $.blueValidationFeedback.clear($form);
                const target=$form.find('[name=target_id]').val();
                const errors={};
                if(decision==='approve'&&!target)errors.target_id=['Choose a canonical customer.'];
                if(decision==='approve'&&$form.find('[name="aliases[]"]:checked').toArray().some(el=>String($(el).val())===String(target)))errors.aliases=['Do not select the canonical customer as its own duplicate.'];
                if(Object.keys(errors).length){
                    $.blueValidationFeedback.showErrors($form,errors);
                    $.blueUiFeedback.notify('error',Object.values(errors).map(x=>x[0]).join(' '),'Validation failed');return;
                }
                $form.data('busy',true);
                $.blueUiFeedback.confirm({title:decision==='approve'?'Approve identity review?':'Reject identity review?',confirmText:'Confirm'}).then(function(ok){
                    if(!ok)return;
                    $button.prop('disabled',true);
                    return $.ajax({url:@json(route('crm.identity.reviews'))+'/'+$form.data('id'),method:'POST',
                        data:$form.serialize()+'&decision='+decision+'&_token='+encodeURIComponent(@json(csrf_token())),headers:{Accept:'application/json'}})
                        .then(function(resp){if(resp.success===true){$.blueUiFeedback.notify('success',resp.message);return loadReviews(reviewPage);}$.blueUiFeedback.notify('error',resp.message||'The server did not confirm the decision.');},
                            xhr=>$.blueUiFeedback.failure($form,xhr,'Identity review could not be saved.'))
                        .always(()=> $button.prop('disabled',false));
                }).finally(()=> $form.data('busy',false));
            });
            const editForm = $('#lead-edit-form');
            const deleteForm = $('#lead-delete-form');
            const oldInput = @json(old());
            const hasErrors = @json($errors->any());
            const modalAdd = $('#modal-tambah');
            const modalEdit = $('#modal-edit');
            let activeEditButton = null;
            let crmCatalog = @json($crmCatalog ?? []);
            function fillCrmSelect($field, value){
                const choices=crmCatalog[$field.data('kind')]||{};
                const selected=String(value||'');
                $field.empty().append($('<option>',{value:'',text:'Select option'}));
                $.each(choices,function(code,option){if(option.active||code===selected)$field.append($('<option>',{value:code,text:option.label+(option.active?'':' (inactive)')}));});
                if(selected && !choices[selected])$field.append($('<option>',{value:selected,text:selected+' (existing)'}));
                $field.val(selected);
                if($field[0] && $field[0].tomselect)$field[0].tomselect.sync();
            }
            const $catalogForm=$('#crm-catalog-form');
            function refreshCatalogEditor(){
                const choices=crmCatalog[$catalogForm.find('[name=kind]').val()]||{};
                const $list=$catalogForm.find('[name=existing]');
                $list.empty().append($('<option>',{value:'',text:'New option'}));
                $.each(choices,function(code,option){$list.append($('<option>',{value:code,text:option.label+(option.active?'':' (inactive)')}));});
                $catalogForm.find('[name=code],[name=label]').val('');
                $catalogForm.find('[name=code]').prop('readonly',false);
                $catalogForm.find('[name=active]').val('1');
            }
            $catalogForm.on('change','[name=kind]',refreshCatalogEditor);
            $catalogForm.on('change','[name=existing]',function(){
                const code=$(this).val(),option=(crmCatalog[$catalogForm.find('[name=kind]').val()]||{})[code];
                $catalogForm.find('[name=code]').val(code).prop('readonly',!!option);
                $catalogForm.find('[name=label]').val(option?option.label:'');
                $catalogForm.find('[name=active]').val(option&&!option.active?'0':'1');
            });
            $('#crm-catalog-modal').on('show.bs.modal',refreshCatalogEditor);
            $catalogForm.on('submit',function(e){
                e.preventDefault();if($catalogForm.data('busy'))return;
                if(!$.blueValidationFeedback || !$.blueUiFeedback || !$.blueUiFeedback.available()){
                    if($.blueUiFeedback)$.blueUiFeedback.notify('error','Required feedback is unavailable. Refresh the page before saving.');
                    else $catalogForm.find('.crm-feedback-unavailable').removeClass('d-none');
                    return;
                }
                $.blueValidationFeedback.clear($catalogForm);
                const code=$.trim($catalogForm.find('[name=code]').val()),label=$.trim($catalogForm.find('[name=label]').val());
                const errors={};
                if(!/^[a-z][a-z0-9_]{0,39}$/.test(code))errors.code=['Use a lowercase code (letters, digits, underscores).'];
                else if(code.indexOf('integration_')===0)errors.code=['Integration source codes are reserved.'];
                if(!label||label.length>80)errors.label=['Enter a label of 1–80 characters.'];
                if(Object.keys(errors).length){
                    $.blueValidationFeedback.showErrors($catalogForm,errors);
                    $.blueUiFeedback.notify('error',Object.values(errors).map(values=>values[0]).join(' '),'Validation failed');
                    return;
                }
                $catalogForm.data('busy',true);
                $.blueUiFeedback.confirm({title:'Save CRM option?',confirmText:'Save'}).then(function(ok){
                    if(!ok)return;
                    const $button=$catalogForm.find(':submit');
                    setButtonLoading($button,'Processing...');
                    return $.ajax({url:$catalogForm.attr('action'),method:'POST',data:$catalogForm.serialize(),headers:{Accept:'application/json'}}).then(function(resp){
                        if(resp.success!==true||!resp.catalog){$.blueUiFeedback.notify('error','The server did not confirm the CRM option save.');return;}
                        crmCatalog=resp.catalog;
                        $('.crm-catalog-select').each(function(){fillCrmSelect($(this),$(this).closest('#lead-create-form').length?'':$(this).val());});
                        refreshCatalogEditor();
                        $('#crm-catalog-modal').modal('hide');
                        $.blueUiFeedback.notify('success',resp.message);
                    },xhr=>$.blueUiFeedback.failure($catalogForm,xhr,'CRM option could not be saved.')).always(()=>resetButtonLoading($button));
                }).finally(()=>$catalogForm.data('busy',false));
            });

            $('.lead-form .invalid-feedback').addClass('server-error');

            // Use the existing shared Tom Select adapter for both editors.
            function syncLeadSelects($form){
                $form.find('select').each(function(){if(this.tomselect)this.tomselect.sync();});
            }
            function initLeadSelects($form){
                if(!$.financeVoucherFeedback || typeof window.TomSelect!=='function')return;
                const $selects=$form.find('select');
                $.financeVoucherFeedback.enhanceSelects($selects);
                syncLeadSelects($form);
            }
            // Keep native selects usable until the shared widget is available.
            modalAdd.add(modalEdit).on('shown.bs.modal',function(){initLeadSelects($(this).find('.lead-form'));});
            // jQuery programmatic changes do not dispatch a native change event.
            modalAdd.add(modalEdit).on('change','select',function(){if(this.tomselect)this.tomselect.sync();});

            const clearLeadErrors = ($form) => {
                if (!$form.length) {
                    return;
                }
                $form.find(':input').each(function(){$.blueValidationFeedback.clearField($(this));});
                $form.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
                $form.find('.client-error').remove();
                $form.find('.server-error').addClass('d-none');
            };

            const setButtonLoading = ($button, text) => {
                if (!$button || !$button.length) {
                    return;
                }
                if ($button.data('original-html') === undefined) {
                    $button.data('original-html', $button.html());
                }
                $button.prop('disabled', true).html(
                    `<span class="spinner-border spinner-border-sm mr-1" role="status" aria-hidden="true"></span>${text}`
                );
            };

            const resetButtonLoading = ($button) => {
                if (!$button || !$button.length) {
                    return;
                }
                const originalHtml = $button.data('original-html');
                if (originalHtml !== undefined) {
                    $button.html(originalHtml);
                }
                $button.prop('disabled', false);
            };

            const applyOldValues = ($form, oldValues) => {
                if (!$form.length || !oldValues) {
                    return;
                }

                const setVal = (name) => {
                    if (oldValues[name] !== undefined) {
                        $form.find(`[name="${name}"]`).val(oldValues[name]).trigger('change');
                    }
                };

                if (oldValues['assign_id']) {
                    $form.find('[name="assign_id[]"]').val(oldValues['assign_id']).trigger('change.select2').trigger('change');
                }

                setVal('relate');
                setVal('follow_id');
                setVal('primary_owner_id');
                setVal('gender');
                setVal('type');
                setVal('zone_id');
                setVal('area_id');
                setVal('is_active');
                ['crm_business_type','crm_source','crm_category','crm_product','crm_campaign','crm_priority','crm_expected_value','email','whatsapp_number','registration_number','city','customer_notes'].forEach(setVal);

                if (oldValues['id']) {
                    $form.find('[name="id"]').val(oldValues['id']);
                }
            };

            if (hasErrors) {
                const isEditContext = oldInput.form_context === 'edit' || !!oldInput.id;
                const $targetForm = isEditContext ? editForm : createForm;
                applyOldValues($targetForm, oldInput);
                setTimeout(() => {
                    $(isEditContext ? '#modal-edit' : '#modal-tambah').modal({
                        backdrop: 'static',
                        keyboard: false,
                        show: true
                    });
                }, 150);
            }

            $('#modal-tambah').on('hidden.bs.modal', function() {
                clearLeadErrors(createForm);
            });

            $('#modal-edit').on('hidden.bs.modal', function() {
                clearLeadErrors(editForm);
            });

            function refreshDirectory(url){
                const refresh=$('.bm-lead-directory').data('leadRefresh');
                if(!refresh)return $.Deferred().reject().promise();
                return refresh(false,url);
            }
            $(document).on('change','#filter',function(){
                const url=@json(route('crm.lead.index'))+'?filter='+encodeURIComponent(this.value);
                refreshDirectory(url)
                    .then(()=>history.replaceState(null,'',url)).catch(()=>$.blueUiFeedback.notify('error','Unable to refresh leads.'));
            });
            $(document).on('submit','#lead-create-form,#lead-edit-form',function(e){
                e.preventDefault();
                const $form=$(this),$submit=$form.find('button[type="submit"]').last();
                if($form.data('busy'))return;
                clearLeadErrors($form);
                const feedback=$.blueUiFeedback;
                function showValidation(errors){
                    $.blueValidationFeedback.showErrors($form,errors);
                    feedback.notify('error',Object.values(errors).map(values=>values[0]).join(' '),'Validation failed');
                }
                {
                    const errors={};
                    if(this.id==='lead-create-form'&&!$form.find('[name=crm_source]').val())errors.crm_source=['Lead source is required.'];
                    $.each({first_name:'First name',last_name:'Last name',gender:'Gender',type:'Type',phone_number:'First phone number',area_id:'Business area',assign_id:'Assign to',follow_id:'Monitoring by'},function(name,label){
                        const value=$form.find(':input').filter(function(){return this.name===name||this.name===name+'[]';}).val();
                        if(value==null||($.isArray(value)?!value.length:!String(value).trim()))errors[name]=[label+' is required.'];
                    });
                    const ownerField=$form.find('[name="primary_owner_id"]:enabled'),assigned=$form.find('[name="assign_id[]"]').val();
                    if(ownerField.length&&ownerField.val()&&!([].concat(assigned||[]).map(String).includes(String(ownerField.val()))))errors.primary_owner_id=['Select an assigned employee.'];
                    if(this.id==='lead-create-form'&&ownerField.length&&[].concat(assigned||[]).length>1&&!ownerField.val())errors.primary_owner_id=['Select the primary owner.'];
                    ['first_name','last_name'].forEach(name=>{if(String($form.find('[name="'+name+'"]').val()||'').length>25)errors[name]=['Maximum 25 characters.'];});
                    const phone=String($form.find('[name="phone_number"]').val()||''),mobile=String($form.find('[name="mobile_number"]').val()||'');
                    if(phone&&!/^\d+$/.test(phone))errors.phone_number=['Enter a numeric phone number.'];
                    if(mobile&&!/^\d{11}$/.test(mobile))errors.mobile_number=['Second phone number must contain 11 digits.'];
                    const expected=String($form.find('[name=crm_expected_value]').val()||'');
                    if(expected&&!/^\d{1,16}(?:\.\d{1,4})?$/.test(expected))errors.crm_expected_value=['Enter a non-negative value with up to four decimal places.'];
                    if(Object.keys(errors).length){showValidation(errors);return;}
                }
                $form.data('busy',true);
                const creating=this.id==='lead-create-form',confirmation={title:creating?'Create lead?':'Update lead?',confirmText:'Save'};
                (creating?feedback.confirmForm($form,confirmation,'create-lead'):feedback.confirm(confirmation)).then(function(confirmed){
                    if(!confirmed)return;
                    setButtonLoading($submit,'Processing...');
                    return $.ajax({url:$form.attr('action'),method:'POST',data:intakeData($form),processData:false,
                        contentType:false,headers:{Accept:'application/json'}}).then(function(resp){
                        if(resp.success!==true){
                            if(creating)feedback.reportForm($form,'create-lead','error',resp.message||'The server did not confirm lead creation.');
                            feedback.notify('error',resp.message||'The server did not confirm the lead action.');
                            return;
                        }
                        if(creating)feedback.reportForm($form,'create-lead','success',resp.message||'Lead created.');
                        $form.closest('.modal').modal('hide');
                        if($form[0].id==='lead-create-form'){$form[0].reset();syncLeadSelects($form);intakeFingerprint=null;intakeKey=null;}
                        return refreshDirectory(@json(route('crm.lead.index'))+'?filter='+encodeURIComponent($('#filter').val()||'all'))
                            .then(()=>feedback.notify('success',resp.message),
                                ()=>feedback.notify('warning','Lead action saved. The directory could not be refreshed.'));
                    },xhr=>{if(creating)feedback.reportFormFailure($form,'create-lead',xhr,'Unable to save lead. Check the validation or error message.');return feedback.failure($form,xhr,'The lead action could not be saved.');});
                }).finally(()=>{$form.data('busy',false);resetButtonLoading($submit);});
            });

            const $discontinueHistory=$('#crm-my-discontinue-rows');
            function loadDiscontinueHistory(page=1){
                return $.getJSON(@json(route('crm.discontinue.history')),{page}).done(function(r){
                    $discontinueHistory.empty();
                    if(!r.data.length){$discontinueHistory.text('No discontinue requests.');return;}
                    const $table=$('<table class="table table-sm table-bordered">').append('<thead><tr><th>Request</th><th>Lead</th><th>Status</th><th>Reason / remarks</th><th>Decision / reopen reason</th></tr></thead>');
                    const $body=$('<tbody>');
                    r.data.forEach(a=>{
                        const $tr=$('<tr>');
                        const status=a.reopen_reason?'Reopened':({pending:'Pending approval',approved:'Approved',rejected:'Rejected'}[a.status]||a.status);
                        [a.id,a.lead_id,status,a.reason+' / '+a.remarks,[a.decision_reason,a.reopen_reason].filter(Boolean).join(' / ')].forEach(v=>$tr.append($('<td>').text(v)));
                        $body.append($tr);
                    });
                    $discontinueHistory.append($('<div class="table-responsive">').append($table.append($body)));
                    if(r.current_page>1)$discontinueHistory.append($('<button type="button" class="btn btn-default btn-sm mr-2">Previous</button>').on('click',()=>loadDiscontinueHistory(r.current_page-1)));
                    if(r.current_page<r.last_page)$discontinueHistory.append($('<button type="button" class="btn btn-default btn-sm">Next</button>').on('click',()=>loadDiscontinueHistory(r.current_page+1)));
                }).fail(()=>$discontinueHistory.text('Request history could not be loaded.'));
            }
            $('#crm-my-discontinue').on('shown.bs.modal',()=>loadDiscontinueHistory());
            if($.blueModuleSync)$.blueModuleSync.register('crm-my-discontinue',()=>$('#crm-my-discontinue').hasClass('show')?loadDiscontinueHistory():$.Deferred().resolve().promise(),()=>!$('.swal2-container:visible').length);

            // This form owns its AJAX submission; never enter Create/Edit validation.
            let discontinueFingerprint=null;
            deleteForm.on('submit.crmDiscontinue',function(e){
                e.preventDefault();
                e.stopImmediatePropagation();
                const $form=$(e.currentTarget),$submit=$form.find(':submit');
                if($form.data('busy'))return;
                const feedback=$.blueUiFeedback,validation=$.blueValidationFeedback;
                if(!feedback||!validation||!feedback.available()){
                    $form.find('.crm-feedback-unavailable').removeClass('d-none');
                    return;
                }
                $form.find('.crm-feedback-unavailable').addClass('d-none');
                clearLeadErrors($form);
                const errors={};
                const reason=$.trim($form.find('[name=reason]').val()||'');
                const remarks=$.trim($form.find('[name=remarks]').val()||'');
                if(reason.length<3||reason.length>250)errors.reason=['Enter a reason of 3–250 characters.'];
                if(remarks.length<3||remarks.length>1000)errors.remarks=['Enter remarks of 3–1000 characters.'];
                const extra=$.trim($form.find('[name=additional_lead_ids]').val()||'');
                const ids=[...new Set([$form.find('[name=id]').val(),...(extra?extra.split(',').map(v=>v.trim()):[])])];
                if(ids.some(v=>!/^\d+$/.test(v)||!Number.isSafeInteger(Number(v))||Number(v)<1)||ids.length>100)
                    errors.additional_lead_ids=['Enter valid positive lead IDs, up to 100 in total.'];
                if(Object.keys(errors).length){
                    validation.showErrors($form,errors);
                    feedback.notify('error',Object.values(errors).map(v=>v[0]).join(' '),'Validation failed');
                    return;
                }
                const fingerprint=JSON.stringify([ids,reason,remarks]);
                if(fingerprint!==discontinueFingerprint||!$form.find('[name=request_key]').val()){
                    if(!window.crypto||!window.crypto.randomUUID){feedback.notify('error','Secure request identifier unavailable.');return;}
                    $form.find('[name=request_key]').val(window.crypto.randomUUID());
                    discontinueFingerprint=fingerprint;
                }
                $form.data('busy',true);$submit.prop('disabled',true);
                feedback.confirm({title:'Submit discontinue request?',confirmText:'Submit request'}).then(function(ok){
                    if(!ok)return;
                    setButtonLoading($submit,'Processing...');
                    const payload=new FormData($form[0]);
                    payload.delete('additional_lead_ids');
                    ids.forEach(id=>payload.append('lead_ids[]',id));
                    return $.ajax({url:$form.attr('action'),method:'POST',data:payload,processData:false,contentType:false,headers:{Accept:'application/json'}}).then(function(resp){
                        if(resp.success!==true){feedback.notify('error',resp.message||'Request not saved.');return;}
                        $form.closest('.modal').modal('hide');
                        $form.find('[name=request_key]').val('');discontinueFingerprint=null;
                        return $('.bm-lead-directory').data('leadRefresh')(true)
                            .then(()=>feedback.notify('success',resp.message+' Request #'+resp.ids.join(', #')+'. Check Discontinue Requests.'),()=>feedback.notify('warning','Request saved. Directory could not be refreshed.'));
                    },function(xhr){
                        const errors=xhr.responseJSON?.errors||{};
                        const bulk=Object.keys(errors).filter(k=>k==='lead_ids'||k.startsWith('lead_ids.'));
                        if(bulk.length){
                            const mapped={...errors,additional_lead_ids:bulk.flatMap(k=>errors[k])};
                            bulk.forEach(k=>delete mapped[k]);
                            validation.showErrors($form,mapped);
                            feedback.notify('error',Object.values(mapped).flat().join(' '),'Validation failed');
                        }else feedback.failure($form,xhr,'Discontinue request could not be saved.');
                    });
                }).finally(()=>{$form.data('busy',false);resetButtonLoading($submit);});
            });

            $(document).on("click", '.btn-edit', function() {
                let id = $(this).attr("data-id");
                activeEditButton = $(this);
                setButtonLoading(activeEditButton, 'Loading...');
                clearLeadErrors(editForm);
                if (editForm.length) {
                    editForm[0].reset();
                    syncLeadSelects(editForm);
                }
                $('#modal-loading').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
                $.ajax({
                    url: "{{ route('crm.lead.show') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: {
                        id: id,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(data) {
                        var payload = data.data || {};
                        const assignField = editForm.find('[name="assign_id[]"]');
                        const assignedUsers = data.assigned_user_ids || ((payload.users || []).map(u => String(u.id)));
                        assignField.find('option[data-legacy-assignment]').each(function(){if(assignField[0]?.tomselect)assignField[0].tomselect.removeOption(this.value,true);}).remove();
                        (payload.users||[]).forEach(u=>{if(!assignField.find('option').filter(function(){return this.value===String(u.id);}).length)assignField.append($('<option>').val(String(u.id)).text(u.name+' (existing assignment)').attr('data-legacy-assignment','1'));});
                        if (assignField.find('option').length) {
                            if(assignField[0]?.tomselect)assignField[0].tomselect.sync();
                            assignField.val(assignedUsers).trigger('change.select2').trigger('change');
                        }
                        const ownerField=editForm.find('[name="primary_owner_id"]'),owner=data.primary_owner||{};
                        ownerField.prop('disabled',!!owner.id).val(owner.id?String(owner.id):'').trigger('change');
                        if(ownerField[0]?.tomselect){ownerField[0].tomselect.setValue(owner.id?String(owner.id):'',true);if(owner.id)ownerField[0].tomselect.disable();else ownerField[0].tomselect.enable();}
                        editForm.find('[name="first_name"]').val(payload.first_name || '');
                        editForm.find('[name="last_name"]').val(payload.last_name || '');
                        editForm.find('[name="gender"]').val(payload.gender != null ? String(payload.gender) : '').trigger('change');
                        editForm.find('[name="type"]').val(payload.type != null ? String(payload.type) : '').trigger('change');
                        editForm.find('[name="relate"]').val(payload.relate || '').trigger('change');
                        editForm.find('[name="father_name"]').val(payload.father_name || '');
                        editForm.find('[name="nic_number"]').val(payload.nic_number || '');
                        editForm.find('[name="phone_number"]').val(payload.phone_number || '');
                        editForm.find('[name="mobile_number"]').val(payload.mobile_number || '');
                        editForm.find('[name="zone_id"]').val(payload.zone_id != null ? String(payload.zone_id) : '').trigger('change');
                        editForm.find('[name="area_id"]').val(payload.area_id != null ? String(payload.area_id) : '').trigger('change');
                        editForm.find('[name="business"]').val(payload.business || '');
                        ['crm_business_type','crm_source','crm_category','crm_product','crm_campaign','crm_priority'].forEach(name=>fillCrmSelect(editForm.find('[name="'+name+'"]'),payload[name]));
                        ['email','whatsapp_number','registration_number','city','customer_notes','crm_expected_value'].forEach(name=>editForm.find('[name="'+name+'"]').val(payload[name]??''));
                        editForm.find('[name="designation"]').val(payload.designation || '');
                        editForm.find('[name="home_address"]').val(payload.home_address || '');
                        editForm.find('[name="office_address"]').val(payload.office_address || '');
                        editForm.find('[name="follow_id"]').val(payload.follow_id != null ? String(payload.follow_id) : '').trigger('change');
                        editForm.find('[name="is_active"]').val(payload.is_active != null ? String(payload.is_active) : '').trigger('change');
                        editForm.find('[name="id"]').val(payload.id || '');

                        syncLeadSelects(editForm);
                        $('#modal-loading').modal('hide');
                        $('#modal-edit').modal({
                            backdrop: 'static',
                            keyboard: false,
                            show: true
                        });
                    },
                    error: function() {
                        $('#modal-loading').modal('hide');
                        $.blueUiFeedback.notify('error','Unable to load lead.');
                    },
                    complete: function() {
                        resetButtonLoading(activeEditButton);
                        activeEditButton = null;
                    }
                });
            });

            $(document).on("click", '.btn-delete', function() {
                let id = $(this).attr("data-id");
                let name = $(this).attr("data-name");
                $("#did").val(id);
                $("#delete-data").text(name);
                deleteForm.find("[name=request_key]").val("");
                discontinueFingerprint=null;
                if($.blueValidationFeedback)clearLeadErrors(deleteForm);
                $("#crm-discontinue-bulk").val("");$("#crm-discontinue-bulk-inputs").empty();
                deleteForm.find("[name=reason],[name=remarks]").val("");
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
@if(auth()->user()->hasRole('superadmin'))
@include('admin.crm.capture_settings_modal')
@include('admin.crm.distribution_modal')
@endif
@include('admin.crm.observation_modal')
<div class="modal fade" id="crm-my-discontinue" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Discontinue Requests</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body"><p class="small text-muted">Pending requests leave the lead active. An independent authorized manager must approve or reject them.</p><div id="crm-my-discontinue-rows" aria-live="polite"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></div></div></div>

@if(app(\App\Support\Crm\IntakeWorkflow::class)->mayReview(auth()->user(),(int)getSelectedTown()))
<div class="modal fade" id="crm-identity-review-modal"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Identity Reviews</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body crm-review-rows"></div><div class="modal-footer"><button type="button" class="btn btn-default crm-review-prev">Previous</button><span class="crm-review-page"></span><button type="button" class="btn btn-default crm-review-next">Next</button><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
</div></div></div>
@endif
@if(auth()->user()->hasRole('superadmin') && auth()->user()->can('update setting'))
<div class="modal fade" id="crm-catalog-modal"><div class="modal-dialog modal-dialog-centered bm-user-modal"><div class="modal-content">
<form id="crm-catalog-form" novalidate action="{{ route('crm.catalog.save') }}" method="POST">@csrf
<div class="modal-header"><h5 class="modal-title">CRM Settings</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="alert alert-danger d-none crm-feedback-unavailable" role="alert">Required feedback is unavailable. Refresh the page before saving.</div>
<div class="form-group"><label>Option group</label><select name="kind" class="form-control"><option value="business_type">Business Types</option><option value="source">Lead Sources</option><option value="category">Customer Categories</option><option value="product">Products / Services</option><option value="campaign">Campaigns</option><option value="priority">Priorities</option><option value="stage">Pipeline Stages</option></select></div>
<div class="form-group"><label>Existing option</label><select name="existing" class="form-control"></select></div>
<div class="form-group"><label>Stable code</label><input name="code" class="form-control" maxlength="40" required></div>
<div class="form-group"><label>Display label</label><input name="label" class="form-control" maxlength="80" required></div>
<div class="form-group"><label>Status</label><select name="active" class="form-control"><option value="1">Active</option><option value="0">Inactive</option></select></div>
<small class="text-muted">Deactivate options instead of deleting them. Existing lead references remain valid.</small>
</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button><button type="submit" class="btn btn-primary">Save Option</button></div>
</form></div></div></div>
@endif
    {{-- Modal Add --}}
    <div class="modal fade" id="modal-tambah">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="lead-create-form" class="lead-form" novalidate action="{{ route('crm.lead.store') }}"
                    method="POST" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="form_context" value="create">
                    <div class="modal-header">
                        <h4 class="modal-title">Add Customer Lead</h4>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body crm-compact-grid">
                        <h6 class="crm-section-heading">Lead Information</h6>
                        @if ($power == 'superadmin')
<div class="crm-compact-field"><div class="form-group">
<label>Primary Owner</label>
<select name="primary_owner_id" class="form-control" data-placeholder="Select primary owner">
<option value="">Select assigned employee</option>
@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
</select><small class="text-muted">One owner; additional assignments are preserved.</small>
@error('primary_owner_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div></div>
                            


                                <div class="crm-compact-field">

                                    <div class="form-group">
                                        <label>Assign To <span class="text-danger">*</span></label>
                                        <div class="select2-purple">
                                            <select
                                                class="form-control @error('assign_id') is-invalid @enderror"
                                                name="assign_id[]" multiple="" data-ts-removable data-placeholder="Select employees" style="width: 100%;">
                                                @foreach ($eligibleAssignees as $u)
                                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('assign_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>


                                </div>

                                <div class="crm-compact-field">

                                    <div class="input-group">
                                        <label>Monitoring By <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <select class="form-control" name="follow_id">
                                                @foreach ($users as $u)
                                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                                @endforeach

                                            </select>
                                            @error('follow_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>


                                </div>




                            
                            
                        @else
                            <input type="text" id="create_assign_id"
                                class="form-control @error('assign_id') is-invalid @enderror" name="assign_id[]"
                                value="{{ Auth::user()->id }}" hidden="true">
                            <input type="text" id="create_follow_id"
                                class="form-control @error('follow_id') is-invalid @enderror" name="follow_id"
                                value="{{ Auth::id() }}" hidden="true">
                        @endif

                        
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">First Name</label>
                                    <div class="input-group">
                                        <input type="text"
                                            class="form-control @error('first_name') is-invalid @enderror"
                                            placeholder="First Name" name="first_name" value="{{ old('first_name') }}">
                                        @error('first_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Last Name</label>
                                    <div class="input-group">
                                        <input type="text"
                                            class="form-control @error('last_name') is-invalid @enderror"
                                            placeholder="Last Name" name="last_name" value="{{ old('last_name') }}">
                                        @error('last_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Relation</label>
                                    <div class="input-group">
                                        <select class="form-control" name="relate">
                                            <option value="S/O">S/O</option>
                                            <option value="D/O">D/O</option>
                                            <option value="W/O">W/O</option>

                                        </select>
                                        @error('relate')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Father Name</label>
                                    <div class="input-group">
                                        <input type="text"
                                            class="form-control @error('father_name') is-invalid @enderror"
                                            placeholder="Last Name" name="father_name" value="{{ old('father_name') }}">
                                        @error('father_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Gender</label>
                                    <div class="input-group">
                                        <select class="form-control" name="gender">
                                            <option value="1">Male</option>
                                            <option value="2">Female</option>
                                        </select>
                                        @error('gender')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Type</label>
                                    <div class="input-group">
                                        <select class="form-control @error('type') is-invalid @enderror" name="type">
                                            <option value="">Select One</option>
                                            <option value="1">Dealer</option>
                                            <option value="2">Sub Dealer</option>
                                            <option value="3">Customer</option>

                                        </select>
                                        @error('type')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        

                        
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">NIC Number</label>
                                    <div class="input-group">
                                        <input type="text"
                                            class="form-control @error('nic_number') is-invalid @enderror"
                                            placeholder="NIC" name="nic_number" value="{{ old('nic_number') }}">
                                        @error('nic_number')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">


                                <div class="input-group">
                                    <label class="fbox">1st Phone Number <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        </div>
                                        <input type="text"
                                            class="form-control @error('phone_number') is-invalid @enderror"
                                            placeholder="1st Phone Number" name="phone_number"
                                            value="{{ old('phone_number') }}">
                                        @error('phone_number')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">2nd Phone Number</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        </div>
                                        {{-- Removed 'readonly' attribute here --}}
                                        <input type="text"
                                            class="form-control @error('mobile_number') is-invalid @enderror"
                                            placeholder="2nd Phone Number" name="mobile_number"
                                            value="{{ old('mobile_number') }}">
                                        @error('mobile_number')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        

                        
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Sector</label>
                                    <div class="input-group">
                                        <select class="form-control" name="zone_id">
                                            @foreach (Setting::get_active_zone() as $v)
                                                <option value="{{ $v->id }}">{{ $v->zone_name }}</option>
                                            @endforeach

                                        </select>
                                        @error('zone_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Business Area</label>
                                    <div class="input-group">
                                        <select class="form-control" name="area_id">
                                            @foreach (Setting::get_active_area() as $v)
                                                <option value="{{ $v->id }}">{{ $v->name }}</option>
                                            @endforeach

                                        </select>
                                        @error('area_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                            </div>



                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Business</label>
                                    <div class="input-group">
                                        <input type="text"
                                            class="form-control @error('business') is-invalid @enderror"
                                            placeholder="Main Business" name="business" value="{{ old('business') }}">
                                        @error('business')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Designation</label>
                                    <div class="input-group">
                                        <input type="text"
                                            class="form-control @error('designation') is-invalid @enderror"
                                            name="designation" value="{{ old('designation') }}">
                                        @error('designation')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>





                        


                        


                            

                            



                        

                        
                            <div class="crm-compact-field">
                                <div class="input-group">
                                    <label>Status</label>
                                    <div class="input-group">
                                        <select class="form-control" name="is_active">
                                            <option value="1">Active</option>
                                            
                                        </select>
                                        @error('is_active')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        



                        
<div class="crm-compact-address">

                                <div class="input-group">
                                    <label class="fbox">Home Address</label>
                                    <div class="input-group ">
                                        <div class="form-group w-100 p-0">
                                            <textarea class="form-control @error('home_address') is-invalid @enderror" rows="2" placeholder="Enter ..."
                                                spellcheck="false" name="home_address">{{ old('home_address') }}</textarea>
                                            @error('home_address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                    </div>
                                </div>
                            </div>
<div class="crm-compact-address">

                                <div class="input-group">
                                    <label class="fbox">Office Address</label>
                                    <div class="input-group ">
                                        <div class="form-group w-100 p-0">
                                            <textarea class="form-control @error('office_address') is-invalid @enderror" rows="2" placeholder="Enter ..."
                                                spellcheck="false" name="office_address">{{ old('office_address') }}</textarea>
                                            @error('office_address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                    </div>
                                </div>
                            </div>

<h6 class="crm-section-heading">CRM Profile</h6>
@include('admin.crm.profile_fields',['editing'=>false,'notesOnly'=>false])
@include('admin.crm.profile_fields',['editing'=>false,'notesOnly'=>true])
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Create Lead</button>
                    </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
    {{-- Modal Update --}}
    <div class="modal fade" id="modal-edit">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="lead-edit-form" class="lead-form" novalidate action="{{ route('crm.lead.update') }}"
                    method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="form_context" value="edit">
                    <input type="hidden" name="id" id="edit_lead_id">
                    <div class="modal-header">
                        <h4 class="modal-title">Edit Customer Lead</h4>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body crm-compact-grid">
                        <h6 class="crm-section-heading">Lead Information</h6>
                        @if ($power == 'superadmin')
<div class="crm-compact-field"><div class="form-group">
<label>Primary Owner</label>
<select name="primary_owner_id" class="form-control" data-placeholder="Select primary owner">
<option value="">Select assigned employee</option>
@foreach($users as $u)<option value="{{ $u->id }}">{{ $u->name }}</option>@endforeach
</select><small class="text-muted">One owner; additional assignments are preserved.</small>
@error('primary_owner_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
</div></div>
                            


                                <div class="crm-compact-field">

                                    <div class="form-group">
                                        <label>Assign To <span class="text-danger">*</span></label>
                                        <div class="select2-purple">
                                            <select id="edit_assign_id"
                                                class="form-control @error('assign_id') is-invalid @enderror"
                                                name="assign_id[]" multiple="" data-ts-removable data-placeholder="Select employees" style="width: 100%;">
                                                @foreach ($eligibleAssignees as $u)
                                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                                @endforeach
                                            </select>
                                            @error('assign_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>


                                </div>

                                <div class="crm-compact-field">

                                    <div class="input-group">
                                        <label>Monitoring By <span class="text-danger">*</span></label>
                                        <div class="input-group">
                                            <select class="form-control" name="follow_id" id="edit_follow_id">
                                                @foreach ($users as $u)
                                                    <option value="{{ $u->id }}">{{ $u->name }}</option>
                                                @endforeach

                                            </select>
                                            @error('follow_id')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>


                                </div>




                            
                            
                        @else
                            <input type="text" id="edit_assign_id_hidden"
                                class="form-control @error('assign_id') is-invalid @enderror" name="assign_id[]"
                                value="{{ Auth::user()->id }}" hidden="true">
                            <input type="text" id="edit_follow_id_hidden"
                                class="form-control @error('follow_id') is-invalid @enderror" name="follow_id"
                                value="{{ Auth::id() }}" hidden="true">
                        @endif

                        
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">First Name</label>
                                    <div class="input-group">
                                        <input id="first_name" type="text"
                                            class="form-control @error('first_name') is-invalid @enderror"
                                            placeholder="First Name" name="first_name" value="{{ old('first_name') }}">
                                        @error('first_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Last Name</label>
                                    <div class="input-group">
                                        <input id="last_name" type="text"
                                            class="form-control @error('last_name') is-invalid @enderror"
                                            placeholder="Last Name" name="last_name" value="{{ old('last_name') }}">
                                        @error('last_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Relation</label>
                                    <div class="input-group">
                                        <select class="form-control" name="relate">
                                            <option value="S/O">S/O</option>
                                            <option value="D/O">D/O</option>
                                            <option value="W/O">W/O</option>

                                        </select>
                                        @error('relate')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Father Name</label>
                                    <div class="input-group">
                                        <input id="father_name" type="text"
                                            class="form-control @error('father_name') is-invalid @enderror"
                                            placeholder="Last Name" name="father_name" value="{{ old('father_name') }}">
                                        @error('father_name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Gender</label>
                                    <div class="input-group">
                                        <select id="gender" class="form-control" name="gender">
                                            <option value="1">Male</option>
                                            <option value="2">Female</option>
                                        </select>
                                        @error('gender')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Type</label>
                                    <div class="input-group">
                                        <select id="type" class="form-control" name="type">
                                            <option value="">Select One</option>
                                            <option value="1">Dealer</option>
                                            <option value="2">Sub Dealer</option>
                                            <option value="3">Customer</option>

                                        </select>
                                        @error('type')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        

                        
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">NIC Number</label>
                                    <div class="input-group">
                                        <input id="nic_number" type="text"
                                            class="form-control @error('nic_number') is-invalid @enderror"
                                            placeholder="NIC" name="nic_number" value="{{ old('nic_number') }}">
                                        @error('nic_number')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">


                                <div class="input-group">
                                    <label class="fbox">1st Phone Number <span class="text-danger">*</span></label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        </div>
                                        {{-- Removed 'readonly' attribute here --}}
                                        <input id="phone_number" type="text"
                                            class="form-control @error('phone_number') is-invalid @enderror"
                                            placeholder="1st Phone Number" name="phone_number"
                                            value="{{ old('phone_number') }}">
                                        @error('phone_number')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">2nd Phone Number</label>
                                    <div class="input-group">
                                        <div class="input-group-prepend">
                                            <span class="input-group-text"><i class="fas fa-phone"></i></span>
                                        </div>
                                        {{-- Removed 'readonly' attribute here to allow editing --}}
                                        <input id="mobile_number" type="text"
                                            class="form-control @error('mobile_number') is-invalid @enderror"
                                            placeholder="2nd Phone Number" name="mobile_number"
                                            value="{{ old('mobile_number') }}">
                                        @error('mobile_number')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        

                        
                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Sector</label>
                                    <div class="input-group">
                                        <select id="zone_id" class="form-control" name="zone_id">
                                            @foreach (Setting::get_active_zone() as $v)
                                                <option value="{{ $v->id }}">{{ $v->zone_name }}</option>
                                            @endforeach

                                        </select>
                                        @error('zone_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Business Area</label>
                                    <div class="input-group">
                                        <select id="area_id" class="form-control" name="area_id">
                                            @foreach (Setting::get_active_area() as $v)
                                                <option value="{{ $v->id }}">{{ $v->name }}</option>
                                            @endforeach

                                        </select>
                                        @error('area_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>

                            </div>



                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Business</label>
                                    <div class="input-group">
                                        <input id="business" type="text"
                                            class="form-control @error('business') is-invalid @enderror"
                                            placeholder="Main Business" name="business" value="{{ old('business') }}">
                                        @error('business')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="crm-compact-field">

                                <div class="input-group">
                                    <label class="fbox">Designation</label>
                                    <div class="input-group">
                                        <input id="designation" type="text"
                                            class="form-control @error('designation') is-invalid @enderror"
                                            name="designation" value="{{ old('designation') }}">
                                        @error('designation')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>





                        


                        


                            

                            



                        

                        
                            <div class="crm-compact-field">
                                <div class="input-group">
                                    <label>Status</label>
                                    <div class="input-group">
                                        <select class="form-control" name="is_active" id="is_active">
                                            <option value="1">Active</option>
                                            
                                        </select>
                                        @error('is_active')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        


                        
<div class="crm-compact-address">

                                <div class="input-group">
                                    <label class="fbox">Home Address</label>
                                    <div class="input-group ">
                                        <div class="form-group w-100 p-0">
                                            <textarea id="home_address" class="form-control @error('home_address') is-invalid @enderror" rows="2"
                                                placeholder="Enter ..." spellcheck="false" name="home_address">{{ old('home_address') }}</textarea>
                                            @error('home_address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                    </div>
                                </div>
                            </div>
<div class="crm-compact-address">

                                <div class="input-group">
                                    <label class="fbox">Office Address</label>
                                    <div class="input-group ">
                                        <div class="form-group w-100 p-0">
                                            <textarea id="office_address" class="form-control @error('office_address') is-invalid @enderror" rows="2"
                                                placeholder="Enter ..." spellcheck="false" name="office_address">{{ old('office_address') }}</textarea>
                                            @error('office_address')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>

                                    </div>
                                </div>
                            </div>

<h6 class="crm-section-heading">CRM Profile</h6>
@include('admin.crm.profile_fields',['editing'=>true,'notesOnly'=>false])
@include('admin.crm.profile_fields',['editing'=>true,'notesOnly'=>true])
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Update Lead</button>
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
                <form id="lead-delete-form" novalidate data-ajax="off" action="{{ route('crm.lead.destroy') }}" method="POST"
                    enctype="multipart/form-data">
                    @csrf
                    @method('DELETE')
                    <div class="modal-header">
                        <h4 class="modal-title">Discontinue Request</h4>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="modal-body">
                        <div class="alert alert-danger d-none crm-feedback-unavailable" role="alert">Required feedback is unavailable. Refresh before submitting.</div>
                        <p class="modal-text">Request manager approval to discontinue <b id="delete-data"></b>. The lead remains active until approved.</p>
                        <input type="hidden" name="request_key">
                        <div class="form-group"><label>Reason *</label><input name="reason" class="form-control" maxlength="250" required></div>
                        <div class="form-group"><label>Remarks *</label><textarea name="remarks" class="form-control" maxlength="1000" required></textarea></div>
                        <div class="form-group"><label>Additional lead IDs (optional, comma-separated)</label><input id="crm-discontinue-bulk" name="additional_lead_ids" class="form-control" placeholder="e.g. 123, 456"><small>Only authorized active leads; all requests are submitted atomically.</small></div><div id="crm-discontinue-bulk-inputs"></div>
                        <input type="hidden" name="id" id="did">
                    </div>
                    <div class="modal-footer justify-content-between">
                        <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-danger">Discontinue Request</button>
                    </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
@endsection
