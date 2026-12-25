@extends('layouts.app')

@section('title', 'Portal Order')

@section('content')
@php
  $fmt = function ($n) { return rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.') ?: '0'; };
  $canReceive = auth()->user()->can('po-receive');
@endphp
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-6">
          <h1>PO {{ $portalOrder->po_number ?: '#' . $portalOrder->portal_po_id }}
            @include('portal-orders.status-badge', ['status' => $statusKey])
          </h1>
        </div>
        <div class="col-sm-6">
          <ol class="breadcrumb float-sm-right">
            <li class="breadcrumb-item"><a href="{{ route('portal-orders.index') }}">Portal Orders</a></li>
            <li class="breadcrumb-item active">Details</li>
          </ol>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="container-fluid">
      @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
      @endif
      @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
      @endif
      @if($statusKey === 'cancelled')
        <div class="alert alert-danger">This order is cancelled in the portal. Entries stay visible but no new entries can be recorded.</div>
      @elseif($statusKey === 'voided')
        <div class="alert alert-secondary"><strong>Voided purchase order (archived).</strong> Voided {{ optional($portalOrder->voided_at)->format('d/M/Y H:i') }} by {{ $portalOrder->voided_by_name ?: 'portal admin' }}. Reason: {{ $portalOrder->void_reason }}. History is read-only; completed stock movements were kept.</div>
      @elseif($statusKey === 'fully_covered')
        <div class="alert alert-info">Fully covered (stock issued). The vendor balance stays open; a later vendor delivery is recorded normally.</div>
      @elseif($statusKey === 'legacy_flow')
        <div class="alert alert-info">Completed under the old dispatch flow. No delivery entries exist for this order and none can be added.</div>
      @endif

      {{-- Header card --}}
      <div class="card">
        <div class="card-body">
          <div class="row">
            <div class="col-md-5">
              <dl class="row mb-0">
                <dt class="col-sm-4">Project</dt><dd class="col-sm-8">{{ $portalOrder->project_name ?: '-' }}</dd>
                <dt class="col-sm-4">Supplier</dt><dd class="col-sm-8">{{ $portalOrder->supplier_name ?: '-' }}</dd>
                <dt class="col-sm-4">Required by</dt><dd class="col-sm-8">{{ optional($portalOrder->required_date)->format('d/M/Y') ?: '-' }}</dd>
              </dl>
            </div>
            <div class="col-md-4">
              @if($statusKey !== 'legacy_flow')
                <strong>PO coverage: {{ $fmt($percent) }}%</strong>
                <div class="progress mt-1" style="height:20px"><div class="progress-bar bg-success" style="width: {{ $percent }}%">{{ $fmt($percent) }}%</div></div>
              @endif
            </div>
            <div class="col-md-3 text-md-right mt-2 mt-md-0">
              @if($canReceive && $statusKey !== 'voided')
                <form method="POST" action="{{ route('portal-orders.resync', $portalOrder) }}" class="d-inline">@csrf
                  <button class="btn btn-default btn-sm"><i class="fa fa-sync"></i> Resync to portal</button>
                </form>
              @endif
            </div>
          </div>

          @if($canReceive && $canEnter)
            <hr>
            <a href="{{ route('portal-orders.record', [$portalOrder, 'store_receipt']) }}" class="btn btn-primary"><i class="fa fa-warehouse"></i> Record receipt at store</a>
            <a href="{{ route('portal-orders.record', [$portalOrder, 'direct_to_site']) }}" class="btn btn-info"><i class="fa fa-truck"></i> Record direct to site</a>
            <a href="{{ route('portal-orders.record', [$portalOrder, 'from_stock']) }}" class="btn btn-secondary"><i class="fa fa-boxes"></i> Supply from stock</a>
          @endif
        </div>
      </div>

      {{-- Items --}}
      <div class="card">
        <div class="card-header"><h3 class="card-title">Items</h3></div>
        <div class="card-body table-responsive p-0">
          <table class="table table-sm mb-0">
            <thead>
              <tr><th>Code</th><th>Material</th><th>Unit</th><th class="text-right">Ordered</th><th class="text-right">At store</th><th class="text-right">Direct to site</th><th class="text-right">Vendor received</th><th class="text-right">Vendor due</th><th class="text-right">From stock</th><th class="text-right">To cover</th><th style="min-width:150px">Progress</th></tr>
            </thead>
            <tbody>
              @forelse($items as $i)
              <tr>
                <td>{{ $i['item_code'] }}</td>
                <td>{{ $i['material_name'] }}</td>
                <td>{{ $i['unit'] }}</td>
                <td class="text-right">{{ $fmt($i['ordered']) }}</td>
                <td class="text-right">{{ $fmt($i['at_store']) }}</td>
                <td class="text-right">{{ $fmt($i['direct_to_site']) }}</td>
                <td class="text-right">{{ $fmt($i['vendor_received']) }}</td>
                <td class="text-right">{{ $fmt($i['vendor_due']) }}</td>
                <td class="text-right">{{ $fmt($i['from_stock']) }}</td>
                <td class="text-right">{{ $fmt($i['to_cover']) }}</td>
                <td>
                  <div class="progress" style="height:14px"><div class="progress-bar {{ $i['percent'] >= 100 ? 'bg-success' : 'bg-warning' }}" style="width: {{ $i['percent'] }}%"></div></div>
                  <small>{{ $fmt($i['percent']) }}%</small>
                  @if($i['percent'] >= 100 && $i['vendor_due'] > 0)
                    <span class="badge badge-info" title="Stock completed the line; vendor balance stays open">Fully covered</span>
                  @endif
                  @if($i['over_delivered'] > 0)
                    <span class="badge badge-danger" title="More than ordered">Over by {{ $fmt($i['over_delivered']) }}</span>
                  @endif
                </td>
              </tr>
              @empty
              <tr><td colspan="11" class="text-center text-muted">No items.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>

      {{-- Delivery log --}}
      <div class="card">
        <div class="card-header"><h3 class="card-title">Delivery log</h3></div>
        <div class="card-body table-responsive p-0">
          <table class="table table-sm mb-0">
            <thead><tr><th>Date</th><th>Type</th><th>Material</th><th class="text-right">Qty</th><th>Vendor DN</th><th>Site receiver / source</th><th>Note</th><th>By</th><th></th></tr></thead>
            <tbody>
              @forelse($portalOrder->entries as $e)
              <tr class="{{ $e->voided_at ? 'text-muted' : '' }}" @if($e->voided_at) style="text-decoration: line-through" @endif>
                <td>{{ $e->entry_date->format('d/M/Y') }}</td>
                <td>{{ $e->type_label }}</td>
                <td>{{ optional($e->line)->material_name }}
                  @if($e->category || $e->brand)<div class="small text-muted">{{ implode(' · ', array_filter([$e->category, $e->brand])) }}</div>@endif
                </td>
                <td class="text-right">{{ $fmt($e->quantity) }} {{ optional($e->line)->unit }}</td>
                <td>{{ $e->vendor_dn_number }}</td>
                <td>
                  {{ $e->site_receiver_name }}{{ $e->stockLabel() }}
                  @if($e->stock_issue_details)
                    @php $d = $e->stock_issue_details; @endphp
                    <div class="small" style="text-decoration:none"><strong>Supplied from Store stock</strong><br>
                      Row #{{ $d['source_stock_item_id'] ?? '' }} · DN {{ $d['original_dn'] ?? '-' }} · {{ $d['warehouse_location'] ?? '-' }} · {{ $d['source_scope'] ?? '' }}<br>
                      To: {{ $d['destination'] ?? '-' }} · by {{ $d['storekeeper'] ?? '-' }} · balance {{ $fmt($d['balance_before'] ?? 0) }} → {{ $fmt($d['balance_after'] ?? 0) }}
                      @if(!empty($d['reversal']))<br>Reversed {{ $d['reversal']['restored_at'] }}: {{ $fmt($d['reversal']['balance_before']) }} → {{ $fmt($d['reversal']['balance_after']) }}@endif
                    </div>
                  @endif
                  @if($e->dn_file_path)
                    <a href="{{ route('portal-orders.entries.dn', [$portalOrder, $e]) }}" style="text-decoration:none"><i class="fa fa-download"></i> DN</a>
                  @endif
                </td>
                <td>{{ $e->note }}</td>
                <td>{{ optional($e->recorder)->name }}</td>
                <td style="text-decoration:none">
                  @if($e->voided_at)
                    <span class="badge badge-secondary" style="text-decoration:none" title="{{ $e->void_reason }}">Voided: {{ \Illuminate\Support\Str::limit($e->void_reason, 40) }}</span>
                  @elseif($canReceive && $statusKey !== 'voided')
                    <button type="button" class="btn btn-outline-danger btn-xs void-btn" data-action="{{ route('portal-orders.entries.void', [$portalOrder, $e]) }}">Void</button>
                  @endif
                </td>
              </tr>
              @empty
              <tr><td colspan="9" class="text-center text-muted">Nothing recorded yet.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </section>
</div>

@if($canReceive)
{{-- Void modal --}}
<div class="modal fade" id="voidModal" tabindex="-1" role="dialog" aria-hidden="true">
  <div class="modal-dialog" role="document">
    <form method="POST" id="void-form" action="" class="modal-content">
      @csrf
      <div class="modal-header">
        <h5 class="modal-title">Void entry</h5>
        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
      </div>
      <div class="modal-body">
        <p class="text-muted">The entry stays in the log marked as voided. Stock moved by it is reversed.</p>
        <div class="form-group">
          <label>Reason (required)</label>
          <textarea name="void_reason" rows="3" class="form-control" maxlength="1000" required></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
        <button class="btn btn-danger">Void entry</button>
      </div>
    </form>
  </div>
</div>

@push('scripts')
<script>
  (function () {
    $('.void-btn').on('click', function () { $('#void-form').attr('action', $(this).data('action')); $('#voidModal').modal('show'); });
  })();
</script>
@endpush
@endif
@endsection
