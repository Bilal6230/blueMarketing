(function($){
 'use strict';
 $(function(){
  var $modal=$('#bm-task-teams').appendTo('body'),$form=$modal.find('form'),$manager=$form.find('[name=manager_id]'),$employees=$form.find('[data-team-employees]'),teams=[],ready=false,busy=false;
  if(!$modal.length)return;
  function failure(xhr,message){$.blueUiFeedback.failure($form,xhr,message);}
  function selected(){return teams.find(t=>String(t.manager_id)===String($manager.val()))?.employee_profile_ids||[];}
  function applyTeam(){var ids=selected().map(String);$employees.find('input').each(function(){this.checked=ids.includes(this.value);});}
  $('[data-task-teams]').on('click',function(){
   if(busy)return;
   busy=true;ready=false;$form.find('button[type=submit]').prop('disabled',true);
   $.getJSON($form.attr('data-list-url')).done(function(data){
    teams=data.teams||[];$manager.empty().append($('<option>').val('').text('Select manager'));
    (data.managers||[]).forEach(user=>$manager.append($('<option>').val(user.id).text(user.name)));
    $employees.empty();(data.employees||[]).forEach(function(employee){
     var $item=$('<label class="d-block mb-2">').append($('<input type="checkbox" class="mr-2" name="employee_profile_ids[]">').val(employee.id));
     $item.append(document.createTextNode(employee.name+' ('+employee.employee_code+')'));$employees.append($item);
    });
    $manager.val('');applyTeam();ready=true;$modal.modal('show');
   }).fail(function(xhr){failure(xhr,'Unable to load task teams.');}).always(function(){busy=false;$form.find('button[type=submit]').prop('disabled',!ready);});
  });
  $manager.on('change',applyTeam);
  $form.on('submit',function(event){
   event.preventDefault();if(busy||!ready||!$.blueUiFeedback.validate($form))return;
   var manager=$manager.find('option:selected').text(),labels=$employees.find(':checked').map(function(){return $.trim($(this).parent().text());}).get();
   busy=true;var $submit=$form.find('button[type=submit]').prop('disabled',true);
   var $preview=$('<div>').append($('<p>').text(manager),$('<p>').text(labels.length?'Assign: '+labels.join(', '):'Revoke all task team access.'));
   Promise.resolve($.blueUiFeedback.confirm({title:'Save task team?',html:$preview[0],confirmText:'Save'})).then(function(confirmed){
    if(!confirmed)return;
    $.blueUiFeedback.processing();
    return $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
      .done(function(data){$.blueUiFeedback.notify('success',data.message||'Task team saved.');$modal.modal('hide');})
      .fail(function(xhr){failure(xhr,'Unable to save task team.');});
   }).finally(function(){busy=false;$submit.prop('disabled',false);});
  });
 });
})(jQuery);
