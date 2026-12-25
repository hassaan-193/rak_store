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
            @endphp
            <ul class="nav nav-tabs mb-3" role="tablist">
                @foreach($groups as $key => [$label, $rows])
                    <li class="nav-item">
                        <a class="nav-link {{ $loop->first ? 'active' : '' }}" data-toggle="tab" href="#{{ $key }}" role="tab">
                            {{ $label }} <span class="badge badge-secondary">{{ $rows->count() }}</span>
                        </a>
                    </li>
                @endforeach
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
                                        <ul>
                                            @foreach($tool['assignments'] as $assignment)
                                            <li>
                                                <strong>Project:</strong> {{ $assignment->project_name }} |
                                                <strong>Worker:</strong> {{ $assignment->worker_name }} |
                                                <strong>Qty:</strong> {{ $assignment->quantity_issued }}
                                            </li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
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
    /* the theme keeps every cell on one line; let the assignments list wrap */
    .tools-table td { white-space: normal; }
    .tools-table td:last-child { min-width: 280px; }
    .tools-table td:last-child ul { margin: 0; padding-left: 18px; }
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
    });
  </script>
@endpush
