@extends('admin.layouts.master')
@section('content')
<div class="card"><div class="card-body">
<h4>Draft Booking &amp; Approval Queue</h4>
<a href="{{ route('booking.plot.sale') }}" class="btn btn-primary mb-3">New Draft</a>
<div class="table-responsive"><table class="table table-striped"><thead><tr><th>Draft</th><th>Customer</th><th>Plot</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($drafts as $draft)
<tr><td>{{ $draft->draft_number }}</td><td>{{ $draft->customer?->first_name }} {{ $draft->customer?->last_name }}</td><td>{{ $draft->plot?->name }}</td><td>{{ $draft->total_price }}</td><td>{{ ucfirst($draft->lifecycle_status) }}</td><td>
@php($actions = [])
@if(in_array($draft->lifecycle_status, ['draft','returned']) && auth()->user()->can('create booking')) @php($actions[] = 'submit') @endif
@if($draft->lifecycle_status === 'submitted' && auth()->user()->can('approve booking draft')) @php($actions = ['approve','return','reject']) @endif
@if(in_array($draft->lifecycle_status, ['draft','returned','rejected']) && auth()->user()->can('delete booking')) @php($actions[] = 'cancel') @endif
@foreach($actions as $action)
<form method="POST" action="{{ route('booking.drafts.transition', $draft->id) }}" class="mb-1">
@csrf
<input type="hidden" name="action" value="{{ $action }}">
@if(in_array($action, ['return','reject','cancel'])) <input name="reason" required maxlength="1000" placeholder="Reason" class="form-control form-control-sm mb-1"> @endif
<button type="submit" class="btn btn-sm btn-outline-primary">{{ ucfirst($action) }}</button>
</form>
@endforeach
</td></tr>
@empty <tr><td colspan="6">No drafts found.</td></tr> @endforelse
</tbody></table></div></div></div>
@endsection
