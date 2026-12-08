const debounce = (fn, delay) => {
    let timeoutId;
    return (...args) => {
        clearTimeout(timeoutId);
        timeoutId = setTimeout(() => fn(...args), delay);
    };
};

const initializeSidebar = () => {
    const sidebar = document.querySelector('[data-sidebar]');
    const overlay = document.querySelector('[data-sidebar-overlay]');
    const content = document.querySelector('[data-sidebar-content]');
    const toggles = document.querySelectorAll('[data-sidebar-toggle]');

    if (!sidebar || !overlay) {
        return;
    }

    const isDesktop = () => window.matchMedia('(min-width: 1024px)').matches;

    const setOpen = (isOpen) => {
        sidebar.classList.remove('-translate-x-full', 'lg:-translate-x-full', 'translate-x-0', 'lg:translate-x-0');
        sidebar.classList.add(isOpen ? 'translate-x-0' : '-translate-x-full', isOpen ? 'lg:translate-x-0' : 'lg:-translate-x-full');

        overlay.classList.toggle('hidden', !isOpen || isDesktop());
        document.body.classList.toggle('overflow-hidden', isOpen && !isDesktop());
        content?.classList.toggle('lg:pl-[250px]', isOpen);
        content?.classList.toggle('lg:pl-0', !isOpen);

        toggles.forEach((toggle) => toggle.setAttribute('aria-expanded', String(isOpen)));
    };

    toggles.forEach((toggle) => toggle.addEventListener('click', () => {
        setOpen(sidebar.classList.contains('-translate-x-full'));
    }));

    overlay.addEventListener('click', () => setOpen(false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !isDesktop()) {
            setOpen(false);
        }
    });
};

const initializeNavGroups = () => {
    document.querySelectorAll('[data-nav-group]').forEach((group) => {
        const toggle = group.querySelector('[data-nav-toggle]');
        const panel = group.querySelector('[data-nav-panel]');
        const chevron = group.querySelector('[data-nav-chevron]');

        if (!toggle || !panel) {
            return;
        }

        toggle.addEventListener('click', () => {
            const isOpen = panel.classList.contains('grid-rows-[1fr]');

            panel.classList.toggle('grid-rows-[1fr]', !isOpen);
            panel.classList.toggle('grid-rows-[0fr]', isOpen);
            chevron?.classList.toggle('rotate-180', !isOpen);
            toggle.setAttribute('aria-expanded', String(!isOpen));
        });
    });
};

const initializePasswordToggle = () => {
    document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
        const input = toggle.parentElement?.querySelector('input[name="password"], input[name="password_confirmation"], input[type="password"], input[type="text"]') ?? document.querySelector('#password');
        const show = toggle.querySelector('[data-password-show]');
        const hide = toggle.querySelector('[data-password-hide]');

        if (!input || !show || !hide) {
            return;
        }

        toggle.addEventListener('click', () => {
            const isVisible = input.type === 'text';
            input.type = isVisible ? 'password' : 'text';
            show.classList.toggle('hidden', !isVisible);
            hide.classList.toggle('hidden', isVisible);
            toggle.setAttribute('aria-label', isVisible ? 'Tampilkan password' : 'Sembunyikan password');
        });
    });
};

const initializeLoginForm = () => {
    const form = document.querySelector('[data-login-form]');
    const label = form?.querySelector('[data-submit-label]');
    const loading = form?.querySelector('[data-submit-loading]');

    if (!form || !label || !loading) {
        return;
    }

    form.addEventListener('submit', () => {
        const submit = form.querySelector('button[type="submit"]');

        if (!submit) {
            return;
        }

        submit.disabled = true;
        label.classList.add('hidden');
        loading.classList.remove('hidden');
        loading.classList.add('flex');
    });
};

const initializeLoginAlert = () => {
    const message = document.querySelector('[data-login-form]')?.dataset.loginError;
    if (!message) return;
    Swal.fire({ title: 'Gagal masuk', text: message, icon: 'error' });
};

const initializeFlashAlert = () => {
    const { flashStatus, flashError } = document.body.dataset;
    if (flashStatus) Swal.fire({ title: 'Berhasil', text: flashStatus, icon: 'success' });
    if (flashError) Swal.fire({ title: 'Gagal', text: flashError, icon: 'error' });
};

const initializeDropdowns = () => {
    const buttons = document.querySelectorAll('[data-dropdown-button]');

    buttons.forEach((button) => {
        const menu = document.getElementById(button.dataset.dropdownButton);

        if (!menu) {
            return;
        }

        button.addEventListener('click', (event) => {
            event.stopPropagation();
            const willOpen = menu.classList.contains('hidden');

            document.querySelectorAll('[data-dropdown-menu]').forEach((item) => item.classList.add('hidden'));
            menu.classList.toggle('hidden', !willOpen);
        });
    });

    document.addEventListener('click', () => {
        document.querySelectorAll('[data-dropdown-menu]').forEach((menu) => menu.classList.add('hidden'));
    });
};

const initializeNotifications = () => {
    document.addEventListener('click', (event) => {
        const link = event.target.closest('[data-notification-open]');
        if (!link) return;
        // Fire-and-forget: mark read without blocking the navigation the link already does.
        $.ajax({ url: `/notifications/${link.dataset.id}/read`, type: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
    });

    document.querySelector('[data-notifications-read-all]')?.addEventListener('click', async (event) => {
        event.stopPropagation();
        try {
            await $.ajax({ url: '/notifications/read-all', type: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            window.location.reload();
        } catch {
            Swal.fire({ title: 'Gagal', text: 'Notifikasi tidak dapat ditandai dibaca.', icon: 'error' });
        }
    });
};

const initializeGlobalSearch = () => {
    const wrapper = document.querySelector('[data-global-search]');
    const input = wrapper?.querySelector('[data-global-search-input]');
    const results = wrapper?.querySelector('[data-global-search-results]');
    if (!wrapper || !input || !results) return;

    const groups = [
        { key: 'clients', label: 'Client' },
        { key: 'employees', label: 'Karyawan' },
        { key: 'products', label: 'Produk' },
        { key: 'reports', label: 'Laporan' },
    ];

    const hide = () => results.classList.add('hidden');

    const render = (data) => {
        const html = groups.map(({ key, label }) => {
            const items = data[key] ?? [];
            if (!items.length) return '';
            const rows = items.map((item) => `<a href="${item.url}" class="block rounded-lg px-3 py-2 hover:bg-slate-50"><span class="block truncate text-[13px] font-medium text-ink">${escapeHtml(item.title)}</span><span class="block truncate text-xs text-slate-500">${escapeHtml(item.subtitle)}</span></a>`).join('');
            return `<div class="mb-1 last:mb-0"><p class="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">${label}</p>${rows}</div>`;
        }).join('');

        results.innerHTML = html || '<p class="px-3 py-3 text-[13px] text-slate-500">Tidak ada hasil ditemukan.</p>';
        results.classList.remove('hidden');
    };

    const search = debounce(async (query) => {
        if (query.length < 2) {
            hide();
            return;
        }

        try {
            const response = await fetch(`/search?q=${encodeURIComponent(query)}`, { headers: { Accept: 'application/json' } });
            render(await response.json());
        } catch {
            hide();
        }
    }, 300);

    input.addEventListener('input', () => search(input.value.trim()));
    input.addEventListener('focus', () => { if (input.value.trim().length >= 2) results.classList.remove('hidden'); });
    input.addEventListener('keydown', (event) => { if (event.key === 'Escape') hide(); });
    document.addEventListener('click', (event) => { if (!wrapper.contains(event.target)) hide(); });
};

const initializeFilterPanel = () => {
    const panel = document.querySelector('[data-filter-panel]');
    const openButton = document.querySelector('[data-filter-toggle]');
    const closeButtons = document.querySelectorAll('[data-filter-close]');

    if (! panel || ! openButton) {
        return;
    }

    openButton.addEventListener('click', () => panel.classList.remove('translate-x-full'));
    closeButtons.forEach((button) => button.addEventListener('click', () => panel.classList.add('translate-x-full')));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            panel.classList.add('translate-x-full');
        }
    });
};

const formatUploadFileSize = (bytes) => {
    if (bytes < 1024 * 1024) {
        return `${(bytes / 1024).toFixed(1)} KB`;
    }

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
};

const replaceInputFile = (input, file) => {
    const transfer = new DataTransfer();
    transfer.items.add(file);
    input.files = transfer.files;
};

const compressImage = (file, maxBytes) => new Promise((resolve) => {
    const image = new Image();
    const objectUrl = URL.createObjectURL(file);
    const candidates = [
        { maxDimension: 2400, quality: 0.82 },
        { maxDimension: 2000, quality: 0.72 },
        { maxDimension: 1600, quality: 0.62 },
        { maxDimension: 1280, quality: 0.52 },
    ];

    image.onload = async () => {
        try {
            for (const candidate of candidates) {
                const scale = Math.min(1, candidate.maxDimension / Math.max(image.naturalWidth, image.naturalHeight));
                const canvas = document.createElement('canvas');
                canvas.width = Math.max(1, Math.round(image.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(image.naturalHeight * scale));
                const context = canvas.getContext('2d');

                if (!context) {
                    resolve(null);
                    return;
                }

                context.fillStyle = '#ffffff';
                context.fillRect(0, 0, canvas.width, canvas.height);
                context.drawImage(image, 0, 0, canvas.width, canvas.height);

                const blob = await new Promise((blobResolve) => canvas.toBlob(blobResolve, 'image/jpeg', candidate.quality));

                if (blob && blob.size <= maxBytes) {
                    const name = file.name.replace(/\.[^.]+$/, '') || 'gambar-hasil';
                    resolve(new File([blob], `${name}.jpg`, { type: 'image/jpeg', lastModified: Date.now() }));
                    return;
                }
            }

            resolve(null);
        } finally {
            URL.revokeObjectURL(objectUrl);
        }
    };

    image.onerror = () => {
        URL.revokeObjectURL(objectUrl);
        resolve(null);
    };
    image.src = objectUrl;
});

const initializeFileUploads = () => {
    document.querySelectorAll('[data-file-upload]').forEach((upload) => {
        const input = upload.querySelector('input[type="file"]');
        const fileName = upload.querySelector('[data-file-name]');
        const fileMeta = upload.querySelector('[data-file-meta]');
        const preview = upload.querySelector('[data-file-preview]');
        let previewUrl;

        if (!input || !fileName || !fileMeta || !preview) {
            return;
        }

        const clearPreview = () => {
            if (previewUrl) {
                URL.revokeObjectURL(previewUrl);
                previewUrl = undefined;
            }

            preview.removeAttribute('src');
            preview.classList.add('hidden');
        };

        const displayFile = (file, suffix = '') => {
            if (!file) {
                return;
            }

            fileName.textContent = file.name;
            fileMeta.textContent = `${formatUploadFileSize(file.size)}${suffix}`;

            const isImage = file.type
                ? file.type.startsWith('image/')
                : /\.(?:jpe?g|png|webp)$/i.test(file.name);

            clearPreview();

            if (isImage) {
                previewUrl = URL.createObjectURL(file);
                preview.src = previewUrl;
                preview.classList.remove('hidden');
            }
        };

        const handleFile = async (file) => {
            if (!file) {
                return;
            }

            const maxBytes = Number(upload.dataset.fileMaxSize || 0);
            const shouldCompress = upload.dataset.fileCompress === 'true';

            if (maxBytes && file.size > maxBytes && shouldCompress) {
                fileName.textContent = 'Mengompres gambar...';
                fileMeta.textContent = 'Mohon tunggu sebentar';
                const compressedFile = await compressImage(file, maxBytes);

                if (!compressedFile) {
                    input.value = '';
                    clearPreview();
                    fileName.textContent = 'Pilih file atau seret ke area ini';
                    fileMeta.textContent = `Gambar tidak dapat dikompres hingga maksimal ${formatUploadFileSize(maxBytes)}`;
                    await Swal.fire({ title: 'Gambar terlalu besar', text: 'Pilih gambar yang lebih kecil atau kurangi resolusinya.', icon: 'warning' });
                    return;
                }

                replaceInputFile(input, compressedFile);
                displayFile(compressedFile, ` • dikompres dari ${formatUploadFileSize(file.size)}`);
                return;
            }

            if (maxBytes && file.size > maxBytes) {
                input.value = '';
                clearPreview();
                fileName.textContent = 'Pilih file atau seret ke area ini';
                fileMeta.textContent = `Maksimal ${formatUploadFileSize(maxBytes)}`;
                await Swal.fire({ title: 'File terlalu besar', text: `Ukuran file maksimal ${formatUploadFileSize(maxBytes)}.`, icon: 'warning' });
                return;
            }

            displayFile(file);
        };

        input.addEventListener('change', () => { void handleFile(input.files?.[0]); });

        upload.addEventListener('dragover', (event) => {
            event.preventDefault();
            upload.classList.add('border-primary-600', 'bg-primary-50');
        });

        upload.addEventListener('dragleave', () => {
            upload.classList.remove('border-primary-600', 'bg-primary-50');
        });

        upload.addEventListener('drop', (event) => {
            event.preventDefault();
            upload.classList.remove('border-primary-600', 'bg-primary-50');

            if (!event.dataTransfer?.files.length) {
                return;
            }

            replaceInputFile(input, event.dataTransfer.files[0]);
            void handleFile(input.files[0]);
        });
    });
};

const initializeProfileAvatarPreview = () => {
    const input = document.querySelector('[data-profile-avatar-input]');
    const preview = document.querySelector('[data-profile-avatar-preview]');
    const fallback = document.querySelector('[data-profile-avatar-fallback]');
    let previewUrl;

    if (!input || !preview) {
        return;
    }

    input.addEventListener('change', () => {
        const file = input.files?.[0];

        if (!file || !file.type.startsWith('image/')) {
            return;
        }

        if (previewUrl) {
            URL.revokeObjectURL(previewUrl);
        }

        previewUrl = URL.createObjectURL(file);
        preview.src = previewUrl;
        preview.classList.remove('hidden');
        fallback?.classList.add('hidden');
    });
};

// Reloads every server-side datatable on the page, not just the first. A page can now
// hold more than one (e.g. the product form's quick-manage modals for satuan/group/cost
// center, alongside the main products table), so a save anywhere must not miss the rest.
const reloadServerTables = () => {
    document.querySelectorAll('[data-server-table]').forEach((table) => table._dataTable?.ajax.reload(null, false));
};

// After a satuan/group/cost center is created, renamed, or deleted (from anywhere,
// including the product form's quick-manage modals), keep the product form's own
// selects in sync so a just-added record is selectable without a page reload. A no-op
// on pages that don't have these selects.
const refreshMasterSelectOptions = async () => {
    const sources = { unit_id: '/units/options', group_id: '/groups/options', cost_center_id: '/cost-centers/options' };

    await Promise.all(Object.entries(sources).map(async ([field, url]) => {
        const select = document.querySelector(`select[name="${field}"][data-tom-select]`);
        if (!select?.tomselect) return;

        try {
            const clientId = document.querySelector('[data-product-form] select[name="client_id"]')?.value;
            const { results } = await $.ajax({ url, data: clientId ? { client_id: clientId } : {}, headers: { Accept: 'application/json' }, dataType: 'json' });
            const tomSelect = select.tomselect;
            const current = tomSelect.getValue();
            tomSelect.clearOptions();
            results.forEach((item) => tomSelect.addOption({ [tomSelect.settings.valueField]: String(item.id), [tomSelect.settings.labelField]: item.text }));
            tomSelect.refreshOptions(false);
            if (current && results.some((item) => String(item.id) === current)) {
                tomSelect.setValue(current, true);
            }
        } catch {
            // Leave the select's current options as-is.
        }
    }));
};

const initializeRealizationBulkDelete = (table, dataTable) => {
    const actions = document.querySelector('[data-realization-bulk-actions]');
    const selectAll = table.querySelector('[data-realization-select-all]');
    const deleteButton = actions?.querySelector('[data-realization-bulk-delete]');
    const selectedCount = actions?.querySelector('[data-realization-selected-count]');

    if (!actions || !selectAll || !deleteButton || !selectedCount) return;

    const syncSelection = () => {
        const checkboxes = [...table.querySelectorAll('[data-realization-select]')];
        const selected = checkboxes.filter((checkbox) => checkbox.checked);
        const hasSelection = selected.length > 0;

        actions.classList.toggle('hidden', !hasSelection);
        actions.classList.toggle('flex', hasSelection);
        deleteButton.disabled = !hasSelection;
        selectedCount.textContent = `${selected.length} dipilih`;
        selectAll.checked = checkboxes.length > 0 && selected.length === checkboxes.length;
        selectAll.indeterminate = hasSelection && selected.length < checkboxes.length;
    };

    table.addEventListener('change', (event) => {
        if (event.target.matches('[data-realization-select]')) syncSelection();
    });

    selectAll.addEventListener('change', () => {
        table.querySelectorAll('[data-realization-select]').forEach((checkbox) => {
            checkbox.checked = selectAll.checked;
        });
        syncSelection();
    });

    deleteButton.addEventListener('click', async () => {
        const realizationIds = [...table.querySelectorAll('[data-realization-select]:checked')].map((checkbox) => checkbox.value);
        if (!realizationIds.length) return;

        const confirmation = await Swal.fire({
            title: 'Hapus realisasi?',
            text: `${realizationIds.length} data akan dihapus permanen.`,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Ya, hapus',
            cancelButtonText: 'Batal',
        });

        if (!confirmation.isConfirmed) return;

        try {
            const response = await $.ajax({
                url: deleteButton.dataset.url,
                type: 'DELETE',
                data: { realization_ids: realizationIds },
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                dataType: 'json',
            });

            await Swal.fire({ title: 'Berhasil', text: response.message ?? 'Realisasi berhasil dihapus.', icon: 'success' });
            dataTable.ajax.reload(null, false);
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Data tidak dapat dihapus.', icon: 'error' });
        }
    });

    dataTable.on('draw', () => {
        selectAll.checked = false;
        syncSelection();
    });
    syncSelection();
};

const initializeServerTables = () => {
    // Every real resource index page already marks its table with data-server-table.
    // Do NOT widen this to `, body table` — it grabs unrelated static tables too
    // (e.g. the dashboard's demo tables), which breaks them with a DataTables
    // "Incorrect column count" alert. This has regressed more than once.
    document.querySelectorAll('[data-server-table]').forEach((table) => {
        // A table normally infers its resource from the page URL. A page that embeds more
        // than one table (e.g. the product form's quick-manage modals) must say explicitly
        // which resource each one lists, since they all share that one URL.
        const resource = table.dataset.serverTableResource || (window.location.pathname.includes('groups') ? 'groups' : window.location.pathname.includes('shifts') ? 'shifts' : window.location.pathname.includes('cost-centers') ? 'cost-centers' : window.location.pathname.includes('employees') ? 'employees' : window.location.pathname.includes('products') ? 'products' : window.location.pathname.includes('realizations') ? 'realizations' : window.location.pathname.includes('invoices') ? 'invoices' : window.location.pathname.includes('deductions') ? 'deductions' : window.location.pathname.includes('reports/payroll') ? 'reports/payroll' : window.location.pathname.includes('reports/work') ? 'reports/work' : window.location.pathname.includes('audit-logs') ? 'audit-logs' : window.location.pathname.includes('settings/access') ? 'settings/access' : window.location.pathname.includes('clients') ? 'clients' : 'units');
        const auditFilters = resource === 'audit-logs' ? document.querySelector('[data-audit-filters]') : null;
        const workFilters = resource === 'reports/work' ? document.querySelector('[data-work-filters]') : null;
        const payrollFilters = resource === 'reports/payroll' ? document.querySelector('[data-payroll-filters]') : null;
        const invoiceFilters = resource === 'invoices' ? document.querySelector('[data-invoice-filters]') : null;
        const productFilters = resource === 'products' ? document.querySelector('[data-product-filters]') : null;
        const employeeFilters = resource === 'employees' ? document.querySelector('[data-employee-filters]') : null;
        const hasRealizationBulkDelete = resource === 'realizations' && table.dataset.realizationCanBulkDelete === 'true';
        const initialSearch = new URLSearchParams(window.location.search).get('q') ?? '';
        const headerRow = table.querySelector('thead tr');
        const numberHeader = document.createElement('th');
        numberHeader.className = hasRealizationBulkDelete ? 'w-24 px-3 py-3' : 'w-14 px-5 py-3';
        numberHeader.innerHTML = hasRealizationBulkDelete ? '<div class="flex items-center gap-3"><input type="checkbox" data-realization-select-all class="size-4 rounded border-line accent-primary-600" aria-label="Pilih semua realisasi"><span>No</span></div>' : 'No';
        headerRow?.prepend(numberHeader);
        const dataTable = new DataTable(table, {
            processing: true,
            serverSide: true,
            ajax: { url: `/${resource}`, dataSrc: 'data', data: (params) => { if (auditFilters) { params.date_from = auditFilters.querySelector('[data-audit-date-from]')?.value; params.date_to = auditFilters.querySelector('[data-audit-date-to]')?.value; params.action = auditFilters.querySelector('[data-audit-action]')?.value; } if (workFilters) { params.date_from = workFilters.querySelector('[data-work-date-from]')?.value; params.date_to = workFilters.querySelector('[data-work-date-to]')?.value; } if (payrollFilters) { params.period = payrollFilters.querySelector('[data-payroll-period]')?.value; } if (invoiceFilters) { params.period = invoiceFilters.querySelector('[data-invoice-period]')?.value; params.shift_id = invoiceFilters.querySelector('[data-invoice-shift]')?.value; params.cost_center_id = invoiceFilters.querySelector('[data-invoice-cost-center]')?.value; params.sku = invoiceFilters.querySelector('[data-invoice-sku]')?.value; params.batch_no = invoiceFilters.querySelector('[data-invoice-batch]')?.value; } if (productFilters) { params.client_id = productFilters.querySelector('[data-product-client-filter]')?.value ?? ''; } if (employeeFilters) { params.client_id = employeeFilters.querySelector('[data-employee-client-filter]')?.value ?? ''; } if (resource === 'settings/access') { params.client_filter = new URLSearchParams(window.location.search).get('client_filter') ?? ''; } return params; } },
            pageLength: 10,
            pagingType: 'simple_numbers',
            // Newest first; deductions and invoices open in the order the server chooses.
            order: ['deductions', 'invoices'].includes(resource) ? [] : [[1, ['reports/work', 'realizations'].includes(resource) ? 'desc' : 'asc']],
            search: { search: initialSearch },
            columns: [{ data: null, orderable: false, searchable: false, className: hasRealizationBulkDelete ? 'w-24 px-3 py-4 text-slate-500' : 'w-14 px-5 py-4 text-slate-500', render: (_data, _type, row, meta) => { const number = Number(meta?.row ?? 0) + Number(meta?.settings?._iDisplayStart ?? meta?.settings?._displayStart ?? 0) + 1; return hasRealizationBulkDelete ? `<div class="flex items-center gap-3"><input type="checkbox" data-realization-select value="${row.id}" class="size-4 rounded border-line accent-primary-600" aria-label="Pilih realisasi"><span>${number}</span></div>` : number; } }, ...(resource === 'groups' ? [
                { data: 'code' }, { data: 'name' }, { data: 'client_name', orderable: false, searchable: false }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'cost-centers' ? [
                { data: 'code' }, { data: 'name' }, { data: 'client_name', orderable: false, searchable: false }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'shifts' ? [
                { data: 'code' }, { data: 'name' }, { data: 'client_name' }, { data: 'start_time' }, { data: 'end_time' }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'employees' ? [
                { data: 'employee_no' }, { data: 'full_name' }, { data: 'client_name' }, { data: 'group_name' }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'products' ? [
                { data: 'client_name' }, { data: 'sku' }, { data: 'name' }, { data: 'unit_name' }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'realizations' ? [
                { data: 'work_date' }, { data: 'shift_name' }, { data: 'batch_label' }, { data: 'sku_snapshot' }, { data: 'product_label' }, { data: 'total_output' }, { data: 'total_price' }, { data: 'assignment_count' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'reports/work' ? [
                { data: 'work_date' }, { data: 'employee_no' }, { data: 'sim_id' }, { data: 'full_name' }, { data: 'shift_name' }, { data: 'sku_snapshot' }, { data: 'product_name' },
                { data: 'duration_minutes', searchable: false }, { data: 'qty_total' }, { data: 'qty', searchable: false },
                { data: 'po_amount', searchable: false, className: 'whitespace-nowrap' }, { data: 'employee_amount', searchable: false, className: 'whitespace-nowrap' },
                { data: 'description', defaultContent: '—' },
            ] : resource === 'invoices' ? [
                { data: 'invoice', orderable: false }, { data: 'period' }, { data: 'shift' }, { data: 'sku' }, { data: 'cost_center' }, { data: 'batch' }, { data: 'qty' }, { data: 'unit' }, { data: 'manpower' }, { data: 'po_price' }, { data: 'amount_po' },
            ] : resource === 'reports/payroll' ? [
                { data: 'employee_no' }, { data: 'sim_id', defaultContent: '—' }, { data: 'full_name' }, { data: 'gender' }, { data: 'attendance_days' },
                { data: 'net_salary', orderable: false, searchable: false, render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'gross_salary', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'bpjs_health', orderable: false, searchable: false, render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'bpjs_employment', orderable: false, searchable: false, render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'uniform_amount', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'equipment_amount', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'meal_amount', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'salary_advance_value', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'correction_minus', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'correction_plus', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
            ] : resource === 'deductions' ? [
                { data: 'client_code' }, { data: 'bulan' }, { data: 'minggu', defaultContent: '—' }, { data: 'no_karyawan' }, { data: 'full_name' },
                { data: 'uniform_amount', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'equipment_amount', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'meal_amount', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'bpjs_health', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'bpjs_employment' }, { data: 'salary_advance_type' },
                { data: 'salary_advance_value', render: (value, _type, row) => row.salary_advance_type === 'Percentage' ? `${Number(value ?? 0).toLocaleString('id-ID')}%` : row.salary_advance_type === 'Fixed' ? `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` : '—' },
                { data: 'correction_minus', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'correction_plus', render: (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}` },
                { data: 'notes', defaultContent: '—' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'audit-logs' ? [
                { data: 'created_at' }, { data: 'description' }, { data: 'ip_address' }, { data: 'user_name' },
            ] : resource === 'settings/access' ? [
                { data: 'name' }, { data: 'username' }, { data: 'email' }, { data: 'client_name', searchable: false }, { data: 'role_name' }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : resource === 'clients' ? [
                { data: 'code' }, { data: 'name' }, { data: 'status' }, { data: 'action', orderable: false, searchable: false },
            ] : [
                { data: 'code', defaultContent: '—', createdCell: (cell) => cell.classList.add('px-5', 'py-4', 'font-medium', 'text-slate-900') },
                { data: 'name', createdCell: (cell) => cell.classList.add('px-5', 'py-4', 'text-slate-600') },
                { data: 'status', createdCell: (cell) => cell.classList.add('px-5', 'py-4') },
                { data: 'action', orderable: false, searchable: false, createdCell: (cell) => cell.classList.add('px-5', 'py-4', 'text-right') },
            ])],
            language: {
                searchPlaceholder: table.dataset.searchPlaceholder ?? 'Cari data...',
                search: '',
                lengthMenu: 'Tampilkan _MENU_ data',
                info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                infoFiltered: '(disaring dari _MAX_ total data)',
                zeroRecords: 'Data tidak ditemukan.',
                emptyTable: table.dataset.emptyMessage ?? 'Belum ada data.',
                processing: 'Memuat data…',
                paginate: { next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });
        const productClientFilter = productFilters?.querySelector('[data-product-client-filter]');
        if (productClientFilter) {
            let reloadQueued = false;
            const reload = () => {
                if (reloadQueued) return;
                reloadQueued = true;
                queueMicrotask(() => {
                    reloadQueued = false;
                    dataTable.ajax.reload(null, true);
                });
            };
            $(productClientFilter).on('change select2:select select2:clear', reload);
        }
        const employeeClientFilter = employeeFilters?.querySelector('[data-employee-client-filter]');
        if (employeeClientFilter) {
            let reloadQueued = false;
            const reload = () => {
                if (reloadQueued) return;
                reloadQueued = true;
                queueMicrotask(() => {
                    reloadQueued = false;
                    dataTable.ajax.reload(null, true);
                });
            };
            $(employeeClientFilter).on('change select2:select select2:clear', reload);
        }
        table._dataTable = dataTable;
        if (hasRealizationBulkDelete) initializeRealizationBulkDelete(table, dataTable);
        auditFilters?.querySelector('[data-audit-filter-submit]')?.addEventListener('click', () => dataTable.ajax.reload());
        const updateWorkExportLink = () => {
            const dateFrom = workFilters?.querySelector('[data-work-date-from]')?.value ?? '';
            const dateTo = workFilters?.querySelector('[data-work-date-to]')?.value ?? '';
            const link = document.querySelector('[data-work-export-excel]');
            if (!link) return;

            const url = new URL(link.href, window.location.origin);
            dateFrom ? url.searchParams.set('date_from', dateFrom) : url.searchParams.delete('date_from');
            dateTo ? url.searchParams.set('date_to', dateTo) : url.searchParams.delete('date_to');
            link.href = url.toString();
        };
        workFilters?.querySelector('[data-work-filter-submit]')?.addEventListener('click', () => {
            dataTable.ajax.reload();
            updateWorkExportLink();
        });
        const updatePayrollExportLinks = () => {
            const period = payrollFilters?.querySelector('[data-payroll-period]')?.value ?? '';

            ['[data-payroll-export-excel]', '[data-payroll-export-pdf]'].forEach((selector) => {
                const link = document.querySelector(selector);
                if (!link) return;

                const url = new URL(link.href, window.location.origin);
                period ? url.searchParams.set('period', period) : url.searchParams.delete('period');
                url.searchParams.delete('date_from');
                url.searchParams.delete('date_to');
                link.href = url.toString();
            });
        };
        payrollFilters?.querySelector('[data-payroll-filter-submit]')?.addEventListener('click', () => {
            dataTable.ajax.reload();
            updatePayrollExportLinks();
        });
        const updateInvoiceExportLink = () => {
            const link = document.querySelector('[data-invoice-export-excel]');
            if (!link) return;

            const url = new URL(link.href, window.location.origin);
            const values = {
                period: invoiceFilters?.querySelector('[data-invoice-period]')?.value ?? '',
                shift_id: invoiceFilters?.querySelector('[data-invoice-shift]')?.value ?? '',
                cost_center_id: invoiceFilters?.querySelector('[data-invoice-cost-center]')?.value ?? '',
                sku: invoiceFilters?.querySelector('[data-invoice-sku]')?.value ?? '',
                batch_no: invoiceFilters?.querySelector('[data-invoice-batch]')?.value ?? '',
            };
            Object.entries(values).forEach(([key, value]) => value ? url.searchParams.set(key, value) : url.searchParams.delete(key));
            link.href = url.toString();
        };
        invoiceFilters?.querySelector('[data-invoice-filter-submit]')?.addEventListener('click', () => {
            dataTable.ajax.reload();
            updateInvoiceExportLink();
        });
    });
};

const initializeAjaxDeletes = () => {
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest?.('[data-ajax-delete]');
        if (!form) return;
        event.preventDefault();
        const result = await Swal.fire({ title: 'Hapus data?', text: 'Data yang dihapus tidak dapat dikembalikan.', icon: 'question', showCancelButton: true, confirmButtonText: 'Ya, hapus', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            await $.ajax({ url: form.action, type: 'DELETE', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
        } catch (error) {
            await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message ?? 'Data tidak dapat dihapus.', icon: 'error' });
            return;
        }
        await Swal.fire({ title: 'Berhasil', text: 'Data berhasil dihapus.', icon: 'success' });
        reloadServerTables();
        refreshMasterSelectOptions();
    });
};

const initializeRoleAccessForms = () => {
    document.addEventListener('submit', async (event) => {
        const form = event.target.closest?.('[data-role-access-form]');
        if (!form) return;
        event.preventDefault();
        try {
            const response = await $.ajax({ url: `/settings/access/roles/${form.dataset.roleId}`, type: 'PUT', data: $(form).serialize(), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: response.message ?? 'Hak akses menu berhasil diperbarui.', icon: 'success', timer: 1500, showConfirmButton: false });
        } catch (error) {
            await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message ?? 'Hak akses menu tidak dapat disimpan.', icon: 'error' });
        }
    });
};

const initializeUserStatusToggle = () => {
    document.addEventListener('click', async (event) => {
        const button = event.target.closest?.('[data-user-status-toggle]');
        if (!button) return;

        const isActive = button.dataset.status === 'active';
        const action = isActive ? 'menonaktifkan' : 'mengaktifkan';
        const result = await Swal.fire({
            title: `${isActive ? 'Nonaktifkan' : 'Aktifkan'} user?`,
            text: `Anda akan ${action} ${button.dataset.userName ?? 'user ini'}.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: isActive ? 'Ya, nonaktifkan' : 'Ya, aktifkan',
            cancelButtonText: 'Batal',
        });
        if (!result.isConfirmed) return;

        button.disabled = true;
        try {
            const response = await $.ajax({
                url: button.dataset.url,
                type: 'PUT',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                dataType: 'json',
            });
            reloadServerTables();
            await Swal.fire({ title: 'Berhasil', text: response.message ?? 'Status user berhasil diperbarui.', icon: 'success', timer: 1500, showConfirmButton: false });
        } catch (error) {
            await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message ?? 'Status user tidak dapat diperbarui.', icon: 'error' });
        } finally {
            button.disabled = false;
        }
    });
};

const initializeUserPromoteLeader = () => {
    document.addEventListener('click', async (event) => {
        const button = event.target.closest?.('[data-user-promote-leader]');
        if (!button) return;

        const result = await Swal.fire({
            title: 'Jadikan Leader?',
            text: `Role ${button.dataset.userName ?? 'user ini'} akan diubah dari Karyawan menjadi Leader.`,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Ya, jadikan Leader',
            cancelButtonText: 'Batal',
        });
        if (!result.isConfirmed) return;

        button.disabled = true;
        try {
            const response = await $.ajax({
                url: button.dataset.url,
                type: 'PUT',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content },
                dataType: 'json',
            });
            reloadServerTables();
            await Swal.fire({ title: 'Berhasil', text: response.message ?? 'User berhasil dijadikan Leader.', icon: 'success', timer: 1500, showConfirmButton: false });
        } catch (error) {
            await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message ?? 'Role user tidak dapat diubah.', icon: 'error' });
        } finally {
            button.disabled = false;
        }
    });
};

const initializeUserCreateModal = () => {
    const modal = document.querySelector('[data-user-create-modal]');
    const trigger = document.querySelector('[data-access-create]');
    const form = document.querySelector('[data-user-create-form]');
    if (!modal || !trigger || !form) return;

    const title = modal.querySelector('[data-user-create-title]');
    const kicker = modal.querySelector('[data-user-create-kicker]');
    const sections = [...modal.querySelectorAll('[data-user-create-section]')];
    const employeeSection = modal.querySelector('[data-user-create-section="employee"]');
    const employeeSelect = employeeSection?.querySelector('[name="employee_id"]');
    const defaultPasswordToggle = employeeSection?.querySelector('[data-user-default-password-toggle]');
    const defaultPasswordValue = employeeSection?.querySelector('[name="use_default_password"]');
    const defaultPasswordStatus = employeeSection?.querySelector('[data-user-default-password-status]');
    const defaultPasswordPanel = employeeSection?.querySelector('[data-user-default-password-panel]');
    const manualPasswordFields = employeeSection?.querySelector('[data-user-manual-password-fields]');
    const manualPasswordInputs = manualPasswordFields?.querySelectorAll('input[name="password"], input[name="password_confirmation"]') ?? [];
    const selectedEmployee = () => employeeSelect?.tomselect?.options?.[employeeSelect.value] ?? null;
    const usernameDisplay = employeeSection?.querySelector('[data-user-employee-username]');
    const simIdDisplay = employeeSection?.querySelector('[data-user-employee-sim-id]');
    const showEmployeeIdentity = (username, simId) => {
        if (usernameDisplay) usernameDisplay.value = username ?? '';
        if (simIdDisplay) simIdDisplay.value = simId ?? '';
    };
    let manualPasswordSelected = false;
    const setPasswordMode = (useDefault) => {
        if (!defaultPasswordValue || !manualPasswordFields || !defaultPasswordStatus || !defaultPasswordToggle) return;
        const employeeSectionActive = !employeeSection.classList.contains('hidden');
        defaultPasswordValue.value = useDefault ? '1' : '0';
        manualPasswordFields.classList.toggle('hidden', useDefault);
        manualPasswordInputs.forEach((input) => {
            input.disabled = useDefault || !employeeSectionActive;
            input.required = !useDefault && employeeSectionActive;
            if (useDefault) input.value = '';
        });
        defaultPasswordToggle.textContent = useDefault ? 'Atur password manual' : 'Gunakan tanggal lahir';
        defaultPasswordStatus.textContent = useDefault
            ? 'Password awal otomatis memakai tanggal lahir karyawan dengan format DDMMYYYY, contoh 02011990.'
            : selectedEmployee()
                ? selectedEmployee().birth_date
                    ? 'Password manual dipakai sebagai password awal akun.'
                    : 'Tanggal lahir karyawan belum tercatat. Isi password manual atau lengkapi data karyawan.'
                : 'Setelah memilih karyawan, password otomatis memakai tanggal lahir (DDMMYYYY, contoh 02011990). Anda bisa mengatur password manual.';
    };
    const syncDefaultPasswordToggle = () => {
        const employee = selectedEmployee();
        const hasBirthDate = Boolean(employee?.birth_date);
        if (defaultPasswordToggle) defaultPasswordToggle.disabled = !hasBirthDate;
        if (hasBirthDate && !manualPasswordSelected) {
            setPasswordMode(true);
        } else if (!hasBirthDate) {
            setPasswordMode(false);
        }
    };
    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); };
    const setRole = (role) => {
        const sectionRole = role === 'leader' ? 'employee' : role;
        sections.forEach((section) => {
            const active = section.dataset.userCreateSection === sectionRole;
            section.classList.toggle('hidden', !active);
            section.querySelectorAll('input, select, textarea').forEach((input) => { input.disabled = !active; });
        });
        setPasswordMode(sectionRole === 'employee' && defaultPasswordValue?.value === '1');
        syncDefaultPasswordToggle();
        modal.querySelectorAll('[data-datepicker]').forEach((input) => input._flatpickr?.clear());
        modal.querySelectorAll('[data-tom-select]').forEach((select) => select.tomselect?.setValue(select.value, true));
    };
    const open = () => {
        form.reset();
        defaultPasswordPanel?.classList.remove('hidden');
        manualPasswordSelected = false;
        form.action = '';
        form.elements._method.value = 'POST';
        form.querySelectorAll('[data-tom-select]').forEach((select) => select.tomselect?.clear(true));
        showEmployeeIdentity('', '');
        form.querySelectorAll('input[name="create_role"]').forEach((input) => { input.disabled = false; });
        form.querySelectorAll('input[name="password"], input[name="password_confirmation"]').forEach((input) => {
            input.disabled = false;
            input.required = true;
            input.closest('label')?.classList.remove('hidden');
        });
        employeeSelect?.tomselect?.enable();
        setRole('super-admin');
        setPasswordMode(false);
        if (title) title.textContent = 'Tambah User';
        if (kicker) kicker.textContent = 'User baru';
        syncDefaultPasswordToggle();
        modal.classList.remove('hidden');
        modal.classList.add('grid');
        modal.querySelector('[data-user-create-section="super-admin"] input[name="name"]')?.focus();
    };

    const openEdit = (button) => {
        let item;
        try {
            item = JSON.parse(button.dataset.userEdit);
        } catch {
            Swal.fire({ title: 'Gagal', text: 'Data user tidak dapat dibaca.', icon: 'error' });
            return;
        }

        form.reset();
        manualPasswordSelected = false;
        form.action = button.dataset.url;
        form.elements._method.value = 'PUT';
        const role = ['admin', 'leader', 'employee'].includes(item.role) ? item.role : 'employee';
        const roleInput = form.querySelector(`input[name="create_role"][value="${role}"]`);
        if (!roleInput) return;
        roleInput.checked = true;
        setRole(role);
        defaultPasswordPanel?.classList.add('hidden');
        form.querySelectorAll('input[name="create_role"]').forEach((input) => { input.disabled = true; });
        const activeSection = form.querySelector(`[data-user-create-section="${role === 'leader' ? 'employee' : role}"]`);

        const setField = (name, value) => {
            const field = activeSection?.querySelector(`[name="${name}"]`);
            if (field && value !== undefined && value !== null) field.value = value;
        };
        setField('name', item.name);
        setField('username', item.username);
        setField('email', item.email);

        const clientSelect = form.querySelector('[data-user-create-section="admin"] select[name="client_id"]');
        if (role === 'admin' && clientSelect?.tomselect && item.client_id) {
            clientSelect.tomselect.addOption({ [clientSelect.tomselect.settings.valueField]: String(item.client_id), text: item.client_text ?? String(item.client_id) });
            clientSelect.tomselect.setValue(String(item.client_id), true);
        }

        const employeeSelect = form.querySelector('[data-user-create-section="employee"] select[name="employee_id"]');
        if ((role === 'leader' || role === 'employee') && employeeSelect?.tomselect && item.employee_id) {
            employeeSelect.tomselect.addOption({ [employeeSelect.tomselect.settings.valueField]: String(item.employee_id), text: item.employee_text ?? String(item.employee_id) });
            employeeSelect.tomselect.setValue(String(item.employee_id), true);
            employeeSelect.tomselect.disable();
            showEmployeeIdentity(item.username, item.sim_id);
        }

        activeSection?.querySelectorAll('input[name="password"], input[name="password_confirmation"]').forEach((input) => {
            input.required = false;
            input.disabled = true;
            input.closest('label')?.classList.add('hidden');
        });
        if (title) title.textContent = `Edit User — ${role === 'leader' ? 'Leader' : role === 'employee' ? 'Karyawan' : 'Admin'}`;
        if (kicker) kicker.textContent = 'Edit user';
        modal.querySelector('button[type="submit"]')?.lastChild && (modal.querySelector('button[type="submit"]').lastChild.textContent = ' Perbarui');
        modal.classList.remove('hidden');
        modal.classList.add('grid');
    };

    trigger.addEventListener('click', open);
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-user-edit]');
        if (button) openEdit(button);
    });
    modal.querySelectorAll('[data-user-create-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    form.querySelectorAll('input[name="create_role"]').forEach((input) => input.addEventListener('change', () => setRole(input.value)));
    employeeSelect?.addEventListener('change', () => {
        manualPasswordSelected = false;
        showEmployeeIdentity(selectedEmployee()?.employee_no, selectedEmployee()?.sim_id);
        const loginEmail = employeeSection?.querySelector('input[name="email"]');
        if (loginEmail) loginEmail.value = selectedEmployee()?.email ?? '';
        syncDefaultPasswordToggle();
    });
    defaultPasswordToggle?.addEventListener('click', () => {
        if (!selectedEmployee()?.birth_date) {
            Swal.fire({ title: 'Tanggal lahir belum tersedia', text: 'Pilih karyawan yang memiliki tanggal lahir terlebih dahulu.', icon: 'info' });
            return;
        }

        const useDefault = defaultPasswordValue?.value !== '1';
        manualPasswordSelected = !useDefault;
        setPasswordMode(useDefault);
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const role = form.querySelector('input[name="create_role"]:checked')?.value;
        const config = {
            'super-admin': { url: '/settings/access/super-admins', label: 'Super Admin' },
            admin: { url: '/settings/access/admin-accounts', label: 'Admin' },
            leader: { url: '/settings/access/employee-accounts', label: 'Akun Leader' },
            employee: { url: '/settings/access/employee-accounts', label: 'Akun Karyawan' },
            client: { url: '/settings/access/client-accounts', label: 'Akun Client' },
        }[role];
        if (!config) return;

        const isEdit = form.elements._method.value === 'PUT';
        const actionUrl = isEdit ? form.action : config.url;
        const result = await Swal.fire({ title: `${isEdit ? 'Perbarui' : 'Simpan'} ${config.label}?`, icon: 'question', showCancelButton: true, confirmButtonText: isEdit ? 'Perbarui' : 'Simpan', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            await $.ajax({ url: actionUrl, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            reloadServerTables();
            await Swal.fire({ title: 'Berhasil', text: `${config.label} berhasil ${isEdit ? 'diperbarui' : 'ditambahkan'}.`, icon: 'success', timer: 1500, showConfirmButton: false });
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || `Data ${config.label} tidak valid.`, icon: 'error' });
        }
    });
};

const initializeSuperAdminModal = () => {
    const modal = document.querySelector('[data-super-admin-modal]');
    const form = document.querySelector('[data-super-admin-form]');
    if (!modal || !form) return;

    const title = modal.querySelector('[data-super-admin-modal-title]');
    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); };
    const open = (item = null, url = '/settings/access/super-admins') => {
        form.reset();
        form.action = url;
        form.elements._method.value = item ? 'PUT' : 'POST';
        ['name', 'username', 'email', 'status'].forEach((field) => {
            if (item?.[field] !== undefined) form.elements[field].value = item[field] ?? '';
        });
        form.querySelectorAll('[data-required-on-create]').forEach((input) => { input.required = !item; });
        modal.querySelectorAll('[data-password-required-mark]').forEach((mark) => mark.classList.toggle('hidden', Boolean(item)));
        if (title) title.textContent = item ? 'Edit Super Admin' : 'Tambah Super Admin';
        modal.classList.remove('hidden');
        modal.classList.add('grid');
    };

    document.querySelector('[data-super-admin-create]')?.addEventListener('click', () => open());
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-super-admin-edit]');
        if (!button) return;
        try { open(JSON.parse(button.dataset.superAdmin), button.dataset.url); } catch { Swal.fire({ title: 'Gagal', text: 'Data Super Admin tidak dapat dibaca.', icon: 'error' }); }
    });
    modal.querySelectorAll('[data-super-admin-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const isEdit = form.elements._method.value === 'PUT';
        const result = await Swal.fire({ title: `${isEdit ? 'Perbarui' : 'Simpan'} Super Admin?`, icon: 'question', showCancelButton: true, confirmButtonText: isEdit ? 'Perbarui' : 'Simpan', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            reloadServerTables();
            await Swal.fire({ title: 'Berhasil', text: isEdit ? 'Super Admin berhasil diperbarui.' : 'Super Admin berhasil ditambahkan.', icon: 'success', timer: 1500, showConfirmButton: false });
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Data Super Admin tidak valid.', icon: 'error' });
        }
    });
};

const initializeUserPasswordReset = () => {
    const modal = document.querySelector('[data-user-reset-modal]');
    const form = document.querySelector('[data-user-reset-form]');
    if (!modal || !form) return;

    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); };
    document.addEventListener('click', (event) => {
        const button = event.target.closest?.('[data-user-reset]');
        if (!button) return;
        form.reset();
        form.action = button.dataset.url;
        modal.querySelector('[data-user-reset-name]').textContent = button.dataset.userName ?? 'user';
        modal.classList.remove('hidden');
        modal.classList.add('grid');
        form.elements.password.focus();
    });
    modal.querySelectorAll('[data-user-reset-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const result = await Swal.fire({ title: 'Reset password user?', text: 'Password lama tidak dapat digunakan lagi.', icon: 'question', showCancelButton: true, confirmButtonText: 'Reset password', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            const response = await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            await Swal.fire({ title: 'Berhasil', text: response.message ?? 'Password berhasil direset.', icon: 'success', timer: 1500, showConfirmButton: false });
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Password tidak dapat direset.', icon: 'error' });
        }
    });
};

const initializeAccessTabs = () => {
    const tabsContainer = document.querySelector('[data-access-tabs]');
    if (!tabsContainer) return;

    const tabs = [...tabsContainer.querySelectorAll('[data-access-tab]')];
    const panels = [...tabsContainer.querySelectorAll('[data-access-panel]')];

    const activate = (key, focus = false) => {
        tabs.forEach((tab) => {
            const isActive = tab.dataset.accessTab === key;
            tab.setAttribute('aria-selected', String(isActive));
            tab.classList.toggle('bg-white', isActive);
            tab.classList.toggle('shadow-sm', isActive);
            tab.classList.toggle('ring-1', isActive);
            tab.classList.toggle('ring-slate-200/70', isActive);
            tab.classList.toggle('text-primary-600', isActive);
            tab.classList.toggle('bg-transparent', !isActive);
            tab.classList.toggle('text-slate-500', !isActive);

            if (isActive && focus) tab.focus();
        });

        panels.forEach((panel) => {
            panel.hidden = panel.dataset.accessPanel !== key;
        });
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => activate(tab.dataset.accessTab));
        tab.addEventListener('keydown', (event) => {
            const direction = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0;
            if (event.key === 'Home' || event.key === 'End') {
                event.preventDefault();
                const target = tabs[event.key === 'Home' ? 0 : tabs.length - 1];
                activate(target.dataset.accessTab, true);
                return;
            }
            if (!direction) return;

            event.preventDefault();
            const nextIndex = (index + direction + tabs.length) % tabs.length;
            activate(tabs[nextIndex].dataset.accessTab, true);
        });
    });

    activate(tabs.find((tab) => tab.getAttribute('aria-selected') === 'true')?.dataset.accessTab ?? tabs[0]?.dataset.accessTab);
};

const initializeProductDetailModal = () => {
    const modal = document.querySelector('[data-product-detail-modal]');
    if (!modal) return;

    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); };
    modal.querySelectorAll('[data-product-detail-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });

    const formatRupiah = (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 3 })}`;
    const set = (attribute, value) => { const el = modal.querySelector(`[data-product-detail-${attribute}]`); if (el) el.textContent = value || '—'; };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-product-detail]');
        if (!trigger) return;

        const data = JSON.parse(trigger.dataset.productDetail);
        set('client', data.client_name);
        set('client-code', data.client_code);
        modal.querySelector('[data-product-detail-client-status]').innerHTML = `<span class="inline-flex items-center rounded-md border px-2 py-1 text-[11px] font-semibold ${data.client_status === 'active' ? 'border-green-200 bg-green-50 text-green-700' : 'border-slate-200 bg-slate-50 text-slate-600'}">${data.client_status === 'active' ? 'Aktif' : 'Nonaktif'}</span>`;
        set('sku', data.sku);
        set('name', data.name);
        set('unit', data.unit_name);
        set('group', data.group_name);
        set('cost-center', data.cost_center_name);
        set('po-price', formatRupiah(data.po_price));
        set('employee-rate', formatRupiah(data.employee_rate));
        set('estimate', data.estimated_output_per_hour ? `${Number(data.estimated_output_per_hour).toLocaleString('id-ID')} / jam` : '');
        modal.querySelector('[data-product-detail-status]').innerHTML = `<span class="inline-flex items-center rounded-md border px-2 py-1 text-[11px] font-semibold ${data.status === 'active' ? 'border-green-200 bg-green-50 text-green-700' : 'border-slate-200 bg-slate-50 text-slate-600'}">${data.status === 'active' ? 'Aktif' : 'Nonaktif'}</span>`;

        modal.classList.remove('hidden');
        modal.classList.add('grid');
    });
};

const initializeEmployeeNumberPreview = () => {
    const numberField = document.querySelector('[data-employee-number-preview]');
    const form = numberField?.closest('form');
    const clientField = form?.querySelector('[name="client_id"]');
    if (!numberField || !form || !clientField) return;

    let requestSequence = 0;
    const refresh = async () => {
        if (form.elements._method?.value === 'PUT') return;

        const currentRequest = ++requestSequence;
        numberField.value = '';
        if (!clientField.value) return;

        try {
            const response = await $.ajax({ url: numberField.dataset.employeeNumberUrl, data: { client_id: clientField.value }, dataType: 'json' });
            if (currentRequest === requestSequence && form.elements._method?.value !== 'PUT') numberField.value = response.employee_no ?? '';
        } catch {
            // The server assigns the employee number on save, so a failed preview only leaves the field empty.
        }
    };

    $(clientField).on('change', refresh);
    // Wait for the modal's own open handler to reset the form before reading the client.
    document.querySelector('[data-employee-create]')?.addEventListener('click', () => setTimeout(refresh, 0));
};

const initializeInvoiceReport = () => {
    const table = document.querySelector('[data-invoice-report-table]');
    if (!table) return;

    const filters = document.querySelector('[data-invoice-report-filters]');
    const fromInput = filters?.querySelector('[data-invoice-report-from]');
    const toInput = filters?.querySelector('[data-invoice-report-to]');
    const exportLink = filters?.querySelector('[data-invoice-report-export]');
    const clientSelect = filters?.querySelector('[data-invoice-report-client]');
    const exportUrl = exportLink?.getAttribute('href') ?? '';
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const text = (value) => escapeHtml(value || '—');
    const currentFilters = () => ({ period_from: fromInput?.value ?? '', period_to: toInput?.value ?? '', client_id: clientSelect?.value ?? '' });
    const syncExportLink = () => {
        if (!exportLink) return;
        const params = new URLSearchParams(Object.entries(currentFilters()).filter(([, value]) => value));
        exportLink.href = params.toString() ? `${exportUrl}?${params}` : exportUrl;
    };

    const dataTable = new DataTable(table, {
        processing: true,
        serverSide: true,
        ajax: { url: table.dataset.url, dataSrc: 'data', data: (params) => Object.assign(params, currentFilters()) },
        pageLength: 10,
        pagingType: 'simple_numbers',
        order: [[1, 'desc']],
        columns: [
            { data: null, orderable: false, searchable: false, className: 'px-4 py-3 text-slate-500', render: (_data, _type, _row, meta) => Number(meta?.row ?? 0) + Number(meta?.settings?._iDisplayStart ?? 0) + 1 },
            { data: 'work_date', className: 'px-4 py-3 whitespace-nowrap', render: text },
            { data: 'sku', className: 'px-4 py-3', render: text },
            { data: 'cost_center', className: 'px-4 py-3', render: text },
            { data: 'shift', className: 'px-4 py-3', render: text },
            { data: 'qty', searchable: false, className: 'px-4 py-3 text-right whitespace-nowrap', render: text },
            { data: 'unit', className: 'px-4 py-3', render: text },
            { data: 'po_price', searchable: false, className: 'px-4 py-3 text-right whitespace-nowrap', render: text },
            { data: 'employee_count', searchable: false, className: 'px-4 py-3 text-right whitespace-nowrap', render: (value) => escapeHtml(value ?? 0) },
        ],
        language: {
            searchPlaceholder: 'Cari tanggal, SKU, cost center, atau shift',
            search: '',
            lengthMenu: 'Tampilkan _MENU_ data',
            info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
            infoEmpty: 'Tidak ada data',
            infoFiltered: '(disaring dari _MAX_ total data)',
            zeroRecords: 'Data tidak ditemukan.',
            emptyTable: 'Belum ada data realisasi.',
            processing: 'Memuat data…',
            paginate: { next: 'Berikutnya', previous: 'Sebelumnya' },
        },
    });
    filters?.querySelector('[data-invoice-report-submit]')?.addEventListener('click', () => {
        syncExportLink();
        dataTable.ajax.reload();
    });
    syncExportLink();
};

const initializeEmployeeDetailModal = () => {
    const modal = document.querySelector('[data-employee-detail-modal]');
    if (!modal) return;

    const table = modal.querySelector('[data-employee-detail-realizations]');
    const avatar = modal.querySelector('[data-employee-detail-avatar]');
    const avatarPlaceholder = modal.querySelector('[data-employee-detail-avatar-placeholder]');
    const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[char]));
    const rupiah = (value) => `Rp ${Number(value ?? 0).toLocaleString('id-ID')}`;
    const initialsOf = (name) => (String(name ?? '').trim().split(/\s+/).slice(0, 2).map((part) => part[0]?.toUpperCase() ?? '').join('') || '?');

    const destroyTable = () => {
        if (table?._dataTable) {
            table._dataTable.destroy();
            table._dataTable = null;
            table.querySelector('tbody')?.replaceChildren();
        }
    };
    const close = () => {
        modal.classList.add('hidden');
        modal.classList.remove('grid');
        destroyTable();
    };
    modal.querySelectorAll('[data-employee-detail-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !modal.classList.contains('hidden')) close(); });

    const set = (attribute, value) => { const el = modal.querySelector(`[data-employee-detail-${attribute}]`); if (el) el.textContent = value || '—'; };
    const setSummary = (summary) => {
        set('total-realizations', String(summary?.total_realizations ?? 0));
        set('total-output', Number(summary?.total_output ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 3 }));
        set('total-gross', rupiah(summary?.total_gross));
    };

    const loadRealizations = (url) => {
        destroyTable();
        setSummary(null);
        if (!table || !url) return;

        const dataTable = new DataTable(table, {
            processing: true,
            serverSide: true,
            ajax: { url, dataSrc: 'data' },
            pageLength: 5,
            lengthMenu: [5, 10, 25, 50],
            pagingType: 'simple_numbers',
            order: [[1, 'desc']],
            columns: [
                { data: null, orderable: false, searchable: false, className: 'px-4 py-3 text-slate-500', render: (_data, _type, _row, meta) => Number(meta?.row ?? 0) + Number(meta?.settings?._iDisplayStart ?? meta?.settings?._displayStart ?? 0) + 1 },
                { data: 'work_date', className: 'px-4 py-3 whitespace-nowrap', render: escapeHtml },
                { data: 'batch_no', defaultContent: '—', className: 'px-4 py-3', render: (value) => escapeHtml(value || '—') },
                { data: 'product', orderable: true, className: 'min-w-[220px] px-4 py-3', render: (value) => escapeHtml(value || '—') },
                { data: 'shift_name', defaultContent: '—', className: 'px-4 py-3', render: (value) => escapeHtml(value || '—') },
                { data: 'allocation_output', className: 'px-4 py-3 text-right whitespace-nowrap', render: (value, _type, row) => value === null || value === undefined ? '—' : `${Number(value).toLocaleString('id-ID', { maximumFractionDigits: 3 })} ${escapeHtml(row.unit_name_snapshot ?? '')}`.trim() },
                { data: 'gross_amount', className: 'px-4 py-3 text-right whitespace-nowrap font-medium text-slate-900', render: rupiah },
                { data: 'action', orderable: false, searchable: false, className: 'px-4 py-3' },
            ],
            language: {
                searchPlaceholder: 'Cari tanggal, batch, SKU, atau shift',
                search: '',
                lengthMenu: 'Tampilkan _MENU_ data',
                info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
                infoEmpty: 'Tidak ada data',
                infoFiltered: '(disaring dari _MAX_ total data)',
                zeroRecords: 'Realisasi tidak ditemukan.',
                emptyTable: 'Karyawan ini belum memiliki realisasi.',
                processing: 'Memuat data…',
                paginate: { next: 'Berikutnya', previous: 'Sebelumnya' },
            },
        });
        dataTable.on('xhr', () => setSummary(dataTable.ajax.json()?.summary));
        table._dataTable = dataTable;
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-employee-detail]');
        if (!trigger) return;

        const data = JSON.parse(trigger.dataset.employeeDetail);
        set('client', data.client_name);
        set('employee-no', data.employee_no);
        set('sim-id', data.sim_id);
        set('full-name', data.full_name);
        set('email', data.email);
        set('phone', data.phone);
        set('birth-date', data.birth_date);
        set('join-date', data.join_date);
        set('gender', data.gender);
        set('employee-status', data.employee_status);
        set('marital-status', data.marital_status);
        set('group', data.group_name);
        modal.querySelector('[data-employee-detail-status]').innerHTML = `<span class="inline-flex items-center rounded-md border px-2 py-1 text-[11px] font-semibold ${data.status === 'active' ? 'border-green-200 bg-green-50 text-green-700' : 'border-slate-200 bg-slate-50 text-slate-600'}">${data.status === 'active' ? 'Aktif' : 'Nonaktif'}</span>`;

        if (avatar && avatarPlaceholder) {
            avatar.classList.toggle('hidden', !data.avatar_url);
            avatarPlaceholder.classList.toggle('hidden', Boolean(data.avatar_url));
            if (data.avatar_url) avatar.src = data.avatar_url;
            avatarPlaceholder.textContent = initialsOf(data.full_name);
        }

        modal.classList.remove('hidden');
        modal.classList.add('grid');
        loadRealizations(data.realizations_url);
    });
};

const initializeClientDetailModal = () => {
    const modal = document.querySelector('[data-client-detail-modal]');
    if (!modal) return;

    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); };
    modal.querySelectorAll('[data-client-detail-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !modal.classList.contains('hidden')) close(); });

    const set = (attribute, value) => { const el = modal.querySelector(`[data-client-detail-${attribute}]`); if (el) el.textContent = value || '—'; };
    const accountsBody = modal.querySelector('[data-client-detail-accounts]');
    const accountCount = modal.querySelector('[data-client-detail-account-count]');
    const accountCountBadge = modal.querySelector('[data-client-detail-account-count-badge]');

    const renderAccounts = (accounts) => {
        const countLabel = `${accounts.length} akun`;
        if (accountCount) accountCount.textContent = countLabel;
        if (accountCountBadge) accountCountBadge.textContent = countLabel;
        if (!accountsBody) return;

        if (!accounts.length) {
            accountsBody.innerHTML = '<tr><td colspan="5" class="px-4 py-8 text-center text-sm text-slate-500">Belum ada akun login.</td></tr>';
            return;
        }

        accountsBody.innerHTML = accounts.map((account, index) => {
            const status = account.pivot?.status ?? account.status;
            const isActive = status === 'active';
            const statusLabel = isActive ? 'Aktif' : 'Nonaktif';
            const statusClass = isActive ? 'border-green-200 bg-green-50 text-green-700' : 'border-slate-200 bg-slate-50 text-slate-600';

            return `<tr class="border-t border-line align-top"><td class="whitespace-nowrap px-4 py-3 text-slate-500">${index + 1}</td><td class="px-4 py-3 font-semibold text-slate-900">${escapeHtml(account.name)}</td><td class="whitespace-nowrap px-4 py-3 text-slate-600">${escapeHtml(account.username)}</td><td class="px-4 py-3 text-slate-600">${escapeHtml(account.email)}</td><td class="whitespace-nowrap px-4 py-3"><span class="inline-flex items-center rounded-md border px-2 py-1 text-xs font-semibold ${statusClass}">${statusLabel}</span></td></tr>`;
        }).join('');
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-client-detail]');
        if (!trigger) return;

        try {
            const data = JSON.parse(trigger.dataset.clientDetail);
            set('name', data.name);
            set('code', data.code);
            set('code-repeat', data.code);
            renderAccounts(Array.isArray(data.users) ? data.users : []);
            modal.querySelector('[data-client-detail-status]').innerHTML = `<span class="inline-flex items-center rounded-md border px-2.5 py-1 text-xs font-semibold ${data.status === 'active' ? 'border-green-200 bg-green-50 text-green-700' : 'border-slate-200 bg-slate-50 text-slate-600'}">${data.status === 'active' ? 'Aktif' : 'Nonaktif'}</span>`;
            modal.classList.remove('hidden');
            modal.classList.add('grid');
        } catch {
            Swal.fire({ title: 'Gagal', text: 'Detail client tidak dapat dibaca.', icon: 'error' });
        }
    });
};

const initializeUnitModal = () => {
    const modal = document.querySelector('[data-unit-modal]');
    const form = modal?.querySelector('[data-unit-form]');
    const title = modal?.querySelector('[data-unit-modal-title]');
    const submitLabel = modal?.querySelector('[data-unit-submit-label]');
    const submitButton = modal?.querySelector('[data-unit-submit]');
    const createButton = document.querySelector('[data-unit-create]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    if (!modal || !form || !submitButton) {
        return;
    }

    const clearErrors = () => {
        form.querySelectorAll('[data-error-for]').forEach((el) => {
            el.textContent = '';
            el.classList.add('hidden');
        });
        form.querySelectorAll('input, select').forEach((el) => el.classList.remove('border-red-400'));
    };

    const showErrors = (errors) => {
        Object.entries(errors ?? {}).forEach(([field, messages]) => {
            form.querySelector(`[data-error-for="${field}"]`)?.replaceChildren(messages[0]);
            form.querySelector(`[data-error-for="${field}"]`)?.classList.remove('hidden');
            form.querySelector(`[name="${field}"]`)?.classList.add('border-red-400');
        });
    };

    const open = (mode, data = null, updateUrl = null) => {
        clearErrors();
        form.reset();
        form.dataset.mode = mode;
        form.dataset.updateUrl = updateUrl ?? '';
        title.textContent = mode === 'edit' ? 'Edit satuan' : 'Tambah satuan';
        submitLabel.textContent = mode === 'edit' ? 'Simpan perubahan' : 'Simpan satuan';

        if (data) {
            form.elements.code.value = data.code ?? '';
            form.elements.name.value = data.name ?? '';
            form.elements.status.value = data.status ?? 'active';
        }

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        form.elements.code.focus();
    };

    const close = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    };

    createButton?.addEventListener('click', () => open('create'));

    modal.querySelectorAll('[data-unit-modal-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            close();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
            close();
        }
    });

    document.addEventListener('click', async (event) => {
        const trigger = event.target.closest('[data-unit-edit]');
        if (!trigger) {
            return;
        }

        try {
            const unit = await $.ajax({ url: trigger.dataset.editUrl, headers: { Accept: 'application/json' }, dataType: 'json' });
            open('edit', unit, trigger.dataset.updateUrl);
        } catch (error) {
            await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message ?? 'Data satuan tidak ditemukan.', icon: 'error' });
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        clearErrors();

        const isEdit = form.dataset.mode === 'edit';
        const url = isEdit ? form.dataset.updateUrl : form.action;
        const data = {
            _token: csrfToken,
            code: form.elements.code.value,
            name: form.elements.name.value,
            status: form.elements.status.value,
        };

        if (isEdit) {
            data._method = 'PUT';
        }

        submitButton.disabled = true;

        try {
            await $.ajax({ url, type: 'POST', data, dataType: 'json' });
            close();
            await Swal.fire({ title: 'Berhasil', text: isEdit ? 'Satuan berhasil diperbarui.' : 'Satuan berhasil ditambahkan.', icon: 'success' });
            reloadServerTables();
            refreshMasterSelectOptions();
        } catch (error) {
            if (error.status === 422) {
                showErrors(error.responseJSON?.errors);
            } else {
                await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message ?? 'Data tidak dapat disimpan.', icon: 'error' });
            }
        } finally {
            submitButton.disabled = false;
        }
    });
};

const initializeDatepickers = () => {
    document.querySelectorAll('[data-datepicker], input[type="date"], input[type="month"]').forEach((input) => {
        flatpickr(input, {
            locale: Indonesian,
            mode: input.dataset.datepickerMode ?? 'single',
            dateFormat: input.type === 'month' ? 'Y-m' : 'Y-m-d',
            plugins: input.type === 'month' ? [monthSelectPlugin({ dateFormat: 'Y-m', altFormat: 'F Y' })] : [],
            altInput: true,
            altFormat: input.type === 'month' ? 'F Y' : 'j F Y',
            allowInput: true,
            onReady: (_selectedDates, _dateStr, instance) => {
                instance.altInput.placeholder = input.type === 'month' ? 'Pilih bulan' : 'Pilih tanggal';
                instance.altInput.className = input.className;
            },
        });
    });
};

// Page-level client filters submit after selection. Use jQuery delegation because Select2
// emits its change event through jQuery, not only through the native DOM event path.
const initializeClientFilters = () => {
    $(document).on('change', '[data-client-filter]', function () {
        this.form?.submit();
    });
};

const initializeTomSelect = () => {
    document.querySelectorAll('[data-tom-select]').forEach((select) => {
        if (select.tomselect) {
            return;
        }

        const remoteUrl = select.dataset.tomSelectRemote;
        const dependsOnParam = select.dataset.tomSelectDependsOn;
        const dependsOnSelector = select.dataset.tomSelectDependsOnSelector;
        const searchAcrossClients = select.dataset.tomSelectGlobalClient !== undefined;

        const tomSelect = new TomSelect(select, {
            placeholder: select.dataset.tomSelectPlaceholder ?? 'Pilih...',
            create: false,
            ...(remoteUrl ? {
                valueField: 'id',
                labelField: 'text',
                searchField: ['text'],
                // Without this the control opens empty and only fills once the user types,
                // which reads as a broken dropdown. Loading the first page on focus keeps
                // the search itself server-side, so a large catalog is still never dumped.
                preload: 'focus',
                load: (query, callback) => {
                    const params = new URLSearchParams({ q: query });
                    const dependsOnValue = dependsOnParam && dependsOnSelector ? document.querySelector(dependsOnSelector)?.value : '';
                    if (dependsOnValue) params.set(dependsOnParam, dependsOnValue);
                    if (searchAcrossClients) params.set('all_clients', '1');
                    fetch(`${remoteUrl}?${params}`, { headers: { Accept: 'application/json' } })
                        .then((response) => response.json())
                        .then((data) => callback(data.results ?? []))
                        .catch(() => callback());
                },
                render: {
                    no_results: () => '<div class="no-results">Tidak ada hasil.</div>',
                },
            } : {}),
        });

        if (select.dataset.tomSelectAccountWarning !== undefined) {
            tomSelect.on('item_add', (value) => {
                if (select.disabled) return;
                const option = tomSelect.options[value];

                if (!option?.has_account) {
                    return;
                }

                tomSelect.clear(true);
                Swal.fire({
                    title: 'Akun sudah ada',
                    text: `${option.text} sudah memiliki akun login. Kelola akun melalui tabel Data User.`,
                    icon: 'info',
                });
            });
        }
    });
};

const initializeRupiahInputs = () => {
    document.querySelectorAll('[data-rupiah-field]').forEach((field) => {
        const raw = field.querySelector('[data-rupiah-raw]');
        const display = field.querySelector('[data-rupiah-display]');
        if (!raw || !display || display.dataset.rupiahBound) return;
        display.dataset.rupiahBound = 'true';

        const decimals = Number(field.dataset.rupiahDecimals ?? 0);
        const format = (value) => {
            const number = Number(value);
            if (value === '' || value === null || value === undefined || Number.isNaN(number)) return '';
            return number.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: decimals });
        };
        const paint = () => { display.value = format(raw.value); };

        display.addEventListener('input', () => {
            const cleaned = display.value.replace(/[^0-9,]/g, '');
            const [intPart, ...rest] = cleaned.split(',');
            const decimalPart = rest.join('').slice(0, decimals);
            raw.value = decimalPart ? `${intPart || '0'}.${decimalPart}` : intPart;

            // Repaint on every keystroke so thousand separators appear immediately.
            // Keep a trailing comma visible while the user is starting the decimal part.
            if (decimals > 0 && cleaned.endsWith(',') && !decimalPart) {
                display.value = `${format(intPart || '0')},`;
                return;
            }

            paint();
        });
        display.addEventListener('blur', paint);
        // Programmatic value assignment (e.g. edit-modal prefill) doesn't fire native
        // input events, so react to a dispatched one instead — see initializeMasterModal.
        raw.addEventListener('input', paint);

        paint();
    });
};

const initializeSelect2 = () => {
    if (!$.fn.select2) return;

    // Selector/marker is "select2-select", not "select2" — Select2's own Utils.GetData()
    // falls back to reading element.dataset.select2 when its internal cache is still empty,
    // so a bare `data-select2` attribute is read as "" (not null) on the very first init and
    // crashes ("".destroy is not a function). Keep this attribute name off the "select2" key.
    $('[data-select2-select]').each(function () {
        const select = $(this);
        if (select.hasClass('select2-hidden-accessible')) return;

        const remoteUrl = select.data('select2-remote');
        const isClientForm = Boolean(select.closest('[data-product-form], [data-employee-form], [data-deduction-create-form]'));
        const clientPlaceholder = isClientForm ? 'Pilih client...' : (select.data('select2-placeholder') ?? 'Pilih...');

        if (select.is('[data-deduction-client]')) {
            select.val('');
        }

        select.select2({
            width: '100%',
            placeholder: clientPlaceholder,
            allowClear: true,
            ...(remoteUrl ? { minimumInputLength: 1 } : {}),
            ...(remoteUrl ? {
                ajax: {
                    url: remoteUrl,
                    dataType: 'json',
                    delay: 250,
                    data: (params) => ({ q: params.term ?? '', page: params.page ?? 1 }),
                    processResults: (data) => ({
                        // Select2's bundled AJAX adapter normalizes remote results
                        // without its adapter context; pre-seeding the result id
                        // keeps that normalization path context-independent.
                        results: (data.results ?? []).map((item) => ({
                            ...item,
                            _resultId: `select2-result-${select.attr('id') ?? 'remote'}-${item.id}`,
                        })),
                        pagination: data.pagination ?? { more: false },
                    }),
                    cache: true,
                },
            } : {}),
        });
    });

    ['[data-product-form]', '[data-employee-form]'].forEach((formSelector) => {
        const form = document.querySelector(formSelector);
        const clientSelect = form?.querySelector('select[name="client_id"]');
        if (!clientSelect) return;

        $(clientSelect).on('change', (_event, options = {}) => {
            if (form.matches('[data-product-form]')) {
                refreshMasterSelectOptions();
                return;
            }

            if (form.matches('[data-employee-form]')) {
                if (!options.preserveMasterSelections) {
                    form.querySelectorAll('select[data-tom-select][data-tom-select-depends-on="client_id"]').forEach((select) => {
                        const tomSelect = select.tomselect;
                        tomSelect?.clear(true);
                        tomSelect?.clearOptions();
                        tomSelect?.addOption({ value: '', text: 'Tanpa group' });
                        tomSelect?.setValue('', true);
                    });
                }
                return;
            }

            if (!options.preserveMasterSelections) {
                form.querySelectorAll('select[data-tom-select][data-tom-select-depends-on="client_id"]').forEach((select) => {
                    select.tomselect?.clear(true);
                    select.tomselect?.clearOptions();
                });
            }
        });
    });
};

const initializeRichTextEditors = () => {
    document.querySelectorAll('[data-rich-editor]').forEach((mount) => {
        const input = document.getElementById(mount.dataset.richEditor);
        if (!input) return;

        const quill = new Quill(mount, {
            theme: 'snow',
            placeholder: mount.dataset.richEditorPlaceholder ?? '',
            modules: {
                toolbar: [['bold', 'italic', 'underline', 'strike'], [{ list: 'ordered' }, { list: 'bullet' }], ['blockquote', 'link'], ['clean']],
            },
        });

        if (input.value) quill.root.innerHTML = input.value;
        quill.on('text-change', () => { input.value = quill.getText().trim() === '' ? '' : quill.root.innerHTML; });
    });
};

const initializeMasterModal = ({ name, plural, fields, confirmTitle, successCreate, successUpdate }) => {
    const modal = document.querySelector(`[data-${name}-modal]`);
    const form = document.querySelector(`[data-${name}-form]`);
    if (!modal || !form) return;
    const title = modal.querySelector(`[data-${name}-modal-title]`);
    const dataKey = name.replace(/-([a-z])/g, (_, letter) => letter.toUpperCase());
    const addIcon = (button, icon) => {
        if (!button || button.querySelector('svg')) return;
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('class', 'size-4 fill-none stroke-current');
        const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        use.setAttribute('href', `/images/heroicons.svg#${icon}`);
        svg.append(use);
        button.prepend(svg);
    };
    modal.querySelectorAll(`[data-${name}-close]`).forEach((button) => {
        button.classList.add('inline-flex', 'items-center', 'gap-2', 'whitespace-nowrap', 'border-red-200', 'bg-red-50', 'text-red-700', 'hover:bg-red-100');
        addIcon(button, 'x-mark');
    });
    addIcon(form.querySelector('button[type="submit"]'), 'check-circle');
    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); };
    const setTomSelectValue = (select, value, item, field) => {
        const tomSelect = select.tomselect;
        const normalizedValue = value === null || value === undefined ? '' : String(value);

        if (!tomSelect) {
            select.value = normalizedValue;
            return;
        }

        if (!normalizedValue) {
            tomSelect.clear(true);
            return;
        }

        if (!tomSelect.options[normalizedValue]) {
            const labelField = `${field.replace(/_id$/, '')}_name`;
            // Remote selects key their options by id, static ones by value.
            tomSelect.addOption({ [tomSelect.settings.valueField]: normalizedValue, [tomSelect.settings.labelField]: item?.[labelField] ?? normalizedValue });
        }

        tomSelect.setValue(normalizedValue, true);
    };
    const open = (item = null, url = `/${plural}`) => {
        form.querySelectorAll('[data-select2-select] option[data-prefilled]').forEach((option) => option.remove());
        form.reset();
        const productClientSelect = document.querySelector('[data-product-form] [name="client_id"]');
        const clientIdFromProduct = form.querySelector('[data-client-id-from-product]');
        if (!item && clientIdFromProduct) {
            clientIdFromProduct.value = productClientSelect?.value ?? '';
        }
        form.querySelectorAll('[data-tom-select]').forEach((select) => select.tomselect?.clear(true));
        form.querySelectorAll('[data-rupiah-field] [data-rupiah-raw]').forEach((input) => input.dispatchEvent(new Event('input', { bubbles: true })));
        form.querySelector('[data-product-name]')?.setAttribute('value', '');
        if (form.querySelector('[data-product-name]')) form.querySelector('[data-product-name]').value = '';
        form.querySelector('[data-product-select]')?.dispatchEvent(new Event('change'));
        form.querySelectorAll('[data-datepicker], input[type="date"], input[type="month"]').forEach((input) => input._flatpickr?.clear());
        form.action = url;
        form.elements._method.value = item ? 'PUT' : 'POST';
        fields.forEach((field) => {
            const input = item && form.elements[field];
            if (!input) return;
            const radioInputs = form.querySelectorAll(`input[type="radio"][name="${field}"]`);
            if (radioInputs.length) {
                radioInputs.forEach((radio) => { radio.checked = String(radio.value) === String(item[field] ?? ''); });
                return;
            }
            if (input.tomselect) {
                setTomSelectValue(input, item[field], item, field);
            } else {
                input.value = item[field] ?? '';
            }
            input.dispatchEvent(new Event('input', { bubbles: true })); // repaint dependents like rupiah-input displays
        });
        form.querySelectorAll('[data-required-on-create]').forEach((input) => {
            input.required = !item;
        });
        form.querySelectorAll('[data-hidden-on-create]').forEach((field) => {
            field.hidden = !item;
        });
        form.querySelectorAll('[data-readonly-on-create]').forEach((input) => {
            input.readOnly = !item;
            input.classList.toggle('bg-slate-50', !item);
            input.classList.toggle('text-slate-600', !item);
        });
        form.querySelectorAll('[data-default-on-create]').forEach((input) => {
            input.value = item ? '' : input.dataset.defaultOnCreate;
        });
        form.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
            const input = toggle.parentElement?.querySelector('input[name="password"], input[name="password_confirmation"], input[type="password"], input[type="text"]');
            const show = toggle.querySelector('[data-password-show]');
            const hide = toggle.querySelector('[data-password-hide]');

            if (!input || !show || !hide) return;

            input.type = 'password';
            show.classList.remove('hidden');
            hide.classList.add('hidden');
            toggle.setAttribute('aria-label', 'Tampilkan password');
        });
        form.querySelectorAll('[data-datepicker], input[type="date"], input[type="month"]').forEach((input) => { if (input.value) input._flatpickr?.setDate(input.value, false); });
        form.querySelectorAll('[data-tom-select]').forEach((select) => {
            const field = select.name;
            setTomSelectValue(select, select.value, item, field);
        });
        form.querySelectorAll('[data-select2-select]').forEach((select) => {
            const value = item ? String(item[select.name] ?? '') : '';
            const client = item?.client;
            const clientCode = client?.code ?? item?.client_code;
            const clientName = client?.name ?? item?.client_name;
            const filterOption = Array.from(document.querySelectorAll('[data-product-client-filter] option')).find((option) => option.value === value);
            const label = clientCode && clientName ? `${clientCode} — ${clientName}` : (clientName ?? filterOption?.textContent?.trim());
            let option = Array.from(select.options).find((existingOption) => existingOption.value === value);
            if (value && !option) {
                option = new Option(label ?? value, value, true, true);
                option.dataset.prefilled = 'true';
                select.add(option);
            } else if (value && label && option.textContent !== label) {
                option.textContent = label;
            }
            $(select).val(value).trigger('change', [{ preserveMasterSelections: Boolean(item) }]);
        });
        form.querySelectorAll('[data-disabled-on-edit]').forEach((input) => {
            const disabled = Boolean(item);
            input.disabled = disabled;
            $(input).prop('disabled', disabled).trigger('change.select2');
        });
        if (title) title.textContent = item ? `Edit ${confirmTitle}` : `Tambah ${confirmTitle}`;
        modal.classList.remove('hidden');
        modal.classList.add('grid');
    };
    document.querySelector(`[data-${name}-create]`)?.addEventListener('click', () => open());
    document.addEventListener('click', (event) => {
        const button = event.target.closest(`[data-${name}-edit]`);
        if (!button) return;
        try { open(JSON.parse(button.dataset[dataKey]), button.dataset.url); } catch { Swal.fire({ title: 'Gagal', text: 'Data tidak dapat dibaca.', icon: 'error' }); }
    });
    modal.querySelectorAll(`[data-${name}-close]`).forEach((button) => button.addEventListener('click', close));
    modal.querySelector('[data-default-password]')?.addEventListener('click', () => {
        const input = form.elements.password;
        if (!input) return;

        input.value = input.closest('label')?.querySelector('[data-default-password]')?.dataset.defaultPassword ?? 'password';
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.focus();
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const isEdit = form.elements._method.value === 'PUT';
        const result = await Swal.fire({ title: `${isEdit ? 'Perbarui' : 'Simpan'} ${confirmTitle}?`, icon: 'question', showCancelButton: true, confirmButtonText: isEdit ? 'Perbarui' : 'Simpan', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            if (!(await validateRealizationImage(form))) return;
            await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            reloadServerTables();
            refreshMasterSelectOptions();
            await Swal.fire({ title: 'Berhasil', text: isEdit ? successUpdate : successCreate, icon: 'success' });
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Data tidak valid.', icon: 'error' });
        }
    });
};

// Large "quick-manage" modals opened from within another form (e.g. Satuan/Group/Cost
// center from the product form), so their own datatable + add/edit modal never require
// leaving the page. Sits at a higher z-index than the modal it was opened from.
const initializeManageModals = () => {
    document.querySelectorAll('[data-manage-modal]').forEach((modal) => {
        const key = modal.dataset.manageModal;

        const open = () => {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            const table = modal.querySelector('[data-server-table]');
            if (table?._dataTable) {
                table._dataTable.ajax.reload(null, false);
                table._dataTable.columns.adjust();
            }
        };

        const close = () => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };

        document.querySelectorAll(`[data-manage-modal-open="${key}"]`).forEach((button) => button.addEventListener('click', open));
        modal.querySelectorAll('[data-manage-modal-close]').forEach((button) => button.addEventListener('click', close));
        modal.addEventListener('click', (event) => {
            if (event.target === modal) close();
        });
    });
};

const initializeActionButtonStyles = () => {
    document.querySelectorAll('button, a').forEach((button) => {
        const label = button.textContent?.trim().toLowerCase() ?? '';
        const isCancel = label === 'batal' || label.includes('cancel');
        const isSave = label === 'simpan' || label.includes('simpan perubahan');
        if (!isCancel && !isSave) return;
        if (!button.querySelector('svg')) {
            const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
            svg.setAttribute('aria-hidden', 'true');
            svg.setAttribute('class', 'size-4 fill-none stroke-current');
            const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
            use.setAttribute('href', `/images/heroicons.svg#${isCancel ? 'x-mark' : 'check-circle'}`);
            svg.append(use);
            button.prepend(svg);
        }
        button.classList.add('inline-flex', 'items-center', 'gap-2', 'whitespace-nowrap');
        if (isCancel) button.classList.add('border-red-200', 'bg-red-50', 'text-red-700', 'hover:bg-red-100');
    });
};

const initializeRealizationProductPreview = () => {
    const select = document.querySelector('[data-product-select]');
    const nameInput = document.querySelector('input[data-product-name]');
    const unitInput = document.querySelector('input[data-product-unit]');
    const estimateInput = document.querySelector('input[data-product-estimate]');
    const unitLabel = document.querySelector('[data-product-unit-label]');

    if (!select || !nameInput) {
        return;
    }

    const update = () => {
        const selectedOption = select.selectedOptions[0];
        const selectedTomOption = select.tomselect?.options?.[select.value];
        nameInput.value = selectedOption?.dataset.productName ?? selectedTomOption?.name ?? selectedTomOption?.text?.split(' — ').slice(1).join(' — ') ?? '';
        const unitName = selectedOption?.dataset.productUnit ?? selectedTomOption?.unit_name ?? '';
        if (unitInput) unitInput.value = unitName;
        if (unitLabel) unitLabel.textContent = unitName || 'Karton/Kg';
        if (estimateInput) {
            const estimate = selectedOption?.dataset.productEstimate ?? selectedTomOption?.estimated_output_per_hour;
            estimateInput.value = estimate ? `${Number(estimate).toLocaleString('id-ID')} / jam` : '';
        }
    };

    select.addEventListener('change', () => {
        update();

        const form = select.closest('[data-realization-form]');
        const clientInput = form?.querySelector('[name="client_id"]');
        const selectedOption = select.tomselect?.options?.[select.value];
        const selectedClientId = Number(selectedOption?.client_id ?? select.selectedOptions[0]?.dataset.productClientId);

        if (!form || !clientInput || !selectedClientId || selectedClientId === Number(clientInput.value)) {
            return;
        }

        const draft = Object.fromEntries(['work_date', 'total_output', 'start_time', 'end_time', 'report'].map((name) => [
            name,
            form.elements.namedItem(name)?.value ?? '',
        ]));
        const shiftSelect = form.querySelector('[name="shift_id"]');
        draft.shift_id = shiftSelect?.value ?? '';
        draft.shift_text = shiftSelect?.tomselect?.options?.[draft.shift_id]?.text
            ?? shiftSelect?.selectedOptions[0]?.textContent?.trim()
            ?? '';
        const shiftOption = shiftSelect?.tomselect?.options?.[draft.shift_id];
        draft.shift_start_time = shiftOption?.start_time ?? '';
        draft.shift_end_time = shiftOption?.end_time ?? '';
        try {
            sessionStorage.setItem('realization-create-draft', JSON.stringify(draft));
        } catch {
            // Continue client switch even if the browser blocks session storage.
        }

        const targetUrl = new URL(select.dataset.productSwitchUrl, window.location.origin);
        targetUrl.searchParams.set('client_id', String(selectedClientId));
        targetUrl.searchParams.set('product_id', select.value);
        targetUrl.searchParams.set('resume_draft', '1');
        window.location.assign(targetUrl);
    });
    $(select).on('select2:select', (_event, payload) => {
        nameInput.value = payload?.params?.data?.name ?? payload?.params?.data?.text?.split(' — ').slice(1).join(' — ') ?? '';
    });

    update();

    const pageUrl = new URL(window.location.href);
    if (pageUrl.searchParams.get('resume_draft') !== '1') {
        return;
    }

    try {
        const draft = JSON.parse(sessionStorage.getItem('realization-create-draft') ?? '{}');
        sessionStorage.removeItem('realization-create-draft');

        Object.entries(draft).forEach(([name, value]) => {
            const field = document.querySelector(`[data-realization-form] [name="${name}"]`);
            if (field && name !== 'shift_id' && typeof value === 'string') {
                if (field._flatpickr) {
                    field._flatpickr.setDate(value, false, field._flatpickr.config.dateFormat);
                } else {
                    field.value = value;
                }
                field.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        const shiftField = document.querySelector('[data-realization-form] [name="shift_id"]');
        if (shiftField?.tomselect && draft.shift_id && draft.shift_text) {
            shiftField.tomselect.addOption({ id: String(draft.shift_id), text: draft.shift_text, start_time: draft.shift_start_time, end_time: draft.shift_end_time });
            shiftField.tomselect.setValue(String(draft.shift_id), true);
        }
    } catch {
        sessionStorage.removeItem('realization-create-draft');
    }
};

// Choosing a shift fills the working hours from the shift master; they stay editable. The edit
// page's saved hours are kept until the user picks another shift.
const initializeRealizationShiftTimes = () => {
    const form = document.querySelector('[data-realization-form], [data-realization-edit-form]');
    const select = form?.querySelector('select[name="shift_id"]');
    const startInput = form?.querySelector('input[name="start_time"]');
    const endInput = form?.querySelector('input[name="end_time"]');

    if (!select || !startInput || !endInput) return;

    select.addEventListener('change', () => {
        const option = select.tomselect?.options?.[select.value];
        // Remote results use snake_case; a server-rendered option exposes its data attributes.
        const startTime = option?.start_time ?? option?.shiftStart;
        const endTime = option?.end_time ?? option?.shiftEnd;

        if (startTime) startInput.value = startTime;
        if (endTime) endInput.value = endTime;
    });
};

const initializeRealizationBatchNumber = () => {
    const input = document.querySelector('[data-batch-number]');
    const workDate = document.querySelector('[data-realization-form] [name="work_date"]');

    if (!input || !workDate) return;

    let requestSequence = 0;
    const update = async () => {
        const currentRequest = ++requestSequence;
        const data = workDate.value ? { work_date: workDate.value } : {};
        const clientId = document.querySelector('[data-realization-form] [name="client_id"]')?.value;
        if (clientId) data.client_id = clientId;

        try {
            const response = await $.ajax({ url: input.dataset.batchNumberUrl, data, dataType: 'json' });

            if (currentRequest === requestSequence && response.batch_no) {
                input.value = response.batch_no;
            }
        } catch {
            // Keep the server-rendered number when preview lookup fails.
        }
    };

    workDate.addEventListener('change', update);
    update();
};

const initializeRealizationPricePreview = () => {
    const form = document.querySelector('[data-realization-form], [data-realization-edit-form]');
    const input = document.querySelector('[data-total-output-input]');
    const preview = document.querySelector('[data-total-price-preview]');
    const productSelect = document.querySelector('[data-product-select]');

    if (!form || !input || !preview) return;

    const update = () => {
        const selectedOption = productSelect?.selectedOptions?.[0];
        const selectedTomOption = productSelect?.tomselect?.options?.[productSelect.value];
        const output = Number(input.value || 0);
        const rate = Number(selectedOption?.dataset.productRate ?? selectedTomOption?.employee_rate ?? 0);
        const totalPrice = Number.isFinite(output) ? Math.round(output * rate) : 0;

        preview.value = `Rp ${totalPrice.toLocaleString('id-ID')}`;
    };

    input.addEventListener('input', update);
    input.addEventListener('change', update);
    productSelect?.addEventListener('change', update);
    document.querySelector('[data-assignment-section]')?.addEventListener('change', update);
    update();
};

const initializeRealizationAssignments = () => {
    const section = document.querySelector('[data-assignment-section]');
    const rows = section?.querySelector('[data-assignment-rows]');
    const groupSelect = section?.querySelector('[data-assignment-group]');
    const form = document.querySelector('[data-realization-form], [data-realization-edit-form]');

    if (!section || !rows || !form) return;

    // Captured before any row gets wrapped by TomSelect — cloning a live,
    // already-wrapped row would duplicate TomSelect's injected UI instead of
    // giving us a plain <select> to re-initialize.
    const pristineRow = rows.querySelector('[data-assignment-row]').cloneNode(true);

    const initializeRowSelect = (row) => {
        const select = row.querySelector('[data-assignment-employee]');
        if (!select || select.tomselect) return;
        new TomSelect(select, { placeholder: 'Pilih karyawan...', create: false });
    };

    const refreshButtons = () => {
        const items = [...rows.querySelectorAll('[data-assignment-row]')];
        items.forEach((row, index) => {
            row.querySelector('[data-assignment-remove]')?.classList.toggle('hidden', items.length === 1);
            row.querySelector('[data-assignment-add]')?.classList.toggle('hidden', index !== items.length - 1);
        });
    };
    const addRow = (value = '') => {
        const row = pristineRow.cloneNode(true);
        const select = row.querySelector('[data-assignment-employee]');
        select.value = value;
        rows.append(row);
        initializeRowSelect(row);
        refreshButtons();
    };
    rows.querySelectorAll('[data-assignment-row]').forEach(initializeRowSelect);
    rows.addEventListener('click', (event) => {
        const add = event.target.closest('[data-assignment-add]');
        const remove = event.target.closest('[data-assignment-remove]');
        if (add) addRow();
        if (remove) {
            const row = remove.closest('[data-assignment-row]');
            row?.querySelector('[data-assignment-employee]')?.tomselect?.destroy();
            row?.remove();
            refreshButtons();
        }
    });
    const addEmployeesByGroup = (showWarning = true) => {
        const groupId = groupSelect?.value;
        if (!groupId) {
            if (showWarning) {
                Swal.fire({ title: 'Pilih group dulu', text: 'Pilih salah satu group pada dropdown sebelum menekan tombol Group.', icon: 'warning' });
            }
            return;
        }
        const selected = new Set([...rows.querySelectorAll('[data-assignment-employee]')].map((select) => select.value).filter(Boolean));
        const toAdd = [...pristineRow.querySelectorAll('option[data-employee-group]')]
            .filter((option) => option.dataset.employeeGroup === groupId && !selected.has(option.value));
        if (toAdd.length === 0) {
            Swal.fire({ title: 'Tidak ada karyawan ditambahkan', text: 'Group ini tidak memiliki karyawan aktif, atau semua anggotanya sudah ada di daftar.', icon: 'info' });
            return;
        }
        toAdd.forEach((option) => { addRow(option.value); });
        if (groupSelect?.tomselect) groupSelect.tomselect.clear();
        else if (groupSelect) groupSelect.value = '';
    };
    section.querySelector('[data-assignment-add-group]')?.addEventListener('click', () => addEmployeesByGroup());
    if (groupSelect?.tomselect) groupSelect.tomselect.on('change', () => addEmployeesByGroup(false));
    else groupSelect?.addEventListener('change', () => addEmployeesByGroup(false));
    refreshButtons();
};

const initializeRealizationWizard = () => {
    const form = document.querySelector('[data-realization-wizard]');
    if (!form) return;

    const panels = [...form.querySelectorAll('[data-wizard-step]')];
    const tabs = [...form.querySelectorAll('[data-wizard-tab]')];
    const backButton = form.querySelector('[data-wizard-back]');
    const nextButton = form.querySelector('[data-wizard-next]');
    const submitButton = form.querySelector('[data-wizard-submit]');
    const currentLabel = form.querySelector('[data-wizard-current-label]');
    const title = form.querySelector('[data-wizard-title]');
    const description = form.querySelector('[data-wizard-description]');
    const steps = [
        { title: 'Produk', description: 'Isi informasi produk, tanggal, shift, output, dan waktu pengerjaan.' },
        { title: 'Foto', description: 'Tambahkan foto hasil pekerjaan bila diperlukan.' },
        { title: 'Assign', description: 'Pilih karyawan yang ditugaskan, atau lewati bila belum diperlukan.' },
    ];

    if (panels.length === 0 || !backButton || !nextButton || !submitButton) return;

    let currentStep = 1;
    const showStep = (step, moveFocus = false) => {
        currentStep = Math.min(Math.max(step, 1), panels.length);
        panels.forEach((panel) => {
            const isActive = Number(panel.dataset.wizardStep) === currentStep;
            panel.classList.toggle('hidden', !isActive);
            panel.setAttribute('aria-hidden', String(!isActive));
        });
        currentLabel.textContent = String(currentStep);
        title.textContent = steps[currentStep - 1]?.title ?? `Langkah ${currentStep}`;
        description.textContent = steps[currentStep - 1]?.description ?? '';
        tabs.forEach((tab) => {
            const isActive = Number(tab.dataset.wizardTab) === currentStep;
            const icon = tab.querySelector('[data-wizard-tab-icon]');
            tab.setAttribute('aria-selected', String(isActive));
            tab.tabIndex = isActive ? 0 : -1;
            tab.classList.toggle('bg-white', isActive);
            tab.classList.toggle('text-primary-700', isActive);
            tab.classList.toggle('text-slate-600', !isActive);
            tab.classList.toggle('shadow-sm', isActive);
            tab.classList.toggle('ring-1', isActive);
            tab.classList.toggle('ring-primary-100', isActive);
            icon?.classList.toggle('bg-primary-50', isActive);
            icon?.classList.toggle('text-primary-600', isActive);
            icon?.classList.toggle('text-slate-500', !isActive);
        });
        backButton.classList.toggle('hidden', currentStep === 1);
        backButton.classList.toggle('inline-flex', currentStep !== 1);
        const isLastStep = currentStep === panels.length;
        nextButton.classList.toggle('hidden', isLastStep);
        nextButton.classList.toggle('inline-flex', !isLastStep);
        submitButton.classList.toggle('hidden', !isLastStep);
        submitButton.classList.toggle('inline-flex', isLastStep);

        if (moveFocus) {
            title.focus();
            window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    };

    const missingFieldsForPanel = (panel) => {
        if (form.dataset.wizardOptional === 'true') return [];

        const missingControls = [...panel.querySelectorAll('[data-wizard-required]')].filter((field) => {
            const value = field.tomselect?.getValue() ?? field.value;
            return !String(value ?? '').trim();
        });
        const missing = missingControls.map((field) => ({ label: field.dataset.wizardRequired, field }));
        const assignmentSection = panel.querySelector('[data-assignment-section]');
        if (assignmentSection) {
            const employeeSelects = [...assignmentSection.querySelectorAll('[data-assignment-employee]')];
            if (!employeeSelects.some((select) => Boolean(select.tomselect?.getValue() ?? select.value))) {
                missing.push({ label: 'Pilih minimal satu karyawan', field: employeeSelects[0] });
            }
        }

        return missing;
    };
    const showMissingFields = async (panel, missing) => {
        showStep(Number(panel.dataset.wizardStep), true);
        const firstField = missing[0]?.field;
        const focusTarget = firstField?.tomselect?.control ?? firstField?._flatpickr?.altInput ?? firstField;
        focusTarget?.focus();
        await Swal.fire({
            title: 'Data wajib belum lengkap',
            text: `Lengkapi: ${missing.map(({ label }) => label).join(', ')}.`,
            icon: 'warning',
        });
    };
    const validatePanel = async (panel) => {
        const missing = missingFieldsForPanel(panel);
        if (missing.length === 0) return true;
        await showMissingFields(panel, missing);
        return false;
    };

    form._realizationWizardValidate = async () => {
        for (const panel of panels) {
            if (!(await validatePanel(panel))) return false;
        }

        return true;
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => showStep(Number(tab.dataset.wizardTab)));
        tab.addEventListener('keydown', (event) => {
            let nextIndex = index;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = tabs.length - 1;
            else return;
            event.preventDefault();
            showStep(Number(tabs[nextIndex].dataset.wizardTab));
            tabs[nextIndex].focus();
        });
    });
    backButton.addEventListener('click', () => showStep(currentStep - 1, true));
    nextButton.addEventListener('click', async () => {
        const panel = panels.find((item) => Number(item.dataset.wizardStep) === currentStep);
        if (panel && !(await validatePanel(panel))) return;
        showStep(currentStep + 1, true);
    });
    form._realizationWizardShowError = (fieldName) => {
        const baseName = fieldName.split('.')[0];
        const field = form.querySelector(`[name="${CSS.escape(baseName)}"], [name="${CSS.escape(baseName)}[]"]`);
        const panel = field?.closest('[data-wizard-step]');
        if (panel) showStep(Number(panel.dataset.wizardStep), true);
    };

    showStep(currentStep);
};

// Server errors that never reach Laravel (nginx/PHP limits, gateway timeouts) carry no JSON
// message, so say what the status code means instead of a misleading "Data tidak valid.".
const uploadErrorMessage = (error, validation) => {
    if (validation) return validation;
    if (error.responseJSON?.message) return error.responseJSON.message;

    return ({
        0: 'Server tidak merespons. Periksa koneksi internet lalu coba lagi.',
        413: 'Ukuran data atau foto terlalu besar untuk server. Perkecil foto atau kosongkan foto, lalu coba lagi.',
        419: 'Sesi halaman sudah kedaluwarsa. Muat ulang halaman lalu isi kembali.',
        502: 'Server sedang sibuk (502). Tunggu sebentar lalu coba lagi.',
        503: 'Server sedang tidak tersedia (503). Tunggu sebentar lalu coba lagi.',
        504: 'Server terlalu lama merespons (504). Coba lagi, atau kosongkan foto bila ada.',
    })[error.status] ?? `Data tidak dapat disimpan (kode ${error.status || 'tidak diketahui'}). Hubungi admin bila berulang.`;
};

const initializeRealizationCreatePage = () => {
    const form = document.querySelector('[data-realization-form]');
    if (!form) return;
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (form._realizationWizardValidate && !(await form._realizationWizardValidate())) return;
        const result = await Swal.fire({ title: 'Simpan realisasi?', text: 'Data produk dan minimal satu karyawan akan disimpan.', icon: 'question', showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: 'Realisasi berhasil disimpan.', icon: 'success' });
            window.location.href = form.dataset.redirect;
        } catch (error) {
            const errors = error.responseJSON?.errors ?? {};
            const firstErrorField = Object.keys(errors)[0];
            if (firstErrorField) form._realizationWizardShowError?.(firstErrorField);
            const validation = Object.values(errors).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: uploadErrorMessage(error, validation), icon: 'error' });
        }
    });
};

const initializeRealizationEditPage = () => {
    const form = document.querySelector('[data-realization-edit-form]');
    if (!form) return;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const result = await Swal.fire({ title: 'Simpan perubahan?', text: 'Data realisasi akan diperbarui.', icon: 'question', showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        if (!(await validateRealizationImage(form))) return;

        try {
            await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: 'Data realisasi berhasil diperbarui.', icon: 'success' });
            window.location.href = form.dataset.redirect;
        } catch (error) {
            const errors = error.responseJSON?.errors ?? {};
            const firstErrorField = Object.keys(errors)[0];
            if (firstErrorField) form._realizationWizardShowError?.(firstErrorField);
            const validation = Object.values(errors).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: uploadErrorMessage(error, validation), icon: 'error' });
        }
    });
};

const validateRealizationImage = async (form) => {
    const file = form.querySelector('input[name="result_image"]')?.files?.[0];

    if (!file) {
        return true;
    }

    const allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    const maxSize = 3 * 1024 * 1024;

    if (!allowedTypes.includes(file.type) || file.size > maxSize) {
        await Swal.fire({ title: 'File tidak valid', text: 'Pilih gambar JPG, PNG, atau WEBP dengan ukuran maksimal 3 MB.', icon: 'warning' });
        return false;
    }

    return true;
};

const initializeRealizationSubmitPage = () => {
    const form = document.querySelector('[data-realization-submit-form]');
    if (!form) return;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const result = await Swal.fire({ title: 'Kirim hasil pekerjaan?', icon: 'question', showCancelButton: true, confirmButtonText: 'Kirim', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        if (!(await validateRealizationImage(form))) return;

        try {
            await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: 'Realisasi berhasil dikirim.', icon: 'success' });
            window.location.href = form.dataset.redirect;
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Data tidak valid.', icon: 'error' });
        }
    });
};

const initializeRealizationInlineAssignPage = () => {
    const form = document.querySelector('[data-realization-assign-form]');
    if (!form || document.querySelector('[data-realization-assign-modal]')) return;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.querySelector('input[name="employee_ids[]"]:checked')) {
            await Swal.fire({ title: 'Pilih karyawan', text: 'Pilih minimal satu karyawan untuk assignment.', icon: 'warning' });
            return;
        }

        try {
            await $.ajax({ url: form.action, type: 'POST', data: $(form).serialize(), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: 'Karyawan berhasil di-assign.', icon: 'success' });
            window.location.reload();
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Assignment tidak dapat disimpan.', icon: 'error' });
        }
    });
};

const initializeRealizationAssignModal = () => {
    const modal = document.querySelector('[data-realization-assign-modal]');
    const form = modal?.querySelector('[data-realization-assign-form]');
    const rows = modal?.querySelector('[data-realization-assign-rows]');
    const groupSelect = modal?.querySelector('[data-realization-assign-group]');

    if (!modal || !form || !rows) return;

    const pristineRow = rows.querySelector('[data-realization-assign-row]')?.cloneNode(true);
    if (!pristineRow) return;

    const initializeRowSelect = (row) => {
        const select = row.querySelector('[data-realization-assign-employee]');
        if (!select || select.tomselect) return;
        new TomSelect(select, { placeholder: 'Pilih karyawan...', create: false });
    };

    const refreshButtons = () => {
        const items = [...rows.querySelectorAll('[data-realization-assign-row]')];
        items.forEach((row, index) => {
            row.querySelector('[data-realization-assign-remove]')?.classList.toggle('hidden', items.length === 1);
            row.querySelector('[data-realization-assign-add]')?.classList.toggle('hidden', index !== items.length - 1);
        });
    };

    const addRow = (value = '') => {
        const row = pristineRow.cloneNode(true);
        const select = row.querySelector('[data-realization-assign-employee]');
        select.value = value;
        rows.append(row);
        initializeRowSelect(row);
        refreshButtons();
    };

    const resetRows = (assignedEmployeeIds = []) => {
        rows.querySelectorAll('[data-realization-assign-row]').forEach((row) => row.querySelector('[data-realization-assign-employee]')?.tomselect?.destroy());
        rows.replaceChildren();
        const employeeIds = assignedEmployeeIds.length > 0 ? assignedEmployeeIds : [''];
        employeeIds.forEach((employeeId) => addRow(employeeId));
        if (groupSelect?.tomselect) groupSelect.tomselect.clear();
        else if (groupSelect) groupSelect.value = '';
        refreshButtons();
    };

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.classList.remove('grid');
        document.body.classList.remove('overflow-hidden');
    };

    rows.addEventListener('click', (event) => {
        const add = event.target.closest('[data-realization-assign-add]');
        const remove = event.target.closest('[data-realization-assign-remove]');
        if (add) addRow();
        if (remove) {
            const row = remove.closest('[data-realization-assign-row]');
            row?.querySelector('[data-realization-assign-employee]')?.tomselect?.destroy();
            row?.remove();
            refreshButtons();
        }
    });

    const addEmployeesByGroup = (showWarning = true) => {
        const groupId = groupSelect?.value;
        if (!groupId) {
            if (showWarning) {
                Swal.fire({ title: 'Pilih group dulu', text: 'Pilih salah satu group pada dropdown sebelum menekan tombol Group.', icon: 'warning' });
            }
            return;
        }
        const selected = new Set([...rows.querySelectorAll('[data-realization-assign-employee]')].map((select) => select.value).filter(Boolean));
        const toAdd = [...pristineRow.querySelectorAll('option[data-employee-group]')].filter((option) => option.dataset.employeeGroup === groupId && !selected.has(option.value));
        if (toAdd.length === 0) {
            Swal.fire({ title: 'Tidak ada karyawan ditambahkan', text: 'Group ini tidak memiliki karyawan aktif, atau semua anggotanya sudah ada di daftar.', icon: 'info' });
            return;
        }
        toAdd.forEach((option) => addRow(option.value));
        if (groupSelect.tomselect) groupSelect.tomselect.clear();
        else groupSelect.value = '';
    };
    modal.querySelector('[data-realization-assign-add-group]')?.addEventListener('click', () => addEmployeesByGroup());
    if (groupSelect?.tomselect) groupSelect.tomselect.on('change', () => addEmployeesByGroup(false));
    else groupSelect?.addEventListener('change', () => addEmployeesByGroup(false));

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-realization-assign-open]');
        if (!trigger) return;
        event.preventDefault();
        form.action = trigger.dataset.url;
        let assignedEmployeeIds = [];
        try {
            assignedEmployeeIds = JSON.parse(trigger.dataset.assignedEmployeeIds ?? '[]');
        } catch {
            assignedEmployeeIds = [];
        }
        resetRows(assignedEmployeeIds);
        modal.classList.remove('hidden');
        modal.classList.add('grid');
        document.body.classList.add('overflow-hidden');
    });
    modal.querySelectorAll('[data-realization-assign-close]').forEach((button) => button.addEventListener('click', closeModal));
    modal.addEventListener('click', (event) => { if (event.target === modal) closeModal(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const selected = [...form.querySelectorAll('[data-realization-assign-employee]')].filter((select) => select.value);
        if (selected.length === 0) {
            await Swal.fire({ title: 'Pilih karyawan', text: 'Pilih minimal satu karyawan untuk assignment.', icon: 'warning' });
            return;
        }

        try {
            await $.ajax({ url: form.action, type: 'POST', data: $(form).serializeArray().filter((field) => field.name !== 'employee_ids[]' || field.value), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: 'Karyawan berhasil di-assign.', icon: 'success' });
            closeModal();
            document.querySelector('[data-server-table]')?._dataTable?.ajax.reload(null, false);
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Assignment tidak dapat disimpan.', icon: 'error' });
        }
    });

    initializeRowSelect(rows.querySelector('[data-realization-assign-row]'));
    refreshButtons();
};

// Quick-fill modal opened from the "Belum dikerjakan" button in the realization list, so an
// employee can submit their work result without leaving the list for the Detail page.
const initializeRealizationFillModal = () => {
    const modal = document.querySelector('[data-realization-fill-modal]');
    const form = modal?.querySelector('[data-realization-fill-form]');
    const unitLabel = modal?.querySelector('[data-realization-fill-unit]');
    if (!modal || !form) return;

    const close = () => {
        modal.classList.add('hidden');
        modal.classList.remove('grid');
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('[data-realization-fill-open]');
        if (!trigger) return;
        form.reset();
        form.action = trigger.dataset.url;
        if (unitLabel) unitLabel.textContent = trigger.dataset.unit || 'Pcs';
        modal.classList.remove('hidden');
        modal.classList.add('grid');
    });
    modal.querySelectorAll('[data-realization-fill-close]').forEach((button) => button.addEventListener('click', close));
    modal.addEventListener('click', (event) => { if (event.target === modal) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !modal.classList.contains('hidden')) close(); });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const result = await Swal.fire({ title: 'Kirim hasil pekerjaan?', icon: 'question', showCancelButton: true, confirmButtonText: 'Kirim', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        if (!(await validateRealizationImage(form))) return;

        try {
            await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            await Swal.fire({ title: 'Berhasil', text: 'Realisasi berhasil dikirim.', icon: 'success' });
            // This modal appears both on the DataTable-driven realization list and on the
            // employee dashboard's plain server-rendered "pending tasks" list — a full
            // reload is the one refresh that's correct on both.
            window.location.reload();
        } catch (error) {
            const validation = Object.values(error.responseJSON?.errors ?? {}).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Data tidak valid.', icon: 'error' });
        }
    });
};

const initializeDeductionCreatePage = () => {
    const form = document.querySelector('[data-deduction-create-form]');
    if (!form) return;
    const panels = [...form.querySelectorAll('[data-wizard-step]')];
    const tabs = [...form.querySelectorAll('[data-wizard-tab]')];
    const backButton = form.querySelector('[data-wizard-back]');
    const nextButton = form.querySelector('[data-wizard-next]');
    const submitButton = form.querySelector('[data-wizard-submit]');
    const currentLabel = form.querySelector('[data-wizard-current-label]');
    const title = form.querySelector('[data-wizard-title]');
    const description = form.querySelector('[data-wizard-description]');
    const steps = [
        { title: 'Periode', description: 'Pilih client, bulan, dan minggu potongan gaji.' },
        { title: 'Komponen', description: 'Isi komponen potongan dan catatan bila diperlukan.' },
        { title: 'Karyawan', description: 'Cari lalu pilih karyawan yang dikenakan potongan.' },
    ];
    let currentStep = 1;
    const showStep = (step, moveFocus = false) => {
        currentStep = Math.min(Math.max(step, 1), panels.length);
        panels.forEach((panel) => {
            const isActive = Number(panel.dataset.wizardStep) === currentStep;
            panel.classList.toggle('hidden', !isActive);
            panel.setAttribute('aria-hidden', String(!isActive));
        });
        if (currentLabel) currentLabel.textContent = String(currentStep);
        if (title) title.textContent = steps[currentStep - 1]?.title ?? `Langkah ${currentStep}`;
        if (description) description.textContent = steps[currentStep - 1]?.description ?? '';
        tabs.forEach((tab) => {
            const isActive = Number(tab.dataset.wizardTab) === currentStep;
            tab.setAttribute('aria-selected', String(isActive));
            tab.tabIndex = isActive ? 0 : -1;
            tab.classList.toggle('bg-white', isActive);
            tab.classList.toggle('text-primary-700', isActive);
            tab.classList.toggle('text-slate-600', !isActive);
            tab.classList.toggle('shadow-sm', isActive);
            tab.classList.toggle('ring-1', isActive);
            tab.classList.toggle('ring-primary-100', isActive);
        });
        backButton?.classList.toggle('hidden', currentStep === 1);
        backButton?.classList.toggle('inline-flex', currentStep !== 1);
        const isLastStep = currentStep === panels.length;
        nextButton?.classList.toggle('hidden', isLastStep);
        nextButton?.classList.toggle('inline-flex', !isLastStep);
        submitButton?.classList.toggle('hidden', !isLastStep);
        submitButton?.classList.toggle('inline-flex', isLastStep);
        if (currentStep === 3) employeeTable?.columns.adjust().draw(false);
        if (moveFocus) {
            title?.focus();
            window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    };
    const missingFieldsForPanel = (panel) => [...panel.querySelectorAll('[data-wizard-required]')]
        .filter((field) => !String(field.tomselect?.getValue() ?? field.value ?? '').trim())
        .map((field) => ({ field, label: field.dataset.wizardRequired }));
    const validatePanel = async (panel) => {
        const missing = missingFieldsForPanel(panel);
        if (missing.length === 0) return true;
        showStep(Number(panel.dataset.wizardStep), true);
        const firstField = missing[0].field;
        (firstField.tomselect?.control ?? firstField._flatpickr?.altInput ?? firstField).focus();
        await Swal.fire({ title: 'Data wajib belum lengkap', text: `Lengkapi: ${missing.map(({ label }) => label).join(', ')}.`, icon: 'warning' });
        return false;
    };
    form._deductionWizardValidate = async () => {
        for (const panel of panels) {
            if (!(await validatePanel(panel))) return false;
        }
        return true;
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => showStep(Number(tab.dataset.wizardTab)));
        tab.addEventListener('keydown', (event) => {
            let nextIndex = index;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = tabs.length - 1;
            else return;
            event.preventDefault();
            showStep(Number(tabs[nextIndex].dataset.wizardTab));
            tabs[nextIndex].focus();
        });
    });
    backButton?.addEventListener('click', () => showStep(currentStep - 1, true));
    nextButton?.addEventListener('click', async () => {
        const panel = panels.find((item) => Number(item.dataset.wizardStep) === currentStep);
        if (panel && !(await validatePanel(panel))) return;
        showStep(currentStep + 1, true);
    });
    const selectAll = form.querySelector('[data-deduction-select-all]');
    const employeeList = form.querySelector('[data-deduction-employees]');
    const employeeCount = form.querySelector('[data-deduction-employee-count]');
    const clientSelect = form.querySelector('[data-deduction-client]');
    const employeeTable = employeeList ? new DataTable(employeeList, {
        autoWidth: false,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        order: [[1, 'asc']],
        columns: [{ orderable: false, searchable: false }, { orderable: true, searchable: true }],
        language: {
            search: '',
            searchPlaceholder: 'Cari nama atau nomor karyawan...',
            lengthMenu: 'Tampilkan _MENU_ karyawan',
            info: 'Menampilkan _START_–_END_ dari _TOTAL_ karyawan',
            infoEmpty: 'Tidak ada karyawan',
            infoFiltered: '(disaring dari _MAX_ karyawan)',
            zeroRecords: 'Karyawan tidak ditemukan.',
            emptyTable: 'Tidak ada karyawan aktif pada client ini.',
            paginate: { next: 'Berikutnya', previous: 'Sebelumnya' },
        },
    }) : null;
    showStep(1);
    const employees = () => employeeTable
        ? employeeTable.rows().nodes().toArray().flatMap((row) => [...row.querySelectorAll('[data-deduction-employee]')])
        : [...form.querySelectorAll('[data-deduction-employee]')];
    const syncSelectAll = () => {
        const items = employees();
        if (selectAll) selectAll.checked = items.length > 0 && items.every((item) => item.checked);
    };

    selectAll?.addEventListener('change', () => employeeTable?.rows().nodes().toArray().forEach((row) => {
        const checkbox = row.querySelector('[data-deduction-employee]');
        if (checkbox) checkbox.checked = selectAll.checked;
    }));
    employeeList?.addEventListener('change', (event) => {
        if (event.target.matches('[data-deduction-employee]')) syncSelectAll();
    });
    employeeTable?.on('draw', syncSelectAll);

    const renderEmployees = (items) => {
        if (!employeeTable) return;
        employeeTable.clear();
        employeeTable.rows.add(items.map((item) => [
            `<input type="checkbox" value="${escapeHtml(item.id)}" class="size-4 rounded border-line text-primary-600" data-deduction-employee aria-label="Pilih ${escapeHtml(item.text)}">`,
            escapeHtml(item.text),
        ]));
        employeeTable.draw();
        if (employeeCount) employeeCount.textContent = `${items.length} karyawan aktif`;
        syncSelectAll();
    };

    $(clientSelect).on('change', async () => {
        if (!clientSelect?.value || !employeeList) return;
        employeeList.classList.add('pointer-events-none', 'opacity-60');
        try {
            const response = await $.ajax({ url: employeeList.dataset.deductionEmployeeUrl, data: { client_id: clientSelect.value }, dataType: 'json' });
            renderEmployees(response.results ?? []);
        } catch (error) {
            await Swal.fire({ title: 'Gagal', text: error.responseJSON?.message || 'Daftar karyawan tidak dapat dimuat.', icon: 'error' });
        } finally {
            employeeList.classList.remove('pointer-events-none', 'opacity-60');
        }
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (form._deductionWizardValidate && !(await form._deductionWizardValidate())) return;
        const result = await Swal.fire({ title: 'Simpan potongan gaji?', icon: 'question', showCancelButton: true, confirmButtonText: 'Simpan', cancelButtonText: 'Batal' });
        if (!result.isConfirmed) return;
        try {
            const formData = $(form).serializeArray();
            employeeTable?.rows().nodes().toArray().forEach((row) => {
                const checkbox = row.querySelector('[data-deduction-employee]');
                if (checkbox?.checked) formData.push({ name: 'employee_ids[]', value: checkbox.value });
            });
            await $.ajax({ url: form.action, type: 'POST', data: $.param(formData), headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            await Swal.fire({ title: 'Berhasil', text: 'Potongan gaji berhasil disimpan.', icon: 'success' });
            window.location.href = form.dataset.redirect;
        } catch (error) {
            const errors = error.responseJSON?.errors ?? {};
            const firstError = Object.keys(errors)[0];
            if (firstError === 'employee_ids' || firstError?.startsWith('employee_ids.')) {
                showStep(3, true);
            } else if (firstError) {
                const field = form.querySelector(`[name="${CSS.escape(firstError.split('.')[0])}"]`);
                const panel = field?.closest('[data-wizard-step]');
                if (panel) showStep(Number(panel.dataset.wizardStep), true);
            }
            const validation = Object.values(errors).flat().join('\n');
            await Swal.fire({ title: 'Gagal', text: validation || error.responseJSON?.message || 'Data tidak valid.', icon: 'error' });
        }
    });
};

const initializeDeductionEditWizard = () => {
    const form = document.querySelector('[data-deduction-edit-wizard]');
    if (!form) return;
    const panels = [...form.querySelectorAll('[data-edit-wizard-step]')];
    const tabs = [...form.querySelectorAll('[data-edit-wizard-tab]')];
    const backButton = form.querySelector('[data-edit-wizard-back]');
    const nextButton = form.querySelector('[data-edit-wizard-next]');
    const submitButton = form.querySelector('[data-edit-wizard-submit]');
    const currentLabel = form.querySelector('[data-edit-wizard-current-label]');
    const title = form.querySelector('[data-edit-wizard-title]');
    const description = form.querySelector('[data-edit-wizard-description]');
    const steps = [
        { title: 'Periode', description: 'Lihat client dan periode potongan gaji.' },
        { title: 'Komponen', description: 'Perbarui komponen potongan dan catatan. Nilai tersimpan sudah dimuat.' },
        { title: 'Karyawan', description: 'Tinjau karyawan yang menerima potongan ini.' },
    ];
    let currentStep = 1;
    const showStep = (step, moveFocus = false) => {
        currentStep = Math.min(Math.max(step, 1), panels.length);
        panels.forEach((panel) => {
            const isActive = Number(panel.dataset.editWizardStep) === currentStep;
            panel.classList.toggle('hidden', !isActive);
            panel.setAttribute('aria-hidden', String(!isActive));
        });
        if (currentLabel) currentLabel.textContent = String(currentStep);
        if (title) title.textContent = steps[currentStep - 1]?.title ?? `Langkah ${currentStep}`;
        if (description) description.textContent = steps[currentStep - 1]?.description ?? '';
        tabs.forEach((tab) => {
            const isActive = Number(tab.dataset.editWizardTab) === currentStep;
            const icon = tab.querySelector('[data-edit-wizard-tab-icon]');
            tab.setAttribute('aria-selected', String(isActive));
            tab.tabIndex = isActive ? 0 : -1;
            tab.classList.toggle('bg-white', isActive);
            tab.classList.toggle('text-primary-700', isActive);
            tab.classList.toggle('text-slate-600', !isActive);
            tab.classList.toggle('shadow-sm', isActive);
            tab.classList.toggle('ring-1', isActive);
            tab.classList.toggle('ring-primary-100', isActive);
            icon?.classList.toggle('bg-primary-50', isActive);
            icon?.classList.toggle('text-primary-600', isActive);
            icon?.classList.toggle('text-slate-500', !isActive);
        });
        backButton?.classList.toggle('hidden', currentStep === 1);
        backButton?.classList.toggle('inline-flex', currentStep !== 1);
        const isLastStep = currentStep === panels.length;
        nextButton?.classList.toggle('hidden', isLastStep);
        nextButton?.classList.toggle('inline-flex', !isLastStep);
        submitButton?.classList.toggle('hidden', !isLastStep);
        submitButton?.classList.toggle('inline-flex', isLastStep);
        if (moveFocus) {
            title?.focus();
            window.scrollTo({ top: 0, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
        }
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => showStep(Number(tab.dataset.editWizardTab)));
        tab.addEventListener('keydown', (event) => {
            let nextIndex = index;
            if (event.key === 'ArrowRight') nextIndex = (index + 1) % tabs.length;
            else if (event.key === 'ArrowLeft') nextIndex = (index - 1 + tabs.length) % tabs.length;
            else if (event.key === 'Home') nextIndex = 0;
            else if (event.key === 'End') nextIndex = tabs.length - 1;
            else return;
            event.preventDefault();
            showStep(Number(tabs[nextIndex].dataset.editWizardTab));
            tabs[nextIndex].focus();
        });
    });
    backButton?.addEventListener('click', () => showStep(currentStep - 1, true));
    nextButton?.addEventListener('click', () => showStep(currentStep + 1, true));
    showStep(Number(form.dataset.initialStep) || 1);
};

const initializeSalaryAdvanceFields = () => {
    document.querySelectorAll('[data-salary-advance-fields]').forEach((container) => {
        const typeSelect = container.querySelector('select[name="salary_advance_type"]');
        const valueField = container.querySelector('[data-salary-advance-value]');
        const valueInput = container.querySelector('[data-salary-advance-value-input]');
        const valueLabel = container.querySelector('[data-salary-advance-value-label]');
        const prefix = container.querySelector('[data-rupiah-prefix]');
        const suffix = container.querySelector('[data-salary-advance-suffix]');

        if (!typeSelect || !valueField || !valueInput) return;

        const update = () => {
            const type = typeSelect.value;
            const hasValue = type === 'fixed' || type === 'percentage';
            const isPercentage = type === 'percentage';

            valueField.classList.toggle('hidden', !hasValue);
            valueInput.placeholder = isPercentage ? 'Contoh: 10' : 'Masukkan nilai DP';
            valueLabel.textContent = isPercentage ? 'Nilai DP Gaji (%)' : 'Nilai DP Gaji (Rupiah)';
            prefix?.classList.toggle('hidden', isPercentage);
            suffix?.classList.toggle('hidden', !isPercentage);
        };

        typeSelect.addEventListener('change', update);
        typeSelect.addEventListener('input', update);
        update();
    });
};

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);

const importErrorMessage = (error) => {
    if (error.responseJSON?.message) return error.responseJSON.message;

    switch (error.status) {
        case 0:
            return 'Koneksi terputus. Periksa internet lalu coba import kembali.';
        case 401:
        case 419:
            return 'Sesi login sudah berakhir. Login kembali, lalu ulangi import.';
        case 403:
            return 'Anda tidak memiliki akses untuk mengimpor data pada client ini.';
        case 413:
            return 'Ukuran file terlalu besar. Kecilkan file atau import data secara bertahap.';
        case 500:
        case 502:
        case 503:
        case 504:
            return 'Server gagal memproses file dan import dibatalkan. Coba lagi beberapa saat. Jika masih gagal, hubungi admin dengan waktu kejadian.';
        default:
            return 'File gagal diimpor. Pastikan format dan kolomnya sesuai template, lalu coba kembali.';
    }
};

const initializeDeductionImport = () => {
    const modal = document.querySelector('[data-deduction-import-modal]');
    const form = modal?.querySelector('[data-deduction-import-form]');
    if (!modal || !form) return;

    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); form.reset(); };
    document.querySelector('[data-deduction-import-open]')?.addEventListener('click', () => { modal.classList.remove('hidden'); modal.classList.add('grid'); });
    modal.querySelectorAll('[data-deduction-import-close]').forEach((button) => button.addEventListener('click', close));

    const failuresHtml = (failures) => `<div class="mt-3 max-h-48 overflow-y-auto rounded-lg border border-line text-left text-xs"><table class="w-full">${failures.map((failure) => `<tr class="border-b border-line last:border-0"><td class="whitespace-nowrap px-2 py-1.5 align-top font-semibold text-slate-500">Baris ${escapeHtml(failure.row)}</td><td class="px-2 py-1.5 text-red-600">${escapeHtml(failure.errors.join(', '))}</td></tr>`).join('')}</table></div>`;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const response = await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            document.querySelector('[data-server-table]')?._dataTable?.ajax.reload(null, false);
            await Swal.fire({ title: response.failures?.length ? 'Sebagian berhasil' : 'Berhasil', html: `<p class="text-sm">${escapeHtml(response.message)}</p>${response.failures?.length ? failuresHtml(response.failures) : ''}`, icon: response.failures?.length ? 'warning' : 'success' });
        } catch (error) {
            const failures = error.responseJSON?.failures ?? [];
            await Swal.fire({ title: 'Gagal mengimpor', html: `<p class="text-sm">${escapeHtml(importErrorMessage(error))}</p>${failures.length ? failuresHtml(failures) : ''}`, icon: 'error' });
        }
    });
};

const initializeProductImport = () => {
    const modal = document.querySelector('[data-product-import-modal]');
    const form = modal?.querySelector('[data-product-import-form]');
    if (!modal || !form) return;

    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); form.reset(); };
    document.querySelector('[data-product-import-open]')?.addEventListener('click', () => { modal.classList.remove('hidden'); modal.classList.add('grid'); });
    modal.querySelectorAll('[data-product-import-close]').forEach((button) => button.addEventListener('click', close));

    const failuresHtml = (failures) => `<div class="mt-3 max-h-48 overflow-y-auto rounded-lg border border-line text-left text-xs"><table class="w-full">${failures.map((failure) => `<tr class="border-b border-line last:border-0"><td class="whitespace-nowrap px-2 py-1.5 align-top font-semibold text-slate-500">Baris ${escapeHtml(failure.row)}</td><td class="px-2 py-1.5 text-red-600">${escapeHtml(failure.errors.join(', '))}</td></tr>`).join('')}</table></div>`;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const response = await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            document.querySelector('[data-server-table]')?._dataTable?.ajax.reload(null, false);
            await Swal.fire({ title: response.failures?.length ? 'Sebagian berhasil' : 'Berhasil', html: `<p class="text-sm">${escapeHtml(response.message)}</p>${response.failures?.length ? failuresHtml(response.failures) : ''}`, icon: response.failures?.length ? 'warning' : 'success' });
        } catch (error) {
            const failures = error.responseJSON?.failures ?? [];
            await Swal.fire({ title: 'Gagal mengimpor', html: `<p class="text-sm">${escapeHtml(importErrorMessage(error))}</p>${failures.length ? failuresHtml(failures) : ''}`, icon: 'error' });
        }
    });
};

const initializeMasterImport = ({ name }) => {
    const modal = document.querySelector(`[data-${name}-import-modal]`);
    const form = modal?.querySelector(`[data-${name}-import-form]`);
    if (!modal || !form) return;

    const close = () => { modal.classList.add('hidden'); modal.classList.remove('grid'); form.reset(); };
    document.querySelector(`[data-${name}-import-open]`)?.addEventListener('click', () => { modal.classList.remove('hidden'); modal.classList.add('grid'); });
    modal.querySelectorAll(`[data-${name}-import-close]`).forEach((button) => button.addEventListener('click', close));
    const failuresHtml = (failures) => `<div class="mt-3 max-h-48 overflow-y-auto rounded-lg border border-line text-left text-xs"><table class="w-full">${failures.map((failure) => `<tr class="border-b border-line last:border-0"><td class="whitespace-nowrap px-2 py-1.5 align-top font-semibold text-slate-500">Baris ${escapeHtml(failure.row)}</td><td class="px-2 py-1.5 text-red-600">${escapeHtml(failure.errors.join(', '))}</td></tr>`).join('')}</table></div>`;

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        try {
            const response = await $.ajax({ url: form.action, type: 'POST', data: new FormData(form), processData: false, contentType: false, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content }, dataType: 'json' });
            close();
            document.querySelector('[data-server-table]')?._dataTable?.ajax.reload(null, false);
            await Swal.fire({ title: response.failures?.length ? 'Sebagian berhasil' : 'Berhasil', html: `<p class="text-sm">${escapeHtml(response.message)}</p>${response.failures?.length ? failuresHtml(response.failures) : ''}`, icon: response.failures?.length ? 'warning' : 'success' });
        } catch (error) {
            const failures = error.responseJSON?.failures ?? [];
            await Swal.fire({ title: 'Gagal mengimpor', html: `<p class="text-sm">${escapeHtml(importErrorMessage(error))}</p>${failures.length ? failuresHtml(failures) : ''}`, icon: 'error' });
        }
    });
};

const initializeDashboardCharts = async () => {
    const outputElement = document.querySelector('[data-dashboard-output-chart]');
    const shiftElement = document.querySelector('[data-dashboard-shift-chart]');

    if (!outputElement && !shiftElement) {
        return;
    }

    const { default: ApexCharts } = await import('apexcharts');
    const readChartData = (element) => {
        try {
            return JSON.parse(element.dataset.values ?? '[]');
        } catch (error) {
            console.error('Dashboard chart data invalid.', error);
            return [];
        }
    };

    if (outputElement) {
        const points = readChartData(outputElement);
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        new ApexCharts(outputElement, {
            chart: { type: 'area', height: 230, toolbar: { show: false }, zoom: { enabled: false }, animations: { enabled: !reducedMotion } },
            series: [{ name: 'Output', data: points.map((point) => point.value) }],
            colors: ['#3155f5'],
            stroke: { curve: 'smooth', width: 3 },
            fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.28, opacityTo: 0.03, stops: [0, 100] } },
            dataLabels: { enabled: false },
            grid: { borderColor: '#e8ebf2', strokeDashArray: 4, padding: { left: 8, right: 8 } },
            xaxis: { categories: points.map((point) => point.label), labels: { style: { colors: '#94a3b8', fontSize: '11px' } }, axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: { min: 0, labels: { style: { colors: '#94a3b8', fontSize: '11px' }, formatter: (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(value) } },
            tooltip: { y: { formatter: (value) => `${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(value)} output` } },
        }).render();
    }

    if (shiftElement) {
        const shifts = readChartData(shiftElement);
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const formatOutput = (value) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: 3 }).format(value);

        new ApexCharts(shiftElement, {
            chart: { type: 'pie', height: 300, toolbar: { show: false }, animations: { enabled: !reducedMotion } },
            series: shifts.map((shift) => Number(shift.value) || 0),
            labels: shifts.map((shift) => shift.label),
            colors: ['#3155f5', '#18a999', '#f59e0b', '#8b5cf6', '#ef6682', '#0ea5e9'],
            dataLabels: { enabled: shifts.length > 0, formatter: (percentage) => `${Math.round(percentage)}%`, style: { colors: ['#ffffff'], fontSize: '12px', fontWeight: 600 }, dropShadow: { enabled: false } },
            plotOptions: { pie: { expandOnClick: false } },
            legend: { position: 'bottom', horizontalAlign: 'center', fontSize: '12px', labels: { colors: '#64748b' }, markers: { offsetX: -3 }, itemMargin: { horizontal: 10, vertical: 6 }, formatter: (label, options) => `${label} — ${formatOutput(options.w.globals.series[options.seriesIndex])}` },
            tooltip: { y: { formatter: (value) => `${formatOutput(value)} output` } },
        }).render();
    }
};

document.addEventListener('DOMContentLoaded', () => {
    initializeSidebar();
    initializeNavGroups();
    initializePasswordToggle();
    initializeLoginForm();
    initializeLoginAlert();
    initializeFlashAlert();
    initializeDropdowns();
    initializeNotifications();
    initializeGlobalSearch();
    initializeFilterPanel();
    initializeFileUploads();
    initializeProfileAvatarPreview();
    initializeServerTables();
    initializeAjaxDeletes();
    initializeRoleAccessForms();
    initializeUserStatusToggle();
    initializeUserPromoteLeader();
    initializeUserCreateModal();
    initializeSuperAdminModal();
    initializeUserPasswordReset();
    initializeAccessTabs();
    initializeDatepickers();
    initializeRupiahInputs();
    initializeClientFilters();
    initializeTomSelect();
    initializeSelect2();
    initializeRichTextEditors();
    initializeUnitModal();
    initializeManageModals();
    initializeProductDetailModal();
    initializeEmployeeDetailModal();
    initializeInvoiceReport();
    initializeEmployeeNumberPreview();
    initializeClientDetailModal();
    initializeMasterModal({ name: 'cost-center', plural: 'cost-centers', fields: ['client_id', 'code', 'name', 'status'], confirmTitle: 'cost center', successCreate: 'Cost center berhasil ditambahkan.', successUpdate: 'Cost center berhasil diperbarui.' });
    initializeMasterModal({ name: 'group', plural: 'groups', fields: ['code', 'name', 'status'], confirmTitle: 'group', successCreate: 'Group berhasil ditambahkan.', successUpdate: 'Group berhasil diperbarui.' });
    initializeMasterModal({ name: 'shift', plural: 'shifts', fields: ['target_client_id', 'code', 'name', 'start_time', 'end_time', 'status'], confirmTitle: 'shift', successCreate: 'Shift berhasil ditambahkan.', successUpdate: 'Shift berhasil diperbarui.' });
    initializeMasterModal({ name: 'employee', plural: 'employees', fields: ['client_id', 'employee_no', 'sim_id', 'full_name', 'email', 'phone', 'join_date', 'birth_date', 'gender', 'employee_status', 'marital_status', 'group_id'], confirmTitle: 'karyawan', successCreate: 'Karyawan berhasil ditambahkan. ID karyawan dibuat otomatis.', successUpdate: 'Karyawan berhasil diperbarui.' });
    initializeMasterModal({ name: 'client-master', plural: 'clients', fields: ['code', 'name', 'status'], confirmTitle: 'client', successCreate: 'Client berhasil ditambahkan.', successUpdate: 'Client berhasil diperbarui.' });
    initializeMasterModal({ name: 'product', plural: 'products', fields: ['client_id', 'sku', 'name', 'unit_id', 'group_id', 'cost_center_id', 'po_price', 'employee_rate', 'estimated_output_per_hour', 'status'], confirmTitle: 'produk', successCreate: 'Produk berhasil ditambahkan.', successUpdate: 'Produk berhasil diperbarui.' });
    initializeMasterModal({ name: 'client', plural: 'clients', fields: ['code', 'name', 'account_name', 'login_username', 'login_email', 'password', 'password_confirmation', 'status'], confirmTitle: 'client', successCreate: 'Client dan akun login berhasil ditambahkan.', successUpdate: 'Client dan akun login berhasil diperbarui.' });
    initializeRealizationProductPreview();
    initializeRealizationShiftTimes();
    initializeRealizationBatchNumber();
    initializeRealizationPricePreview();
    initializeRealizationAssignments();
    initializeRealizationWizard();
    initializeRealizationCreatePage();
    initializeRealizationEditPage();
    initializeRealizationSubmitPage();
    initializeRealizationInlineAssignPage();
    initializeRealizationAssignModal();
    initializeRealizationFillModal();
    initializeDeductionCreatePage();
    initializeDeductionEditWizard();
    initializeSalaryAdvanceFields();
    initializeDeductionImport();
    initializeProductImport();
    initializeMasterImport({ name: 'employee' });
    initializeMasterImport({ name: 'group' });
    initializeMasterImport({ name: 'cost-center' });
    initializeMasterImport({ name: 'client' });
    initializeActionButtonStyles();
    initializeDashboardCharts();
});
import $ from './jquery-global';
import DataTable from 'datatables.net-dt';
import 'datatables.net-dt/css/dataTables.dataTables.css';
import Swal from 'sweetalert2';
import flatpickr from 'flatpickr';
import 'flatpickr/dist/flatpickr.min.css';
import monthSelectPlugin from 'flatpickr/dist/plugins/monthSelect/index.js';
import 'flatpickr/dist/plugins/monthSelect/style.css';
import { Indonesian } from 'flatpickr/dist/l10n/id.js';
import TomSelect from 'tom-select';
import 'tom-select/dist/css/tom-select.css';
import select2Factory from 'select2/dist/js/select2.js';
import 'select2/dist/css/select2.min.css';
import Quill from 'quill';
import 'quill/dist/quill.snow.css';

select2Factory(window, $);
