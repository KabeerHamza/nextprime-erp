(function () {
    const label = document.getElementById('link');
    const key = document.getElementById('permission_key');
    const permissionForm = document.getElementById('permissionForm');

    label?.addEventListener('input', function () {
        if (key?.dataset.touched === '1') return;

        key.value = this.value
            .trim()
            .toLowerCase()
            .replace(/[^a-z0-9_.]+/g, '.')
            .replace(/\.+/g, '.')
            .replace(/^\.+|\.+$/g, '');
    });

    key?.addEventListener('input', function () {
        this.dataset.touched = '1';
    });

    document.querySelectorAll('.edit-permission').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('permID').value = button.dataset.id || '';
            label.value = button.dataset.link || '';
            key.value = button.dataset.key || '';
            key.dataset.touched = '1';
            document.getElementById('category').value = button.dataset.category || 'General';
            document.getElementById('path').value = button.dataset.path || '#';
            document.getElementById('fonts').value = button.dataset.fonts || 'icon-menu';
            document.getElementById('guard_name').value = button.dataset.guard || 'web';
            document.getElementById('sort_order').value = button.dataset.sort || '0';
            document.getElementById('description').value = button.dataset.description || '';
            document.getElementById('is_active').checked = button.dataset.active === '1';
            permissionForm?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
})();

