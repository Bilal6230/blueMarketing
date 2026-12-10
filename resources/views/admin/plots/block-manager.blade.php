@if($plotFlags['block'])
    @canany(['create plot', 'update plot', 'delete plot'])
        <div class="modal fade" id="bm-plot-block-manager" tabindex="-1" role="dialog"
             aria-labelledby="bm-plot-block-manager-title" aria-hidden="true"
             data-list-url="{{ route('project.plot.blocks.index') }}"
             data-create-url="{{ route('project.plot.blocks.store') }}"
             data-update-url="{{ route('project.plot.blocks.update', ['block' => '__ID__']) }}"
             data-delete-url="{{ route('project.plot.blocks.destroy', ['block' => '__ID__']) }}"
             data-csrf="{{ csrf_token() }}"
             data-can-create="{{ auth()->user()->can('create plot') ? '1' : '0' }}"
             data-can-update="{{ auth()->user()->can('update plot') ? '1' : '0' }}"
             data-can-delete="{{ auth()->user()->can('delete plot') ? '1' : '0' }}">
            <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title font-weight-bold" id="bm-plot-block-manager-title">Manage Blocks</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                    </div>
                    <div class="modal-body">
                        <p class="text-muted small">Blocks belong to the selected project. Assigning one to a plot is optional. Deactivate a block instead of deleting it if it is already assigned.</p>
                        <div class="alert alert-warning d-none" role="alert" data-block-manager-message></div>
                        @canany(['create plot', 'update plot'])
                            <form id="bm-plot-block-form" action="{{ route('project.plot.blocks.store') }}" method="POST"
                                  data-ajax="off" novalidate class="border rounded p-3 mb-3">
                                @csrf
                                <h6 class="font-weight-bold mb-3" data-block-editor-title>Add Block</h6>
                                <input type="hidden" name="id" value="">
                                <div class="row align-items-start">
                                    <div class="col-md-6 form-group mb-2">
                                        <label for="bm-plot-block-name">Block Name</label>
                                        <input id="bm-plot-block-name" class="form-control" name="name"
                                               required maxlength="120" placeholder="e.g. Block A">
                                    </div>
                                    <div class="col-md-3 form-group mb-2">
                                        <label for="bm-plot-block-status">Status</label>
                                        <select id="bm-plot-block-status" class="form-control" name="is_active" required>
                                            <option value="1">Active</option>
                                            <option value="0">Inactive</option>
                                        </select>
                                    </div>
                                    <div class="col-md-3 form-group mb-2">
                                        <label class="d-block" aria-hidden="true">&nbsp;</label>
                                        <button type="submit" class="btn btn-primary btn-block" disabled>Save Block</button>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-secondary d-none" data-cancel-block-edit>Cancel Edit</button>
                            </form>
                        @endcanany
                        <div class="d-flex align-items-center justify-content-between mb-2">
                            <strong>Project Blocks</strong>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-reload-blocks>Refresh</button>
                        </div>
                        <div class="table-responsive bm-plot-block-list">
                            <table class="table table-bordered mb-0">
                                <thead><tr><th>Block Name</th><th>Status</th><th class="text-right">Actions</th></tr></thead>
                                <tbody id="bm-plot-block-rows"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endcanany
@endif
