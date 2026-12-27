/* BlueMarketing compact voucher directory chrome.
 * Only presentation relocation: original jQuery handlers, forms and finance routes remain unchanged.
 * Keep controls in their original DOM identity via detach(), never clone posting forms.
 */
(function ($) {
    'use strict';
    // Central popover anatomy shared by Cheque, Online, CV, Draft, Extra.
    // CR/JV already ship their own controls; the same CSS tokens style them.
    $.financeVoucherUi=$.financeVoucherUi||{};
    $.financeVoucherUi.normalizePopover=function($popup){
        if(!$popup||!$popup.length||$popup.data('fvd-normalized'))return;
        var $actions=$popup.find('.bm-heading-column-actions,.fvd-pop-actions').first();
        var $control=$popup.find('.bm-heading-column-control,.fvd-pop-filter').first();
        if(!$actions.length||!$control.length)return;
        var $sort=$('<div>',{'class':'fvd-sort-options'});
        $actions.find('.bm-col-asc,.bm-col-desc,.fvd-sort-asc,.fvd-sort-desc')
            .detach().appendTo($sort);
        $control.before($sort);
        $popup.data('fvd-normalized',true);
    };
    $(function () {
        // Popovers are attached to body, so explicitly inherit page palette.
        if($('.jv-page').length)$('#jv-excel-pop').css('--fvd-accent','#087cfa');
        if($('#dv-page').length)$('#dv-excel-popover').css('--fvd-accent',$('#dv-page').css('--dv-accent'));
        // Finance directory chrome is declarative. Legacy top filters stay in their
        // original DOM for backwards-compatible data loading, but are never exposed
        // as an extra toolbar/modal. Column headings own filtering and sorting.
        function headerActions($header) {
            var $right=$header.children('.bm-header-actions').first();
            if(!$right.length){
                $right=$('<div>',{'class':'bm-header-actions d-flex align-items-center flex-wrap'});
                $header.append($right);
            }
            return $right;
        }
        function moveCreate($root, selector, $header) {
            var $button=$root.find(selector).first();
            if($button.length)$button.detach().addClass('bm-header-new btn-sm').appendTo(headerActions($header));
        }
        // Centralize the complete header action group; do not leave Dashboard
        // floating beside the title on Bank Transfer or Plot vouchers.
        function alignActions($header) {
            if(!$header.length)return;
            var $group=headerActions($header);
            $header.children('a[href],button').filter(function(){
                return /dashboard|approvals/i.test($.trim($(this).text()));
            }).detach().prependTo($group);
            $header.children('div').not($group).each(function(){
                var $div=$(this);
                if(!$div.find('h1,h2,h3,h4,h5').length){
                    $div.find('a[href],button').filter(function(){
                        return /dashboard|approvals/i.test($.trim($(this).text()));
                    }).detach().prependTo($group);
                    if(!$div.children().length)$div.remove();
                }
            });
        }
        var $daily=$('#dv-page');
        if($daily.length){
            var $dh=$daily.find('.content-header .container-fluid').first();
            moveCreate($daily,'#dv-create-voucher',$dh);
        }
        var $jv=$('.jv-page');
        if($jv.length){
            var $jh=$jv.find('.jv-head').first();
            moveCreate($jv,'#jv-add',$jh);
        }
        $.each([
            ['#bankTransferApp','#openTransferCreate','.bt-heading'],
            ['#plotReceiptApp','#prNewVoucher','.pr-heading'],
            ['#plotPurchaseApp','#ppNewVoucher','.bm-voucher-heading']
        ],function(_,cfg){
            var $root=$(cfg[0]);if(!$root.length)return;
            var $header=$root.find(cfg[2]).first();
            alignActions($header);
            moveCreate($root,cfg[1],$header);
        });
        // Voucher Links remains a real selectable control beside Search.
        $.each([
            ['.cheque-register-page','#cheque-link-filter','#cheque-filter-form','.cheque-table-panel','.cheque-heading'],
            ['.online-register-page','#online-link-filter','#online-filters','.online-table','.online-heading']
        ],function(_,cfg){
            var $root=$(cfg[0]);if(!$root.length)return;
            var $link=$root.find(cfg[1]),$form=$(cfg[2]);
            var $toolbar=$root.find(cfg[3]+'>.d-flex').first();
            var $search=$toolbar.children('div').last();
            if($link.length&&$toolbar.length){
                var $label=$('<label>',{'class':'bm-inline-link-filter mb-0'}).text('Voucher Links');
                // TomSelect hides its original <select>. Keep that original
                // inside the hidden form, and build a clean native toolbar select.
                // This avoids the label-only bug on both registers.
                var $native=$('<select>',{'class':'form-control form-control-sm fvd-voucher-links',
                    id:$link.attr('id')+'-toolbar','aria-label':'Filter voucher linkage'});
                $link.children('option').each(function(){
                    $native.append($('<option>',{value:$(this).val(),text:$(this).text()}));
                });
                $link.removeAttr('name');
                $native.val($link.val()||'');
                $label.append($native);
                if($search.length)$search.before($label);else $toolbar.append($label);
                var $hidden=$('<input>',{type:'hidden',name:'link_status'}).appendTo($form);
                var sync=function(){$hidden.val($native.val()||'');$link.val($native.val()||'');};
                sync();
                $native.on('change.bmLinks',function(){sync();$form.trigger('submit');});
                $form.on('reset.bmLinks',function(){$native.val('');$hidden.val('');});
            }
        });
        // One viewport-height contract for every modern voucher directory.
        // CR remains the verified reference and keeps its own matching sizing code.
        var $directories=$('.bm-voucher-directory').not('.daily-voucher-page');
        $directories.addClass('fvd-fit-viewport');
        function fitDirectories(){
            var $footer=$('.main-footer:visible').first(),footerHeight=$footer.length?$footer.outerHeight():0;
            $directories.each(function(){
                var $page=$(this),top=$page.offset().top;
                var h=Math.max(320,$(window).height()-top-footerHeight-8);
                $page.css('--fvd-directory-height',h+'px');
            });
        }
        fitDirectories();
        $(window).on('resize.fvdLayout',fitDirectories);
        // Draft vouchers: style existing server-rendered list, preserve approval/reject/edit buttons.
        var $draft=$('.bm-modern-draft');
        if ($draft.length) {
            // Draft has no New Voucher and no standalone top filter button.
            $draft.find('#toggleFilters').remove();
            var $draftTable=$draft.find('#bmDraftTable');
            // The list card, table chrome and footer share the CR contract;
            // preserve original server-rendered rows and approval buttons.
            var $draftCard=$draftTable.closest('.custom_card');
            if($draftCard.length){
                // The server Blade nests three visually redundant cards. Move
                // the actual permitted register intact into the shared
                // viewport-height card, preserving all existing handlers/forms.
                $draftCard.detach().addClass('bm-voucher-table-card fvc-draft-list-card')
                    .appendTo($draft);
                $draft.children('.content-header,section.content').hide();
            }
            // Refresh a server-rendered Draft register without reloading the
            // whole page. Leave approval forms and project permissions in Blade.
            $(document).on('finance:draft-saved.fvc',function(){
                if(!$draftTable.length || !$.fn.DataTable ||
                   !$.fn.DataTable.isDataTable($draftTable))return;
                var api=$draftTable.DataTable();
                if($.financeVoucherFeedback)$.financeVoucherFeedback.tableSkeleton($draftTable,true);
                $.ajax({url:window.location.href,type:'GET',dataType:'html',cache:false})
                .done(function(html){
                    var $source=$('<div>').append($.parseHTML(html,document,false))
                        .find('#bmDraftTable');
                    if(!$source.length){
                        if($.financeVoucherFeedback)$.financeVoucherFeedback.toast('error',
                            'Draft saved, but register refresh failed.');return;
                    }
                    var count=$draftTable.find('thead tr:first th').length;
                    var rows=$source.find('tbody>tr').filter(function(){
                        return !$(this).hasClass('bm-cell-skeleton-row')
                            && $(this).children('td').length===count;
                    }).toArray();
                    api.clear();if(rows.length)api.rows.add(rows);
                    api.draw(false);
                    if($.blueVoucherRegisterActions && $.blueVoucherRegisterActions.enhance)
                        $.blueVoucherRegisterActions.enhance($draftTable);
                }).fail(function(){
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.toast('error',
                        'Draft saved; please refresh the register to see it.');
                }).always(function(){
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.tableSkeleton($draftTable,false);
                });
            });
            // The first paint is server-rendered. Enhance those actions now,
            // not only after the first filter / DataTable redraw.
            if($.blueVoucherRegisterActions && $.blueVoucherRegisterActions.enhance)
                $.blueVoucherRegisterActions.enhance($draftTable);
            if($draftTable.length && $.fn.DataTable && !$.fn.DataTable.isDataTable($draftTable)){
                // Blade's "No vouchers found" colspan row is replaced by the DataTables empty message.
                $draftTable.find('tbody .bm-cell-skeleton-row').remove();
                $draftTable.find('tbody tr').filter(function(){
                    return $(this).children('td[colspan]').length>0;
                }).remove();
                $draftTable.DataTable({
                    pageLength:25,lengthMenu:[[10,25,50,100],[10,25,50,100]],
                    order:[[1,'desc']],autoWidth:false,
                    language:{emptyTable:'No draft vouchers found'},
                    dom:'rtp'
                });
            }
            if($.financeVoucherComponents&&$.financeVoucherComponents.attachDataTableHeadingFilters)
                $.financeVoucherComponents.attachDataTableHeadingFilters('#bmDraftTable',{accent:'#1769e0',scroll:true});
            var draftExports=null;
            if($draftCard.length && $draftTable.length && $.blueModernDirectoryTools){
                draftExports=$.blueModernDirectoryTools.mount({
                    card:$draftCard,table:$draftTable,title:'Draft Vouchers',strictReport:true,
                    getRows:function(){
                        if(!$.fn.DataTable||!$.fn.DataTable.isDataTable($draftTable))return [];
                        return $draftTable.DataTable().rows({search:'applied',order:'applied',page:'all'})
                            .nodes().toArray().map(function(row){
                                return $(row).children('td').map(function(){return $.trim($(this).text());}).get();
                            });
                    }
                });
                $draftTable.on('draw.dt.fvcDraftExport',function(){if(draftExports)draftExports.refresh();});
            }
        }
        // Extra Charge: keep existing voucherForm/confirmation lifecycle, only relocate the entry UI.
        var $extra=$('.bm-modern-extra');
        if ($extra.length) {
            var $extraDirectory=$extra.find('#example1').first(),extraDirectoryMounted=false;
            function mountExtraDirectory(){
                if(extraDirectoryMounted||!$extraDirectory.length||!$.fn.DataTable||
                   !$.fn.DataTable.isDataTable($extraDirectory))return;
                extraDirectoryMounted=true;
                if($.financeVoucherComponents&&$.financeVoucherComponents.attachDataTableHeadingFilters)
                    $.financeVoucherComponents.attachDataTableHeadingFilters($extraDirectory,{accent:'#7b4bb7'});
                var $card=$extraDirectory.closest('.card');
                var exporter=$.blueModernDirectoryTools&&$.blueModernDirectoryTools.mount({
                    card:$card,table:$extraDirectory,title:'Extra Charge Register',strictReport:true,
                    getRows:function(){
                        if(!$.fn.DataTable.isDataTable($extraDirectory))return [];
                        return $extraDirectory.DataTable().rows({search:'applied',order:'applied',page:'all'})
                            .nodes().toArray().map(function(row){
                                return $(row).children('td').map(function(){return $.trim($(this).text());}).get();
                            });
                    }
                });
                $extraDirectory.on('draw.dt.fvcExtraDirectory',function(){if(exporter)exporter.refresh();});
                $extraDirectory.closest('.dataTables_wrapper').find('.dataTables_filter,.dt-buttons').remove();
            }
            mountExtraDirectory();
            $(document).on('init.dt.fvcExtraDirectory',function(event,settings){
                if(settings&&settings.nTable===$extraDirectory[0])mountExtraDirectory();
            });
            var $extraModals=$('#modal-charge-type,#modal-edit,#modal-view,#modal-approve,#modal-delete')
                .addClass('fvc-modern-modal fvc-modal-purple');
            // A modal's initial paint uses the CR form skeleton; never leave
            // the mask on top of usable inputs after Bootstrap has opened it.
            $(document).on('show.bs.modal.fvcExtraLoad',
                '.fvc-modal-purple',function(){
                    if($.financeVoucherFeedback)
                        $.financeVoucherFeedback.skeleton($(this).find('.modal-body').first(),true);
                }).on('shown.bs.modal.fvcExtraLoad',
                '.fvc-modal-purple',function(){
                    if($.financeVoucherFeedback)
                        $.financeVoucherFeedback.skeleton($(this).find('.modal-body').first(),false);
                });
            function refreshExtraDirectory(){
                var $table=$extra.find('#example1');
                if($.financeVoucherFeedback && $table.length &&
                    $.fn.DataTable && $.fn.DataTable.isDataTable($table)){
                    $.financeVoucherFeedback.tableSkeleton($table,true);
                }
                $.ajax({url:window.location.href,type:'GET',dataType:'html',
                    cache:false,headers:{'X-Requested-With':'XMLHttpRequest'}})
                .done(function(html){
                    // The page still owns its Laravel-rendered, project-scoped
                    // rows. Refresh the DataTable without navigating away.
                    var $response=$('<div>').append($.parseHTML(html,document,false));
                    var $source=$response.find('#example1');
                    if($table.length&&$source.length&&$.fn.DataTable&&
                        $.fn.DataTable.isDataTable($table)){
                        var api=$table.DataTable();
                        var rows=$source.find('tbody>tr').filter(function(){
                            return $(this).children('td').length===
                                $table.find('thead tr:first th').length;
                        }).toArray();
                        api.clear();
                        if(rows.length)api.rows.add(rows);
                        api.draw(false);
                        mountExtraPaymentActions();
                        if($.blueVoucherRegisterActions && $.blueVoucherRegisterActions.enhance)
                            $.blueVoucherRegisterActions.enhance($table);
                    }
                    var $old=$('#charge_type'),$fresh=$response.find('#charge_type');
                    if($old.length&&$fresh.length){
                        if($old[0].tomselect)$old[0].tomselect.destroy();
                        $old.empty().append($fresh.children('option').clone());
                        if($.financeVoucherFeedback &&
                           $('#bmExtraEntryModal').hasClass('show'))
                            $.financeVoucherFeedback.enhanceSelects($old);
                    }
                }).fail(function(){
                    if($.blueUiFeedback)$.blueUiFeedback.notify('warning',
                      'Saved, but the register could not refresh. Refresh the listing to see the latest records.');
                }).always(function(){
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.tableSkeleton($table,false);
                });
            }
            // Shared validation and confirmation guard every Extra Charge write.
            function confirmExtraSubmit($entry,options,onSaved){
                if($entry.data('fvc-busy')||$entry.data('fvc-confirming'))return;
                if(!$.blueUiFeedback){
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.toast('error','Shared confirmation is unavailable. Refresh before saving.');
                    return;
                }
                if(!$.blueUiFeedback.available()){
                    $.blueUiFeedback.notify('error','Confirmation is unavailable. Refresh before saving.');
                    return;
                }
                if(!$.blueUiFeedback.validate($entry))return;
                if($entry.is('#voucherForm')){
                    var $amount=$entry.find('[name=amount]'),amount=Number(String($amount.val()||'').replace(/,/g,''));
                    if(!Number.isFinite(amount)||amount<=0){$.blueValidationFeedback.showFields([{field:$amount,message:'Enter an amount greater than zero.'}]);return;}
                }
                var $buttons=$entry.find('[type="submit"],.bm-extra-save').prop('disabled',true);
                $entry.data('fvc-confirming',true);
                $.blueUiFeedback.confirm(options).then(function(confirmed){
                    $entry.data('fvc-confirming',false);$buttons.prop('disabled',false);
                    if(confirmed)submitExtraAjax($entry,onSaved);
                }).catch(function(){
                    $entry.data('fvc-confirming',false);$buttons.prop('disabled',false);
                });
            }
            // Existing endpoints still own authorization, posting and idempotency.
            function submitExtraAjax($entry,onSaved){
                if($entry.data('fvc-busy'))return;
                var $feedback=$entry.find('.fvc-modal-feedback').first();
                if(!$feedback.length){
                    $feedback=$('<div>',{'class':'alert alert-danger fvc-modal-feedback d-none',
                        role:'alert','aria-live':'polite'}).prependTo($entry);
                }
                $feedback.addClass('d-none').text('');
                $entry.data('fvc-busy',true);
                var $buttons=$entry.find('[type="submit"],.bm-extra-save').prop('disabled',true);
                var $loadingBody=$entry.closest('.modal-body');
                if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($loadingBody,true);
                $.ajax({
                    url:$entry.attr('action'),type:($entry.attr('method')||'POST').toUpperCase(),
                    data:new FormData($entry[0]),processData:false,contentType:false,dataType:'json',
                    headers:{Accept:'application/json'}
                }).done(function(response){
                    if(response&&response.status==='success'){
                        $.blueUiFeedback.notify('success',response.message||'Saved.');
                        onSaved(response);
                    }
                    else{
                        var failureMessage='The server did not confirm the save.';
                        $feedback.removeClass('d-none').text(failureMessage);
                        $.blueUiFeedback.notify('error',failureMessage);
                    }
                }).fail(function(xhr){
                    var message=$.financeVoucherFeedback?
                        $.financeVoucherFeedback.error(xhr,'Unable to save. Check the entered data.'):
                        'Unable to save. Check the entered data.';
                    if($entry.is('[data-verified-ecp]')){
                        var count=$.blueValidationFeedback?$.blueValidationFeedback.showErrors($entry,(xhr.responseJSON||{}).errors||{}):0;
                        if(count){
                            if(window.toastr)window.toastr.error(message);
                            $.blueUiFeedback.notify('error',message);
                        }else $.blueUiFeedback.outcome('error',message);
                    }else{
                        $feedback.text(message).removeClass('d-none');
                        $.blueUiFeedback.failure($entry,xhr,message);
                    }
                }).always(function(){
                    $entry.data('fvc-busy',false);$buttons.prop('disabled',false);
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($loadingBody,false);
                });
            }
            $(document).on('finance:extra-changed.fvc',function(){refreshExtraDirectory();});
            var $chargeTypeForm=$('#modal-charge-type form').first().attr('novalidate','novalidate');
            $chargeTypeForm.on('submit.fvcAjax',function(event){
                event.preventDefault();
                confirmExtraSubmit($(this),{title:'Save Charge Type?',text:'Save this extra charge type for the selected project?',confirmText:'Yes, Save'},function(response){
                    var option={value:String(response.id),text:response.name};
                    $('#charge_type,#fvcExtraCashChargeType,#e_projects_id').each(function(){
                        if(this.tomselect){
                            this.tomselect.addOption(option);
                            this.tomselect.refreshOptions(false);
                        }else if(!$(this).find('option').filter(function(){return String(this.value)===option.value;}).length){
                            $(this).append($('<option>',option));
                        }
                    });
                    $('#modal-charge-type').modal('hide');
                    $chargeTypeForm[0].reset();
                });
            });
            var $form=$extra.find('#voucherForm');
            $form.on('submit.fvcAjax',function(event){
                event.preventDefault();
                confirmExtraSubmit($form,{title:'Save Extra Charge?',text:'Save this charge using the entered project, customer and posting accounts?',confirmText:'Yes, Save'},function(){
                    $('#bmExtraEntryModal').modal('hide');
                    refreshExtraDirectory();
                });
            });
            var $head=$extra.find('.bm-extra-heading').first();
            if ($form.length && $head.length) {
                var $modal=$('<div>',{'class':'modal fade bm-extra-entry-modal',id:'bmExtraEntryModal',tabindex:'-1',role:'dialog','aria-hidden':'true'})
                    .append($('<div>',{'class':'modal-dialog modal-dialog-scrollable modal-xl',role:'document'})
                    .append($('<div>',{'class':'modal-content'})
                    .append($('<div>',{'class':'modal-header'})
                    .append($('<h5>',{'class':'modal-title'}).text('New Extra Charge'))
                    .append($('<button>',{'class':'close',type:'button','data-dismiss':'modal'}).html('&times;')))
                    .append($('<div>',{'class':'modal-body'}))));
                $form.detach().appendTo($modal.find('.modal-body'));
                $modal.addClass('fvc-modern-modal fvc-modal-purple');
                $('body').append($modal);
                $form.on('click.bmExtraSave','.bm-extra-save',function(event){
                    event.preventDefault();
                    $form.trigger('submit');
                });
                if($extra.attr('data-extra-errors')==='1'){
                    $modal.modal('show');
                }
                $('<button>',{type:'button','class':'btn btn-primary btn-sm'})
                    .html('<i class="fas fa-plus mr-1"></i> New voucher')
                    .on('click',function(){$modal.modal('show');})
                    .appendTo($head.find('.bm-extra-actions'));
            }
            // Pending online/cheque collections are a separate finance workflow:
            // retain their original POST forms and make the panel independently accessible.
            var $pendingHeading=$extra.find('h5').filter(function(){
                return $.trim($(this).text()).indexOf('Extra Charge Online / Cheque Pending Clearance')===0;
            }).first();
            if($pendingHeading.length){
                var $pendingPanel=$pendingHeading.closest('.card-body').detach();
                var $pendingModal=$('<div>',{'class':'modal fade bm-extra-pending-modal',id:'bmExtraPendingModal',tabindex:'-1',role:'dialog','aria-hidden':'true'})
                    .append($('<div>',{'class':'modal-dialog modal-dialog-scrollable modal-xl',role:'document'})
                    .append($('<div>',{'class':'modal-content'})
                    .append($('<div>',{'class':'modal-header'})
                    .append($('<h5>',{'class':'modal-title'}).text('Extra Charge Pending Clearance'))
                    .append($('<button>',{type:'button','class':'close','data-dismiss':'modal'}).html('&times;')))
                    .append($('<div>',{'class':'modal-body'}).append($pendingPanel))));
                $pendingModal.addClass('fvc-modern-modal fvc-modal-purple');
                $('body').append($pendingModal);
                $('<button>',{type:'button','class':'btn btn-outline-warning btn-sm'})
                    .text('Pending Clearance')
                    .on('click',function(){$pendingModal.modal('show');})
                    .appendTo($head.find('.bm-extra-actions'));
            }
            // Expand an existing row's Cash/Online/Cheque collection forms on demand
            // rather than occupying a very wide table column permanently.
            var $paymentModal=$('<div>',{'class':'modal fade bm-extra-payment-modal',id:'bmExtraPaymentModal',tabindex:'-1',role:'dialog','aria-hidden':'true'})
                .append($('<div>',{'class':'modal-dialog modal-dialog-scrollable modal-lg',role:'document'})
                .append($('<div>',{'class':'modal-content'})
                .append($('<div>',{'class':'modal-header'})
                .append($('<h5>',{'class':'modal-title'}).text('Extra Charge Collection'))
                .append($('<button>',{type:'button','class':'close','data-dismiss':'modal'}).html('&times;')))
                .append($('<div>',{'class':'modal-body'}))));
            $paymentModal.addClass('fvc-modern-modal fvc-modal-purple');
            $('body').append($paymentModal);
            var $activePayment=null;
            function syncChequeFields($form){
                var method=String($form.find('[name="payment_type"]').val()||'');
                var cheque=method==='3',pending=method==='2'||method==='3';
                if($form.is('[data-verified-ecp]')){
                    $form.find('[data-original-posting-fields]').addClass('d-none');
                    if(window.syncOriginalPostingForm)window.syncOriginalPostingForm($form[0]);
                    return;
                }
                $form.find('.fvc-cheque-purpose').toggleClass('d-none',!cheque);
                $form.find('[name="cheque_purpose"]').prop('required',cheque);
                // The payment is only RECORDED here. Posting allocations are
                // deliberately disabled until cheque/online clearance.
                // Do not show disabled Debit/Credit selects as broken fields.
                $form.find('[data-original-posting-fields]').toggleClass('d-none',pending);
                var $hint=$form.find('.fvc-pending-posting-hint');
                if(pending&&!$hint.length){
                    $hint=$('<p>',{'class':'alert alert-info small fvc-pending-posting-hint',
                        text:'Pending bank collection: Debit/Credit posting accounts are selected at clearance, not when recording the pending payment.'});
                    $form.find('[data-original-posting-fields]').after($hint);
                }
                $hint.toggleClass('d-none',!pending);
                if(window.syncOriginalPostingForm)window.syncOriginalPostingForm($form[0]);
            }
            function refreshVerifiedEcp($form){
                var method=String($form.find('[name="payment_type"]').val())==='3'?'cheque':'online';
                var $source=$form.find('[data-ecp-source]');
                var prior=$form.data('verified-ecp-request');
                if(prior&&prior.readyState!==4)prior.abort();
                $form.find('[name="passed_source_method"]').val(method);
                $form.find('[data-ecp-bank],[data-ecp-passing-date],[data-ecp-remaining]').val('');
                $source.empty().append($('<option>',{value:'',text:'Loading verified sources…'})).prop('disabled',true);
                $form.find('[type="submit"]').prop('disabled',true);
                var req=$.ajax({
                    url:$form.attr('data-source-url'),type:'GET',dataType:'json',
                    headers:{Accept:'application/json'},
                    data:{voucher_series:'ECP',direction:'receipt',method:method,customer_id:$form.find('[name="customer_id"]').val()}
                });
                $form.data('verified-ecp-request',req);
                req.done(function(result){
                    if($form.data('verified-ecp-request')!==req)return;
                    var rows=result.data||[];
                    $source.empty().append($('<option>',{value:'',text:rows.length?'Choose verified source':'No verified sources for this customer'}));
                    $.each(rows,function(_,row){
                        $source.append($('<option>',{value:row.id,text:row.reference+' · '+row.remaining_amount+' · '+row.bank+(row.funding_error?' · '+row.funding_error:''),disabled:!!row.funding_error}).data('source',row));
                    });
                    var eligible=rows.some(function(row){return !row.funding_error;});
                    $source.prop('disabled',false);
                    if(!eligible && rows.length && $.blueUiFeedback)
                        $.blueUiFeedback.outcome('error','No eligible source has a configured project bank account. Review Online Transactions and Cash and Bank Accounts, then refresh.');
                }).fail(function(xhr,status){
                    if(status==='abort'||$form.data('verified-ecp-request')!==req)return;
                    $source.empty().append($('<option>',{value:'',text:'Unable to load verified sources'})).prop('disabled',false);
                    if($.blueUiFeedback)$.blueUiFeedback.outcome('error',(xhr.responseJSON||{}).message||'Unable to load verified sources.');
                });
            }
            $paymentModal.on('change.fvcCheque','select[name="payment_type"]',function(){
                var $form=$(this).closest('form');
                syncChequeFields($form);
                if($form.is('[data-verified-ecp]'))refreshVerifiedEcp($form);
            }).on('click.fvcVerified','[data-ecp-refresh]',function(){
                refreshVerifiedEcp($(this).closest('form'));
            }).on('change.fvcVerified','[data-ecp-source]',function(){
                var $form=$(this).closest('form'),source=$(this).find(':selected').data('source');
                var $amount=$form.find('[name="amount"]');
                var available=Number($amount.attr('data-charge-max')||$amount.attr('max'));
                $amount.attr('data-charge-max',available);
                $form.find('[data-ecp-bank]').val(source?source.bank:'');
                $form.find('[data-ecp-passing-date]').val(source?String(source.passing_date).slice(0,10):'');
                $form.find('[data-ecp-remaining]').val(source?source.remaining_amount:'');
                $amount.attr('max',source?Math.min(available,Number(source.remaining_amount)):available);
                $form.find('[type="submit"]').prop('disabled',!source || !!source.funding_error);
            });
            // Collection forms are relocated into a modal; submit through
            // the same guarded AJAX writer as Extra creation, not navigation.
            $paymentModal.on('submit.fvcExtraCollection','form',function(event){
                event.preventDefault();
                var $paymentForm=$(this);
                if($paymentForm.is('[data-verified-ecp]')){
                    var source=$paymentForm.find('[data-ecp-source] :selected').data('source');
                    if(!source || source.funding_error){
                        $.blueValidationFeedback.showErrors($paymentForm,{passed_source_id:'Choose an eligible verified source with a configured project bank account.'});
                        $.blueUiFeedback.outcome('error','Select an eligible verified source before saving the payment.');
                        return;
                    }
                }
                if(window.syncOriginalPostingForm)window.syncOriginalPostingForm(this);
                confirmExtraSubmit($paymentForm,{title:'Record Extra Charge Payment?',text:'Record this collection using the entered amount, payment method and project accounts?',confirmText:'Yes, Record Payment'},function(){
                    $paymentModal.modal('hide');
                    refreshExtraDirectory();
                });
            });
            function mountExtraPaymentActions(){
             $extra.find('#example1 tbody tr').each(function(){
                var $cell=$(this).children('td').eq(10);
                if(!$cell.find('form').length ||
                   $cell.find('.bm-extra-payment-fields,.bm-extra-payment-open').length)return;
                var $holder=$('<div>',{'class':'bm-extra-payment-fields'});
                $holder.append($cell.contents().detach()).hide().appendTo($cell).data('bm-owner',$cell);
                $('<button>',{type:'button','class':'btn btn-outline-primary btn-sm bm-extra-payment-open'})
                    .text('Receive / Manage')
                    .on('click',function(){
                        $activePayment=$holder.detach().show();
                        $paymentModal.find('.modal-body').append($activePayment);
                        $activePayment.find('form').each(function(){
                            // Native validation cannot focus a TomSelect-hidden select.
                            // Validate visibly in the delegated AJAX submit handler.
                            $(this).attr('novalidate','novalidate');
                            syncChequeFields($(this));
                            if($(this).is('[data-verified-ecp]'))refreshVerifiedEcp($(this));
                        });
                        $paymentModal.modal('show');
                    }).prependTo($cell);
             });
            }
            mountExtraPaymentActions();
            // DataTables redraws rows on pagination, searching and AJAX
            // refresh. Reattach only newly-rendered payment controls.
            $extra.find('#example1').on('draw.dt.fvcExtraPayments',mountExtraPaymentActions);
            $paymentModal.on('hidden.bs.modal',function(){
                if($activePayment){
                    var $owner=$activePayment.data('bm-owner');
                    if($owner&&$owner.length)$activePayment.detach().hide().appendTo($owner);
                    $activePayment=null;
                }
            });
        }
    });
})(jQuery);
