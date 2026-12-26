// Asks before a sensitive choice is saved: <select data-confirm="value" data-confirm-text="...">
document.addEventListener('submit', (event) => {
    for (const field of event.target.querySelectorAll('[data-confirm]')) {
        const original = [...field.options].find((o) => o.defaultSelected)?.value;
        if (field.value === field.dataset.confirm && original !== field.value && !confirm(field.dataset.confirmText)) {
            event.preventDefault();
            return;
        }
    }
});

// Shows the age while the date of birth is typed. It is never sent or stored.
const born = document.getElementById('date_of_birth');
const age = document.getElementById('age-now');
if (born && age) {
    const show = () => {
        const d = new Date(`${born.value}T00:00`), now = new Date();
        const n = now.getFullYear() - d.getFullYear() - (now < new Date(now.getFullYear(), d.getMonth(), d.getDate()) ? 1 : 0);
        age.textContent = n >= 0 && n <= 120 ? `${age.dataset.label}: ${n} ${age.dataset.unit}` : age.dataset.empty;
    };
    born.addEventListener('input', show);
    show();
}

// Warns before typed data is lost, for example by switching the language in the middle of a form.
let unsaved = null;
document.querySelector('main')?.addEventListener('input', (event) => { if (event.target.form?.method === 'post') unsaved = event.target.form; });
document.addEventListener('submit', (event) => { if (event.target === unsaved && !event.defaultPrevented) unsaved = null; });
window.addEventListener('beforeunload', (event) => { if (unsaved) event.preventDefault(); });

// Forms that ask first: <form data-ask="...">
document.addEventListener('submit', (event) => { if (event.target.dataset.ask && !confirm(event.target.dataset.ask)) event.preventDefault(); });

// Repeating rows, such as diagnoses and medications.
document.querySelectorAll('[data-rows]').forEach((box) => {
    const list = box.querySelector('[data-list]');
    let next = 1000;
    box.addEventListener('click', (event) => {
        if (event.target.closest('[data-add]')) {
            list.insertAdjacentHTML('beforeend', box.querySelector('template').innerHTML.replaceAll('__i__', next++));
            list.lastElementChild.querySelector('select, input')?.focus();
        } else if (event.target.closest('[data-remove]')) {
            event.target.closest('[data-row]').remove();
        }
    });
});

document.querySelector('[data-print]')?.addEventListener('click', () => print());
