/* Canonical finance feedback, Tom Select and form/iframe skeleton surfaces.
 * jQuery only. Reuse across voucher screens; never echo backend SQL/HTML.
 */
(function($){
 'use strict';
 if(!$ || $.financeVoucherFeedback)return;
 function toast(type,message){
    var value=String(message||'Operation failed. Please try again.').trim();
    var host=window;
    try{if(window.parent && window.parent!==window && window.parent.toastr)host=window.parent;}catch(_){}
    if(host.toastr && typeof host.toastr[type]==='function'){
      host.toastr.options= $.extend({},host.toastr.options||{},{closeButton:true,progressBar:true,timeOut:5500,escapeHtml:true});
      host.toastr[type](value);
    }else{
      // Accessible fallback, not native alert() and never untrusted HTML.
      var $item=$('<div>',{'class':'alert alert-'+(type==='success'?'success':'danger')+' fvc-feedback-fallback',role:'alert',text:value});
      $('body').append($item);$item.delay(6500).fadeOut(300,function(){$item.remove();});
    }
 }
 function safeError(xhr,defaultMessage){
    var data=xhr&&xhr.responseJSON||{};
    var codes={403:'You do not have permission to perform this action.',
      419:'Your session expired. Refresh the page and sign in again.',
      422:'Please correct the highlighted fields.',
      409:'This voucher cannot be saved in its current state.',
      500:'Unable to save. Contact the administrator.'};
    // Never present SQLSTATE, SQL, connection details, stack traces or HTML.
    var msg=String(data.message||codes[xhr&&xhr.status]||defaultMessage||'Unable to save.');
    if(/sqlstate|\bconnection\b|\binsert into\b|\bselect .*from\b|stack trace|\bexception\b/i.test(msg))
      msg=codes[xhr&&xhr.status]||'Unable to save. Contact the administrator.';
    var details=[];
    if(data.errors)$.each(data.errors,function(_,item){
      $.each($.isArray(item)?item:[item],function(_,entry){
        var t=String(entry||'');
        if(!/sqlstate|\bconnection\b|\binsert into\b|\bexception\b/i.test(t))details.push(t);
      });
    });
    // Laravel validation summaries often repeat the first field error, with
    // an "(and N more errors)" suffix. Prefer distinct field messages for
    // validation responses; retain safe general messages for other failures.
    details=details.map(function(t){return t.trim();}).filter(function(t,i,a){return t&&a.indexOf(t)===i;});
    if(xhr&&xhr.status===422&&details.length)return details.join(' ');
    return [msg].concat(details.filter(function(t){return t!==msg;}).slice(0,4)).join(' ');
 }
 function tom($select){
    if(typeof window.TomSelect!=='function')return;
    $($select).filter('select').each(function(){
      var element=this,$element=$(element);
      if(element.tomselect){element.tomselect.sync();return;}
      if($.fn.select2 && $element.data('select2'))$element.select2('destroy');
      // Old select2 classes and form styles must not paint a second select
      // over the canonical TomSelect control inside a finance modal.
      $element.removeClass('select2 select2-hidden-accessible').removeAttr('data-select2-id');
      new window.TomSelect(element,{create:false,allowEmptyOption:true,
        maxOptions:200,maxItems:element.multiple?null:1,
        plugins:element.multiple && element.hasAttribute('data-ts-removable') ? {remove_button:{title:'Remove selected employee'}} : {},
        sortField:{field:'text',direction:'asc'},
        // Keep dropdown anchored to its input; appending to modal-content
        // placed its options at the very bottom of the screen.
        // Accounting tables are scroll containers. Their dropdowns must be
        // portaled to this document body to avoid clipping behind the table.
        // Other modal controls stay anchored to their own field.
        dropdownParent:$element.closest('.fvc-entry-table, .bt-modern-modal').length?'body':null,
        dropdownClass:'ts-dropdown fvc-global-ts-dropdown',
        onInitialize:function(){this.wrapper.classList.add('fvc-ts-ready');}});
    });
 }
 function tableSkeleton($table,show){
    var $node=$($table).first(),$body=$node.find('tbody').first();
    if(!$body.length)return;
    if(!show){
      var stop=$node.data('fvc-cell-skeleton-stop');
      if(stop){stop();$node.removeData('fvc-cell-skeleton-stop');}
      return;
    }
    if($node.data('fvc-cell-skeleton-stop'))return;
    if(!$.blueTableSkeleton||!$.isFunction($.blueTableSkeleton.begin))return;
    var $headers=$node.find('thead tr').last().children('th');
    var widths=$node.data('skeleton-widths')||[];
    var hidden=$headers.map(function(){return $(this).css('display')==='none';}).get();
    var stop=$.blueTableSkeleton.begin($body,{rows:10,columns:$headers.length||1,widths:widths,hidden:hidden,directory:true});
    $node.data('fvc-cell-skeleton-stop',stop);
 }
 function bindTableSkeleton(selector){
    var $table=$(selector);
    if(!$table.length||$table.data('fvc-table-skeleton-bound'))return;
    $table.data('fvc-table-skeleton-bound',true);
    $table.on('preXhr.dt.fvcSkeleton',function(){tableSkeleton($table,true);})
      .on('draw.dt.fvcSkeleton error.dt.fvcSkeleton',function(){
        // A successful DataTables draw replaces the body placeholder with rows;
        // a failed request restores the detached rows saved by begin().
        tableSkeleton($table,false);
      });

 }
 function skeleton($target,show){
    var $root=$($target);
    if(!$root.length)return;
    if(show){
      if($root.children('.fvc-modal-skeleton').length)return;
      var $placeholder=$('<div>',{'class':'fvc-modal-skeleton',role:'status','aria-label':'Loading form'});
      for(var i=0;i<4;i++){
        var $row=$('<div>',{'class':'fvc-skeleton-row'});
        for(var n=0;n<(i===2?1:3);n++)$row.append($('<span>',{'class':'fvc-skeleton-shimmer'}));
        $placeholder.append($row);
      }
      $root.addClass('fvc-is-loading').append($placeholder);
    }else{$root.removeClass('fvc-is-loading').children('.fvc-modal-skeleton').remove();}
 }
 // Modal contents can be detached and appended after page-ready (Extra/CV).
 // Initialize only when visible and resync choices populated by legacy AJAX.
 $(document).on('shown.bs.modal.fvcSelects','.fvc-modern-modal',function(){
   var $modal=$(this);
   // Extra uses TomSelect on every field, including dynamically relocated
   // collection/settlement controls. Other modules opt in explicitly.
   var $selects=$modal.hasClass('fvc-modal-purple')?
     $modal.find('select').not('[multiple]'):
     $modal.find('select.fvc-tom-select,select[data-posting-allocation],select[data-bank-settlement-account]');
   tom($selects);
 });
 $(document).ajaxSuccess(function(){
   $('.fvc-modern-modal.show select.tomselected, .bm-modern-draft select.tomselected').each(function(){
     if(this.tomselect)this.tomselect.sync();
   });
 });
 $.financeVoucherFeedback={toast:toast,error:safeError,enhanceSelects:tom,skeleton:skeleton,tableSkeleton:tableSkeleton,bindTableSkeleton:bindTableSkeleton};
})(jQuery);
