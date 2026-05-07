/**
 * ============================================================
 *  MediConnect BD — Booking Page JavaScript
 *  File    : public/assets/js/booking.js
 *  Info    : Available slot loading, date picker, step wizard,
 *            payment method selection, booking confirmation
 *  Requires: app.js (ajax, Toast, DateHelper)
 * ============================================================
 */

'use strict';

/* ── Module ──────────────────────────────────────────────────── */
const Booking = (() => {

    /* Config — PHP থেকে data-* বা hidden input দিয়ে set করা হয় */
    let doctorId   = 0;
    let onlineFee  = 0;
    let chamberFee = 0;
    let selectedDate = '';
    let selectedTime = '';
    let selectedType = 'online';

    /* DOM refs */
    let dateInput, slotContainer, slotLoadingEl, slotEmptyEl;
    let typeOnline, typeInPerson, feeBadge;
    let complaintInput, submitBtn;

    /* ── Init ─────────────────────────────────────────────── */
    function init() {
        doctorId   = parseInt(document.getElementById('booking-form')?.dataset.doctorId   || '0');
        onlineFee  = parseFloat(document.getElementById('booking-form')?.dataset.onlineFee  || '0');
        chamberFee = parseFloat(document.getElementById('booking-form')?.dataset.chamberFee || '0');

        dateInput      = document.getElementById('appt_date');
        slotContainer  = document.getElementById('slot-container');
        slotLoadingEl  = document.getElementById('slot-loading');
        slotEmptyEl    = document.getElementById('slot-empty');
        typeOnline     = document.getElementById('type-online');
        typeInPerson   = document.getElementById('type-inperson');
        feeBadge       = document.getElementById('fee-display');
        complaintInput = document.getElementById('complaint');
        submitBtn      = document.getElementById('booking-submit-btn');

        if (!doctorId || !dateInput) return;

        /* Date change → load slots */
        dateInput.addEventListener('change', () => {
            selectedDate = dateInput.value;
            selectedTime = '';
            _loadSlots();
        });

        /* Type toggle */
        typeOnline?.addEventListener('change',   () => _onTypeChange('online'));
        typeInPerson?.addEventListener('change', () => _onTypeChange('in_person'));

        /* Form submit */
        document.getElementById('booking-form')?.addEventListener('submit', _handleSubmit);

        /* Set default fee */
        _updateFeeDisplay();

        /* Min date = today */
        DateHelper.setMinToday(dateInput);

        /* Step wizard */
        _initSteps();
    }

    /* ── Load Available Slots ─────────────────────────────── */
    async function _loadSlots() {
        if (!selectedDate || !doctorId) return;

        _showSlotLoading(true);
        slotContainer.innerHTML = '';

        try {
            const data = await ajax.get('/api/slots.php', {
                doctor_id: doctorId,
                date: selectedDate,
                type: selectedType,
            });

            _showSlotLoading(false);

            if (!data.slots || data.slots.length === 0) {
                slotEmptyEl.style.display = '';
                return;
            }

            slotEmptyEl.style.display = 'none';
            _renderSlots(data.slots);

        } catch (err) {
            _showSlotLoading(false);
            Toast.error('Slot লোড করতে সমস্যা হয়েছে। আবার চেষ্টা করুন।');
            console.error('[Booking] slot load error:', err);
        }
    }

    /* ── Render Slot Buttons ──────────────────────────────── */
    function _renderSlots(slots) {
        const morning   = slots.filter(s => parseInt(s.time) < 12);
        const afternoon = slots.filter(s => parseInt(s.time) >= 12 && parseInt(s.time) < 17);
        const evening   = slots.filter(s => parseInt(s.time) >= 17);

        const sections = [
            { label: '🌅 সকাল', slots: morning },
            { label: '☀️ দুপুর', slots: afternoon },
            { label: '🌆 বিকাল/সন্ধ্যা', slots: evening },
        ];

        sections.forEach(sec => {
            if (!sec.slots.length) return;
            const wrap = document.createElement('div');
            wrap.className = 'mb-3';
            wrap.innerHTML = `<p class="small text-muted fw-semibold mb-2">${sec.label}</p>
                              <div class="d-flex flex-wrap gap-2" id="sec-slots"></div>`;
            const grid = wrap.querySelector('#sec-slots');

            sec.slots.forEach(slot => {
                const btn = document.createElement('button');
                btn.type      = 'button';
                btn.className = `btn btn-sm ${slot.available ? 'btn-outline-primary' : 'btn-outline-secondary disabled'} slot-btn`;
                btn.textContent = DateHelper.formatTimeBn(slot.time);
                btn.dataset.time = slot.time;
                btn.disabled = !slot.available;

                if (slot.available) {
                    btn.addEventListener('click', () => _selectSlot(btn, slot.time));
                }

                grid.appendChild(btn);
            });

            slotContainer.appendChild(wrap);
        });
    }

    /* ── Select Slot ──────────────────────────────────────── */
    function _selectSlot(btn, time) {
        // deselect others
        slotContainer.querySelectorAll('.slot-btn').forEach(b => {
            b.classList.remove('btn-primary');
            b.classList.add('btn-outline-primary');
        });
        btn.classList.remove('btn-outline-primary');
        btn.classList.add('btn-primary');

        selectedTime = time;

        // update hidden input
        const hidden = document.getElementById('appt_time');
        if (hidden) hidden.value = time;

        // move to next step
        _goToStep(2);
    }

    /* ── Appointment Type Change ──────────────────────────── */
    function _onTypeChange(type) {
        selectedType = type;
        _updateFeeDisplay();
        if (selectedDate) _loadSlots(); // reload slots for new type
    }

    /* ── Fee Display ──────────────────────────────────────── */
    function _updateFeeDisplay() {
        if (!feeBadge) return;
        const fee = selectedType === 'online' ? onlineFee : chamberFee;
        feeBadge.textContent = formatTaka(fee);

        const hidden = document.getElementById('appt_fee');
        if (hidden) hidden.value = fee;
    }

    /* ── Slot Loading Indicator ───────────────────────────── */
    function _showSlotLoading(show) {
        if (slotLoadingEl) slotLoadingEl.style.display = show ? '' : 'none';
        if (slotEmptyEl)   slotEmptyEl.style.display   = 'none';
    }

    /* ── Step Wizard ──────────────────────────────────────── */
    let currentStep = 1;

    function _initSteps() {
        _goToStep(1);
        document.querySelectorAll('[data-step-next]').forEach(btn => {
            btn.addEventListener('click', () => {
                const next = parseInt(btn.dataset.stepNext);
                if (_validateStep(currentStep)) _goToStep(next);
            });
        });
        document.querySelectorAll('[data-step-back]').forEach(btn => {
            btn.addEventListener('click', () => {
                const back = parseInt(btn.dataset.stepBack);
                _goToStep(back);
            });
        });
    }

    function _goToStep(n) {
        currentStep = n;
        document.querySelectorAll('[data-step]').forEach(el => {
            el.style.display = parseInt(el.dataset.step) === n ? '' : 'none';
        });
        document.querySelectorAll('[data-step-indicator]').forEach(el => {
            const s = parseInt(el.dataset.stepIndicator);
            el.classList.toggle('active',    s === n);
            el.classList.toggle('completed', s < n);
        });
        _updateSummary();
    }

    function _validateStep(step) {
        if (step === 1) {
            if (!selectedDate) { Toast.warning('তারিখ নির্বাচন করুন।'); return false; }
            if (!selectedTime) { Toast.warning('সময় নির্বাচন করুন।');  return false; }
        }
        if (step === 2) {
            const complaint = complaintInput?.value.trim() || '';
            if (complaint.length < 10) { Toast.warning('সমস্যার বিবরণ কমপক্ষে ১০ অক্ষর লিখুন।'); return false; }
        }
        return true;
    }

    /* ── Summary Panel ────────────────────────────────────── */
    function _updateSummary() {
        const summaryDate = document.getElementById('summary-date');
        const summaryTime = document.getElementById('summary-time');
        const summaryType = document.getElementById('summary-type');
        const summaryFee  = document.getElementById('summary-fee');

        if (summaryDate) summaryDate.textContent = selectedDate ? DateHelper.formatBn(selectedDate) : '—';
        if (summaryTime) summaryTime.textContent = selectedTime ? DateHelper.formatTimeBn(selectedTime) : '—';
        if (summaryType) summaryType.textContent = selectedType === 'online' ? 'অনলাইন ভিডিও কল' : 'সরাসরি চেম্বারে';
        if (summaryFee)  summaryFee.textContent  = formatTaka(selectedType === 'online' ? onlineFee : chamberFee);
    }

    /* ── Payment Method Selection ─────────────────────────── */
    function initPaymentMethods() {
        const methods = document.querySelectorAll('.payment-method-card');
        methods.forEach(card => {
            card.addEventListener('click', () => {
                methods.forEach(c => c.classList.remove('selected', 'border-primary'));
                card.classList.add('selected', 'border-primary');
                const method = card.dataset.method;
                const hidden = document.getElementById('payment_method');
                if (hidden) hidden.value = method;
                _showPaymentDetails(method);
            });
        });
    }

    function _showPaymentDetails(method) {
        document.querySelectorAll('.payment-detail').forEach(el => {
            el.style.display = el.dataset.for === method ? '' : 'none';
        });
    }

    /* ── Form Submit ──────────────────────────────────────── */
    async function _handleSubmit(e) {
        if (!submitBtn) return;
        if (!_validateStep(1) || !_validateStep(2)) {
            e.preventDefault();
            return;
        }
        const stopLoad = btnLoading(submitBtn, 'Booking হচ্ছে...');
        // form submits normally (PHP handles it)
        // Re-enable if PHP returns with error (page reloads)
        setTimeout(stopLoad, 8000);
    }

    /* ── Doctor Search Filter (doctors.php) ─────────────── */
    function initDoctorFilter() {
        const form   = document.getElementById('doctor-filter-form');
        const grid   = document.getElementById('doctors-grid');
        const loading = document.getElementById('doctors-loading');
        const empty  = document.getElementById('doctors-empty');
        if (!form || !grid) return;

        const doSearch = debounce(async () => {
            const fd = new FormData(form);
            const params = Object.fromEntries(fd.entries());
            params.ajax = '1';

            if (loading) loading.style.display = '';
            grid.style.opacity = '0.5';

            try {
                const data = await ajax.get('/public/doctors.php', params);
                if (data.html !== undefined) {
                    grid.innerHTML   = data.html;
                    grid.style.opacity = '1';
                    if (empty) empty.style.display = data.total === 0 ? '' : 'none';
                }
            } catch (_) {
                Toast.error('ডাক্তার লোড করতে সমস্যা হয়েছে।');
                grid.style.opacity = '1';
            } finally {
                if (loading) loading.style.display = 'none';
            }
        }, 400);

        form.querySelectorAll('select, input[type="range"]').forEach(el => {
            el.addEventListener('change', doSearch);
        });
        form.querySelector('input[type="search"]')?.addEventListener('input', doSearch);
    }

    /* ── Public API ───────────────────────────────────────── */
    return { init, initPaymentMethods, initDoctorFilter };

})();


/* ── Auto-init on DOM Ready ──────────────────────────────────── */
document.addEventListener('DOMContentLoaded', () => {
    if (document.getElementById('booking-form'))    Booking.init();
    if (document.getElementById('payment-methods')) Booking.initPaymentMethods();
    if (document.getElementById('doctor-filter-form')) Booking.initDoctorFilter();
});