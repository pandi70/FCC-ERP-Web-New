@extends('layouts.app', ['title' => 'App Engg & Contracts'])

@section('content')
    <div class="welcome-banner">
        <div>
            <h2 class="wb-title">Contract Review - Order Entry</h2>
            <p class="wb-sub">Quote customer &rarr; quote register &rarr; order acknowledgement (work order) &rarr; contract review &rarr; CR complete &rarr; approval</p>
        </div>
        <div class="toolbar">
            @can('sales.quotes.create')
                <a href="{{ route('sales.quotes.create') }}" class="btn btn-primary btn-sm"><i class="fa-solid fa-plus"></i> New quote</a>
            @endcan
            @can('sales.oa.create')
                <a href="{{ route('sales.oa.create') }}" class="btn btn-outline btn-sm"><i class="fa-solid fa-plus"></i> New order acknowledgement</a>
            @endcan
        </div>
    </div>

    <div class="stats-row">
        @foreach ([
            ['drafts', 'Draft quotes', 'fa-file-pen', 'dsc-blue', 'sales.quotes.index', 'sales.quotes.view', ['show' => 'draft']],
            ['cr_not_started', 'Orders waiting for CR', 'fa-hourglass-half', 'dsc-orange', 'sales.croe.index', 'sales.croe.view', ['mode' => 'new']],
            ['cr_draft', 'Contract reviews in draft', 'fa-file-contract', 'dsc-purple', 'sales.croe.index', 'sales.croe.view', ['mode' => 'modify']],
            ['cr_pending', 'Awaiting approval', 'fa-stamp', 'dsc-green', 'sales.croe.approvals', 'sales.croe.approve', []],
        ] as [$key, $label, $icon, $color, $route, $permission, $params])
            @can($permission)
                <div class="dash-stat-card {{ $color }}">
                    <div>
                        <div class="dsc-num">{{ $counts[$key] }}</div>
                        <div class="dsc-label">{{ $label }}</div>
                        <a href="{{ route($route, $params) }}" class="dsc-link">Open <i class="fa-solid fa-arrow-right"></i></a>
                    </div>
                    <div class="dsc-icon"><i class="fa-solid {{ $icon }}"></i></div>
                </div>
            @endcan
        @endforeach
    </div>

    @if ($counts['overdue'] > 0)
        <div class="alert alert-danger"><i class="fa-solid fa-clock"></i> {{ $counts['overdue'] }} quote(s) are past their due date for submission.</div>
    @endif

    <div class="card">
        <div class="card-header"><h2><i class="fa-solid fa-sitemap"></i>Contract Review - Order Entry (CR Rev 4.4)</h2></div>
        <div class="card-body">
            <div class="form-grid" style="grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px">
                @foreach ([
                    ['Master', [['Quote Master (lookup lists)', 'core.lookups.index', 'core.lookups.manage']]],
                    ['Pre-order', [['Quote Customer', 'sales.quote-customers.index', 'sales.quote-customers.view'], ['Quote Register', 'sales.quotes.index', 'sales.quotes.view'], ['Customer Master', 'core.customers.index', 'core.customers.view']]],
                    ['Project management', [['Work Orders', 'sales.work-orders.index', 'sales.work-orders.view'], ['Order Acknowledgement', 'sales.oa.index', 'sales.oa.view'],['Contract Review', 'sales.croe.index', 'sales.croe.view'], ['CR Approval', 'sales.croe.approvals', 'sales.croe.approve']]],
                ] as [$group, $links])
                    <div class="qa-item" style="align-items:stretch;text-align:left;cursor:default">
                        <strong style="color:var(--primary)">{{ $group }}</strong>
                        @foreach ($links as [$label, $route, $permission])
                            @can($permission)
                                <a href="{{ route($route) }}"><i class="fa-solid fa-chevron-right" style="font-size:.65rem"></i> {{ $label }}</a>
                            @else
                                <span class="muted"><i class="fa-solid fa-lock" style="font-size:.65rem"></i> {{ $label }}</span>
                            @endcan
                        @endforeach
                    </div>
                @endforeach
            </div>
            <p class="muted" style="margin-top:12px">Document approval status, trading order monitoring and reports remain on the desktop ERP for now.</p>
        </div>
    </div>
@endsection
