    <script>

    $.bookingSaleMount=function () {
        if (!$.fn.DataTable || !$('#bmBookingTable').length) return;
        const tableOptions = {
            dom: 't', autoWidth: false, responsive: false, pageLength: 25, lengthChange: false,
            order: [], deferRender: true,
            buttons: [
                {extend:'copyHtml5',text:'Copy',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}}, {extend:'csvHtml5',text:'CSV',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}},
                {extend:'excelHtml5',text:'Excel',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}}, {extend:'pdfHtml5',text:'PDF',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}},
                {extend:'print',text:'Print',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}}
            ],
            language: {emptyTable:'No bookings found',zeroRecords:'No matching bookings found'}
        };
        const layoutKey=@json('bm-booking-layout:'.auth()->id().':'.getSelectedTown());
        let layout=[];
        try{layout=JSON.parse(localStorage.getItem(layoutKey)||'[]');if(!Array.isArray(layout))layout=[];}catch(e){layout=[];}
        function arrangeColumns(root){
            const headers=root.find('thead tr').first().children('th').toArray();
            const ids=headers.map(th=>th.dataset.columnKey);
            const ordered=layout.filter((key,i)=>ids.includes(key)&&layout.indexOf(key)===i);
            ids.forEach(key=>{if(!ordered.includes(key))ordered.push(key);});
            const indexes=ordered.map(key=>ids.indexOf(key));
            root.find('thead tr,tbody tr').each(function(){
                const cells=$(this).children().toArray();
                if(cells.length===ids.length)indexes.forEach(i=>this.appendChild(cells[i]));
            });
        }
        $('#bmBookingTable tbody .bm-cell-skeleton-row').remove();
        $('#bmBookingTable').removeClass('bm-booking-pending');
        arrangeColumns($('#bmBookingTable'));
        let table = $('#bmBookingTable').DataTable(tableOptions);
        const initialDateIndex=table.columns().header().toArray().findIndex(th=>th.dataset.columnKey==='date');
        if(initialDateIndex>=0)table.order([[initialDateIndex,'desc']]).draw();
        $('#bmBookingExports .bm-booking-export-placeholder').remove();
        table.buttons().container().appendTo('#bmBookingExports');
        // Column Visibility follows Users: one clear checkbox menu, without DataTables' clipped floating collection.
        const $visibilityButton=$('<button>',{type:'button',id:'bmBookingColumns',
            'class':'bm-booking-columns-btn',text:'Column Visibility',
            'aria-expanded':'false','aria-haspopup':'dialog'});
        const $visibilityMenu=$('<div>',{'class':'bm-booking-visibility-menu',
            role:'dialog','aria-label':'Column Visibility'}).hide().appendTo('body');
        const $columnMenuTitle=$('<strong>',{text:'Visible columns'}).appendTo($visibilityMenu);
        function rebuildVisibility(){
        $visibilityMenu.children('label').remove();
        table.columns().every(function(i){
            if($(this.header()).data('column-key')==='action')return;
            const column=this;
            const title=$(column.header()).clone().children('button,.bm-column-drag').remove().end().text().trim()||('Column '+(i+1));
            const $check=$('<input>',{type:'checkbox',checked:column.visible(),'data-index':i});
            $check.on('change',function(){
                if(!this.checked && $visibilityMenu.find('input:checked').length===0){
                    this.checked=true;return;
                }
                column.visible(this.checked,false);
                table.columns.adjust().draw(false);
            });
            $visibilityMenu.append($('<label>',{'class':'bm-booking-visibility-option'})
                .append($check,$('<span>',{text:title})));
        });
        }
        rebuildVisibility();
        $visibilityButton.on('click',function(event){
            event.preventDefault();event.stopPropagation();
            if($visibilityMenu.is(':visible')){$visibilityMenu.hide();$visibilityButton.attr('aria-expanded','false');return;}
            const box=this.getBoundingClientRect();
            $visibilityMenu.css({top:Math.min(window.innerHeight-350,box.bottom+5)+'px',
                left:Math.max(8,Math.min(window.innerWidth-240,box.left))+'px'}).show();
            $visibilityButton.attr('aria-expanded','true');
        });
        $('#bmBookingExports').prepend($visibilityButton);
        @can('update booking')
        $('#bmBookingExports').prepend($('<button>',{type:'button',class:'bm-booking-columns-btn',text:'+ Add Column','data-toggle':'modal','data-target':'#bookingCustomColumns'}));
        function syncCustomOptions(form, suppliedDefault){
            const type=form.find('[name=type]').val(),choice=['select','radio','multi_select'].includes(type);
            const placeholder=['text','textarea','number','decimal','email','tel','password','url','currency','percentage'].includes(type);
            const hasDefault=!['password','multi_select'].includes(type);
            const inline=['select','radio','multi_select','checkbox','toggle'].includes(type)&&form.find('[name=list]').is(':checked');
            const previous=suppliedDefault===undefined?form.find('[name=default]').val():suppliedDefault;
            form.find('.bm-custom-options').prop('hidden',!choice);
            form.find('[name=options]').prop('required',choice).prop('disabled',!choice);
            form.find('.bm-custom-placeholder').prop('hidden',!placeholder);
            form.find('[name=placeholder]').prop('disabled',!placeholder);
            form.find('.bm-custom-default').prop('hidden',!hasDefault);
            form.find('.bm-custom-setting-inline').prop('hidden',!inline);
            form.find('[name=inline]').prop('disabled',!inline);
            let control;
            if(['select','radio','checkbox','toggle'].includes(type)){
                control=$('<select>',{class:'form-control',name:'default'}).append($('<option>',{value:'',text:'No default'}));
                const options=['checkbox','toggle'].includes(type)?['0','1']:String(form.find('[name=options]').val()||'').split(',').map(v=>v.trim()).filter(Boolean);
                [...new Set(options)].forEach(v=>control.append($('<option>',{value:v,text:['checkbox','toggle'].includes(type)?(v==='1'?'On':'Off'):v})));
            }else if(type==='textarea'){
                control=$('<textarea>',{class:'form-control',name:'default',rows:2});
            }else{
                const inputType=['decimal','currency','percentage'].includes(type)?'number':type==='password'||type==='multi_select'?'text':type;
                control=$('<input>',{class:'form-control',name:'default',type:inputType});
                if(inputType==='number')control.attr('step',type==='number'?'1':'any');
            }
            control.prop('disabled',!hasDefault);
            if(hasDefault&&previous!=null)control.val(previous);
            form.find('.bm-custom-default-control').empty().append(control);
        }
        $(document).on('change.bmPlotWorkspace','#bmCustomDefinitionForm [name=type]',function(){syncCustomOptions($(this).closest('form'),'');});
        $(document).on('input.bmPlotWorkspace change.bmPlotWorkspace','#bmCustomDefinitionForm [name=options],#bmCustomDefinitionForm [name=list]',function(){syncCustomOptions($(this).closest('form'));});
        $(document).on('shown.bs.modal.bmPlotWorkspace','#bookingCustomColumns',function(){syncCustomOptions($('#bmCustomDefinitionForm'));});
        $(document).on('click.bmPlotWorkspace','.bm-custom-reset',function(){
            const form=$('#bmCustomDefinitionForm');form[0].reset();form.attr('action',form.data('create-url'));form.find('[name=_method]').val('POST');form.find('.bm-custom-save').text('Add Column');form.find('.is-invalid').removeClass('is-invalid');form.find('.invalid-feedback').remove();syncCustomOptions(form,'');
        });
        $(document).on('click.bmPlotWorkspace','.bm-custom-edit',function(){
            const d=JSON.parse($(this).attr('data-definition')),form=$('#bmCustomDefinitionForm');
            form.attr('action',$(this).data('url'));form.find('[name=_method]').val('PUT');
            ['name','type','position'].forEach(k=>form.find('[name='+k+']').val(d[k]));
            form.find('[name=placeholder]').val(d.settings.placeholder??'');
            form.find('[name=options]').val((d.settings.options||[]).join(', '));
            ['required','list','create','edit','inline'].forEach(k=>form.find('[name='+k+']').prop('checked',!!d.settings[k]));
            form.find('.bm-custom-save').text('Update Column');syncCustomOptions(form,d.settings.default??'');form.find('[name=name]').focus();
        });
        $(document).on('change.bmPlotWorkspace','.bm-custom-inline select,.bm-custom-inline input[type=checkbox]',function(){
            const el=$(this), value=el.is(':checkbox')?(el.is(':checked')?'1':'0'):el.val();
            el.prop('disabled',true);
            $.blueUiFeedback.confirm({title:'Update custom value?',confirmText:'Yes, Update'}).then(ok=>{if(!ok){refreshBookingRows();el.prop('disabled',false);return;}
            $.ajax({url:el.closest('.bm-custom-inline').data('url'),method:'POST',data:{_token:@json(csrf_token()),value:value},headers:{Accept:'application/json'}})
            .done(result=>{$.blueUiFeedback.notify('success',result.message);refreshBookingRows();})
            .fail(xhr=>{$.blueUiFeedback.failure(el.closest('.bm-custom-inline'),xhr,xhr.responseJSON?.message||'Unable to save custom value');refreshBookingRows();})
            .always(()=>el.prop('disabled',false));
            },()=>{el.prop('disabled',false);refreshBookingRows();});
        });
        let draggedDefinition=null;
        $(document).on('dragstart.bmPlotWorkspace','.bm-definition-drag',function(e){draggedDefinition=$(this).closest('tr')[0];e.originalEvent.dataTransfer.setData('text/plain',String(draggedDefinition.dataset.fieldId));});
        $(document).on('dragend.bmPlotWorkspace','.bm-definition-drag',function(){draggedDefinition=null;});
        $(document).on('dragover.bmPlotWorkspace','#bmCustomSavedRows tr[data-field-id]',function(e){if(draggedDefinition)e.preventDefault();});
        $(document).on('drop.bmPlotWorkspace','#bmCustomSavedRows tr[data-field-id]',function(e){
            if(!draggedDefinition)return;e.preventDefault();const source=draggedDefinition;draggedDefinition=null;if(source===this)return;
            const rows=$('#bmCustomSavedRows tr[data-field-id]').toArray(),ids=rows.map(row=>Number(row.dataset.fieldId));
            const from=rows.indexOf(source),to=rows.indexOf(this);ids.splice(from,1);ids.splice(to,0,Number(source.dataset.fieldId));
            $.blueUiFeedback.confirm({title:'Save custom column order?',confirmText:'Yes, Save'}).then(ok=>{
                if(!ok)return;
                $.ajax({url:@json(\Illuminate\Support\Facades\Route::has('booking.custom.reorder') ? route('booking.custom.reorder') : url('admin/booking/custom-fields/reorder')),method:'POST',data:{_token:@json(csrf_token()),ids:ids},headers:{Accept:'application/json'}})
                .done(result=>{layout=layout.filter(key=>!key.startsWith('custom-'));try{localStorage.setItem(layoutKey,JSON.stringify(layout));}catch(e){}$.blueUiFeedback.notify('success',result.message);refreshBookingRows(true);})
                .fail(xhr=>$.blueUiFeedback.failure($('#bmCustomDefinitionForm'),xhr,xhr.responseJSON?.message||'Unable to save order.'));
            });
        });
        $(document).on('submit.bmPlotWorkspace','#bookingCustomColumns form',function(e){
            e.preventDefault();
            const form=$(this),button=form.find(':submit'),deleting=form.find('[name=_method]').val()==='DELETE';
            if(form.data('saving')||(!deleting&&!$.blueUiFeedback.validate(form)))return;
            form.data('saving',true);button.prop('disabled',true);
            const finish=()=>{form.removeData('saving');button.prop('disabled',false);};
            const send=()=>$.ajax({url:form.attr('action'),method:'POST',data:form.serialize(),headers:{Accept:'application/json'}})
                .done(result=>{$.blueUiFeedback.notify('success',result.message);refreshBookingRows(true);})
                .fail(xhr=>$.blueUiFeedback.failure(form,xhr,xhr.responseJSON?.message||'Unable to save column.'))
                .always(finish);
            const editing=form.find('[name=_method]').val()==='PUT';
            $.blueUiFeedback.confirm({title:deleting?'Delete custom column?':editing?'Update custom column?':'Add custom column?',text:deleting?'Existing values will be retained.':'Do you want to save this column?',confirmText:deleting?'Yes, Delete':editing?'Yes, Update':'Yes, Add'}).then(ok=>ok?send():finish(),finish);
        });
        @endcan
        $(document).on('mousedown.bmBookingVisibility.bmPlotWorkspace',function(e){
            if(!$(e.target).closest('#bmBookingColumns,.bm-booking-visibility-menu').length){
                $visibilityMenu.hide();$visibilityButton.attr('aria-expanded','false');
            }
        });

        const clean = str => $('<div>').html(String(str || '')).text().trim();
        const parseDate = str => {
            const value = clean(str).replace(/<[^>]+>/g,'');
            const match = value.match(/(\d{1,2})-([A-Za-z]{3})-(\d{4})/);
            if (!match) return '';
            const month = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'].indexOf(match[2]);
            return month < 0 ? '' : match[3] + '-' + String(month + 1).padStart(2,'0') + '-' + match[1].padStart(2,'0');
        };
        let bookingDateStart='',bookingDateEnd='';
        const scopedFilter = function(settings, data, index) {
            if (settings.nTable.id !== 'bmBookingTable') return true;
            const from = bookingDateStart, to = bookingDateEnd;
            if (!from && !to) return true;
            const node = table.row(index).node();
            const dateIndex=table.columns().header().toArray().findIndex(th=>th.dataset.columnKey==='date');
            const date = $(table.cell(index,dateIndex).node()).attr('data-order') || parseDate(data[dateIndex]);
            return (!from || date >= from) && (!to || date <= to);
        };
        $.fn.dataTable.ext.search.push(scopedFilter);
        $.bookingSaleDispose=function(){
            disposed=true;queuedBookingRefresh=null;
            const filters=$.fn.dataTable.ext.search;
            const at=filters.indexOf(scopedFilter);if(at>=0)filters.splice(at,1);
            if(historyRequest)historyRequest.abort();
            if(bookingRefreshRequest)bookingRefreshRequest.abort();
            $visibilityMenu.remove();
            $.financeVoucherComponents.destroyDataTableHeadingFilters($('#bmBookingTable'));
            table.buttons().destroy();table.destroy();
        };
        function renderFooter() {
            const info=table.page.info();
            $('#bmBookingInfo').text('Showing '+(info.recordsDisplay ? info.start + 1 : 0)+'–'+info.end+' of '+info.recordsDisplay+' records'+(info.recordsTotal !== info.recordsDisplay ? ' (filtered from '+info.recordsTotal+')' : ''));
            const $pager=$('#bmBookingPager').empty();
            function add(label,page,disabled,active) {
                const $btn=$('<button type="button">').text(label).prop('disabled',disabled).toggleClass('active',!!active);
                $btn.on('click',function(){table.page(page).draw('page')});
                $pager.append($btn);
            }
            add('Previous','previous',info.page===0);
            const first=Math.max(0,Math.min(info.page-1,info.pages-3));
            for(let n=first;n<Math.min(info.pages,first+3);n++)add(String(n+1),n,false,n===info.page);
            add('Next','next',info.page>=info.pages-1);
        }
        // Use the existing create/edit lifecycle in a contained modal.
        $(document).on('click.bmPlotWorkspace','.bm-booking-modal-launch',function(event){
            event.preventDefault();
            const $link=$(this),url=new URL($link.attr('href'),window.location.href);
            url.searchParams.set('booking_modal','1');
            $('#bmBookingEditorTitle').text($link.attr('data-booking-modal-title')||'Booking');
            $('#bmBookingModalSkeleton').prop('hidden',false);
            $('#bmBookingEditorFrame').css('height','440px').attr('src',url.toString());
            $('#bmBookingEditorModal').modal('show');
        });
        function resizeBookingEditor(){
            const frame=document.getElementById('bmBookingEditorFrame');
            if(!frame || !frame.getAttribute('src'))return;
            try{
                const doc=frame.contentDocument;
                if(!doc || doc.readyState==='loading')return;
                const wrapper=doc.querySelector('.content-wrapper');
                if(!wrapper)return;
                const size=Math.ceil(wrapper.getBoundingClientRect().height+12);
                frame.style.height=Math.min(Math.max(size,180),Math.max(250,window.innerHeight-106))+'px';
                $('#bmBookingModalSkeleton').prop('hidden',true);
            }catch(error){$('#bmBookingModalSkeleton').prop('hidden',true);}
        }
        $('#bmBookingEditorFrame').on('load',function(){resizeBookingEditor();});
        $(window).on('resize.bmBookingEditor.bmPlotWorkspace',resizeBookingEditor);
        $(window).on('message.bmPlotWorkspace',function(e){
            const event=e.originalEvent;
            if(event.origin!==window.location.origin || event.source!==$('#bmBookingEditorFrame')[0]?.contentWindow)return;
            if(event.data && event.data.type==='bm-booking-editor-size')resizeBookingEditor();
            if(event.data && event.data.type==='bm-booking-editor-saving'){
                $('#bmBookingModalSkeleton').prop('hidden',!event.data.saving);
            }
        });
        $('#bmBookingEditorModal').on('hidden.bs.modal',function(){
            $('#bmBookingEditorFrame').removeAttr('src').css('height','440px');
            $('#bmBookingModalSkeleton').prop('hidden',true);
        });
        let bookingRefreshInFlight=false,queuedBookingRefresh=null,bookingRefreshRequest=null,disposed=false;
        function refreshBookingRows(rebuild){
            if(disposed)return;
            if(bookingRefreshInFlight){queuedBookingRefresh=queuedBookingRefresh===true||rebuild===true;return;}
            bookingRefreshInFlight=true;
            const $scroll=$('#bmBookingScroll');
            $scroll.attr('aria-busy','true');
            const finishSkeleton=$.blueTableSkeleton.begin($('#bmBookingTable tbody'),{directory:true,rows:10});
            if($.blueActionMenu)$.blueActionMenu.close();
            bookingRefreshRequest=$.ajax({url:window.location.href,method:'GET',dataType:'html'})
                .done(function(html){
                    if(disposed)return;
                    const fresh=$('<div>').append($.parseHTML(html,document,false));
                    if(!fresh.find('#bmBookingTable').length){
                        $.blueUiFeedback.notify('error','Could not refresh bookings. Please refresh manually.');
                        return;
                    }
                    fresh.find('#bmBookingTable tbody .bm-cell-skeleton-row').remove();
                    fresh.find('#bmBookingTable').removeClass('bm-booking-pending');
                    finishSkeleton();
                    arrangeColumns(fresh.find('#bmBookingTable'));
                    const $newRows=fresh.find('#bmBookingTable tbody tr');
                    if(rebuild===true){
                        const freshTable=fresh.find('#bmBookingTable');
                        $.financeVoucherComponents.destroyDataTableHeadingFilters($('#bmBookingTable'));
                        table.buttons().destroy();
                        table.destroy();
                        $('#bmBookingTable').replaceWith(freshTable);
                        table=$('#bmBookingTable').DataTable(tableOptions);
                        table.buttons().container().appendTo('#bmBookingExports');
                        rebuildVisibility();
                        attachBookingFilters();
                        enableHeaderDrag();
                        table.on('draw',onBookingDraw);
                        onBookingDraw();
                        $('#bookingCustomColumns .modal-body').html(fresh.find('#bookingCustomColumns .modal-body').html());
                        syncCustomOptions($('#bmCustomDefinitionForm'),'');
                    }else{
                        const previousPage=table.page();
                        table.clear();
                        if($newRows.length)table.rows.add($newRows);
                        table.draw(false);
                        table.page(Math.min(previousPage,Math.max(0,table.page.info().pages-1))).draw('page');
                    }
                    const $summary=fresh.find('.bm-booking-summary-amount').first();
                    if($summary.length)$('.bm-booking-summary-amount').text($summary.text());
                }).fail(function(xhr,status){
                    if(status==='abort'||disposed)return;
                    $.blueUiFeedback.notify('error','Could not refresh bookings. Please refresh manually.');
                }).always(function(){
                    $scroll.attr('aria-busy','false');
                    finishSkeleton();
                    bookingRefreshInFlight=false;
                    if(queuedBookingRefresh!==null){const queued=queuedBookingRefresh;queuedBookingRefresh=null;refreshBookingRows(queued);}
                });
        }
        $(document).on('bm-booking-refresh.bmPlotWorkspace',refreshBookingRows);
        $(window).on('message.bmPlotWorkspace',function(e){
            const event=e.originalEvent;
            if(event.origin!==window.location.origin || event.source!==$('#bmBookingEditorFrame')[0]?.contentWindow || !event.data)return;
            if(event.data.type==='bm-booking-error'){
                $.blueUiFeedback.outcome('error',event.data.message||'Booking could not be saved.');
                return;
            }
            if(event.data.type!=='bm-booking-saved')return;
            $.blueUiFeedback.outcome('success',event.data.message||'Booking saved successfully.').then(function(ok){
                if(!ok)return;
                $('#bmBookingEditorModal').modal('hide');
                refreshBookingRows();
            });
        });
        // Match Users directory: one floating + action button per row.
        let historyRequest=null;
        $(document).on('click.bmPlotWorkspace','.bm-booking-history',function(){
            if(historyRequest)historyRequest.abort();
            const data=JSON.parse($(this).attr('data-history')||'{}'),$fields=$('#bmBookingHistoryFields').empty();
            $.each(data,function(label,value){
                if(value===null||value==='')return;
                $('<div>',{class:label==='Reason'?'col-12 mb-3':'col-12 col-sm-6 col-lg-3 mb-3'})
                    .append($('<small>',{class:'text-muted d-block',text:label}),$('<strong>',{class:'bm-history-value',text:String(value)})).appendTo($fields);
            });
            const url=$(this).attr('data-report-url'),$panel=$('#bmBookingFinancialHistory'),$summary=$('#bmHistorySummary').empty(),$events=$('#bmHistoryEvents').empty(),$warning=$('#bmHistoryWarning');
            $panel.prop('hidden',!url);$warning.text('');
            if(!url)return;
            $warning.text('Loading financial history...');
            const money=value=>value===null||value===undefined?'Unavailable':Number(value).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});
            const req=$.getJSON(url);historyRequest=req;
            req.done(function(report){
                if(historyRequest!==req)return;
                const labels={sale:'Recorded sale',paid:'Counted receipts',outstanding:'Outstanding',payable:'Refund payable',refunded:'Refunded',remaining:'Remaining refund'};
                $.each(labels,function(key,label){
                    $('<div>',{class:'col-12 col-sm-6 col-lg-3 mb-2'}).append($('<div>',{class:'border rounded p-2'}).append($('<small>',{class:'text-muted d-block',text:label}),$('<strong>',{text:money(report.summary[key])}))).appendTo($summary);
                });
                $warning.text(report.summary.warning||'');
                $.each(report.events,function(i,event){
                    const $tr=$('<tr>');
                    $.each([event.date,event.type,event.reference,event.amount==null?'—':money(event.amount),event.note],function(j,v){$tr.append($('<td>',{text:v||'—'}));});
                    $events.append($tr);
                });
            }).fail(function(xhr,status){
                if(status!=='abort'&&historyRequest===req)$warning.text('Unable to load financial history. Reopen the modal to retry.');
            });
        });
        function enhanceBookingActions(){
            $('#bmBookingTable tbody td').filter(function(){
                return $(this).find('.btn-group').length > 0;
            }).each(function(){
                const $cell=$(this);
                const $actions=$cell.children('.btn-group');
                $actions.children().detach().appendTo($cell);
                $actions.remove();
                $cell.children('a,button').each(function(){
                    const $item=$(this);
                    $item.attr('data-blue-action-label',$item.attr('title')||$item.attr('aria-label')||'Booking action');
                    const label=($item.attr('data-blue-action-label')||'').toLowerCase();
                    $item.attr('data-blue-action-type',
                        $item.hasClass('bm-booking-history')?'view':
                        $item.hasClass('btn-warning')?'revise':
                        $item.hasClass('btn-danger')?'delete':
                        $item.hasClass('btn-success')?'approve':'edit');
                });
                $cell.addClass('blue-actions-cell');
            });
            if($.blueActionMenu)$.blueActionMenu.enhance($('#bmBookingTable tbody td.blue-actions-cell'));
        }
        // Use the shared heading renderer with explicit booking column semantics.
        function attachBookingFilters(){
            const kinds=$('#bmBookingTable thead th').map(function(){return $(this).data('custom-kind')||'none';}).get();
            $.financeVoucherComponents.attachDataTableHeadingFilters($('#bmBookingTable'),{kinds:kinds});
        }
        attachBookingFilters();
        let draggedColumn=null;
        function enableHeaderDrag(){
            $('#bmBookingTable thead th[data-column-key]').each(function(){
                if($(this).find('.bm-column-drag').length)return;
                $(this).prepend($('<span>',{class:'bm-column-drag mr-1',title:'Drag to reorder column','aria-label':'Drag to reorder column',text:'⋮⋮'}).attr('draggable','true').css('cursor','grab'));
            });
        }
        $(document).on('dragstart.bmPlotWorkspace','.bm-column-drag',function(e){
            draggedColumn=$(this).closest('th').data('column-key');e.originalEvent.dataTransfer.setData('text/plain',draggedColumn);e.originalEvent.dataTransfer.effectAllowed='move';
        });
        $(document).on('dragover.bmPlotWorkspace','#bmBookingTable thead th',function(e){if(draggedColumn)e.preventDefault();});
        $(document).on('dragend.bmPlotWorkspace','.bm-column-drag',function(){draggedColumn=null;});
        $(document).on('drop.bmPlotWorkspace','#bmBookingTable thead th',function(e){
            if(!draggedColumn)return;e.preventDefault();
            const target=$(this).data('column-key'),source=draggedColumn;draggedColumn=null;
            if(source===target)return;
            const ids=table.columns().header().toArray().map(th=>th.dataset.columnKey);
            const from=ids.indexOf(source),to=ids.indexOf(target);if(from<0||to<0)return;
            ids.splice(from,1);ids.splice(to,0,source);layout=ids;
            try{localStorage.setItem(layoutKey,JSON.stringify(layout));}catch(e){}
            refreshBookingRows(true);
        });
        enableHeaderDrag();
        $('#bmBookingScroll').on('scroll',function(){if($.blueActionMenu)$.blueActionMenu.close();});
        function syncBookingHeight(){
            const root=document.getElementById('bmBookingDirectory');
            if(!root)return;
            const footer=document.querySelector('.main-footer');
            const footerHeight=footer?footer.getBoundingClientRect().height:0;
            const available=Math.max(350,window.innerHeight-root.getBoundingClientRect().top-footerHeight-8);
            root.style.setProperty('--bm-booking-available-height',available+'px');
        }
        $('body').addClass('bm-booking-list-page');
        syncBookingHeight();
        $(window).on('resize.bmBooking.bmPlotWorkspace',syncBookingHeight);
        enhanceBookingActions();
        function onBookingDraw(){renderFooter();enhanceBookingActions();if($.blueActionMenu)$.blueActionMenu.close();}
        table.on('draw',onBookingDraw);
        $('#bmBookingLength').on('change',function(){table.page.len(Number(this.value)).draw()});
        $('#bmBookingReset').on('click',function(){
            bookingDateStart='';bookingDateEnd='';
            ($('#bmBookingTable').data('fvc-heading-filters')||[]).forEach(function(item){item.filter.$clear.trigger('click');});
            table.search('').columns().search('').page.len(25).draw();
            $('#bmBookingLength').val('25');
        });
        renderFooter();
        $('#bmBookingScroll').attr('aria-busy','false');
    };
    </script>
    <script>

        $.bookingSaleDeleteMount=function () {

            let plotName = ""; // Store correct plot name for validation

            // Open modal and set values
            $(document).on('click.bmPlotWorkspace', '.btn-delete-booking', function () {
                let bookingId = $(this).data("id");
                plotName = String($(this).attr("data-plot") || "").trim(); // Store correct plot name

                $("#booking_id").val(bookingId); // Set hidden booking_id
                $("#confirm_plot_number").val(""); // Clear input field
                $("#deleteBookingForm :submit").prop("disabled",true);
                $("#deleteError").hide(); // Hide error message
            });
            $("#confirm_plot_number").on("input",function(){
                $("#deleteBookingForm :submit").prop("disabled",$(this).val().trim()!==plotName||$("#deleteBookingForm").data("saving"));
            });
            // Handle form submission for deletion
            $("#deleteBookingForm").submit(function (e) {
                e.preventDefault(); // Prevent default form submission

                const $form=$(this),$submit=$form.find(":submit");if($form.data("saving"))return;
                let enteredPlotName = $("#confirm_plot_number").val().trim(); // Trim spaces

                if (enteredPlotName !== plotName) {
                    $.blueValidationFeedback.showFields([{field:$("#confirm_plot_number"),message:"Enter the exact plot number."}]);
                    $("#deleteError").hide();
                    return false;
                }

                let bookingId = $("#booking_id").val();
                let deleteUrl = "{{ route('booking.destroy', ':id') }}".replace(':id', bookingId);

                $form.data("saving",true);$submit.prop("disabled",true);
                function finish(){$form.removeData("saving");$submit.prop("disabled",false);}
                $.blueUiFeedback.confirm({title:"Delete booking?",confirmText:"Yes, Delete"}).then(function(ok){if(!ok){finish();return;}
                $.ajax({
                    url: deleteUrl,
                    type: "DELETE", // Use DELETE method
                    data: {
                        _token: "{{ csrf_token() }}", // CSRF token for security
                        booking_id: bookingId,
                        confirm_plot_number: enteredPlotName
                    },
                    success: function (response) {
                        $("#deleteBookingModal").modal("hide"); // Close modal
                        $(document).trigger('bm-booking-refresh'); // Refresh only the booking table
                    },
                    error: function (xhr) {
                        const message=(xhr.responseJSON&&xhr.responseJSON.message)
                            ||(xhr.status===409
                                ?'This booking has linked financial history and cannot be deleted. Use the audited cancellation workflow.'
                                :'Booking could not be deleted. Please check permissions and try again.');
                        $.blueUiFeedback.failure($form,xhr,message);
                    },complete:finish
                });
                },finish);
            });
        };
    </script>
