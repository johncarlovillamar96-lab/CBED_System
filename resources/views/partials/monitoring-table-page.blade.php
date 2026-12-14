@include('partials.monitoring-report-table', [
    'reportRows' => $consolidatedRowsPage, 'firstRow' => $consolidatedRowsPage->firstItem(),
    'tbodyId' => 'monitoring-table-rows',
])
@include('partials.monitoring-print-and-pagination')
