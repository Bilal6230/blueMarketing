(function($){
 'use strict';
 $(function(){
  var $modal=$('#bm-task-teams').appendTo('body'),$form=$modal.find('form'),$manager=$form.find('[name=manager_id]'),
      $employees=$form.find('[data-team-employees]'),$picker=$form.find('[data-team-picker]'),$search=$form.find('[data-team-search]'),
      $submit=$form.find('button[type=submit]'),$status=$form.find('[data-team-status]'),$empty=$form.find('[data-team-empty]'),
      $stale=$form.find('[data-team-stale]'),$noMatches=$form.find('[data-team-no-matches]'),
      $managerHelp=$form.find('[data-task-team-manager-help]'),$noEligible=$form.find('[data-team-no-eligible]'),teams=[],staff=[],managers=[],ready=false,busy=false;
  if(!$modal.length)return;
  function failure(xhr,message){$.blueUiFeedback.failure($form,xhr,message);}
  function selected(){
   var manager=String($manager.val()||'');
   if(!manager)return [];
   return Array.from(new Set(teams.filter(t=>String(t.manager_id)===manager)
    .flatMap(t=>Array.isArray(t.employee_profile_ids)?t.employee_profile_ids:[]).map(String)));
  }
  function eligibleStaff(){
   var id=String($manager.val()||''),manager=managers.find(u=>String(u.id)===id);
   var excluded=new Set((Array.isArray(manager?.own_profile_ids)?manager.own_profile_ids:[]).map(String));
   return manager?staff.filter(employee=>!excluded.has(String(employee.id))):[];
  }
  function checked(){return $employees.find('input[type=checkbox]:checked');}
  function updateState(){
   var hasManager=ready&&!!$manager.val(),assigned=selected(),eligible=$employees.find('input[type=checkbox]'),current=checked().length;
   var eligibleIds=new Set(eligible.map(function(){return this.value;}).get());
   $picker.prop('hidden',!hasManager||!eligible.length);$empty.prop('hidden',!ready||!!staff.length);
   $noEligible.prop('hidden',!hasManager||!staff.length||!!eligible.length);
   $stale.prop('hidden',!hasManager||!assigned.some(id=>!eligibleIds.has(id)));
   $submit.prop('disabled',busy||!hasManager||(!current&&!assigned.length));
   eligible.prop('disabled',busy||!hasManager);
   $search.prop('disabled',busy||!hasManager);
   $manager.prop('disabled',busy||!ready||$manager.find('option').length<=1);
   $status.text(!ready?'Select a manager once task teams are loaded.':!hasManager?'Select a manager first. '+staff.length+' active employee profile(s) available.':
    staff.length?current+' selected of '+eligible.length+' eligible employee profiles. Tick the other employees this manager should monitor.':
      '0 active employee profiles available in this project.');
  }
  function filterEmployees(){
   var term=$.trim($search.val()||'').toLowerCase(),matches=0;
   $employees.children('label').each(function(){
    var visible=!term||$(this).text().toLowerCase().includes(term);
    $(this).prop('hidden',!visible).toggleClass('d-flex',visible);if(visible)matches++;
   });
   $noMatches.prop('hidden',!term||!!matches);
  }
  function applyTeam(){
   var ids=selected();$employees.empty();
   eligibleStaff().forEach(function(employee){
    var $item=$('<label class="d-flex align-items-center border-bottom py-2 mb-0">');
    var $box=$('<input type="checkbox" name="employee_profile_ids[]" class="mr-2">').val(employee.id).prop('checked',ids.includes(String(employee.id)));
    $item.append($box,$('<span>').text(employee.name+(employee.employee_code?' ('+employee.employee_code+')':'')));$employees.append($item);
   });
   $search.val('');filterEmployees();updateState();
  }
  function load(){
   if(busy)return;
   busy=true;ready=false;teams=[];staff=[];managers=[];$manager.empty().append($('<option>').val('').text('Select manager'));
   $employees.empty();$managerHelp.text('');$search.val('');$noMatches.prop('hidden',true);
   $form.find('[data-task-team-error]').prop('hidden',true);$form.find('[data-task-team-loading]').prop('hidden',false);updateState();
   $.getJSON($form.attr('data-list-url')).done(function(data){
    teams=Array.isArray(data.teams)?data.teams:[];
    staff=Array.isArray(data.employees)?data.employees:[];
    managers=Array.isArray(data.managers)?data.managers:[];
    managers.forEach(user=>$manager.append($('<option>').val(user.id).text(user.name)));
    if(!managers.length)$managerHelp.text('No active non-admin users with Employee Task Read permission in this project. Check Administration → Users and Roles.');
    $manager.val('');ready=true;applyTeam();
   }).fail(function(){$form.find('[data-task-team-error]').prop('hidden',false);}).always(function(){
    busy=false;$form.find('[data-task-team-loading]').prop('hidden',true);updateState();
   });
  }
  $('[data-task-teams]').on('click',function(){if(busy)return;$modal.modal('show');load();});
  $form.find('[data-task-team-retry]').on('click',load);
  $manager.on('change',applyTeam);
  $search.on('input',filterEmployees);
  $employees.on('change','input[type=checkbox]',updateState);
  $form.on('submit',function(event){
   event.preventDefault();if(busy||!ready||!$manager.val()||(!checked().length&&!selected().length)||!$.blueUiFeedback.validate($form))return;
   var manager=$manager.find('option:selected').text(),labels=checked().map(function(){return $.trim($(this).parent().text());}).get(),payload=$form.serialize();
   busy=true;updateState();
   var $preview=$('<div>').append($('<p>').text(manager),$('<p>').text(labels.length?'Assign: '+labels.join(', '):'Revoke all task team access.'));
   Promise.resolve($.blueUiFeedback.confirm({title:'Save task team?',html:$preview[0],confirmText:'Save'})).then(function(confirmed){
    if(!confirmed)return;
    $.blueUiFeedback.processing();
    return $.ajax({url:$form.attr('action'),method:'POST',data:payload,dataType:'json',headers:{Accept:'application/json'}})
      .done(function(data){$.blueUiFeedback.notify('success',data.message||'Task team saved.');$modal.modal('hide');})
      .fail(function(xhr){failure(xhr,'Unable to save task team.');});
   }).finally(function(){busy=false;updateState();});
  });
 });
})(jQuery);
