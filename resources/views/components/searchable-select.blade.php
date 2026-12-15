{{--
    Turns every <select class="js-searchable"> into a searchable dropdown (Select2).
    Include after jQuery and Select2. If Select2 did not load, the normal dropdown keeps working.
--}}
<script>
    (function ($) {
        if (!$ || !$.fn.select2) {
            return;
        }

        function normalize(text) {
            text = (text || '').toString().toLowerCase();
            return text.normalize ? text.normalize('NFD').replace(/[̀-ͯ]/g, '') : text;
        }

        // Matches when every typed word appears somewhere in the option, in any order
        function matcher(params, data) {
            var term = $.trim(params.term);
            var isPlaceholder = data.id === '' || data.id === '0';

            if (term === '') {
                // The server adds its own "0" placeholder; hide it when the page already has one
                var select = data.element && data.element.parentNode;
                return data.id === '0' && select && select.querySelector('option[value=""]') ? null : data;
            }

            if (isPlaceholder) {
                return null;
            }

            var text = normalize(data.text);
            return normalize(term).split(/\s+/).every(function (word) {
                return text.indexOf(word) !== -1;
            }) ? data : null;
        }

        $(function () {
            $('.js-searchable').each(function () {
                var $modal = $(this).closest('[data-modal]');

                $(this).select2({
                    theme: '{{ $theme ?? 'default' }}',
                    width: '100%',
                    matcher: matcher,
                    dropdownParent: $modal.length ? $modal : $(document.body)
                });
            });
        });

        // Put the cursor in the search box on open (jQuery 3.6+ no longer does this for Select2)
        $(document).on('select2:open', function () {
            setTimeout(function () {
                var field = document.querySelector('.select2-container--open .select2-search__field');
                if (field) {
                    field.focus();
                }
            }, 0);
        });
    })(window.jQuery);
</script>
