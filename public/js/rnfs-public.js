/**
 * RoyalNet Form Studio フロントエンド送信スクリプト (Vanilla JS)
 */
(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('.rn-forms-form').forEach(initForm);
    });

    function initForm(form) {
        const wrapper = form.closest('.rn-forms-wrapper');
        const submitBtn = form.querySelector('.rn-forms-submit-btn');
        const btnText = submitBtn ? submitBtn.querySelector('.rn-forms-btn-text') : null;
        const btnSpinner = submitBtn ? submitBtn.querySelector('.rn-forms-btn-spinner') : null;
        const feedbackBox = form.querySelector('.rn-forms-feedback');
        const successBox = wrapper ? wrapper.querySelector('.rn-forms-success-box') : null;
        const confirmBox = form.querySelector('.rn-confirm-screen');
        const gridEl = form.querySelector('.rn-forms-grid');
        const defaultLabel = (submitBtn && submitBtn.getAttribute('data-default-label')) || (window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.sendBtn) || 'Send Message';
        const formId = form.getAttribute('data-form-id') || '0';
        const draftKey = 'rnfs_draft_' + formId;
        let isConfirmed = false;

        // 入力途中の自動一時保存（localStorage 離脱防止）
        try {
            const savedDraft = JSON.parse(localStorage.getItem(draftKey) || 'null');
            if (savedDraft && typeof savedDraft === 'object') {
                Object.keys(savedDraft).forEach(function (name) {
                    const el = form.querySelector('[name="' + name + '"]');
                    if (el && el.type !== 'hidden' && el.type !== 'checkbox' && el.type !== 'radio') {
                        el.value = savedDraft[name];
                    }
                });
            }
            form.addEventListener('input', function () {
                const draft = {};
                form.querySelectorAll('input, select, textarea').forEach(function (el) {
                    if (!el.name || el.type === 'hidden' || el.type === 'file' || el.type === 'password' || el.name === 'rnfs_hp_website') return;
                    if (el.type !== 'checkbox' && el.type !== 'radio') {
                        draft[el.name] = el.value;
                    }
                });
                localStorage.setItem(draftKey, JSON.stringify(draft));
            });
        } catch (err) { /* ignore storage errors */ }

        const confirmLabel = (submitBtn && submitBtn.getAttribute('data-confirm-label')) || (window.rnfsData && window.rnfsData.i18n.confirmBtn) || 'Review Input';
        const sendLabel = (submitBtn && submitBtn.getAttribute('data-send-label')) || (window.rnfsData && window.rnfsData.i18n.sendBtn) || defaultLabel;

        if (confirmBox && confirmBox.getAttribute('data-confirm-enabled') === '1') {
            if (btnText) btnText.textContent = confirmLabel;
            const backBtn = confirmBox.querySelector('.rn-confirm-back-btn');
            if (backBtn) {
                backBtn.addEventListener('click', function () {
                    isConfirmed = false;
                    confirmBox.style.display = 'none';
                    if (gridEl) gridEl.style.display = 'grid';
                    if (btnText) btnText.textContent = confirmLabel;
                });
            }
        }

        function showError(message) {
            if (!feedbackBox) return;
            feedbackBox.textContent = message;
            feedbackBox.className = 'rn-forms-feedback is-error';
            feedbackBox.style.display = 'block';
            feedbackBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }

        function clearError() {
            if (!feedbackBox) return;
            feedbackBox.textContent = '';
            feedbackBox.style.display = 'none';
            form.querySelectorAll('.is-invalid').forEach(function (el) {
                el.classList.remove('is-invalid');
            });
        }

        function setLoading(isLoading) {
            if (!submitBtn) return;
            submitBtn.disabled = isLoading;
            if (btnSpinner) btnSpinner.style.display = isLoading ? 'inline-block' : 'none';
            if (btnText) {
                btnText.textContent = isLoading
                    ? ((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.sending) || 'Sending...')
                    : defaultLabel;
            }
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            clearError();

            // クライアントサイド必須チェック（非表示の条件分岐フィールドは除外）
            const requiredEls = form.querySelectorAll('[required]');
            for (let i = 0; i < requiredEls.length; i++) {
                const el = requiredEls[i];
                const fieldWrap = el.closest('.rn-form-field');
                if (fieldWrap && fieldWrap.style.display === 'none') continue;

                if (el.type === 'checkbox' && !el.checked) {
                    el.classList.add('is-invalid');
                    showError((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.requiredErr) || 'Please fill in all required fields.');
                    el.focus();
                    return;
                }
                if (el.type === 'radio') {
                    const checked = form.querySelector('input[name="' + el.name + '"]:checked');
                    if (!checked) {
                        showError((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.requiredErr) || 'Please fill in all required fields.');
                        el.focus();
                        return;
                    }
                } else if (!el.value || !el.value.trim()) {
                    el.classList.add('is-invalid');
                    showError((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.requiredErr) || 'Please fill in all required fields.');
                    el.focus();
                    return;
                } else if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(el.value.trim())) {
                    el.classList.add('is-invalid');
                    showError((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.emailErr) || 'Please enter a valid email address.');
                    el.focus();
                    return;
                }
            }

            // 入力値の型・文字数・正規表現チェック（任意フィールドでも入力がある場合は検証）
            const i18n = (window.rnfsData && window.rnfsData.i18n) || {};
            const allInputs = form.querySelectorAll('.rn-form-field input, .rn-form-field textarea');
            for (let i = 0; i < allInputs.length; i++) {
                const el = allInputs[i];
                if (el.type === 'checkbox' || el.type === 'radio' || el.type === 'hidden' || el.type === 'file') continue;
                const fieldWrap = el.closest('.rn-form-field');
                if (fieldWrap && fieldWrap.style.display === 'none') continue;
                const val = (el.value || '').trim();
                if (!val) continue;

                const skipFormat = el.getAttribute('data-rn-no-format-check') === '1';

                if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
                    el.classList.add('is-invalid');
                    showError(i18n.emailErr || 'Please enter a valid email address.');
                    el.focus();
                    return;
                }
                if (el.type === 'tel' && !skipFormat && !/^[0-9+\-\s()]{7,20}$/.test(val)) {
                    el.classList.add('is-invalid');
                    showError(i18n.telErr || 'Please enter a valid phone number.');
                    el.focus();
                    return;
                }
                if (el.type === 'url' && !skipFormat) {
                    let validUrl = false;
                    try {
                        const u = new URL(val);
                        validUrl = (u.protocol === 'http:' || u.protocol === 'https:');
                    } catch (err) {
                        validUrl = false;
                    }
                    if (!validUrl) {
                        el.classList.add('is-invalid');
                        showError(i18n.urlErr || 'Please enter a valid URL starting with http:// or https://.');
                        el.focus();
                        return;
                    }
                }
                if (el.type === 'date') {
                    if (!skipFormat && !/^\d{4}-\d{2}-\d{2}$/.test(val)) {
                        el.classList.add('is-invalid');
                        showError(i18n.dateErr || 'Please enter a valid date.');
                        el.focus();
                        return;
                    }
                    const minDate = el.getAttribute('min') || '';
                    const maxDate = el.getAttribute('max') || '';
                    if (minDate && val < minDate) {
                        el.classList.add('is-invalid');
                        showError((i18n.minDateErr || 'Please select a date on or after %s.').replace('%s', minDate));
                        el.focus();
                        return;
                    }
                    if (maxDate && val > maxDate) {
                        el.classList.add('is-invalid');
                        showError((i18n.maxDateErr || 'Please select a date on or before %s.').replace('%s', maxDate));
                        el.focus();
                        return;
                    }
                }
                const minLen = parseInt(el.getAttribute('minlength') || '0', 10);
                if (minLen > 0 && val.length < minLen) {
                    el.classList.add('is-invalid');
                    showError((i18n.minLenErr || 'Please enter at least %d characters.').replace('%d', String(minLen)));
                    el.focus();
                    return;
                }
                const maxLen = parseInt(el.getAttribute('maxlength') || '0', 10);
                if (maxLen > 0 && val.length > maxLen) {
                    el.classList.add('is-invalid');
                    showError((i18n.maxLenErr || 'Please enter %d characters or fewer.').replace('%d', String(maxLen)));
                    el.focus();
                    return;
                }
                const pat = el.getAttribute('data-rn-pattern');
                if (pat) {
                    try {
                        const rx = new RegExp(pat);
                        if (!rx.test(val)) {
                            el.classList.add('is-invalid');
                            showError(i18n.patternErr || 'Please enter a value matching the required format.');
                            el.focus();
                            return;
                        }
                    } catch (err) { /* ignore invalid user regex */ }
                }
            }

            // メールアドレス再入力一致チェック
            const confirmInputs = form.querySelectorAll('input[data-rn-confirm-for]');
            for (let i = 0; i < confirmInputs.length; i++) {
                const cEl = confirmInputs[i];
                const fieldWrap = cEl.closest('.rn-form-field');
                if (fieldWrap && fieldWrap.style.display === 'none') continue;
                const targetName = cEl.getAttribute('data-rn-confirm-for');
                const origEl = form.querySelector('input[name="fields[' + targetName + ']"]');
                if (origEl && origEl.value.trim() !== '' && origEl.value.trim().toLowerCase() !== cEl.value.trim().toLowerCase()) {
                    cEl.classList.add('is-invalid');
                    showError((window.rnfsData && window.rnfsData.i18n.emailMismatchErr) || 'Email addresses do not match.');
                    cEl.focus();
                    return;
                }
            }

            // 確認画面が有効で未確認の場合は確認画面へ遷移
            if (confirmBox && confirmBox.getAttribute('data-confirm-enabled') === '1' && !isConfirmed) {
                const listEl = confirmBox.querySelector('.rn-confirm-list');
                if (listEl && gridEl) {
                    listEl.innerHTML = '';
                    gridEl.querySelectorAll('.rn-form-field').forEach(function (fld) {
                        const type = fld.getAttribute('data-field-type');
                        if (type === 'hidden' || type === 'step' || type === 'spam_badge') return;
                        const labelEl = fld.querySelector('.rn-form-label');
                        const labelText = labelEl ? labelEl.childNodes[0].textContent.trim() : fld.getAttribute('data-field-name');

                        const vals = [];
                        fld.querySelectorAll('input, select, textarea').forEach(function (inp) {
                            if (inp.hasAttribute('data-rn-confirm-for')) return;
                            if (inp.type === 'checkbox' || inp.type === 'radio') {
                                if (inp.checked) vals.push(inp.value === '1' ? ((window.rnfsData && window.rnfsData.i18n.agreedLabel) || 'Agreed') : inp.value);
                            } else if (inp.value) {
                                vals.push(inp.value);
                            }
                        });

                        const row = document.createElement('div');
                        row.className = 'rn-confirm-row';
                        row.innerHTML = '<dt></dt><dd></dd>';
                        row.querySelector('dt').textContent = labelText;
                        row.querySelector('dd').textContent = vals.join(' / ') || ((window.rnfsData && window.rnfsData.i18n.emptyLabel) || '(Empty)');
                        listEl.appendChild(row);
                    });
                    isConfirmed = true;
                    gridEl.style.display = 'none';
                    confirmBox.style.display = 'block';
                    if (btnText) btnText.textContent = sendLabel;
                    confirmBox.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                    return;
                }
            }

            const formData = new FormData(form);
            formData.append('action', 'rnfs_submit');
            if (!formData.has('rnfs_nonce') && window.rnfsData && window.rnfsData.nonce) {
                formData.append('rnfs_nonce', window.rnfsData.nonce);
            }

            const ajaxUrl = (window.rnfsData && window.rnfsData.ajaxUrl) ? window.rnfsData.ajaxUrl : '/wp-admin/admin-ajax.php';
            setLoading(true);

            fetch(ajaxUrl, {
                method: 'POST',
                body: formData
            })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    setLoading(false);
                    if (data && data.success) {
                        try { localStorage.removeItem(draftKey); } catch (err) { /* ignore */ }
                        document.dispatchEvent(new CustomEvent('rnfs_submitted', {
                            detail: {
                                formId: parseInt(formId, 10) || 0,
                                entryId: (data.data && data.data.entry_id) ? data.data.entry_id : 0,
                                form: form
                            }
                        }));
                        if (data.data && data.data.redirect_url) {
                            window.location.href = data.data.redirect_url;
                            return;
                        }
                        form.style.display = 'none';
                        if (successBox) {
                            if (data.data && data.data.message) {
                                const desc = successBox.querySelector('.rn-forms-success-desc');
                                if (desc) desc.textContent = data.data.message;
                            }
                            successBox.style.display = 'block';
                            successBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    } else {
                        const msg = (data && data.data && data.data.message)
                            ? data.data.message
                            : ((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.submitError) || 'Failed to submit. Please check your input.');
                        showError(msg);
                    }
                })
                .catch(function () {
                    setLoading(false);
                    showError((window.rnfsData && window.rnfsData.i18n && window.rnfsData.i18n.networkError) || 'A network error occurred. Please check your connection and try again.');
                });
        });
    }
})();
