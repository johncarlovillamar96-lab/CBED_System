<div id="animal-monitoring-print">
    <header class="monitoring-print-header">
        <x-carabao-header-logo :size="48" :badge="true" />
        <p>Department of Agriculture</p><p>Philippine Carabao Center at</p><p>Central Luzon State University</p><p>Science City of Muñoz, Nueva Ecija</p>
        <h1>ANIMAL MONITORING</h1>
        <div class="monitoring-print-meta"><span><b>Cooperative/Association:</b> {{ $tableCooperative ?: 'All cooperatives' }}</span><span><b>Province:</b> {{ $tableProvince ?: 'All provinces' }}</span><span><b>Municipality:</b> {{ $tableMunicipality ?: 'All municipalities' }}</span><span><b>Barangay:</b> {{ $tableBarangay ?: 'All barangays' }}</span><span><b>Date:</b> @if($tableDateStart && $tableDateEnd){{ \Carbon\Carbon::parse($tableDateStart)->format('M j, Y') }} – {{ \Carbon\Carbon::parse($tableDateEnd)->format('M j, Y') }}@elseif($tableDateStart){{ \Carbon\Carbon::parse($tableDateStart)->format('F j, Y') }}@elseif($tableDateEnd){{ \Carbon\Carbon::parse($tableDateEnd)->format('F j, Y') }}@else{{ \Carbon\Carbon::parse($gipReportingDate)->format('F j, Y') }}@endif</span></div>
    </header>
    <div class="inventory-table-scroll overflow-x-auto">
        @include('partials.monitoring-report-table', ['reportRows' => $consolidatedRows->values(), 'firstRow' => 1])
    </div>
    <footer class="monitoring-print-signatures"><div><b>Monitored By:</b><span></span><small>Name and Signature</small><strong>AI TECHNICIAN</strong><small>Position/Designation</small></div><div><b>Attested By:</b><span></span><strong>KRISTINE JOY C. CUIZON</strong><small>Name and Signature</small><strong>DATA CUSTODIAN / MONITORING OFFICER</strong><small>Position/Designation</small></div><div><b>Noted By:</b><span></span><strong>REBECCA RUBY G. GABRIEL</strong><small>Name and Signature</small><strong>CBED COORDINATOR</strong><small>Position/Designation</small></div></footer>
</div>
<div id="monitoring-table-pagination" class="print:hidden" tabindex="-1">
    @include('partials.server-table-pagination', [
        'paginator' => $consolidatedRowsPage,
        'sizeParam' => 'table_per_page',
        'filterParams' => request()->except(['table_page', 'table_per_page', 'table_export']),
        'unfilteredTotal' => $liveAnimalTotal,
        'jumpToPage' => true,
        'inPlace' => true,
    ])
</div>
