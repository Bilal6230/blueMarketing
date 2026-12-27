(function ($) {
    'use strict';
    $(function () {
        var $modal = $('#notice-fine-modal'), $form = $('#notice-fine-form');
        if (!$form.length) return;
        $modal.appendTo('body');
        var $fields = $('#notice-fine-fields'), $options = $('#notice-fine-options'), $save = $form.find('[type=submit]'),
            $status = $('#notice-fine-state'), $retry = $('#notice-fine-retry'), busy = false, generation = 0;
        function ready() {
            var mode = $form.find('[name=mode]:checked').val(), selected = $options.find('input:checked').length;
            $options.find(':checkbox').prop('disabled', mode === 'none' || busy);
            $('#notice-fine-count').text(selected + ' selected');
            $save.prop('disabled', busy || $fields.prop('disabled') || !mode || (mode === 'selected' && selected === 0));
        }
        function load() {
            var current = ++generation;
            if ($.blueValidationFeedback) $.blueValidationFeedback.clear($form);
            $fields.prop('disabled', true); $save.prop('disabled', true); $retry.addClass('d-none');
            $options.empty(); $form.find('[name=mode]').prop('checked', false);
            $status.removeClass('text-danger').text('Loading project charge types…');
            $.ajax({url: $form.attr('data-url'), method: 'GET', headers: {Accept: 'application/json'}})
                .done(function (r) {
                    if (current !== generation) return;
                    var selected = (r.fine_type_ids || []).map(String);
                    $form.find('[name=project_id]').val(r.project_id);
                    $form.find('[name=version]').val(r.version);
                    (r.options || []).forEach(function (item) {
                        var id = 'notice-fine-type-' + item.id;
                        var $input = $('<input>', {type: 'checkbox', name: 'fine_type_ids[]', value: item.id, id: id, class: 'custom-control-input'})
                            .prop('checked', selected.indexOf(String(item.id)) !== -1);
                        $options.append($('<div>', {class: 'custom-control custom-checkbox mb-1'}).append($input,
                            $('<label>', {for: id, class: 'custom-control-label', text: item.name})));
                    });
                    if (!$options.children().length) $options.append($('<p>', {class: 'text-muted m-0', text: 'No charge types are assigned to this project.'}));
                    if (r.invalid) $status.addClass('text-danger').text('Existing mapping needs review. Confirm a new policy using the available project charge types.');
                    else if (r.configured) {
                        $status.text('Current policy loaded.');
                        $form.find('[name=mode][value=' + (selected.length ? 'selected' : 'none') + ']').prop('checked', true);
                    } else $status.text('Not configured. Confirm the correct penalty types or explicitly confirm no penalties.');
                    $('#notice-fine-search').val('');
                    $fields.prop('disabled', false); ready();
                }).fail(function (xhr) {
                    if (current !== generation) return;
                    $status.addClass('text-danger').text(xhr.responseJSON?.message || 'Unable to load fine type mapping.');
                    $retry.removeClass('d-none');
                });
        }
        $('#notice-fine-configure').on('click', function () {
            if (!busy) { $modal.modal('show'); load(); }
        });
        $retry.on('click', load);
        $modal.on('hidden.bs.modal', function () { if (!busy) ++generation; });
        $form.on('change', '[name=mode], :checkbox', function () {
            if ($(this).attr('name') === 'mode' && this.value === 'none') $options.find(':checkbox').prop('checked', false);
            ready();
        });
        $('#notice-fine-search').on('input', function () {
            var q = $(this).val().toLowerCase();
            $options.children('.custom-checkbox').each(function () { $(this).toggle($(this).text().toLowerCase().includes(q)); });
        });
        $form.on('submit', function (e) {
            e.preventDefault(); e.stopImmediatePropagation();
            if (busy || $save.prop('disabled') || !$.blueUiFeedback || !$.blueUiFeedback.validate($form)) return;
            var data = $form.serialize();
            busy = true; ready();
            var finish = function () { busy = false; ready(); };
            $.blueUiFeedback.confirm({title: 'Save notice fine types?', text: 'This classification is used in future notice calculations. Existing ledger entries will not change.', confirmText: 'Save'}).then(function (ok) {
                if (!ok) { finish(); return; }
                $.ajax({url: $form.attr('action'), method: 'POST', data: data, headers: {Accept: 'application/json'}})
                    .done(function (r) { $modal.modal('hide'); $.blueUiFeedback.notify('success', r.message); })
                    .fail(function (xhr) { $.blueUiFeedback.failure($form, xhr, 'Unable to save fine type mapping.'); })
                    .always(finish);
            }, finish);
        });
        if (new URLSearchParams(window.location.search).get('notice_fines') === '1') $('#notice-fine-configure').trigger('click');
    });
})(jQuery);
