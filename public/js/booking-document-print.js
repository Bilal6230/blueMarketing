(function($){
'use strict';
$(function(){
  $('#print-issue,#print-settings').on('submit',function(e){
    e.preventDefault();var $f=$(this),$btn=$f.find(':submit'),$feedback=$f.is('#print-settings')&&$('#settings-feedback').length?$('#settings-feedback'):$('#print-error');
    if($f.data('busy'))return;
    $f.data('busy',true);$btn.prop('disabled',true);$feedback.removeClass('success').text('');
    $.ajax({url:$f.attr('action'),method:'POST',data:$f.serialize(),dataType:'json'})
      .done(function(r){if(r.url)window.location.assign(r.url);else if($f.find('[name=paper_name]').val())window.location.reload();else $feedback.addClass('success').text(r.message||'Saved.');})
      .fail(function(x){var r=x.responseJSON||{},errors=[];$.each(r.errors||{},function(k,v){errors=errors.concat(v);});$feedback.text(errors.join(' ')||r.message||'Request failed.');})
      .always(function(){$f.removeData('busy');$btn.prop('disabled',false);});
  });
  $('#print-issue [name=mode]').on('change',function(){
    var data=$(this).val()==='data';
    if(data)$('#print-issue [name=paper]').val('folio');
    $('.sheet-guide').toggleClass('data',data);
    $('#mode-note').text(data?'Data only: alignment guides are visible on screen but omitted from the stationery print. Continuation sheets remain full.':'Full document includes headings, labels and tables.');
  }).trigger('change');
  $('#stationery-guides').on('change',function(){$('.sheet.data').toggleClass('hide-guides',!this.checked);});
  $('#print-document').on('click',function(){window.print();});
});
})(window.jQuery);