@php
    $voucherRoutePrefix = $voucher instanceof \App\Models\CommisionVoucher ? 'commision.voucher' : 'journal.voucher';
    $salesEditable = $voucher->type === 'SV' && $voucher->status !== 'rejected';
@endphp
@if($voucherRoutePrefix === 'commision.voucher')
    <div class="btn-group">
        @can('finance cv view')
            <a href="{{ route('commision.voucher.view', $voucher->id) }}" class="btn btn-sm btn-primary cv-open-editor"><i class="fas fa-eye"></i> View</a>
        @endcan
        @can('finance cv approve')
            @if($canApproveDraft ?? false)
                <button type="button" class="btn btn-sm btn-success cv-approve-draft" data-url="{{ route('commision.voucher.approve', $voucher->id) }}" data-blue-action-label="Approve and Post" data-blue-action-type="approve"><i class="fas fa-check"></i> Approve and Post</button>
            @endif
        @endcan
        @can('finance cv edit')
            @if(!($cancelledDraft ?? false) && !($approvalPending ?? false) && !($isReversed ?? false))
                <a href="{{ route('commision.voucher.edit', $voucher->id) }}" class="btn btn-sm btn-warning cv-open-editor"><i class="fas fa-edit"></i> Edit</a>
            @endif
        @endcan
        @can('finance cv delete')
            @if((!($approvalPending ?? false) || ($cancelledDraft ?? false)) && !($isReversed ?? false))
                @if($voucher->status === 'draft')
                    <button type="button" class="btn btn-sm btn-danger delete-btn" data-id="{{ $voucher->id }}" data-operation="delete_draft" data-blue-action-label="{{ ($cancelledDraft ?? false) ? 'Release cancelled booking draft' : 'Delete' }}" data-blue-action-type="delete"><i class="fas fa-trash"></i> {{ ($cancelledDraft ?? false) ? 'Release draft' : 'Delete' }}</button>
                @elseif($voucher->status === 'approved' && ($canReverseSource ?? false))
                    @can('finance cv reverse')
                        <button type="button" class="btn btn-sm btn-danger delete-btn" data-id="{{ $voucher->id }}" data-operation="reverse" data-blue-action-label="Reverse" data-blue-action-type="delete"><i class="fas fa-undo"></i> Reverse</button>
                    @endcan
                @endif
            @endif
        @endcan
        @can('finance cv print')
            <a href="{{ route('commision.voucher.print', $voucher->id) }}" target="_blank" rel="noopener" class="btn btn-sm btn-info"><i class="fas fa-print"></i> Print</a>
        @endcan
    </div>
@else
@php($actionModule = $voucher->type === 'SV' ? 'sv' : 'jv')
@canany(['finance '.$actionModule.' edit', 'finance '.$actionModule.' delete', 'finance '.$actionModule.' print', 'finance '.$actionModule.' resubmit'])
    <div class="btn-group">
        @can('finance '.$actionModule.' edit')
            {{-- SV uses the same typed journal source editor, with pending-approval
                 and posted-source lifecycle checks enforced server-side. --}}
            @if(!($payrollLocked ?? false) && $voucher->type !== 'SV' && !($approvalPending ?? false) && (!($approvalTracked ?? false) || (\App\Services\Finance\FinanceWorkflowAccess::normalErpMode() && !($canResubmit ?? false))))
            <a href="{{ route($voucherRoutePrefix.'.edit', $voucher->id) }}" class="btn btn-sm btn-warning">
                <i class="fas fa-edit"></i> Edit
            </a>
            @endif
        @endcan

        @can('finance '.$actionModule.' delete')
            @if(!($payrollLocked ?? false) && $voucher->type !== 'SV' && !($approvalPending ?? false) && (!($approvalTracked ?? false) || (\App\Services\Finance\FinanceWorkflowAccess::normalErpMode() && !($canResubmit ?? false))))
            <button class="btn btn-sm btn-danger delete-btn" data-id="{{ $voucher->id }}">
                <i class="fas fa-undo"></i> {{ $voucher->type === 'SV' ? 'Delete' : 'Reverse' }}
            </button>
            @endif
        @endcan

        @if(!($payrollLocked ?? false) && ($canResubmit ?? false) && $voucherRoutePrefix === 'journal.voucher' && !\App\Services\Finance\FinanceWorkflowAccess::selected())
            @can('finance jv resubmit')
                <a href="{{ route('journal.voucher.edit', $voucher->id) }}?resubmit=1" class="btn btn-sm btn-outline-warning jv-resubmit" title="Revise rejected voucher and resubmit for approval">
                    <i class="fas fa-redo"></i> Revise
                </a>
            @endcan
        @endif

        @can('finance '.$actionModule.' print')
            <a href="{{ route($voucherRoutePrefix.'.print', $voucher->id) }}" target="_blank" rel="noopener" data-blue-action-label="{{ $voucher->type === 'SV' ? 'View / Print Sales Voucher' : 'Print Journal Voucher' }}" class="btn btn-sm btn-info">
                <i class="fas fa-print"></i> Print
            </a>
        @endcan
    </div>
@endcanany

@endif
