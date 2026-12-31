(function () {
    const form = document.getElementById('passwordResetForm');
    const staffSelect = document.getElementById('staffID');
    const newPassword = document.getElementById('newPassword');
    const confirmPassword = document.getElementById('confirmPassword');

    document.querySelectorAll('[data-select-password-staff]').forEach((button) => {
        button.addEventListener('click', () => {
            if (staffSelect) {
                staffSelect.value = button.dataset.selectPasswordStaff || '';
            }

            if (newPassword) {
                newPassword.value = '';
            }

            if (confirmPassword) {
                confirmPassword.value = '';
                confirmPassword.setCustomValidity('');
            }

            form?.scrollIntoView({ behavior: 'smooth', block: 'start' });
            newPassword?.focus();
        });
    });

    form?.addEventListener('submit', (event) => {
        if (!newPassword || !confirmPassword || newPassword.value === confirmPassword.value) {
            return;
        }

        event.preventDefault();
        confirmPassword.setCustomValidity('Password confirmation does not match.');
        confirmPassword.reportValidity();

        return;
    });

    form?.addEventListener('submit', (event) => {
        if (event.defaultPrevented || typeof window.submitFeatureForm !== 'function') {
            return;
        }

        event.preventDefault();
        window.submitFeatureForm(form, {
            loadingText: 'Resetting...',
            reset: true,
            successTitle: 'Password Reset'
        });
    });

    confirmPassword?.addEventListener('input', () => {
        confirmPassword.setCustomValidity('');
    });
})();
