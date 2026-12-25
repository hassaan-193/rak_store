@extends('layouts.app')

@php
  $titles = ['store_receipt' => 'Record receipt at store', 'direct_to_site' => 'Record direct to site', 'from_stock' => 'Supply from stock'];
  $fmt = function ($n) { return rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.') ?: '0'; };
  $fromStock = $type === 'from_stock';
  $step = $type === 'direct_to_site' ? '0.001' : '0.01';
  $poLabel = 'PO ' . ($portalOrder->po_number ?: '#' . $portalOrder->portal_po_id);
@endphp

@section('title', $titles[$type])

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <div class="row mb-2">
        <div class="col-sm-6">
          <h1>{{ $titles[$type] }}</h1>
          <small class="text-muted">{{ $poLabel }} · {{ $portalOrder->project_name ?: '-' }} · {{ $portalOrder->supplier_name ?: '-' }}</small>
        </div>
        <div class="col-sm-6">
          <ol class="breadcrumb float-sm-right">
            <li class="breadcrumb-item"><a href="{{ route('portal-orders.index') }}">Portal Orders</a></li>
            <li class="breadcrumb-item"><a href="{{ route('portal-orders.show', $portalOrder) }}">{{ $poLabel }}</a></li>
            <li class="breadcrumb-item active">{{ $titles[$type] }}</li>
          </ol>
        </div>
      </div>
    </div>
  </section>

  <section class="content">
    <div class="container-fluid">
      @if($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
      @endif

      <form method="POST" action="{{ route('portal-orders.record.store', [$portalOrder, $type]) }}" enctype="multipart/form-data" id="record-form">
        @csrf
        <input type="hidden" name="submission_uuid" value="{{ old('submission_uuid', (string) \Illuminate\Support\Str::uuid()) }}">

        <div class="card">
          <div class="card-body">
            <div class="form-row">
              <div class="form-group col-md-3">
                <label>Date</label>
                <input type="date" name="entry_date" max="{{ now()->toDateString() }}" class="form-control" required value="{{ old('entry_date', now()->toDateString()) }}">
              </div>
              @if(!$fromStock)
                <div class="form-group col-md-3">
                  <label>Vendor DN number</label>
                  <input type="text" name="vendor_dn_number" class="form-control" maxlength="100" required value="{{ old('vendor_dn_number') }}">
                </div>
              @endif
              @if($type === 'store_receipt')
                <div class="form-group col-md-3">
                  <label>Warehouse location</label>
                  <input type="text" name="store_location" class="form-control" maxlength="255" required value="{{ old('store_location') }}">
                </div>
                <div class="form-group col-md-3">
                  <label>Stock destination</label>
                  <select name="stock_scope" class="form-control">
                    <option value="general">General stock</option>
                    @if($portalOrder->project_id)<option value="project" {{ old('stock_scope') === 'project' ? 'selected' : '' }}>Project: {{ $portalOrder->project_name }}</option>@endif
                  </select>
                </div>
              @elseif($type === 'direct_to_site')
                <div class="form-group col-md-3">
                  <label>Site receiver name</label>
                  <input type="text" name="site_receiver_name" class="form-control" maxlength="255" required value="{{ old('site_receiver_name') }}">
                </div>
                <div class="form-group col-md-3">
                  <label>Signed DN <small class="text-muted">(jpg, png, pdf, max 5 MB)</small></label>
                  <input type="file" name="dn_file" class="form-control-file" required accept=".pdf,.jpg,.jpeg,.png">
                </div>
              @else
                <div class="form-group col-md-4">
                  <label>Stock destination <small class="text-muted">(where the stock goes)</small></label>
                  <input type="text" name="issue_destination" class="form-control" maxlength="255" required value="{{ old('issue_destination', $portalOrder->project_name) }}">
                </div>
              @endif
              <div class="form-group col-12 mb-0">
                <label>Note</label>
                <input type="text" name="note" class="form-control" maxlength="1000" value="{{ old('note') }}">
              </div>
            </div>
          </div>
        </div>

        <div class="card">
          <div class="card-header"><h3 class="card-title">Items <small class="text-muted ml-2">Fill only the items you are recording; blank rows are skipped.</small></h3></div>
          <div class="card-body table-responsive p-0">
            <table class="table table-sm table-hover mb-0">
              <thead>
                <tr>
                  <th>Code</th><th>Material</th><th>Unit</th><th class="text-right">Ordered</th>
                  <th class="text-right">{{ $fromStock ? 'To cover' : 'Vendor due' }}</th>
                  @if($fromStock)<th style="min-width:280px">Take from stock row</th>@endif
                  <th style="min-width:150px">Category</th>
                  <th style="min-width:150px">Brand</th>
                  <th style="width:150px">Quantity</th>
                </tr>
              </thead>
              <tbody>
                @forelse($items as $i)
                  @php
                    $id = $i['line_id'];
                    $open = $fromStock ? $i['to_cover'] : $i['vendor_due'];
                    $stock = $fromStock ? ($stockByLine[$id] ?? collect()) : null;
                    $disabled = $open <= 0 || ($fromStock && $stock->isEmpty());
                  @endphp
                  <tr class="{{ $disabled ? 'text-muted' : '' }}">
                    <td class="align-middle">{{ $i['item_code'] }}</td>
                    <td class="align-middle">{{ $i['material_name'] }}</td>
                    <td class="align-middle">{{ $i['unit'] }}</td>
                    <td class="align-middle text-right">{{ $fmt($i['ordered']) }}</td>
                    <td class="align-middle text-right">{{ $fmt($open) }}</td>
                    @if($fromStock)
                      <td>
                        @if($stock->isEmpty())
                          <small class="text-muted">No eligible stock for this item.</small>
                        @else
                          <select name="source_stock_item_id[{{ $id }}]" class="form-control form-control-sm stock-select" {{ $disabled ? 'disabled' : '' }}>
                            <option value="">-- choose --</option>
                            @foreach($stock as $s)
                              <option value="{{ $s->id }}" data-qty="{{ (float) $s->quantity }}" data-category="{{ $s->category }}" data-brand="{{ $s->brand }}" {{ (string) old("source_stock_item_id.$id") === (string) $s->id ? 'selected' : '' }}>
                                #{{ $s->id }} | DN {{ optional($s->incomingMaterial)->dn_number ?: '-' }} | {{ optional($s->incomingMaterial)->store_location ?: '-' }} | {{ optional(optional($s->incomingMaterial)->project)->name ?: 'General' }} | {{ $fmt($s->quantity) }} {{ $s->unit }} available
                              </option>
                            @endforeach
                          </select>
                        @endif
                      </td>
                    @endif
                    <td><input type="text" name="category[{{ $id }}]" class="form-control form-control-sm category-input" maxlength="255" value="{{ old("category.$id") }}" {{ $disabled ? 'disabled' : '' }}></td>
                    <td><input type="text" name="brand[{{ $id }}]" class="form-control form-control-sm brand-input" maxlength="255" value="{{ old("brand.$id") }}" {{ $disabled ? 'disabled' : '' }}></td>
                    <td>
                      <input type="number" name="quantity[{{ $id }}]" step="{{ $step }}" min="{{ $step }}" max="{{ (float) $open }}" data-open="{{ (float) $open }}" class="form-control form-control-sm qty-input" value="{{ old("quantity.$id") }}" {{ $disabled ? 'disabled' : '' }}>
                    </td>
                  </tr>
                @empty
                  <tr><td colspan="9" class="text-center text-muted">No items.</td></tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <div class="card-footer text-right">
            <a href="{{ route('portal-orders.show', $portalOrder) }}" class="btn btn-default">Cancel</a>
            <button class="btn btn-primary">Save entries</button>
          </div>
        </div>
      </form>
    </div>
  </section>
</div>

@push('scripts')
<script>
  (function () {
    // Browser-side limits only; the server enforces them too.
    function sync($row) {
      var $q = $row.find('.qty-input');
      var $s = $row.find('.stock-select');
      $row.find('.category-input, .brand-input').prop('required', $q.val() !== '');
      if (!$s.length) { return; }
      var avail = parseFloat($s.find('option:selected').data('qty'));
      $q.attr('max', Math.min(parseFloat($q.data('open')), isNaN(avail) ? Infinity : avail));
      $s.prop('required', $q.val() !== '');
    }
    // Choosing a stock row fills in its category and brand (still editable).
    $('#record-form').on('change', '.stock-select', function () {
      var $o = $(this).find('option:selected'), $row = $(this).closest('tr');
      $row.find('.category-input').val($o.data('category') || '');
      $row.find('.brand-input').val($o.data('brand') || '');
    });

    $('#record-form tbody tr').each(function () { sync($(this)); })
      .on('input change', '.qty-input, .stock-select', function () { sync($(this).closest('tr')); });

    // Enter moves to the next quantity box instead of submitting half-filled.
    $('#record-form').on('keydown', '.qty-input', function (e) {
      if (e.key !== 'Enter') { return; }
      e.preventDefault();
      var $all = $('.qty-input:enabled');
      $all.eq($all.index(this) + 1).focus();
    });
  })();
</script>
@endpush
@endsection
