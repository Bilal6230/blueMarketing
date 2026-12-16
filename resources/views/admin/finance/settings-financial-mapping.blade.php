<div class="tab-pane {{ $financialMappingTabActive ? 'active' : '' }}" id="financial-account-mapping">
    <div class="p-3">
        <h5>Financial Account Mapping</h5>
        <p class="text-muted">Link the accounts used automatically when receiving or refunding booking advances for the selected project.</p>
        @if(!$financialMappingReady)
            <div class="alert alert-warning">Financial account mapping migration is required.</div>
        @elseif(!$canManageFinanceSettings)
            <div class="alert alert-info">Select a project and contact an authorized administrator to configure accounts.</div>
        @else
            @foreach($financialMappingLabels as $key => $label)
                <form class="financial-mapping-form border rounded p-3 mb-3" method="POST" action="{{ route('setting.financial-account-mapping.save') }}">
                    @csrf
                    <input type="hidden" name="account_key" value="{{ $key }}">
                    <label for="financial-map-{{ $loop->index }}">{{ $label }}</label>
                    <div class="small text-muted mb-2">{{ $key === 'booking.advance' ? 'Liability account holding customer advances before approval.' : 'Cash account receiving or refunding booking advances.' }}</div>
                    <div class="d-flex align-items-start">
                        <div class="flex-grow-1 mr-2">
                            <select class="form-control" id="financial-map-{{ $loop->index }}" name="account_mapping_id" required>
                                <option value="">Select active project account</option>
                                @foreach($financialMappingOptions as $account)
                                    <option value="{{ $account->id }}" @selected((int)$financialMappingValues->get($key) === (int)$account->id)>{{ $account->headAccounting->name }} / {{ $account->subheadAccounting->name }}</option>
                                @endforeach
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>
                        <button class="btn btn-primary" type="submit">Save</button>
                    </div>
                </form>
            @endforeach
        @endif
    </div>
</div>
<script>
$(function(){
    $('.financial-mapping-form').on('submit',function(e){
        e.preventDefault();
        var form=$(this), button=form.find('button'), field=form.find('select');
        if(button.prop('disabled')) return;
        field.removeClass('is-invalid');
        button.prop('disabled',true);
        Swal.fire({title:'Save account mapping?',text:'This changes the account used for future transactions.',icon:'question',showCancelButton:true,confirmButtonText:'Save'}).then(function(result){
            if(!result.isConfirmed){button.prop('disabled',false);return;}
            $.ajax({url:form.attr('action'),method:'POST',data:form.serialize(),headers:{Accept:'application/json'}})
            .done(function(response){Swal.fire('Saved',response.message,'success');})
            .fail(function(xhr){
                var response=xhr.responseJSON||{}, errors=response.errors||{};
                if(errors.account_mapping_id){field.addClass('is-invalid');form.find('.invalid-feedback').text(errors.account_mapping_id[0]);}
                Swal.fire('Unable to save',response.message||'Account mapping could not be saved.','error');
            }).always(function(){button.prop('disabled',false);});
        });
    });
});
</script>
