(() => {
  const apiBase = 'api.php';
  const currencyCode = document.body?.dataset?.currencyCode || 'USD';

  const moneyFormatter = new Intl.NumberFormat('en-US', {
    style: 'currency',
    currency: currencyCode,
  });

  const state = {
    slotRequestId: 0,
    summaryTimer: null,
  };

  function $(selector, root = document) {
    return root.querySelector(selector);
  }

  function $all(selector, root = document) {
    return Array.from(root.querySelectorAll(selector));
  }

  function formatMoney(cents) {
    return moneyFormatter.format((Number(cents) || 0) / 100);
  }

  function toHumanDate(value) {
    if (!value) return 'n/a';
    return String(value).replace('T', ' ').slice(0, 16);
  }

  function setSummaryCard(key, value, hint) {
    const valueNode = document.querySelector(`[data-summary-value="${key}"]`);
    const hintNode = document.querySelector(`[data-summary-hint="${key}"]`);
    const cardNode = document.querySelector(`[data-summary-card="${key}"]`);

    if (valueNode) {
      valueNode.textContent = value;
    }

    if (hintNode && typeof hint === 'string') {
      hintNode.textContent = hint;
    }

    if (cardNode) {
      cardNode.classList.add('card-pulse');
      window.setTimeout(() => cardNode.classList.remove('card-pulse'), 500);
    }
  }

  async function requestJSON(url) {
    const response = await fetch(url, {
      headers: {
        Accept: 'application/json',
      },
      credentials: 'same-origin',
    });

    if (!response.ok) {
      const fallback = await response.text();
      throw new Error(fallback || `Request failed with status ${response.status}`);
    }

    return response.json();
  }

  function clearSelectedSlot(form) {
    const slotStart = $('#selected_slot_start', form);
    const slotEnd = $('#selected_slot_end', form);
    const slotStaff = $('#selected_slot_staff_id', form);
    const slotLabel = $('#selected-slot-label');

    if (slotStart) slotStart.value = '';
    if (slotEnd) slotEnd.value = '';
    if (slotStaff) slotStaff.value = '';
    if (slotLabel) slotLabel.textContent = 'None selected';
  }

  function applySlot(form, slot, button = null) {
    const slotStart = $('#selected_slot_start', form);
    const slotEnd = $('#selected_slot_end', form);
    const slotStaff = $('#selected_slot_staff_id', form);
    const slotLabel = $('#selected-slot-label');
    const dateInput = $('#appointment_date', form);
    const timeInput = $('#appointment_time', form);
    const staffSelect = $('#staff_id', form);

    if (slotStart) slotStart.value = slot.start;
    if (slotEnd) slotEnd.value = slot.end;
    if (slotStaff) slotStaff.value = String(slot.staff_id);
    if (dateInput) dateInput.value = String(slot.start).slice(0, 10);
    if (timeInput) timeInput.value = String(slot.start).slice(11, 16);
    if (staffSelect) staffSelect.value = String(slot.staff_id);
    if (slotLabel) slotLabel.textContent = slot.label || toHumanDate(slot.start);

    $all('.slot-chip.is-active').forEach((node) => node.classList.remove('is-active'));
    if (button) {
      button.classList.add('is-active');
    }
  }

  function renderSlots(form, slots, selectedSignature) {
    const results = $('#slot-results', form);
    if (!results) return;

    const emptyLabel = results.dataset.emptyLabel || 'No slots available.';
    if (!Array.isArray(slots) || slots.length === 0) {
      results.replaceChildren();
      const empty = document.createElement('div');
      empty.className = 'empty-state';
      const strong = document.createElement('strong');
      strong.textContent = 'No available slots';
      const span = document.createElement('span');
      span.textContent = emptyLabel;
      empty.append(strong, span);
      results.append(empty);
      return;
    }

    results.replaceChildren();
    slots.forEach((slot) => {
      const signature = `${slot.staff_id}|${slot.start}`;
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'slot-chip';
      if (signature === selectedSignature) {
        button.classList.add('is-active');
      }
      button.dataset.slot = encodeURIComponent(JSON.stringify(slot));

      const strong = document.createElement('strong');
      strong.textContent = slot.label;

      const span = document.createElement('span');
      span.textContent = toHumanDate(slot.start);

      button.append(strong, span);
      button.addEventListener('click', () => {
        const parsedSlot = JSON.parse(decodeURIComponent(button.dataset.slot));
        applySlot(form, parsedSlot, button);
      });

      results.append(button);
    });
  }

  async function loadSlots(form) {
    const results = $('#slot-results', form);
    if (!results) return;

    const serviceId = $('#service_id', form)?.value || '';
    const date = $('#appointment_date', form)?.value || '';
    const staffId = $('#staff_id', form)?.value || '';
    const slotStart = $('#selected_slot_start', form)?.value || '';
    const slotStaff = $('#selected_slot_staff_id', form)?.value || '';
    const selectedSignature = slotStart ? `${slotStaff}|${slotStart}` : '';

    if (!serviceId || !date) {
      results.innerHTML = `
        <div class="empty-state">
          <strong>Select a service and date</strong>
          <span>Then we will fetch matching slots for you.</span>
        </div>
      `;
      return;
    }

    const requestId = ++state.slotRequestId;
    results.innerHTML = `
      <div class="slot-loading">
        <span class="spinner"></span>
        <span>Loading slots...</span>
      </div>
    `;

    try {
      const query = new URLSearchParams({
        action: 'slots',
        service_id: serviceId,
        date,
      });

      if (staffId) {
        query.set('staff_id', staffId);
      }

      const payload = await requestJSON(`${apiBase}?${query.toString()}`);
      if (requestId !== state.slotRequestId) {
        return;
      }

      renderSlots(form, payload.slots || [], selectedSignature);
    } catch (error) {
      if (requestId !== state.slotRequestId) {
        return;
      }

      results.innerHTML = `
        <div class="empty-state">
          <strong>Unable to load slots</strong>
          <span>${error.message}</span>
        </div>
      `;
    }
  }

  async function refreshSummary() {
    const cards = document.querySelector('[data-summary-card="total"]');
    if (!cards) return;

    try {
      const payload = await requestJSON(`${apiBase}?action=summary`);
      const summary = payload.summary || {};
      setSummaryCard('total', String(summary.total ?? 0));
      setSummaryCard('today', String(summary.today ?? 0));
      setSummaryCard('pending', String(summary.pending ?? 0));
      setSummaryCard('revenue', formatMoney(summary.revenue_cents ?? 0));
      setSummaryCard('notifications', String(summary.queued_notifications ?? 0));

      const nextNode = document.querySelector('[data-summary-value="next"]');
      const nextHint = document.querySelector('[data-summary-hint="next"]');
      if (nextNode) {
        nextNode.textContent = summary.next_appointment ? 'Soon' : 'Idle';
      }
      if (nextHint) {
        nextHint.textContent = summary.next_appointment
          ? `${toHumanDate(summary.next_appointment.appointment_start)} · ${summary.next_appointment.service_name}`
          : 'No upcoming appointment';
      }
    } catch (error) {
      console.debug('Summary refresh skipped:', error.message);
    }
  }

  function initBookingForm() {
    const form = $('#booking-form');
    if (!form) return;

    const serviceInput = $('#service_id', form);
    const dateInput = $('#appointment_date', form);
    const staffInput = $('#staff_id', form);
    const timeInput = $('#appointment_time', form);

    const scheduleLoad = () => {
      clearSelectedSlot(form);
      window.clearTimeout(state.slotTimer);
      state.slotTimer = window.setTimeout(() => loadSlots(form), 180);
    };

    [serviceInput, dateInput, staffInput].forEach((element) => {
      if (!element) return;
      element.addEventListener('change', scheduleLoad);
      element.addEventListener('input', scheduleLoad);
    });

    if (timeInput) {
      timeInput.addEventListener('input', () => {
        clearSelectedSlot(form);
      });
    }

    loadSlots(form);
  }

  function initSummaryRefresh() {
    if (!document.querySelector('[data-summary-card="total"]')) {
      return;
    }

    refreshSummary();
    state.summaryTimer = window.setInterval(refreshSummary, 15000);
    window.addEventListener('focus', refreshSummary);
  }

  document.addEventListener('DOMContentLoaded', () => {
    initBookingForm();
    initSummaryRefresh();
  });
})();
