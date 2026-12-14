@extends('web::layouts.grids.12')

@section('title', trans('seatindy::menu.industry_planner'))
@section('page_header', trans('seatindy::menu.industry_planner'))
@section('page_description', 'Blueprints, materials, production costs and shopping lists')

@section('content')
    @if (!$hasData)
        <div class="alert alert-warning">
            The Industry database is empty. Run <code>php artisan seatindy:sync-sde</code> in the SeAT application container to import the current CCP Static Data Export.
        </div>
    @endif

    <div class="card">
        <div class="card-header"><h3 class="card-title">Add a product</h3></div>
        <div class="card-body">
            <div class="form-group">
                <label for="indy-search">Search ships, modules, rigs and other manufactured items</label>
                <input id="indy-search" class="form-control" autocomplete="off" placeholder="Start typing an item name...">
                <div id="indy-search-results" class="list-group mt-2"></div>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-striped" id="indy-order">
                    <thead><tr><th>Product</th><th style="width:120px">Runs</th><th style="width:190px">Sell price / unit (ISK)</th><th style="width:60px"></th></tr></thead>
                    <tbody><tr id="indy-empty"><td colspan="4" class="text-muted">No products added yet.</td></tr></tbody>
                </table>
            </div>

            <div class="row">
                <div class="col-md-3 form-group">
                    <label for="indy-me">Material Efficiency (ME)</label>
                    <input type="number" id="indy-me" class="form-control" min="0" max="10" value="10">
                </div>
                <div class="col-md-3 form-group">
                    <label for="indy-system">Manufacturing solar system ID</label>
                    <input type="number" id="indy-system" class="form-control" min="1" value="30000142">
                    <small class="text-muted">Jita = 30000142</small>
                </div>
                <div class="col-md-6 form-group d-flex align-items-end">
                    <button class="btn btn-primary" id="indy-calculate" @if (!$hasData) disabled @endif>Calculate materials</button>
                </div>
            </div>
            <div class="row mt-2">
                <div class="col-md-3 form-group">
                    <label for="indy-structure-me">Structure ME bonus (%)</label>
                    <input type="number" id="indy-structure-me" class="form-control" min="0" max="20" step="0.1" value="0">
                </div>
                <div class="col-md-3 form-group">
                    <label for="indy-rig-me">Manufacturing rig ME bonus (%)</label>
                    <input type="number" id="indy-rig-me" class="form-control" min="0" max="10" step="0.1" value="0">
                </div>
                <div class="col-md-3 form-group">
                    <label for="indy-job-bonus">Structure job-cost reduction (%)</label>
                    <input type="number" id="indy-job-bonus" class="form-control" min="0" max="100" step="0.1" value="0">
                </div>
                <div class="col-md-3 form-group">
                    <label for="indy-facility-tax">Facility tax (%)</label>
                    <input type="number" id="indy-facility-tax" class="form-control" min="0" max="100" step="0.1" value="0.25">
                </div>
            </div>
            <div class="row">
                <div class="col-md-3 form-group">
                    <label for="indy-scc">SCC surcharge (%)</label>
                    <input type="number" id="indy-scc" class="form-control" min="0" max="100" step="0.1" value="4">
                </div>
                <div class="col-md-3 form-group">
                    <label for="indy-alpha-tax">Alpha clone tax (%)</label>
                    <input type="number" id="indy-alpha-tax" class="form-control" min="0" max="100" step="0.1" value="0">
                </div>
                <div class="col-md-6 form-group d-flex align-items-end">
                    <div class="custom-control custom-checkbox">
                        <input type="checkbox" class="custom-control-input" id="indy-build-components" checked>
                        <label class="custom-control-label" for="indy-build-components">Build intermediate components recursively instead of buying them</label>
                    </div>
                </div>
            </div>
            <small class="text-muted">Jita IV - Moon 4 prices are used for materials and sale estimates. EIV uses CCP adjusted prices. System cost index is fetched from ESI. Enter structure bonuses and tax from your actual facility.</small>
        </div>
    </div>

    <div id="indy-results" style="display:none">
        <div class="row">
            <div class="col-md-3"><div class="small-box bg-info"><div class="inner"><h3 id="indy-material-cost">0 ISK</h3><p>Material cost estimate</p></div></div></div>
            <div class="col-md-3"><div class="small-box bg-secondary"><div class="inner"><h3 id="indy-total-cost">0 ISK</h3><p>Total cost incl. job fee</p></div></div></div>
            <div class="col-md-3"><div class="small-box bg-success"><div class="inner"><h3 id="indy-revenue">0 ISK</h3><p>Expected revenue</p></div></div></div>
            <div class="col-md-3"><div class="small-box bg-warning"><div class="inner"><h3 id="indy-profit">0 ISK</h3><p>Estimated profit</p></div></div></div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Material shopping list</h3></div>
            <div class="card-body">
                <p class="text-muted">Enter the quantities already in stock. The buy column will show the remaining amount to acquire.</p>
                <div class="table-responsive">
                    <table class="table table-striped table-sm" id="indy-materials">
                        <thead><tr><th>Material</th><th>Required</th><th>In stock</th><th>Buy</th><th>Unit price</th><th>Cost to buy</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <button class="btn btn-default" id="indy-copy">Copy shopping list</button>
                <button class="btn btn-default" id="indy-csv">Download CSV</button>
                <span class="text-muted ml-2" id="indy-price-note">Price estimates use ESI global average/adjusted prices.</span>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Manufacturing job cost breakdown</h3></div>
            <div class="card-body">
                <p id="indy-cost-summary" class="text-muted"></p>
                <div class="table-responsive">
                    <table class="table table-sm" id="indy-production">
                        <thead><tr><th>Blueprint</th><th>Product</th><th>Runs</th><th>Output</th><th>Job</th></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="card-title">Production totals</h3></div>
            <div class="card-body table-responsive">
                <table class="table table-sm" id="indy-products">
                    <thead><tr><th>Product</th><th>Blueprint</th><th>Runs</th><th>Output / run</th><th>Total output</th><th>Sale price</th><th>Revenue</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>
    <div id="indy-error" class="alert alert-danger" style="display:none"></div>
@endsection

@push('javascript')
<script>
$(function () {
    const searchUrl = @json(route('seatindy::planner.search'));
    const calculateUrl = @json(route('seatindy::planner.calculate'));
    const csrf = @json(csrf_token());
    let selected = [];
    let lastResult = null;
    let timer = null;

    const isk = value => Number(value || 0).toLocaleString(undefined, { maximumFractionDigits: 2 }) + ' ISK';
    const number = value => Number(value || 0).toLocaleString();
    const escapeHtml = value => $('<div>').text(value == null ? '' : String(value)).html();
    const showError = message => $('#indy-error').text(message).toggle(!!message);

    function renderOrder() {
        const body = $('#indy-order tbody').empty();
        if (!selected.length) {
            body.append('<tr id="indy-empty"><td colspan="4" class="text-muted">No products added yet.</td></tr>');
            return;
        }

        selected.forEach((item, index) => {
            const row = $('<tr>');
            row.append($('<td>').text(item.product_name));
            row.append($('<td>').append($('<input type="number" min="1" class="form-control form-control-sm">').val(item.runs).attr('data-runs', index)));
            row.append($('<td>').append($('<input type="number" min="0" step="any" class="form-control form-control-sm">').val(item.sell_price).attr('data-sell', index)));
            row.append($('<td>').append($('<button type="button" class="btn btn-sm btn-danger">Remove</button>').attr('data-remove', index)));
            body.append(row);
        });
    }

    $('#indy-search').on('input', function () {
        clearTimeout(timer);
        const query = $(this).val().trim();
        if (query.length < 2) {
            $('#indy-search-results').empty();
            return;
        }

        timer = setTimeout(function () {
            $.getJSON(searchUrl, { q: query }).done(function (results) {
                const list = $('#indy-search-results').empty();
                if (!results.length) {
                    list.append($('<div class="list-group-item text-muted">No matching manufacturing blueprint found.</div>'));
                    return;
                }
                results.forEach(function (item) {
                    const button = $('<button type="button" class="list-group-item list-group-item-action">')
                        .text(item.product_name + ' — ' + item.output_quantity + ' per run');
                    button.on('click', function () {
                        selected.push({
                            blueprint_type_id: Number(item.blueprint_type_id),
                            product_type_id: Number(item.product_type_id),
                            product_name: item.product_name,
                            runs: 1,
                            sell_price: 0
                        });
                        renderOrder();
                        list.empty();
                        $('#indy-search').val('');
                        showError('');
                    });
                    list.append(button);
                });
            }).fail(function () {
                showError('Blueprint search failed. Check whether the SDE database has been imported.');
            });
        }, 250);
    });

    $('#indy-order').on('change', '[data-runs]', function () {
        selected[Number($(this).attr('data-runs'))].runs = Math.max(1, Number($(this).val()) || 1);
    }).on('change', '[data-sell]', function () {
        selected[Number($(this).attr('data-sell'))].sell_price = Math.max(0, Number($(this).val()) || 0);
    }).on('click', '[data-remove]', function () {
        selected.splice(Number($(this).attr('data-remove')), 1);
        renderOrder();
    });

    $('#indy-calculate').on('click', function () {
        showError('');
        if (!selected.length) {
            showError('Add at least one product first.');
            return;
        }
        const payload = {
            me: Number($('#indy-me').val()),
            solar_system_id: Number($('#indy-system').val()),
            structure_me: Number($('#indy-structure-me').val() || 0),
            rig_me: Number($('#indy-rig-me').val() || 0),
            structure_job_bonus: Number($('#indy-job-bonus').val() || 0),
            facility_tax: Number($('#indy-facility-tax').val() || 0) / 100,
            scc_surcharge: Number($('#indy-scc').val() || 4) / 100,
            alpha_tax: Number($('#indy-alpha-tax').val() || 0) / 100,
            build_components: $('#indy-build-components').is(':checked'),
            items: selected.map(item => ({
                blueprint_type_id: item.blueprint_type_id,
                product_type_id: item.product_type_id,
                runs: item.runs,
                sell_price: item.sell_price
            }))
        };

        const button = $(this).prop('disabled', true).text('Calculating...');
        $.ajax({
            url: calculateUrl,
            method: 'POST',
            contentType: 'application/json',
            dataType: 'json',
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json' },
            data: JSON.stringify(payload)
        }).done(renderResults).fail(function (xhr) {
            const message = xhr.responseJSON?.message || 'Calculation failed. Please check the entered values.';
            showError(message);
        }).always(function () {
            button.prop('disabled', false).text('Calculate materials');
        });
    });

    function renderResults(data) {
        lastResult = data;
        $('#indy-results').show();
        $('#indy-material-cost').text(isk(data.material_cost));
        $('#indy-total-cost').text(isk(data.total_cost));
        $('#indy-revenue').text(isk(data.revenue));
        $('#indy-profit').text(isk(data.profit));

        const body = $('#indy-materials tbody').empty();
        data.materials.forEach(function (material) {
            const row = $('<tr>').attr('data-type-id', material.type_id).attr('data-required', material.quantity).attr('data-price', material.unit_price);
            row.append($('<td>').text(material.name));
            row.append($('<td>').text(number(material.quantity)));
            row.append($('<td>').append($('<input type="number" min="0" value="0" class="form-control form-control-sm indy-stock" style="width:100px">')));
            row.append($('<td class="indy-buy">').text(number(material.quantity)));
            row.append($('<td>').text(isk(material.unit_price)));
            row.append($('<td class="indy-buy-cost">').text(isk(material.cost)));
            body.append(row);
        });

        const productBody = $('#indy-products tbody').empty();
        data.products.forEach(function (product) {
            const row = $('<tr>');
            [product.name, product.blueprint_name, number(product.runs), number(product.quantity_per_run), number(product.total_quantity), isk(product.sell_price), isk(product.revenue)]
                .forEach(value => row.append($('<td>').text(value)));
            productBody.append(row);
        });

        const productionBody = $('#indy-production tbody').empty();
        (data.production || []).forEach(function (job) {
            const row = $('<tr>');
            [job.blueprint_name, job.product_name, number(job.runs), number(job.output_quantity), job.root ? 'Final product' : 'Intermediate'].forEach(value => row.append($('<td>').text(value)));
            productionBody.append(row);
        });
        $('#indy-cost-summary').text(
            'Estimated item value: ' + isk(data.estimated_item_value) +
            ' | System cost index: ' + (Number(data.system_cost_index) * 100).toFixed(2) + '%' +
            ' | Job installation costs: ' + isk(data.job_fee) +
            ' | Facility tax: ' + (Number(data.facility_tax) * 100).toFixed(2) + '%' +
            ' | SCC: ' + (Number(data.scc_surcharge) * 100).toFixed(2) + '%' +
            ' | Alpha tax: ' + (Number(data.alpha_tax) * 100).toFixed(2) + '%'
        );
        $('#indy-price-note').text('Price source: ' + data.price_source + '. Jita orders are cached briefly; job costs use ESI system index and your entered facility settings.');
    }

    $('#indy-materials').on('input', '.indy-stock', function () {
        const row = $(this).closest('tr');
        const required = Number(row.attr('data-required'));
        const stock = Math.max(0, Number($(this).val()) || 0);
        const buy = Math.max(0, required - stock);
        row.find('.indy-buy').text(number(buy));
        row.find('.indy-buy-cost').text(isk(buy * Number(row.attr('data-price'))));
    });

    $('#indy-copy').on('click', function () {
        if (!lastResult) return;
        const lines = ['Item\tQuantity to buy'];
        $('#indy-materials tbody tr').each(function () {
            lines.push($(this).children().eq(0).text() + '\t' + $(this).find('.indy-buy').text().replace(/,/g, ''));
        });
        navigator.clipboard.writeText(lines.join('\n')).then(function () {
            $('#indy-price-note').text('Shopping list copied to clipboard.');
        }).catch(function () {
            showError('Clipboard access is unavailable in this browser.');
        });
    });

    $('#indy-csv').on('click', function () {
        if (!lastResult) return;
        const rows = [['Type ID', 'Material', 'Required', 'In stock', 'To buy', 'Unit price ISK', 'Cost to buy ISK']];
        $('#indy-materials tbody tr').each(function () {
            const row = $(this);
            const stock = Math.max(0, Number(row.find('.indy-stock').val()) || 0);
            const required = Number(row.attr('data-required'));
            const price = Number(row.attr('data-price'));
            rows.push([row.attr('data-type-id'), row.children().eq(0).text(), required, stock, Math.max(0, required-stock), price, Math.max(0, required-stock)*price]);
        });
        const csv = rows.map(row => row.map(value => '"' + String(value).replace(/"/g, '""') + '"').join(',')).join('\r\n');
        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        const url = URL.createObjectURL(blob);
        const anchor = document.createElement('a');
        anchor.href = url;
        anchor.download = 'seat-industry-shopping-list.csv';
        anchor.click();
        URL.revokeObjectURL(url);
    });

    renderOrder();
});
</script>
@endpush
