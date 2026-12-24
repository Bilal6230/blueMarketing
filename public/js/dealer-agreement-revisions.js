(function($){'use strict';$(function(){
var $modal=$('#dealer-revision-modal'),$body=$modal.find('.modal-body'),url='',pending=null;
function fields(){var $f=$body.find('[name=commission_type]').closest('form'),fixed=$f.find('[name=commission_type]').val()==='fixed';var $basis=$f.find('[name=basis]');$basis.find('option').each(function(){$(this).prop('disabled',fixed?this.value!=='fixed':this.value==='fixed');});if(fixed)$basis.val('fixed');else if(!$basis.val()||$basis.val()==='fixed')$basis.val('after_discount');$f.find('.revision-fixed').toggle(fixed).find('input').prop('disabled',!fixed).prop('required',fixed);$f.find('.revision-percentage').toggle(!fixed).find('input').prop('disabled',fixed).prop('required',!fixed);}
function load(){if(pending)pending.abort();$body.empty();for(var i=0;i<5;i++)$body.append($('<p>').append($('<span>',{'class':'bm-cell-skeleton',style:'display:block;height:18px;width:75%'})));pending=$.ajax({url:url,dataType:'html',cache:false}).done(function(html){$body.html(html);$body.find('form').attr('novalidate','novalidate');fields();}).fail(function(x,status){if(status!=='abort')$body.text('Unable to load agreement.');});}
$(document).on('click','.revision-open',function(){url=$(this).attr('data-url');$modal.modal('show');load();});
$body.on('change','[name=commission_type]',fields);
$body.on('submit','.revision-form',function(e){
e.preventDefault();var $f=$(this);if($f.data('busy')||!$.blueUiFeedback.validate($f))return;
$f.data('busy',true);var $btn=$f.find(':submit').prop('disabled',true);$f.find('.revision-error').empty();
function finish(){$f.removeData('busy');$btn.prop('disabled',false);}
$.blueUiFeedback.confirm({title:'Save dealer agreement revision?',confirmText:'Yes, Save'}).then(function(ok){
if(!ok){finish();return;}
$.ajax({url:$f.attr('action'),method:'POST',data:new FormData($f[0]),processData:false,contentType:false,dataType:'json'})
.done(function(r){$.blueUiFeedback.notify('success',r.message);$(document).trigger('bm:account-refresh',[true]);if(r.reload){location.reload();return;}load();})
.fail(function(x){$.blueUiFeedback.failure($f,x,'Unable to save revision.');}).always(finish);
},finish);
});
$modal.on('hide.bs.modal',function(e){if($body.find('form').filter(function(){return $(this).data('busy');}).length){e.preventDefault();return;}if(pending)pending.abort();});
});})(window.jQuery);
