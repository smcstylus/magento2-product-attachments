/**
 * Copyright (c) 2026 Mihai Calin Simion, MIT, see the LICENSE file.
 * SMCstylus_ProductAttachments - icons page: MainCore's icon browser (Remix Icon only) fills the hidden "remix"
 * field, and the Remix icon / uploaded image switch shows the matching fields. "Generate PNG" draws the row's
 * Remix SVG (already filled with its color) on a 128 x 128 transparent canvas and posts it to the Save controller
 * as the extension's image, so the server checks it like any upload.
 */
define(['jquery', 'mage/translate', 'SMCstylus_MainCore/js/form-widgets'], function ($, $t, widgets) {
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
                img = new Image();

            var label = $btn.text();

            if (!svg || $btn.prop('disabled')) {
                return fail($btn, label);
            }
            busy($btn);
            // width and height are needed to rasterize an SVG that only has a viewBox
            svg = svg.replace('<svg ', '<svg width="128" height="128" ');
            img.onload = function () {
                try {
                    var canvas = document.createElement('canvas');

                    canvas.width = canvas.height = 128;
                    canvas.getContext('2d').drawImage(img, 0, 0, 128, 128);
                    canvas.toBlob(function (blob) {
                        if (!blob) {
                            return fail($btn, label);
                        }
                        var data = new FormData();

                        data.append('form_key', $form.find('[name="form_key"]').val());
                        data.append('extension', $btn.data('extension'));
                        data.append('replace', '1');
                        data.append('kind', 'image');
                        data.append('generated', '1');
                        data.append('remix', $btn.data('remix'));
                        data.append('color', $btn.data('color'));
                        data.append('icon', blob, $btn.data('extension') + '.png');
                        // redirect 'manual': the saved message stays for the reload below
                        fetch($form.attr('action'), {method: 'POST', body: data, credentials: 'same-origin', redirect: 'manual'})
                            .then(function () {
                                window.location.reload();
                            })
                            .catch(function () {
                                fail($btn, label);
                            });
                    }, 'image/png');
                } catch (e) {
                    fail($btn, label);
                }
            };
            img.onerror = function () {
                fail($btn, label);
            };
            img.src = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(svg);
        });
    };
});
