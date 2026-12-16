(() => {
  'use strict';

  // Feature-detect native popover for older browsers on narrow nav menu
  if (!Object.hasOwn(HTMLElement.prototype, 'popover')) {
    const menuBtn = document.querySelector('[popovertarget]');
    if (menuBtn) {
      const targetId = menuBtn.getAttribute('popovertarget');
      const targetEl = targetId ? document.getElementById(targetId) : null;
      if (targetEl) {
        menuBtn.addEventListener('click', () => {
          targetEl.hidden = !targetEl.hidden;
        });
      }
    }
  }

  // Open native <dialog> modals cleanly without inline onclick handlers
  document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
    trigger.addEventListener('click', () => {
      const dialogId = trigger.getAttribute('data-modal-open');
      const dialog = dialogId ? document.getElementById(dialogId) : null;
      if (!dialog || typeof dialog.showModal !== 'function') return;

      const form = dialog.querySelector('form[data-modal-form]');
      const actionUrl = trigger.getAttribute('data-action');
      if (form && actionUrl) {
        form.setAttribute('action', actionUrl);
      }

      const targetLabel = trigger.getAttribute('data-target-label');
      const labelSlot = dialog.querySelector('[data-modal-target]');
      if (labelSlot && targetLabel !== null) {
        labelSlot.textContent = targetLabel;
      }

      const reasonText = trigger.getAttribute('data-reason');
      const reasonSlot = dialog.querySelector('[data-modal-reason]');
      if (reasonSlot) {
        reasonSlot.textContent = reasonText ? `Alasan mahasiswa: "${reasonText}"` : '';
      }

      if (form) {
        const prefillMap = {
          'data-day': 'day_of_week',
          'data-start-time': 'start_time',
          'data-end-time': 'end_time',
          'data-location-id': 'location_id',
          'data-default-location-id': 'default_location_id',
        };
        Object.entries(prefillMap).forEach(([attr, fieldName]) => {
          const val = trigger.getAttribute(attr);
          if (val !== null && val !== '') {
            const input = form.querySelector(`[name="${fieldName}"]`);
            if (input) {
              input.value = val;
            }
          }
        });
      }

      dialog.showModal();
    });
  });

  // Cancel buttons for native <dialog>
  document.querySelectorAll('[data-modal-close]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const dialog = btn.closest('dialog');
      if (dialog) {
        dialog.close('cancel');
      }
    });
  });

  // Password unmask toggle with aria-pressed
  document.querySelectorAll('[data-toggle-password]').forEach((toggleBtn) => {
    toggleBtn.addEventListener('click', () => {
      const targetId = toggleBtn.getAttribute('data-toggle-password');
      const input = targetId ? document.getElementById(targetId) : null;
      if (!input) return;

      const isHidden = input.getAttribute('type') === 'password';
      input.setAttribute('type', isHidden ? 'text' : 'password');
      toggleBtn.setAttribute('aria-pressed', isHidden ? 'true' : 'false');
      toggleBtn.textContent = isHidden ? 'Sembunyikan' : 'Tampilkan';
    });
  });

  // Prevent double-POST while keeping HTML5 native validation intact
  document.querySelectorAll('form[data-prevent-double-submit]').forEach((form) => {
    form.addEventListener('submit', () => {
      if (typeof form.checkValidity === 'function' && !form.checkValidity()) {
        return;
      }
      const submitBtn = form.querySelector('button[type="submit"]');
      if (submitBtn) {
        submitBtn.disabled = true;
      }
    });
  });
})();
