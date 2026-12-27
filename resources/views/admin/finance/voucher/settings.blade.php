@extends('admin.layouts.master')
@section('title','Voucher Settings')
@section('content')
<style>
body.vs-settings-mode{height:100dvh;overflow:hidden!important}
body.vs-settings-mode .wrapper{height:100dvh!important;min-height:0!important;overflow:hidden!important}
body.vs-settings-mode .main-content{overflow:hidden!important;min-height:0!important}
body.vs-settings-mode .main-footer{position:fixed!important;bottom:0;left:0;right:0;z-index:10}

.voucher-settings-page{background:#f3f7fb;padding:12px;box-sizing:border-box;min-height:0!important;overflow:visible}
.voucher-settings-page>.container-fluid{display:flex;flex-direction:column;height:100%;min-height:0;padding:0}
.voucher-settings-page .vs-head{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;flex:none;background:#e9f7ed;border-bottom:2px solid #128044;border-radius:7px;padding:12px 16px;margin-bottom:12px}
.voucher-settings-page h4{margin:0;color:#08763e;font-weight:700;font-size:21px}
.voucher-settings-page .vs-panels{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;flex:1;min-height:0}
.voucher-settings-page .vs-panel{border:1px solid #b8d0c3;border-top:3px solid #168348;border-radius:8px;background:#fff;overflow:hidden;display:flex;flex-direction:column;min-width:0;min-height:0}
.voucher-settings-page .vs-panel-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex:none;padding:10px 12px;border-bottom:1px solid #b8d0c3}
.voucher-settings-page .vs-panel-head h5{margin:0;color:#12663d;font-size:15px;font-weight:700}
.voucher-settings-page .vs-panel-head small{font-size:14px;color:#68766e;white-space:nowrap}
.voucher-settings-page .vs-table-wrap{flex:1;min-height:0;overflow:auto;overscroll-behavior:contain}
.voucher-settings-page .vs-table{width:100%;min-width:0;margin:0;border-collapse:separate;border-spacing:0;font-size:14px;table-layout:fixed}
.voucher-settings-page .vs-table thead th{position:sticky;top:0;z-index:3;background:#eaf3ed;color:#235c40;border-bottom:2px solid #96bba6;padding:9px 6px;text-align:left;white-space:normal;line-height:1.25}
.voucher-settings-page .vs-table tbody td{padding:8px 6px;vertical-align:middle;border-bottom:1px solid #c4d4ca}
.voucher-settings-page .vs-table tbody tr:nth-child(even){background:#f1f6f3}
.voucher-settings-page .vs-table tbody tr:hover{background:#e5f3e9}
.voucher-settings-page .vs-voucher{font-size:14px;font-weight:700;line-height:1.3;color:#1c2b21}
.voucher-settings-page .vs-code{font-size:14px;color:#5d7566;font-weight:600;white-space:nowrap}
.voucher-settings-page .vs-switch{display:inline-flex;align-items:center;min-width:48px;margin-left:1px}
.voucher-settings-page .vs-switch label{font-size:14px;font-weight:600;margin:0;cursor:pointer}
.voucher-settings-page .vs-approver{width:100%}
.voucher-settings-page .ts-wrapper{width:100%;min-width:0}
.voucher-settings-page .ts-control{min-height:32px;border-radius:5px;font-size:14px;padding:5px 7px}
.voucher-settings-page select.tomselected{display:none!important}
.voucher-settings-page .vs-field-error{font-size:14px;line-height:1.25}
.voucher-settings-page .vs-save,.voucher-settings-page .vs-reversal-save{white-space:nowrap;font-size:14px;padding:5px 7px}
.voucher-settings-page .vs-muted{color:#84938a;font-size:14px}

.voucher-settings-page .vs-disabled{opacity:.65}
.voucher-settings-page .is-invalid .ts-control{border-color:#dc3545!important}
@keyframes blueValidationShake{0%,100%{transform:translateX(0)}20%,60%{transform:translateX(-5px)}40%,80%{transform:translateX(5px)}}
.blue-validation-shake{animation:blueValidationShake .38s ease-in-out}
@media(prefers-reduced-motion:reduce){.blue-validation-shake{animation:none}}
@media(max-width:1199.98px){
 .voucher-settings-page .vs-panels{grid-template-columns:minmax(0,1fr)}
 .voucher-settings-page .vs-panel{min-height:260px}
 .voucher-settings-page .vs-table-wrap{overflow:auto}
}
@media(max-width:767.98px){
 .voucher-settings-page{padding:8px}
 .voucher-settings-page .vs-head{padding:10px}
 .voucher-settings-page .vs-panel-head{flex-wrap:wrap}
 .voucher-settings-page .vs-table{min-width:590px}
}
.vs-panel .bm-account-footer{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px;flex-wrap:wrap}
.vs-panel .bm-account-footer-left,.vs-panel .bm-account-pages{display:flex;gap:5px;align-items:center;flex-wrap:wrap}
.vs-panel .bm-account-col{float:right;border:0;background:transparent;color:#235c40}
.vs-panel .vs-table td,.vs-panel .vs-table th{border-right:1px solid #b8d0c3}
</style>
<div class="content-wrapper voucher-settings-page">
 <div class="container-fluid">
  <div class="vs-head">
   <div><h4>Voucher Settings</h4><small class="text-muted">Project-wise voucher approval and reversal controls. Select an approver and enable approval in either order. Eligible staff require this voucher type’s View, Approve and Reject permissions; active Super Admins can manage all projects.</small></div>
   <a class="btn btn-outline-success btn-sm" href="{{ route('finance.daily-vouchers.approvals.index') }}">Approval Dashboard</a>
  </div>
  <div class="vs-panels">
   @foreach([
    ['id'=>'reversal','title'=>'Approval + Reversal','codes'=>$reversalTypes,'has_reversal'=>true],
    ['id'=>'approval','title'=>'Approval Only','codes'=>array_values(array_diff(array_keys($types),$reversalTypes)),'has_reversal'=>false]
   ] as $group)
   <section class="vs-panel" aria-labelledby="vs-title-{{ $group['id'] }}">
    <div class="vs-panel-head">
     <h5 id="vs-title-{{ $group['id'] }}">{{ $group['title'] }}</h5>
     <small>{{ count($group['codes']) }} voucher types</small>
    </div>
    <div class="vs-table-wrap bm-account-table-wrap" tabindex="0" aria-label="{{ $group['title'] }} voucher settings">
     <table class="vs-table {{ $group['has_reversal'] ? 'vs-reversal-table' : 'vs-approval-table' }}">
      @if($group['has_reversal'])
       <colgroup><col style="width:27%"><col style="width:13%"><col style="width:40%"><col style="width:20%"></colgroup>
      @else
       <colgroup><col style="width:35%"><col style="width:14%"><col style="width:51%"></colgroup>
      @endif
      <thead>
       <tr><th>Voucher</th><th>Approval</th><th>Approver</th>
       @if($group['has_reversal'])<th>Reversal</th>@endif
       </tr>
      </thead>
      <tbody>
       @foreach($group['codes'] as $type)
        @php($definition=$types[$type])
        @php($policy=$policies->get($type))
        @php($editable=auth()->user()->can('update setting'))
        <tr class="vs-policy-row {{ $definition['supported'] ? '' : 'vs-disabled' }}" data-voucher-type="{{ $type }}">
         <td>
          <div class="vs-voucher">{{ $definition['label'] }} <span class="vs-code">({{ $type }})</span></div>
          @if($definition['supported'])
           <form id="vs-policy-form-{{ $type }}" method="post" class="vs-policy-form" action="{{ route('finance.voucher-settings.save') }}">
            @csrf
            <input type="hidden" name="voucher_type" value="{{ $type }}">
           </form>
          @endif
          @if($group['has_reversal'])
           <form id="vs-reversal-form-{{ $type }}" method="post" class="vs-reversal-form" action="{{ route('finance.voucher-settings.reversal.save') }}">
            @csrf
            <input type="hidden" name="voucher_type" value="{{ $type }}">
           </form>
          @endif
         </td>
         <td>
          @if($definition['supported'])
           <div class="custom-control custom-switch vs-switch">
            <input type="checkbox" class="custom-control-input vs-required" id="vs-required-{{ $type }}" form="vs-policy-form-{{ $type }}" name="approval_required" value="1"
             {{ $policy?->approval_required ? 'checked':'' }} {{ $editable ? '' : 'disabled' }}>
            <label class="custom-control-label" for="vs-required-{{ $type }}">{{ $policy?->approval_required ? 'ON':'OFF' }}</label>
           </div>
          @else <span class="vs-muted">N/A</span> @endif
         </td>
         <td>
          @if($definition['supported'])
           <select id="vs-approver-{{ $type }}" name="approver_user_id" form="vs-policy-form-{{ $type }}" class="form-select form-select-sm vs-approver"
            {{ $editable ? '' : 'disabled' }}>
            <option value="">Select approver</option>
            @foreach($approvers->filter(fn($user)=>\App\Services\Finance\VoucherApproverAccess::eligibleForAssignment($user,(int)getSelectedTown(),$type)) as $user)
             <option value="{{ $user->id }}" {{ (int)($policy?->approver_user_id??0)===(int)$user->id?'selected':'' }}>{{ $user->name }}</option>
            @endforeach
           </select>
           <small class="text-danger vs-field-error d-block" role="alert"></small>
          @else <span class="vs-muted">—</span> @endif
         </td>
         @if($group['has_reversal'])
          <td>
           <div class="custom-control custom-switch vs-switch">
            <input type="checkbox" class="custom-control-input vs-reversal-enabled" id="vs-reversal-{{ $type }}" form="vs-reversal-form-{{ $type }}" name="reversal_enabled" value="1"
             {{ ($policy?->reversal_enabled ?? true) ? 'checked':'' }} {{ $editable ? '' : 'disabled' }}>
            <label class="custom-control-label" for="vs-reversal-{{ $type }}">{{ ($policy?->reversal_enabled ?? true) ? 'ON':'OFF' }}</label>
           </div>
          </td>
         @endif
        </tr>
       @endforeach
      </tbody>
     </table>
    </div>
   </section>
   @endforeach
  </div>
 </div>
</div>
@endsection
@push('script')
<script>
$(function(){
 'use strict';
 $('body').addClass('vs-settings-mode');
 function fit(){
  var $p=$('.voucher-settings-page'),f=$('.main-footer')[0];
  if(!$p.length)return;
  var bottom=f?f.getBoundingClientRect().top:$(window).height()-45;
  $p.css('height',Math.max(220,bottom-$p[0].getBoundingClientRect().top-8)+'px');
 }
 fit();$(window).on('resize.voucherSettings',fit);
 $('.vs-approver').each(function(){
  if(window.TomSelect&&!this.tomselect)new TomSelect(this,{create:false,persist:false,maxItems:1,allowEmptyOption:true});
 });
 function notify(message,error){return $.blueUiFeedback.notify(error?'error':'success',message);}
 function setApprover($select,value){
  if($select[0]&&$select[0].tomselect)$select[0].tomselect.setValue(value,true);
  else $select.val(value);
 }
 $('.vs-policy-form,.vs-reversal-form').on('submit',function(e){e.preventDefault();});
 $('.vs-policy-row').each(function(){
  var $r=$(this);
  $r.data('savedApproval',$r.find('.vs-required').prop('checked'));
  $r.data('savedApprover',$r.find('.vs-approver').val()||'');
  $r.data('savedReversal',$r.find('.vs-reversal-enabled').prop('checked'));
 });
 function rollbackApproval($r){
  var saved=!!$r.data('savedApproval');
  $r.find('.vs-required').prop('checked',saved).siblings('label').text(saved?'ON':'OFF');
  setApprover($r.find('.vs-approver'),$r.data('savedApprover')||'');
  $r.find('.vs-field-error').text('');
 }
 function rollbackReversal($r){
  var saved=!!$r.data('savedReversal');
  $r.find('.vs-reversal-enabled').prop('checked',saved).siblings('label').text(saved?'ON':'OFF');
 }
 $('.vs-required,.vs-approver').on('change',function(){
  var $r=$(this).closest('tr'),$f=$r.find('.vs-policy-form');
  if(!$f.length||$r.data('approvalBusy'))return;
  var enabled=$r.find('.vs-required').prop('checked'),$sel=$r.find('.vs-approver'),uid=$sel.val()||'';
  var $err=$r.find('.vs-field-error');$err.text('').removeClass('text-muted').addClass('text-danger');$sel.removeAttr('aria-invalid').removeClass('is-invalid');$sel.next('.ts-wrapper').removeClass('is-invalid');
  // Stage the incomplete pair locally. Never save OFF with a selected
  // approver or ON without an approver as an intermediate request.
  var wasEnabled=!!$r.data('savedApproval');
  $r.find('.vs-required').siblings('label').text(enabled?'ON':'OFF');
  if(enabled===wasEnabled&&uid===($r.data('savedApprover')||''))return;
  if(!wasEnabled&&!enabled){
   if(uid)$err.removeClass('text-danger').addClass('text-muted').text('Approver selected. Turn approval ON to save.');
   return;
  }
  if(enabled&&!uid){
   $.blueValidationFeedback.invalid($sel);
   $err.text('Select an approver to confirm and save approval.');
   if($sel[0]&&$sel[0].tomselect)$sel[0].tomselect.focus();else $sel.trigger('focus');
   return;
  }
  if(!window.Swal){rollbackApproval($r);notify('Confirmation unavailable.',true);return;}
  var type=$f.find('[name=voucher_type]').val();
  $r.data('approvalBusy',true);
  $r.find('.vs-required').prop('disabled',true);
  if($sel[0]&&$sel[0].tomselect)$sel[0].tomselect.disable();else $sel.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Confirm Approval Setting',text:'Set '+type+' approval '+(enabled?'ON':'OFF')+' for this project?',confirmText:'Apply'}).then(function(ok){
   if(!ok){rollbackApproval($r);return;}
   window.Swal.fire({heightAuto:false,title:'Saving approval setting…',allowOutsideClick:false,allowEscapeKey:false,didOpen:function(){window.Swal.showLoading();}});
   return $.ajax({url:$f.attr('action'),method:'POST',headers:{Accept:'application/json'},dataType:'json',
    data:{_token:$f.find('[name=_token]').val(),voucher_type:type,approval_required:enabled?'1':'0',approver_user_id:uid}
   }).done(function(resp){
    if(resp.success!==true){rollbackApproval($r);notify(resp.message||'Approval not saved.',true);return;}
    $r.data('savedApproval',enabled);$r.data('savedApprover',enabled?uid:'');
    $r.find('.vs-required').siblings('label').text(enabled?'ON':'OFF');
    if(!enabled)setApprover($sel,'');
    $r.closest('.vs-panel').trigger('vs:updated');notify(resp.message||'Approval setting updated.',false);
   }).fail(function(xhr){
    // Preserve the attempted pair on validation failure for correction.
    var msg=xhr.responseJSON&&xhr.responseJSON.message||'Approval not saved.';
    if(xhr.responseJSON&&xhr.responseJSON.errors)$.each(xhr.responseJSON.errors,function(_,a){msg=a[0]||msg;return false;});
    $err.text($.financeVoucherFeedback.error(xhr,'Approval not saved.'));if(xhr.responseJSON&&xhr.responseJSON.errors&&xhr.responseJSON.errors.approver_user_id&&$.blueValidationFeedback)$.blueValidationFeedback.invalid($sel);$.blueUiFeedback.notify('error',$.financeVoucherFeedback.error(xhr,'Approval not saved.'));
   });
  }).catch(function(){rollbackApproval($r);notify('Confirmation failed.',true);})
   .finally(function(){$r.data('approvalBusy',false);$r.find('.vs-required').prop('disabled',false);if($sel[0]&&$sel[0].tomselect)$sel[0].tomselect.enable();else $sel.prop('disabled',false);});
 });
 $('.vs-reversal-enabled').on('change',function(){
  var $r=$(this).closest('tr'),$f=$r.find('.vs-reversal-form');
  if(!$f.length||$r.data('reversalBusy'))return;
  var enabled=$(this).prop('checked');
  if(enabled===!!$r.data('savedReversal'))return;
  if(!window.Swal){rollbackReversal($r);notify('Confirmation unavailable.',true);return;}
  var type=$f.find('[name=voucher_type]').val();$r.data('reversalBusy',true);$r.find('.vs-reversal-enabled').prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Confirm Reversal Setting',text:'Set '+type+' reversal '+(enabled?'ON':'OFF')+'? Existing posted vouchers are unchanged.',confirmText:'Apply'}).then(function(ok){
   if(!ok){rollbackReversal($r);return;}
   $r.find('.vs-reversal-enabled').prop('disabled',true);
   window.Swal.fire({heightAuto:false,title:'Saving reversal setting…',allowOutsideClick:false,allowEscapeKey:false,didOpen:function(){window.Swal.showLoading();}});
   return $.ajax({url:$f.attr('action'),method:'POST',headers:{Accept:'application/json'},dataType:'json',
    data:{_token:$f.find('[name=_token]').val(),voucher_type:type,reversal_enabled:enabled?'1':'0'}
   }).done(function(resp){
    if(resp.success!==true){rollbackReversal($r);notify(resp.message||'Reversal not saved.',true);return;}
    $r.data('savedReversal',enabled);
    $r.find('.vs-reversal-enabled').siblings('label').text(enabled?'ON':'OFF');
    $r.closest('.vs-panel').trigger('vs:updated');notify(resp.message||'Reversal setting updated.',false);
   }).fail(function(xhr){
    rollbackReversal($r);
    var msg=xhr.responseJSON&&xhr.responseJSON.message||'Reversal not saved.';
    $.blueUiFeedback.notify('error',$.financeVoucherFeedback.error(xhr,'Reversal not saved.'));
   }).always(function(){$r.find('.vs-reversal-enabled').prop('disabled',false);});
  }).catch(function(){rollbackReversal($r);notify('Confirmation failed.',true);})
   .finally(function(){$r.data('reversalBusy',false);$r.find('.vs-reversal-enabled').prop('disabled',false);});
 });
 // Policy rows are live controls: filter/export their persisted values, not all select options.
 $('.vs-panel').each(function(){
  var $card=$(this),$table=$card.find('table'),$body=$table.find('tbody'),rows=$body.children('tr').toArray(),filters={},sort=-1,desc=false,page=1,size=25,active=-1;
  var widget=$.financeVoucherComponents.createFilter({kind:'heading'}),$summary=$('<small>'),$pages=$('<div>',{class:'bm-account-pages'}),$size=$('<select>',{'aria-label':'Rows per page'}),$reset=$('<button>',{type:'button',class:'btn btn-outline-secondary btn-sm',text:'Reset filters'});
  [10,25,50,100].forEach(n=>$size.append($('<option>',{value:n,text:n,selected:n===25})));
  $card.append($('<div>',{class:'bm-account-footer'}).append($('<div>',{class:'bm-account-footer-left'}).append($summary,$size,$reset),$pages));
  function value(row,i){
   var $r=$(row),$cell=$r.children('td').eq(i);
   if(i===1&&$r.find('.vs-required').length)return $r.data('savedApproval')?'ON':'OFF';
   if(i===2&&$r.find('.vs-approver').length){var id=String($r.data('savedApprover')||'');return $r.find('.vs-approver option').filter(function(){return this.value===id;}).text()||'Select approver';}
   if(i===3&&$r.find('.vs-reversal-enabled').length)return $r.data('savedReversal')?'ON':'OFF';
   return $.trim($cell.text());
  }
  function matches(){return rows.filter(row=>Object.keys(filters).every(i=>$.financeVoucherComponents.matchesFilter(value(row,Number(i)),filters[i]))).sort((a,b)=>sort<0?0:(desc?-1:1)*value(a,sort).localeCompare(value(b,sort),undefined,{numeric:true}));}
  var exporter=$.blueModernDirectoryTools.mount({card:$card,table:$table,title:$card.find('h5').text(),strictReport:true,getRows:()=>matches().map(row=>$(row).children('td').map((i)=>value(row,i)).get())});
  function render(){var list=matches();page=Math.max(1,Math.min(page,Math.ceil(list.length/size)||1));var start=(page-1)*size,visible=list.slice(start,start+size);
   list.forEach(row=>$body.append(row));rows.forEach(row=>$(row).toggle(visible.includes(row)));$body.children('.vs-empty').remove();
   if(!list.length)$body.append($('<tr>',{class:'vs-empty'}).append($('<td>',{colspan:$table.find('th').length,text:'No matching records',class:'text-center'})));
   if(exporter)exporter.refresh();$.blueVoucherPagination.render({container:$pages,summary:$summary,total:list.length,length:size,start:start,buttonClass:'dv-page-btn',onPage:n=>{page=Math.floor(n/size)+1;render();}});
  }
  function close(){active=-1;widget.close();}
  $table.find('th').each(function(i){var $h=$(this),label=$h.text(),$b=$('<button>',{type:'button',class:'bm-account-col','aria-label':'Filter '+label}).append($('<i>',{class:'fas fa-caret-down'})).appendTo($h);
   $b.on('click',function(e){e.stopPropagation();if(active===i){close();return;}active=i;widget.setTitle(label);
    var values=$.financeVoucherComponents.choiceValues(rows,row=>value(row,i)),selected=Array.isArray(filters[i])?filters[i]:values;
    values=$.financeVoucherComponents.choiceValues(values.concat(selected),v=>v);
    widget.choices(values,selected,next=>{if(next.length===values.length)delete filters[i];else filters[i]=next;page=1;render();});widget.position($b);
   });
  });
  widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(active<0)return;sort=active;desc=$(this).hasClass('bm-col-desc');close();page=1;render();});
  widget.$popup.find('.bm-col-clear').on('click',function(){if(active<0)return;delete filters[active];if(sort===active)sort=-1;close();page=1;render();});
  $(document).on('click',function(e){if(!$(e.target).closest(widget.$popup).length)close();}).on('keydown',e=>{if(e.key==='Escape')close();});
  $size.on('change',function(){size=Number(this.value);page=1;render();});$reset.on('click',()=>{filters={};sort=-1;page=1;size=25;$size.val('25');close();render();});
  $card.on('vs:updated',render);render();
 });

});
</script>
@endpush
