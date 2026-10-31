/**
 * Copyright (c) 2026 Mihai Calin Simion, MIT, see the LICENSE file.
 * SMCstylus_ProductAttachments - icons page: MainCore's icon browser (Remix Icon only) fills the hidden "remix"
 * field, and the Remix icon / uploaded image switch shows the matching fields.
 */
define(['jquery', 'SMCstylus_MainCore/js/form-widgets'], function ($, widgets) {
    'use strict';

    return function (config, form) {
        var $form = $(form),
            $name = $('#smcatt-remix'),
            $label = $('#smcatt-pick-name'),
            $preview = $('#smcatt-pick-preview'),
            $color = $('#smcatt-color');

        (config.fontLibraries || []).forEach(function (lib) {
            if (lib.css && !$('link[href="' + lib.css + '"]').length) {
                $('<link rel="stylesheet" type="text/css"/>').attr('href', lib.css).appendTo('head');
            }
        });

        function show() {
            var kind = $form.find('[data-smcatt-kind]:checked').val();

            $form.find('[data-smcatt-when]').each(function () {
                $(this).prop('hidden', $(this).data('smcattWhen') !== kind);
            });
            // a hidden file input must not block the submit
            $('#smcatt-icon').prop('required', kind === 'image');
        }

        function paint() {
            var name = $name.val();

            $label.text(name);
            $preview.empty().css('color', $color.val());
            name && $preview.append($('<i/>').addClass('ri-' + name.replace(/^ri-/, '')));
        }

        // The browser hands over the class ("ri-file-pdf-2-fill"); the field keeps the name only.
        var open = widgets.iconBrowser(config, function (full) {
            $name.val(String(full).split(/\s+/).pop().replace(/^ri-/, ''));
            paint();
        });

        $('#smcatt-remix-pick').on('click', function () {
            open && open();
        });
        $color.on('input change', paint);
        $form.on('change', '[data-smcatt-kind]', show);
        $form.on('submit', function (event) {
            if ($form.find('[data-smcatt-kind]:checked').val() === 'icon' && !$name.val()) {
                event.preventDefault();
                $('#smcatt-remix-pick').trigger('focus');
            }
        });
        show();
        paint();
    };
});
