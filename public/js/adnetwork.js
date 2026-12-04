/*
 * Liberty Ad Network UI helpers (plain JS, no build step, CSP friendly:
 * no inline handlers).
 *
 *  <input type="checkbox" data-toggle-url-on="..." data-toggle-url-off="..." data-toggle-label="#id">
 *      POSTs to the on/off URL when toggled (campaign / ad enable switches).
 *  <form data-confirm="Are you sure?">  asks before submitting.
 *  [data-show-when="name=value"]  is only visible when the named radio/checkbox has that value checked;
 *      while hidden, its fields are disabled (not validated, not submitted).
 */
(function () {
    'use strict';

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.getAttribute('content') : '';
    }

    function initToggles() {
        document.querySelectorAll('input[data-toggle-url-on]').forEach(function (input) {
            input.addEventListener('change', function () {
                var url = input.checked ? input.dataset.toggleUrlOn : input.dataset.toggleUrlOff;
                input.disabled = true;

                fetch(url, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-CSRF-TOKEN': csrfToken(),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                }).then(function (response) {
                    if (!response.ok) {
                        throw new Error('HTTP ' + response.status);
                    }
                    return response.json();
                }).then(function (data) {
                    var label = input.dataset.toggleLabel && document.querySelector(input.dataset.toggleLabel);
                    if (label) {
                        label.textContent = data.enabled ? 'On' : 'Off';
                    }
                }).catch(function () {
                    input.checked = !input.checked;
                    window.alert('Could not save the change. Please reload and try again.');
                }).finally(function () {
                    input.disabled = false;
                });
            });
        });
    }

    function initConfirms() {
        document.querySelectorAll('form[data-confirm]').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!window.confirm(form.dataset.confirm)) {
                    event.preventDefault();
                }
            });
        });
    }

    function initConditionalSections() {
        var sections = document.querySelectorAll('[data-show-when]');
        if (!sections.length) {
            return;
        }

        function update() {
            sections.forEach(function (section) {
                var visible = section.dataset.showWhen.split('|').some(function (condition) {
                    var parts = condition.split('=');
                    var selector = 'input[name="' + parts[0] + '"][value="' + parts[1] + '"]';
                    var input = document.querySelector(selector);
                    return input && input.checked;
                });
                section.style.display = visible ? '' : 'none';
                // A hidden field must not block the submit (browser validation) or be sent.
                section.querySelectorAll('input, select, textarea').forEach(function (field) {
                    field.disabled = !visible;
                });
            });
        }

        document.addEventListener('change', update);
        update();
    }

    document.addEventListener('DOMContentLoaded', function () {
        initToggles();
        initConfirms();
        initConditionalSections();
    });
})();
