(() => {
    const dateTimeFormat = 'Y-m-d\\TH:i';

    function normalizedValue(input, value) {
        if (!value) return '';
        if (input.dataset.adminPicker === 'datetime') {
            return String(value).replace(' ', 'T').slice(0, 16);
        }
        return String(value).slice(0, 10);
    }

    window.setAdminDateValue = (id, value) => {
        const input = document.getElementById(id);
        if (!input) return;
        const normalized = normalizedValue(input, value);
        if (input._flatpickr) {
            input._flatpickr.setDate(normalized, false, input.dataset.adminPicker === 'datetime' ? dateTimeFormat : 'Y-m-d');
        } else {
            input.value = normalized;
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (typeof window.flatpickr !== 'function') return;
        document.querySelectorAll('[data-admin-picker]').forEach(input => {
            const dateTime = input.dataset.adminPicker === 'datetime';
            window.flatpickr(input, {
                altInput: true,
                altFormat: dateTime ? 'd M Y, H:i' : 'd M Y',
                dateFormat: dateTime ? dateTimeFormat : 'Y-m-d',
                enableTime: dateTime,
                time_24hr: true,
                minuteIncrement: 5,
                disableMobile: true,
                allowInput: false,
                minDate: input.min || undefined,
            });
            input._flatpickr.altInput.setAttribute('aria-label', input.labels?.[0]?.textContent.trim() || 'Select date');
        });
    });
})();
