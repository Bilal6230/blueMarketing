(function($){
'use strict';
$(function(){
 var $root=$('#financial-account-mapping'),$modal=$('#fam-modal'),$form=$('#fam-form');
 if(!$form.length)return;
 $modal.appendTo('body');
 var $head=$('#fam-head'),$sub=$('#fam-sub'),headTs=null,subTs=null,$row=null,busy=false;
 var heads={};$head.find('option').each(function(){heads[this.value]=$(this).text();});
 var options=$sub.find('option[value!=""]').map(function(){return {value:String(this.value),head:String($(this).attr('data-head')),text:$(this).text()};}).get();
 function setHead(value){if(headTs)headTs.setValue(value,true);else $head.val(value);}
 function populate(head,selected){
  var list=options.filter(function(a){return !head||a.head===head;});
  if(!list.some(function(a){return a.value===selected;}))selected='';
  if(subTs){subTs.clear(true);subTs.clearOptions();subTs.addOptions(list);subTs.refreshOptions(false);subTs.setValue(selected,true);}
  else{$sub.empty().append($('<option>',{value:'',text:'Search Sub Head Account'}));list.forEach(function(a){$sub.append($('<option>',{value:a.value,text:a.text}));});$sub.val(selected);}
 }
 function headChanged(v){populate(String(v||''),String($sub.val()||''));}
 function subChanged(v){var a=options.find(function(x){return x.value===String(v);});if(a){setHead(a.head);populate(a.head,a.value);}}
 if(window.TomSelect){
  headTs=new TomSelect($head[0],{create:false,maxItems:1,dropdownParent:'body',dropdownClass:'ts-dropdown fam-dropdown',onChange:headChanged});
  subTs=new TomSelect($sub[0],{create:false,maxItems:1,dropdownParent:'body',dropdownClass:'ts-dropdown fam-dropdown',onChange:subChanged});
 }else{$head.on('change',function(){headChanged(this.value);});$sub.on('change',function(){subChanged(this.value);});}
 function count(){var total=$root.find('tr[data-role]').length,done=$root.find('tr[data-role]').filter(function(){return !!$(this).attr('data-mapping');}).length;$('#fam-count').text(done+' of '+total+' configured');}
 count();
 $root.on('click','.fam-edit',function(){
  if(busy)return;
  $row=$(this).closest('tr');var id=$row.attr('data-mapping'),a=options.find(function(x){return x.value===id;});
  $.blueValidationFeedback.clear($form);
  $form.find('[name=account_key]').val($row.attr('data-role'));
  $('#fam-title').text((a?'Edit ':'Link ')+$row.find('.fam-label').text());
  $('#fam-help').text($row.find('.fam-help').text());
  setHead(a?a.head:'');populate(a?a.head:'',a?a.value:'');$modal.modal('show');
 });
 var query=new URLSearchParams(window.location.search);
 if(query.get('tab')==='financial-account-mapping'&&query.has('mapping')){
  var key=query.get('mapping');
  var $target=$root.find('tr[data-role]').filter(function(){return $(this).attr('data-role')===key;}).first();
  if($target.length){
   $target.addClass('fam-target').attr('tabindex','-1');
   $target[0].scrollIntoView({block:'center'});
   $target.find('.fam-edit').trigger('click');
   query.delete('mapping');
   window.history.replaceState(null,'',window.location.pathname+(query.toString()?'?'+query.toString():'')+window.location.hash);
  }
 }
 $form.on('submit',function(e){
  e.preventDefault();e.stopImmediatePropagation();
  if(busy||!$.blueUiFeedback.validate($form))return;
  var a=options.find(function(x){return x.value===String($sub.val())&&x.head===String($head.val());});
  if(!a){$.blueValidationFeedback.showErrors($form,{account_mapping_id:['Select a valid Head and Sub Head Account.']});return;}
  busy=true;var $button=$form.find('[type=submit]').prop('disabled',true);
  function finish(){busy=false;$button.prop('disabled',false);}
  $.blueUiFeedback.confirm({title:'Save account mapping?',text:'This account will be used for future transactions.',confirmText:'Save'}).then(function(ok){
   if(!ok){finish();return;}
   $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),headers:{Accept:'application/json'}})
   .done(function(r){$row.attr('data-mapping',a.value);$row.find('.fam-head').text(heads[a.head]);$row.find('.fam-sub').text(a.text);$row.find('.fam-status').removeClass('badge-warning').addClass('badge-success').text('Configured');$row.find('.fam-edit').text('Edit Account');count();$modal.modal('hide');$.blueUiFeedback.notify('success',r.message);})
   .fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save account mapping.');}).always(finish);
  },finish);
 });
});
})(jQuery);
