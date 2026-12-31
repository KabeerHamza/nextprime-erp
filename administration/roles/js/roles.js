(function () {
    const roleForm = document.getElementById('roleForm');
    const roleSelect = document.getElementById('permissionRoleID');

    document.querySelectorAll('.edit-role').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('roleID').value = button.dataset.id || '';
            document.getElementById('roleName').value = button.dataset.name || '';
            document.getElementById('guard_name').value = button.dataset.guard || 'web';
            document.getElementById('description').value = button.dataset.description || '';
            roleForm?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });

    roleSelect?.addEventListener('change', function () {
        const permissions = this.options[this.selectedIndex]?.dataset.permissions
            ? this.options[this.selectedIndex].dataset.permissions.split(',')
            : [];

        document.querySelectorAll('input[name="permissions[]"]').forEach((input) => {
            input.checked = permissions.includes(input.value);
        });
    });
})();

