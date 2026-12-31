(function () {
    const tabs = Array.from(document.querySelectorAll('.settings-tab'));
    const panels = Array.from(document.querySelectorAll('.settings-panel'));

    function activateSettingsTab(groupKey, shouldUpdateHash) {
        tabs.forEach((tab) => {
            const isActive = tab.dataset.settingsTab === groupKey;
            tab.classList.toggle('secondary', !isActive);
        });

        panels.forEach((panel) => {
            panel.style.display = panel.dataset.settingsPanel === groupKey ? '' : 'none';
        });

        if (shouldUpdateHash && window.history && window.history.replaceState) {
            window.history.replaceState(null, '', '#settings-' + groupKey);
        }
    }

    tabs.forEach((tab) => {
        tab.addEventListener('click', () => activateSettingsTab(tab.dataset.settingsTab, true));
    });

    const hashGroup = window.location.hash.replace('#settings-', '');
    if (hashGroup && tabs.some((tab) => tab.dataset.settingsTab === hashGroup)) {
        activateSettingsTab(hashGroup, false);
    }

    document.querySelectorAll('.settings-form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (event.defaultPrevented || typeof window.submitFeatureForm !== 'function') {
                return;
            }

            event.preventDefault();
            window.submitFeatureForm(form, {
                loadingText: 'Saving...',
                successTitle: 'Settings Saved',
                onSuccess: () => {
                    form.querySelectorAll('input[type="password"]').forEach((input) => {
                        input.value = '';
                    });
                }
            });
        });
    });
})();
