/**
 * Universal MU Online Item Market - Interactive Behaviors
 * Handles warehouse item selection, real-time fee calculation, dynamic viewport-clamped tooltips, and purchase modal.
 */
(function () {
    'use strict';

    /**
     * A key for one purchase intent, in the shape the ledger accepts.
     *
     * A browser that exposes no randomness gets an empty field instead, so the
     * server mints one per request. Reusing a key the page already spent would
     * be worse than having none: the next purchase would replay the previous
     * receipt.
     */
    function newIdempotencyKey(prefix) {
        try {
            if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
                var bytes = new Uint8Array(16);
                window.crypto.getRandomValues(bytes);
                var hex = '';
                for (var i = 0; i < bytes.length; i++) {
                    hex += ('0' + bytes[i].toString(16)).slice(-2);
                }
                return prefix + '-' + hex;
            }
        } catch (ignored) { /* No randomness here; the server keys the attempt. */ }
        return '';
    }

    /**
     * Give the form a key for the listing the player just opened.
     *
     * A key the field already holds would make the next purchase replay this
     * one, so it is never posted back. A source that keeps handing back the
     * same bytes leaves the field empty, which the server turns into a key of
     * its own: paying twice is recoverable, replaying a receipt is not.
     */
    function rotateIdempotencyKey(input, prefix) {
        if (!input) return;
        var key = newIdempotencyKey(prefix);
        for (var attempt = 0; key !== '' && key === input.value && attempt < 3; attempt++) {
            key = newIdempotencyKey(prefix);
        }
        input.value = (key === input.value) ? '' : key;
    }

    document.addEventListener('DOMContentLoaded', function () {
        // --- 0. Dynamic Viewport-Clamped Floating Tooltip ---
        var floatingTooltip = document.createElement('div');
        floatingTooltip.className = 'mu-floating-tooltip';
        floatingTooltip.setAttribute('role', 'tooltip');
        floatingTooltip.setAttribute('aria-hidden', 'true');
        document.body.appendChild(floatingTooltip);
        document.body.classList.add('mu-floating-tooltips-enabled');

        var activeTarget = null;
        var rafId = 0;
        var pendingX = 0;
        var pendingY = 0;
        var tipDimensions = { w: 260, h: 180, measured: false };

        var scheduleFrame = (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function')
            ? window.requestAnimationFrame.bind(window)
            : ((typeof setTimeout !== 'undefined') ? setTimeout : function (cb) { cb(); return 0; });
        var cancelFrame = (typeof window !== 'undefined' && typeof window.cancelAnimationFrame === 'function')
            ? window.cancelAnimationFrame.bind(window)
            : ((typeof clearTimeout !== 'undefined') ? clearTimeout : function () {});

        function updateTooltipGeometry() {
            if (!tipDimensions.measured && floatingTooltip.classList.contains('visible') && typeof floatingTooltip.getBoundingClientRect === 'function') {
                var rect = floatingTooltip.getBoundingClientRect();
                if (rect && rect.width > 0 && rect.height > 0) {
                    tipDimensions.w = rect.width;
                    tipDimensions.h = rect.height;
                    tipDimensions.measured = true;
                }
            }
        }

        function renderTooltip() {
            rafId = 0;
            if (!floatingTooltip.classList.contains('visible')) return;

            var pad = 12;
            var offsetX = 18;
            var offsetY = 18;
            var tipW = tipDimensions.w;
            var tipH = tipDimensions.h;
            var winW = window.innerWidth || (document.documentElement ? document.documentElement.clientWidth : 1280) || 1280;
            var winH = window.innerHeight || (document.documentElement ? document.documentElement.clientHeight : 800) || 800;

            var left = pendingX + offsetX;
            var top = pendingY + offsetY;

            // Flip to left if overflowing viewport right edge
            if (left + tipW + pad > winW) {
                left = pendingX - tipW - offsetX;
            }
            // Clamp left edge
            if (left < pad) {
                left = pad;
            }

            // Flip to above if overflowing viewport bottom edge
            if (top + tipH + pad > winH) {
                top = pendingY - tipH - offsetY;
            }
            // Clamp top edge
            if (top < pad) {
                top = pad;
            }

            floatingTooltip.style.left = Math.round(left) + 'px';
            floatingTooltip.style.top = Math.round(top) + 'px';
        }

        function positionTooltip(clientX, clientY) {
            pendingX = clientX;
            pendingY = clientY;
            if (rafId === 0) {
                rafId = scheduleFrame(renderTooltip);
            }
        }

        var tooltipTriggerSelector = '.mu-grid-item, .mu-card-visual, .mu-table-item-cell, .mu-market-card, .mu-card-tooltip-trigger, .mu-package-item-card, .mu-package-item-thumb, .mu-custom-preview-box, [data-mu-tooltip]';

        function resolveTooltipElement(target) {
            if (!target) return null;
            // Inline previews already display the complete tooltip. They must
            // not produce a second floating copy on hover or keyboard focus.
            if (target.closest('.ws-inline-tooltip, #wsModalTooltipContainer, #wsLiveTooltipContainer')) return null;
            return target.querySelector('.mu-item-tooltip')
                || (target.closest('.mu-market-card, .mu-grid-item, .mu-table-item-cell, .mu-package-item-card, [data-mu-tooltip]')
                    ? target.closest('.mu-market-card, .mu-grid-item, .mu-table-item-cell, .mu-package-item-card, [data-mu-tooltip]').querySelector('.mu-item-tooltip')
                    : null);
        }

        function showTooltip(target, e) {
            var tip = resolveTooltipElement(target);
            if (!tip) return;
            // A body-level tooltip cannot paint above a modal dialog's top layer.
            var host = target.closest('dialog[open]') || document.body;
            if (floatingTooltip.parentNode !== host) host.appendChild(floatingTooltip);

            activeTarget = target;
            floatingTooltip.innerHTML = tip.innerHTML;
            floatingTooltip.classList.add('visible');
            floatingTooltip.setAttribute('aria-hidden', 'false');
            tipDimensions.measured = false;
            updateTooltipGeometry();
            if (e && typeof e.clientX === 'number') {
                positionTooltip(e.clientX, e.clientY);
            } else {
                var rect = target.getBoundingClientRect();
                positionTooltip(rect.left + rect.width / 2, rect.top + rect.height / 2);
            }
        }

        function hideTooltip() {
            if (rafId !== 0) {
                cancelFrame(rafId);
                rafId = 0;
            }
            activeTarget = null;
            tipDimensions.measured = false;
            floatingTooltip.classList.remove('visible');
            floatingTooltip.setAttribute('aria-hidden', 'true');
            floatingTooltip.innerHTML = '';
        }

        document.addEventListener('mouseover', function (e) {
            var target = e.target.closest(tooltipTriggerSelector);
            if (target && resolveTooltipElement(target)) {
                showTooltip(target, e);
            }
        });

        document.addEventListener('mousemove', function (e) {
            if (activeTarget && (e.target.closest(tooltipTriggerSelector) === activeTarget || activeTarget.contains(e.target))) {
                positionTooltip(e.clientX, e.clientY);
            }
        }, { passive: true });

        document.addEventListener('mouseout', function (e) {
            if (activeTarget) {
                var related = e.relatedTarget;
                if (!related || !activeTarget.contains(related)) {
                    hideTooltip();
                }
            }
        });

        document.addEventListener('focusin', function (e) {
            var target = e.target.closest(tooltipTriggerSelector);
            if (target && resolveTooltipElement(target)) {
                showTooltip(target, null);
            }
        });

        document.addEventListener('focusout', function () {
            if (activeTarget) {
                hideTooltip();
            }
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') hideTooltip();
        });

        window.addEventListener('scroll', function () {
            if (activeTarget) {
                hideTooltip();
            }
        }, { passive: true });

        // --- 1. Sell Tab: Warehouse Grid Item Selection ---
        var gridItems = document.querySelectorAll('.mu-grid-item');
        var noSelection = document.getElementById('muNoSelectionNotice');
        var ineligibleNotice = document.getElementById('muIneligibleNotice');
        var ineligibleReason = document.getElementById('muIneligibleReasonText');
        var listingForm = document.getElementById('muListingForm');
        var slotInput = document.getElementById('muSelectedSlot');
        var titlePreview = document.getElementById('muSelectedItemTitle');
        var serialPreview = document.getElementById('muSelectedItemSerial');
        var priceInput = document.getElementById('muListPrice');
        var currSelect = document.getElementById('muListCurrency');
        var payoutBox = document.querySelector('.mu-payout-box');
        var feeDisplay = document.getElementById('muCalculatedFee');
        var payoutDisplay = document.getElementById('muCalculatedPayout');

        function updatePayout() {
            if (!priceInput || !currSelect || !feeDisplay || !payoutDisplay) return;
            var price = parseInt(priceInput.value, 10);
            if (isNaN(price) || price < 0) price = 0;
            var feePercent = payoutBox ? parseInt(payoutBox.dataset.feePercent, 10) || 5 : 5;
            var fee = Math.floor(price * (feePercent / 100));
            var payout = Math.max(0, price - fee);
            var curr = currSelect.value || 'ZEN';

            feeDisplay.textContent = fee.toLocaleString() + ' ' + curr;
            payoutDisplay.textContent = payout.toLocaleString() + ' ' + curr;
        }

        if (priceInput) {
            priceInput.addEventListener('input', updatePayout);
        }
        if (currSelect) {
            currSelect.addEventListener('change', updatePayout);
        }

        gridItems.forEach(function (item) {
            item.addEventListener('click', function () {
                var isEligible = item.dataset.eligible === '1';

                gridItems.forEach(function (el) { el.classList.remove('selected'); });
                item.classList.add('selected');

                if (!isEligible) {
                    if (noSelection) noSelection.style.display = 'none';
                    if (listingForm) listingForm.style.display = 'none';
                    if (ineligibleNotice) {
                        ineligibleNotice.style.display = 'flex';
                        if (ineligibleReason) {
                            ineligibleReason.textContent = item.dataset.reason || 'This item cannot be listed.';
                        }
                    }
                    return;
                }

                if (noSelection) noSelection.style.display = 'none';
                if (ineligibleNotice) ineligibleNotice.style.display = 'none';
                if (listingForm) listingForm.style.display = 'block';

                if (slotInput) slotInput.value = item.dataset.slot || '';
                if (titlePreview) titlePreview.textContent = item.dataset.name || 'Selected Item';
                if (serialPreview) serialPreview.textContent = 'Serial: ' + (item.dataset.serial || 'N/A');

                var imgBox = document.getElementById('muSelectedItemImgBox');
                var imgElem = document.getElementById('muSelectedItemImg');
                if (imgBox && imgElem) {
                    if (item.dataset.image) {
                        imgElem.src = item.dataset.image;
                        if (window.CommerceImages && item.dataset.imageAsset) {
                            try { window.CommerceImages.apply(imgElem, JSON.parse(item.dataset.imageAsset)); } catch (error) { /* Keep the server-rendered URL. */ }
                        }
                        imgBox.style.display = 'flex';
                    } else {
                        imgBox.style.display = 'none';
                    }
                }

                updatePayout();
            });
        });

        // Auto-select requested slot if provided in URL query (e.g. from Warehouse inspector)
        try {
            var urlParams = new URLSearchParams(window.location.search);
            var preselectedSlot = urlParams.get('slot');
            if (preselectedSlot !== null && preselectedSlot !== '') {
                var targetItem = Array.from(gridItems).find(function (el) {
                    return el.dataset.slot === preselectedSlot;
                });
                if (targetItem) {
                    targetItem.click();
                    targetItem.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }
        } catch (e) {}

        // --- 2. Browse Tab: Purchase Modal Dialog ---
        var buyModal = document.getElementById('mu-buy-modal');
        var modalListingId = document.getElementById('modalListingId');
        var modalItemName = document.getElementById('modalItemName');
        var modalItemPrice = document.getElementById('modalItemPrice');
        var modalSeller = document.getElementById('modalSeller');
        var modalPinGroup = document.getElementById('modalPinGroup');
        var modalPinInput = document.getElementById('modalPinInput');
        var modalClose = document.getElementById('muBuyModalClose');
        var modalCancel = document.getElementById('muBuyModalCancel');
        var modalIdempotencyKey = document.getElementById('muBuyIdempotencyKey');

        var openButtons = document.querySelectorAll('.mu-open-buy-modal');
        openButtons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!buyModal) return;

                var id = btn.dataset.listingId;
                var name = btn.dataset.itemName;
                var price = btn.dataset.price;
                var seller = btn.dataset.seller;
                var isPrivate = btn.dataset.isPrivate === '1';

                // Only a different listing is another intent. Opening the
                // listing the modal already shows is a retry, and a retry has
                // to replay one purchase rather than pay for a second one.
                if (modalListingId && modalListingId.value !== id) {
                    rotateIdempotencyKey(modalIdempotencyKey, 'market');
                }
                if (modalListingId) modalListingId.value = id;
                if (modalItemName) modalItemName.textContent = name;
                if (modalItemPrice) modalItemPrice.textContent = price;
                if (modalSeller) modalSeller.textContent = seller;

                if (modalPinGroup && modalPinInput) {
                    if (isPrivate) {
                        modalPinGroup.style.display = 'block';
                        modalPinInput.required = true;
                        modalPinInput.value = '';
                    } else {
                        modalPinGroup.style.display = 'none';
                        modalPinInput.required = false;
                        modalPinInput.value = '';
                    }
                }

                if (typeof buyModal.showModal === 'function') {
                    buyModal.showModal();
                } else {
                    buyModal.setAttribute('open', '');
                }
            });
        });

        function closeModal() {
            if (!buyModal) return;
            if (typeof buyModal.close === 'function') {
                buyModal.close();
            } else {
                buyModal.removeAttribute('open');
            }
        }

        if (modalClose) modalClose.addEventListener('click', closeModal);
        if (modalCancel) modalCancel.addEventListener('click', closeModal);

        if (buyModal) {
            buyModal.addEventListener('click', function (e) {
                var rect = buyModal.getBoundingClientRect();
                var isInDialog = (rect.top <= e.clientY && e.clientY <= rect.top + rect.height &&
                    rect.left <= e.clientX && e.clientX <= rect.left + rect.width);
                if (!isInDialog) {
                    closeModal();
                }
            });
        }

        // --- 4. Browse Search Engine: Excellent Options Accordion & Checkbox Sync ---
        var excToggle = document.getElementById('muExcPanelToggle');
        var excBody = document.getElementById('muExcPanelBody');
        var excIcon = document.getElementById('muExcToggleIcon');
        var excPanel = document.querySelector('.mu-exc-panel');

        if (excToggle && excBody) {
            excToggle.addEventListener('click', function () {
                var isOpen = excBody.style.display !== 'none';
                if (isOpen) {
                    excBody.style.display = 'none';
                    if (excPanel) excPanel.classList.remove('open');
                    if (excIcon) {
                        excIcon.classList.remove('fa-chevron-up');
                        excIcon.classList.add('fa-chevron-down');
                    }
                } else {
                    excBody.style.display = 'block';
                    if (excPanel) excPanel.classList.add('open');
                    if (excIcon) {
                        excIcon.classList.remove('fa-chevron-down');
                        excIcon.classList.add('fa-chevron-up');
                    }
                }
            });

            excToggle.addEventListener('keydown', function (e) {
                if (e.key === 'Enter' || e.key === ' ') {
                    e.preventDefault();
                    excToggle.click();
                }
            });
        }

        var excCheckboxes = document.querySelectorAll('.mu-exc-checkbox-label input[type="checkbox"]');
        excCheckboxes.forEach(function (cb) {
            cb.addEventListener('change', function () {
                var parentLabel = cb.closest('.mu-exc-checkbox-label');
                if (parentLabel) {
                    if (cb.checked) {
                        parentLabel.classList.add('checked');
                    } else {
                        parentLabel.classList.remove('checked');
                    }
                }
            });
        });

        var clearExcBtn = document.getElementById('muClearExcOpts');
        if (clearExcBtn) {
            clearExcBtn.addEventListener('click', function () {
                excCheckboxes.forEach(function (cb) {
                    cb.checked = false;
                    var parentLabel = cb.closest('.mu-exc-checkbox-label');
                    if (parentLabel) parentLabel.classList.remove('checked');
                });
                var excMin = document.getElementById('filter-exc-min');
                if (excMin) excMin.value = '';
                var excMatch = document.getElementById('filter-exc-match');
                if (excMatch) excMatch.value = 'all';
            });
        }

        var clearNameBtn = document.getElementById('muClearNameBtn');
        var filterNameInput = document.getElementById('filter-name');
        if (clearNameBtn && filterNameInput) {
            clearNameBtn.addEventListener('click', function () {
                filterNameInput.value = '';
                clearNameBtn.style.display = 'none';
                filterNameInput.focus();
            });
        }
    });
})();
