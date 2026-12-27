/* Plot Management: only the selected, server-authorized tab is mounted.
 * The page shell, Pusher connection and Robin conversation are never replaced. */
(function($){
'use strict';
$(function(){
 var $main=$('.main-content.page-content'),$active=$main.children('[data-booking-tab]');
 if(!$active.length)return;
 var current=location.href,request=null,sequence=0,finishSkeleton=null,dispose=[],writes=new Set();
 function busy(){
   return writes.size>0||$('#bmBookingWorkspaceModals .modal.show,[data-booking-tab] .modal.show,.swal2-popup:not(.swal2-toast):visible').length>0;
 }
 function mount(){
   var tab=$active.attr('data-booking-tab');
   if(tab==='sale'){
     $.bookingSaleMount();$.bookingSaleDeleteMount();$.bookingCancellationMount();
     if($.bookingSaleDispose)dispose.push($.bookingSaleDispose);
   }else{
     dispose.push($.blueAccountDirectoryMount());
     if(tab==='proposal'){dispose.push($.bookingProposalMount(),$.bookingProposalEditorMount());}
     else $.bookingDraftMount();
   }
 }
 function unmount(){
   $(document).off('.bmPlotWorkspace');
   $(window).off('.bmPlotWorkspace');
   dispose.forEach(function(fn){if(typeof fn==='function')fn();});
   dispose=[];
   if($.blueActionMenu)$.blueActionMenu.close();
   $('body').removeClass('bm-booking-list-page bm-account-directory-page');
 }
 function notify(message){if($.blueUiFeedback)$.blueUiFeedback.notify('error',message);}
 function clearLoading(){
   if(finishSkeleton)finishSkeleton();
   finishSkeleton=null;
   $active.removeAttr('aria-busy').find('.bm-booking-workspace-tabs a').removeAttr('aria-busy');
 }
 function urlFor(value){
   var url=new URL(value,location.href);
   if(url.origin!==location.origin||url.pathname!==new URL(current).pathname||!['proposal','draft','sale'].includes(url.searchParams.get('tab')))return null;
   return url;
 }
 function navigate(value,pop){
   var url=urlFor(value);
   if(!url)return;
   if(busy()){
     if(pop)history.replaceState(null,'',current);
     notify('Close or finish the current booking action before changing tabs.');
     return;
   }
   if(url.href===current){if(request){++sequence;request.abort();request=null;clearLoading();}return;}
   var ticket=++sequence;
   if(request)request.abort();
   clearLoading();
   if($.blueActionMenu)$.blueActionMenu.close();
   finishSkeleton=$.blueTableSkeleton.begin($active.find('#bmAccountDirectory tbody,#bmBookingTable tbody'),{directory:true,rows:10});
   $active.attr('aria-busy','true').find('.bm-booking-workspace-tabs a').filter(function(){return this.href===url.href;}).attr('aria-busy','true');
   request=$.ajax({url:url.href,method:'GET',dataType:'html',headers:{'X-Booking-Workspace':'fragment','Accept':'text/html'},timeout:30000})
    .done(function(html){
      if(ticket!==sequence)return;
      // Inert parse; never evaluate scripts from an AJAX response. The only
      // script element kept is the draft list's existing non-executable JSON.
      var parsed=new DOMParser().parseFromString(html,'text/html'),$response=$(parsed);
      var $next=$response.find('.content-wrapper[data-booking-tab]'),$styles=$response.find('style[data-plot-workspace-style]'),$modals=$response.find('#bmBookingWorkspaceModals');
      if($next.length!==1||$next.attr('data-booking-tab')!==url.searchParams.get('tab')||!$styles.length){
         if(pop)history.replaceState(null,'',current);
         notify('Unable to open this booking tab. Check your permissions and try again.');return;
      }
      if(busy()){if(pop)history.replaceState(null,'',current);notify('Finish the current booking action before switching tabs.');return;}
      $next.add($modals).find('script').not('script#draft-bank-candidates[type="application/json"]').remove();
      clearLoading();unmount();
      $('head style[data-plot-workspace-style]').remove();$styles.appendTo('head');
      $('#bmBookingWorkspaceModals').remove();
      $active.replaceWith($next);$active=$next;
      if($modals.length)$modals.insertAfter($main);
      if(!pop)history.pushState(null,'',url.href);
      current=url.href;
      mount();
    }).fail(function(xhr,status){
      if(ticket!==sequence||status==='abort')return;
      if(pop)history.replaceState(null,'',current);
      notify(xhr.status===403?'You do not have access to this booking tab.':'Unable to load the selected booking tab. Try again.');
    }).always(function(){if(ticket===sequence){request=null;clearLoading();}});
 }
 // Existing mutation requests must finish before their native forms are unmounted.
 $(document).on('ajaxSend.bmBookingWorkspaceNav',function(_event,xhr,settings){
   var url=new URL(settings.url,location.href);
   if(url.origin===location.origin&&!/^(GET|HEAD|OPTIONS)$/i.test(settings.type||'GET')&&url.pathname.indexOf('/admin/booking/')!==-1)writes.add(xhr);
 }).on('ajaxComplete.bmBookingWorkspaceNav',function(_event,xhr){writes.delete(xhr);})
 .on('click.bmBookingWorkspaceNav','.bm-booking-workspace-tabs a, #proposal-detail-modal a[href*="/booking/workspace?tab=draft"]',function(event){
   if(event.ctrlKey||event.metaKey||event.shiftKey||event.altKey||event.which>1)return;
   var url=urlFor(this.href);if(!url)return;
   event.preventDefault();
   var $modal=$(this).closest('.modal.show');
   if($modal.length){$modal.one('hidden.bs.modal',function(){navigate(url.href,false);});$modal.modal('hide');return;}
   navigate(url.href,false);
 });
 $(document).on('bm:booking-stage-advanced.bmBookingWorkspaceNav',function(_event,tab){
   var $link=$active.find('.bm-booking-workspace-tabs a').filter(function(){return new URL(this.href).searchParams.get('tab')===tab;});
   if($link.length===1){
     var href=$link[0].href,from=current,attempt=0;
     // SweetAlert resolves its result before the close animation necessarily
     // ends. Wait locally for that animation and the completed write, never
     // fetch or replace a newly opened editor.
     function advance(){
       if(current!==from||request)return;
       if(!busy()){navigate(href,false);return;}
       if(++attempt<15)setTimeout(advance,100);
       else notify('Booking saved. Select the next tab when you are ready.');
     }
     setTimeout(advance,0);
   }else $(document).trigger('bm:account-refresh',[true]);
 });
 $(window).on('popstate.bmBookingWorkspaceNav',function(){navigate(location.href,true);});
 mount();
});
})(jQuery);
