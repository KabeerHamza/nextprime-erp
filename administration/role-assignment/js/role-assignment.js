(function () {
    const staffSelect = document.getElementById('staffID');
    const formCard = document.getElementById('roleAssignmentForm');

    document.querySelectorAll('[data-edit-role-assignment]').forEach((button) => {
        button.addEventListener('click', () => {
            if (staffSelect) {
                staffSelect.value = button.dataset.staff || '';
            }

            const roles = button.dataset.roles ? button.dataset.roles.split(',') : [];

            document.querySelectorAll('input[name="roles[]"]').forEach((input) => {
                input.checked = roles.includes(input.value);
            });

            formCard?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
})();
