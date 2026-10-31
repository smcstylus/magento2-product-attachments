/**
 * Copyright (c) 2026 Mihai Calin Simion, MIT, see the LICENSE file.
 * SMCstylus_ProductAttachments – file form behaviour: kind switch, per-store "use default",
 * customer group shortcuts, product picker, delete confirmation. Texts come from the server (config.texts).
 */
define(['jquery', 'Magento_Ui/js/modal/confirm', 'Magento_Ui/js/modal/alert'], function ($, confirm, alert) {
    'use strict';

    return function (config, form) {
        var $form = $(form),
            texts = config.texts,
            timer = null,
            $results = $form.find('#smcatt-results'),
            $rows = $form.find('#smcatt-products tbody');

        function kind() {
            var v = $form.find('[data-smcatt-type]:checked').val() || ($form.find('[data-smcatt-when="file"]').length ? 'file' : 'link');

            $form.find('[data-smcatt-when]').each(function () {
                $(this).prop('hidden', $(this).data('smcattWhen') !== v);
            });
        }

        $form.on('change', '[data-smcatt-type]', kind);
        kind();

        // "use default" disables the value next to it, so nothing is sent for it
        $form.on('change', '[data-smcatt-default]', function () {
            $(this).closest('.admin__field-control').find('input[type=text], select').prop('disabled', this.checked);
        });

        // a file over the limit makes PHP drop the whole post (the server then only sees an invalid form key)
        function tooBig() {
            var big = $form.find('input[type=file]').filter(function () {
                return this.files && this.files[0] && this.files[0].size > config.maxBytes;
            });

            if (big.length) {
                alert({content: texts.tooBig});
                big.val('');
            }

            return big.length > 0;
        }

        $form.on('change', 'input[type=file]', tooBig);
        $form.on('submit', function (e) {
            if (tooBig()) {
                e.preventDefault();
            }
        });

        $form.on('click', '[data-smcatt-groups]', function () {
            var logged = $(this).data('smcattGroups') === 'logged';

            // customer group 0 is "not logged in"
            $form.find('#smcatt-groups option').each(function () {
                this.selected = logged && this.value !== '0';
            });
        });

        $form.on('click', '[data-smcatt-remove]', function () {
            $(this).closest('tr').remove();
        });

        function add(p) {
            if ($rows.find('tr[data-id="' + p.id + '"]').length) {
                return;
            }
            var $tr = $('<tr>').attr('data-id', p.id);

            $('<td>').text(p.sku).appendTo($tr);
            $('<td>').text(p.name).appendTo($tr);
            $('<td>').append($('<input type="number" class="admin__control-text smcatt-pos">')
                .attr('name', 'products[' + p.id + ']').val(0)).appendTo($tr);
            $('<td>').append($('<button type="button" class="action-default" data-smcatt-remove>').text(texts.remove)).appendTo($tr);
            $rows.append($tr);
        }

        $form.find('#smcatt-search').on('input', function () {
            var q = this.value.trim();

            clearTimeout(timer);
            if (q.length < 2) {
                $results.prop('hidden', true).empty();

                return;
            }
            timer = setTimeout(function () {
                $.getJSON(config.searchUrl, {q: q, isAjax: true}).done(function (list) {
                    $results.empty();
                    if (!list.length) {
                        $('<li class="none">').text(texts.noResults).appendTo($results);
                    }
                    list.forEach(function (p) {
                        $('<li>').text(p.sku + ' — ' + p.name).on('click', function () {
                            add(p);
                            $results.prop('hidden', true).empty();
                            $form.find('#smcatt-search').val('');
                        }).appendTo($results);
                    });
                    $results.prop('hidden', false);
                });
            }, 250);
        });

        // Enter in the search box must not submit the form
        $form.on('keydown', '#smcatt-search', function (e) {
            if (e.key === 'Enter') {
                e.preventDefault();
            }
        });

        $form.find('#smcatt-delete').on('click', function () {
            var url = $(this).data('url');

            confirm({
                title: texts.deleteTitle,
                content: texts.deleteMessage,
                actions: {
                    confirm: function () {
                        var $f = $('<form method="post">').attr('action', url)
                            .append($('<input type="hidden" name="form_key">').val($form.find('[name=form_key]').val()));

                        $f.appendTo('body').trigger('submit');
                    }
                }
            });
        });
    };
});
