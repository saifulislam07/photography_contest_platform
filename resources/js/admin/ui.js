// Admin shell behaviour: sidebar, dropdowns, toasts and SweetAlert2 confirmations.
import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

const accent = () => getComputedStyle(document.documentElement).getPropertyValue('--color-accent').trim() || '#b3261e';

export const toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 4500,
    timerProgressBar: true,
    showCloseButton: true,
    didOpen: (el) => {
        el.addEventListener('mouseenter', Swal.stopTimer);
        el.addEventListener('mouseleave', Swal.resumeTimer);
    },
});

export function notify(message, type = 'success') {
    return toast.fire({ icon: type, title: message });
}

// Flash messages from the session (layout: <div data-flash='{"success": "..."}'>).
function showFlash() {
    const holder = document.querySelector('[data-flash]');
    if (!holder) return;

    let flash = {};
    try {
        flash = JSON.parse(holder.dataset.flash || '{}');
    } catch {
        return;
    }

    holder.querySelectorAll('[data-flash-fallback]').forEach((el) => el.remove());
    Object.entries(flash).forEach(([type, message]) => notify(message, type === 'error' ? 'error' : 'success'));
}

/**
 * <form data-confirm="Delete this page?" data-confirm-button="Delete"> or a <button data-confirm>
 * inside a form. Destructive wording (delete/remove) gets a red button.
 */
function bindConfirms() {
    document.addEventListener(
        'submit',
        async (event) => {
            const form = event.target;
            const trigger = event.submitter?.dataset.confirm !== undefined ? event.submitter : form;
            const message = trigger.dataset?.confirm;
            if (!message || form.dataset.confirmed === '1') return;

            event.preventDefault();

            const destructive = /\b(delete|remove|discard)\b/i.test(message);
            const result = await Swal.fire({
                title: trigger.dataset.confirmTitle || (destructive ? 'Are you sure?' : 'Please confirm'),
                text: message,
                icon: destructive ? 'warning' : 'question',
                showCancelButton: true,
                focusCancel: destructive,
                reverseButtons: true,
                confirmButtonText: trigger.dataset.confirmButton || (destructive ? 'Yes, delete' : 'Yes, continue'),
                confirmButtonColor: destructive ? '#dc2626' : accent(),
                cancelButtonColor: '#6b7280',
            });

            if (result.isConfirmed) {
                form.dataset.confirmed = '1';
                event.submitter ? form.requestSubmit(event.submitter) : form.requestSubmit();
            }
        },
        true,
    );
}

function bindSidebar() {
    const root = document.documentElement;
    const panel = document.querySelector('[data-sidebar-panel]');
    const overlay = document.querySelector('[data-sidebar-overlay]');
    if (!panel) return;

    const open = () => {
        panel.classList.remove('-translate-x-full');
        overlay?.classList.remove('hidden');
    };
    const close = () => {
        panel.classList.add('-translate-x-full');
        overlay?.classList.add('hidden');
    };

    document.querySelector('[data-sidebar-open]')?.addEventListener('click', open);
    document.querySelector('[data-sidebar-close]')?.addEventListener('click', close);
    overlay?.addEventListener('click', close);
    document.addEventListener('keydown', (event) => event.key === 'Escape' && close());

    document.querySelector('[data-sidebar-collapse]')?.addEventListener('click', () => {
        const collapsed = root.dataset.sidebar === 'collapsed';
        if (collapsed) delete root.dataset.sidebar;
        else root.dataset.sidebar = 'collapsed';
        try {
            localStorage.setItem('admin.sidebar', collapsed ? 'expanded' : 'collapsed');
        } catch {
            // storage blocked: the choice just is not remembered
        }
    });
}

// <select data-autosubmit> submits its form on change (no inline handlers: CSP).
function bindAutosubmit() {
    document.addEventListener('change', (event) => {
        if (event.target.matches?.('[data-autosubmit]')) event.target.form?.requestSubmit();
    });
}

function bindDropdowns() {
    document.querySelectorAll('[data-dropdown]').forEach((dropdown) => {
        const toggle = dropdown.querySelector('[data-dropdown-toggle]');
        const menu = dropdown.querySelector('[data-dropdown-menu]');
        if (!toggle || !menu) return;

        const setOpen = (open) => {
            menu.classList.toggle('hidden', !open);
            toggle.setAttribute('aria-expanded', String(open));
        };

        toggle.addEventListener('click', (event) => {
            event.stopPropagation();
            setOpen(menu.classList.contains('hidden'));
        });
        document.addEventListener('click', (event) => !dropdown.contains(event.target) && setOpen(false));
        document.addEventListener('keydown', (event) => event.key === 'Escape' && setOpen(false));
    });
}

export function initAdminUi() {
    showFlash();
    bindConfirms();
    bindSidebar();
    bindDropdowns();
    bindAutosubmit();
}
