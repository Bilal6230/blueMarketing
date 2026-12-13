<hr>
<h6 class="mb-3">CRM Profile</h6>
<div class="row">
    @foreach(['crm_business_type'=>['Business Type','business_type'],'crm_source'=>['Lead Source','source'],'crm_category'=>['Customer Category','category']] as $field=>$definition)
        <div class="col-sm-4">
            <div class="form-group">
                <label>{{ $definition[0] }} @if($field==='crm_source' && !$editing)<span class="text-danger">*</span>@endif</label>
                <select name="{{ $field }}" class="form-control crm-catalog-select" data-kind="{{ $definition[1] }}">
                    <option value="">Select {{ $definition[0] }}</option>
                    @foreach(($crmCatalog ?? [])[$definition[1]] ?? [] as $code=>$option)
                        @if($option['active'])
                            <option value="{{ $code }}" @selected(old($field)===$code)>{{ $option['label'] }}</option>
                        @endif
                    @endforeach
                </select>
                @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
        </div>
    @endforeach
    @foreach(['email'=>['Email','email',254],'whatsapp_number'=>['WhatsApp Number','text',30],'registration_number'=>['Registration Number','text',100],'city'=>['City','text',100]] as $field=>$definition)
        <div class="col-sm-3"><div class="form-group">
            <label>{{ $definition[0] }}</label>
            <input type="{{ $definition[1] }}" name="{{ $field }}" maxlength="{{ $definition[2] }}" value="{{ old($field) }}" class="form-control">
            @error($field)<div class="invalid-feedback">{{ $message }}</div>@enderror
        </div></div>
    @endforeach
    <div class="col-12"><div class="form-group">
        <label>Customer Notes</label>
        <textarea name="customer_notes" maxlength="4000" rows="2" class="form-control">{{ old('customer_notes') }}</textarea>
        @error('customer_notes')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div></div>
</div>
