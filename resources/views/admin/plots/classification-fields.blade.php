@if($plotFlags['sector'])
    <div class="col-sm-4">
        <div class="input-group">
            <label class="fbox" for="{{ $classificationEditor }}-plot-sector">Sector (Optional)</label>
            <select id="{{ $classificationEditor }}-plot-sector" class="form-control plot-classification-select"
                    name="sector_id" data-plot-classification="sector">
                <option value="">None — Optional</option>
                @foreach($plotSectors as $sector)
                    @php($active = (bool) $sector->is_active && $sector->deleted_at === null)
                    <option value="{{ $sector->id }}" data-active="{{ $active ? '1' : '0' }}"
                        @disabled(!$active)
                        @if(!$active) hidden @endif
                        @selected($classificationEditor === 'add' && $active && (string) old('sector_id') === (string) $sector->id)>
                        {{ $sector->zone_name }}{{ $active ? '' : ' (Inactive)' }}
                    </option>
                @endforeach
            </select>
            @error('sector_id')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
    </div>
@endif
@if($plotFlags['block'])
    <div class="col-sm-5">
        <div class="input-group">
            <div class="plot-classification-label d-flex align-items-center justify-content-between">
                <label class="fbox" for="{{ $classificationEditor }}-plot-block">Block Name (Optional)</label>
                @canany(['create plot', 'update plot', 'delete plot'])
                    <button type="button" class="btn btn-sm btn-outline-primary bm-manage-plot-blocks">
                        <i class="fas fa-tags mr-1" aria-hidden="true"></i>Manage Blocks
                    </button>
                @endcanany
            </div>
            <select id="{{ $classificationEditor }}-plot-block" class="form-control plot-classification-select"
                    name="block_id" data-plot-classification="block">
                <option value="">None — Optional</option>
                @foreach($plotBlocks as $block)
                    <option value="{{ $block->id }}" data-active="{{ $block->is_active ? '1' : '0' }}"
                        @disabled(!$block->is_active)
                        @if(!$block->is_active) hidden @endif
                        @selected($classificationEditor === 'add' && $block->is_active && (string) old('block_id') === (string) $block->id)>
                        {{ $block->name }}{{ $block->is_active ? '' : ' (Inactive)' }}
                    </option>
                @endforeach
            </select>
            @error('block_id')
                <div class="invalid-feedback d-block">{{ $message }}</div>
            @enderror
        </div>
    </div>
@endif
