/**
 * Copyright (c) 2026 Mihai Calin Simion, MIT, see the LICENSE file.
 * SMCstylus_ProductAttachments – "Attachments" section of the product form.
 * The element value is a JSON string ({"items":[{"id":1,"store":0,"position":0}]}, store 0 = all store views) that stays empty until the admin changes
 * something; the server applies it on product save only when it is not empty.
 */
define([
    'jquery',
    'ko',
    'Magento_Ui/js/form/element/abstract',
    'SMCstylus_MainCore/js/autocomplete'
], function ($, ko, Abstract, autocomplete) {
    'use strict';

    return Abstract.extend({
        defaults: {
            elementTmpl: 'SMCstylus_ProductAttachments/product-attachments',
            items: [],
            ruleItems: [],
            findUrl: '',
            uploadUrl: '',
            filesUrl: '',
            maxBytes: 0,
            stores: [],
            texts: {}
        },

        initialize: function () {
            this._super();
            this.rows = ko.observableArray(this.items.map(this._row.bind(this)));
            this.busy = ko.observable(false);
            this.error = ko.observable('');

            return this;
        },

        _row: function (item) {
            var row = $.extend({}, item);

            row.position = ko.observable(item.position || 0);
            row.position.subscribe(this._sync.bind(this));
            row.store = ko.observable(String(item.store || 0));
            row.store.subscribe(this._sync.bind(this));

            return row;
        },

        // writes the payload the server reads; any change marks the form as changed
        _sync: function () {
            this.value(JSON.stringify({
                items: this.rows().map(function (r) {
                    return {id: r.id, store: parseInt(r.store(), 10) || 0, position: parseInt(r.position(), 10) || 0};
                })
            }));
        },

        _add: function (item) {
            // a new row is for all store views; the same file can then be set per store view on another row
            if (this.rows().some(function (r) { return r.id === item.id && r.store() === '0'; })) {
                return;
            }
            this.rows.push(this._row(item));
            this._sync();
        },

        remove: function (row) {
            this.rows.remove(row);
            this._sync();
        },

        // afterRender of the search box: MainCore's autocomplete (keyboard, stale answers, Enter never submits the form)
        attachSearch: function (input) {
            var self = this;

            autocomplete(input, {
                url: this.findUrl,
                render: function (item) {
                    return item.label + ' (' + item.code + ', ' + item.ext + ')';
                },
                onPick: function (item) {
                    self._add(item);
                    input.value = '';
                }
            });
        },

        upload: function (data, e) {
            var self = this,
                input = e.target,
                file = input.files && input.files[0],
                body;

            this.error('');
            if (!file) {
                return;
            }
            if (this.maxBytes && file.size > this.maxBytes) {
                this.error(this.texts.tooBig);
                input.value = '';

                return;
            }
            body = new FormData();
            body.append('file', file);
            body.append('form_key', window.FORM_KEY);
            this.busy(true);
            $.ajax({url: this.uploadUrl, type: 'POST', data: body, processData: false, contentType: false, dataType: 'json'})
                .done(function (item) {
                    self._add(item);
                })
                .fail(function (xhr) {
                    self.error((xhr.responseJSON && xhr.responseJSON.error) || self.texts.failed);
                })
                .always(function () {
                    self.busy(false);
                    input.value = '';
                });
        }
    });
});
