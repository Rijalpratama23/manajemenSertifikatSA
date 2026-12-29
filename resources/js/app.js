import './bootstrap';

const pendingPdfPage = document.querySelector('[data-pdf-status-pending]');
if (pendingPdfPage instanceof HTMLElement) {
    const processUrl = pendingPdfPage.dataset.pdfProcessUrl;
    const csrfToken = pendingPdfPage.dataset.csrfToken;
    const processStatus = pendingPdfPage.querySelector('[data-pdf-process-status]');

    const processNextPdf = async () => {
        try {
            const response = await fetch(processUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                throw new Error(`PDF queue worker returned HTTP ${response.status}`);
            }

            const result = await response.json();
            if (result.pending) {
                window.setTimeout(processNextPdf, result.processed ? 500 : 5000);
            } else {
                window.location.reload();
            }
        } catch (error) {
            console.error('Gagal memproses antrean PDF sertifikat.', error);
            if (processStatus instanceof HTMLElement) {
                processStatus.textContent = 'PDF belum dapat diproses. Sistem akan mencoba kembali secara otomatis.';
            }
            window.setTimeout(processNextPdf, 5000);
        }
    };

    if (processUrl && csrfToken) {
        void processNextPdf();
    }
}

const setupAjaxSearch = (selectors, failureMessage) => {
    const form = document.querySelector(selectors.form);
    const input = form?.querySelector(selectors.input);
    const suggestionsContainer = form?.querySelector(selectors.suggestions);
    const searchError = form?.querySelector(selectors.error);
    const table = document.querySelector(selectors.table);
    const footer = document.querySelector(selectors.footer);
    const optionsForm = selectors.optionsForm
        ? document.querySelector(selectors.optionsForm)
        : null;

    if (
        !(form instanceof HTMLFormElement)
        || !(input instanceof HTMLInputElement)
        || !(suggestionsContainer instanceof HTMLElement)
        || !(searchError instanceof HTMLElement)
        || !(table instanceof HTMLElement)
        || !(footer instanceof HTMLElement)
    ) {
        return;
    }

    let searchTimer;
    let activeSuggestionIndex = -1;
    let requestSequence = 0;

    const visibleSuggestions = () => Array.from(
        suggestionsContainer.querySelectorAll(selectors.suggestion),
    ).filter((suggestion) => suggestion instanceof HTMLButtonElement && !suggestion.hidden);

    const hideSuggestions = () => {
        suggestionsContainer.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        activeSuggestionIndex = -1;
        visibleSuggestions().forEach((suggestion) => suggestion.setAttribute('aria-selected', 'false'));
    };

    const searchUrl = (pageUrl = null) => {
        const url = pageUrl
            ? new URL(pageUrl, window.location.href)
            : new URL(form.action, window.location.href);

        if (!pageUrl) {
            const parameters = new URLSearchParams(new FormData(form));
            if (optionsForm instanceof HTMLFormElement) {
                optionsForm.querySelectorAll('select[name]').forEach((select) => {
                    if (select instanceof HTMLSelectElement) {
                        parameters.set(select.name, select.value);
                    }
                });
            }
            url.search = parameters.toString();
        }
        url.searchParams.set('partial', '1');
        return url;
    };

    const refreshResults = async (pageUrl = null, updateAddress = true) => {
        const sequence = ++requestSequence;
        const url = searchUrl(pageUrl);
        table.setAttribute('aria-busy', 'true');
        searchError.hidden = true;

        try {
            const response = await fetch(url, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) {
                throw new Error(`Search request failed with status ${response.status}`);
            }

            const results = await response.json();
            if (sequence !== requestSequence) {
                return;
            }

            table.innerHTML = results.table;
            footer.innerHTML = results.footer;
            const summary = document.querySelector(selectors.summary);
            if (summary instanceof HTMLElement) {
                summary.textContent = results.summary;
            }

            if (updateAddress) {
                url.searchParams.delete('partial');
                window.history.replaceState(null, '', url);
            }
        } catch (error) {
            if (sequence !== requestSequence) {
                return;
            }

            console.error(failureMessage, error);
            searchError.textContent = failureMessage;
            searchError.hidden = false;
            suggestionsContainer.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        } finally {
            if (sequence === requestSequence) {
                table.removeAttribute('aria-busy');
            }
        }
    };

    const updateSuggestions = () => {
        const query = input.value.trim().toLocaleLowerCase('id');
        const suggestions = Array.from(suggestionsContainer.querySelectorAll(selectors.suggestion));
        let visibleCount = 0;
        searchError.hidden = true;

        suggestions.forEach((suggestion) => {
            if (!(suggestion instanceof HTMLButtonElement)) {
                return;
            }

            const matches = query !== ''
                && suggestion.textContent.trim().toLocaleLowerCase('id').includes(query);
            suggestion.hidden = !matches;
            suggestion.setAttribute('aria-selected', 'false');
            visibleCount += matches ? 1 : 0;
        });

        activeSuggestionIndex = -1;
        suggestionsContainer.hidden = visibleCount === 0;
        input.setAttribute('aria-expanded', String(visibleCount > 0));
    };

    const selectSuggestion = (suggestion) => {
        if (!(suggestion instanceof HTMLButtonElement)) {
            return;
        }

        window.clearTimeout(searchTimer);
        input.value = suggestion.textContent.trim();
        hideSuggestions();
        refreshResults();
    };

    input.addEventListener('input', () => {
        updateSuggestions();
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(() => refreshResults(), 250);
    });

    input.addEventListener('focus', updateSuggestions);
    input.addEventListener('keydown', (event) => {
        const suggestions = visibleSuggestions();
        if (event.key === 'Escape') {
            hideSuggestions();
            return;
        }
        if (suggestions.length === 0) {
            return;
        }

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            activeSuggestionIndex = event.key === 'ArrowDown'
                ? (activeSuggestionIndex + 1) % suggestions.length
                : (activeSuggestionIndex - 1 + suggestions.length) % suggestions.length;
            suggestions.forEach((suggestion, index) => {
                suggestion.setAttribute('aria-selected', String(index === activeSuggestionIndex));
            });
        } else if (event.key === 'Enter' && activeSuggestionIndex >= 0) {
            event.preventDefault();
            selectSuggestion(suggestions[activeSuggestionIndex]);
        }
    });

    input.addEventListener('blur', () => {
        window.setTimeout(hideSuggestions, 140);
    });

    suggestionsContainer.addEventListener('click', (event) => {
        const target = event.target;
        if (target instanceof Element) {
            selectSuggestion(target.closest(selectors.suggestion));
        }
    });

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(searchTimer);
        hideSuggestions();
        refreshResults();
    });

    form.querySelectorAll(selectors.suggestion).forEach((suggestion) => {
        suggestion.addEventListener('mousedown', (event) => event.preventDefault());
    });

    if (optionsForm instanceof HTMLFormElement) {
        optionsForm.addEventListener('change', (event) => {
            if (!(event.target instanceof HTMLSelectElement)) {
                return;
            }

            const matchingField = form.querySelector(`[name="${CSS.escape(event.target.name)}"]`);
            if (matchingField instanceof HTMLInputElement) {
                matchingField.value = event.target.value;
            }

            window.clearTimeout(searchTimer);
            refreshResults();
        });
        optionsForm.addEventListener('submit', (event) => {
            event.preventDefault();
        });
    }

    footer.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const link = target.closest('a[href]');
        if (link instanceof HTMLAnchorElement) {
            event.preventDefault();
            refreshResults(link.href);
        }
    });

    window.addEventListener('popstate', () => {
        const url = new URL(window.location.href);
        input.value = url.searchParams.get('search') ?? '';
        if (optionsForm instanceof HTMLFormElement) {
            optionsForm.querySelectorAll('select[name]').forEach((select) => {
                if (select instanceof HTMLSelectElement && url.searchParams.has(select.name)) {
                    select.value = url.searchParams.get(select.name);
                    const matchingField = form.querySelector(`[name="${CSS.escape(select.name)}"]`);
                    if (matchingField instanceof HTMLInputElement) {
                        matchingField.value = select.value;
                    }
                }
            });
        }
        refreshResults(url, false);
    });

    if (selectors.autoRefresh && document.querySelector(selectors.autoRefresh)) {
        window.setInterval(() => {
            if (document.visibilityState === 'visible' && table.getAttribute('aria-busy') !== 'true') {
                refreshResults(new URL(window.location.href), false);
            }
        }, selectors.autoRefreshInterval ?? 15000);
    }
};

setupAjaxSearch({
    form: '[data-certificate-type-search-form]',
    input: '[data-certificate-type-search]',
    suggestions: '[data-certificate-type-search-suggestions]',
    suggestion: '[data-certificate-type-search-suggestion]',
    error: '[data-certificate-type-search-error]',
    table: '[data-certificate-type-table]',
    footer: '[data-certificate-type-footer]',
    summary: '.participants-panel .panel-heading p',
}, 'Pencarian jenis sertifikat gagal diperbarui. Periksa koneksi lalu coba lagi.');

setupAjaxSearch({
    form: '[data-participant-search-form]',
    input: '[data-participant-search]',
    suggestions: '[data-participant-search-suggestions]',
    suggestion: '[data-participant-search-suggestion]',
    error: '[data-participant-search-error]',
    table: '[data-participant-table]',
    footer: '[data-participant-footer]',
    optionsForm: '[data-participant-filter-form]',
    summary: '.participants-panel .panel-heading p',
    autoRefresh: '[data-skillin-live-refresh]',
    autoRefreshInterval: 15000,
}, 'Pencarian peserta gagal diperbarui. Periksa koneksi lalu coba lagi.');

document.querySelectorAll('[data-participant-nav-dropdown]').forEach((dropdown) => {
    if (!(dropdown instanceof HTMLElement)) {
        return;
    }

    const trigger = dropdown.querySelector('[data-participant-nav-trigger]');
    const menu = dropdown.querySelector('[data-participant-nav-menu]');

    if (!(trigger instanceof HTMLButtonElement) || !(menu instanceof HTMLElement)) {
        return;
    }

    let closeTimer;

    const closeMenu = (restoreFocus = false) => {
        window.clearTimeout(closeTimer);
        trigger.setAttribute('aria-expanded', 'false');
        menu.classList.remove('is-open');
        closeTimer = window.setTimeout(() => {
            menu.hidden = true;
        }, 160);

        if (restoreFocus) {
            trigger.focus();
        }
    };

    trigger.addEventListener('click', () => {
        const willOpen = trigger.getAttribute('aria-expanded') !== 'true';
        trigger.setAttribute('aria-expanded', String(willOpen));

        if (willOpen) {
            window.clearTimeout(closeTimer);
            menu.hidden = false;
            requestAnimationFrame(() => menu.classList.add('is-open'));
        } else {
            closeMenu();
        }
    });

    document.addEventListener('click', (event) => {
        if (event.target instanceof Node && !dropdown.contains(event.target)) {
            closeMenu();
        }
    });

    dropdown.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            closeMenu(true);
        }

        if (event.key === 'ArrowDown' && trigger.getAttribute('aria-expanded') !== 'true') {
            event.preventDefault();
            trigger.click();
        }
    });
});

document.querySelectorAll('[data-app-toast]').forEach((toast) => {
    if (!(toast instanceof HTMLElement)) {
        return;
    }

    let isDismissed = false;
    let dismissTimer;
    const dismissToast = () => {
        if (isDismissed) {
            return;
        }

        isDismissed = true;
        window.clearTimeout(dismissTimer);
        toast.classList.add('is-dismissed');
        window.setTimeout(() => toast.remove(), 250);
    };
    dismissTimer = window.setTimeout(dismissToast, 3000);

    const dismissButton = toast.querySelector('[data-dismiss-toast]');
    dismissButton?.addEventListener('click', () => {
        dismissToast();
    });
});

const alertDismissTimers = new WeakMap();
const alertRemovalTimers = new WeakMap();

function scheduleAlertDismissal(alert) {
    if (!(alert instanceof HTMLElement) || alert.hidden || alertDismissTimers.has(alert)) {
        return;
    }

    const dismissTimer = window.setTimeout(() => {
        alertDismissTimers.delete(alert);
        alert.classList.add('is-dismissing');

        const removalTimer = window.setTimeout(() => {
            alert.remove();
            alertRemovalTimers.delete(alert);
        }, 250);

        alertRemovalTimers.set(alert, removalTimer);
    }, 3000);

    alertDismissTimers.set(alert, dismissTimer);
}

document.querySelectorAll('.admin-alert').forEach(scheduleAlertDismissal);

new MutationObserver((mutations) => {
    mutations.forEach(({ target }) => {
        if (!(target instanceof HTMLElement) || !target.matches('.admin-alert')) {
            return;
        }

        if (target.hidden) {
            window.clearTimeout(alertDismissTimers.get(target));
            window.clearTimeout(alertRemovalTimers.get(target));
            alertDismissTimers.delete(target);
            alertRemovalTimers.delete(target);
            target.classList.remove('is-dismissing');
            return;
        }

        scheduleAlertDismissal(target);
    });
}).observe(document.body, {
    attributes: true,
    attributeFilter: ['hidden'],
    subtree: true,
});

const passwordToggle = document.querySelector('[data-password-toggle]');
const passwordInput = document.querySelector('#password');

if (
    passwordToggle instanceof HTMLButtonElement
    && passwordInput instanceof HTMLInputElement
) {
    passwordToggle.addEventListener('click', () => {
        const passwordIsVisible = passwordInput.type === 'text';

        passwordInput.type = passwordIsVisible ? 'password' : 'text';
        passwordToggle.setAttribute('aria-pressed', String(!passwordIsVisible));
        passwordToggle.setAttribute(
            'aria-label',
            passwordIsVisible ? 'Tampilkan password' : 'Sembunyikan password',
        );
    });
}

const forgotPasswordButton = document.querySelector('[data-forgot-password]');
const recoveryMessage = document.querySelector('[data-recovery-message]');

if (forgotPasswordButton instanceof HTMLButtonElement && recoveryMessage instanceof HTMLElement) {
    forgotPasswordButton.addEventListener('click', () => {
        recoveryMessage.hidden = !recoveryMessage.hidden;
    });
}

const periodPicker = document.querySelector('[data-period-picker]');

if (periodPicker instanceof HTMLFormElement) {
    const periodInput = periodPicker.querySelector('input[type="month"]');
    const periodLabel = periodPicker.querySelector('.dashboard-period');

    if (periodInput instanceof HTMLInputElement) {
        periodInput.addEventListener('change', () => {
            if (periodInput.value) {
                periodPicker.requestSubmit();
            }
        });

        if (periodLabel instanceof HTMLLabelElement) {
            periodLabel.addEventListener('click', (event) => {
                if (event.target === periodInput) {
                    return;
                }

                event.preventDefault();

                if ('showPicker' in periodInput) {
                    periodInput.showPicker();
                    return;
                }

                periodInput.focus();
                periodInput.click();
            });
        }
    }
}

const deleteConfirmation = document.querySelector('[data-delete-confirmation]');
let pendingDeleteForm = null;
let confirmedDeleteForm = null;
let confirmedTemplateSwitchForm = null;

function showDeleteConfirmation(form) {
    if (!(deleteConfirmation instanceof HTMLDialogElement)) {
        if (window.confirm(form.dataset.confirm ?? 'Yakin ingin melanjutkan?')) {
            form.submit();
        }

        return;
    }

    pendingDeleteForm = form;
    const confirmationTitle = deleteConfirmation.querySelector('#delete-confirmation-title');
    const confirmationMessage = deleteConfirmation.querySelector('#delete-confirmation-message');
    const confirmationStep = deleteConfirmation.querySelector('[data-confirmation-step]');
    const confirmationIcon = deleteConfirmation.querySelector('[data-confirmation-icon]');
    const confirmButton = deleteConfirmation.querySelector('[data-confirm-delete]');
    const isTemplateAlert = form.dataset.confirmStyle === 'template';

    deleteConfirmation.classList.toggle('is-template-alert', isTemplateAlert);
    deleteConfirmation.classList.toggle('is-warning', form.dataset.confirmTone === 'warning');
    deleteConfirmation.classList.toggle('is-danger', form.dataset.confirmTone === 'danger');
    deleteConfirmation.classList.toggle('is-switch', form.dataset.confirmTone === 'switch');

    if (confirmationTitle instanceof HTMLHeadingElement) {
        confirmationTitle.textContent = form.dataset.confirmTitle ?? 'Yakin Ingin Menghapus?';
    }

    if (confirmationMessage instanceof HTMLParagraphElement) {
        confirmationMessage.textContent = form.dataset.confirmMessage ?? 'Data akan dihapus secara permanen.';
    }

    if (confirmationStep instanceof HTMLElement) {
        confirmationStep.textContent = form.dataset.confirmStep ?? '';
        confirmationStep.hidden = !isTemplateAlert;
    }

    if (confirmationIcon instanceof HTMLElement) {
        confirmationIcon.dataset.icon = form.dataset.confirmIcon ?? 'warning';
    }

    if (confirmButton instanceof HTMLButtonElement) {
        confirmButton.textContent = form.dataset.confirmLabel ?? 'Ya';
    }

    const cancelButton = deleteConfirmation.querySelector('.delete-confirmation-no');
    if (cancelButton instanceof HTMLButtonElement) {
        cancelButton.textContent = isTemplateAlert ? 'Batal' : 'Tidak';
    }

    deleteConfirmation.showModal();
    confirmButton?.focus();
}

document.querySelectorAll('form[data-confirm]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    form.addEventListener('submit', (event) => {
        if (form === confirmedDeleteForm) {
            confirmedDeleteForm = null;
            return;
        }

        event.preventDefault();
        showDeleteConfirmation(form);
    });
});

if (deleteConfirmation instanceof HTMLDialogElement) {
    const cancelDeleteButtons = deleteConfirmation.querySelectorAll('[data-cancel-delete]');
    const confirmDeleteButton = deleteConfirmation.querySelector('[data-confirm-delete]');

    cancelDeleteButtons.forEach((button) => {
        button.addEventListener('click', () => {
            pendingDeleteForm = null;
            deleteConfirmation.close();
        });
    });

    confirmDeleteButton?.addEventListener('click', () => {
        if (!pendingDeleteForm) {
            deleteConfirmation.close();
            return;
        }

        confirmedDeleteForm = pendingDeleteForm.matches('form[data-confirm]') ? pendingDeleteForm : null;
        if (pendingDeleteForm.dataset.confirmSwitch === 'true') {
            confirmedTemplateSwitchForm = pendingDeleteForm;
        }
        pendingDeleteForm = null;
        deleteConfirmation.close();
        confirmedDeleteForm.requestSubmit();
    });

    deleteConfirmation.addEventListener('close', () => {
        deleteConfirmation.classList.remove('is-template-alert', 'is-warning', 'is-danger', 'is-switch');
    });

    deleteConfirmation.addEventListener('click', (event) => {
        if (event.target === deleteConfirmation) {
            pendingDeleteForm = null;
            deleteConfirmation.close();
        }
    });

    deleteConfirmation.addEventListener('cancel', () => {
        pendingDeleteForm = null;
    });
}

const participantModal = document.querySelector('[data-participant-modal]');
const openParticipantModalButton = document.querySelector('[data-open-participant-modal]');
const editParticipantModal = document.querySelector('[data-edit-participant-modal]');

document.addEventListener('click', (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const openButton = event.target.closest('[data-open-skillin-certificate-dialog]');
    if (openButton instanceof HTMLButtonElement) {
        const dialog = openButton.closest('[data-skillin-certificate-actions]')
            ?.querySelector('[data-skillin-certificate-dialog]');
        if (dialog instanceof HTMLDialogElement) {
            dialog.showModal();
            dialog.querySelector('[data-close-skillin-certificate-dialog]')?.focus();
        }

        return;
    }

    const closeButton = event.target.closest('[data-close-skillin-certificate-dialog]');
    if (closeButton instanceof HTMLButtonElement) {
        closeButton.closest('[data-skillin-certificate-dialog]')?.close();
    }
});

if (participantModal instanceof HTMLDialogElement) {
    if (openParticipantModalButton instanceof HTMLButtonElement) {
        openParticipantModalButton.addEventListener('click', () => {
            participantModal.showModal();
            participantModal.querySelector('input:not([type="hidden"])')?.focus();
        });
    }

    if (participantModal.hasAttribute('data-open-on-load')) {
        participantModal.showModal();
        participantModal.querySelector('input:not([type="hidden"])')?.focus();
    }
}

if (editParticipantModal instanceof HTMLDialogElement) {
    const editForm = editParticipantModal.querySelector('form');

    document.querySelectorAll('[data-open-edit-participant]').forEach((button) => {
        if (!(button instanceof HTMLButtonElement) || !(editForm instanceof HTMLFormElement)) {
            return;
        }

        button.addEventListener('click', () => {
            const nameInput = editForm.querySelector('[name="nama"]');
            const nisInput = editForm.querySelector('[name="nis"]');
            const birthPlaceInput = editForm.querySelector('[name="tempat_lahir"]');
            const birthDateInput = editForm.querySelector('[name="tanggal_lahir"]');
            const emailInput = editForm.querySelector('[name="email"]');
            const institutionInput = editForm.querySelector('[name="asal_instansi"]');
            const editUrl = button.dataset.editUrl;

            if (
                !(nameInput instanceof HTMLInputElement)
                || !(nisInput instanceof HTMLInputElement)
                || !(birthPlaceInput instanceof HTMLInputElement)
                || !(birthDateInput instanceof HTMLInputElement)
                || !(emailInput instanceof HTMLInputElement)
                || !(institutionInput instanceof HTMLInputElement)
                || !editUrl
            ) {
                return;
            }

            nameInput.value = button.dataset.participantName ?? '';
            nisInput.value = button.dataset.participantNis ?? '';
            birthPlaceInput.value = button.dataset.participantBirthPlace ?? '';
            birthDateInput.value = button.dataset.participantBirthDate ?? '';
            emailInput.value = button.dataset.participantEmail ?? '';
            institutionInput.value = button.dataset.participantInstitution ?? '';
            editForm.action = editUrl;
            editParticipantModal.showModal();
            nameInput.focus();
        });
    });

    if (editParticipantModal.hasAttribute('data-open-on-load')) {
        editParticipantModal.showModal();
        editParticipantModal.querySelector('input:not([type="hidden"])')?.focus();
    }
}

const certificateTypeModal = document.querySelector('[data-certificate-type-modal]');
const certificateTypeFilter = document.querySelector('.certificate-type-filter');

if (certificateTypeFilter instanceof HTMLFormElement) {
    const filterTrigger = certificateTypeFilter.querySelector('[data-certificate-type-filter-trigger]');
    const filterMenu = certificateTypeFilter.querySelector('[data-certificate-type-filter-menu]');

    if (filterTrigger instanceof HTMLButtonElement && filterMenu instanceof HTMLElement) {
        const closeFilterMenu = () => {
            filterMenu.hidden = true;
            filterTrigger.setAttribute('aria-expanded', 'false');
        };

        filterTrigger.addEventListener('click', () => {
            const isExpanded = filterTrigger.getAttribute('aria-expanded') === 'true';
            filterMenu.hidden = isExpanded;
            filterTrigger.setAttribute('aria-expanded', String(!isExpanded));
        });

        filterMenu.addEventListener('click', (event) => {
            if (event.target instanceof HTMLButtonElement) {
                closeFilterMenu();
            }
        });

        document.addEventListener('click', (event) => {
            if (event.target instanceof Node && !certificateTypeFilter.contains(event.target)) {
                closeFilterMenu();
            }
        });

        certificateTypeFilter.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                closeFilterMenu();
                filterTrigger.focus();
            }
        });
    }
}

if (certificateTypeModal instanceof HTMLDialogElement) {
    const certificateTypeForm = certificateTypeModal.querySelector('form');
    const codeInput = certificateTypeForm?.querySelector('[name="kode"]');
    const nameInput = certificateTypeForm?.querySelector('[name="nama_jenis"]');
    const activeStatusInput = certificateTypeForm?.querySelector('[name="aktif"]');
    const statusPicker = certificateTypeForm?.querySelector('[data-certificate-type-status-select]');
    const statusTrigger = statusPicker?.querySelector('[data-status-trigger]');
    const statusMenu = statusPicker?.querySelector('[data-status-menu]');
    const statusValue = statusPicker?.querySelector('[data-status-value]');
    const nameCharacterCount = certificateTypeForm?.querySelector('[data-name-character-count]');
    const codeHint = codeInput?.closest('.form-field')?.querySelector('.field-hint');
    const modalTitle = certificateTypeModal.querySelector('h2');
    const modalDescription = certificateTypeModal.querySelector('.participant-modal-header p');
    const submitButton = certificateTypeForm?.querySelector('button[type="submit"]');

    document.querySelector('[data-open-certificate-type-create]')?.addEventListener('click', () => {
        if (
            !(certificateTypeForm instanceof HTMLFormElement)
            || !(codeInput instanceof HTMLInputElement)
            || !(nameInput instanceof HTMLInputElement)
            || !(activeStatusInput instanceof HTMLInputElement)
            || !(statusTrigger instanceof HTMLButtonElement)
            || !(statusMenu instanceof HTMLElement)
            || !(statusValue instanceof HTMLElement)
            || !(modalTitle instanceof HTMLHeadingElement)
            || !(modalDescription instanceof HTMLParagraphElement)
            || !(submitButton instanceof HTMLButtonElement)
        ) {
            return;
        }

        certificateTypeModal.dataset.modalKind = 'create';
        certificateTypeForm.action = certificateTypeModal.dataset.storeUrl ?? '';
        certificateTypeForm.querySelector('input[name="_method"]')?.remove();
        codeInput.value = '';
        codeInput.readOnly = false;
        nameInput.value = '';
        activeStatusInput.value = '1';
        statusValue.textContent = 'Aktif';
        statusMenu.querySelectorAll('[data-status-option]').forEach((option) => {
            option.setAttribute('aria-selected', String(option instanceof HTMLButtonElement && option.dataset.statusOption === '1'));
        });
        if (nameCharacterCount instanceof HTMLElement) {
            nameCharacterCount.textContent = '0';
        }
        if (codeHint instanceof HTMLElement) {
            codeHint.textContent = '2 sampai 10 huruf atau angka. Kode dipakai pada nomor sertifikat dan tidak dapat diubah setelah jenis dipakai.';
        }
        modalTitle.textContent = 'Tambah Jenis Sertifikat';
        modalDescription.textContent = 'Isi informasi jenis sertifikat baru.';
        submitButton.textContent = 'Simpan';
        certificateTypeModal.showModal();
        codeInput.focus();
    });

    document.querySelectorAll('[data-open-certificate-type-edit]').forEach((button) => {
        if (!(button instanceof HTMLButtonElement)) {
            return;
        }

        button.addEventListener('click', () => {
            if (
                !(certificateTypeForm instanceof HTMLFormElement)
                || !(codeInput instanceof HTMLInputElement)
                || !(nameInput instanceof HTMLInputElement)
                || !(activeStatusInput instanceof HTMLInputElement)
                || !(statusTrigger instanceof HTMLButtonElement)
                || !(statusMenu instanceof HTMLElement)
                || !(statusValue instanceof HTMLElement)
                || !(modalTitle instanceof HTMLHeadingElement)
                || !(modalDescription instanceof HTMLParagraphElement)
                || !(submitButton instanceof HTMLButtonElement)
            ) {
                return;
            }

            const editUrl = button.dataset.editUrl;
            if (!editUrl) {
                return;
            }

            certificateTypeModal.dataset.modalKind = 'edit';
            certificateTypeForm.action = editUrl;
            let methodInput = certificateTypeForm.querySelector('input[name="_method"]');
            if (!(methodInput instanceof HTMLInputElement)) {
                methodInput = document.createElement('input');
                methodInput.type = 'hidden';
                methodInput.name = '_method';
                certificateTypeForm.append(methodInput);
            }
            methodInput.value = 'PUT';
            codeInput.value = button.dataset.typeCode ?? '';
            const codeLocked = button.dataset.codeLocked === 'true';
            codeInput.readOnly = codeLocked;
            codeInput.dataset.codeLocked = String(codeLocked);
            if (codeHint instanceof HTMLElement) {
                codeHint.textContent = codeLocked
                    ? 'Kode tidak dapat diubah karena jenis sertifikat ini sudah digunakan.'
                    : '2 sampai 10 huruf atau angka. Kode dipakai pada nomor sertifikat dan tidak dapat diubah setelah jenis dipakai.';
            }
            nameInput.value = button.dataset.typeName ?? '';
            const activeValue = button.dataset.typeActive === '1' ? '1' : '0';
            activeStatusInput.value = activeValue;
            statusValue.textContent = activeValue === '1' ? 'Aktif' : 'Nonaktif';
            statusMenu.querySelectorAll('[data-status-option]').forEach((option) => {
                option.setAttribute('aria-selected', String(option instanceof HTMLButtonElement && option.dataset.statusOption === activeValue));
            });
            if (nameCharacterCount instanceof HTMLElement) {
                nameCharacterCount.textContent = String(nameInput.value.length);
            }
            modalTitle.textContent = 'Ubah Jenis Sertifikat';
            modalDescription.textContent = 'Perbarui informasi jenis sertifikat.';
            submitButton.textContent = 'Simpan Perubahan';
            certificateTypeModal.showModal();
            codeInput.focus();
        });
    });

    if (certificateTypeModal.hasAttribute('data-open-on-load')) {
        certificateTypeModal.showModal();
        if (nameInput instanceof HTMLInputElement && nameCharacterCount instanceof HTMLElement) {
            nameCharacterCount.textContent = String(nameInput.value.length);
        }
        if (codeInput instanceof HTMLInputElement && codeHint instanceof HTMLElement && codeInput.readOnly) {
            codeHint.textContent = 'Kode tidak dapat diubah karena jenis sertifikat ini sudah digunakan.';
        }
        certificateTypeModal.querySelector('input:not([type="hidden"]):not([type="radio"])')?.focus();
    }

    if (nameInput instanceof HTMLInputElement && nameCharacterCount instanceof HTMLElement) {
        const updateNameCharacterCount = () => {
            nameCharacterCount.textContent = String(nameInput.value.length);
        };
        nameInput.addEventListener('input', updateNameCharacterCount);
        updateNameCharacterCount();
    }

    if (
        activeStatusInput instanceof HTMLInputElement
        && statusPicker instanceof HTMLElement
        && statusTrigger instanceof HTMLButtonElement
        && statusMenu instanceof HTMLElement
        && statusValue instanceof HTMLElement
    ) {
        statusTrigger.addEventListener('click', () => {
            const isExpanded = statusTrigger.getAttribute('aria-expanded') === 'true';
            statusMenu.hidden = isExpanded;
            statusTrigger.setAttribute('aria-expanded', String(!isExpanded));
        });

        statusMenu.querySelectorAll('[data-status-option]').forEach((option) => {
            if (!(option instanceof HTMLButtonElement)) {
                return;
            }

            option.addEventListener('click', () => {
                const value = option.dataset.statusOption;
                if (value !== '1' && value !== '0') {
                    return;
                }

                activeStatusInput.value = value;
                statusValue.textContent = value === '1' ? 'Aktif' : 'Nonaktif';
                statusMenu.querySelectorAll('[data-status-option]').forEach((item) => {
                    item.setAttribute('aria-selected', String(item === option));
                });
                statusMenu.hidden = true;
                statusTrigger.setAttribute('aria-expanded', 'false');
                statusTrigger.focus();
            });
        });

        document.addEventListener('click', (event) => {
            if (event.target instanceof Node && !statusPicker.contains(event.target)) {
                statusMenu.hidden = true;
                statusTrigger.setAttribute('aria-expanded', 'false');
            }
        });

        statusPicker.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                statusMenu.hidden = true;
                statusTrigger.setAttribute('aria-expanded', 'false');
                statusTrigger.focus();
            }
        });
    }
}

const certificateTemplatePreview = document.querySelector('[data-template-preview]');
const certificateTemplateForm = document.querySelector('[data-certificate-template-form]');

document.querySelectorAll('[data-template-filter]').forEach((filter) => {
    if (filter instanceof HTMLSelectElement) {
        filter.addEventListener('change', () => {
            if (filter.form instanceof HTMLFormElement) {
                filter.form.requestSubmit();
            }
        });
    }
});

if (certificateTemplateForm instanceof HTMLFormElement) {
    const typeInput = certificateTemplateForm.querySelector('[data-template-type]');
    const nameInput = certificateTemplateForm.querySelector('[data-template-name]');
    const activeInput = certificateTemplateForm.querySelector('[data-template-active]');
    const fileInput = certificateTemplateForm.querySelector('[data-template-file-input]');
    const fileName = certificateTemplateForm.querySelector('[data-template-file-name]');
    const previewImage = certificateTemplateForm.querySelector('[data-template-preview-image]');
    const previewPlaceholder = certificateTemplateForm.querySelector('[data-template-preview-placeholder]');
    const previewButton = certificateTemplateForm.querySelector('[data-open-template-form-preview]');
    const clientError = certificateTemplateForm.querySelector('[data-template-client-error]');
    const nameCount = certificateTemplateForm.querySelector('[data-template-name-count]');
    const previewDialog = document.querySelector('[data-template-form-preview]');
    const previewCanvas = previewDialog?.querySelector('[data-template-preview-canvas]');
    let previewObjectUrl = null;
    let fileSelectionId = 0;
    const positionCanvas = certificateTemplateForm.querySelector('[data-template-position-canvas]');
    const positionBackground = certificateTemplateForm.querySelector('[data-template-position-background]');
    const resetPositionButton = certificateTemplateForm.querySelector('[data-reset-template-position]');

    const positionDefaults = {
        judul: { x: 50, y: 17, size: 30 },
        diberikan: { x: 50, y: 31, size: 13 },
        nama: { x: 50, y: 40, size: 25 },
        jabatan_direktur: { x: 50, y: 79, size: 11 },
        direktur: { x: 50, y: 84, size: 11 },
        identitas: { x: 50, y: 47, size: 11 },
        nomor: { x: 22, y: 86, size: 11 },
        deskripsi: { x: 50, y: 58, size: 15 },
        tanggal: { x: 50, y: 76, size: 13 },
        qr: { x: 82, y: 86, size: 12 },
    };
    const getPositionDefaults = () => ({
        ...positionDefaults,
        qr: typeInput instanceof HTMLSelectElement
            && typeInput.selectedOptions[0]?.dataset.courseTemplate === 'true'
            ? { x: 25, y: 77, size: 9 }
            : positionDefaults.qr,
    });
    let previousQrDefaults = getPositionDefaults().qr;
    typeInput?.addEventListener('change', () => {
        const nextQrDefaults = getPositionDefaults().qr;
        const qrInputs = ['x', 'y', 'size'].map((property) => (
            certificateTemplateForm.querySelector(`[data-position-${property}="qr"]`)
        ));
        const qrWasAtDefault = qrInputs.every((input, index) => (
            input instanceof HTMLInputElement
            && Number(input.value.replace(',', '.')) === previousQrDefaults[['x', 'y', 'size'][index]]
        ));

        if (qrWasAtDefault) {
            qrInputs.forEach((input, index) => {
                if (input instanceof HTMLInputElement) {
                    input.value = String(nextQrDefaults[['x', 'y', 'size'][index]]);
                }
            });
            updatePositionItem('qr');
        }
        previousQrDefaults = nextQrDefaults;
    });

    const updatePositionItem = (key) => {
        const item = certificateTemplateForm.querySelector(`[data-position-item="${key}"]`);
        const xInput = certificateTemplateForm.querySelector(`[data-position-x="${key}"]`);
        const yInput = certificateTemplateForm.querySelector(`[data-position-y="${key}"]`);
        const sizeInput = certificateTemplateForm.querySelector(`[data-position-size="${key}"]`);
        const visibilityInput = certificateTemplateForm.querySelector(`[data-position-visible="${key}"]`);

        if (!(item instanceof HTMLElement) || !(xInput instanceof HTMLInputElement) || !(yInput instanceof HTMLInputElement) || !(sizeInput instanceof HTMLInputElement)) {
            return;
        }

        const isVisible = !(visibilityInput instanceof HTMLInputElement) || visibilityInput.checked;
        const card = certificateTemplateForm.querySelector(`[data-position-card="${key}"]`);
        const canvasWidth = positionCanvas instanceof HTMLElement
            ? positionCanvas.getBoundingClientRect().width
            : 841.89;
        const fontScale = canvasWidth / 841.89;
        const parseValue = (input, fallback) => {
            const value = Number(input.value.trim().replace(',', '.'));
            return Number.isFinite(value) ? value : fallback;
        };

        item.hidden = !isVisible;
        [xInput, yInput, sizeInput].forEach((input) => {
            input.disabled = !isVisible;
        });
        if (card instanceof HTMLElement) {
            card.classList.toggle('is-hidden', !isVisible);
        }
        item.style.left = `${Math.min(100, Math.max(0, parseValue(xInput, 0)))}%`;
        item.style.top = `${Math.min(100, Math.max(0, parseValue(yInput, 0)))}%`;

        if (key === 'qr' || key === 'foto') {
            const maxSize = key === 'foto' ? 20 : 40;
            item.style.width = `${Math.min(maxSize, Math.max(5, parseValue(sizeInput, 12)))}%`;
            item.style.height = 'auto';
            item.style.aspectRatio = key === 'foto' ? '3 / 4' : '1';
            item.style.fontSize = `${10 * fontScale}px`;
        } else {
            const size = Math.min(
                key === 'nama' || key === 'judul' ? 60 : 40,
                Math.max(6, parseValue(sizeInput, 12)),
            );
            item.style.fontSize = `${size * fontScale}px`;
        }
    };

    certificateTemplateForm.querySelectorAll('[data-position-item]').forEach((item) => {
        if (!(item instanceof HTMLElement)) {
            return;
        }

        const key = item.dataset.positionKey;
        if (!key) {
            return;
        }
        updatePositionItem(key);

        item.addEventListener('pointerdown', (event) => {
            if (!(positionCanvas instanceof HTMLElement)) {
                return;
            }

            event.preventDefault();
            item.setPointerCapture(event.pointerId);

            const moveItem = (pointerEvent) => {
                const rect = positionCanvas.getBoundingClientRect();
                const x = ((pointerEvent.clientX - rect.left) / rect.width) * 100;
                const y = ((pointerEvent.clientY - rect.top) / rect.height) * 100;
                const xInput = certificateTemplateForm.querySelector(`[data-position-x="${key}"]`);
                const yInput = certificateTemplateForm.querySelector(`[data-position-y="${key}"]`);

                if (xInput instanceof HTMLInputElement) {
                    xInput.value = Math.round(Math.min(100, Math.max(0, x)) * 10) / 10;
                }
                if (yInput instanceof HTMLInputElement) {
                    yInput.value = Math.round(Math.min(100, Math.max(0, y)) * 10) / 10;
                }
                updatePositionItem(key);
            };

            const stopMoving = () => {
                item.removeEventListener('pointermove', moveItem);
                item.removeEventListener('pointerup', stopMoving);
                item.removeEventListener('pointercancel', stopMoving);
            };

            item.addEventListener('pointermove', moveItem);
            item.addEventListener('pointerup', stopMoving);
            item.addEventListener('pointercancel', stopMoving);
        });
    });

    certificateTemplateForm.querySelectorAll('[data-position-x], [data-position-y], [data-position-size]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        input.addEventListener('input', () => {
            const key = input.dataset.positionX
                ?? input.dataset.positionY
                ?? input.dataset.positionSize;
            if (key) {
                updatePositionItem(key);
            }
        });
    });

    certificateTemplateForm.querySelectorAll('[data-position-visible]').forEach((input) => {
        if (!(input instanceof HTMLInputElement)) {
            return;
        }

        input.addEventListener('change', () => {
            const key = input.dataset.positionVisible;
            if (key) {
                updatePositionItem(key);
            }
        });
    });

    resetPositionButton?.addEventListener('click', () => {
        Object.entries(getPositionDefaults()).forEach(([key, position]) => {
            ['x', 'y', 'size'].forEach((property) => {
                const input = certificateTemplateForm.querySelector(`[data-position-${property}="${key}"]`);
                if (input instanceof HTMLInputElement) {
                    input.value = String(position[property]);
                }
            });
            const visibilityInput = certificateTemplateForm.querySelector(`[data-position-visible="${key}"]`);
            if (visibilityInput instanceof HTMLInputElement) {
                visibilityInput.checked = true;
            }
            updatePositionItem(key);
        });
    });
    window.addEventListener('resize', () => {
        Object.keys(positionDefaults).forEach(updatePositionItem);
    });
    const initialFileName = fileName instanceof HTMLElement ? fileName.textContent.trim() : '';
    const initialPreviewSrc = previewImage instanceof HTMLImageElement
        ? previewImage.getAttribute('src') ?? ''
        : '';
    const hasInitialPreview = previewImage instanceof HTMLImageElement
        && !previewImage.hidden
        && initialPreviewSrc !== '';

    if (nameInput instanceof HTMLInputElement && nameCount instanceof HTMLElement) {
        const updateNameCount = () => {
            nameCount.textContent = String(nameInput.value.length);
        };
        nameInput.addEventListener('input', updateNameCount);
        updateNameCount();
    }

    if (
        fileInput instanceof HTMLInputElement
        && fileName instanceof HTMLElement
        && previewImage instanceof HTMLImageElement
        && previewPlaceholder instanceof HTMLElement
        && previewButton instanceof HTMLButtonElement
        && clientError instanceof HTMLElement
    ) {
        const clearPreviewObjectUrl = () => {
            if (previewObjectUrl) {
                URL.revokeObjectURL(previewObjectUrl);
                previewObjectUrl = null;
            }
        };
        const restoreInitialPreview = () => {
            fileName.textContent = initialFileName;
            if (initialPreviewSrc) {
                previewImage.src = initialPreviewSrc;
                if (positionBackground instanceof HTMLImageElement) {
                    positionBackground.src = initialPreviewSrc;
                    positionBackground.hidden = false;
                }
            } else {
                previewImage.removeAttribute('src');
                if (positionBackground instanceof HTMLImageElement) {
                    positionBackground.removeAttribute('src');
                    positionBackground.hidden = true;
                }
            }
            previewImage.hidden = !hasInitialPreview;
            previewPlaceholder.hidden = hasInitialPreview;
            previewButton.disabled = !hasInitialPreview;
        };
        const rejectFile = (message) => {
            clearPreviewObjectUrl();
            fileInput.value = '';
            restoreInitialPreview();
            clientError.textContent = message;
            clientError.hidden = false;
        };

        fileInput.addEventListener('change', () => {
            const selectionId = ++fileSelectionId;
            const file = fileInput.files?.[0];
            clientError.hidden = true;
            clientError.textContent = '';
            clearPreviewObjectUrl();

            if (!file) {
                restoreInitialPreview();
                return;
            }

            if (file.size > 5 * 1024 * 1024) {
                rejectFile('Ukuran gambar melebihi batas 5 MB. Pilih file yang lebih kecil.');
                return;
            }

            const objectUrl = URL.createObjectURL(file);
            previewObjectUrl = objectUrl;
            const image = new Image();
            image.addEventListener('load', () => {
                if (selectionId !== fileSelectionId || fileInput.files?.[0] !== file) {
                    return;
                }

                if (image.naturalWidth < 1403 || image.naturalHeight < 992 || image.naturalWidth <= image.naturalHeight) {
                    rejectFile('Ukuran atau orientasi gambar tidak sesuai. Gunakan gambar lanskap minimal 1403 × 992 piksel.');
                    return;
                }

                previewImage.src = objectUrl;
                if (positionBackground instanceof HTMLImageElement) {
                    positionBackground.src = objectUrl;
                    positionBackground.hidden = false;
                }
                previewImage.hidden = false;
                previewPlaceholder.hidden = true;
                previewButton.disabled = false;
                fileName.textContent = file.name;
            });
            image.addEventListener('error', () => {
                if (selectionId !== fileSelectionId || fileInput.files?.[0] !== file) {
                    return;
                }

                rejectFile('Gambar tidak dapat dibaca. Pilih file PNG atau JPG yang valid.');
            });
            image.src = objectUrl;
        });
    }

    if (
        certificateTemplateForm instanceof HTMLFormElement
        && typeInput instanceof HTMLSelectElement
        && nameInput instanceof HTMLInputElement
        && activeInput instanceof HTMLSelectElement
    ) {
        certificateTemplateForm.addEventListener('submit', (event) => {
            if (clientError instanceof HTMLElement && !clientError.hidden) {
                event.preventDefault();
                fileInput?.focus();
                return;
            }

            if (confirmedTemplateSwitchForm === certificateTemplateForm) {
                confirmedTemplateSwitchForm = null;
                delete certificateTemplateForm.dataset.confirmSwitch;
                return;
            }

            if (certificateTemplateForm.dataset.templateActiveInitial === 'true' && activeInput.value === '0') {
                event.preventDefault();
                certificateTemplateForm.dataset.confirm = 'Nonaktifkan template?';
                certificateTemplateForm.dataset.confirmStyle = 'template';
                certificateTemplateForm.dataset.confirmSwitch = 'true';
                certificateTemplateForm.dataset.confirmStep = '1. Nonaktifkan';
                certificateTemplateForm.dataset.confirmIcon = 'pause';
                certificateTemplateForm.dataset.confirmTitle = `Nonaktifkan "${nameInput.value}"?`;
                certificateTemplateForm.dataset.confirmMessage = 'Jenis sertifikat ini tidak dapat menerbitkan sertifikat baru sampai memiliki template aktif. Sertifikat yang sudah terbit tidak berubah.';
                certificateTemplateForm.dataset.confirmLabel = 'Nonaktifkan';
                certificateTemplateForm.dataset.confirmTone = 'warning';
                showDeleteConfirmation(certificateTemplateForm);
                return;
            }

            if (activeInput.value !== '1') {
                return;
            }

            const selectedType = typeInput.selectedOptions[0];
            const typeId = typeInput.value;
            if (!selectedType || !typeId) {
                return;
            }

            const currentTemplateId = certificateTemplateForm.dataset.templateId ?? '';
            const activeTemplate = document.querySelector(
                `[data-active-template][data-template-type-id="${CSS.escape(typeId)}"]:not([data-template-id="${CSS.escape(currentTemplateId)}"])`,
            );
            if (!(activeTemplate instanceof HTMLElement)) {
                return;
            }

            event.preventDefault();
            const typeName = selectedType.textContent?.trim().replace(/\s+\(Nonaktif\)$/, '') ?? 'jenis sertifikat';
            certificateTemplateForm.dataset.confirm = 'Ganti template aktif?';
            certificateTemplateForm.dataset.confirmStyle = 'template';
            certificateTemplateForm.dataset.confirmSwitch = 'true';
            certificateTemplateForm.dataset.confirmStep = '3. Ganti template aktif';
            certificateTemplateForm.dataset.confirmIcon = 'switch';
            certificateTemplateForm.dataset.confirmTitle = `Ganti template aktif untuk ${typeName}?`;
            certificateTemplateForm.dataset.confirmMessage = `Menonaktifkan ${activeTemplate.dataset.templateName ?? 'template sebelumnya'}, aktifkan ${nameInput.value || 'template baru'}. Sertifikat yang sudah terbit tidak berubah.`;
            certificateTemplateForm.dataset.confirmLabel = 'Ganti Template';
            certificateTemplateForm.dataset.confirmTone = 'switch';
            showDeleteConfirmation(certificateTemplateForm);
        });
    }

    if (
        previewButton instanceof HTMLButtonElement
        && previewDialog instanceof HTMLDialogElement
        && previewCanvas instanceof HTMLElement
        && previewImage instanceof HTMLImageElement
    ) {
        previewButton.addEventListener('click', () => {
            previewCanvas.style.setProperty('--template-preview-background', `url("${previewImage.src}")`);
            previewDialog.showModal();
            const previewScale = previewCanvas.getBoundingClientRect().width / 841.89;

            const previewMap = {
                judul: previewCanvas.querySelector('.preview-sample-title'),
                diberikan: previewCanvas.querySelector('.preview-sample-given'),
                nama: previewCanvas.querySelector('.preview-sample-recipient'),
                jabatan_direktur: previewCanvas.querySelector('.preview-sample-director-title'),
                direktur: previewCanvas.querySelector('.preview-sample-director'),
                identitas: previewCanvas.querySelector('.preview-sample-identity'),
                nomor: previewCanvas.querySelector('.preview-sample-number'),
                deskripsi: previewCanvas.querySelector('.preview-sample-description'),
                tanggal: previewCanvas.querySelector('.preview-sample-date'),
                qr: previewCanvas.querySelector('.preview-sample-qr'),
                foto: previewCanvas.querySelector('.preview-sample-photo'),
            };

            Object.entries(previewMap).forEach(([key, element]) => {
                if (!(element instanceof HTMLElement)) {
                    return;
                }

                const xInput = certificateTemplateForm.querySelector(`[data-position-x="${key}"]`);
                const yInput = certificateTemplateForm.querySelector(`[data-position-y="${key}"]`);
                const sizeInput = certificateTemplateForm.querySelector(`[data-position-size="${key}"]`);
                const visibilityInput = certificateTemplateForm.querySelector(`[data-position-visible="${key}"]`);
                const parseValue = (input, fallback) => {
                    const value = Number(input.value.trim().replace(',', '.'));
                    return Number.isFinite(value) ? value : fallback;
                };
                const x = xInput instanceof HTMLInputElement ? parseValue(xInput, 50) : 50;
                const y = yInput instanceof HTMLInputElement ? parseValue(yInput, 50) : 50;
                const size = sizeInput instanceof HTMLInputElement ? parseValue(sizeInput, 12) : 12;

                element.hidden = visibilityInput instanceof HTMLInputElement && !visibilityInput.checked;
                element.style.left = `${x}%`;
                element.style.top = `${y}%`;

                if (key === 'qr' || key === 'foto') {
                    element.style.width = `${size}%`;
                    element.style.height = 'auto';
                    element.style.aspectRatio = key === 'foto' ? '3 / 4' : '1';
                    element.style.fontSize = `${10 * previewScale}px`;
                } else {
                    element.style.fontSize = `${size * previewScale}px`;
                }
            });
        });

        previewDialog.querySelector('[data-close-template-form-preview]')?.addEventListener('click', () => {
            previewDialog.close();
        });
    }
}

document.querySelectorAll('[data-template-toggle]').forEach((form) => {
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    form.addEventListener('submit', (event) => {
        if (form.dataset.templateActive !== 'false') {
            return;
        }

        if (confirmedTemplateSwitchForm === form) {
            confirmedTemplateSwitchForm = null;
            delete form.dataset.confirmSwitch;
            return;
        }

        const typeId = form.dataset.templateTypeId;
        if (!typeId) {
            return;
        }

        const activeTemplate = document.querySelector(
            `[data-active-template][data-template-type-id="${CSS.escape(typeId)}"]:not([data-template-id="${CSS.escape(form.dataset.templateId ?? '')}"])`,
        );
        if (!(activeTemplate instanceof HTMLElement)) {
            return;
        }

        event.preventDefault();
        form.dataset.confirm = 'Ganti template aktif?';
        form.dataset.confirmStyle = 'template';
        form.dataset.confirmSwitch = 'true';
        form.dataset.confirmStep = '3. Ganti template aktif';
        form.dataset.confirmIcon = 'switch';
        form.dataset.confirmTitle = `Ganti template aktif untuk ${form.dataset.templateTypeName ?? 'jenis sertifikat'}?`;
        form.dataset.confirmMessage = `Menonaktifkan ${activeTemplate.dataset.templateName ?? 'template sebelumnya'}, aktifkan ${form.dataset.templateName ?? 'template ini'}. Sertifikat yang sudah terbit tidak berubah.`;
        form.dataset.confirmLabel = 'Ganti Template';
        form.dataset.confirmTone = 'switch';
        showDeleteConfirmation(form);
    });
});

if (certificateTemplatePreview instanceof HTMLDialogElement) {
    const previewTitle = certificateTemplatePreview.querySelector('[data-preview-title]');
    const previewImage = certificateTemplatePreview.querySelector('[data-preview-image]');
    const previewPdf = certificateTemplatePreview.querySelector('[data-preview-pdf]');

    document.querySelectorAll('[data-open-template-preview]').forEach((button) => {
        button.addEventListener('click', () => {
            if (
                !(button instanceof HTMLButtonElement)
                || !(previewTitle instanceof HTMLHeadingElement)
                || !(previewImage instanceof HTMLImageElement)
                || !(previewPdf instanceof HTMLIFrameElement)
            ) {
                return;
            }

            const url = button.dataset.previewUrl;
            if (!url) {
                return;
            }

            previewTitle.textContent = button.dataset.previewName ?? 'Pratinjau Template';
            const isPdf = button.dataset.previewType === 'pdf';
            previewImage.hidden = isPdf;
            previewPdf.hidden = !isPdf;
            if (isPdf) {
                previewPdf.src = url;
                previewImage.removeAttribute('src');
            } else {
                previewImage.src = url;
                previewImage.alt = `Desain ${previewTitle.textContent}`;
                previewPdf.removeAttribute('src');
            }
            certificateTemplatePreview.showModal();
        });
    });

    certificateTemplatePreview.querySelector('[data-close-template-preview]')?.addEventListener('click', () => {
        certificateTemplatePreview.close();
    });
}

const certificateIssuanceForm = document.querySelector('[data-certificate-issuance-form]');

document.querySelectorAll('[data-copy-certificate-number]').forEach((button) => {
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    button.addEventListener('click', () => {
        const number = button.dataset.copyCertificateNumber;
        if (!number || !navigator.clipboard?.writeText) {
            window.alert('Penyalinan otomatis tidak tersedia. Silakan salin nomor sertifikat secara manual.');
            return;
        }

        navigator.clipboard.writeText(number)
            .then(() => {
                button.textContent = 'Tersalin';
                window.setTimeout(() => {
                    button.textContent = 'Salin nomor';
                }, 1800);
            })
            .catch(() => {
                window.alert('Nomor sertifikat gagal disalin. Silakan salin nomor secara manual.');
            });
    });
});

document.querySelectorAll('[data-certificate-archive-filter]').forEach((filter) => {
    if (filter instanceof HTMLSelectElement) {
        filter.addEventListener('change', () => {
            if (filter.form instanceof HTMLFormElement) {
                filter.form.requestSubmit();
            }
        });
    }
});

if (certificateIssuanceForm instanceof HTMLFormElement) {
    const issuanceConfirmation = document.querySelector('[data-certificate-issuance-confirmation]');
    const confirmParticipant = issuanceConfirmation?.querySelector('[data-issuance-confirm-participant]');
    const confirmType = issuanceConfirmation?.querySelector('[data-issuance-confirm-type]');
    const confirmPeriod = issuanceConfirmation?.querySelector('[data-issuance-confirm-period]');
    const confirmTemplate = issuanceConfirmation?.querySelector('[data-issuance-confirm-template]');
    const confirmNumber = issuanceConfirmation?.querySelector('[data-issuance-confirm-number]');
    const confirmCancel = issuanceConfirmation?.querySelector('[data-issuance-confirm-cancel]');
    const confirmSubmit = issuanceConfirmation?.querySelector('[data-issuance-confirm-submit]');
    let confirmedIssuance = false;

    if (
        issuanceConfirmation instanceof HTMLDialogElement
        && confirmParticipant instanceof HTMLElement
        && confirmType instanceof HTMLElement
        && confirmPeriod instanceof HTMLElement
        && confirmTemplate instanceof HTMLElement
        && confirmNumber instanceof HTMLElement
        && confirmCancel instanceof HTMLButtonElement
        && confirmSubmit instanceof HTMLButtonElement
    ) {
        const getTemplateName = () => {
            const option = certificateIssuanceForm.querySelector('[data-issuance-type]')?.selectedOptions[0];
            return option instanceof HTMLOptionElement ? option.dataset.templateName ?? '' : '';
        };

        certificateIssuanceForm.addEventListener('submit', (event) => {
            if (confirmedIssuance) {
                confirmedIssuance = false;
                return;
            }

            event.preventDefault();
            const startDate = certificateIssuanceForm.querySelector('[data-issuance-start]');
            const endDate = certificateIssuanceForm.querySelector('[data-issuance-end]');
            const period = startDate instanceof HTMLInputElement && endDate instanceof HTMLInputElement
                ? [startDate.value, endDate.value].filter(Boolean).map(formatIssuanceDate).join(' - ')
                : '';
            const selectedParticipants = certificateIssuanceForm.querySelectorAll('[data-issuance-participant-row] input:checked');
            const participantNames = Array.from(selectedParticipants, (checkbox) => checkbox.dataset.participantName);
            const numberInput = certificateIssuanceForm.querySelector('[data-issuance-number]');
            const issueDateInput = certificateIssuanceForm.querySelector('[data-issuance-date]');
            const issueYear = issueDateInput instanceof HTMLInputElement
                ? issueDateInput.value.slice(0, 4)
                : '';
            const numbers = numberInput instanceof HTMLInputElement
                ? getCertificateNumberSeries(numberInput.value.trim(), participantNames.length, issueYear)
                : null;

            confirmParticipant.textContent = participantNames.length
                ? `${participantNames.length} peserta: ${participantNames.join(', ')}`
                : '-';
            const selectedType = certificateIssuanceForm.querySelector('[data-issuance-type]');
            confirmType.textContent = selectedType instanceof HTMLSelectElement
                ? selectedType.selectedOptions[0]?.textContent?.trim() ?? '-'
                : '-';
            confirmPeriod.textContent = period || '-';
            confirmTemplate.textContent = getTemplateName() || '-';
            confirmNumber.textContent = numbers === null
                ? 'Periksa format nomor awal'
                : numbers.length > 1
                    ? `${numbers[0]} s.d. ${numbers[numbers.length - 1]} (${numbers.length} nomor)`
                    : numbers[0] ?? '-';
            issuanceConfirmation.showModal();
            confirmCancel.focus();
        });

        confirmCancel.addEventListener('click', () => issuanceConfirmation.close());
        confirmSubmit.addEventListener('click', () => {
            if (!certificateIssuanceForm.reportValidity()) {
                issuanceConfirmation.close();
                return;
            }

            confirmedIssuance = true;
            issuanceConfirmation.close();
            certificateIssuanceForm.requestSubmit();
        });
        issuanceConfirmation.addEventListener('click', (event) => {
            if (event.target === issuanceConfirmation) {
                issuanceConfirmation.close();
            }
        });
        issuanceConfirmation.addEventListener('cancel', () => {
            confirmedIssuance = false;
        });
    }

    const participantsList = certificateIssuanceForm.querySelector('[data-issuance-participants]');
    const participantHint = certificateIssuanceForm.querySelector('[data-issuance-participant-hint]');
    const participantSearchContainer = certificateIssuanceForm.querySelector('[data-issuance-participant-search-container]');
    const participantSearch = certificateIssuanceForm.querySelector('[data-issuance-participant-search]');
    const clearParticipantSearch = certificateIssuanceForm.querySelector('[data-clear-issuance-participant-search]');
    const participantSuggestions = certificateIssuanceForm.querySelector('[data-issuance-participant-suggestions]');
    const participantsEmpty = certificateIssuanceForm.querySelector('[data-issuance-participants-empty]');
    const participantSearchEmpty = certificateIssuanceForm.querySelector('[data-issuance-search-empty]');
    const selectAllParticipants = certificateIssuanceForm.querySelector('[data-issuance-select-all]');
    const selectAllParticipantsRow = certificateIssuanceForm.querySelector('[data-issuance-select-all-row]');
    const typeSelect = certificateIssuanceForm.querySelector('[data-issuance-type]');
    const skillinProgramFilterContainer = certificateIssuanceForm.querySelector('[data-skillin-program-filter-container]');
    const skillinProgramFilter = certificateIssuanceForm.querySelector('[data-skillin-program-filter]');
    const templateId = certificateIssuanceForm.querySelector('[data-issuance-template-id]');
    const templateUsed = certificateIssuanceForm.querySelector('[data-issuance-template-used]');
    const templateBadge = certificateIssuanceForm.querySelector('[data-issuance-template-badge]');
    const certificatePreview = certificateIssuanceForm.querySelector('[data-issuance-certificate]');
    const namePreview = certificateIssuanceForm.querySelector('[data-preview-participant]');
    const participantDetailsPreview = certificateIssuanceForm.querySelector('[data-preview-participant-details]');
    const scoreContainer = certificateIssuanceForm.querySelector('[data-preview-score-container]');
    const typePreview = certificateIssuanceForm.querySelector('[data-preview-type]');
    const periodPreview = certificateIssuanceForm.querySelector('[data-preview-period]');
    const durationPreview = certificateIssuanceForm.querySelector('[data-preview-duration]');
    const scorePreview = certificateIssuanceForm.querySelector('[data-preview-score]');
    const dateStart = certificateIssuanceForm.querySelector('[data-issuance-start]');
    const dateEnd = certificateIssuanceForm.querySelector('[data-issuance-end]');
    const issuanceDate = certificateIssuanceForm.querySelector('[data-issuance-date]');
    const descriptionInput = certificateIssuanceForm.querySelector('[data-issuance-description]');
    const descriptionLabel = certificateIssuanceForm.querySelector('[data-issuance-description-label]');
    const descriptionPreview = certificateIssuanceForm.querySelector('[data-preview-description]');
    const supportPreview = certificateIssuanceForm.querySelector('[data-preview-support]');
    const certificateNumberInput = certificateIssuanceForm.querySelector('[data-issuance-number]');
    const certificateNumberLabel = certificateIssuanceForm.querySelector('[data-issuance-number-label]');
    const certificateNumberHint = certificateIssuanceForm.querySelector('[data-issuance-number-hint]');
    const certificateNumberPreview = certificateIssuanceForm.querySelector('[data-issuance-number-preview]');
    const certificateNumberSummary = certificateIssuanceForm.querySelector('[data-issuance-number-summary]');
    const certificateNumberList = certificateIssuanceForm.querySelector('[data-issuance-number-list]');
    const certificateNumberItems = certificateIssuanceForm.querySelector('[data-issuance-number-items]');
    const certificateNumberOnPreview = certificateIssuanceForm.querySelector('.issuance-preview-number');
    const issuancePositionDefaults = {
        judul: { x: 50, y: 17, size: 30 },
        diberikan: { x: 50, y: 31, size: 13 },
        nama: { x: 50, y: 40, size: 25 },
        identitas: { x: 50, y: 47, size: 11 },
        nomor: { x: 22, y: 86, size: 11 },
        deskripsi: { x: 50, y: 58, size: 15 },
        tanggal: { x: 50, y: 76, size: 13 },
        qr: { x: 82, y: 86, size: 12 },
        foto: { x: 75, y: 77, size: 8.55 },
    };
    const issuancePositionWidths = {
        judul: (90 / 297) * 100,
        diberikan: (50 / 297) * 100,
        nama: (160 / 297) * 100,
        identitas: (180 / 297) * 100,
        nomor: (80 / 297) * 100,
        deskripsi: (180 / 297) * 100,
        tanggal: (180 / 297) * 100,
    };
    const getCertificateNumberSeries = (startingNumber, count, issueYear = '') => {
        if (!startingNumber || count < 1) {
            return [];
        }
        const normalizedYear = /^\d{4}$/.test(issueYear) ? issueYear : '';
        const normalizedNumber = normalizedYear
            ? startingNumber.replace(/(?<!\d)(?:19|20)\d{2}(?!\d)/g, normalizedYear)
            : startingNumber;
        if (count === 1) {
            return [normalizedNumber];
        }

        const matches = Array.from(normalizedNumber.matchAll(/\d+/g));
        const sequenceMatch = matches.find((match) => {
            const suffix = match[0];
            return !/^(?:19|20)\d{2}$/.test(suffix);
        });
        if (!sequenceMatch) {
            return null;
        }

        const suffix = sequenceMatch[0];
        const suffixOffset = sequenceMatch.index;
        const incrementNumber = (increment) => {
            const start = Number.parseInt(suffix.replace(/^0+/, '') || '0', 10);
            return `${start + increment}`.padStart(suffix.length, '0');
        };

        return Array.from(
            { length: count },
            (_, index) => `${normalizedNumber.slice(0, suffixOffset)}${incrementNumber(index)}${normalizedNumber.slice(suffixOffset + suffix.length)}`,
        );
    };
    const updateCertificateNumberPreview = () => {
        if (
            !(certificateNumberInput instanceof HTMLInputElement)
            || !(certificateNumberPreview instanceof HTMLElement)
            || !(certificateNumberSummary instanceof HTMLElement)
            || !(certificateNumberList instanceof HTMLDetailsElement)
            || !(certificateNumberItems instanceof HTMLOListElement)
        ) {
            return;
        }

        const selectedParticipants = Array.from(
            certificateIssuanceForm.querySelectorAll('[data-issuance-participant-row] input:checked'),
        );
        const count = selectedParticipants.length;
        const startingNumber = certificateNumberInput.value.trim();
        const issueYear = issuanceDate instanceof HTMLInputElement
            ? issuanceDate.value.slice(0, 4)
            : '';
        const numbers = getCertificateNumberSeries(startingNumber, count, issueYear);
        const requiresSequenceSuffix = count > 1 && Boolean(startingNumber);
        certificateNumberInput.setCustomValidity(
            requiresSequenceSuffix && numbers === null
                ? 'Untuk beberapa peserta, nomor awal harus diakhiri angka.'
                : '',
        );

        if (certificateNumberLabel instanceof HTMLElement) {
            certificateNumberLabel.textContent = count > 1 ? 'Nomor awal batch' : 'Nomor sertifikat';
        }
        if (certificateNumberHint instanceof HTMLElement) {
            certificateNumberHint.textContent = count > 1
                ? 'Angka urut akan dinaikkan berurutan; tahun otomatis mengikuti tanggal terbit.'
                : 'Masukkan nomor lengkap yang akan diterbitkan.';
        }

        certificateNumberPreview.hidden = !startingNumber || count === 0;
        certificateNumberItems.replaceChildren();
        certificateNumberList.hidden = count < 2 || numbers === null;
        if (!startingNumber || count === 0) {
            certificateNumberSummary.textContent = '';
            return;
        }
        if (numbers === null) {
            certificateNumberSummary.textContent = 'Untuk batch, nomor awal harus diakhiri angka.';
            return;
        }

        certificateNumberSummary.textContent = count > 1
            ? `${count} nomor: ${numbers[0]} s.d. ${numbers[numbers.length - 1]}`
            : `Nomor sertifikat: ${numbers[0]}`;
        if (count > 1) {
            numbers.forEach((number, index) => {
                const item = document.createElement('li');
                const participantName = selectedParticipants[index] instanceof HTMLInputElement
                    ? selectedParticipants[index].dataset.participantName
                    : '';
                item.textContent = participantName ? `${participantName}: ${number}` : number;
                certificateNumberItems.append(item);
            });
        }
    };
    const formatIssuanceDate = (value) => {
        if (!value) {
            return '';
        }

        const date = new Date(`${value}T00:00:00`);
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }).format(date);
    };

    let activeParticipantSuggestionIndex = -1;
    let selectedParticipantId = null;
    const participantSuggestionButtons = () => (
        participantSuggestions instanceof HTMLElement
            ? Array.from(participantSuggestions.querySelectorAll('[data-issuance-participant-suggestion]'))
                .filter((button) => button instanceof HTMLButtonElement)
            : []
    );
    const hideParticipantSuggestions = () => {
        if (participantSuggestions instanceof HTMLElement) {
            participantSuggestions.hidden = true;
        }
        if (participantSearch instanceof HTMLInputElement) {
            participantSearch.setAttribute('aria-expanded', 'false');
        }
        activeParticipantSuggestionIndex = -1;
        participantSuggestionButtons().forEach((button) => {
            button.setAttribute('aria-selected', 'false');
        });
    };
    const selectParticipantSuggestion = (button) => {
        if (
            !(button instanceof HTMLButtonElement)
            || !(participantSearch instanceof HTMLInputElement)
        ) {
            return;
        }

        selectedParticipantId = button.dataset.participantId ?? null;
        participantSearch.value = button.dataset.participantName ?? '';
        if (clearParticipantSearch instanceof HTMLButtonElement) {
            clearParticipantSearch.hidden = participantSearch.value === '';
        }
        updateParticipants();
        hideParticipantSuggestions();
        participantSearch.focus();
    };
    const renderParticipantSuggestions = (eligibleRows, query) => {
        if (
            !(participantSuggestions instanceof HTMLElement)
            || !(participantSearch instanceof HTMLInputElement)
        ) {
            return;
        }

        participantSuggestions.replaceChildren();
        activeParticipantSuggestionIndex = -1;
        if (query === '') {
            hideParticipantSuggestions();
            return;
        }

        eligibleRows
            .filter((row) => {
                const checkbox = row.querySelector('input[type="checkbox"]');
                if (!(checkbox instanceof HTMLInputElement)) {
                    return false;
                }

                const searchableText = [
                    checkbox.dataset.participantName,
                    checkbox.dataset.participantNis,
                ].filter(Boolean).join(' ').toLocaleLowerCase('id');
                return searchableText.includes(query);
            })
            .slice(0, 7)
            .forEach((row) => {
                const checkbox = row.querySelector('input[type="checkbox"]');
                if (!(checkbox instanceof HTMLInputElement)) {
                    return;
                }

                const button = document.createElement('button');
                button.type = 'button';
                button.setAttribute('role', 'option');
                button.setAttribute('aria-selected', 'false');
                button.dataset.issuanceParticipantSuggestion = '';
                button.dataset.participantId = checkbox.value;
                button.dataset.participantName = checkbox.dataset.participantName ?? '';

                const content = document.createElement('span');
                const name = document.createElement('strong');
                name.textContent = checkbox.dataset.participantName ?? '';
                content.append(name);

                const nis = checkbox.dataset.participantNis ?? '';
                if (nis !== '') {
                    const identifier = document.createElement('small');
                    identifier.textContent = `NIS ${nis}`;
                    content.append(identifier);
                }
                button.append(content);
                participantSuggestions.append(button);
            });

        const hasSuggestions = participantSuggestions.childElementCount > 0;
        participantSuggestions.hidden = !hasSuggestions;
        participantSearch.setAttribute('aria-expanded', String(hasSuggestions));
    };

    const updateParticipants = () => {
        if (!(participantsList instanceof HTMLFieldSetElement) || !(typeSelect instanceof HTMLSelectElement)) {
            return;
        }

        const typeId = typeSelect.value;
        const selectedType = typeSelect.selectedOptions[0];
        const courseParticipantsOnly = selectedType instanceof HTMLOptionElement
            && selectedType.dataset.courseParticipants === 'true';
        const skillinParticipantsOnly = selectedType instanceof HTMLOptionElement
            && selectedType.dataset.typeCode === 'SKILLIN';
        const selectedSkillinProgramId = skillinProgramFilter instanceof HTMLSelectElement
            ? skillinProgramFilter.value
            : '';
        participantsList.disabled = !typeId;
        if (skillinProgramFilterContainer instanceof HTMLElement) {
            skillinProgramFilterContainer.hidden = !skillinParticipantsOnly;
        }
        if (skillinProgramFilter instanceof HTMLSelectElement) {
            skillinProgramFilter.disabled = !skillinParticipantsOnly;
        }
        if (participantHint instanceof HTMLElement) {
            participantHint.hidden = Boolean(typeId);
        }
        if (participantSearchContainer instanceof HTMLElement) {
            participantSearchContainer.hidden = !typeId;
        }
        if (participantSearch instanceof HTMLInputElement) {
            participantSearch.disabled = !typeId;
        }

        let visibleCount = 0;
        let eligibleCount = 0;
        const query = participantSearch instanceof HTMLInputElement
            ? participantSearch.value.trim().toLocaleLowerCase('id')
            : '';
        const eligibleRows = [];
        const rows = Array.from(participantsList.querySelectorAll('[data-issuance-participant-row]'));
        rows.forEach((row) => {
            if (!(row instanceof HTMLElement)) {
                return;
            }

            const checkbox = row.querySelector('input[type="checkbox"]');
            const issuedTypes = (row.dataset.issuedTypes ?? '').split(',').filter(Boolean);
            const isCourseParticipant = row.dataset.courseParticipant === 'true';
            const isSkillinParticipant = row.dataset.skillinParticipant === 'true';
            const skillinProgramIds = (row.dataset.skillinProgramIds ?? '').split(',').filter(Boolean);
            const eligible = Boolean(typeId)
                && (courseParticipantsOnly || !issuedTypes.includes(typeId))
                && (!courseParticipantsOnly || isCourseParticipant)
                && (!skillinParticipantsOnly || (
                    isSkillinParticipant
                    && (!selectedSkillinProgramId || skillinProgramIds.includes(selectedSkillinProgramId))
                ));
            if (!eligible && checkbox instanceof HTMLInputElement) {
                checkbox.checked = false;
                checkbox.required = false;
            }

            if (eligible) {
                eligibleCount += 1;
                eligibleRows.push(row);
                const searchableText = [
                    checkbox instanceof HTMLInputElement ? checkbox.dataset.participantName : '',
                    checkbox instanceof HTMLInputElement ? checkbox.dataset.participantNis : '',
                ].filter(Boolean).join(' ').toLocaleLowerCase('id');
                const matchesSearch = selectedParticipantId
                    ? checkbox instanceof HTMLInputElement && checkbox.value === selectedParticipantId
                    : query === '' || searchableText.includes(query);
                row.hidden = !matchesSearch;
                if (matchesSearch) {
                    visibleCount += 1;
                }
            } else {
                row.hidden = true;
            }
        });

        renderParticipantSuggestions(eligibleRows, query);
        if (clearParticipantSearch instanceof HTMLButtonElement) {
            clearParticipantSearch.hidden = query === '';
        }

        const firstEligibleCheckbox = rows
            .filter((row) => row instanceof HTMLElement && !row.hidden)
            .map((row) => row.querySelector('input[type="checkbox"]'))
            .find((checkbox) => checkbox instanceof HTMLInputElement);
        syncParticipantRequired(firstEligibleCheckbox);
        if (participantsEmpty instanceof HTMLElement) {
            participantsEmpty.hidden = !typeId || eligibleCount > 0;
        }
        if (participantSearchEmpty instanceof HTMLElement) {
            participantSearchEmpty.hidden = !typeId || query === '' || visibleCount > 0 || eligibleCount === 0;
        }
        if (selectAllParticipantsRow instanceof HTMLElement) {
            selectAllParticipantsRow.hidden = !typeId || visibleCount === 0;
        }
        updateParticipantPreview();
    };

    const updateParticipantPreview = () => {
        if (!(namePreview instanceof HTMLElement) || !(participantsList instanceof HTMLFieldSetElement)) {
            return;
        }

        const selectedParticipants = Array.from(
            participantsList.querySelectorAll('input[type="checkbox"]:checked'),
        );
        const checked = selectedParticipants.map((checkbox) => checkbox.dataset.participantName);
        const firstEligibleCheckbox = Array.from(
            participantsList.querySelectorAll('[data-issuance-participant-row]:not([hidden]) input[type="checkbox"]'),
        ).find((checkbox) => checkbox instanceof HTMLInputElement);
        syncParticipantRequired(firstEligibleCheckbox);
        syncSelectAllParticipants();
        namePreview.textContent = checked.length > 1
            ? `${checked.length} peserta dipilih`
            : checked[0] ?? 'Nama Peserta';
        updateCertificateNumberPreview();

        if (participantDetailsPreview instanceof HTMLElement) {
            const participant = selectedParticipants[0];
            const isCourse = typeSelect instanceof HTMLSelectElement
                && typeSelect.selectedOptions[0]?.dataset.courseParticipants === 'true';
            const birthPlace = participant instanceof HTMLInputElement
                ? participant.dataset.participantBirthPlace ?? ''
                : '';
            const birthDate = participant instanceof HTMLInputElement
                ? participant.dataset.participantBirthDate ?? ''
                : '';
            const nis = participant instanceof HTMLInputElement
                ? participant.dataset.participantNis ?? ''
                : '';
            const birthDetails = [birthPlace, birthDate].filter(Boolean).join(', ');
            participantDetailsPreview.textContent = selectedParticipants.length === 1
                ? [
                    birthDetails ? `Tempat, Tgl. Lahir: ${birthDetails}` : '',
                    `Nomor Induk: ${nis || '—'}`,
                ].filter(Boolean).join('  ')
                : '';
            participantDetailsPreview.hidden = !isCourse
                || selectedParticipants.length !== 1
                || participantDetailsPreview.dataset.positionVisible === 'false';
        }
    };

    const syncParticipantRequired = (firstEligibleCheckbox) => {
        if (!(participantsList instanceof HTMLFieldSetElement)) {
            return;
        }

        const hasSelection = Boolean(participantsList.querySelector('input[type="checkbox"]:checked'));
        participantsList.querySelectorAll('input[type="checkbox"]').forEach((checkbox) => {
            if (checkbox instanceof HTMLInputElement) {
                checkbox.required = !hasSelection && checkbox === firstEligibleCheckbox;
            }
        });
    };

    const syncSelectAllParticipants = () => {
        if (
            !(participantsList instanceof HTMLFieldSetElement)
            || !(selectAllParticipants instanceof HTMLInputElement)
        ) {
            return;
        }

        const eligibleCheckboxes = Array.from(
            participantsList.querySelectorAll('[data-issuance-participant-row]:not([hidden]) input[type="checkbox"]'),
        ).filter((checkbox) => checkbox instanceof HTMLInputElement);
        const selectedCount = eligibleCheckboxes.filter((checkbox) => checkbox.checked).length;

        selectAllParticipants.disabled = eligibleCheckboxes.length === 0;
        selectAllParticipants.checked = eligibleCheckboxes.length > 0
            && selectedCount === eligibleCheckboxes.length;
        selectAllParticipants.indeterminate = selectedCount > 0
            && selectedCount < eligibleCheckboxes.length;
    };

    const updateTypeFields = () => {
        if (!(typeSelect instanceof HTMLSelectElement)) {
            return;
        }

        const typeCode = typeSelect.selectedOptions[0]?.dataset.typeCode ?? '';
        certificateIssuanceForm.querySelectorAll('[data-issuance-type-fields]').forEach((fieldset) => {
            if (!(fieldset instanceof HTMLFieldSetElement)) {
                return;
            }

            const active = Boolean(typeCode) && fieldset.dataset.issuanceTypeFields === typeCode;
            fieldset.hidden = !active;
            fieldset.disabled = !active;
        });
    };

    const activeSupportFields = () => {
        const typeCode = typeSelect instanceof HTMLSelectElement
            ? typeSelect.selectedOptions[0]?.dataset.typeCode
            : '';

        return Array.from(certificateIssuanceForm.querySelectorAll('[data-issuance-type-fields]'))
            .find((fieldset) => fieldset instanceof HTMLFieldSetElement
                && fieldset.dataset.issuanceTypeFields === typeCode);
    };

    const syncCourseNameFromLevel = (overwrite = false) => {
        const fields = activeSupportFields();
        const levelInput = fields?.querySelector('[data-support-key="level"]');
        const courseNameInput = fields?.querySelector('[data-support-key="nama_kursus"]');

        if (!(levelInput instanceof HTMLSelectElement) || !(courseNameInput instanceof HTMLInputElement)) {
            return;
        }

        if (!overwrite && courseNameInput.value.trim() !== '') {
            return;
        }

        courseNameInput.value = levelInput.value.trim();
    };

    const updateCourseAssessmentFields = () => {
        const selectedType = typeSelect instanceof HTMLSelectElement
            ? typeSelect.selectedOptions[0]
            : null;
        const isCourseCertificate = selectedType?.dataset.courseParticipants === 'true';
        const levelInput = activeSupportFields()?.querySelector('[data-support-key="level"]');
        const selectedLevel = levelInput instanceof HTMLSelectElement
            ? levelInput.value.trim().replace(/\s+/g, ' ').toLocaleLowerCase()
            : '';
        let hasAssessmentTemplate = false;

        certificateIssuanceForm.querySelectorAll('[data-assessment-level]').forEach((fieldset) => {
            if (!(fieldset instanceof HTMLFieldSetElement)) {
                return;
            }

            const active = isCourseCertificate
                && selectedLevel !== ''
                && fieldset.dataset.assessmentLevel === selectedLevel;
            fieldset.hidden = !active;
            fieldset.disabled = !active;
            hasAssessmentTemplate = hasAssessmentTemplate || active;
        });

        const unmappedNotice = certificateIssuanceForm.querySelector('[data-assessment-unmapped]');
        if (unmappedNotice instanceof HTMLElement) {
            unmappedNotice.hidden = !isCourseCertificate || selectedLevel === '' || hasAssessmentTemplate;
        }

        const trainerNotice = certificateIssuanceForm.querySelector('[data-course-trainer-notice]');
        if (trainerNotice instanceof HTMLElement) {
            trainerNotice.hidden = !isCourseCertificate;
        }
    };

    certificateIssuanceForm.querySelectorAll('[data-assessment-level]').forEach((fieldset) => {
        if (!(fieldset instanceof HTMLFieldSetElement)) {
            return;
        }

        const addButton = fieldset.querySelector('[data-assessment-add]');
        const tableBody = fieldset.querySelector('.certificate-course-assessment-table tbody');
        const rowTemplate = fieldset.querySelector('[data-assessment-custom-row-template]');
        if (
            !(addButton instanceof HTMLButtonElement)
            || !(tableBody instanceof HTMLTableSectionElement)
            || !(rowTemplate instanceof HTMLTemplateElement)
        ) {
            return;
        }

        const updateAddButton = () => {
            addButton.disabled = fieldset.querySelectorAll('[data-assessment-row]').length >= 50;
        };
        const closeMenus = () => {
            fieldset.querySelectorAll('[data-assessment-menu-toggle]').forEach((button) => {
                if (button instanceof HTMLButtonElement) {
                    button.setAttribute('aria-expanded', 'false');
                    button.closest('.certificate-course-assessment-row-actions')
                        ?.querySelector('[data-assessment-menu]')
                        ?.removeAttribute('data-open');
                }
            });
        };

        addButton.addEventListener('click', () => {
            const row = rowTemplate.content.firstElementChild?.cloneNode(true);
            if (!(row instanceof HTMLTableRowElement)) {
                return;
            }

            const indexes = Array.from(fieldset.querySelectorAll('[data-assessment-row-index]'))
                .map((item) => Number.parseInt(item.dataset.assessmentRowIndex ?? '', 10))
                .filter(Number.isInteger);
            const nextIndex = indexes.length > 0 ? Math.max(...indexes) + 1 : 0;
            row.dataset.assessmentRowIndex = String(nextIndex);
            row.querySelectorAll('[name]').forEach((input) => {
                const name = input.getAttribute('name');
                if (name) {
                    input.setAttribute('name', name.replace(/__INDEX__/g, String(nextIndex)));
                }
            });
            tableBody.append(row);
            updateAddButton();
            row.querySelector('input')?.focus();
        });

        fieldset.addEventListener('click', (event) => {
            const target = event.target;
            if (!(target instanceof Element)) {
                return;
            }

            const row = target.closest('[data-assessment-row]');
            if (!(row instanceof HTMLTableRowElement)) {
                return;
            }

            const menuToggle = target.closest('[data-assessment-menu-toggle]');
            if (menuToggle instanceof HTMLButtonElement) {
                const menu = row.querySelector('[data-assessment-menu]');
                const open = menu instanceof HTMLElement && menu.dataset.open !== 'true';
                closeMenus();
                if (menu instanceof HTMLElement && open) {
                    menu.dataset.open = 'true';
                    menuToggle.setAttribute('aria-expanded', 'true');
                }
                return;
            }

            if (target.closest('[data-assessment-edit]')) {
                const labelInput = row.querySelector('[data-assessment-label]');
                const labelDisplay = row.querySelector('[data-assessment-label-display]');
                const saveButton = row.querySelector('[data-assessment-label-save]');
                if (
                    labelInput instanceof HTMLInputElement
                    && labelDisplay instanceof HTMLElement
                    && saveButton instanceof HTMLButtonElement
                ) {
                    closeMenus();
                    labelInput.hidden = false;
                    labelInput.required = true;
                    labelDisplay.hidden = true;
                    saveButton.hidden = false;
                    labelInput.focus();
                    labelInput.select();
                }
                return;
            }

            if (target.closest('[data-assessment-label-save]')) {
                const labelInput = row.querySelector('[data-assessment-label]');
                const labelDisplay = row.querySelector('[data-assessment-label-display]');
                const saveButton = row.querySelector('[data-assessment-label-save]');
                if (
                    labelInput instanceof HTMLInputElement
                    && labelDisplay instanceof HTMLElement
                    && saveButton instanceof HTMLButtonElement
                ) {
                    labelInput.value = labelInput.value.trim();
                    if (!labelInput.reportValidity()) {
                        return;
                    }

                    labelDisplay.textContent = labelInput.value;
                    labelInput.required = false;
                    labelInput.hidden = true;
                    labelDisplay.hidden = false;
                    saveButton.hidden = true;
                }
                return;
            }

            if (target.closest('[data-assessment-delete]')) {
                row.remove();
                closeMenus();
                updateAddButton();
            }
        });

        updateAddButton();
    });

    const updatePreview = () => {
        if (
            !(typeSelect instanceof HTMLSelectElement)
            || !(templateId instanceof HTMLInputElement)
            || !(templateUsed instanceof HTMLElement)
            || !(templateBadge instanceof HTMLElement)
            || !(certificatePreview instanceof HTMLElement)
            || !(typePreview instanceof HTMLElement)
        ) {
            return;
        }

        const option = typeSelect.selectedOptions[0];
        const selectedTemplateId = option?.dataset.templateId ?? '';
        const selectedTemplateName = option?.dataset.templateName ?? '';
        const selectedTypeName = option?.dataset.typeName ?? 'Jenis Sertifikat';
        const templateUrl = option?.dataset.templateUrl ?? '';
        const isCourseCertificate = option?.dataset.courseParticipants === 'true';
        updateCourseAssessmentFields();
        const savedPositions = JSON.parse(option?.dataset.templatePositions ?? '{}');
        updateCertificateNumberPreview();
        const getPositionValue = (value, fallback) => {
            const parsed = Number(value);
            return value !== null && value !== '' && Number.isFinite(parsed) ? parsed : fallback;
        };
        const defaultPositions = {
            ...issuancePositionDefaults,
            qr: isCourseCertificate
                ? { x: 25, y: 77, size: 9 }
                : issuancePositionDefaults.qr,
        };
        templateId.value = selectedTemplateId;
        typePreview.textContent = selectedTypeName;
        templateBadge.textContent = selectedTemplateName || 'Pilih jenis';
        templateUsed.textContent = selectedTemplateName
            ? `Template yang dipakai: ${selectedTemplateName}`
            : 'Pilih jenis sertifikat untuk menentukan template aktif.';
        templateUsed.hidden = !selectedTemplateName;
        certificatePreview.style.backgroundImage = templateUrl
            ? `url("${templateUrl}")`
            : 'none';
        const startingCertificateNumber = certificateNumberInput instanceof HTMLInputElement
            ? certificateNumberInput.value.trim()
            : '';
        const numberSeries = getCertificateNumberSeries(
            startingCertificateNumber,
            participantsList instanceof HTMLFieldSetElement
                ? participantsList.querySelectorAll('[data-issuance-participant-row] input:checked').length
                : 0,
        );
        if (certificateNumberOnPreview instanceof HTMLElement) {
            certificateNumberOnPreview.textContent = numberSeries?.[0]
                ? `Nomor: ${numberSeries[0]}`
                : 'Nomor: isi nomor sertifikat';
        }
        const previewScale = certificatePreview.getBoundingClientRect().width / 841.89;
        certificatePreview.querySelectorAll('[data-preview-position]').forEach((element) => {
            if (!(element instanceof HTMLElement)) {
                return;
            }

            const key = element.dataset.previewPosition;
            const defaults = key ? defaultPositions[key] : null;
            if (!key || !defaults) {
                return;
            }

            const position = savedPositions[key] ?? {};
            const x = getPositionValue(position.x, defaults.x);
            const y = getPositionValue(position.y, defaults.y);
            const size = getPositionValue(position.size, defaults.size);
            element.hidden = position.visible === false
                || (key === 'identitas' && !isCourseCertificate);
            if (key === 'identitas') {
                element.dataset.positionVisible = String(position.visible !== false);
            }
            element.style.left = `${x}%`;
            element.style.top = `${y}%`;
            element.style.fontSize = `${size * previewScale}px`;

            if (key === 'qr' || key === 'foto') {
                element.style.width = `${size}%`;
                element.style.height = 'auto';
                element.style.aspectRatio = key === 'foto' ? '3 / 4' : '1';
            } else {
                element.style.width = `${issuancePositionWidths[key]}%`;
            }
        });

        const activeFields = activeSupportFields();
        certificatePreview.classList.toggle('is-course', isCourseCertificate);
        if (typePreview instanceof HTMLElement) {
            typePreview.hidden = isCourseCertificate;
        }
        const supportValue = (key) => {
            const input = activeFields?.querySelector(`[data-support-key="${key}"]`);
            return input instanceof HTMLInputElement || input instanceof HTMLSelectElement
                ? input.value.trim()
                : '';
        };
        if (periodPreview instanceof HTMLElement && dateStart instanceof HTMLInputElement && dateEnd instanceof HTMLInputElement) {
            if (isCourseCertificate) {
                const city = supportValue('kota_terbit');
                const date = issuanceDate instanceof HTMLInputElement
                    ? formatIssuanceDate(issuanceDate.value)
                    : '';
                periodPreview.textContent = city && date ? `${city}, ${date}` : '';
            } else {
                const start = formatIssuanceDate(dateStart.value);
                const end = formatIssuanceDate(dateEnd.value);
                periodPreview.textContent = start && end ? `periode ${start} – ${end}` : '';
            }
        }

        const durationInput = activeFields?.querySelector('[data-support-column="durasi"]');
        const scoreInput = activeFields?.querySelector('[data-support-column="nilai"]');
        const predicateInput = activeFields?.querySelector('[data-support-column="predikat"]');
        if (descriptionInput instanceof HTMLTextAreaElement) {
            descriptionInput.readOnly = isCourseCertificate;
            descriptionInput.required = !isCourseCertificate;
            if (descriptionLabel instanceof HTMLElement) {
                descriptionLabel.innerHTML = isCourseCertificate
                    ? 'Deskripsi otomatis dari data Kursus'
                    : 'Deskripsi sertifikat <b>*</b>';
            }
            if (isCourseCertificate) {
                const courseName = supportValue('nama_kursus');
                const schoolYear = supportValue('tahun_ajaran');
                const achievement = supportValue('prestasi');
                const level = supportValue('level');
                descriptionInput.value = courseName && schoolYear && achievement && level
                    ? `Telah menyelesaikan pembelajaran ${courseName} tahun ${schoolYear} dengan prestasi ${achievement} pada level ${level}.`
                    : '';
            }
        }
        if (durationPreview instanceof HTMLElement && durationInput instanceof HTMLInputElement) {
            durationPreview.textContent = durationInput.value.trim()
                ? `(${durationInput.value.trim()})`
                : '';
        }

        if (scorePreview instanceof HTMLElement) {
            const score = scoreInput instanceof HTMLInputElement ? scoreInput.value.trim() : '';
            const predicate = predicateInput instanceof HTMLInputElement ? predicateInput.value.trim() : '';
            scorePreview.textContent = [score ? `Nilai ${score}` : '', predicate]
                .filter(Boolean)
                .join(' · ');
        }
        if (scoreContainer instanceof HTMLElement) {
            scoreContainer.hidden = isCourseCertificate;
        }
        if (supportPreview instanceof HTMLElement) {
            const extraValues = isCourseCertificate
                ? []
                : Array.from(activeFields?.querySelectorAll('[data-support-input]') ?? [])
                    .filter((input) => input instanceof HTMLInputElement
                        && input.value.trim()
                        && !input.dataset.supportColumn)
                    .map((input) => `${input.dataset.supportLabel}: ${input.value.trim()}`);
            supportPreview.textContent = extraValues.join(' · ');
        }
        if (descriptionPreview instanceof HTMLElement && descriptionInput instanceof HTMLTextAreaElement) {
            descriptionPreview.textContent = descriptionInput.value.trim() || 'Deskripsi sertifikat';
        }
    };

    if (participantsList instanceof HTMLFieldSetElement) {
        participantsList.addEventListener('change', updateParticipantPreview);
        updateParticipants();
    }
    if (
        participantSearch instanceof HTMLInputElement
        && participantSuggestions instanceof HTMLElement
    ) {
        participantSearch.addEventListener('input', () => {
            selectedParticipantId = null;
            updateParticipants();
        });
        participantSearch.addEventListener('focus', updateParticipants);
        participantSearch.addEventListener('keydown', (event) => {
            const suggestions = participantSuggestionButtons();
            if (event.key === 'Escape') {
                hideParticipantSuggestions();
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                if (suggestions.length === 0) {
                    return;
                }

                event.preventDefault();
                activeParticipantSuggestionIndex = event.key === 'ArrowDown'
                    ? (activeParticipantSuggestionIndex + 1) % suggestions.length
                    : (activeParticipantSuggestionIndex - 1 + suggestions.length) % suggestions.length;
                suggestions.forEach((button, index) => {
                    button.setAttribute('aria-selected', String(index === activeParticipantSuggestionIndex));
                });
            } else if (event.key === 'Enter') {
                event.preventDefault();
                if (activeParticipantSuggestionIndex >= 0) {
                    selectParticipantSuggestion(suggestions[activeParticipantSuggestionIndex]);
                }
            }
        });
        participantSearch.addEventListener('blur', () => {
            window.setTimeout(hideParticipantSuggestions, 140);
        });
        participantSuggestions.addEventListener('mousedown', (event) => {
            const target = event.target;
            if (target instanceof Element && target.closest('[data-issuance-participant-suggestion]')) {
                event.preventDefault();
            }
        });
        participantSuggestions.addEventListener('click', (event) => {
            const target = event.target;
            if (target instanceof Element) {
                selectParticipantSuggestion(target.closest('[data-issuance-participant-suggestion]'));
            }
        });
    }
    if (
        participantSearch instanceof HTMLInputElement
        && clearParticipantSearch instanceof HTMLButtonElement
    ) {
        clearParticipantSearch.addEventListener('click', () => {
            participantSearch.value = '';
            selectedParticipantId = null;
            updateParticipants();
            hideParticipantSuggestions();
            participantSearch.focus();
        });
    }
    if (
        participantsList instanceof HTMLFieldSetElement
        && selectAllParticipants instanceof HTMLInputElement
    ) {
        selectAllParticipants.addEventListener('change', () => {
            participantsList.querySelectorAll(
                '[data-issuance-participant-row]:not([hidden]) input[type="checkbox"]',
            ).forEach((checkbox) => {
                if (checkbox instanceof HTMLInputElement) {
                    checkbox.checked = selectAllParticipants.checked;
                }
            });
            updateParticipantPreview();
        });
    }

    if (typeSelect instanceof HTMLSelectElement) {
        typeSelect.addEventListener('change', () => {
            selectedParticipantId = null;
            if (participantSearch instanceof HTMLInputElement) {
                participantSearch.value = '';
            }
            hideParticipantSuggestions();
            updateParticipants();
            updateTypeFields();
            syncCourseNameFromLevel();
            updatePreview();
        });
        updateParticipants();
        updateTypeFields();
        syncCourseNameFromLevel();
        updatePreview();
    }
    if (skillinProgramFilter instanceof HTMLSelectElement) {
        skillinProgramFilter.addEventListener('change', updateParticipants);
    }

    [
        dateStart,
        dateEnd,
        descriptionInput,
    ].forEach((input) => {
        input?.addEventListener('input', updatePreview);
        input?.addEventListener('change', updatePreview);
    });
    if (certificateNumberInput instanceof HTMLInputElement) {
        certificateNumberInput.addEventListener('input', updatePreview);
        certificateNumberInput.addEventListener('change', updatePreview);
    }
    certificateIssuanceForm.querySelectorAll('[data-support-input]').forEach((input) => {
        input.addEventListener('input', updatePreview);
        input.addEventListener('change', () => {
            if (input.dataset.supportKey === 'level') {
                syncCourseNameFromLevel(true);
            }
            updatePreview();
        });
    });
    window.addEventListener('resize', updatePreview);

    if (dateStart instanceof HTMLInputElement && dateEnd instanceof HTMLInputElement) {
        dateStart.addEventListener('change', () => {
            dateEnd.min = dateStart.value;
            if (dateEnd.value && dateEnd.value < dateStart.value) {
                dateEnd.value = '';
            }
            updatePreview();
        });
        dateEnd.min = dateStart.value;
    }
}

document.querySelectorAll('[data-participant-modal], [data-edit-participant-modal], [data-certificate-type-modal]').forEach((modal) => {
    if (!(modal instanceof HTMLDialogElement)) {
        return;
    }

    modal.querySelectorAll('[data-close-participant-modal]').forEach((button) => {
        button.addEventListener('click', () => modal.close());
    });

    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            modal.close();
        }
    });
});
