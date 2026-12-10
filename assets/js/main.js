/* =====================================================================
   assets/js/main.js  -  shared front-end behaviour
   1) Mobile menu toggle
   2) Dismiss flash alerts
   3) validateForm() - used by every form for client-side validation
      (PHP re-checks everything on the server, JS is only for fast feedback)
   ===================================================================== */

// ---- 1) Mobile menu ----
const navToggle = document.getElementById('navToggle');
const navLinks = document.getElementById('navLinks');
if (navToggle && navLinks) {
    navToggle.addEventListener('click', () => {
        const open = navLinks.classList.toggle('open');
        navToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
}

// ---- 2) Close (x) button on success/error messages ----
document.querySelectorAll('.alert-close').forEach((btn) => {
    btn.addEventListener('click', () => btn.parentElement.remove());
});

/* ---- 3) Animate dashboard chart bars from 0 to their final size ----
   The PHP already prints the real width/height in the style attribute;
   here we reset it to 0 and let the CSS transition do the animation. */
document.querySelectorAll('.bar-fill, .col-fill').forEach((el) => {
    const finalSize = el.style.width || el.style.height;
    if (!finalSize) return;
    if (el.classList.contains('bar-fill')) { el.style.width = '0'; }
    else { el.style.height = '0'; }

    requestAnimationFrame(() => requestAnimationFrame(() => {
        if (el.classList.contains('bar-fill')) { el.style.width = finalSize; }
        else { el.style.height = finalSize; }
    }));
});

/**
 * 3) Validate a form before it is submitted.
 *    config = { fieldSelector: 'error message', ... }
 *    Returns true when every rule passes.
 *
 *    Example:
 *      validateForm(form, {
 *          'input[name="email"]': 'Please enter a valid email.',
 *          'input[name="password"]': 'Password must be at least 6 characters.'
 *      });
 */
function validateForm(form, rules) {
    let ok = true;

    // Reset previous errors
    form.querySelectorAll('.form-group').forEach((g) => g.classList.remove('invalid'));

    Object.entries(rules).forEach(([selector, message]) => {
        const field = form.querySelector(selector);
        if (!field) return;

        const value = (field.value || '').trim();
        let valid = value !== '';

        // Extra rule per field type
        if (valid && field.type === 'email') {
            valid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value);
        }
        if (valid && field.type === 'password') {
            valid = value.length >= 6;
        }

        if (!valid) {
            ok = false;
            const group = field.closest('.form-group');
            if (group) {
                group.classList.add('invalid');
                let errorEl = group.querySelector('.form-error');
                if (!errorEl) {
                    errorEl = document.createElement('p');
                    errorEl.className = 'form-error';
                    group.appendChild(errorEl);
                }
                errorEl.textContent = message;
            }
        }
    });

    if (!ok) {
        const firstInvalid = form.querySelector('.form-group.invalid input, .form-group.invalid select, .form-group.invalid textarea');
        if (firstInvalid) firstInvalid.focus();
    }
    return ok;
}
