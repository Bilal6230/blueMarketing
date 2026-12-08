(function ($) {
    'use strict';
    $(function () {
        var $form = $('#journalForm[data-journal-editor]');
        var creating = $form.data('journal-editor') === 'create';
        var $submit = $form.find('[type="submit"]');
        var busy = false;
        $form.on('submit.journalEditor', function (event) {
            event.preventDefault();
            if (busy || $submit.prop('disabled')) return;

            var feedback = $.blueUiFeedback;
            if (!feedback) {
                $form.find('.journal-feedback-unavailable').removeClass('d-none');
                return;
            }
            if (!feedback.validate($form)) return;
            var debit = Number($form.find('#totalDebit').val()) || 0;
            var credit = Number($form.find('#totalCredit').val()) || 0;
            if (debit !== credit || (creating && debit <= 0)) {
                var message = creating
                    ? 'Debit and credit totals must match and be greater than zero.'
                    : 'Debit and credit totals must match.';
                $.blueValidationFeedback.showErrors($form, {'debit.0': message});
                feedback.notify('error', message, 'Validation failed');
                return;
            }

            busy = true;
            $submit.prop('disabled', true);
            var label = $submit.html();
            function finish() {
                busy = false;
                $submit.prop('disabled', false).html(label);
            }
            feedback.confirm({
                title: creating ? 'Save voucher?' : 'Update voucher?',
                confirmText: creating ? 'Save Voucher' : 'Update Voucher'
            }).then(function (confirmed) {
                if (!confirmed) {
                    finish();
                    return;
                }
                $submit.text('Saving…');
                var data = $form.serializeArray();
                if (creating) {
                    data.forEach(function (field) {
                        if ((field.name === 'debit[]' || field.name === 'credit[]') && !$.trim(field.value)) field.value = '0';
                    });
                }
                $.ajax({
                    url: $form.attr('action'), type: 'POST', data: data,
                    dataType: 'json', headers: {Accept: 'application/json'}
                }).done(function (response) {
                    if (!response || response.status !== 'success') {
                        feedback.notify('error', 'The server did not confirm the voucher save.');
                        return;
                    }
                    if (window.parent !== window && window.parent.jQuery) {
                        window.parent.jQuery(window.parent.document).trigger('finance:journal-saved', [response]);
                        return;
                    }
                    feedback.notify('success', response.message || 'Voucher saved.').then(function () {
                        window.location.assign(response.redirect || $form.data('journal-register'));
                    });
                }).fail(function (xhr) {
                    feedback.failure($form, xhr, 'The voucher could not be saved.');
                }).always(finish);
            }, finish);
        });
    });
})(jQuery);
