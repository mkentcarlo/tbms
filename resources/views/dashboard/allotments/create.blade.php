@extends('layouts.modern')

@section('title', 'Add Allotments / Appropriations')

@section('breadcrumbs')
    <li><a href="{{ route('dashboard.index') }}">Home</a></li>
    <li><a href="{{ route('allotment.index') }}">Allotments & Appropriations</a></li>
    <li class="text-gray-500">Add</li>
@endsection

@section('page-header')
    <div class="flex items-center justify-between">
        <div>
            <h1 class="text-3xl font-bold text-gray-900">Add Allotments / Appropriations</h1>
            <p class="mt-1 text-sm text-gray-500">Select an office, then fill in the amount of each expense class</p>
        </div>
        <a href="{{ route('allotment.index') }}" class="btn-outline">
            <svg class="h-4 w-4 mr-2" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            Back to Allotments
        </a>
    </div>
@endsection

@section('content')
    <div class="card">
        <form id="frmCreateAllotment" action="{{ route('allotment.store') }}" method="post">
            @csrf

            <div class="card-body space-y-6">
                @if($errors->any())
                    <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800" role="alert">
                        <p class="font-semibold">Nothing was saved. Please fix the following:</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="year" class="form-label">Year <span class="text-red-500">*</span></label>
                        <select name="year" id="year" class="form-input" required>
                            @for($i = 2021; $i <= date('Y'); $i++)
                                <option value="{{ $i }}" {{ $i == old('year', date('Y')) ? 'selected' : '' }}>{{ $i }}</option>
                            @endfor
                        </select>
                    </div>

                    <div>
                        <label for="month" class="form-label">Month</label>
                        <select name="month" id="month" class="form-input">
                            <option value="0">-----------</option>
                            @foreach(range(1, 12) as $m)
                                <option value="{{ $m }}" {{ $m == old('month', date('n')) ? 'selected' : '' }}>{{ date('F', mktime(0, 0, 0, $m, 1)) }}</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-xs text-gray-500">Leave blank to add an appropriation for the whole year</p>
                    </div>

                    <div>
                        <label for="office_group_id" class="form-label">Office Group <span class="text-red-500">*</span></label>
                        <select name="office_group_id" id="office_group_id" class="form-input js-searchable" required>
                            <option value="">Select Office Group</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ $category->id == old('office_group_id') ? 'selected' : '' }}>{{ $category->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="office_category_id" class="form-label">Office <span class="text-red-500">*</span></label>
                        <select name="office_category_id" id="office_category_id" class="form-input js-searchable" required>
                            <option value="">Select Office</option>
                            @foreach($offices as $office)
                                <option value="{{ $office->id }}" {{ $office->id == old('office_category_id') ? 'selected' : '' }}>{{ $office->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <input type="search" id="search-rows" class="form-input mb-3 w-full sm:w-80" placeholder="Search expense class..." aria-label="Search expense class" autocomplete="off">
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <div id="fill-all" class="flex flex-wrap items-center gap-2">
                            <span id="fill-label" class="text-sm font-medium text-gray-700">Fill all:</span>
                            @foreach([25, 50, 75, 100] as $percent)
                                <button type="button" data-percent="{{ $percent }}" class="rounded-md border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100">{{ $percent }}%</button>
                            @endforeach
                            <span class="text-xs text-gray-500">of each class's appropriation</span>
                        </div>
                        <button type="button" id="clear-all" class="rounded-md border border-gray-300 bg-white px-3 py-1 text-xs font-semibold text-gray-700 hover:bg-gray-50">Clear</button>
                    </div>

                    <div class="overflow-x-auto rounded-lg border border-gray-200">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="bg-gray-50 text-gray-700">
                                <tr>
                                    <th class="px-3 py-3 text-left font-semibold">Expense Class</th>
                                    <th class="px-3 py-3 text-right font-semibold">Appropriation</th>
                                    <th class="px-3 py-3 text-right font-semibold">Balance Left</th>
                                    <th class="percent-col px-3 py-3 text-left font-semibold">%</th>
                                    <th class="px-3 py-3 text-right font-semibold">Amount</th>
                                </tr>
                            </thead>
                            <tbody id="office-rows" class="divide-y divide-gray-200 bg-white" data-url="{{ route('allotment.office_rows') }}"></tbody>
                            <tfoot class="bg-gray-50 font-semibold text-gray-900">
                                <tr>
                                    <td class="px-3 py-3">Total</td>
                                    <td></td>
                                    <td></td>
                                    <td class="percent-col"></td>
                                    <td id="rows-total" class="px-3 py-3 text-right">0.00</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p id="search-note" class="mt-2 hidden text-sm text-amber-700" role="status"></p>
                    <p class="mt-2 text-xs text-gray-500">Rows left blank are not saved.</p>
                    <p id="rows-problem" class="mt-2 hidden text-sm font-medium text-red-600" role="alert"></p>
                </div>

                <div>
                    <label for="remarks" class="form-label">Remarks</label>
                    <textarea class="form-input" id="remarks" name="remarks" rows="3" maxlength="255" placeholder="Enter remarks...">{{ old('remarks') }}</textarea>
                    <p class="mt-1 text-xs text-gray-500">Optional. Saved with every row you fill in.</p>
                </div>
            </div>

            <div class="card-footer flex justify-end gap-3">
                <a href="{{ route('allotment.index') }}" class="btn-outline">Cancel</a>
                <button type="submit" id="save-rows" class="btn-primary">Save</button>
            </div>
        </form>
    </div>
@endsection

@section('scripts')
<script>
    $(function () {
        var officesUrl = @json(url('offices/expense_classes/load_ooes')) + '/';
        var $rows = $('#office-rows'), $problem = $('#rows-problem'), $save = $('#save-rows');
        var typed = @json((object) old('amounts', []));  // amounts by expense class id, kept when the rows reload
        var percents = {};
        var officeRequest = 0, rowsRequest = 0;

        function money(n) {
            return Number(n).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
        }
        // Blank is null, text that is not a number is NaN.
        function number(text) {
            text = String(text == null ? '' : text).replace(/[, ]/g, '');
            if (text === '') return null;
            return /^-?(\d+(\.\d*)?|\.\d+)$/.test(text) ? parseFloat(text) : NaN;
        }
        function isMonth() {
            return $('#month').val() !== '0';
        }
        function showMessage(text) {
            $rows.empty().append($('<tr>').append($('<td colspan="5" class="px-3 py-8 text-center text-gray-500">').text(text)));
            refresh();
        }

        function refresh() {
            var total = 0, over = 0, bad = 0;
            $rows.find('tr[data-id]').each(function () {
                var $row = $(this), amount = number($row.find('.row-amount').val());
                var isBad = amount !== null && isNaN(amount);
                var isOver = !isBad && isMonth() && amount > 0 && amount - $row.data('balance') > 0.005;
                $row.toggleClass('bg-red-50', isBad || isOver);
                $row.find('.row-amount').toggleClass('border-red-500 text-red-700', isBad || isOver);
                $row.find('.row-error').toggleClass('hidden', !(isBad || isOver))
                    .text(isBad ? 'Enter a number' : 'More than the balance left');
                bad += isBad; over += isOver;
                total += isBad ? 0 : (amount || 0);
            });
            $('#rows-total').text(money(total));
            $('.percent-col, #fill-all').toggleClass('hidden', !isMonth());
            if (!over && !bad) $problem.addClass('hidden');
            search();
            return {over: over, bad: bad};
        }

        // Every word typed must be in the class name. Hidden rows keep their amounts and are still saved.
        function search() {
            var words = $('#search-rows').val().toLowerCase().split(/\s+/).filter(Boolean), shown = 0, hiddenFilled = 0;
            var $all = $rows.find('tr[data-id]');
            $all.each(function () {
                var name = $(this).data('name'), match = words.every(function (w) { return name.indexOf(w) !== -1; });
                $(this).toggleClass('hidden', !match);
                shown += match;
                if (!match && $(this).find('.row-amount').val().trim() !== '') hiddenFilled++;
            });
            var searching = words.length > 0 && $all.length > 0;
            $('#fill-label').text(searching ? 'Fill rows shown:' : 'Fill all:');
            $('#clear-all').text(searching ? 'Clear rows shown' : 'Clear');
            $('#search-note').toggleClass('hidden', !searching).text(
                (shown ? 'Showing ' + shown + ' of ' + $all.length + ' expense classes.' : 'No expense class matches your search.')
                + (hiddenFilled ? ' ' + hiddenFilled + ' hidden row' + (hiddenFilled === 1 ? ' has an amount' : 's have amounts') + ' and will be saved too.' : ''));
        }
        function shownRows() {
            return $rows.find('tr[data-id]').not('.hidden');
        }

        function setPercent($row, percent) {
            var appropriation = $row.data('appropriation'), id = $row.data('id');
            if (!(appropriation > 0)) return;
            $row.find('.row-percent').val(percent);
            percents[id] = percent;
            typed[id] = percent === '' ? '' : money(Math.round(appropriation * percent) / 100);
            $row.find('.row-amount').val(typed[id]);
        }

        function render(classes) {
            if (!classes.length) return showMessage('This office has no expense classes yet.');
            var monthName = $('#month option:selected').text().trim();
            $rows.empty();
            classes.forEach(function (c) {
                var hasAppropriation = c.appropriation > 0;
                var $name = $('<td class="px-3 py-2 text-gray-900">').append($('<div>').text(c.name));
                if (isMonth() && c.this_month !== 0) {
                    $name.append($('<div class="text-xs text-amber-700">').text('Already has ' + money(c.this_month) + ' for ' + monthName));
                }
                var $percent = $('<select class="row-percent form-input w-20">').attr('aria-label', 'Percentage for ' + c.name)
                    .prop('disabled', !hasAppropriation).append('<option value=""></option>');
                [25, 50, 75, 100].forEach(function (p) { $percent.append($('<option>').val(p).text(p + '%')); });
                var $amount = $('<input type="text" inputmode="decimal" autocomplete="off" class="row-amount form-input w-32 text-right">')
                    .attr({name: 'amounts[' + c.id + ']', 'aria-label': 'Amount for ' + c.name}).val(typed[c.id] || '');

                var $row = $('<tr>').attr('data-id', c.id).data({name: c.name.toLowerCase(), appropriation: c.appropriation, balance: c.balance}).append(
                    $name,
                    $('<td class="whitespace-nowrap px-3 py-2 text-right text-gray-700">').text(c.appropriation ? money(c.appropriation) : '-'),
                    $('<td class="whitespace-nowrap px-3 py-2 text-right text-gray-700">').text(c.appropriation || c.balance ? money(c.balance) : '-'),
                    $('<td class="percent-col px-3 py-2">').append($percent),
                    $('<td class="px-3 py-2 text-right">').append($amount, '<div class="row-error mt-1 hidden text-xs text-red-600"></div>')
                ).appendTo($rows);

                // The year may have changed, so work the percentage out again.
                if (percents[c.id] && isMonth()) {
                    if (hasAppropriation) setPercent($row, percents[c.id]);
                    else { delete percents[c.id]; typed[c.id] = ''; $amount.val(''); }
                }
            });
            refresh();
        }

        function loadRows() {
            var request = ++rowsRequest, office = $('#office_category_id').val();
            $problem.addClass('hidden');
            if (!office || office === '0') return showMessage('Select an office to list its expense classes.');
            showMessage('Loading...');
            $.getJSON($rows.data('url'), {category_id: office, year: $('#year').val(), month: $('#month').val()})
                .done(function (classes) { if (request === rowsRequest) render(classes); })
                .fail(function () { if (request === rowsRequest) showMessage('Could not load the expense classes. Select the office again.'); });
        }

        $('#office_group_id').on('change', function () {
            var request = ++officeRequest, group = $(this).val(), $office = $('#office_category_id');
            $office.html('<option value="">Select Office</option>').trigger('change');
            if (!group) return;
            $.get(officesUrl + group, function (options) {
                if (request !== officeRequest) return;
                $office.append($('<select>').html(options).find('option').filter(function () { return this.value !== '0'; })).trigger('change');
            });
        });
        $('#office_category_id').on('change', function () {
            typed = {}; percents = {};
            $('#search-rows').val('');
            loadRows();
        });
        $('#year, #month').on('change', loadRows);

        $rows.on('input', '.row-amount', function () {
            var $row = $(this).closest('tr'), id = $row.data('id');
            typed[id] = $(this).val();
            delete percents[id];
            $row.find('.row-percent').val('');
            refresh();
        });
        $rows.on('change', '.row-percent', function () {
            setPercent($(this).closest('tr'), $(this).val());
            refresh();
        });
        $('#fill-all').on('click', 'button[data-percent]', function () {
            var percent = $(this).data('percent');
            shownRows().each(function () { setPercent($(this), percent); });
            refresh();
        });
        $('#clear-all').on('click', function () {
            shownRows().each(function () {
                var id = $(this).data('id');
                delete typed[id]; delete percents[id];
                $(this).find('.row-amount, .row-percent').val('');
            });
            refresh();
        });
        $('#search-rows').on('input', search).on('keydown', function (e) {
            if (e.key === 'Enter') e.preventDefault();  // Enter would save the form
        });

        $('#frmCreateAllotment').on('submit', function (e) {
            var state = refresh();
            var filled = $rows.find('.row-amount').filter(function () { return number(this.value); }).length;
            var text = state.bad ? 'Some amounts are not numbers. Fix the red rows first.'
                : state.over ? 'Some amounts are more than the balance left. Fix the red rows first.'
                : !filled ? 'Enter an amount for at least one expense class.' : '';
            if (text) {
                e.preventDefault();
                $('#search-rows').val('');  // the red rows may be hidden
                search();
                $problem.text(text).removeClass('hidden');
                return;
            }
            $save.prop('disabled', true).text('Saving...');
        });
        // Coming back with the browser's Back button must not leave Save turned off.
        $(window).on('pageshow', function () { $save.prop('disabled', false).text('Save'); });

        loadRows();
    });
</script>
@endsection
