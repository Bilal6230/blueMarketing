{{-- Local-device sync actions are available on Employee Attendance only. --}}
<div class="modal fade" id="as-report-modal" tabindex="-1" role="dialog" aria-labelledby="as-report-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content" style="border-radius:11px;overflow:hidden">
            <div class="modal-header" style="background:#f3f8fd;border-bottom:1.5px solid #c1d3e2">
                <div><h5 class="modal-title font-weight-bold" id="as-report-title">Attendance Machine</h5><small class="text-muted" id="as-report-subtitle">Local device · read-only</small></div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="as-report-status" role="status" aria-live="polite" class="alert alert-info mb-2">Loading...</div>
                <div id="as-report-tools" class="d-none mb-2 d-flex align-items-center flex-wrap" style="gap:8px">
                    <input id="as-report-search" type="search" class="form-control form-control-sm" style="max-width:300px" placeholder="Search employee, ID, event..." aria-label="Search attendance records">
                    <select id="as-report-filter" class="form-control form-control-sm" style="max-width:190px"><option value="all">All records</option></select>
                    <span id="as-report-count" class="text-muted small ml-auto"></span>
                </div>
                <div id="as-report-table-wrap" class="d-none" style="max-height:min(56vh,560px);overflow:auto;border:1px solid #b8cede;border-radius:7px">
                    <table class="table table-sm table-bordered table-striped mb-0" style="font-size:13px">
                        <thead id="as-report-thead" style="position:sticky;top:0;z-index:1;background:#e8f2fa"></thead>
                        <tbody id="as-report-tbody"></tbody>
                    </table>
                </div>
                <div id="as-report-pages" class="d-none mt-2 d-flex justify-content-between align-items-center">
                    <span class="small text-muted" id="as-report-page-label"></span>
                    <div><button type="button" class="btn btn-sm btn-outline-primary" id="as-report-prev">Previous</button> <button type="button" class="btn btn-sm btn-outline-primary" id="as-report-next">Next</button></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button>
                @can('create employee')<button type="button" id="as-report-create-staff" class="btn btn-primary d-none" disabled>Create Selected as Staff</button>@endcan
                <button type="button" id="as-report-import" class="btn btn-success d-none">Confirm Attendance Import</button>
            </div>
        </div>
    </div>
</div>
@push('script')
<script>
$(function(){
    'use strict';
    var $workspace=$('#at-machine-sync');
    if(!$workspace.length)return;
    var selectedId=$workspace.find('#at-machine-device').val()||'',reportBusy=false;
    var $report=$('#as-report-modal').appendTo('body'),reportRows=[],reportFields=[],reportPage=0,
        reportFilter='all',reportPageSize=25,reportSelectedDevice='',reportMode='',selectedMachineIds=new Set();
    function notify(message,error){
        if(window.toastr){if(error)window.toastr.error(message);else window.toastr.success(message);}
        else if(window.Swal)window.Swal.fire({icon:error?'error':'success',text:message});
    }
    $workspace.on('change','#at-machine-device',function(){selectedId=$(this).val()||'';updateSyncButtons();});
    function updateSyncButtons(){
        $workspace.find('#as-sync-preview,#as-sync-import,#as-test-device,#as-fetch-users')
          .prop('disabled',!selectedId||reportBusy);
    }
    function reportMessage(text,error){
        $('#as-report-status').removeClass('alert-info alert-danger alert-success')
          .addClass(error?'alert-danger':'alert-info').text(text);
    }
    function openReport(title,subtitle){
        reportRows=[];reportFields=[];reportPage=0;reportFilter='all';reportMode='';selectedMachineIds.clear();
        reportSelectedDevice=selectedId;
        $('#as-report-title').text(title);
        $('#as-report-subtitle').text(subtitle||'');
        $('#as-report-search').val('');
        $('#as-report-filter').empty().append($('<option>').val('all').text('All records'));
        $('#as-report-tools,#as-report-table-wrap,#as-report-pages,#as-report-import,#as-report-create-staff').addClass('d-none');
        reportMessage('Loading from the selected device...',false);
        $report.modal('show');
    }
    function reportBusyState(value){
        reportBusy=value;updateSyncButtons();
    }
    function reportTable(fields,rows,filters){
        reportFields=fields;reportRows=rows;reportPage=0;
        var $head=$('#as-report-thead').empty(),$tr=$('<tr>');
        $.each(fields,function(_,field){$tr.append($('<th>').text(field[1]));});
        $head.append($tr);
        $('#as-report-filter').empty().append($('<option>').val('all').text('All records'));
        $.each(filters||[],function(_,name){$('#as-report-filter').append($('<option>').val(name).text(name));});
        $('#as-report-tools,#as-report-table-wrap,#as-report-pages').removeClass('d-none');
        reportRender();
    }
    function reportRender(){
        var search=$.trim($('#as-report-search').val()||'').toLowerCase(),
            choice=$('#as-report-filter').val()||'all';
        var filtered=reportRows.filter(function(row){
            if(choice!=='all'&&String(row.classification||row.erp_state||'')!==choice)return false;
            return !search||reportFields.some(function(field){return String(row[field[0]]||'').toLowerCase().includes(search);});
        });
        var pages=Math.max(1,Math.ceil(filtered.length/reportPageSize));
        reportPage=Math.min(reportPage,pages-1);
        var start=reportPage*reportPageSize,$body=$('#as-report-tbody').empty();
        $.each(filtered.slice(start,start+reportPageSize),function(_,row){
            var $tr=$('<tr>');
            $.each(reportFields,function(_,field){
                if(field[0]==='_select'){
                    var disabled=row.erp_state!=='Not mapped'||!row.name||!String(row.name).trim(),
                        $box=$('<input>',{type:'checkbox','class':'as-staff-selection','aria-label':'Select '+row.name})
                          .prop('disabled',disabled).prop('checked',selectedMachineIds.has(String(row.device_user_id)))
                          .attr('data-machine-id',row.device_user_id);
                    $tr.append($('<td>').append($box));
                }else $tr.append($('<td>').text(row[field[0]]===null||row[field[0]]===undefined?'—':row[field[0]]));
            });
            $body.append($tr);
        });
        if(!filtered.length)$body.append($('<tr>').append($('<td>').attr('colspan',reportFields.length).addClass('text-center text-muted py-3').text('No matching records.')));
        $('#as-report-count').text(filtered.length+' of '+reportRows.length+' records'+(reportMode==='employees'?' · '+selectedMachineIds.size+' selected':''));
        $('#as-report-page-label').text('Page '+(reportPage+1)+' of '+pages);
        $('#as-report-prev').prop('disabled',reportPage===0);
        $('#as-report-next').prop('disabled',reportPage>=pages-1);
    }
    $('#as-report-search,#as-report-filter').on('input change',function(){reportPage=0;reportRender();});
    $report.on('change','.as-staff-selection',function(){
        var id=String($(this).attr('data-machine-id'));
        if(this.checked)selectedMachineIds.add(id);else selectedMachineIds.delete(id);
        $('#as-report-create-staff').prop('disabled',selectedMachineIds.size===0);
        reportRender();
    });
    $('#as-report-prev').on('click',function(){if(reportPage>0){reportPage--;reportRender();}});
    $('#as-report-next').on('click',function(){reportPage++;reportRender();});
    function dateRange(){
        var from=$workspace.find('#as-sync-from').val(),to=$workspace.find('#as-sync-to').val();
        if(!from||!to||from>to){notify('Select a valid attendance date range.',true);return null;}
        return {from:from,to:to};
    }
    function reportError(xhr,fallback){
        var body=xhr.responseJSON||{};
        reportMessage(body.message||fallback||'Unable to read machine data.',true);
    }
    $workspace.on('click','#as-fetch-users',function(){
        if(!selectedId||reportBusy)return;
        var deviceId=selectedId;
        openReport('Machine Employees','Hikvision directory · read-only · ERP mapping shown');
        reportBusyState(true);
        $.ajax({
            url:$workspace.attr('data-users-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'GET',dataType:'json',timeout:120000,headers:{Accept:'application/json'}
        }).done(function(response){
            if(reportSelectedDevice!==deviceId)return;
            var rows=(response.users||[]).map(function(u){
                var machineName=String(u.name||'').trim().toLowerCase(),
                    erpName=String(u.erp_user_name||'').trim().toLowerCase(),
                    state=!erpName?'Not mapped':(machineName&&machineName!==erpName?'Review name':'Mapped');
                return {...u,erp_state:state,erp_user_name:u.erp_user_name||'Not mapped'};
            });
            var reviewCount=rows.filter(function(row){return row.erp_state==='Review name';}).length;
            reportMode='employees';
            reportMessage((response.message||'Employees loaded.')+(reviewCount?' '+reviewCount+' mapping(s) have different machine and staff names; review them.':'')+' Select only verified, unmapped people to create Staff Master records. No machine data will be modified.',false);
            reportTable([
                ['_select','Select'],['device_user_id','Machine ID'],['name','Machine Name'],['phone','Phone'],
                ['email','Email'],['erp_user_name','Staff Employee'],['erp_state','Mapping']
            ],rows,['Mapped','Review name','Not mapped']);
            $('#as-report-create-staff').removeClass('d-none').prop('disabled',true);
        }).fail(function(xhr){reportError(xhr,'Machine employee lookup failed.');})
          .always(function(){reportBusyState(false);});
    });
    $report.on('click','#as-report-create-staff',function(){
        if(!selectedMachineIds.size||reportBusy||reportMode!=='employees')return;
        var ids=Array.from(selectedMachineIds),deviceId=reportSelectedDevice;
        function submitSelected(){
            reportBusyState(true);
            $('#as-report-create-staff').prop('disabled',true);
            reportMessage('Creating only the selected employees in Staff Master. No machine records are being changed...',false);
            $.ajax({
                url:$workspace.attr('data-staff-import-url').replace('987654321',encodeURIComponent(deviceId)),
                type:'POST',data:{device_user_ids:ids},
                dataType:'json',timeout:120000,
                headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}
            }).done(function(result){
                var skipped=Object.keys(result.skipped||{}).map(function(k){return k+': '+result.skipped[k];});
                reportMessage((result.message||'Staff created.')+(skipped.length?' Skipped: '+skipped.join('; '):'')+
                    ' Close this dialog to refresh Staff Master and mappings.',false);
                $('#as-report-create-staff').addClass('d-none');
                $report.one('hidden.bs.modal',function(){window.location.reload();});
            }).fail(function(xhr){
                reportError(xhr,'Could not import staff. No machine data was modified.');
                $('#as-report-create-staff').prop('disabled',false);
            }).always(function(){reportBusyState(false);});
        }
        if(window.Swal){
            Swal.fire({icon:'warning',title:'Create '+ids.length+' Staff Employee(s)?',
                text:'Only the selected machine names/IDs will create new standalone Staff Master records and device mappings. ERP logins will not be created. Existing employees will not be merged. Review names before proceeding.',
                showCancelButton:true,confirmButtonText:'Create Staff',cancelButtonText:'Cancel'
            }).then(function(answer){if(answer.isConfirmed)submitSelected();});
        }else if(window.confirm('Create '+ids.length+' selected machine employees as standalone Staff Master records, without ERP login?'))submitSelected();
    });
    $workspace.on('click','#as-test-device',function(){
        if(!selectedId||reportBusy)return;
        var deviceId=selectedId;
        openReport('Test Machine Connection','Read-only Hikvision ISAPI diagnostic');
        reportBusyState(true);
        $.ajax({
            url:$workspace.attr('data-test-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'POST',dataType:'json',timeout:25000,
            headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}
        }).done(function(response){
            reportMessage(response.message||'Connection verified.',false);
        }).fail(function(xhr){reportError(xhr,'Connection test failed.');})
          .always(function(){reportBusyState(false);});
    });
    $workspace.on('click','#as-sync-preview',function(){
        if(!selectedId||reportBusy)return;
        var dates=dateRange();if(!dates)return;
        var deviceId=selectedId;
        openReport('Attendance Preview','Read-only events · '+dates.from+' to '+dates.to);
        reportBusyState(true);
        $.ajax({
            url:$workspace.attr('data-preview-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'POST',data:dates,dataType:'json',timeout:120000,
            headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}
        }).done(function(response){
            if(reportSelectedDevice!==deviceId)return;
            reportMessage('Received '+response.total+' events; '+response.recognized+' recognized, '+response.mapped+
                ' mapped for ERP review, '+response.unrecognized+' not classified as attendance. No data changed.',false);
            reportTable([
                ['time','Device Date / Time'],['device_user_id','Machine ID'],
                ['machine_employee','Machine Employee'],['erp_employee','ERP Employee'],['event_code','Event Code'],
                ['attendance_status','Machine Status'],['classification','Classification']
            ],response.rows||[],['Ready for review','Needs mapping','Not attendance']);
        }).fail(function(xhr){reportError(xhr,'Attendance preview failed.');})
          .always(function(){reportBusyState(false);});
    });
    $workspace.on('click','#as-sync-import',function(){
        if(!selectedId||reportBusy)return;
        var dates=dateRange();if(!dates)return;
        openReport('Import Attendance','Selected date range: '+dates.from+' to '+dates.to);
        reportMessage('This writes only allowlisted, employee-mapped machine events to ERP attendance. Unmapped records cannot be imported. Existing manual punches will not be overwritten. Preview and review mappings first.',false);
        $('#as-report-import').removeClass('d-none').data('range',dates).data('device',selectedId);
    });
    $('#as-report-import').on('click',function(){
        if(reportBusy)return;
        var dates=$(this).data('range'),deviceId=String($(this).data('device')||'');
        if(!dates||!deviceId||selectedId!==deviceId)return;
        var $button=$(this).addClass('d-none');
        reportBusyState(true);
        reportMessage('Importing verified mapped machine events...',false);
        $.ajax({
            url:$workspace.attr('data-sync-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'POST',dataType:'json',timeout:120000,
            headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'},
            data:{from:dates.from,to:dates.to,import:1}
        }).done(function(response){
            reportMessage((response.message||'')+'\n'+(response.output||''),false);
            if(/^IMPORTED:/m.test(response.output||'')){
                $report.one('hidden.bs.modal',function(){window.location.reload();});
            }
        }).fail(function(xhr){
            var data=xhr.responseJSON||{};
            reportMessage((data.message||'Attendance import failed.')+'\n'+(data.output||''),true);
        }).always(function(){reportBusyState(false);});
    });

    updateSyncButtons();
});
</script>
@endpush
