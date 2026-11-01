/**
 * Copyright (c) 2026 Mihai Calin Simion, MIT, see the LICENSE file.
 * SMCstylus_ProductAttachments - icons page. The form is MainCore's icon field (js/icon-field); this script only
 * keeps an incomplete form from being sent and runs the list's row actions. A row's "Generate PNG" draws its Remix
 * SVG (already filled with its color) through iconField.rasterize and posts it to the Save controller as the
 * extension's image, so the server checks it like any upload.
 */
define(['jquery', 'mage/translate', 'SMCstylus_MainCore/js/icon-field'], function ($, $t, iconField) {
    'use strict';

    return function (config, form) {
        var $form = $(form);

        // a library icon needs a name, an image needs a file
        $form.on('submit', function (event) {
            var kind = $form.find('[name="kind"]:checked').val(),
                file = $form.find('[name="image"]')[0];

            if (kind === 'icon' && !$form.find('[name="remix"]').val()) {
                event.preventDefault();
                $form.find('[data-if-pick]').trigger('focus');
            } else if (kind === 'image' && !(file && file.files && file.files.length)) {
                event.preventDefault();
                $(file).trigger('focus');
            }
        });

        // the row's actions go quiet (no double click) and the clicked one shows a spinner until the page reloads
        function busy($link) {
            var $acts = $link.closest('.smcatt-acts');

            $acts.addClass('smcatt-busy').find('.smcatt-err').remove();
            $link.addClass('smcatt-working').empty()
                .append($('<span class="smcatt-spin" aria-hidden="true"/>'), document.createTextNode($link.data('smcattBusy')));
            $acts.find('button').not($link).prop('disabled', true);
        }

        function fail($link, label) {
            var $acts = $link.closest('.smcatt-acts');

            $acts.removeClass('smcatt-busy').find('button').prop('disabled', false);
            $link.removeClass('smcatt-working').text(label);
            $('<span class="smcatt-err" role="alert"/>').text($t('The PNG could not be drawn in this browser.')).appendTo($acts);
        }

        // submit runs after the confirm of the form; the buttons are disabled a tick later so the post still carries its fields
        $(document).on('submit', '.smcatt-linkform', function (event) {
            var $btn = $(this).find('.smcatt-link');

            if (event.isDefaultPrevented()) {
                return;
            }
            setTimeout(function () {
                busy($btn);
            }, 0);
        });

        $(document).on('click', '[data-smcatt-generate]', function () {
            var $btn = $(this),
                svg = String($btn.data('svg') || ''),
                label = $btn.text();

            if (!svg || $btn.prop('disabled')) {
                return fail($btn, label);
            }
            busy($btn);
            iconField.rasterize(svg, 128).then(function (blob) {
                var data = new FormData();

                data.append('form_key', $form.find('[name="form_key"]').val());
                data.append('extension', $btn.data('extension'));
                data.append('replace', '1');
                data.append('kind', 'image');
                data.append('generated', '1');
                data.append('remix', $btn.data('remix'));
                data.append('color', $btn.data('color'));
                data.append('image', blob, $btn.data('extension') + '.png');

                // redirect 'manual': the saved message stays for the reload below
                return fetch($form.attr('action'), {method: 'POST', body: data, credentials: 'same-origin', redirect: 'manual'});
            }).then(function () {
                window.location.reload();
            }).catch(function () {
                fail($btn, label);
            });
        });
    };
});
