@extends('layouts.app')
@section('title', 'Add Tools')

@section('content')
<div class="content-wrapper">
  <section class="content-header">
    <div class="container-fluid">
      <h1>Available Tools & Assignments</h1>
    </div>
  </section>

  <section class="content">
    <div class="container-fluid">
      <div class="card">
        <div class="card-body">
            @php
                $groups = [
                    'inStock' => ['Available', $tools->filter(fn ($t) => $t['available_quantity'] > 0)],
                    'noStock' => ['Zero Quantity', $tools->filter(fn ($t) => $t['available_quantity'] <= 0)],
                ];
                // What each worker is still holding (fully returned assignments have quantity 0).
                $holdings = $tools->flatMap(fn ($t) => collect($t['assignments'])
                        ->filter(fn ($a) => $a->quantity_issued > 0)
                        ->map(fn ($a) => ['worker' => strtoupper(trim($a->worker_name)), 'project' => $a->project_name, 'qty' => $a->quantity_issued, 'tool' => $t]))
                    ->sortBy('worker')->values();
                $workers = $holdings->pluck('worker')->unique();
            @endphp
            <ul class="nav nav-tabs mb-3" role="tablist">
                @foreach($groups as $key => [$label, $rows])
                    <li class="nav-item">
                        <a class="nav-link {{ $loop->first ? 'active' : '' }}" data-toggle="tab" href="#{{ $key }}" role="tab">
                            {{ $label }} <span class="badge badge-secondary">{{ $rows->count() }}</span>
                        </a>
                    </li>
                @endforeach
                <li class="nav-item">
                    <a class="nav-link" data-toggle="tab" href="#byWorker" role="tab">
                        By Worker <span class="badge badge-secondary">{{ $workers->count() }}</span>
                    </a>
                </li>
            </ul>
            <div class="tab-content">
                @foreach($groups as $key => [$label, $rows])
                    <div class="tab-pane table-responsive {{ $loop->first ? 'show active' : '' }}" id="{{ $key }}" role="tabpanel">
                        <table class="table table-bordered tools-table" style="width:100%">
                            <thead>
                                <tr>
                                    <th>Item Name</th>
                                    <th>Category</th>
                                    <th>Item Code</th>
                                    <th>Total Quantity</th>
                                    <th>Available Quantity</th>
                                    <th>Assigned Quantity</th>
                                    <th>Assignments</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $tool)
                                <tr>
                                    <td>{{ $tool['item_name'] }}</td>
                                    <td>{{ $tool['category'] }}</td>
                                    <td>{{ $tool['item_code'] }}</td>
                                    <td>{{ $tool['total_quantity'] }}</td>
                                    <td>{{ $tool['available_quantity'] }}</td>
                                    <td>{{ $tool['assigned_quantity'] }}</td>
                                    <td>
                                        @php $held = collect($tool['assignments'])->filter(fn ($a) => $a->quantity_issued > 0); @endphp
                                        @if($held->isEmpty())
                                            <span class="text-muted">Not issued</span>
                                        @else
                                            <details>
                                                <summary>View holders ({{ $held->count() }})</summary>
                                                <table class="table table-sm table-striped holders mt-2 mb-0">
                                                    <tr><th>Worker</th><th>Project</th><th class="text-right">Qty</th></tr>
                                                    @foreach($held as $assignment)
                                                    <tr>
                                                        <td>{{ $assignment->worker_name }}</td>
                                                        <td>{{ $assignment->project_name }}</td>
                                                        <td class="text-right">{{ $assignment->quantity_issued }}</td>
                                                    </tr>
                                                    @endforeach
                                                </table>
                                            </details>
                                        @endif
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
                <div class="tab-pane" id="byWorker" role="tabpanel">
                    <div class="form-group" style="max-width:320px">
                        <label for="workerFilter">Worker</label>
                        <select id="workerFilter" class="form-control">
                            <option value="">All workers</option>
                            @foreach($workers as $worker)
                                <option value="{{ $worker }}">{{ $worker }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-bordered table-hover worker-table" style="width:100%">
                            <thead>
                                <tr>
                                    <th>Worker</th>
                                    <th>Tool</th>
                                    <th>Item Code</th>
                                    <th>Category</th>
                                    <th>Project</th>
                                    <th>Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($holdings as $holding)
                                <tr>
                                    <td>{{ $holding['worker'] }}</td>
                                    <td>{{ $holding['tool']['item_name'] }}</td>
                                    <td>{{ $holding['tool']['item_code'] }}</td>
                                    <td>{{ $holding['tool']['category'] }}</td>
                                    <td>{{ $holding['project'] }}</td>
                                    <td>{{ $holding['qty'] }}</td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
      </div>
    </div>
  </section>
</div>
@endsection


@push('styles')
  <link rel="stylesheet" href="https://cdn.datatables.net/1.10.25/css/dataTables.bootstrap4.min.css">
  <style>
    /* the theme keeps every cell on one line; let long names wrap */
    .tools-table td, .worker-table td { white-space: normal; }
    .tools-table summary { cursor: pointer; color: #a54300; white-space: nowrap; }
    .holders th { border-top: 0 !important; font-size: 13px !important; }
  </style>
@endpush

@push('scripts')
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.datatables.net/1.10.25/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.10.25/js/dataTables.bootstrap4.min.js"></script>

  <script>
    $(document).ready(function () {
      $('.tools-table').DataTable({
        paging: true,
        searching: true,
        ordering: true,
        info: true,
        lengthChange: true,
        responsive: true
      });

      var workerTable = $('.worker-table').DataTable({ pageLength: 25 });
      $('#workerFilter').on('change', function () {
        var name = $.fn.dataTable.util.escapeRegex(this.value);
        workerTable.column(0).search(name ? '^' + name + '$' : '', true, false).draw();
      });
    });
  </script>
@endpush
