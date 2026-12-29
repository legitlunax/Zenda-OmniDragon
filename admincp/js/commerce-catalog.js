/**
 * Commerce Core: Catalog Items & Media Manager
 * Fused item preview, image management (upload & reference gallery), and property edition.
 */
(function() {
    'use strict';

    function $(selector, context) {
        return (context || document).querySelector(selector);
    }

    function $$(selector, context) {
        return Array.from((context || document).querySelectorAll(selector));
    }

    // Modal helpers
    function showModal(id) {
        var el = document.getElementById(id);
        if (el) {
            el.style.display = 'block';
            document.body.classList.add('commerce-modal-open');
        }
    }

    function hideModal(id) {
        var el = document.getElementById(id);
        if (el) {
            el.style.display = 'none';
            if (!document.querySelector('.commerce-modal[style*="display: block"]')) {
                document.body.classList.remove('commerce-modal-open');
            }
        }
    }

    function hideAllModals() {
        $$('.commerce-modal').forEach(function(el) {
            el.style.display = 'none';
        });
        document.body.classList.remove('commerce-modal-open');
    }

    // Filter table rows (Debounced & RAF-batched)
    var filterDebounceTimer = 0;
    function debounceTableFilter() {
        if (filterDebounceTimer) {
            clearTimeout(filterDebounceTimer);
        }
        filterDebounceTimer = setTimeout(function () {
            if (typeof window !== 'undefined' && typeof window.requestAnimationFrame === 'function') {
                window.requestAnimationFrame(applyTableFilter);
            } else {
                applyTableFilter();
            }
        }, 60);
    }

    function applyTableFilter() {
        var textInput = document.getElementById('catalog-filter-text');
        var catSelect = document.getElementById('catalog-filter-category');
        var query = textInput ? textInput.value.toLowerCase().trim() : '';
        var cat = catSelect ? catSelect.value : '';

        var tbody = document.querySelector('#catalog-items-table tbody');
        if (!tbody) return;

        var rows = tbody.children;
        var len = rows.length;
        var visibleCount = 0;

        for (var i = 0; i < len; i++) {
            var row = rows[i];
            var searchData = row._searchData;
            if (searchData === undefined) {
                searchData = row._searchData = (row.getAttribute('data-search') || '').toLowerCase();
            }
            var rowCat = row._cat;
            if (rowCat === undefined) {
                rowCat = row._cat = row.getAttribute('data-category') || '';
            }

            var matchesText = !query || searchData.indexOf(query) !== -1;
            var matchesCat = cat === '' || rowCat === cat;

            if (matchesText && matchesCat) {
                if (row.style.display !== '') row.style.display = '';
                visibleCount++;
            } else {
                if (row.style.display !== 'none') row.style.display = 'none';
            }
        }

        var countBadge = document.getElementById('catalog-visible-count');
        if (countBadge) {
            countBadge.textContent = visibleCount;
        }
    }

    // Gallery state
    var galleryState = {
        group: 0,
        index: 0,
        offset: 0,
        limit: 48,
        selectedPath: null,
        loading: false
    };

    function galleryUrl(parameters) {
        var modal = document.getElementById('modal-gallery');
        var endpoint = modal.getAttribute('data-gallery-url');
        var url = new URL(endpoint, window.location.href);
        Object.keys(parameters).forEach(function(key) {
            url.searchParams.set(key, parameters[key]);
        });
        return url.href;
    }

    function loadGallery(offset) {
        if (galleryState.loading) return;
        galleryState.loading = true;
        galleryState.offset = Math.max(0, offset || 0);

        var grid = document.getElementById('gallery-grid');
        if (grid) {
            grid.innerHTML = '<div class="text-center py-5 text-muted"><i class="fas fa-spinner fa-spin mr-1"></i> Loading gallery assets...</div>';
        }

        var catSelect = document.getElementById('gallery-cat-select');
        var collSelect = document.getElementById('gallery-coll-select');
        var searchInput = document.getElementById('gallery-search-input');

        var cat = catSelect ? catSelect.value : '-1';
        var coll = collSelect ? collSelect.value : '';
        var q = searchInput ? searchInput.value.trim() : '';

        var url = galleryUrl({gallery_api: '1', limit: galleryState.limit, offset: galleryState.offset});

        if (cat !== '' && cat !== '-1') {
            url += '&category=' + encodeURIComponent(cat);
        }
        if (coll) {
            url += '&collection=' + encodeURIComponent(coll);
        }
        if (q) {
            url += '&q=' + encodeURIComponent(q);
        }

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } })
            .then(function(res) {
                return res.text().then(function(text) {
                    var parsed = null;
                    try {
                        parsed = JSON.parse(text);
                    } catch (e) {
                        if (!res.ok) {
                            throw new Error('HTTP ' + res.status + (res.statusText ? (' ' + res.statusText) : ''));
                        }
                        var preview = text.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
                        if (preview.length > 80) preview = preview.substring(0, 80) + '...';
                        throw new Error(preview ? ('Unexpected response: ' + preview) : 'Invalid server response');
                    }
                    if (!res.ok) {
                        throw new Error(parsed && parsed.error ? parsed.error : ('HTTP ' + res.status));
                    }
                    if (parsed && parsed.error) {
                        throw new Error(parsed.error);
                    }
                    return parsed;
                });
            })
            .then(function(data) {
                galleryState.loading = false;
                renderGallery(data);
            })
            .catch(function(err) {
                galleryState.loading = false;
                if (grid) {
                    grid.innerHTML = '<div class="alert alert-warning m-3"><i class="fas fa-exclamation-triangle mr-1"></i> Failed to load gallery assets: ' + escapeHtml(err.message || 'Unknown error') + '</div>';
                }
            });
    }

    function renderGallery(data) {
        var grid = document.getElementById('gallery-grid');
        if (!grid) return;

        var items = data.items || [];
        var total = data.total || 0;

        if (!items.length) {
            grid.innerHTML = '<div class="text-center py-5 text-muted"><i class="fas fa-folder-open fa-2x mb-2 d-block"></i> No matching images found in WebShop Reference. Try broadening your search or selecting "All Categories".</div>';
            renderPagination(0, 0, 0);
            return;
        }

        var html = '<div class="commerce-gallery-cards">';
        items.forEach(function(item) {
            var thumbUrl = galleryUrl({gallery_thumb: '1', file: item.p});
            var isSelected = galleryState.selectedPath === item.p;
            html += '<div class="commerce-gallery-card' + (isSelected ? ' is-selected' : '') + '" data-path="' + escapeHtml(item.p) + '" data-name="' + escapeHtml(item.n) + '" data-coll="' + escapeHtml(item.c) + '">';
            html += '  <div class="commerce-gallery-card-thumb"><img src="' + escapeHtml(thumbUrl) + '" alt="' + escapeHtml(item.n) + '" loading="lazy"></div>';
            html += '  <div class="commerce-gallery-card-meta">';
            html += '    <span class="commerce-gallery-card-name" title="' + escapeHtml(item.n) + '">' + escapeHtml(item.n) + '</span>';
            html += '    <small class="commerce-gallery-card-coll" title="' + escapeHtml(item.c) + '">' + escapeHtml(item.c) + '</small>';
            html += '  </div>';
            html += '</div>';
        });
        html += '</div>';

        grid.innerHTML = html;
        renderPagination(total, galleryState.offset, galleryState.limit);
    }

    function renderPagination(total, offset, limit) {
        var pager = document.getElementById('gallery-pagination');
        if (!pager) return;

        if (total <= limit) {
            pager.innerHTML = '<small class="text-muted">' + total + ' asset(s) found</small>';
            return;
        }

        var currentPage = Math.floor(offset / limit) + 1;
        var totalPages = Math.ceil(total / limit);

        var html = '<div class="d-flex align-items-center justify-content-between w-100">';
        html += '<small class="text-muted">Showing ' + (offset + 1) + '–' + Math.min(total, offset + limit) + ' of ' + total + ' assets</small>';
        html += '<div class="btn-group btn-group-sm">';

        if (offset > 0) {
            html += '<button type="button" class="btn btn-outline-secondary btn-sm" id="gallery-prev-btn"><i class="fas fa-chevron-left mr-1"></i> Prev</button>';
        } else {
            html += '<button type="button" class="btn btn-outline-secondary btn-sm" disabled><i class="fas fa-chevron-left mr-1"></i> Prev</button>';
        }

        html += '<span class="btn btn-outline-secondary btn-sm disabled font-weight-bold">' + currentPage + ' / ' + totalPages + '</span>';

        if (offset + limit < total) {
            html += '<button type="button" class="btn btn-outline-secondary btn-sm" id="gallery-next-btn">Next <i class="fas fa-chevron-right ml-1"></i></button>';
        } else {
            html += '<button type="button" class="btn btn-outline-secondary btn-sm" disabled>Next <i class="fas fa-chevron-right ml-1"></i></button>';
        }

        html += '</div></div>';
        pager.innerHTML = html;

        var prevBtn = document.getElementById('gallery-prev-btn');
        if (prevBtn) {
            prevBtn.addEventListener('click', function() {
                loadGallery(offset - limit);
            });
        }
        var nextBtn = document.getElementById('gallery-next-btn');
        if (nextBtn) {
            nextBtn.addEventListener('click', function() {
                loadGallery(offset + limit);
            });
        }
    }

    function selectGalleryCard(card) {
        $$('.commerce-gallery-card').forEach(function(c) {
            c.classList.remove('is-selected');
        });
        card.classList.add('is-selected');

        var path = card.getAttribute('data-path');
        var name = card.getAttribute('data-name');
        var coll = card.getAttribute('data-coll');

        galleryState.selectedPath = path;

        var applyInput = document.getElementById('gallery_apply_path');
        if (applyInput) applyInput.value = path;

        var nameEl = document.getElementById('gallery-selected-name');
        if (nameEl) nameEl.textContent = name;

        var pathEl = document.getElementById('gallery-selected-path');
        if (pathEl) pathEl.textContent = coll + ' / ' + name;

        var previewEl = document.getElementById('gallery-selected-preview');
        if (previewEl) {
            var thumbUrl = galleryUrl({gallery_thumb: '1', file: path});
            previewEl.innerHTML = '<img src="' + escapeHtml(thumbUrl) + '" alt="' + escapeHtml(name) + '" style="max-width:40px;max-height:40px;object-fit:contain;">';
        }

        var applyBtn = document.getElementById('gallery-apply-btn');
        if (applyBtn) {
            applyBtn.removeAttribute('disabled');
        }
    }

    function escapeHtml(text) {
        if (!text) return '';
        var map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
        return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    // Initialize DOM handlers
    document.addEventListener('DOMContentLoaded', function() {
        // Table filtering (debounced)
        var filterText = document.getElementById('catalog-filter-text');
        if (filterText) {
            filterText.addEventListener('input', debounceTableFilter, { passive: true });
        }
        var filterCat = document.getElementById('catalog-filter-category');
        if (filterCat) {
            filterCat.addEventListener('change', debounceTableFilter, { passive: true });
        }

        // Global click delegation for catalog actions
        document.addEventListener('click', function(e) {
            var target = e.target.closest('[data-catalog-action]');
            if (!target) return;

            var action = target.getAttribute('data-catalog-action');

            if (action === 'upload-img') {
                e.preventDefault();
                var group = parseInt(target.getAttribute('data-group'), 10) || 0;
                var index = parseInt(target.getAttribute('data-index'), 10) || 0;
                var name = target.getAttribute('data-name') || '';

                var upGroup = document.getElementById('upload_item_group');
                var upIndex = document.getElementById('upload_item_index');
                var upTitle = document.getElementById('upload_item_title');
                var upGrpLbl = document.getElementById('upload_group_label');
                var upIdxLbl = document.getElementById('upload_index_label');

                if (upGroup) upGroup.value = group;
                if (upIndex) upIndex.value = index;
                if (upTitle) upTitle.textContent = name;
                if (upGrpLbl) upGrpLbl.textContent = group;
                if (upIdxLbl) upIdxLbl.textContent = index;

                var fileInp = document.getElementById('upload_file_input');
                if (fileInp) fileInp.value = '';

                showModal('modal-upload-image');
            } else if (action === 'gallery-img') {
                e.preventDefault();
                var g = parseInt(target.getAttribute('data-group'), 10) || 0;
                var i = parseInt(target.getAttribute('data-index'), 10) || 0;
                var n = target.getAttribute('data-name') || '';

                galleryState.group = g;
                galleryState.index = i;
                galleryState.selectedPath = null;

                var gGrpLbl = document.getElementById('gallery_target_group');
                var gIdxLbl = document.getElementById('gallery_target_index');
                var gTitle = document.getElementById('gallery_target_title');
                var gAppGrp = document.getElementById('gallery_apply_group');
                var gAppIdx = document.getElementById('gallery_apply_index');
                var gAppPath = document.getElementById('gallery_apply_path');

                if (gGrpLbl) gGrpLbl.textContent = g;
                if (gIdxLbl) gIdxLbl.textContent = i;
                if (gTitle) gTitle.textContent = n;
                if (gAppGrp) gAppGrp.value = g;
                if (gAppIdx) gAppIdx.value = i;
                if (gAppPath) gAppPath.value = '';

                // Reset selected preview
                var selName = document.getElementById('gallery-selected-name');
                if (selName) selName.textContent = 'No image selected';
                var selPath = document.getElementById('gallery-selected-path');
                if (selPath) selPath.textContent = '';
                var selPrev = document.getElementById('gallery-selected-preview');
                if (selPrev) selPrev.innerHTML = '<span class="text-muted" style="font-size:10px;">None</span>';
                var applyBtn = document.getElementById('gallery-apply-btn');
                if (applyBtn) applyBtn.setAttribute('disabled', 'disabled');

                // Pre-select category in gallery dropdown
                var catSelect = document.getElementById('gallery-cat-select');
                if (catSelect) {
                    catSelect.value = String(g);
                }
                var searchInput = document.getElementById('gallery-search-input');
                if (searchInput) searchInput.value = '';

                showModal('modal-gallery');
                loadGallery(0);
            } else if (action === 'edit-item') {
                e.preventDefault();
                var rawData = target.getAttribute('data-item');
                var versionId = parseInt(target.getAttribute('data-version'), 10) || 1;
                if (!rawData) return;

                var item = {};
                try {
                    item = JSON.parse(rawData);
                } catch (err) {
                    return;
                }

                var itemGroup = parseInt(item.item_group !== undefined ? item.item_group : item.group, 10) || 0;
                var itemIndex = parseInt(item.item_index !== undefined ? item.item_index : item.index, 10) || 0;

                var eVer = document.getElementById('edit_version_id');
                var eGrp = document.getElementById('edit_item_group');
                var eIdx = document.getElementById('edit_item_index');
                var eName = document.getElementById('edit_name');
                var eWidth = document.getElementById('edit_width');
                var eHeight = document.getElementById('edit_height');
                var eLvl = document.getElementById('edit_max_level');
                var eDur = document.getElementById('edit_max_durability');
                var eSlot = document.getElementById('edit_slot');
                var eTag = document.getElementById('edit_version_tag');

                if (eVer) eVer.value = versionId;
                if (eGrp) eGrp.value = itemGroup;
                if (eIdx) eIdx.value = itemIndex;
                if (eName) eName.value = item.name || '';
                if (eWidth) eWidth.value = item.width || 1;
                if (eHeight) eHeight.value = item.height || 1;
                if (eLvl) eLvl.value = item.max_level !== undefined ? item.max_level : 15;
                if (eDur) eDur.value = item.max_durability !== undefined ? item.max_durability : 120;
                if (eSlot) eSlot.value = item.slot !== undefined ? item.slot : -1;
                if (eTag) eTag.value = 'v' + versionId + '-rev-' + itemGroup + '_' + itemIndex;

                var eTitle = document.getElementById('edit_item_title');
                var eGLbl = document.getElementById('edit_group_label');
                var eILbl = document.getElementById('edit_index_label');
                var eVLbl = document.getElementById('edit_version_label');

                if (eTitle) eTitle.textContent = item.name || '';
                if (eGLbl) eGLbl.textContent = itemGroup;
                if (eILbl) eILbl.textContent = itemIndex;
                if (eVLbl) eVLbl.textContent = versionId;

                showModal('modal-edit-item');
            } else if (action === 'close-modal') {
                e.preventDefault();
                var modalId = target.getAttribute('data-target-modal');
                if (modalId) {
                    hideModal(modalId);
                } else {
                    hideAllModals();
                }
            }
        });

        // Gallery card selection click delegation
        var grid = document.getElementById('gallery-grid');
        if (grid) {
            grid.addEventListener('click', function(e) {
                var card = e.target.closest('.commerce-gallery-card');
                if (!card) return;
                selectGalleryCard(card);
            });
            grid.addEventListener('dblclick', function(e) {
                var card = e.target.closest('.commerce-gallery-card');
                if (!card) return;
                selectGalleryCard(card);
                var form = document.getElementById('gallery_apply_form') ||
                    (document.querySelector('input[name="commerce_action"][value="apply_gallery_image"]') ? document.querySelector('input[name="commerce_action"][value="apply_gallery_image"]').closest('form') : null);
                if (form) form.submit();
            });
        }

        // Gallery filters change handlers
        var gCatSel = document.getElementById('gallery-cat-select');
        if (gCatSel) {
            gCatSel.addEventListener('change', function() {
                loadGallery(0);
            });
        }
        var gCollSel = document.getElementById('gallery-coll-select');
        if (gCollSel) {
            gCollSel.addEventListener('change', function() {
                loadGallery(0);
            });
        }
        var gSearchBtn = document.getElementById('gallery-search-btn');
        if (gSearchBtn) {
            gSearchBtn.addEventListener('click', function() {
                loadGallery(0);
            });
        }
        var gSearchInp = document.getElementById('gallery-search-input');
        if (gSearchInp) {
            gSearchInp.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    loadGallery(0);
                }
            });
        }

        // Close modals on Escape key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' || e.keyCode === 27) {
                hideAllModals();
            }
        });
    });
})();


/* Commerce Core: the Products & Packages editor.
 *
 * The server answers every question about validity, tooltips and prices.
 * This file moves values around and shows what the server said: it never
 * decides whether a draft is valid, never renders a tooltip of its own and
 * never saves anything by itself.
 */
(function () {
    'use strict';

    // The editor is an enhancement. A page without it has nothing to do
    // here, so the script leaves that page alone.
    if (!document.querySelectorAll('.commerce-catalog').length) return;

    function $(selector, scope) { return (scope || document).querySelector(selector); }
    function $$(selector, scope) { return Array.prototype.slice.call((scope || document).querySelectorAll(selector)); }
    function escapeHtml(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }
    function escapeRegExp(value) { return String(value).replace(/[.*+?^$|()[\]{}\\]/g, '\\$&'); }
    function debounce(callback, delay) {
        var timer = null;
        return function () {
            var args = arguments, self = this;
            if (timer) clearTimeout(timer);
            timer = setTimeout(function () { timer = null; callback.apply(self, args); }, delay);
        };
    }

    // ------------------------------------------------------------ the preview

    var previewSequence = { product: 0, package: 0 };

    function setPreviewState(node, tone, text) {
        if (!node) return;
        node.innerHTML = '<span class="commerce-catalog-badge' + (tone ? ' ' + tone : '') + '">' + escapeHtml(text) + '</span>';
    }

    function renderPreviewErrors(node, messages) {
        if (!node) return;
        var list = (messages || []).filter(function (message) { return !!message; });
        if (!list.length) {
            node.hidden = true;
            node.innerHTML = '';
            return;
        }
        node.hidden = false;
        node.innerHTML = list.map(function (message) {
            return '<li>' + escapeHtml(message) + '</li>';
        }).join('');
    }

    function requestPreview(form, kind, apply) {
        var endpoint = form.getAttribute('data-catalog-preview');
        if (!endpoint) return;
        // Every request carries a number. A slow answer for an older draft
        // must never overwrite the answer for the draft on screen.
        var sequence = ++previewSequence[kind];
        var data = new FormData(form);
        data.set('kind', kind);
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
                return parsed.preview || {};
            });
        }).then(function (preview) {
            if (sequence !== previewSequence[kind]) return;
            apply(preview, null);
        }).catch(function (error) {
            if (sequence !== previewSequence[kind]) return;
            apply(null, error && error.message ? error.message : 'The preview could not be reached.');
        });
    }

    // ------------------------------------------------------- the product form

    var productForm = document.getElementById('commerce-catalog-product-form');
    if (productForm) {
        var productTooltip = document.getElementById('commerce-catalog-preview-tooltip');
        var productImage = document.getElementById('commerce-catalog-preview-image');
        var productState = document.getElementById('commerce-catalog-preview-state');
        var productErrors = document.getElementById('commerce-catalog-preview-errors');
        var productName = document.getElementById('commerce-catalog-preview-name');
        var productItem = document.getElementById('commerce-catalog-preview-item');
        var productOptions = document.getElementById('commerce-catalog-preview-options');
        var productSize = document.getElementById('commerce-catalog-preview-size');

        var refreshProduct = debounce(function () {
            setPreviewState(productState, '', 'Checking...');
            requestPreview(productForm, 'product', function (preview, error) {
                if (!preview) {
                    setPreviewState(productState, 'is-warn', 'Preview unavailable');
                    renderPreviewErrors(productErrors, [error]);
                    return;
                }
                if (productTooltip) {
                    // The markup comes from the server's own tooltip service.
                    productTooltip.innerHTML = preview.tooltip_html || '<p class="commerce-catalog-hint">This item has no preview yet.</p>';
                }
                if (productImage) {
                    var source = preview.image_asset ? preview.image_asset.url : (preview.image || '');
                    if (source) {
                        productImage.src = source;
                        if (window.CommerceImages && preview.image_asset) window.CommerceImages.apply(productImage, preview.image_asset);
                        productImage.alt = preview.name || '';
                        productImage.style.display = '';
                    } else {
                        productImage.removeAttribute('src');
                        productImage.style.display = 'none';
                    }
                }
                if (productName) productName.textContent = preview.name || '-';
                if (productItem) productItem.textContent = preview.group_index || '-';
                if (productOptions) productOptions.textContent = (preview.options && preview.options.length) ? preview.options.join(', ') : 'Plain item';
                if (productSize) productSize.textContent = preview.dimensions || '-';
                setPreviewState(productState, preview.valid ? 'is-ok' : 'is-warn', preview.valid ? 'Valid draft' : 'Needs attention');
                renderPreviewErrors(productErrors, (preview.errors || []).concat(preview.warnings || []));
            });
        }, 300);

        productForm.addEventListener('input', refreshProduct);
        productForm.addEventListener('change', refreshProduct);

        // The item picker writes into the group and index fields, which stay
        // editable for an item the catalogue does not list.
        var picker = $('[data-catalog-item-picker]', productForm);
        var groupField = document.getElementById('cf_item_group');
        var indexField = document.getElementById('cf_item_index');
        if (picker && groupField && indexField) {
            picker.addEventListener('change', function () {
                var parts = String(picker.value || '').split(':');
                if (parts.length !== 2) return;
                groupField.value = parts[0];
                indexField.value = parts[1];
                productForm.dispatchEvent(new Event('input', { bubbles: true }));
            });
        }
        var pickerSearch = document.getElementById('catalog-item-search');
        if (pickerSearch && picker) {
            var filterPicker = debounce(function () {
                var needle = pickerSearch.value.trim().toLowerCase();
                for (var index = 0; index < picker.options.length; index++) {
                    var option = picker.options[index];
                    if (!option.value) continue;
                    var name = (option.getAttribute('data-name') || option.textContent || '').toLowerCase();
                    var match = !needle || name.indexOf(needle) !== -1;
                    if (option.hidden !== !match) option.hidden = !match;
                    if (option.disabled !== !match) option.disabled = !match;
                }
            }, 60);
            pickerSearch.addEventListener('input', filterPicker, { passive: true });
        }
    }

    // ------------------------------------------------------- the package form

    var packageForm = document.getElementById('commerce-catalog-package-form');
    if (packageForm) {
        var membersBox = $('[data-catalog-members]', packageForm);
        var packageSummary = document.getElementById('commerce-catalog-package-summary');
        var packageMembers = document.getElementById('commerce-catalog-package-members');
        var packageErrors = document.getElementById('commerce-catalog-package-errors');
        var packageCounter = $('[data-catalog-member-count]', packageForm);

        var productOptionsHtml = '';
        var firstProduct = $('[data-catalog-member-product]', packageForm);
        if (firstProduct) {
            productOptionsHtml = Array.prototype.map.call(firstProduct.options, function (option) {
                return '<option value="' + escapeHtml(option.value) + '">' + escapeHtml(option.textContent) + '</option>';
            }).join('');
        }

        function memberField(index, role, label, value, type, extra) {
            return '<div class="commerce-catalog-field"><label for="cf_member_' + role + '_' + index + '">' + escapeHtml(label) + '</label>'
                + '<input class="form-control" id="cf_member_' + role + '_' + index + '" name="members[' + index + '][' + role + ']"'
                + ' type="' + escapeHtml(type) + '" value="' + escapeHtml(value) + '"' + (extra || '') + '></div>';
        }
        function memberSwitch(index, role, label) {
            return '<div class="commerce-catalog-field"><label for="cf_member_' + role + '_' + index + '">' + escapeHtml(label) + '</label>'
                + '<select class="form-select" id="cf_member_' + role + '_' + index + '" name="members[' + index + '][' + role + ']">'
                + '<option value="1">Enabled</option><option value="0" selected>Disabled</option></select></div>';
        }
        // The ancient option is a type, and the server owns the list of the
        // types it knows. The page hands the choices over, so a member added
        // in the browser offers the same types the saved member offers.
        function ancientChoices() {
            var box = $('[data-catalog-members]', packageForm);
            var raw = box ? box.getAttribute('data-catalog-ancient-choices') : '';
            if (!raw) return { '0': 'None' };
            try {
                var parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object') return parsed;
            } catch (error) {
                // The page did not hand the choices over; the fallback below
                // still refuses to offer a type the platform does not know.
            }
            return { '0': 'None' };
        }
        function memberSelect(index, role, label, choices) {
            var options = Object.keys(choices).map(function (value) {
                return '<option value="' + escapeHtml(value) + '">' + escapeHtml(choices[value]) + '</option>';
            }).join('');
            return '<div class="commerce-catalog-field"><label for="cf_member_' + role + '_' + index + '">' + escapeHtml(label) + '</label>'
                + '<select class="form-select" id="cf_member_' + role + '_' + index + '" name="members[' + index + '][' + role + ']">'
                + options + '</select></div>';
        }
        function memberCardHtml(index, source) {
            return '<fieldset class="commerce-catalog-member" data-catalog-member>'
                + '<legend>Member ' + (index + 1) + '</legend>'
                + '<input type="hidden" name="members[' + index + '][skip]" value="0">'
                + '<input type="hidden" name="members[' + index + '][include]" value="1">'
                + '<div class="commerce-catalog-member-head">'
                + '<div class="commerce-catalog-field"><label for="cf_member_source_' + index + '">Source</label>'
                + '<select class="form-select" id="cf_member_source_' + index + '" name="members[' + index + '][source]" data-catalog-member-source="1">'
                + '<option value="product"' + (source === 'product' ? ' selected' : '') + '>Product reference</option>'
                + '<option value="custom"' + (source === 'custom' ? ' selected' : '') + '>Custom item</option>'
                + '</select></div>'
                + '<div class="commerce-catalog-field"><label for="cf_member_product_' + index + '">Product</label>'
                + '<select class="form-select" id="cf_member_product_' + index + '" name="members[' + index + '][product_id]" data-catalog-member-product="1">'
                + productOptionsHtml + '</select>'
                + '<p class="commerce-catalog-hint">A reference follows the product wherever it changes. The item fields below are ignored while it is selected.</p></div>'
                + memberField(index, 'quantity', 'Quantity', '1', 'number', ' min="1" max="1000" data-catalog-member-quantity="1"')
                + '<div class="commerce-catalog-member-actions">'
                + '<button class="btn btn-xs btn-default" type="button" data-catalog-member="up" title="Move this member up"><i class="fas fa-arrow-up" aria-hidden="true"></i><span class="sr-only">Move this member up</span></button>'
                + '<button class="btn btn-xs btn-default" type="button" data-catalog-member="down" title="Move this member down"><i class="fas fa-arrow-down" aria-hidden="true"></i><span class="sr-only">Move this member down</span></button>'
                + '<button class="btn btn-xs btn-danger" type="button" data-catalog-member="remove" title="Remove this member"><i class="fas fa-trash" aria-hidden="true"></i><span class="sr-only">Remove this member</span></button>'
                + '</div></div>'
                + '<div class="commerce-catalog-grid commerce-catalog-member-item" data-catalog-member-item>'
                + memberField(index, 'group', 'Group', '0', 'number', ' min="0" max="31"')
                + memberField(index, 'index', 'Index', '0', 'number', ' min="0"')
                + memberField(index, 'level', 'Level', '0', 'number', ' min="0"')
                + memberField(index, 'additional', 'Additional', '0', 'number', ' min="0" max="7"')
                + memberField(index, 'excellent', 'Excellent', '0', 'number', ' min="0" max="63"')
                + memberField(index, 'harmony', 'Harmony', '0', 'number', ' min="0" max="255"')
                + memberField(index, 'sockets', 'Sockets', '', 'text', '')
                + memberField(index, 'durability', 'Durability', '', 'number', ' min="0" max="255"')
                + memberSwitch(index, 'skill', 'Skill')
                + memberSwitch(index, 'luck', 'Luck')
                + memberSelect(index, 'ancient', 'Ancient type', ancientChoices())
                + memberSwitch(index, 'option380', '380 option')
                + '</div></fieldset>';
        }

        function renumberMembers() {
            var cards = $$('[data-catalog-member]', membersBox);
            var renames = [];
            cards.forEach(function (card, index) {
                $$('input, select, textarea', card).forEach(function (field) {
                    var match = String(field.name || '').match(/^members\[([^\]]*)\]\[([^\]]*)\]$/);
                    if (!match) return;
                    renames.push({ field: field, oldKey: match[1], name: 'members[' + index + '][' + match[2] + ']' });
                });
            });
            var idMap = {};
            renames.forEach(function (entry) {
                if (!entry.field.id) return;
                var index = entry.name.replace(/^members\[([^\]]*)\].*$/, '$1');
                idMap[entry.field.id] = entry.field.id.replace(new RegExp('_' + escapeRegExp(entry.oldKey) + '$'), '_' + index);
            });
            renames.forEach(function (entry) {
                entry.field.name = entry.name;
                if (entry.field.id && idMap[entry.field.id]) entry.field.id = idMap[entry.field.id];
            });
            var labels = $$('label[for]', membersBox);
            labels.forEach(function (label) {
                var targetId = label.getAttribute('for');
                if (targetId && idMap[targetId]) {
                    label.setAttribute('for', idMap[targetId]);
                }
            });
            cards.forEach(function (card, index) {
                var legend = $('legend', card);
                if (legend) legend.textContent = 'Member ' + (index + 1);
            });
            updateMemberCounter();
        }

        function applyMemberSource(card) {
            var select = $('[data-catalog-member-source]', card);
            if (!select) return;
            var isProduct = select.value === 'product';
            var itemBox = $('[data-catalog-member-item]', card);
            if (itemBox) itemBox.style.display = isProduct ? 'none' : '';
            var productField = $('[data-catalog-member-product]', card);
            var productWrapper = productField ? productField.closest('.commerce-catalog-field') : null;
            if (productWrapper) productWrapper.style.display = isProduct ? '' : 'none';
        }

        function updateMemberCounter() {
            var cards = $$('[data-catalog-member]', membersBox);
            // The form declares how many member rows it carries. PHP stops
            // reading a request body at its input limit and drops the rest
            // without a word, so the count travels with the form and has to
            // stay true while the operator adds and removes rows.
            var memberRows = $('[data-catalog-member-rows]', packageForm);
            if (memberRows) memberRows.value = String(cards.length);
            if (!packageCounter) return;
            var rows = 0;
            var total = 0;
            cards.forEach(function (card) {
                var checkbox = $('input[type="checkbox"][name$="[include]"]', card);
                if (checkbox) {
                    if (!checkbox.checked) return;
                } else {
                    var hidden = $('input[type="hidden"][name$="[include]"]', card);
                    if (hidden && hidden.value !== '1') return;
                }
                rows++;
                var quantity = $('[data-catalog-member-quantity]', card);
                total += quantity ? (parseInt(quantity.value, 10) || 0) : 0;
            });
            packageCounter.textContent = rows + ' member' + (rows === 1 ? '' : 's') + ', '
                + total + ' item' + (total === 1 ? '' : 's');
        }

        var refreshPackage = debounce(function () {
            setPreviewState(packageSummary, '', 'Checking...');
            requestPreview(packageForm, 'package', function (preview, error) {
                if (!preview) {
                    setPreviewState(packageSummary, 'is-warn', 'Preview unavailable');
                    renderPreviewErrors(packageErrors, [error]);
                    return;
                }
                setPreviewState(packageSummary, preview.valid ? 'is-ok' : 'is-warn',
                    preview.summary || (preview.member_count + ' members'));
                if (packageMembers) {
                    packageMembers.innerHTML = (preview.members || []).map(function (member) {
                        var warnings = (member.errors || []).concat(member.warnings || []);
                        var picture = member.image
                            ? '<img src="' + escapeHtml(member.image) + '" alt=""' + (window.CommerceImages && member.image_asset ? window.CommerceImages.attributes(member.image_asset) : '') + '>'
                            : '<span class="commerce-catalog-thumb is-empty" aria-hidden="true"><i class="fas fa-image"></i></span>';
                        return '<div class="commerce-catalog-package-member' + (warnings.length ? ' is-warn' : '') + '">'
                            + picture
                            + '<span class="name">' + escapeHtml(member.name || member.label || 'Item')
                            + (member.source === 'product' ? ' <em>(product reference)</em>' : '')
                            + (warnings.length ? '<br><small>' + escapeHtml(warnings.join(' ')) + '</small>' : '')
                            + '</span>'
                            + '<span class="qty">x' + escapeHtml(member.quantity) + '</span>'
                            + '</div>';
                    }).join('');
                }
                renderPreviewErrors(packageErrors, (preview.errors || []).concat(preview.warnings || []));
            });
        }, 350);

        // The add buttons extend the member list.
        $$('[data-catalog-add]', packageForm).forEach(function (button) {
            button.addEventListener('click', function () {
                var kind = button.getAttribute('data-catalog-add');
                var index = $$('[data-catalog-member]', membersBox).length;
                var wrapper = document.createElement('div');
                wrapper.innerHTML = memberCardHtml(index, kind === 'product' ? 'product' : 'custom');
                var card = wrapper.firstElementChild;
                membersBox.appendChild(card);
                renumberMembers();
                applyMemberSource(card);
                updateMemberCounter();
                refreshPackage();
            });
        });

        // Reordering and removing a member.
        membersBox.addEventListener('click', function (event) {
            var button = event.target.closest('button');
            if (!button) return;
            var action = button.getAttribute('data-catalog-member');
            if (!action) {
                var parts = String(button.getAttribute('value') || '').split(':');
                if (parts.length === 2 && ['up', 'down', 'remove'].indexOf(parts[0]) !== -1) action = parts[0];
            }
            if (!action) return;
            // The browser would submit the form; the editor applies the same
            // change here and the operator saves when they are ready.
            event.preventDefault();
            var card = button.closest('[data-catalog-member]');
            if (!card) return;
            if (action === 'remove') {
                card.parentNode.removeChild(card);
            } else if (action === 'up') {
                var previous = card.previousElementSibling;
                if (previous && previous.hasAttribute('data-catalog-member')) membersBox.insertBefore(card, previous);
            } else if (action === 'down') {
                var next = card.nextElementSibling;
                if (next && next.hasAttribute('data-catalog-member')) membersBox.insertBefore(next, card);
            }
            renumberMembers();
            refreshPackage();
        });

        membersBox.addEventListener('change', function (event) {
            var card = event.target.closest('[data-catalog-member]');
            if (card && event.target.hasAttribute('data-catalog-member-source')) applyMemberSource(card);
            updateMemberCounter();
            refreshPackage();
        });
        membersBox.addEventListener('input', function () {
            updateMemberCounter();
            refreshPackage();
        });

        $$('[data-catalog-member]', membersBox).forEach(applyMemberSource);
        updateMemberCounter();
    }

    // ------------------------------------------------------------ form guards

    $$('.commerce-catalog-form').forEach(function (form) {
        var dirty = false;
        var submitting = false;
        form.addEventListener('input', function () { dirty = true; });
        form.addEventListener('change', function () { dirty = true; });
        form.addEventListener('submit', function (event) {
            if (submitting) {
                event.preventDefault();
                return;
            }
            submitting = true;
            dirty = false;
            // The button is disabled after the browser has read the form, so
            // a control that carries a value keeps carrying it.
            setTimeout(function () {
                var button = $('.commerce-catalog-save-bar button[type="submit"]', form);
                if (button) button.disabled = true;
            }, 0);
        });
        window.addEventListener('beforeunload', function (event) {
            if (!dirty) return;
            event.preventDefault();
            event.returnValue = '';
            return '';
        });
    });
})();

