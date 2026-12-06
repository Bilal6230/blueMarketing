(function($){
'use strict';
$(function(){
  $('#policy-editor').on('hide.bs.modal',function(e){if($('#policy-form').data('busy'))e.preventDefault();});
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
        $form.find('[name=threshold]').val(r.state.current.threshold);
        $form.removeData('busy');
        $('#policy-editor').modal('hide');
        if(window.toastr)toastr.success(r.message);
        $(document).trigger('bm:account-refresh',[true]);
      }).fail(function(xhr){
        var r=xhr.responseJSON||{},errors=[];
        $.each(r.errors||{},function(k,v){errors=errors.concat(v);});
        var message=errors.join(' ')||r.message||'Save failed. Reload and try again.';
        $feedback.addClass('text-danger').text(message);
        if(window.toastr)toastr.error(message);
      }).always(function(){$form.removeData('busy');$button.prop('disabled',false);});
  });
});
})(window.jQuery);
