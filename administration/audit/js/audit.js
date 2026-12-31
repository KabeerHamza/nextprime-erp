(function () {
    const table = document.getElementById('permissionAuditTable');
    if (!table) return;

    const tbody = table.querySelector('tbody');
    const allRows = Array.from(tbody.querySelectorAll('tr'));
    const search = document.getElementById('auditSearch');
    const actionFilter = document.getElementById('auditActionFilter');
    const dateFilter = document.getElementById('auditDateFilter');
    const pageSize = document.getElementById('auditPageSize');
    const info = document.getElementById('auditInfo');
    const pagination = document.getElementById('auditPagination');
    const columnToggle = document.getElementById('auditColumnToggle');
    const columnPanel = document.getElementById('auditColumnPanel');
    const headers = Array.from(table.querySelectorAll('thead th'));
    const visibleColumns = headers.map(() => true);
    let page = 1;
    let sortKey = 'created';
    let sortDirection = 'desc';

    function rowValue(row, key) {
        if (key === 'created') return row.dataset.created || '';
        if (key === 'action') return row.dataset.action || '';
        if (key === 'actor') return row.children[2]?.innerText || '';
        if (key === 'target') return row.children[3]?.innerText || '';
        if (key === 'permission') return row.children[4]?.innerText || '';
        return row.innerText || '';
    }

    function dateAllowed(row) {
        const value = dateFilter.value;
        if (!value) return true;
        const created = new Date((row.dataset.created || '').replace(' ', 'T'));
        if (Number.isNaN(created.getTime())) return true;
        const now = new Date();
        const start = new Date(now.getFullYear(), now.getMonth(), now.getDate());
        if (value === 'today') return created >= start;
        const daysAgo = new Date(start);
        daysAgo.setDate(daysAgo.getDate() - Number(value));
        return created >= daysAgo;
    }

    function filteredRows() {
        const term = search.value.trim().toLowerCase();
        const action = actionFilter.value;
        return allRows.filter((row) => {
            const matchesTerm = term === '' || (row.dataset.search || '').includes(term);
            const matchesAction = action === '' || row.dataset.action === action;
            return matchesTerm && matchesAction && dateAllowed(row);
        }).sort((a, b) => {
            const first = rowValue(a, sortKey).toLowerCase();
            const second = rowValue(b, sortKey).toLowerCase();
            return sortDirection === 'asc' ? first.localeCompare(second) : second.localeCompare(first);
        });
    }

    function cellText(cell) {
        return (cell?.innerText || '').replace(/\s+/g, ' ').trim();
    }

    function visibleHeaders() {
        return headers.filter((_, index) => visibleColumns[index]).map((header) => cellText(header));
    }

    function exportRows() {
        return filteredRows().map((row) => Array.from(row.children)
            .filter((_, index) => visibleColumns[index])
            .map((cell) => cellText(cell)));
    }

    function csvEscape(value) {
        return `"${String(value).replace(/"/g, '""')}"`;
    }

    function downloadFile(filename, mimeType, content) {
        const blob = new Blob([content], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(url);
    }

    function exportCsv(filename) {
        const lines = [visibleHeaders(), ...exportRows()].map((row) => row.map(csvEscape).join(','));
        downloadFile(filename, 'text/csv;charset=utf-8;', lines.join('\n'));
    }

    function exportXlsx() {
        const script = document.querySelector('script[src*="/administration/audit/js/audit.js"]');
        const scriptUrl = new URL(script?.src || window.location.href, window.location.href);
        const url = new URL('../actions/export-xlsx.php', scriptUrl);
        const columns = visibleColumns
            .map((visible, index) => visible ? index : null)
            .filter((index) => index !== null)
            .join(',');

        url.searchParams.set('columns', columns);

        if (search.value.trim() !== '') url.searchParams.set('search', search.value.trim());
        if (actionFilter.value !== '') url.searchParams.set('action', actionFilter.value);
        if (dateFilter.value !== '') url.searchParams.set('date', dateFilter.value);

        window.location.href = url.toString();
    }

    function printAudit() {
        const rows = [visibleHeaders(), ...exportRows()];
        const printWindow = window.open('', '_blank', 'width=1100,height=800');

        if (!printWindow) return;

        printWindow.document.write(`
            <!doctype html>
            <html>
            <head>
              <title>Permission Audit Log</title>
              <style>
                body { font-family: Arial, sans-serif; color:#0f172a; padding:24px; }
                h1 { font-size:22px; margin:0 0 18px; }
                table { width:100%; border-collapse:collapse; font-size:12px; }
                th, td { border:1px solid #d7dde8; padding:8px; text-align:left; vertical-align:top; }
                th { background:#eef2ff; color:#334155; }
              </style>
            </head>
            <body>
              <h1>Permission Audit Log</h1>
              <table>
                <thead><tr>${rows[0].map((cell) => `<th>${cell}</th>`).join('')}</tr></thead>
                <tbody>${rows.slice(1).map((row) => `<tr>${row.map((cell) => `<td>${cell}</td>`).join('')}</tr>`).join('')}</tbody>
              </table>
            </body>
            </html>
        `);
        printWindow.document.close();
        printWindow.focus();
        printWindow.print();
    }

    async function copyAudit() {
        const text = [visibleHeaders(), ...exportRows()].map((row) => row.join('\t')).join('\n');

        try {
            await navigator.clipboard.writeText(text);
            if (window.Swal) {
                Swal.fire({ icon: 'success', title: 'Copied', text: 'Audit rows copied to clipboard.', timer: 1400, showConfirmButton: false });
            }
        } catch (error) {
            const textarea = document.createElement('textarea');
            textarea.value = text;
            document.body.appendChild(textarea);
            textarea.select();
            document.execCommand('copy');
            textarea.remove();
        }
    }

    function applyColumnVisibility() {
        headers.forEach((header, index) => {
            header.style.display = visibleColumns[index] ? '' : 'none';
        });
        allRows.forEach((row) => {
            Array.from(row.children).forEach((cell, index) => {
                cell.style.display = visibleColumns[index] ? '' : 'none';
            });
        });
    }

    function buildColumnPanel() {
        columnPanel.innerHTML = '';
        headers.forEach((header, index) => {
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.checked = true;
            checkbox.addEventListener('change', () => {
                visibleColumns[index] = checkbox.checked;
                applyColumnVisibility();
            });
            label.appendChild(checkbox);
            label.appendChild(document.createTextNode(cellText(header)));
            columnPanel.appendChild(label);
        });
    }

    function button(label, disabled, active, onClick) {
        const item = document.createElement('button');
        item.type = 'button';
        item.className = 'audit-page-btn' + (active ? ' active' : '');
        item.textContent = label;
        item.disabled = disabled;
        item.addEventListener('click', onClick);
        return item;
    }

    function render() {
        const rows = filteredRows();
        const size = Number(pageSize.value || 25);
        const pages = Math.max(1, Math.ceil(rows.length / size));
        page = Math.min(page, pages);
        const start = (page - 1) * size;
        const visible = rows.slice(start, start + size);
        const visibleSet = new Set(visible);

        allRows.forEach((row) => row.style.display = visibleSet.has(row) ? '' : 'none');
        applyColumnVisibility();
        info.textContent = rows.length === 0 ? 'Showing 0 records' : `Showing ${start + 1} to ${start + visible.length} of ${rows.length} records`;
        pagination.innerHTML = '';
        pagination.appendChild(button('Prev', page === 1, false, () => { page--; render(); }));

        for (let i = Math.max(1, page - 2); i <= Math.min(pages, page + 2); i++) {
            pagination.appendChild(button(String(i), false, i === page, () => { page = i; render(); }));
        }

        pagination.appendChild(button('Next', page === pages, false, () => { page++; render(); }));
    }

    [search, actionFilter, dateFilter, pageSize].forEach((input) => {
        input.addEventListener('input', () => { page = 1; render(); });
        input.addEventListener('change', () => { page = 1; render(); });
    });

    table.querySelectorAll('th[data-sort]').forEach((th) => {
        th.addEventListener('click', () => {
            const next = th.dataset.sort;
            sortDirection = sortKey === next && sortDirection === 'asc' ? 'desc' : 'asc';
            sortKey = next;
            render();
        });
    });

    document.querySelectorAll('[data-audit-export]').forEach((button) => {
        button.addEventListener('click', () => {
            const action = button.dataset.auditExport;
            if (action === 'copy') copyAudit();
            if (action === 'csv') exportCsv('permission-audit-log.csv');
            if (action === 'excel') exportXlsx();
            if (action === 'pdf' || action === 'print') printAudit();
        });
    });

    columnToggle.addEventListener('click', () => {
        columnPanel.classList.toggle('open');
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.audit-column-menu')) {
            columnPanel.classList.remove('open');
        }
    });

    buildColumnPanel();
    render();
})();
