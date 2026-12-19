@can('update booking')
<div class="modal fade" id="bookingCustomColumns" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5>Custom Columns</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body">
@php $definition=null; @endphp
<form novalidate method="POST" action="{{ $definition?route('booking.custom.update',$definition->id):route('booking.custom.store') }}" id="bmCustomDefinitionForm" data-create-url="{{ route('booking.custom.store') }}" class="border rounded p-3 mb-3">@csrf
<input type="hidden" name="_method" value="POST">
<div class="row"><div class="col-md-6 form-group"><label>Column name</label><input class="form-control" name="name" required maxlength="100" value="{{ $definition->name??'' }}"></div><div class="col-md-6 form-group"><label>Field type</label><select name="type" class="form-control">@foreach(\App\Services\Booking\CustomFields::TYPES as $type)<option @selected(($definition->type??'text')===$type)>{{ $type }}</option>@endforeach</select></div></div>
<div class="form-group bm-custom-options" hidden><label>Options (comma separated)</label><input class="form-control" name="options"></div>
<div class="row"><div class="col-md form-group bm-custom-placeholder"><label>Placeholder</label><input class="form-control" name="placeholder" value="{{ $definition->settings['placeholder']??'' }}"></div><div class="col-md form-group bm-custom-default"><label>Default value</label><div class="bm-custom-default-control"><input class="form-control" name="default"></div></div><div class="col-md form-group"><label>Order</label><input type="number" min="0" class="form-control" name="position" value="{{ $definition->position??0 }}"></div></div>
@foreach(['required'=>'Required','list'=>'Show in list','create'=>'New booking','edit'=>'Edit booking','inline'=>'Inline editing'] as $key=>$label)
<label class="mr-3 bm-custom-setting-{{ $key }}"><input type="checkbox" name="{{ $key }}" value="1" @checked($definition?($definition->settings[$key]??false):$key!=='required')> {{ $label }}</label>
@endforeach
<div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-outline-secondary btn-sm mr-2 bm-custom-reset">Reset</button><button type="submit" class="btn btn-primary btn-sm bm-custom-save">Add Column</button></div></form>
<h6 class="font-weight-bold">Saved Columns</h6>
<div class="table-responsive"><table class="table table-sm table-bordered table-striped mb-0"><thead><tr><th>Column</th><th>Type</th><th>Options</th><th>Order</th><th class="text-center">Action</th></tr></thead><tbody id="bmCustomSavedRows">
@forelse($customColumnsAll as $definition)
<tr data-field-id="{{ $definition->id }}"><td><span class="bm-definition-drag mr-2" draggable="true" title="Drag to reorder" style="cursor:grab">⋮⋮</span>{{ $definition->name }}</td><td>{{ ucfirst(str_replace('_',' ',$definition->type)) }}</td><td>{{ implode(', ',$definition->settings['options']??[]) ?: '—' }}</td><td>{{ $definition->position }}</td><td class="text-center text-nowrap">
<button type="button" class="btn btn-xs btn-outline-primary bm-custom-edit" title="Edit column" aria-label="Edit column" data-definition="{{ json_encode($definition) }}" data-url="{{ route('booking.custom.update',$definition->id) }}"><i class="fas fa-pen"></i></button>
<form class="d-inline" novalidate method="POST" action="{{ route('booking.custom.destroy',$definition->id) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-xs btn-outline-danger" title="Delete column" aria-label="Delete column"><i class="fas fa-trash"></i></button></form>
</td></tr>
@empty<tr><td colspan="5" class="text-center text-muted py-3">No custom columns yet.</td></tr>@endforelse
</tbody></table></div>
</div></div></div></div>
@endcan
