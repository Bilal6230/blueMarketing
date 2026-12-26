/* Shared Excel-style voucher column filters: server-side query adapter and
 * client-side row adapter. All UI interaction uses jQuery. */
(function($){
 'use strict';
 if(!$||$.blueVoucherColumnFilters)return;
 $.blueVoucherColumnFilters={
    init:function(cfg){
    const initialOptions=cfg.initialOptions||{};
    const excelSelections={},excelExclusions={},emptySelections={},liveColumnSearch={};
    const dateColumn={from:'',to:''};
    const accountRelations=initialOptions.account_relations||[];
    let excelCurrent=null,excelOptions=[],filterInputTimer=null;
    const searchOnly=cfg.searchOnly||['number','detail','amount'];
    const staticChoices={head:initialOptions.head||[],subhead:initialOptions.subhead||[],
        approved_by:initialOptions.approved_by||[],status:['Approved','Pending','Posted','Rejected','Inactive']};
    function modeFor(field){return field==='date'?'date':searchOnly.includes(field)?'search':'checkbox';}
    function activeFor(field){
        return Boolean(excelSelections[field]||excelExclusions[field]||emptySelections[field]||liveColumnSearch[field]||
            (field==='date'&&(dateColumn.from||dateColumn.to)));
    }
    function updateSortArrows(){
        $(cfg.triggerSelector||'.dv-excel-trigger').each(function(){
            const $button=$(this),field=$button.data('column');
            $button.toggleClass('dv-has-filter',activeFor(field));
            $button.closest('th').attr('aria-sort',cfg.getSortColumn()===field?
                (cfg.getSortDirection()==='asc'?'ascending':'descending'):'none');
        });
    }
    function availableChoices(field){
        if((field==='head'||field==='subhead') && accountRelations.length){
            const opposite=field==='head'?'subhead':'head';
            const hasInclude=Object.prototype.hasOwnProperty.call(excelSelections,opposite);
            const excludes=excelExclusions[opposite]||[];
            const selected=excelSelections[opposite]||[];
            const permitted=accountRelations.filter(pair=>
                (!hasInclude||selected.includes(pair[opposite]))&&!excludes.includes(pair[opposite]));
            const matched=new Set(permitted.map(pair=>pair[field]));
            const existing=excelSelections[field]||[];
            return [...new Set([...staticChoices[field].filter(v=>matched.has(v)),...existing])]
                .sort((x,y)=>String(x).localeCompare(String(y),undefined,{numeric:true}));
        }
        return cfg.choicesFor ? cfg.choicesFor(field, staticChoices[field]||[]) : (staticChoices[field]||[]);
    }
    function queryParams(){
        const query={};
        $.each($(cfg.formSelector).serializeArray(),(_,item)=>{query[item.name]=item.value;});
        query.start=cfg.getStart();query.length=cfg.getLength();query.sort_column=cfg.getSortColumn();query.sort_direction=cfg.getSortDirection();
        if($.trim($(cfg.quickSearchSelector).val()))query.search=$.trim($(cfg.quickSearchSelector).val());
        $.each(liveColumnSearch,(field,value)=>{if(value)query['column_'+field]=value;});
        if(dateColumn.from)query.column_date_from=dateColumn.from;
        if(dateColumn.to)query.column_date_to=dateColumn.to;
        $.each(excelSelections,(field,values)=>{
            $.each(values,(_,value)=>{(query['column_values['+field+']']??=[]).push(value);});
        });
        $.each(emptySelections,(field,empty)=>{if(empty)query['column_empty['+field+']']=1;});
        $.each(excelExclusions,(field,values)=>{
            $.each(values,(_,value)=>{(query['column_excluded['+field+']']??=[]).push(value);});
        });
        return query;
    }
    function applyLiveColumn(){
        clearTimeout(filterInputTimer);
        filterInputTimer=setTimeout(()=>{updateSortArrows();cfg.onChange();},300);
    }
    const filters={}, selectionLimit=cfg.selectionLimit||250;
    function closeShared(){Object.values(filters).forEach(filter=>filter.close());excelCurrent=null;$(cfg.triggerSelector||'.dv-excel-trigger').attr('aria-expanded','false');}
    function setChoices(field,selected){
        const values=excelOptions.map(String),chosen=new Set(selected.map(String));
        const included=values.filter(value=>chosen.has(value)),excluded=values.filter(value=>!chosen.has(value));
        if(!included.length){delete excelSelections[field];delete excelExclusions[field];emptySelections[field]=true;}
        else if(!excluded.length){delete excelSelections[field];delete excelExclusions[field];delete emptySelections[field];}
        else if(cfg.clientRows===true||(included.length<=selectionLimit&&included.length<=excluded.length)){excelSelections[field]=included;delete excelExclusions[field];delete emptySelections[field];}
        else if(excluded.length<=selectionLimit){delete excelSelections[field];excelExclusions[field]=excluded;delete emptySelections[field];}
        else{
            $.blueUiFeedback?.notify('warning','Narrow the choices before selecting these values.','Too many choices');
            return;
        }
        applyLiveColumn();
    }
    $(cfg.triggerSelector||'.dv-excel-trigger').on('click.bmSharedFilter',function(event){
        event.stopPropagation();
        const $button=$(this),field=String($button.data('column')||''),mode=modeFor(field);
        if(excelCurrent===field&&filters[field]?.$popup.hasClass('fvc-open')){closeShared();return;}
        closeShared();excelCurrent=field;
        const filter=filters[field]||$.financeVoucherComponents.createFilter({kind:'heading',accent:cfg.accent||'#087cfa'});
        filters[field]=filter;filter.setTitle(($button.closest('th').find('span:first').text()||field)+' Filter');
        filter.$popup.attr('aria-label',field+' column filter');
        if(mode==='checkbox'){
            excelOptions=availableChoices(field).map(String);
            let selected=excelOptions.slice();
            if(emptySelections[field])selected=[];
            else if(Object.prototype.hasOwnProperty.call(excelSelections,field))selected=excelSelections[field].map(String);
            else if(Object.prototype.hasOwnProperty.call(excelExclusions,field))selected=excelOptions.filter(value=>!excelExclusions[field].includes(value));
            filter.choices(excelOptions,selected,values=>setChoices(field,values));
        }else if(mode==='date')filter.dates(dateColumn,(key,value)=>{
            const next={...dateColumn,[key]:value};
            const invalid=Boolean(next.from&&next.to&&next.from>next.to);
            filter.$control.find('.fvc-date-input').toggleClass('is-invalid',invalid);
            if(invalid)return;
            dateColumn[key]=value;
            applyLiveColumn();
        });
        else filter.search(liveColumnSearch[field]||'',value=>{liveColumnSearch[field]=$.trim(value);applyLiveColumn();},'Search this column...');
        filter.$sort.off('.bmVoucherSort').on('click.bmVoucherSort','.fvc-sort-button',function(){
            cfg.onSort(field,$(this).data('direction'));closeShared();updateSortArrows();cfg.onChange();
        });
        filter.$clear.off('.bmVoucherClear').on('click.bmVoucherClear',function(){
            if(mode==='date'){dateColumn.from='';dateColumn.to='';}
            else if(mode==='search')delete liveColumnSearch[field];
            else{delete excelSelections[field];delete excelExclusions[field];delete emptySelections[field];}
            closeShared();updateSortArrows();cfg.onChange();
        });
        filter.position($button);$button.attr('aria-expanded','true');
    });
    $(document).on('pointerdown.bmSharedFilter',event=>{
        if(!$(event.target).closest('.fvc-filter-popover,.dv-excel-trigger').length)closeShared();
    }).on('keydown.bmSharedFilter',event=>{if(event.key==='Escape')closeShared();});
    $(cfg.tableWrapSelector).on('scroll.bmSharedFilter',closeShared);
    function resetShared(){
        $.each(excelSelections,field=>delete excelSelections[field]);
        $.each(excelExclusions,field=>delete excelExclusions[field]);
        $.each(emptySelections,field=>delete emptySelections[field]);
        $.each(liveColumnSearch,field=>delete liveColumnSearch[field]);
        dateColumn.from='';dateColumn.to='';closeShared();updateSortArrows();
    }
    function filterSharedRows(input,getValue){
        const rows=input.filter(row=>{
            for(const [field,selected] of Object.entries(excelSelections))if(!selected.includes(String(getValue(row,field)??'')))return false;
            for(const [field,excluded] of Object.entries(excelExclusions))if(excluded.includes(String(getValue(row,field)??'')))return false;
            if(Object.keys(emptySelections).length)return false;
            for(const [field,search] of Object.entries(liveColumnSearch))if(search&&!String(getValue(row,field)??'').toLowerCase().includes(search.toLowerCase()))return false;
            const date=String(getValue(row,'date')??'').slice(0,10);
            return (!dateColumn.from||date>=dateColumn.from)&&(!dateColumn.to||date<=dateColumn.to);
        });
        const field=cfg.getSortColumn(),direction=cfg.getSortDirection()==='asc'?1:-1;
        return rows.sort((a,b)=>direction*String(getValue(a,field)??'').localeCompare(String(getValue(b,field)??''),undefined,{numeric:true,sensitivity:'base'}));
    }
    updateSortArrows();
    // Explicit allowlisted filters share the native filter state and indicators.
    function applyDirectoryQuery(fields){
        if(Object.keys(fields).some(key=>!['series','status','number','from','to'].includes(key)))return false;
        if(fields.status&&!staticChoices.status.includes(fields.status))return false;
        if(fields.from&&fields.to&&fields.from>fields.to)return false;
        resetShared();
        if(fields.status)excelSelections.status=[fields.status];
        if(fields.number)liveColumnSearch.number=String(fields.number);
        dateColumn.from=fields.from||'';dateColumn.to=fields.to||'';
        updateSortArrows();return true;
    }
    return {queryParams,reset:resetShared,close:closeShared,updateSortArrows,filterRows:filterSharedRows,applyDirectoryQuery};
    }
 };
})(window.jQuery);
