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

/* ---- 4) Light / dark mode toggle ----
   The theme itself lives in style.css as [data-theme="dark"] overrides;
   here we only flip the attribute and remember the choice. */
const themeToggle = document.getElementById('themeToggle');
if (themeToggle) {
    const isDark = () => document.documentElement.getAttribute('data-theme') === 'dark';

    const paintIcon = () => {
        themeToggle.textContent = isDark() ? '\u2600\uFE0E' : '\u{1F319}';   // sun vs moon
        themeToggle.title = isDark() ? 'Switch to light mode' : 'Switch to dark mode';
    };

    themeToggle.addEventListener('click', () => {
        if (isDark()) {
            document.documentElement.removeAttribute('data-theme');
            localStorage.setItem('theme', 'light');
        } else {
            document.documentElement.setAttribute('data-theme', 'dark');
            localStorage.setItem('theme', 'dark');
        }
        paintIcon();
    });
    paintIcon();
}

/* ---- 5) Notification bell: open/close dropdown + mark items read ---- */
const bellBtn = document.getElementById('bellBtn');
const bellMenu = document.getElementById('bellMenu');
if (bellBtn && bellMenu) {
    bellBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        bellMenu.hidden = !bellMenu.hidden;
        bellBtn.setAttribute('aria-expanded', bellMenu.hidden ? 'false' : 'true');
    });
    // Click somewhere else = close
    document.addEventListener('click', (e) => {
        if (!bellMenu.hidden && !bellMenu.contains(e.target)) {
            bellMenu.hidden = true;
            bellBtn.setAttribute('aria-expanded', 'false');
        }
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') bellMenu.hidden = true;
    });

    // Clicking one notification marks it read (POST), then follows its link
    bellMenu.querySelectorAll('.bell-item').forEach((item) => {
        item.addEventListener('click', (e) => {
            e.preventDefault();
            const body = new URLSearchParams({
                csrf_token: bellBtn.dataset.csrf || '',
                action: 'read',
                id: item.dataset.id,
                next: 'index.php'
            });
            fetch(window.SITE_ROOT + 'notifications.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body,
                credentials: 'same-origin'
            })
                .catch(() => {})                     // even if the POST fails, still open the page
                .finally(() => { location.href = item.href; });
        });
    });
}

/* ---- 6) Live search suggestions on the home page ----
   Type >= 1 character -> fetch api/suggest.php -> show up to 8 matches.
   Arrow keys + Enter select a row; Escape or a click outside closes it. */
const keyword = document.getElementById('searchKeyword');
const suggestList = document.getElementById('suggestList');

if (keyword && suggestList) {
    let timer = null;        // debounce handle
    let activeIndex = -1;    // which row the arrow keys are on
    let requestSeq = 0;      // ignores answers that arrive out of order

    const closeList = () => {
        suggestList.hidden = true;
        suggestList.textContent = '';
        activeIndex = -1;
    };

    const openList = (rows) => {
        suggestList.textContent = '';
        if (!rows.length) {
            const li = document.createElement('li');
            li.className = 'suggest-empty';
            li.textContent = 'No matching listings';
            suggestList.appendChild(li);
        } else {
            rows.forEach((row) => {
                const li = document.createElement('li');       // textContent = XSS safe
                li.className = 'suggest-item';
                li.dataset.href = window.SITE_ROOT + 'view_job.php?id=' + row.id;

                const title = document.createElement('strong');
                title.textContent = row.title;

                const meta = document.createElement('small');
                meta.textContent = row.company_name + ' \u00B7 ' + row.location;

                li.append(title, meta);
                li.addEventListener('mousedown', () => { location.href = li.dataset.href; });
                suggestList.appendChild(li);
            });
        }
        suggestList.hidden = false;
        activeIndex = -1;
    };

    keyword.addEventListener('input', () => {
        clearTimeout(timer);
        const q = keyword.value.trim();
        if (q.length < 1) { closeList(); return; }

        timer = setTimeout(async () => {
            const seq = ++requestSeq;
            try {
                const res = await fetch(window.SITE_ROOT + 'api/suggest.php?q=' + encodeURIComponent(q));
                const data = await res.json();
                if (seq === requestSeq) openList(data.results || []);   // drop stale answers
            } catch (e) {
                /* network hiccup: keep the form working, just hide the list */
                closeList();
            }
        }, 200);                                       // 200ms of quiet before we ask
    });

    keyword.addEventListener('keydown', (e) => {
        const items = [...suggestList.querySelectorAll('.suggest-item')];
        if (suggestList.hidden || items.length === 0) {
            if (e.key === 'Escape') closeList();
            return;
        }
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex += e.key === 'ArrowDown' ? 1 : -1;
            if (activeIndex >= items.length) activeIndex = 0;
            if (activeIndex < 0) activeIndex = items.length - 1;
            items.forEach((el, i) => el.classList.toggle('active', i === activeIndex));
        } else if (e.key === 'Enter' && activeIndex > -1) {
            e.preventDefault();
            location.href = items[activeIndex].dataset.href;
        } else if (e.key === 'Escape') {
            closeList();
        }
    });

    // Clicking anywhere else closes the list
    document.addEventListener('click', (e) => {
        if (!suggestList.hidden && !suggestList.contains(e.target) && e.target !== keyword) {
            closeList();
        }
    });
}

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
