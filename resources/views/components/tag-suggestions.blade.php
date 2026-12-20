{{-- Suggests existing tags while typing in the given input (replaces the old typeahead plugin, which was never shipped). --}}
<datalist id="{{ $input }}-suggestions"></datalist>
<script>
    $(function () {
        var $input = $('#{{ $input }}').attr('list', '{{ $input }}-suggestions').attr('autocomplete', 'off');
        var timer;
        $input.on('input', function () {
            clearTimeout(timer);
            var query = this.value;
            timer = setTimeout(function () {
                $.get("{{ route('office.load_tags') }}", { query: query }, function (rows) {
                    $('#{{ $input }}-suggestions').html($.map(rows, function (row) {
                        return row.name ? $('<option>').attr('value', row.name)[0].outerHTML : '';
                    }).join(''));
                });
            }, 200);
        });
    });
</script>
