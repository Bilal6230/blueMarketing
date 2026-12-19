@can('update booking')
<div class="modal fade" id="bookingCustomColumns" tabindex="-1"><div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h5>Custom Columns</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body">
@foreach(collect([null])->concat($customColumnsAll) as $definition)
<form method="POST" action="{{ $definition?route('booking.custom.update',$definition->id):route('booking.custom.store') }}" class="border rounded p-3 mb-2">@csrf
@if($definition) @method('PUT') @endif
<div class="row"><div class="col-md-6"><label>Column name</label><input class="form-control" name="name" required maxlength="100" value="{{ $definition->name??'' }}"></div><div class="col-md-6"><label>Field type</label><select name="type" class="form-control">@foreach(\App\Services\Booking\CustomFields::TYPES as $type)<option @selected(($definition->type??'text')===$type)>{{ $type }}</option>@endforeach</select></div></div>
<label>Options (comma separated, for choice fields)</label><input class="form-control" name="options" value="{{ implode(', ',$definition->settings['options']??[]) }}">
<div class="row"><div class="col"><label>Placeholder</label><input class="form-control" name="placeholder" value="{{ $definition->settings['placeholder']??'' }}"></div><div class="col"><label>Default value (not for passwords)</label><input class="form-control" name="default" value="{{ $definition->settings['default']??'' }}"></div><div class="col"><label>Order</label><input type="number" min="0" class="form-control" name="position" value="{{ $definition->position??0 }}"></div></div>
@foreach(['required'=>'Required','list'=>'Show in list','create'=>'New booking','edit'=>'Edit booking','inline'=>'Inline editing'] as $key=>$label)
<label class="mr-3"><input type="checkbox" name="{{ $key }}" value="1" @checked($definition?($definition->settings[$key]??false):$key!=='required')> {{ $label }}</label>
@endforeach
<button class="btn btn-primary btn-sm">{{ $definition?'Update':'Add Column' }}</button></form>
@if($definition)<form method="POST" action="{{ route('booking.custom.destroy',$definition->id) }}" onsubmit="return confirm('Archive this column? Existing values will be retained.')">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm mb-3">Delete {{ $definition->name }}</button></form>@endif
@endforeach
</div></div></div></div>
@endcan
