/**
 * Copyright (c) 2026 Mihai Calin Simion, MIT, see the LICENSE file.
 * SMCstylus_ProductAttachments – "Attachments" section of the product form.
 * The element value is a JSON string ({"items":[{"id":1,"position":0}]}) that stays empty until the admin changes
 * something; the server applies it on product save only when it is not empty.
 */
define([
    'jquery',
    'ko',
    'Magento_Ui/js/form/element/abstract'
], function ($, ko, Abstract) {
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
            texts: {}
        },

        initialize: function () {
            this._super();
            this.rows = ko.observableArray(this.items.map(this._row.bind(this)));
            this.results = ko.observableArray([]);
            this.searched = ko.observable(false);
            this.busy = ko.observable(false);
            this.error = ko.observable('');
            this.query = ko.observable('');
            this._timer = null;
            this.query.subscribe(this._search.bind(this));

            return this;
        },

        _row: function (item) {
            var row = $.extend({}, item);

            row.position = ko.observable(item.position || 0);
            row.position.subscribe(this._sync.bind(this));

            return row;
        },

        // writes the payload the server reads; any change marks the form as changed
        _sync: function () {
            this.value(JSON.stringify({
                items: this.rows().map(function (r) {
                    return {id: r.id, position: parseInt(r.position(), 10) || 0};
                })
            }));
        },

        _add: function (item) {
            if (this.rows().some(function (r) { return r.id === item.id; })) {
                return;
            }
            this.rows.push(this._row(item));
            this._sync();
        },

        remove: function (row) {
            this.rows.remove(row);
            this._sync();
        },

        pick: function (item) {
            this._add(item);
            this.results([]);
            this.searched(false);
            this.query('');
        },

        _search: function (q) {
            var self = this;

            clearTimeout(this._timer);
            q = (q || '').trim();
            if (q.length < 2) {
                this.results([]);
                this.searched(false);

                return;
            }
            this._timer = setTimeout(function () {
                $.getJSON(self.findUrl, {q: q, isAjax: true}).done(function (list) {
                    self.results(list);
                    self.searched(true);
                });
            }, 250);
        },

        // Enter in the search box must not submit the product form
        keydown: function (data, e) {
            return e.key !== 'Enter';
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
