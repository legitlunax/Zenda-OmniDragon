/**
 * BattlePass administration: the season calendar and the live reward preview.
 *
 * The calendar edits the season window in UTC, the instants the season
 * actually stores, and the preview asks the server what a reward would look
 * like with the rules the save uses. Neither of them writes a record,
 * allocates a serial, moves an item or charges anybody.
 */
(function () {
    'use strict';

    function $$(selector, context) {
        return Array.from((context || document).querySelectorAll(selector));
    }

    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    function debounce(callback, delay) {
        var timer = null;
        return function () {
            var args = arguments, self = this;
            if (timer) clearTimeout(timer);
            timer = setTimeout(function () { timer = null; callback.apply(self, args); }, delay);
        };
    }

    // ------------------------------------------------------------ the calendar

    function initCalendars() {
        var $ = window.jQuery;
        // Without the calendar library the field stays a plain text field the
        // operator can still type into. The calendar only adds the picker.
        if (!$ || !$.fn || !$.fn.datepicker) return;
        $$('[data-bp-calendar]').forEach(function (input) {
            $(input).datepicker({
                format: 'yyyy-mm-dd hh:ii',
                autoclose: true,
                todayBtn: true,
                orientation: 'left',
                language: 'en',
                startDate: '1900-01-01',
                endDate: '2999-12-31'
            });
        });
    }

    // -------------------------------------------------------------- the preview

    function rewardFromForm(form, track) {
        var data = new FormData(form);
        var text = function (name) {
            var value = data.get(name);
            return value === null || value === undefined ? '' : String(value);
        };
        var checked = function (name) { return data.get(name) !== null; };
        return {
            type: text(track + '_type') || 'item',
            title: text(track + '_title'),
            currency_code: text(track + '_currency_code'),
            amount: text(track + '_amount') || '1',
            item_group: text(track + '_group') || '0',
            item_index: text(track + '_index') || '0',
            item_level: text(track + '_level') || '0',
            item_durability: '255',
            item_skill: checked(track + '_skill'),
            item_luck: checked(track + '_luck'),
            item_additional: text(track + '_opt') || '0',
            item_excellent: text(track + '_exc') || '0',
            item_ancient: text(track + '_ancient') || '0',
            item_harmony: text(track + '_harmony') || '0',
            item_option380: checked(track + '_opt380'),
            item_sockets: text(track + '_sockets')
        };
    }

    // The titles an editor has not written themselves: the name the catalogue
    // gives the item they picked.
    var automaticTitles = {};

    function applyDefaultTitle(form, track, reward) {
        var name = String((reward && reward.item_name) || '').trim();
        if (!name) return;
        var field = form.querySelector('input[name="' + track + '_title"]');
        if (!field) return;
        var current = String(field.value || '').trim();
        // A title the administrator wrote is never replaced.
        if (current !== '' && current !== automaticTitles[track]) return;
        field.value = name;
        automaticTitles[track] = name;
    }

    function renderPreview(panel, reward, error) {
        var tooltip = panel.querySelector('[data-bp-preview-tooltip]');
        var image = panel.querySelector('[data-bp-preview-image]');
        var state = panel.querySelector('[data-bp-preview-state]');
        var title = panel.querySelector('[data-bp-preview-title]');
        var rarity = panel.querySelector('[data-bp-preview-rarity]');
        if (error) {
            if (state) state.innerHTML = '<span class="commerce-catalog-badge is-warn">Preview unavailable</span>';
            if (tooltip) tooltip.innerHTML = '<p class="commerce-catalog-hint">' + escapeHtml(error) + '</p>';
            return;
        }
        if (tooltip) {
            // The markup comes from the server's own tooltip service.
            tooltip.innerHTML = reward.tooltip_html || '<p class="commerce-catalog-hint">This reward has no preview yet.</p>';
        }
        if (image) {
            var source = reward.image_url || '';
            var frame = image.closest ? image.closest('.commerce-catalog-preview-image') : null;
            if (source) {
                image.src = source;
                if (window.CommerceImages && reward.image_asset) window.CommerceImages.apply(image, reward.image_asset);
                image.alt = reward.title || '';
                image.style.display = '';
                if (frame) frame.style.display = '';
            } else {
                // A reward without a picture (a currency) leaves no empty frame.
                image.removeAttribute('src');
                image.style.display = 'none';
                if (frame) frame.style.display = 'none';
            }
        }
        if (title) title.textContent = reward.title || '-';
        if (rarity) rarity.textContent = reward.rarity || '-';
        if (state) {
            state.innerHTML = '<span class="commerce-catalog-badge is-ok">'
                + escapeHtml(reward.subtitle || 'Live preview') + '</span>';
        }
    }

    function requestPreview(panel, form, track) {
        var endpoint = form.getAttribute('data-bp-preview-endpoint');
        if (!endpoint) return;
        // Every request carries a number. A slow answer for an older draft
        // must never overwrite the answer for the draft on screen.
        var sequence = (panel.__bpSequence || 0) + 1;
        panel.__bpSequence = sequence;
        var data = new FormData(form);
        data.set('battlepass_track', track);
        data.set('battlepass_reward', JSON.stringify(rewardFromForm(form, track)));
        fetch(endpoint, {
            method: 'POST',
            body: data,
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        }).then(function (response) {
            return response.text().then(function (text) {
                var parsed = null;
                try { parsed = JSON.parse(text); } catch (error) { parsed = null; }
                if (!response.ok || !parsed || parsed.ok !== true) {
                    throw new Error(parsed && parsed.error ? parsed.error : 'The preview could not be read.');
                }
                return parsed.reward || {};
            });
        }).then(function (reward) {
            if (sequence !== panel.__bpSequence) return;
            applyDefaultTitle(form, track, reward);
            renderPreview(panel, reward, null);
        }).catch(function (error) {
            if (sequence !== panel.__bpSequence) return;
            renderPreview(panel, null, error && error.message ? error.message : 'The preview could not be reached.');
        });
    }

    function initPreviews() {
        $$('[data-bp-preview]').forEach(function (panel) {
            var track = panel.getAttribute('data-bp-preview');
            var form = panel.closest ? panel.closest('form') : null;
            if (!form || !track) return;
            var refresh = debounce(function () { requestPreview(panel, form, track); }, 300);
            var scoped = function (event) {
                var name = event && event.target && event.target.name ? String(event.target.name) : '';
                // A title the administrator writes is their own from now on.
                if (name === track + '_title') { delete automaticTitles[track]; }
                // Another track changed: this preview keeps its own answer.
                if (name && name.indexOf(track + '_') !== 0) return;
                refresh();
            };
            form.addEventListener('input', scoped);
            form.addEventListener('change', scoped);
            // The saved reward answers first, so the panel is never empty.
            requestPreview(panel, form, track);
        });
    }

    // --------------------------------------------------- catalog picker integration

    function initCatalogPickers() {
        var activePickerTrack = 'free';
        var modal = document.getElementById('modal-bp-item-picker');
        var searchInput = document.getElementById('bp-picker-search');
        var targetTitle = document.getElementById('bp-picker-target-title');
        var rows = $$('[data-bp-item-row]', modal);

        function openPicker(track) {
            activePickerTrack = track;
            if (targetTitle) {
                targetTitle.textContent = track === 'elite' ? 'Elite Track Reward' : 'Free Track Reward';
            }
            if (searchInput) {
                searchInput.value = '';
                filterRows('');
            }
            if (modal) modal.style.display = 'block';
        }

        function closePicker() {
            if (modal) modal.style.display = 'none';
        }

        function filterRows(query) {
            var q = (query || '').toLowerCase().trim();
            var visible = 0;
            rows.forEach(function (row) {
                var text = row.innerText.toLowerCase();
                var show = !q || text.indexOf(q) !== -1;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            var countEl = document.getElementById('bp-picker-count');
            if (countEl) countEl.textContent = visible + ' item(s) found';
        }

        if (searchInput) {
            searchInput.addEventListener('input', function () {
                filterRows(this.value);
            });
        }

        $$('[data-bp-open-picker]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var track = this.getAttribute('data-bp-open-picker');
                openPicker(track);
            });
        });

        $$('[data-bp-close-picker]').forEach(function (btn) {
            btn.addEventListener('click', closePicker);
        });

        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closePicker();
            });
        }

        function selectItem(track, group, index, name) {
            var form = document.querySelector('form[data-bp-preview-endpoint]');
            if (!form) form = document.forms[0];
            if (!form) return;

            var grpInput = form.querySelector('input[name="' + track + '_group"]');
            var idxInput = form.querySelector('input[name="' + track + '_index"]');
            var titleInput = form.querySelector('input[name="' + track + '_title"]');
            var select = form.querySelector('select[data-bp-catalog-select="' + track + '"]');

            if (grpInput) grpInput.value = group;
            if (idxInput) idxInput.value = index;
            if (titleInput && name) {
                titleInput.value = name;
                automaticTitles[track] = name;
            }
            if (select) {
                select.value = group + ':' + index;
            }

            var panel = form.querySelector('[data-bp-preview="' + track + '"]');
            if (panel) {
                requestPreview(panel, form, track);
            }
        }

        $$('[data-bp-select-item]', modal).forEach(function (btn) {
            btn.addEventListener('click', function () {
                var group = this.getAttribute('data-group');
                var index = this.getAttribute('data-index');
                var name = this.getAttribute('data-name');
                selectItem(activePickerTrack, group, index, name);
                closePicker();
            });
        });

        $$('select[data-bp-catalog-select]').forEach(function (select) {
            select.addEventListener('change', function () {
                var track = this.getAttribute('data-bp-catalog-select');
                var opt = this.selectedOptions ? this.selectedOptions[0] : null;
                if (opt && opt.value) {
                    var group = opt.getAttribute('data-group');
                    var index = opt.getAttribute('data-index');
                    var name = opt.getAttribute('data-name');
                    selectItem(track, group, index, name);
                }
            });
        });

        // When group/index are edited manually, sync catalog select
        ['free', 'elite'].forEach(function (track) {
            var grp = document.querySelector('input[name="' + track + '_group"]');
            var idx = document.querySelector('input[name="' + track + '_index"]');
            var sel = document.querySelector('select[data-bp-catalog-select="' + track + '"]');
            if (!grp || !idx || !sel) return;

            var sync = function () {
                var key = String(grp.value).trim() + ':' + String(idx.value).trim();
                sel.value = key;
            };
            grp.addEventListener('input', sync);
            idx.addEventListener('input', sync);
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initCalendars();
        initPreviews();
        initCatalogPickers();
    });
})();
