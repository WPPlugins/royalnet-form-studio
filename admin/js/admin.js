/**
 * RoyalNet Form Studio 管理画面ビルダー＆送信履歴スクリプト (Vanilla JS)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        // ショートコードコピー
        document.querySelectorAll('.rn-forms-copy-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const text = btn.getAttribute('data-copy') || '';
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(text).then(function () {
                        const orig = btn.textContent;
                        btn.textContent = (window.rnfsAdmin && window.rnfsAdmin.i18n.copied) || 'Copied';
                        setTimeout(function () { btn.textContent = orig; }, 1500);
                    });
                }
            });
        });

        // Contact Form 7 ワンクリックインポート
        const cf7Btn = document.getElementById('rn-import-cf7-btn');
        if (cf7Btn && window.rnfsAdmin) {
            cf7Btn.addEventListener('click', function () {
                cf7Btn.disabled = true;
                cf7Btn.textContent = (window.rnfsAdmin.i18n && window.rnfsAdmin.i18n.importing) || 'Importing...';
                fetch(window.rnfsAdmin.restUrl + 'import-cf7', {
                    method: 'POST',
                    headers: { 'X-WP-Nonce': window.rnfsAdmin.nonce }
                }).then(function (r) { return r.json(); }).then(function (d) {
                    alert((d && d.message) || 'Done');
                    window.location.reload();
                }).catch(function () {
                    cf7Btn.disabled = false;
                });
            });
        }

        // タブ切り替え
        document.querySelectorAll('.rn-forms-tab-btn').forEach(function (tabBtn) {
            tabBtn.addEventListener('click', function () {
                const target = tabBtn.getAttribute('data-tab');
                document.querySelectorAll('.rn-forms-tab-btn').forEach(function (b) { b.classList.remove('is-active'); });
                document.querySelectorAll('.rn-forms-tab-panel').forEach(function (p) { p.classList.remove('is-active'); });
                tabBtn.classList.add('is-active');
                const panel = document.querySelector('.rn-forms-tab-panel[data-panel="' + target + '"]');
                if (panel) panel.classList.add('is-active');
            });
        });

        // フォームビルダー初期化
        const builderApp = document.getElementById('rn-forms-builder-app');
        if (builderApp) {
            initBuilder(builderApp);
        }

        // 送信履歴画面初期化
        initEntriesActions();
    });

    function initBuilder(app) {
        const listEl = document.getElementById('rn-builder-field-list');
        const previewEl = document.getElementById('rn-builder-live-preview');
        const previewStage = document.getElementById('rn-builder-preview-stage');
        const previewModeBtn = document.getElementById('rn-builder-preview-mode');
        const initialJsonEl = document.getElementById('rn-builder-initial-fields');
        const templatesJsonEl = document.getElementById('rn-builder-templates');
        let fields = [];
        let templatesMap = {};

        try {
            templatesMap = templatesJsonEl ? JSON.parse(templatesJsonEl.textContent || '{}') : {};
        } catch (e) {
            templatesMap = {};
        }

        document.querySelectorAll('.rn-template-apply-btn').forEach(function (tplBtn) {
            tplBtn.addEventListener('click', function () {
                const tkey = tplBtn.getAttribute('data-template');
                const tpl = templatesMap[tkey];
                if (!tpl || !Array.isArray(tpl.fields)) return;
                const i18n = (window.rnfsAdmin && window.rnfsAdmin.i18n) || {};
                if (fields.length > 0 && !confirm(i18n.confirmApplyTpl || 'Replace current fields with this template?')) {
                    return;
                }
                fields = JSON.parse(JSON.stringify(tpl.fields));
                const titleInp = document.getElementById('rn-builder-form-title');
                if (titleInp && tpl.label) titleInp.value = tpl.label;
                document.querySelectorAll('.rn-template-apply-btn').forEach(function (b) { b.classList.remove('button-primary'); });
                tplBtn.classList.add('button-primary');
                renderFields();
            });
        });

        if (previewModeBtn && previewStage) {
            previewModeBtn.addEventListener('click', function () {
                previewStage.classList.toggle('is-dark');
            });
        }

        const layoutToggleBtn = document.getElementById('rn-builder-layout-toggle');
        const workspaceEl = document.querySelector('.rn-builder-workspace');
        if (layoutToggleBtn && workspaceEl) {
            try {
                if (localStorage.getItem('rnfs_builder_stacked') === '1') {
                    workspaceEl.classList.add('is-stacked');
                }
            } catch (e) { /* ignore */ }
            layoutToggleBtn.addEventListener('click', function () {
                const stacked = workspaceEl.classList.toggle('is-stacked');
                try { localStorage.setItem('rnfs_builder_stacked', stacked ? '1' : '0'); } catch (e) { /* ignore */ }
            });
        }

        try {
            fields = initialJsonEl ? JSON.parse(initialJsonEl.textContent || '[]') : [];
        } catch (e) {
            fields = [];
        }

        function renderLivePreview() {
            if (!previewEl) return;
            const i18n = (window.rnfsAdmin && window.rnfsAdmin.i18n) || {};
            const submitLabelEl = document.getElementById('rn-set-submit-label');
            const submitLabel = (submitLabelEl && submitLabelEl.value) || 'Submit';
            const badgePosEl = document.getElementById('rn-set-badge-position');
            const badgePos = (badgePosEl && badgePosEl.value) || 'after';
            const spamProv = (document.getElementById('rn-pro-spam-provider') || {}).value || 'none';
            const spamPos = (document.getElementById('rn-pro-spam-position') || {}).value || 'before_submit';
            const spamAlign = (document.getElementById('rn-pro-spam-align') || {}).value || 'left';
            const alignJustify = spamAlign === 'center' ? 'center' : (spamAlign === 'right' ? 'flex-end' : 'flex-start');

            function buildSpamMockHtml() {
                const label = spamProv === 'recaptcha_v3' ? 'reCAPTCHA v3' : 'CLOUDFLARE Turnstile';
                return '<div style="display:flex;justify-content:' + alignJustify + ';width:100%;margin:4px 0;">' +
                    '<div style="display:inline-flex;align-items:center;justify-content:space-between;gap:16px;padding:10px 14px;border:1px solid #cbd5e1;border-radius:4px;background:#f8fafc;color:#0f172a;font-size:12px;min-width:230px;">' +
                    '<span style="display:inline-flex;align-items:center;gap:8px;"><span style="width:18px;height:18px;border-radius:50%;background:#16a34a;color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;">✓</span><strong>Verified</strong></span>' +
                    '<span style="font-size:10px;font-weight:700;color:#475569;">' + escapeHtml(label) + '</span>' +
                    '</div></div>';
            }

            const hasCustomSpamField = fields.some(function (x) { return x.type === 'spam_badge'; });
            const styleMode = (document.getElementById('rn-set-style-mode') || {}).value || 'default';
            const wrapperClass = ((document.getElementById('rn-set-wrapper-class') || {}).value || '').trim();
            const submitClass = ((document.getElementById('rn-set-submit-class') || {}).value || '').trim();

            previewEl.className = 'rn-forms-wrapper ' +
                (styleMode === 'minimal' ? 'rn-forms-mode-minimal' : 'rn-forms-glass-card') +
                ' rn-badge-pos-' + badgePos +
                (wrapperClass ? ' ' + wrapperClass : '');

            let html = '<div class="rn-forms-form"><div class="rn-forms-grid">';
            fields.forEach(function (f) {
                if (f.type === 'hidden') return;
                if (f.type === 'step') {
                    html += '<div class="rn-form-field rn-form-col-full" style="border-top:2px dashed #3b82f6;padding-top:6px;font-size:11px;color:#3b82f6;font-weight:700;">— ' + escapeHtml(f.label || 'Step') + ' —</div>';
                    return;
                }
                if (f.type === 'spam_badge') {
                    html += '<div class="rn-form-field rn-form-col-full">' + buildSpamMockHtml() + '</div>';
                    return;
                }
                const colClass = f.width === 'half' ? 'rn-form-col-half' : 'rn-form-col-full';
                const extraFieldCls = (f.css_class || '').trim();
                const badge = f.required
                    ? '<span class="rn-required">' + escapeHtml(i18n.requiredBadge || 'Required') + '</span>'
                    : '<span class="rn-optional">' + escapeHtml(i18n.optionalBadge || 'Optional') + '</span>';

                html += '<div class="rn-form-field ' + colClass + (extraFieldCls ? ' ' + escapeAttr(extraFieldCls) : '') + '">';
                if (f.type === 'consent') {
                    html += '<label class="rn-checkbox-label"><input type="checkbox" disabled /> <span><span class="rn-policy-link">' + escapeHtml(f.label || '') + '</span> ' + badge + '</span></label>';
                } else if (f.type === 'textarea') {
                    html += '<label class="rn-form-label">' + escapeHtml(f.label || '') + ' ' + badge + '</label>';
                    html += '<textarea rows="3" class="rn-input rn-textarea" placeholder="' + escapeAttr(f.placeholder || '') + '" readonly></textarea>';
                } else if (f.type === 'select') {
                    html += '<label class="rn-form-label">' + escapeHtml(f.label || '') + ' ' + badge + '</label>';
                    html += '<select class="rn-input rn-select"><option>' + escapeHtml(f.placeholder || i18n.pleaseSelect || 'Please select') + '</option>';
                    (f.options || []).forEach(function (o) { html += '<option>' + escapeHtml(o) + '</option>'; });
                    html += '</select>';
                } else if (f.type === 'radio' || f.type === 'checkbox') {
                    html += '<span class="rn-form-label">' + escapeHtml(f.label || '') + ' ' + badge + '</span><div class="rn-choice-group">';
                    (f.options || []).forEach(function (o) {
                        html += '<label class="rn-choice-label"><input type="' + escapeAttr(f.type) + '" disabled /> <span>' + escapeHtml(o) + '</span></label>';
                    });
                    html += '</div>';
                } else {
                    const inpType = ['email', 'tel', 'url', 'date'].indexOf(f.type) !== -1 ? f.type : 'text';
                    if (f.type === 'email' && f.confirm_email) {
                        const pairCls = f.confirm_email_layout === 'horizontal' ? 'rn-email-pair rn-email-pair-horizontal' : 'rn-email-pair rn-email-pair-vertical';
                        html += '<div class="' + pairCls + '">';
                        html += '<div class="rn-email-pair-item"><label class="rn-form-label">' + escapeHtml(f.label || '') + ' ' + badge + '</label>';
                        html += '<input type="email" class="rn-input" placeholder="' + escapeAttr(f.placeholder || '') + '" readonly /></div>';
                        html += '<div class="rn-email-pair-item rn-email-confirm-wrap"><label class="rn-form-label">' + escapeHtml((i18n.confirmPrefix || 'Confirm') + ' ' + (f.label || '')) + ' ' + badge + '</label>';
                        html += '<input type="email" class="rn-input" placeholder="' + escapeAttr(i18n.confirmEmailPreviewPh || 'Re-enter your email address') + '" readonly /></div>';
                        html += '</div>';
                    } else {
                        html += '<label class="rn-form-label">' + escapeHtml(f.label || '') + ' ' + badge + '</label>';
                        html += '<input type="' + inpType + '" class="rn-input" placeholder="' + escapeAttr(f.placeholder || '') + '" readonly />';
                    }
                }
                if (f.help_text && String(f.help_text).trim() !== '') {
                    html += '<p class="rn-field-help">' + escapeHtml(f.help_text) + '</p>';
                }
                html += '</div>';
            });
            html += '</div>';
            if (!hasCustomSpamField && spamProv !== 'none' && spamPos === 'before_submit') {
                html += buildSpamMockHtml();
            }
            html += '<div class="rn-forms-submit-wrap"><button type="button" class="rn-forms-submit-btn' + (submitClass ? ' ' + escapeAttr(submitClass) : '') + '">' + escapeHtml(submitLabel) + '</button></div>';
            if (!hasCustomSpamField && spamProv !== 'none' && spamPos === 'after_submit') {
                html += buildSpamMockHtml();
            }
            html += '</div>';
            previewEl.innerHTML = html;
        }

        function renderFields() {
            listEl.innerHTML = '';
            fields.forEach(function (field, index) {
                const card = document.createElement('div');
                card.className = 'rn-field-card ' + (field.width === 'half' ? 'is-half' : 'is-full');
                if (field._open) card.classList.add('is-open');

                const i18n = (window.rnfsAdmin && window.rnfsAdmin.i18n) || {};
                const hasOptions = ['select', 'radio', 'checkbox'].indexOf(field.type) !== -1;
                const optText = Array.isArray(field.options) ? field.options.join('\n') : '';
                const widthBadge = field.width === 'half' ? '50%' : '100%';

                card.innerHTML =
                    '<div class="rn-field-card-head">' +
                    '<div class="rn-field-card-meta">' +
                    '<span class="rn-field-type-tag">' + escapeHtml(field.type) + '</span>' +
                    '<span class="rn-field-head-label">' + escapeHtml(field.label || field.name || i18n.unset || 'Untitled') + '</span>' +
                    (field.required ? '<span style="color:#dc2626;font-size:11px;">' + escapeHtml(i18n.reqTag || '*Required') + '</span>' : '') +
                    '</div>' +
                    '<div class="rn-field-card-btns">' +
                    '<button type="button" class="button button-small rn-fld-width-toggle">' + widthBadge + '</button> ' +
                    '<button type="button" class="button button-small rn-fld-up">↑</button> ' +
                    '<button type="button" class="button button-small rn-fld-down">↓</button> ' +
                    '<button type="button" class="button button-small rn-fld-del">×</button>' +
                    '</div>' +
                    '</div>' +
                    '<div class="rn-field-card-body">' +
                    '<div class="rn-field-prop"><label>' + escapeHtml(i18n.labelText || 'Label') + '</label><input type="text" class="rn-prop-label" value="' + escapeAttr(field.label || '') + '" /></div>' +
                    '<div class="rn-field-prop"><label>' + escapeHtml(i18n.nameText || 'Field Name') + '</label><input type="text" class="rn-prop-name" value="' + escapeAttr(field.name || '') + '" /></div>' +
                    '<div class="rn-field-prop"><label>' + escapeHtml(i18n.placeholderText || 'Placeholder / URL') + '</label><input type="text" class="rn-prop-placeholder" value="' + escapeAttr(field.placeholder || '') + '" /></div>' +
                    '<div class="rn-field-prop"><label>' + escapeHtml(i18n.widthText || 'Width') + '</label><select class="rn-prop-width"><option value="full"' + (field.width !== 'half' ? ' selected' : '') + '>' + escapeHtml(i18n.widthFull || '100%') + '</option><option value="half"' + (field.width === 'half' ? ' selected' : '') + '>' + escapeHtml(i18n.widthHalf || '50%') + '</option></select></div>' +
                    '<div class="rn-field-prop"><label>' + escapeHtml(i18n.cssIdText || 'Custom ID') + '</label><input type="text" class="rn-prop-css-id" value="' + escapeAttr(field.css_id || '') + '" placeholder="' + escapeAttr(i18n.cssIdPh || 'e.g. my-field-id') + '" /></div>' +
                    '<div class="rn-field-prop"><label>' + escapeHtml(i18n.cssClassText || 'Custom CSS Class') + '</label><input type="text" class="rn-prop-css-class" value="' + escapeAttr(field.css_class || '') + '" placeholder="' + escapeAttr(i18n.cssClassPh || 'e.g. my-class') + '" /></div>' +
                    '<div class="rn-field-prop is-full"><label>' + escapeHtml(i18n.helpTextLabel || 'Help Text') + '</label><input type="text" class="rn-prop-help-text" value="' + escapeAttr(field.help_text || '') + '" placeholder="' + escapeAttr(i18n.helpTextPh || 'e.g. Enter without hyphens') + '" /></div>' +
                    (['text', 'textarea'].indexOf(field.type) !== -1 ? (
                        '<div class="rn-field-prop"><label>' + escapeHtml(i18n.minLenLabel || 'Min Length') + '</label><input type="number" min="0" class="rn-prop-min-len" value="' + escapeAttr(field.min_length || '') + '" placeholder="0" /></div>' +
                        '<div class="rn-field-prop"><label>' + escapeHtml(i18n.maxLenLabel || 'Max Length') + '</label><input type="number" min="0" class="rn-prop-max-len" value="' + escapeAttr(field.max_length || '') + '" placeholder="0" /></div>'
                    ) : '') +
                    (['text', 'tel', 'url', 'textarea'].indexOf(field.type) !== -1 ? (
                        '<div class="rn-field-prop is-full"><label>' + escapeHtml(i18n.patternLabel || 'Validation Pattern (Regex)') + '</label><input type="text" class="rn-prop-pattern" value="' + escapeAttr(field.pattern || '') + '" placeholder="' + escapeAttr(i18n.patternPh || 'e.g. ^\\d{3}-?\\d{4}$') + '" /></div>'
                    ) : '') +
                    (field.type === 'date' ? (
                        '<div class="rn-field-prop"><label>' + escapeHtml(i18n.minDateLabel || 'Min Date') + '</label><input type="date" class="rn-prop-min-date" value="' + escapeAttr(field.min_date || '') + '" /></div>' +
                        '<div class="rn-field-prop"><label>' + escapeHtml(i18n.maxDateLabel || 'Max Date') + '</label><input type="date" class="rn-prop-max-date" value="' + escapeAttr(field.max_date || '') + '" /></div>'
                    ) : '') +
                    (['tel', 'url', 'date'].indexOf(field.type) !== -1 ? (
                        '<div class="rn-field-prop is-full"><label><input type="checkbox" class="rn-prop-validate-format"' + (field.validate_format !== false ? ' checked' : '') + ' /> ' +
                        escapeHtml(
                            field.type === 'tel' ? (i18n.validateTelChk || 'Validate phone format (digits, +, -, spaces, parentheses; 7-20 chars)') :
                            (field.type === 'url' ? (i18n.validateUrlChk || 'Validate URL format (must start with http:// or https://)') :
                            (i18n.validateDateChk || 'Validate date format (YYYY-MM-DD and real calendar date)'))
                        ) + '</label></div>'
                    ) : '') +
                    '<div class="rn-field-prop is-full"><label><input type="checkbox" class="rn-prop-required"' + (field.required ? ' checked' : '') + ' /> ' + escapeHtml(i18n.requiredChk || 'Required') + '</label></div>' +
                    (field.type === 'email' ? (
                        '<div class="rn-field-prop is-full"><label><input type="checkbox" class="rn-prop-confirm-email"' + (field.confirm_email ? ' checked' : '') + ' /> ' + escapeHtml(i18n.confirmEmailChk || 'Add email confirmation field') + '</label></div>' +
                        '<div class="rn-field-prop is-full rn-confirm-layout-row" style="' + (field.confirm_email ? '' : 'display:none;') + '"><label>' + escapeHtml(i18n.confirmEmailLayout || 'Confirmation Field Layout') + '</label>' +
                        '<select class="rn-prop-confirm-email-layout">' +
                        '<option value="vertical"' + (field.confirm_email_layout !== 'horizontal' ? ' selected' : '') + '>' + escapeHtml(i18n.layoutVertical || 'Vertical (Stacked)') + '</option>' +
                        '<option value="horizontal"' + (field.confirm_email_layout === 'horizontal' ? ' selected' : '') + '>' + escapeHtml(i18n.layoutHorizontal || 'Horizontal (Side-by-side)') + '</option>' +
                        '</select></div>'
                    ) : '') +
                    (hasOptions ? '<div class="rn-field-prop is-full"><label>' + escapeHtml(i18n.optionsText || 'Options') + '</label><textarea rows="3" class="rn-prop-options">' + escapeHtml(optText) + '</textarea></div>' : '') +
                    '</div>';

                card.querySelector('.rn-field-card-head').addEventListener('click', function (e) {
                    if (e.target.closest('button')) return;
                    field._open = !field._open;
                    card.classList.toggle('is-open', field._open);
                });

                card.querySelector('.rn-fld-width-toggle').addEventListener('click', function () {
                    field.width = field.width === 'half' ? 'full' : 'half';
                    renderFields();
                });

                card.querySelector('.rn-fld-up').addEventListener('click', function () {
                    if (index > 0) {
                        const tmp = fields[index - 1];
                        fields[index - 1] = fields[index];
                        fields[index] = tmp;
                        renderFields();
                    }
                });

                card.querySelector('.rn-fld-down').addEventListener('click', function () {
                    if (index < fields.length - 1) {
                        const tmp = fields[index + 1];
                        fields[index + 1] = fields[index];
                        fields[index] = tmp;
                        renderFields();
                    }
                });

                card.querySelector('.rn-fld-del').addEventListener('click', function () {
                    fields.splice(index, 1);
                    renderFields();
                });

                card.querySelector('.rn-prop-label').addEventListener('input', function (e) {
                    field.label = e.target.value;
                    const headLbl = card.querySelector('.rn-field-head-label');
                    if (headLbl) headLbl.textContent = field.label || field.name || 'Untitled';
                    renderLivePreview();
                });
                card.querySelector('.rn-prop-name').addEventListener('input', function (e) { field.name = e.target.value; });
                card.querySelector('.rn-prop-placeholder').addEventListener('input', function (e) { field.placeholder = e.target.value; renderLivePreview(); });
                card.querySelector('.rn-prop-width').addEventListener('change', function (e) { field.width = e.target.value; renderFields(); });
                card.querySelector('.rn-prop-css-id').addEventListener('input', function (e) { field.css_id = e.target.value; });
                card.querySelector('.rn-prop-css-class').addEventListener('input', function (e) { field.css_class = e.target.value; renderLivePreview(); });
                card.querySelector('.rn-prop-help-text').addEventListener('input', function (e) { field.help_text = e.target.value; renderLivePreview(); });
                const minLenEl = card.querySelector('.rn-prop-min-len');
                if (minLenEl) minLenEl.addEventListener('input', function (e) { field.min_length = parseInt(e.target.value || '0', 10) || 0; });
                const maxLenEl = card.querySelector('.rn-prop-max-len');
                if (maxLenEl) maxLenEl.addEventListener('input', function (e) { field.max_length = parseInt(e.target.value || '0', 10) || 0; });
                const patEl = card.querySelector('.rn-prop-pattern');
                if (patEl) patEl.addEventListener('input', function (e) { field.pattern = e.target.value; });
                const minDateEl = card.querySelector('.rn-prop-min-date');
                if (minDateEl) minDateEl.addEventListener('change', function (e) { field.min_date = e.target.value; });
                const maxDateEl = card.querySelector('.rn-prop-max-date');
                if (maxDateEl) maxDateEl.addEventListener('change', function (e) { field.max_date = e.target.value; });
                const valFmtChk = card.querySelector('.rn-prop-validate-format');
                if (valFmtChk) valFmtChk.addEventListener('change', function (e) { field.validate_format = e.target.checked; });
                card.querySelector('.rn-prop-required').addEventListener('change', function (e) { field.required = e.target.checked; renderLivePreview(); });
                const confirmEmailChk = card.querySelector('.rn-prop-confirm-email');
                const confirmLayoutRow = card.querySelector('.rn-confirm-layout-row');
                const confirmLayoutSel = card.querySelector('.rn-prop-confirm-email-layout');
                if (confirmEmailChk) {
                    confirmEmailChk.addEventListener('change', function (e) {
                        field.confirm_email = e.target.checked;
                        if (confirmLayoutRow) confirmLayoutRow.style.display = field.confirm_email ? '' : 'none';
                        renderLivePreview();
                    });
                }
                if (confirmLayoutSel) {
                    confirmLayoutSel.addEventListener('change', function (e) {
                        field.confirm_email_layout = e.target.value;
                        renderLivePreview();
                    });
                }

                const optArea = card.querySelector('.rn-prop-options');
                if (optArea) {
                    optArea.addEventListener('input', function (e) {
                        field.options = e.target.value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
                        renderLivePreview();
                    });
                }

                document.dispatchEvent(new CustomEvent('rnfs_field_card_rendered', {
                    detail: { card: card, field: field, index: index, renderLivePreview: renderLivePreview }
                }));

                listEl.appendChild(card);
            });
            renderLivePreview();
        }

        const submitLabelInp = document.getElementById('rn-set-submit-label');
        if (submitLabelInp) {
            submitLabelInp.addEventListener('input', renderLivePreview);
        }
        const badgePosSel = document.getElementById('rn-set-badge-position');
        if (badgePosSel) {
            badgePosSel.addEventListener('change', renderLivePreview);
        }
        ['rn-set-style-mode', 'rn-set-wrapper-class', 'rn-set-submit-class'].forEach(function (elId) {
            const el = document.getElementById(elId);
            if (el) {
                el.addEventListener(el.tagName === 'SELECT' ? 'change' : 'input', renderLivePreview);
            }
        });
        document.addEventListener('rnfs_refresh_preview', renderLivePreview);

        document.querySelectorAll('.rn-palette-item').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const type = btn.getAttribute('data-type');
                const typeInfo = (window.rnfsAdmin.fieldTypes && window.rnfsAdmin.fieldTypes[type]) || { label: type };
                const uid = 'fld_' + Math.random().toString(36).slice(2, 8);
                fields.push({
                    id: uid,
                    type: type,
                    label: typeInfo.label,
                    name: type + '_' + (fields.length + 1),
                    placeholder: '',
                    required: false,
                    width: 'full',
                    options: ['select', 'radio', 'checkbox'].indexOf(type) !== -1 ? [((window.rnfsAdmin.i18n && window.rnfsAdmin.i18n.opt1) || 'Option 1'), ((window.rnfsAdmin.i18n && window.rnfsAdmin.i18n.opt2) || 'Option 2')] : [],
                    _open: true
                });
                renderFields();
            });
        });

        const saveBtn = document.getElementById('rn-builder-save-btn');
        const statusEl = document.getElementById('rn-builder-status-msg');
        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                const formId = parseInt(app.getAttribute('data-form-id') || '0', 10);
                const payload = {
                    title: document.getElementById('rn-builder-form-title').value,
                    fields: fields,
                    settings: {
                        admin_notify_enabled: document.getElementById('rn-set-admin-notify').checked,
                        admin_email: document.getElementById('rn-set-admin-email').value,
                        admin_subject: document.getElementById('rn-set-admin-subject').value,
                        auto_reply_enabled: document.getElementById('rn-set-autoreply-enabled').checked,
                        auto_reply_to_field: document.getElementById('rn-set-autoreply-field').value,
                        auto_reply_subject: document.getElementById('rn-set-autoreply-subject').value,
                        auto_reply_body: document.getElementById('rn-set-autoreply-body').value,
                        confirm_screen_enabled: document.getElementById('rn-set-confirm-enabled').checked,
                        badge_position: (document.getElementById('rn-set-badge-position') || {}).value || 'after',
                        style_mode: (document.getElementById('rn-set-style-mode') || {}).value || 'default',
                        wrapper_id: (document.getElementById('rn-set-wrapper-id') || {}).value || '',
                        wrapper_class: (document.getElementById('rn-set-wrapper-class') || {}).value || '',
                        submit_id: (document.getElementById('rn-set-submit-id') || {}).value || '',
                        submit_class: (document.getElementById('rn-set-submit-class') || {}).value || '',
                        submit_label: document.getElementById('rn-set-submit-label').value,
                        success_message: document.getElementById('rn-set-success-msg').value,
                        redirect_url: document.getElementById('rn-set-redirect-url').value
                    }
                };

                // Pro設定拡張フック（カスタムイベントで収集）
                const proEvent = new CustomEvent('rnfs_collect_pro_settings', { detail: { payload: payload } });
                document.dispatchEvent(proEvent);

                saveBtn.disabled = true;
                fetch(window.rnfsAdmin.restUrl + 'forms/' + formId, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': window.rnfsAdmin.nonce
                    },
                    body: JSON.stringify(payload)
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        saveBtn.disabled = false;
                        if (data && data.success) {
                            statusEl.textContent = window.rnfsAdmin.i18n.saved;
                            if (formId === 0 && data.form_id) {
                                window.location.href = 'admin.php?page=royalnet-form-studio-builder&form_id=' + data.form_id;
                            }
                        } else {
                            statusEl.textContent = window.rnfsAdmin.i18n.saveError;
                        }
                    })
                    .catch(function () {
                        saveBtn.disabled = false;
                        statusEl.textContent = window.rnfsAdmin.i18n.saveError;
                    });
            });
        }

        renderFields();
    }

    function initEntriesActions() {
        const modal = document.getElementById('rn-entry-modal');
        const modalBody = document.getElementById('rn-entry-modal-body');
        const closeBtn = document.getElementById('rn-entry-modal-close');

        if (modal && closeBtn) {
            closeBtn.addEventListener('click', function () { modal.style.display = 'none'; });
            modal.querySelector('.rn-entry-modal-backdrop').addEventListener('click', function () { modal.style.display = 'none'; });
        }

        document.querySelectorAll('.rn-entry-view-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const entry = JSON.parse(btn.getAttribute('data-entry') || '{}');
                let html = '<table class="form-table">';
                Object.keys(entry.fields || {}).forEach(function (k) {
                    const f = entry.fields[k];
                    const v = Array.isArray(f.value) ? f.value.join(', ') : (f.value || '');
                    html += '<tr><th>' + escapeHtml(f.label || k) + '</th><td style="white-space:pre-wrap;">' + escapeHtml(String(v)) + '</td></tr>';
                });
                const i18n = (window.rnfsAdmin && window.rnfsAdmin.i18n) || {};
                html += '<tr><th>' + escapeHtml(i18n.submittedAt || 'Submitted At') + '</th><td>' + escapeHtml(entry.created_at || '') + '</td></tr>';
                html += '<tr><th>' + escapeHtml(i18n.ipAddress || 'IP Address') + '</th><td>' + escapeHtml(entry.ip_address || '') + '</td></tr>';
                html += '</table>';
                modalBody.innerHTML = html;
                modal.style.display = 'flex';

                // Pro拡張用イベント（ステータス切替・AI回答作成/添削パネル描画）
                document.dispatchEvent(new CustomEvent('rnfs_entry_modal_opened', {
                    detail: { entry: entry, modalBody: modalBody }
                }));

                // 既読へ自動更新
                if (entry.status === 'unread') {
                    fetch(window.rnfsAdmin.restUrl + 'entries/' + entry.id + '/status', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.rnfsAdmin.nonce },
                        body: JSON.stringify({ status: 'read' })
                    });
                }
            });
        });

        document.querySelectorAll('.rn-entry-delete-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (!confirm(window.rnfsAdmin.i18n.confirmDel)) return;
                const entryId = btn.getAttribute('data-entry-id');
                fetch(window.rnfsAdmin.restUrl + 'entries/' + entryId + '/status', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': window.rnfsAdmin.nonce },
                    body: JSON.stringify({ status: 'delete' })
                }).then(function (r) { return r.json(); }).then(function (d) {
                    if (d && d.success) {
                        const row = btn.closest('tr');
                        if (row) row.remove();
                    }
                });
            });
        });
    }

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m];
        });
    }

    function escapeAttr(str) {
        return escapeHtml(str);
    }
})();
