@if(in_array($cf->type,['select','radio','multi_select']))
<select class="form-control form-control-sm" name="{{ $cfName }}{{ $cf->type==='multi_select'?'[]':'' }}" @if($cf->type==='multi_select') multiple @endif>
@if($cf->type!=='multi_select')<option value="">Select</option>@endif
@foreach($cf->settings['options']??[] as $option)
<option value="{{ $option }}" @selected($cf->type==='multi_select'?in_array($option,is_array($cfValue)?$cfValue:(json_decode((string)$cfValue,true)??[]),true):(string)$cfValue===$option)>{{ $option }}</option>
@endforeach
</select>
@elseif(in_array($cf->type,['toggle','checkbox']))
<input type="hidden" name="{{ $cfName }}" value="0"><input type="checkbox" name="{{ $cfName }}" value="1" @checked((string)$cfValue==='1')>
@elseif($cf->type==='textarea')
<textarea class="form-control form-control-sm" name="{{ $cfName }}" placeholder="{{ $cf->settings['placeholder']??'' }}">{{ $cfValue }}</textarea>
@else
<input class="form-control form-control-sm" type="{{ in_array($cf->type,['decimal','currency','percentage'])?'number':$cf->type }}" step="any" name="{{ $cfName }}" value="{{ $cfValue }}" placeholder="{{ $cf->settings['placeholder']??'' }}" @if($cf->type==='password') autocomplete="new-password" @endif>
@endif
