/**
 * ============================================================
 *  MediConnect BD — Global App JavaScript
 *  File    : public/assets/js/app.js
 *  Info    : সব page এ load হয়। UI utilities, AJAX helpers,
 *            notification, form validation, etc.
 * ============================================================
 */

'use strict';

/* ── Global Namespace ────────────────────────────────────────── */
const MediConnect = {
    version: '1.0.0',
    baseUrl: document.documentElement.dataset.baseUrl || window.location.origin,
    apiBase: '/api',
    userId:  parseInt(document.documentElement.dataset.userId  || '0'),
    role:    document.documentElement.dataset.role   || '',
    csrfToken: document.querySelector('meta[name="csrf-token"]')?.content || '',
};


/* ═══════════════════════════════════════════════════════════════
   1. DOM READY HELPER
   ═══════════════════════════════════════════════════════════════ */
function onReady(fn) {
    if (document.readyState !== 'loading') fn();
    else document.addEventListener('DOMContentLoaded', fn);
}


/* ═══════════════════════════════════════════════════════════════
   2. AJAX HELPER (fetch wrapper)
   ═══════════════════════════════════════════════════════════════ */

/**
 * GET request
 * Usage: const data = await ajax.get('/api/slots.php?doctor_id=1');
 */
const ajax = {
    async get(url, params = {}) {
        const qs = new URLSearchParams(params).toString();
        const res = await fetch(qs ? `${url}?${qs}` : url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
    },

    async post(url, data = {}) {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': MediConnect.csrfToken,
            },
            body: JSON.stringify(data),
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
    },

    async postForm(url, formData) {
        const res = await fetch(url, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData,
        });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        return res.json();
    },
};


/* ═══════════════════════════════════════════════════════════════
   3. TOAST NOTIFICATION
   ═══════════════════════════════════════════════════════════════ */
const Toast = {
    container: null,

    _ensure() {
        if (!this.container) {
            this.container = document.createElement('div');
            this.container.id = 'toast-container';
            this.container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
            this.container.style.zIndex = '1090';
            document.body.appendChild(this.container);
        }
    },

    show(message, type = 'info', duration = 4000) {
        this._ensure();
        const id   = 'toast-' + Date.now();
        const icons = { success: 'fa-check-circle', danger: 'fa-exclamation-circle',
                        warning: 'fa-triangle-exclamation', info: 'fa-circle-info' };
        const icon  = icons[type] || icons.info;

        const el = document.createElement('div');
        el.id        = id;
        el.className = `toast align-items-center text-bg-${type} border-0`;
        el.setAttribute('role', 'alert');
        el.innerHTML = `
            <div class="d-flex">
                <div class="toast-body d-flex align-items-center gap-2">
                    <i class="fa-solid ${icon}"></i>
                    <span>${message}</span>
                </div>
                <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast"></button>
            </div>`;

        this.container.appendChild(el);
        const bsToast = new bootstrap.Toast(el, { delay: duration });
        bsToast.show();
        el.addEventListener('hidden.bs.toast', () => el.remove());
    },

    success: (msg, dur) => Toast.show(msg, 'success', dur),
    error:   (msg, dur) => Toast.show(msg, 'danger',  dur),
    warning: (msg, dur) => Toast.show(msg, 'warning', dur),
    info:    (msg, dur) => Toast.show(msg, 'info',    dur),
};

window.Toast = Toast;


/* ═══════════════════════════════════════════════════════════════
   4. CONFIRM MODAL
   ═══════════════════════════════════════════════════════════════ */

/**
 * Usage:
 *   const ok = await Confirm.show('Appointment বাতিল করবেন?', 'danger');
 *   if (ok) { ... }
 */
const Confirm = {
    show(message, type = 'primary', title = 'নিশ্চিত করুন') {
        return new Promise(resolve => {
            let modal = document.getElementById('mc-confirm-modal');
            if (!modal) {
                modal = document.createElement('div');
                modal.id = 'mc-confirm-modal';
                modal.className = 'modal fade';
                modal.tabIndex = -1;
                modal.innerHTML = `
                <div class="modal-dialog modal-dialog-centered modal-sm">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header border-0 pb-0">
                            <h6 class="modal-title fw-bold" id="mc-confirm-title"></h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body" id="mc-confirm-body"></div>
                        <div class="modal-footer border-0 pt-0">
                            <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">বাতিল</button>
                            <button type="button" class="btn btn-sm" id="mc-confirm-ok">নিশ্চিত</button>
                        </div>
                    </div>
                </div>`;
                document.body.appendChild(modal);
            }

            modal.querySelector('#mc-confirm-title').textContent = title;
            modal.querySelector('#mc-confirm-body').textContent  = message;
            const okBtn = modal.querySelector('#mc-confirm-ok');
            okBtn.className = `btn btn-${type} btn-sm`;

            const bsModal = bootstrap.Modal.getOrCreateInstance(modal);
            bsModal.show();

            const onOk = () => { bsModal.hide(); resolve(true); };
            const onHide = () => { okBtn.removeEventListener('click', onOk); resolve(false); };

            okBtn.addEventListener('click', onOk,  { once: true });
            modal.addEventListener('hide.bs.modal', onHide, { once: true });
        });
    }
};

window.Confirm = Confirm;


/* ═══════════════════════════════════════════════════════════════
   5. LOADING BUTTON
   Usage: 
     const stop = btnLoading(btn);
     // ... async work ...
     stop();
   ═══════════════════════════════════════════════════════════════ */
function btnLoading(btn, loadText = 'লোড হচ্ছে...') {
    const original = btn.innerHTML;
    btn.disabled  = true;
    btn.innerHTML = `<span class="spinner-border spinner-border-sm me-1"></span>${loadText}`;
    return () => { btn.disabled = false; btn.innerHTML = original; };
}

window.btnLoading = btnLoading;


/* ═══════════════════════════════════════════════════════════════
   6. FORM VALIDATION HELPER
   ═══════════════════════════════════════════════════════════════ */
const FormValidator = {
    /**
     * errors = { field_name: 'Error message' }
     * Marks input fields invalid and shows messages
     */
    showErrors(form, errors) {
        // Clear previous
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());

        Object.entries(errors).forEach(([name, msg]) => {
            const input = form.querySelector(`[name="${name}"]`);
            if (!input) return;
            input.classList.add('is-invalid');
            const fb = document.createElement('div');
            fb.className   = 'invalid-feedback';
            fb.textContent = msg;
            input.after(fb);
        });
    },

    clearErrors(form) {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.remove());
    },

    /** Basic client-side rules */
    validate(form, rules) {
        const errors = {};
        const fd = new FormData(form);
        rules.forEach(({ name, label, required, minLen, maxLen, pattern, patternMsg }) => {
            const val = (fd.get(name) || '').toString().trim();
            if (required && !val)          errors[name] = `${label} আবশ্যিক।`;
            else if (minLen && val.length < minLen) errors[name] = `${label} কমপক্ষে ${minLen} অক্ষর।`;
            else if (maxLen && val.length > maxLen) errors[name] = `${label} সর্বোচ্চ ${maxLen} অক্ষর।`;
            else if (pattern && !pattern.test(val)) errors[name] = patternMsg || `${label} সঠিক নয়।`;
        });
        return errors;
    },
};

window.FormValidator = FormValidator;


/* ═══════════════════════════════════════════════════════════════
   7. DATE / TIME HELPERS
   ═══════════════════════════════════════════════════════════════ */
const DateHelper = {
    /** "2024-12-25" → "২৫ ডিসেম্বর ২০২৪" */
    formatBn(dateStr) {
        if (!dateStr) return '';
        const d = new Date(dateStr);
        return d.toLocaleDateString('bn-BD', { year: 'numeric', month: 'long', day: 'numeric' });
    },

    /** "14:30:00" → "২:৩০ PM" */
    formatTimeBn(timeStr) {
        if (!timeStr) return '';
        const [h, m] = timeStr.split(':').map(Number);
        const period = h < 12 ? 'AM' : 'PM';
        const hr     = h % 12 || 12;
        const minStr = String(m).padStart(2, '0');
        return `${this._toBnDigits(hr)}:${this._toBnDigits(minStr)} ${period}`;
    },

    /** "5 minutes ago" style relative time in Bangla */
    timeAgo(dateStr) {
        const diff = Math.floor((Date.now() - new Date(dateStr)) / 1000);
        if (diff < 60)    return 'এইমাত্র';
        if (diff < 3600)  return `${this._toBnDigits(Math.floor(diff / 60))} মিনিট আগে`;
        if (diff < 86400) return `${this._toBnDigits(Math.floor(diff / 3600))} ঘণ্টা আগে`;
        if (diff < 604800) return `${this._toBnDigits(Math.floor(diff / 86400))} দিন আগে`;
        return this.formatBn(dateStr);
    },

    _toBnDigits(n) {
        const bn = ['০','১','২','৩','৪','৫','৬','৭','৮','৯'];
        return String(n).replace(/\d/g, d => bn[d]);
    },

    /** Today's date as YYYY-MM-DD */
    today() {
        return new Date().toISOString().slice(0, 10);
    },

    /** Min date for booking (today) */
    setMinToday(inputEl) {
        inputEl.min = this.today();
    },
};

window.DateHelper = DateHelper;


/* ═══════════════════════════════════════════════════════════════
   8. NOTIFICATION BELL (Polling)
   ═══════════════════════════════════════════════════════════════ */
const NotificationPoller = {
    interval: null,
    lastCount: 0,

    start(pollMs = 30000) {
        if (!MediConnect.userId) return;
        this._fetch();
        this.interval = setInterval(() => this._fetch(), pollMs);
    },

    stop() {
        clearInterval(this.interval);
    },

    async _fetch() {
        try {
            const data = await ajax.get('/api/notifications.php', { action: 'unread_count' });
            const count = data.count || 0;
            this._updateBadge(count);
            if (count > this.lastCount && this.lastCount !== 0) {
                Toast.info('নতুন নোটিফিকেশন আছে 🔔');
            }
            this.lastCount = count;
        } catch (_) { /* silent */ }
    },

    _updateBadge(count) {
        const badges = document.querySelectorAll('.notif-badge');
        badges.forEach(b => {
            b.textContent = count > 99 ? '99+' : count;
            b.style.display = count > 0 ? '' : 'none';
        });
    },
};

window.NotificationPoller = NotificationPoller;


/* ═══════════════════════════════════════════════════════════════
   9. AVATAR PREVIEW (File input)
   Usage: avatarPreview(inputEl, imgEl);
   ═══════════════════════════════════════════════════════════════ */
function avatarPreview(input, img) {
    input.addEventListener('change', () => {
        const file = input.files[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
            Toast.error('শুধু JPG, PNG বা WebP ছবি আপলোড করুন।');
            input.value = '';
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            Toast.error('ফাইল সর্বোচ্চ ৫ MB হতে পারবে।');
            input.value = '';
            return;
        }
        const reader = new FileReader();
        reader.onload = e => { img.src = e.target.result; };
        reader.readAsDataURL(file);
    });
}

window.avatarPreview = avatarPreview;


/* ═══════════════════════════════════════════════════════════════
   10. COPY TO CLIPBOARD
   ═══════════════════════════════════════════════════════════════ */
async function copyToClipboard(text, successMsg = 'কপি হয়েছে!') {
    try {
        await navigator.clipboard.writeText(text);
        Toast.success(successMsg);
    } catch (_) {
        // Fallback
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity  = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
        Toast.success(successMsg);
    }
}

window.copyToClipboard = copyToClipboard;


/* ═══════════════════════════════════════════════════════════════
   11. SEARCH DEBOUNCE HELPER
   Usage:
     const search = debounce((q) => fetchDoctors(q), 400);
     input.addEventListener('input', e => search(e.target.value));
   ═══════════════════════════════════════════════════════════════ */
function debounce(fn, wait = 300) {
    let timer;
    return (...args) => {
        clearTimeout(timer);
        timer = setTimeout(() => fn(...args), wait);
    };
}

window.debounce = debounce;


/* ═══════════════════════════════════════════════════════════════
   12. DOCTOR RATING STARS
   Usage: renderStars(4.5) → HTML string
   ═══════════════════════════════════════════════════════════════ */
function renderStars(rating, max = 5) {
    let html = '';
    for (let i = 1; i <= max; i++) {
        if (rating >= i)       html += '<i class="fa-solid fa-star text-warning"></i>';
        else if (rating >= i - 0.5) html += '<i class="fa-solid fa-star-half-stroke text-warning"></i>';
        else                   html += '<i class="fa-regular fa-star text-warning"></i>';
    }
    return html;
}

window.renderStars = renderStars;


/* ═══════════════════════════════════════════════════════════════
   13. NUMBER FORMAT (BDT)
   ═══════════════════════════════════════════════════════════════ */
function formatTaka(amount) {
    return '৳ ' + parseFloat(amount).toLocaleString('bn-BD', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

window.formatTaka = formatTaka;


/* ═══════════════════════════════════════════════════════════════
   14. INIT ON PAGE LOAD
   ═══════════════════════════════════════════════════════════════ */
onReady(() => {
    /* Auto-dismiss flash alerts after 5 sec */
    document.querySelectorAll('.alert.auto-dismiss').forEach(alert => {
        setTimeout(() => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            if (bsAlert) bsAlert.close();
        }, 5000);
    });

    /* Tooltip initialize */
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
        bootstrap.Tooltip.getOrCreateInstance(el);
    });

    /* Popover initialize */
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach(el => {
        bootstrap.Popover.getOrCreateInstance(el);
    });

    /* Start notification polling if logged in */
    if (MediConnect.userId) {
        NotificationPoller.start(30000); // poll every 30s
    }

    /* Confirm delete buttons */
    document.querySelectorAll('[data-confirm]').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            e.preventDefault();
            const msg  = btn.dataset.confirm || 'আপনি কি নিশ্চিত?';
            const type = btn.dataset.confirmType || 'danger';
            const ok   = await Confirm.show(msg, type);
            if (ok) {
                const href = btn.getAttribute('href');
                const form = btn.closest('form');
                if (href)  window.location.href = href;
                else if (form) form.submit();
            }
        });
    });

    /* Phone number formatting (01X-XXXXXXXX) */
    document.querySelectorAll('input[data-phone]').forEach(input => {
        input.addEventListener('input', () => {
            input.value = input.value.replace(/\D/g, '').slice(0, 11);
        });
    });

    /* Min date = today for all date inputs with data-min-today */
    document.querySelectorAll('input[type="date"][data-min-today]').forEach(input => {
        DateHelper.setMinToday(input);
    });

    /* Avatar preview inputs */
    document.querySelectorAll('input[data-avatar-preview]').forEach(input => {
        const targetSel = input.dataset.avatarPreview;
        const img = document.querySelector(targetSel);
        if (img) avatarPreview(input, img);
    });
});