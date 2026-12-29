(function () {
    'use strict';
    function init() {
        var root = document.querySelector('[data-workshop]');
        if (!root) return;
        var form = root.querySelector('[data-workshop-form]');
        var mixSelector = root.querySelector('[data-workshop-mix-selector]');
        if (mixSelector) mixSelector.addEventListener('change', function () {
            // This is a separate GET form, never the mutation form around the
            // machine controls. Keep a native Load mix button for no-JS use.
            if (mixSelector.value && mixSelector.form) mixSelector.form.requestSubmit();
        });
        var items = form ? Array.prototype.slice.call(form.querySelectorAll('input[name="slots[]"]')) : [];
        var roles = form ? Array.prototype.slice.call(form.querySelectorAll('[data-workshop-binding]')) : [];
        var staged = root.querySelector('[data-workshop-staged]');
        var stageEmpty = root.querySelector('[data-workshop-stage-empty]');
        var count = root.querySelector('[data-workshop-count]');
        var selectionError = root.querySelector('[data-workshop-selection-error]');
        var submitButton = form ? form.querySelector('[data-workshop-submit]') : null;
        var submitLabel = submitButton ? submitButton.innerHTML : '';
        var floating = document.createElement('div');
        floating.id = 'workshop-floating-tooltip';
        floating.className = 'workshop-floating-tooltip';
        floating.setAttribute('role', 'tooltip');
        floating.setAttribute('aria-hidden', 'true');
        document.body.appendChild(floating);
        root.classList.add('workshop-has-floating-tips');
        var activeCard = null, activeSummary = null, oldDescription = null, pinned = false;
        var tooltipRevision = 0, pendingFocusCard = null;
        var cachedWidth = 0, cachedHeight = 0;

        function hideTooltip(close) {
            tooltipRevision++;
            pendingFocusCard = null;
            cachedWidth = 0;
            cachedHeight = 0;
            if (activeSummary) {
                if (oldDescription === null) activeSummary.removeAttribute('aria-describedby');
                else activeSummary.setAttribute('aria-describedby', oldDescription);
            }
            var previous = activeCard;
            activeCard = null; activeSummary = null; oldDescription = null; pinned = false;
            floating.classList.remove('is-visible', 'is-pinned');
            floating.setAttribute('aria-hidden', 'true');
            floating.textContent = '';
            if (close && previous) previous.open = false;
        }
        function positionTooltip(x, y) {
            var viewportWidth = window.innerWidth || document.documentElement.clientWidth;
            var viewportHeight = window.innerHeight || document.documentElement.clientHeight;
            var w = cachedWidth, h = cachedHeight;
            if (!w || !h) {
                var rect = floating.getBoundingClientRect();
                w = cachedWidth = rect.width;
                h = cachedHeight = rect.height;
            }
            var left = x + 16, top = y + 16;
            if (left + w + 12 > viewportWidth) left = x - w - 16;
            if (top + h + 12 > viewportHeight) top = y - h - 16;
            var nextLeft = Math.round(Math.max(12, Math.min(left, viewportWidth - w - 12))) + 'px';
            var nextTop = Math.round(Math.max(12, Math.min(top, viewportHeight - h - 12))) + 'px';
            if (floating.style.left !== nextLeft) floating.style.left = nextLeft;
            if (floating.style.top !== nextTop) floating.style.top = nextTop;
        }
        function showTooltip(card, event, pin) {
            var tooltip = card.querySelector('.workshop-item-tooltip');
            if (!tooltip) return;
            var summary = card.querySelector('summary') || card;
            if (activeCard !== card) {
                hideTooltip(false);
                activeCard = card; activeSummary = summary; oldDescription = summary.getAttribute('aria-describedby');
                summary.setAttribute('aria-describedby', floating.id);
            }
            pinned = !!pin;
            floating.innerHTML = tooltip.innerHTML;
            floating.classList.add('is-visible');
            floating.classList.toggle('is-pinned', pinned);
            floating.setAttribute('aria-hidden', 'false');
            var viewportHeight = window.innerHeight || document.documentElement.clientHeight;
            floating.style.maxHeight = Math.max(100, viewportHeight - 24) + 'px';
            var rect = floating.getBoundingClientRect();
            cachedWidth = rect.width;
            cachedHeight = rect.height;
            if (event && typeof event.clientX === 'number') positionTooltip(event.clientX, event.clientY);
            else { var sRect = summary.getBoundingClientRect(); positionTooltip(sRect.left + sRect.width / 2, sRect.top + sRect.height / 2); }
        }
        root.addEventListener('mouseover', function (event) {
            var card = event.target.closest('[data-workshop-card], [data-workshop-slot]');
            if (card && (!pinned || activeCard === card)) showTooltip(card, event, !!card.open);
        });
        root.addEventListener('mousemove', function (event) {
            if (pinned) return;
            var card = event.target.closest('[data-workshop-card], [data-workshop-slot]');
            if (!card) return;
            if (activeCard !== card) showTooltip(card, event, false);
            else positionTooltip(event.clientX, event.clientY);
        });
        root.addEventListener('mouseout', function (event) { if (activeCard && !pinned && (!event.relatedTarget || !activeCard.contains(event.relatedTarget))) hideTooltip(false); });
        root.addEventListener('focusin', function (event) { var card = event.target.closest('[data-workshop-card], [data-workshop-slot]'); if (card) showTooltip(card, null, !!card.open); });
        root.addEventListener('focusout', function (event) { if (activeCard && !pinned && (!event.relatedTarget || !activeCard.contains(event.relatedTarget))) hideTooltip(false); });
        root.addEventListener('toggle', function (event) {
            var card = event.target;
            if (!card.matches('[data-workshop-card]')) return;
            if (card.open) {
                if (activeCard && activeCard !== card) activeCard.open = false;
                showTooltip(card, null, true);
            } else if (activeCard === card) hideTooltip(false);
        }, true);
        document.addEventListener('click', function (event) {
            var inspected = activeCard || pendingFocusCard;
            if (inspected && !inspected.contains(event.target) && !floating.contains(event.target)) hideTooltip(true);
        });
        document.addEventListener('keydown', function (event) { if (event.key === 'Escape') hideTooltip(true); });
        window.addEventListener('scroll', function () {
            var focused = document.activeElement;
            var summary = focused && focused.closest ? focused.closest('summary') : null;
            var card = summary ? summary.closest('[data-workshop-card]') : null;
            var repositionFocus = card && !pinned && (activeCard === card || pendingFocusCard === card);
            hideTooltip(true);
            if (!repositionFocus) return;
            // Focusing a summary may scroll it into view after focusin has shown its tooltip.
            // Reposition once layout settles, unless another interaction dismissed that inspection.
            var revision = tooltipRevision;
            pendingFocusCard = card;
            var reposition = function () {
                if (revision !== tooltipRevision) return;
                pendingFocusCard = null;
                if (document.activeElement === summary || summary.contains(document.activeElement)) showTooltip(card, null, false);
            };
            if (window.requestAnimationFrame) window.requestAnimationFrame(reposition);
            else window.setTimeout(reposition, 0);
        }, {passive: true});
        window.addEventListener('resize', function () { hideTooltip(true); });

        function chosenSlots() {
            return items.filter(function (input) { return input.checked && !input.disabled; }).map(function (input) { return input.value; });
        }
        function updateSelection() {
            var chosen = chosenSlots();
            items.forEach(function (input) {
                var item = input.closest('[data-workshop-slot]');
                if (item) {
                    item.classList.toggle('is-selected', input.checked && !input.disabled);
                    item.setAttribute('aria-checked', input.checked && !input.disabled ? 'true' : 'false');
                }
            });
            if (count) count.textContent = String(chosen.length);
            if (stageEmpty) stageEmpty.hidden = chosen.length > 0;
            if (staged) {
                if (activeCard && staged.contains(activeCard)) hideTooltip(true);
                staged.textContent = '';
                chosen.forEach(function (slot) {
                    var template = form.querySelector('[data-workshop-stage-template="' + slot + '"]');
                    if (template && template.content) staged.appendChild(template.content.cloneNode(true));
                });
            }
            if (selectionError) { selectionError.hidden = true; selectionError.textContent = ''; }
        }
        function clearRoleErrors() { roles.forEach(function (role) { role.setCustomValidity(''); }); }
        if (form) {
            form.addEventListener('change', function (event) {
                clearRoleErrors();
                if (event.target.matches('[data-workshop-binding]') && event.target.value !== '') {
                    items.forEach(function (input) { if (input.value === event.target.value && !input.disabled) input.checked = true; });
                } else if (event.target.matches('input[name="slots[]"]') && !event.target.checked) {
                    roles.forEach(function (role) { if (role.value === event.target.value) role.value = ''; });
                }
                updateSelection();
            });
            form.addEventListener('click', function (event) {
                var remove = event.target.closest('[data-workshop-remove]');
                if (remove) {
                    var slot = remove.getAttribute('data-workshop-remove');
                    items.forEach(function (input) { if (input.value === slot) input.checked = false; });
                    roles.forEach(function (role) { if (role.value === slot) role.value = ''; });
                    clearRoleErrors(); updateSelection();
                    return;
                }
                var slotItem = event.target.closest('[data-workshop-slot]');
                if (slotItem) {
                    if (event.target.closest('button, select, option, .workshop-remove-item')) return;
                    var input = slotItem.querySelector('input[name="slots[]"]');
                    if (!input || input.disabled) return;
                    event.preventDefault();
                    input.checked = !input.checked;
                    if (!input.checked) {
                        roles.forEach(function (role) { if (role.value === input.value) role.value = ''; });
                    }
                    clearRoleErrors(); updateSelection();
                }
            });
            form.addEventListener('keydown', function (event) {
                if (event.key === ' ' || event.key === 'Enter') {
                    var slotItem = event.target.closest('[data-workshop-slot]');
                    if (slotItem && !event.target.closest('button, select, option, .workshop-remove-item')) {
                        event.preventDefault();
                        var input = slotItem.querySelector('input[name="slots[]"]');
                        if (input && !input.disabled) {
                            input.checked = !input.checked;
                            if (!input.checked) {
                                roles.forEach(function (role) { if (role.value === input.value) role.value = ''; });
                            }
                            clearRoleErrors(); updateSelection();
                        }
                    }
                }
            });
            form.addEventListener('submit', function (event) {
                if (event.defaultPrevented) return;
                var selectedRoles = roles.map(function (role) { return role.value; }).filter(function (value) { return value !== ''; });
                var duplicate = selectedRoles.some(function (value, index) { return selectedRoles.indexOf(value) !== index; });
                if (duplicate || chosenSlots().length === 0) {
                    event.preventDefault();
                    var message = duplicate ? 'Choose a different warehouse item for each preserved item or donor.' : 'Select ingredients from your warehouse before mixing.';
                    if (selectionError) { selectionError.textContent = message; selectionError.hidden = false; }
                    if (duplicate) { roles.forEach(function (role) { role.setCustomValidity(message); }); if (roles[0]) roles[0].reportValidity(); }
                    return;
                }
                if (submitButton) { submitButton.disabled = true; submitButton.textContent = 'Mixing…'; }
                form.setAttribute('aria-busy', 'true');
            });
            try {
                var urlParams = new URLSearchParams(window.location.search);
                var preselectedSlot = urlParams.get('slot');
                if (preselectedSlot !== null && preselectedSlot !== '') {
                    items.forEach(function (input) {
                        if (input.value === preselectedSlot && !input.disabled) {
                            input.checked = true;
                            var slotItem = input.closest('[data-workshop-slot]');
                            if (slotItem) slotItem.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                        }
                    });
                }
            } catch (e) {}
            updateSelection();
        }
        window.addEventListener('pageshow', function () { if (submitButton) { submitButton.disabled = false; submitButton.innerHTML = submitLabel; } if (form) form.removeAttribute('aria-busy'); });

        var recipeSearch = root.querySelector('[data-workshop-recipe-filter]'), categoryFilter = root.querySelector('[data-workshop-category-filter]');
        var recipeCards = Array.prototype.slice.call(root.querySelectorAll('[data-workshop-recipe]'));
        var recipeCount = root.querySelector('[data-workshop-recipe-count]'), noRecipes = root.querySelector('[data-workshop-filter-empty]');
        function filterRecipes() {
            var query = recipeSearch ? recipeSearch.value.trim().toLowerCase() : '', category = categoryFilter ? categoryFilter.value : '', visible = 0;
            recipeCards.forEach(function (card) {
                var show = (!query || (card.getAttribute('data-workshop-search') || '').indexOf(query) !== -1) && (!category || card.getAttribute('data-workshop-category') === category);
                card.hidden = !show; if (show) visible++;
            });
            if (recipeCount) recipeCount.textContent = String(visible);
            if (noRecipes) noRecipes.hidden = visible > 0;
        }
        if (recipeSearch) recipeSearch.addEventListener('input', filterRecipes);
        if (categoryFilter) categoryFilter.addEventListener('change', filterRecipes);
        root.addEventListener('click', function (event) {
            var card = event.target.closest('[data-workshop-recipe]');
            if (!card || event.defaultPrevented || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || (event.button !== undefined && event.button !== 0)) return;
            // Anything a card uses to be inspected or chosen is left alone.
            // A card carries a <details> block for reading an item, so leaving
            // summary and details out of this guard meant clicking a card to
            // inspect it navigated to the Workbench instead of opening it.
            if (event.target.closest('a,button,summary,details,input,select,label')) return;
            var href = card.getAttribute('data-workshop-href');
            if (href) {
                event.preventDefault();
                window.location.assign(href);
            }
        });
        root.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' || event.key === ' ') {
                var card = event.target.closest('[data-workshop-recipe]');
                if (card && !event.target.closest('button, select, input')) {
                    event.preventDefault();
                    var href = card.getAttribute('data-workshop-href');
                    if (href) window.location.assign(href);
                }
            }
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
}());
