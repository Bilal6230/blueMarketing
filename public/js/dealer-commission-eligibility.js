(function($){'use strict';$(function(){
var $modal=$('#dealer-eligibility-modal'),$body=$modal.find('.modal-body'),pending=null;
$(document).on('click','.eligibility-refresh',function(){$(document).trigger('bm:account-refresh',[true]);});
$(document).on('click','.eligibility-open',function(){
 if(pending)pending.abort();
 $body.empty();for(var i=0;i<5;i++)$body.append($('<p>').append($('<span>',{'class':'bm-cell-skeleton',style:'display:block;height:18px;width:75%'})));
 $modal.modal('show');
 pending=$.ajax({url:$(this).attr('data-url'),dataType:'html',cache:false}).done(function(html){$body.html(html);}).fail(function(x,status){if(status!=='abort')$body.text('Unable to load eligibility evidence. Please retry.');});
});
$modal.on('hide.bs.modal',function(){if(pending)pending.abort();});
});})(window.jQuery);
