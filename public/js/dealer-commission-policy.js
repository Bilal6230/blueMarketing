(function($){
'use strict';
$(function(){
  $('#policy-form').on('submit',function(e){
    e.preventDefault();
    var $form=$(this),$button=$form.find(':submit'),$feedback=$('#policy-feedback');
    if($form.data('busy'))return;
    $form.data('busy',true);$button.prop('disabled',true);$feedback.removeClass('text-danger text-success').empty();
    $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json'})
      .done(function(r){
        $('#policy-current').text(r.state.current.threshold+'%');
        $form.find('[name=expected_version]').val(r.version);
        $form.find('[name=reason]').val('');
        var $body=$('#policy-history').empty();
        r.state.history.slice().reverse().forEach(function(row){
          var $tr=$('<tr>');
          [row.revision,row.threshold+'%',row.actor_id,row.changed_at,row.reason].forEach(function(value){$tr.append($('<td>').text(value));});
          $body.append($tr);
        });
        $feedback.addClass('text-success').text(r.message);
      }).fail(function(xhr){
        var r=xhr.responseJSON||{},errors=[];
        $.each(r.errors||{},function(k,v){errors=errors.concat(v);});
        $feedback.addClass('text-danger').text(errors.join(' ')||r.message||'Save failed. Reload and try again.');
      }).always(function(){$form.removeData('busy');$button.prop('disabled',false);});
  });
});
})(window.jQuery);
