<aside id="sidebar-left" class="sidebar-left">
  <div class="sidebar-header">
    <div class="sidebar-title d-flex justify-content-between">
      <a href="{{ route('dashboard') }}" class="logo">
        <img src="{{ asset('assets/img/billtrix-logo-1.png') }}" class="sidebar-logo" alt="BillTrix" />
      </a>
      <div class="d-md-none toggle-sidebar-left col-1" data-toggle-class="sidebar-left-opened" data-target="html" data-fire-event="sidebar-left-opened">
        <i class="fas fa-times"></i>
      </div>
    </div>
    <div class="sidebar-toggle d-none d-md-block" data-toggle-class="sidebar-left-collapsed" data-target="html" data-fire-event="sidebar-left-toggle">
      <i class="fas fa-bars"></i>
    </div>
  </div>

  <div class="nano"><div class="nano-content">
    <nav id="menu" class="nav-main" role="navigation">
      <ul class="nav nav-main">

        <li class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
          <a class="nav-link" href="{{ route('dashboard') }}"><i class="fa fa-tachometer-alt"></i><span>Dashboard</span></a>
        </li>

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- SYSTEM — Users, Roles, Permissions                       --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['user_roles.index','users.index','activity_logs.index']) || auth()->user()->hasRole('superadmin'))
        <li class="nav-parent {{ request()->routeIs('roles.*','permissions.*','users.*','activity_logs.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-user-shield"></i><span>System</span></a>
          <ul class="nav nav-children">
            @can('user_roles.index')<li class="{{ request()->routeIs('roles.*','permissions.*')?'active':'' }}"><a class="nav-link" href="{{ route('roles.index') }}">Roles &amp; Permissions</a></li>@endcan
            @can('users.index')<li class="{{ request()->routeIs('users.*')?'active':'' }}"><a class="nav-link" href="{{ route('users.index') }}">Users</a></li>@endcan
            @if(auth()->user()->hasRole('superadmin') || auth()->user()->can('activity_logs.index'))<li class="{{ request()->routeIs('activity_logs.*')?'active':'' }}"><a class="nav-link" href="{{ route('activity_logs.index') }}">Activity Log</a></li>@endif
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- ACCOUNTS — Chart of Accounts, Sub Heads, Tax              --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['coa.index','shoa.index','tax_masters.index']))
        <li class="nav-parent {{ request()->routeIs('coa.*','shoa.*','account-mappings.*','tax-masters.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-book"></i><span>Accounts</span></a>
          <ul class="nav nav-children">
            @can('coa.index')<li class="{{ request()->routeIs('coa.*','account-mappings.*')?'active':'' }}"><a class="nav-link" href="{{ route('coa.index') }}">Chart of Accounts</a></li>@endcan
            @can('shoa.index')<li class="{{ request()->routeIs('shoa.*')?'active':'' }}"><a class="nav-link" href="{{ route('shoa.index') }}">Sub Heads</a></li>@endcan
            @can('tax_masters.index')<li class="{{ request()->routeIs('tax-masters.*')?'active':'' }}"><a class="nav-link" href="{{ route('tax-masters.index') }}">Tax Master</a></li>@endcan
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- PARTIES — Customers, Vendors, Brokers, Locations          --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['customers.index','vendors.index','brokers.index','locations.index']))
        <li class="nav-parent {{ request()->routeIs('customers.*','vendors.*','brokers.*','locations.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-address-book"></i><span>Parties</span></a>
          <ul class="nav nav-children">
            @can('customers.index')<li class="{{ request()->routeIs('customers.*')?'active':'' }}"><a class="nav-link" href="{{ route('customers.index') }}">Customers</a></li>@endcan
            @can('vendors.index')<li class="{{ request()->routeIs('vendors.*')?'active':'' }}"><a class="nav-link" href="{{ route('vendors.index') }}">Vendors</a></li>@endcan
            @can('brokers.index')<li class="{{ request()->routeIs('brokers.*')?'active':'' }}"><a class="nav-link" href="{{ route('brokers.index') }}">Brokers</a></li>@endcan
            @can('locations.index')<li class="{{ request()->routeIs('locations.*')?'active':'' }}"><a class="nav-link" href="{{ route('locations.index') }}">Locations</a></li>@endcan
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- CATALOG — Categories, Units, Products, Service Types, SKU Rates --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['product_categories.index','measurement_units.index','products.index','service_types.index','customer_sku_rates.index']))
        <li class="nav-parent {{ request()->routeIs('product_categories.*','measurement_units.*','products.*','service_types.*','customer_sku_rates.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-layer-group"></i><span>Catalog</span></a>
          <ul class="nav nav-children">
            @can('product_categories.index')<li class="{{ request()->routeIs('product_categories.*')?'active':'' }}"><a class="nav-link" href="{{ route('product_categories.index') }}">Product Categories</a></li>@endcan
            @can('measurement_units.index')<li class="{{ request()->routeIs('measurement_units.*')?'active':'' }}"><a class="nav-link" href="{{ route('measurement_units.index') }}">Measurement Units</a></li>@endcan
            @can('products.index')<li class="{{ request()->routeIs('products.*')?'active':'' }}"><a class="nav-link" href="{{ route('products.index') }}">Products</a></li>@endcan
            @can('service_types.index')<li class="{{ request()->routeIs('service_types.*')?'active':'' }}"><a class="nav-link" href="{{ route('service_types.index') }}">Service Types</a></li>@endcan
            @can('customer_sku_rates.index')<li class="{{ request()->routeIs('customer_sku_rates.*')?'active':'' }}"><a class="nav-link" href="{{ route('customer_sku_rates.index') }}">Customer SKU Rates</a></li>@endcan
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- TERMS & CONDITIONS — standalone                            --}}
        {{-- ═══════════════════════════════════════════════════════ --}}

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- PURCHASE — PO, Objections, Challans, Receiving, Return     --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['terms_and_conditions.index','purchase_orders.index','challans.index','purchase_receivings.index','purchase_returns.index','qc_inspections.index','mill_bills.index']))
        <li class="nav-parent {{ request()->routeIs('purchase_orders.*','purchase_order_objections.*','challans.*','purchase_receivings.*','purchase_returns.*','qc_inspections.*','reprocess.*','mill_bills.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-shopping-cart"></i><span>Purchase</span></a>
          <ul class="nav nav-children">   
            @can('terms_and_conditions.index')<li class="{{ request()->routeIs('terms_and_conditions.*')?'active':'' }}"><a class="nav-link" href="{{ route('terms_and_conditions.index') }}">Terms &amp; Conditions</a></li>@endcan
            @can('purchase_orders.index')<li class="{{ request()->routeIs('purchase_orders.*')?'active':'' }}"><a class="nav-link" href="{{ route('purchase_orders.index') }}">Purchase Orders</a></li>@endcan
            @can('purchase_orders.index')<li class="{{ request()->routeIs('purchase_order_objections.*')?'active':'' }}"><a class="nav-link" href="{{ route('purchase_order_objections.index') }}">Objections</a></li>@endcan
            @can('challans.index')<li class="{{ request()->routeIs('challans.index','challans.show','challans.create')?'active':'' }}"><a class="nav-link" href="{{ route('challans.index') }}">Challans</a></li>@endcan
            @can('challans.index')
              @php($__inspect = \App\Models\Challan::awaitingInspection()->forCategoryIncharge(auth()->user())->count())
              <li class="{{ request()->routeIs('challans.pending','challans.review*')?'active':'' }}"><a class="nav-link" href="{{ route('challans.pending') }}">Inspection Queue @if($__inspect)<span class="badge bg-danger ms-1">{{ $__inspect }}</span>@endif</a></li>
            @endcan
            @can('purchase_receivings.index')<li class="{{ request()->routeIs('purchase_receivings.*')?'active':'' }}"><a class="nav-link" href="{{ route('purchase_receivings.index') }}">Receivings (GRN)</a></li>@endcan
            @can('mill_bills.index')<li class="{{ request()->routeIs('mill_bills.*')?'active':'' }}"><a class="nav-link" href="{{ route('mill_bills.index') }}">Mill Bills</a></li>@endcan
            @can('qc_inspections.index')
              @php($__qc = \App\Models\PurchaseReceiving::where('status', 'Approved')->whereIn('qc_status', ['Pending', 'InProgress'])->count())
              <li class="{{ request()->routeIs('qc_inspections.*')?'active':'' }}"><a class="nav-link" href="{{ route('qc_inspections.index') }}">QC (Processed Fabric) @if($__qc)<span class="badge bg-warning text-dark ms-1">{{ $__qc }}</span>@endif</a></li>
            @endcan
            @can('purchase_orders.index')<li class="{{ request()->routeIs('reprocess.*')?'active':'' }}"><a class="nav-link" href="{{ route('reprocess.index') }}">Reprocess</a></li>@endcan
            @can('purchase_returns.index')<li class="{{ request()->routeIs('purchase_returns.*')?'active':'' }}"><a class="nav-link" href="{{ route('purchase_returns.index') }}">Returns</a></li>@endcan
          </ul>
        </li>
        @endif

        
        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- PRODUCTION — Yarn Issue, Stock Movement, Processing        --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['opening_stock.index','issuances.index','stock_movements.index','processing_issues.index','production_orders.index','production_masters.index','cutting_programs.index']))
        <li class="nav-parent {{ request()->routeIs('opening_stock.*','issuances.*','stock_movements.*','processing_issues.*','production.*','job_production.*','production_expenses.*','production_masters.*','cutting_programs.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-industry"></i><span>Production</span></a>
          <ul class="nav nav-children">
            @can('production_orders.index')<li class="{{ request()->routeIs('job_production.ongoing')?'active':'' }}"><a class="nav-link" href="{{ route('job_production.ongoing') }}">Ongoing Production</a></li>@endcan
            @can('production_orders.index')<li class="{{ request()->routeIs('job_production.*') && !request()->routeIs('job_production.ongoing')?'active':'' }}"><a class="nav-link" href="{{ route('job_production.index') }}">Production Orders</a></li>@endcan
            @can('production_orders.index')<li class="{{ request()->routeIs('production_expenses.*')?'active':'' }}"><a class="nav-link" href="{{ route('production_expenses.index') }}">Production Expenses</a></li>@endcan
            @can('cutting_programs.index')<li class="{{ request()->routeIs('cutting_programs.*')?'active':'' }}"><a class="nav-link" href="{{ route('cutting_programs.index') }}">Cutting Program</a></li>@endcan
            @can('production_masters.index')<li class="{{ request()->routeIs('production_masters.*')?'active':'' }}"><a class="nav-link" href="{{ route('production_masters.index') }}">Production Masters</a></li>@endcan
            @can('opening_stock.index')<li class="{{ request()->routeIs('opening_stock.*')?'active':'' }}"><a class="nav-link" href="{{ route('opening_stock.index') }}">Opening Stock</a></li>@endcan
            @can('issuances.index')<li class="{{ request()->routeIs('issuances.*')?'active':'' }}"><a class="nav-link" href="{{ route('issuances.index') }}">Issuance</a></li>@endcan
            @can('stock_movements.index')<li class="{{ request()->routeIs('stock_movements.*') && !request()->routeIs('stock_movements.gate') ?'active':'' }}"><a class="nav-link" href="{{ route('stock_movements.index') }}">Stock Movement</a></li>@endcan
            @can('stock_movements.gate')<li class="{{ request()->routeIs('stock_movements.gate')?'active':'' }}"><a class="nav-link" href="{{ route('stock_movements.gate') }}">Gate Out</a></li>@endcan
            @if(\App\Services\ProductionService::oldFlowActive() || request()->routeIs('production.*'))
            @can('production_orders.index')<li class="{{ request()->routeIs('production.*') && !request()->routeIs('production.bom*') ?'active':'' }}"><a class="nav-link" href="{{ route('production.index') }}">Cutting &amp; Packing (old flow)</a></li>@endcan
            @can('production_orders.index')<li class="{{ request()->routeIs('production.bom*')?'active':'' }}"><a class="nav-link" href="{{ route('production.bom') }}">Packaging List (BOM, old flow)</a></li>@endcan
            @endif
            {{-- Processing Issue replaced by Issuance → Greige for Processing (issued at the mill by lot #) --}}
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- SALES — Forecasting + Jobs                                 --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['jobs.index','sale_orders.index','customer_invoices.index','customer_receipts.index','customer_returns.index']))
        <li class="nav-parent {{ request()->routeIs('jobs.*','sale_orders.*','customer_invoices.*','customer_receipts.*','customer_returns.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-chart-line"></i><span>Sales</span></a>
          <ul class="nav nav-children">
            @can('jobs.index')<li class="{{ request()->routeIs('jobs.*')?'active':'' }}"><a class="nav-link" href="{{ route('jobs.index') }}">Customer PO</a></li>@endcan
            @can('sale_orders.index')<li class="{{ request()->routeIs('sale_orders.*')?'active':'' }}"><a class="nav-link" href="{{ route('sale_orders.index') }}">Sale Orders (Yarn / Greige)</a></li>@endcan
            @can('customer_invoices.create')<li class="{{ request()->routeIs('customer_invoices.sale')?'active':'' }}"><a class="nav-link" href="{{ route('customer_invoices.sale') }}">Sale Invoice</a></li>@endcan
            @can('customer_invoices.index')<li class="{{ request()->routeIs('customer_invoices.*') && !request()->routeIs('customer_invoices.sale') ?'active':'' }}"><a class="nav-link" href="{{ route('customer_invoices.index') }}">Customer Invoices</a></li>@endcan
            @can('customer_receipts.index')<li class="{{ request()->routeIs('customer_receipts.*')?'active':'' }}"><a class="nav-link" href="{{ route('customer_receipts.index') }}">Customer Receipts</a></li>@endcan
            @can('customer_returns.index')<li class="{{ request()->routeIs('customer_returns.*')?'active':'' }}"><a class="nav-link" href="{{ route('customer_returns.index') }}">Returns &amp; Credit Notes</a></li>@endcan
            {{-- Forecasting hidden for now --}}
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- FINANCE — PDC + Vouchers                                   --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['vouchers.index','pdcs.index','reports.processing','reports.accounts','coa.index']))
        <li class="nav-parent {{ request()->routeIs('vouchers.*','pdcs.*','statements.*','accounts.dashboard','bank_statements.*','wht_notes.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-money-check-alt"></i><span>Finance</span></a>
          <ul class="nav nav-children">
            @if(\App\Http\Controllers\ReportController::allowed('accounts'))<li class="{{ request()->routeIs('accounts.dashboard')?'active':'' }}"><a class="nav-link" href="{{ route('accounts.dashboard') }}">Accounts Dashboard</a></li>@endif
            @can('pdcs.index')<li class="{{ request()->routeIs('pdcs.*')?'active':'' }}"><a class="nav-link" href="{{ route('pdcs.index') }}">PDC Cheques</a></li>@endcan
            @can('vouchers.index')<li class="{{ request()->routeIs('wht_notes.*')?'active':'' }}"><a class="nav-link" href="{{ route('wht_notes.index') }}">WHT Credit Notes</a></li>@endcan
            @can('vouchers.create')<li class="{{ request()->routeIs('bank_statements.*')?'active':'' }}"><a class="nav-link" href="{{ route('bank_statements.index') }}">Bank Statement Import</a></li>@endcan
            @can('reports.processing')<li class="{{ request()->routeIs('statements.*')?'active':'' }}"><a class="nav-link" href="{{ route('statements.index') }}">Party Statements</a></li>@endcan
            @if(\App\Http\Controllers\ReportController::allowed('accounts'))<li class="{{ request()->is('reports/accounts/*')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}#accounts">Accounting Reports</a></li>@endif
            @can('vouchers.index')
              @foreach(['receipt'=>'Receipt Vouchers','payment'=>'Payment Vouchers','journal'=>'Journal Vouchers','contra'=>'Contra Vouchers','system'=>'System Vouchers'] as $t=>$l)
              <li class="{{ request()->is("vouchers/{$t}*")?'active':'' }}"><a class="nav-link" href="{{ route('vouchers.index',$t) }}">{{ $l }}</a></li>
              @endforeach
            @endcan
          </ul>
        </li>
        @endif

        {{-- ═══════════════════════════════════════════════════════ --}}
        {{-- REPORTS — Yarn, Greige, Packaging Material                  --}}
        {{-- ═══════════════════════════════════════════════════════ --}}
        @if(auth()->user()->canAny(['reports.yarn','reports.greige','reports.packaging','reports.processing','reports.accounts']) || \App\Http\Controllers\ReportController::allowed('accounts'))
        <li class="nav-parent {{ request()->routeIs('reports.*') ? 'nav-expanded active' : '' }}">
          <a class="nav-link" href="#"><i class="fa fa-chart-bar"></i><span>Reports</span></a>
          <ul class="nav nav-children">
            <li class="{{ request()->routeIs('reports.index')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}">All Reports</a></li>
            @can('reports.yarn')<li class="{{ request()->is('reports/yarn/*')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}#yarn">Yarn</a></li>@endcan
            @can('reports.greige')<li class="{{ request()->is('reports/greige/*')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}#greige">Greige Fabric</a></li>@endcan
            @can('reports.packaging')<li class="{{ request()->is('reports/packaging/*')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}#packaging">Packaging Material</a></li>@endcan
            @can('reports.processing')<li class="{{ request()->is('reports/processing/*')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}#processing">Processing &amp; Costing</a></li>@endcan
            @if(\App\Http\Controllers\ReportController::allowed('accounts'))<li class="{{ request()->is('reports/accounts/*')?'active':'' }}"><a class="nav-link" href="{{ route('reports.index') }}#accounts">Accounting</a></li>@endif
          </ul>
        </li>
        @endif

      </ul>
    </nav>
  </div></div>
</aside>