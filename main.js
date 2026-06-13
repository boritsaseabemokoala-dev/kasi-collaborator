/* ═══════════════════════════════════════════════════════════════════════════
   KASI COLLABORATOR — main.js
   Global UI logic: theme, nav, search, auth state, cart count
   ═══════════════════════════════════════════════════════════════════════════ */

'use strict';

/* ── DOM REFERENCES ─────────────────────────────────────────────────────── */
const themeToggle   = document.getElementById('themeToggle');
const menuToggle    = document.getElementById('menuToggle');
const siteNav       = document.getElementById('siteNav');
const searchToggle  = document.getElementById('searchToggle');
const searchDropdown = document.getElementById('searchDropdown');
const siteSearch    = document.getElementById('siteSearch');
const searchResults = document.getElementById('searchResults');
const cartCount     = document.getElementById('cartCount');
const iconMoon      = document.getElementById('iconMoon');
const iconSun       = document.getElementById('iconSun');
const footerYear    = document.getElementById('footerYear');

// Auth-state nav elements (index.html only)
const navAuthGuest  = document.querySelector('.nav-auth-guest');
const navAuthUser   = document.querySelector('.nav-auth-user');
const navUserName   = document.getElementById('navUserName');

// Auth panel elements (auth.html only)
const signInTab     = document.getElementById('showSignIn');
const signUpTab     = document.getElementById('showSignUp');
const signInPanel   = document.getElementById('signInPanel');
const signUpPanel   = document.getElementById('signUpPanel');
const switchToSignUp = document.getElementById('switchToSignUp');
const switchToSignIn = document.getElementById('switchToSignIn');

/* ══════════════════════════════════════════════════════════════════════════
   THEME
   ══════════════════════════════════════════════════════════════════════════ */

function getInitialTheme() {
    const saved = localStorage.getItem('kc_theme');
    if (saved === 'light' || saved === 'dark') return saved;
    return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
}

function applyTheme(theme) {
    document.body.classList.toggle('theme-light', theme === 'light');
    document.body.classList.toggle('theme-dark',  theme === 'dark');
    localStorage.setItem('kc_theme', theme);

    // FIXED: original used emoji text — now toggles SVG icons added in index.html
    if (iconMoon && iconSun) {
        iconMoon.style.display = theme === 'dark'  ? 'block' : 'none';
        iconSun.style.display  = theme === 'light' ? 'block' : 'none';
    }

    // Update aria-label for screen readers
    if (themeToggle) {
        themeToggle.setAttribute('aria-label',
            theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'
        );
    }
}

function toggleTheme() {
    const isDark = document.body.classList.contains('theme-dark');
    applyTheme(isDark ? 'light' : 'dark');
}

// Apply theme immediately to avoid flash
applyTheme(getInitialTheme());

if (themeToggle) {
    themeToggle.addEventListener('click', toggleTheme);
}

/* ══════════════════════════════════════════════════════════════════════════
   MOBILE NAV TOGGLE
   ══════════════════════════════════════════════════════════════════════════ */

if (menuToggle && siteNav) {
    menuToggle.addEventListener('click', () => {
        const isOpen = siteNav.classList.toggle('visible');
        menuToggle.setAttribute('aria-expanded', String(isOpen));
    });

    // Close nav when a nav link is clicked (mobile UX)
    siteNav.querySelectorAll('a').forEach(link => {
        link.addEventListener('click', () => {
            siteNav.classList.remove('visible');
            menuToggle.setAttribute('aria-expanded', 'false');
        });
    });

    // Close nav when clicking outside
    document.addEventListener('click', (e) => {
        if (!siteNav.contains(e.target) && !menuToggle.contains(e.target)) {
            siteNav.classList.remove('visible');
            menuToggle.setAttribute('aria-expanded', 'false');
        }
    });
}

/* ══════════════════════════════════════════════════════════════════════════
   SEARCH
   ══════════════════════════════════════════════════════════════════════════ */

// FIXED: original toggled .active class on nav-search to reveal input via CSS hover trick.
// That approach breaks on mobile. Now properly using [hidden] attribute on the dropdown.

let searchDebounceTimer = null;

if (searchToggle && searchDropdown) {
    searchToggle.addEventListener('click', (e) => {
        e.stopPropagation();
        const isHidden = searchDropdown.hasAttribute('hidden');
        if (isHidden) {
            searchDropdown.removeAttribute('hidden');
            searchToggle.setAttribute('aria-expanded', 'true');
            siteSearch?.focus();
        } else {
            searchDropdown.setAttribute('hidden', '');
            searchToggle.setAttribute('aria-expanded', 'false');
        }
    });

    // Close search when clicking outside
    document.addEventListener('click', (e) => {
        if (
            !searchDropdown.contains(e.target) &&
            !searchToggle.contains(e.target)
        ) {
            searchDropdown.setAttribute('hidden', '');
            searchToggle.setAttribute('aria-expanded', 'false');
        }
    });
}

if (siteSearch && searchResults) {
    siteSearch.addEventListener('input', () => {
        clearTimeout(searchDebounceTimer);
        const query = siteSearch.value.trim();

        if (!query) {
            searchResults.innerHTML = '';
            return;
        }

        // Debounce — wait 350ms after typing stops before searching
        searchDebounceTimer = setTimeout(() => {
            doSearch(query);
        }, 350);
    });

    siteSearch.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            e.preventDefault();
            const query = siteSearch.value.trim();
            if (query) {
                // Redirect to shop page with search query
                window.location.href = `shop.html?search=${encodeURIComponent(query)}`;
            }
        }
        if (e.key === 'Escape') {
            searchDropdown?.setAttribute('hidden', '');
            searchToggle?.setAttribute('aria-expanded', 'false');
        }
    });
}

async function doSearch(query) {
    if (!searchResults) return;

    searchResults.innerHTML = '<div class="search-result-item" style="opacity:0.6">Searching...</div>';

    try {
        const res = await fetch(
            `api/products.php?action=search&q=${encodeURIComponent(query)}&limit=5`
        );
        if (!res.ok) throw new Error('Search failed');
        const data = await res.json();

        if (!data.success || !data.data?.length) {
            searchResults.innerHTML = '<div class="search-result-item" style="opacity:0.6">No results found.</div>';
            return;
        }

        searchResults.innerHTML = data.data.map(item => `
            <a href="products/listings.html?id=${item.id}" class="search-result-item">
                ${escapeHtml(item.name)}
                <span style="float:right;color:var(--accent-green)">R ${parseFloat(item.price).toFixed(2)}</span>
            </a>
        `).join('');

    } catch {
        searchResults.innerHTML = '<div class="search-result-item" style="opacity:0.6">Search unavailable.</div>';
    }
}

/* ══════════════════════════════════════════════════════════════════════════
   AUTH STATE — show/hide nav elements based on session
   ══════════════════════════════════════════════════════════════════════════ */

async function checkAuthState() {
    try {
        const res = await fetch('includes/auth.php?action=status');
        if (!res.ok) return;
        const data = await res.json();

        if (data.success && data.data) {
            // User is logged in
            if (navAuthGuest) navAuthGuest.classList.add('hidden');
            if (navAuthUser)  navAuthUser.classList.remove('hidden');
            if (navUserName)  navUserName.textContent = data.data.full_name || data.data.username;
        } else {
            // Guest
            if (navAuthGuest) navAuthGuest.classList.remove('hidden');
            if (navAuthUser)  navAuthUser.classList.add('hidden');
        }
    } catch {
        // Silently fail — auth check is non-critical for page display
    }
}

/* ══════════════════════════════════════════════════════════════════════════
   CART COUNT
   ══════════════════════════════════════════════════════════════════════════ */

function updateCartCount() {
    try {
        const cart = JSON.parse(localStorage.getItem('kc_cart') || '[]');
        const total = cart.reduce((sum, item) => sum + (item.quantity || 1), 0);
        if (cartCount) {
            cartCount.textContent = total;
            cartCount.setAttribute('aria-label', `${total} items in cart`);
            // Show/hide badge via data attribute (CSS handles display:none for 0)
            cartCount.dataset.count = total;
            cartCount.style.display = total > 0 ? 'flex' : 'none';
        }
    } catch {
        // localStorage may be unavailable in some contexts
    }
}

/* ══════════════════════════════════════════════════════════════════════════
   AUTH PANEL TABS  (auth.html only)
   ══════════════════════════════════════════════════════════════════════════ */

function showPanel(panel) {
    const isSignIn = panel === 'signIn';

    if (signInTab)   signInTab.classList.toggle('active', isSignIn);
    if (signUpTab)   signUpTab.classList.toggle('active', !isSignIn);
    if (signInPanel) {
        signInPanel.classList.toggle('active', isSignIn);
        signInPanel.setAttribute('aria-hidden', String(!isSignIn));
    }
    if (signUpPanel) {
        signUpPanel.classList.toggle('active', !isSignIn);
        signUpPanel.setAttribute('aria-hidden', String(isSignIn));
    }

    // ADDED: update URL hash so back button / refresh preserves tab
    if (history.replaceState) {
        history.replaceState(null, '', isSignIn ? '#login' : '#register');
    }
}

if (signInTab)    signInTab.addEventListener('click',    () => showPanel('signIn'));
if (signUpTab)    signUpTab.addEventListener('click',    () => showPanel('signUp'));
if (switchToSignUp) switchToSignUp.addEventListener('click', () => showPanel('signUp'));
if (switchToSignIn) switchToSignIn.addEventListener('click', () => showPanel('signIn'));

// ADDED: read URL hash on page load to open correct tab
if (signInPanel || signUpPanel) {
    const hash = window.location.hash;
    showPanel(hash === '#register' ? 'signUp' : 'signIn');
}

/* ══════════════════════════════════════════════════════════════════════════
   FORM SUBMISSION HELPERS  (auth.html)
   ══════════════════════════════════════════════════════════════════════════ */

// Generic async form handler — sends to auth.php, shows feedback
function handleAuthForm(formEl, action, onSuccess) {
    if (!formEl) return;

    formEl.addEventListener('submit', async (e) => {
        e.preventDefault();

        const msgEl  = formEl.querySelector('.form-message');
        const submitBtn = formEl.querySelector('[type="submit"]');
        const originalText = submitBtn?.textContent;

        // Clear previous messages
        if (msgEl) { msgEl.className = 'form-message'; msgEl.textContent = ''; }

        // Show loading state
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Please wait...';
        }

        const formData = new FormData(formEl);
        formData.append('action', action);

        try {
            const res  = await fetch('includes/auth.php', { method: 'POST', body: formData });
            const data = await res.json();

            if (data.success) {
                if (msgEl) {
                    msgEl.className = 'form-message success';
                    msgEl.textContent = data.message;
                }
                if (onSuccess) onSuccess(data);
            } else {
                if (msgEl) {
                    msgEl.className = 'form-message error';
                    msgEl.textContent = data.message || 'Something went wrong. Please try again.';
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            }
        } catch {
            if (msgEl) {
                msgEl.className = 'form-message error';
                msgEl.textContent = 'Network error. Check your connection and try again.';
            }
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = originalText;
            }
        }
    });
}

// Hook up login form
handleAuthForm(
    document.getElementById('loginForm'),
    'login',
    (data) => {
        // Redirect based on role after short delay
        setTimeout(() => {
            const role = data.data?.role;
            if (role === 'admin') {
                window.location.href = 'admin/index.php';
            } else if (role === 'seller' || role === 'both') {
                window.location.href = 'seller/dashboard.html';
            } else {
                window.location.href = 'index.html';
            }
        }, 1000);
    }
);

// Hook up register form
handleAuthForm(
    document.getElementById('registerForm'),
    'register',
    (data) => {
        setTimeout(() => {
            window.location.href = 'index.html';
        }, 1200);
    }
);

/* ══════════════════════════════════════════════════════════════════════════
   UTILITY HELPERS
   ══════════════════════════════════════════════════════════════════════════ */

// ADDED: XSS-safe HTML escaping for dynamic content
function escapeHtml(str) {
    const div = document.createElement('div');
    div.appendChild(document.createTextNode(str));
    return div.innerHTML;
}

// ADDED: format ZAR currency on the frontend
function formatZAR(amount) {
    return 'R ' + parseFloat(amount).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
}

/* ══════════════════════════════════════════════════════════════════════════
   INIT
   ══════════════════════════════════════════════════════════════════════════ */

// Set footer copyright year dynamically
if (footerYear) {
    footerYear.textContent = new Date().getFullYear();
}

// Run on every page
checkAuthState();
updateCartCount();

// Listen for cart changes from other tabs / pages
window.addEventListener('storage', (e) => {
    if (e.key === 'kc_cart') updateCartCount();
});

// Expose helpers for use in other page scripts
window.KC = {
    escapeHtml,
    formatZAR,
    updateCartCount,
    checkAuthState,
    showPanel
};
