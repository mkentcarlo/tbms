{{-- 25/50/75/100% of the selected expense class's appropriation. Needs #year, #month, #object_of_expenditures, #office_id and #amount on the page. --}}
<div id="percent-buttons" class="hidden mt-2 flex flex-wrap items-center gap-2" data-url="{{ url('offices/load_expense_classes') }}/">
    @foreach([25, 50, 75, 100] as $percent)
        <button type="button" data-percent="{{ $percent }}" class="rounded-md border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-100">{{ $percent }}%</button>
    @endforeach
    <span class="text-xs text-gray-500">of appropriation ₱<span id="percent-base">0.00</span></span>
</div>

@push('percent-scripts')
<script>
    $(function () {
        var $box = $('#percent-buttons');

        function appropriation() {
            return parseFloat($('#office_id').find(':selected').attr('data-appropriation')) || 0;
        }

        function updatePercentButtons() {
            var month = $('#month').val();
            var show = appropriation() > 0 && month && month !== '0';
            $box.toggleClass('hidden', !show);
            $('#percent-base').text(appropriation().toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}));
        }

        $box.on('click', 'button[data-percent]', function () {
            if (appropriation() <= 0) {
                updatePercentButtons();
                return;
            }
            var amount = Math.round(appropriation() * parseInt($(this).data('percent'), 10)) / 100;
            $('#amount').val(amount.toFixed(2)).trigger('keyup').trigger('change');
        });

        $('#office_id, #month').on('change', updatePercentButtons);
        // The page reloads the expense class list without a change event when the group or office changes.
        $(document).on('ajaxComplete', updatePercentButtons);

        // Appropriations are per year: reload the expense classes for the new year, keeping the choice.
        $('#year').on('change', function () {
            var ooe = $('#object_of_expenditures').val();
            var year = $(this).val();
            if (!ooe || ooe === '0' || !year) {
                updatePercentButtons();
                return;
            }
            var selected = $('#office_id').val();
            $.get($box.data('url') + ooe + '?year=' + year, function (data) {
                $('#office_id').html('<option value="">Select Expense Class</option>' + data)
                    .val(selected).trigger('change');
            });
        });

        updatePercentButtons();
    });
</script>
@endpush
