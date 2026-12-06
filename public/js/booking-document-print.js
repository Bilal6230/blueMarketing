(function($){
'use strict';
$(function(){
  $('#print-issue,#print-settings').on('submit',function(e){
    e.preventDefault();var $f=$(this),$btn=$f.find(':submit');
    if($f.data('busy'))return;
    $f.data('busy',true);$btn.prop('disabled',true);$('#print-error').text('');
    $.ajax({url:$f.attr('action'),method:'POST',data:$f.serialize(),dataType:'json'})
      .done(function(r){if(r.url)window.location.assign(r.url);else $('#print-error').text(r.message||'Saved.');})
      .fail(function(x){var r=x.responseJSON||{},errors=[];$.each(r.errors||{},function(k,v){errors=errors.concat(v);});$('#print-error').text(errors.join(' ')||r.message||'Request failed.');})
      .always(function(){$f.removeData('busy');$btn.prop('disabled',false);});
  });
  $('#print-document').on('click',function(){window.print();});
});
})(window.jQuery);