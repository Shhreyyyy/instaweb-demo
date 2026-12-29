(() => {
    const initialData = window.SALON_INITIAL_DATA;
    if (!initialData || !Array.isArray(initialData.days)) {
        return;
    }

    let availability = initialData;
    let activeDayIndex = Math.max(
        0,
        availability.days.findIndex((day) => day.free_count > 0)
    );
    let selectedSlotStart = '';

    const dayTabsEl = document.getElementById('dayTabs');
    const slotsPanelEl = document.getElementById('slotsPanel');
    const formEl = document.getElementById('bookingForm');
    const selectedSlotInput = document.getElementById('selectedSlotInput');
    const selectedSlotBox = document.getElementById('selectedSlotBox');
    const selectedSlotText = document.getElementById('selectedSlotText');
    const nameInput = document.getElementById('customerName');
    const phoneInput = document.getElementById('customerPhone');
    const submitBtn = document.getElementById('bookSubmitBtn');
    const refreshBtn = document.getElementById('refreshSlotsBtn');
    const statusBanner = document.getElementById('statusBanner');
    const csrfMeta = document.querySelector('meta[name="csrf-token"]');
    const csrfToken = csrfMeta ? csrfMeta.getAttribute('content') : '';

    function showBanner(type, message) {
        statusBanner.className = `banner banner-${type}`;
        statusBanner.textContent = message;
        statusBanner.hidden = false;
    }

    function clearSelection() {
        selectedSlotStart = '';
        selectedSlotInput.value = '';
        selectedSlotText.textContent = 'Choose a slot on the left';
        selectedSlotBox.classList.remove('has-selection');
        submitBtn.disabled = true;
    }

    function selectSlot(day, slot) {
        selectedSlotStart = slot.start;
        selectedSlotInput.value = slot.start;
        selectedSlotText.textContent = `${day.day_label}, ${day.date_label} • ${slot.time_range}`;
        selectedSlotBox.classList.add('has-selection');
        submitBtn.disabled = false;

        slotsPanelEl.querySelectorAll('.slot-btn').forEach((btn) => {
            btn.classList.toggle('is-selected', btn.dataset.slotStart === slot.start);
        });
    }

    function renderDayTabs() {
        dayTabsEl.innerHTML = '';
        availability.days.forEach((day, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'tab');
            btn.className = `day-tab${idx === activeDayIndex ? ' is-active' : ''}`;
            btn.setAttribute('aria-selected', idx === activeDayIndex ? 'true' : 'false');
            btn.dataset.dayIndex = String(idx);

            const nameSpan = document.createElement('span');
            nameSpan.className = 'day-name';
            nameSpan.textContent = day.day_label;

            const dateSpan = document.createElement('span');
            dateSpan.className = 'day-date';
            dateSpan.textContent = day.date_label;

            const countSpan = document.createElement('span');
            countSpan.className = 'day-count';
            countSpan.textContent = `${day.free_count} free`;

            btn.append(nameSpan, dateSpan, countSpan);
            btn.addEventListener('click', () => {
                activeDayIndex = idx;
                renderDayTabs();
                renderSlots();
            });

            dayTabsEl.appendChild(btn);
        });
    }

    function renderSlots() {
        const day = availability.days[activeDayIndex];
        slotsPanelEl.innerHTML = '';

        if (!day || day.slots.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'empty-state';
            empty.textContent = 'No free slots remaining for this day. Please pick another day.';
            slotsPanelEl.appendChild(empty);
            return;
        }

        const grid = document.createElement('div');
        grid.className = 'slot-grid';

        day.slots.forEach((slot) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = `slot-btn${slot.start === selectedSlotStart ? ' is-selected' : ''}`;
            btn.dataset.slotStart = slot.start;
            btn.textContent = slot.label;
            btn.addEventListener('click', () => selectSlot(day, slot));
            grid.appendChild(btn);
        });

        slotsPanelEl.appendChild(grid);
    }

    async function refreshAvailability(keepSelection = true) {
        try {
            const res = await fetch('/api/slots.php', { headers: { Accept: 'application/json' } });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                throw new Error(data.error || 'Could not refresh slots.');
            }

            availability = data;

            if (keepSelection && selectedSlotStart) {
                const stillFree = availability.days.some((day) =>
                    day.slots.some((slot) => slot.start === selectedSlotStart)
                );
                if (!stillFree) {
                    clearSelection();
                }
            } else if (!keepSelection) {
                clearSelection();
            }

            renderDayTabs();
            renderSlots();
        } catch (err) {
            showBanner('error', err.message || 'Could not refresh available slots.');
        }
    }

    renderDayTabs();
    renderSlots();

    refreshBtn.addEventListener('click', async () => {
        refreshBtn.disabled = true;
        refreshBtn.textContent = 'Refreshing…';
        await refreshAvailability(true);
        refreshBtn.disabled = false;
        refreshBtn.textContent = 'Refresh slots';
    });

    formEl.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!selectedSlotStart) {
            showBanner('error', 'Please choose a free time slot first.');
            return;
        }

        const customerName = nameInput.value.trim();
        const customerPhone = phoneInput.value.trim();

        if (customerName.length < 2) {
            showBanner('error', 'Please enter your name (at least 2 characters).');
            nameInput.focus();
            return;
        }

        if (customerPhone.replace(/\D/g, '').length < 7) {
            showBanner('error', 'Please enter a valid phone number.');
            phoneInput.focus();
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Booking…';

        try {
            const res = await fetch('/api/book.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-Token': csrfToken,
                },
                body: JSON.stringify({
                    csrf_token: csrfToken,
                    slot_start: selectedSlotStart,
                    customer_name: customerName,
                    customer_phone: customerPhone,
                }),
            });

            const data = await res.json();

            if (res.ok && data.ok) {
                const b = data.booking;
                showBanner(
                    'success',
                    `Confirmed! Booking #${b.id} for ${b.customer_name} (${b.customer_phone}) on ${b.slot_label}.`
                );
                nameInput.value = '';
                phoneInput.value = '';
                await refreshAvailability(false);
                return;
            }

            if (res.status === 409) {
                showBanner('error', data.error || 'That slot was just booked by someone else.');
                await refreshAvailability(false);
                return;
            }

            showBanner('error', data.error || 'Could not complete your booking. Please try again.');
        } catch (err) {
            showBanner('error', 'Network error while booking. Please try again.');
        } finally {
            submitBtn.textContent = 'Book Appointment';
            submitBtn.disabled = !selectedSlotStart;
        }
    });
})();
