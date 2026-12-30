/*!
 * Start Bootstrap - SB Admin v7.0.7 (https://startbootstrap.com/template/sb-admin)
 * Copyright 2013-2023 Start Bootstrap
 * Licensed under MIT (https://github.com/StartBootstrap/startbootstrap-sb-admin/blob/master/LICENSE)
 */
window.addEventListener('DOMContentLoaded', () => {
    // Add active state to sidebar nav links
    document.querySelectorAll('#layoutSidenav_nav .sb-sidenav a.nav-link').forEach(link => {
        if (link.href === window.location.href) {
            link.classList.add('active');
        }
    });

    // Toggle the side navigation
    document.getElementById('sidebarToggle')?.addEventListener('click', event => {
        event.preventDefault();
        const collapsed = document.body.classList.toggle('sb-sidenav-toggled');
        if (matchMedia('(min-width: 992px)').matches) {
            localStorage.setItem('sidenavCollapsed', collapsed ? '1' : '0');
        }
    });

    document.getElementById('themeToggle')?.addEventListener('click', () => {
        const theme = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
        document.documentElement.setAttribute('data-bs-theme', theme);
        localStorage.setItem('theme', theme);
        document.dispatchEvent(new CustomEvent('themechange', {detail: {theme}}));
    });
});

class ApiError extends Error {
    constructor(status, message, body = null) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.body = body;
    }
}

/**
 * Sends the user to the login page, coming back to `returnUrl` (a URL of this site) once logged in.
 */
function redirectToLogin(returnUrl = window.location.pathname + window.location.search) {
    window.location.href = `index.php?action=login&redirectUrl=${encodeURIComponent(returnUrl)}`;
}

/**
 * Calls an internal API. GET params are sent as query string, POST params as form-urlencoded body.
 * Resolves with the parsed JSON response, rejects with an ApiError when the HTTP status is not 2xx.
 * When the site session has expired (HTTP 401), redirects to the login page unless `redirectOnUnauthorized` is false.
 */
async function callApi(method, apiPath, params = {}, {redirectOnUnauthorized = true} = {}) {
    const searchParams = new URLSearchParams(params);
    const isPost = method === 'POST';
    const query = !isPost && searchParams.size > 0 ? `?${searchParams}` : '';
    let response;
    try {
        response = await fetch(apiPath + query, {
            method: isPost ? 'POST' : 'GET',
            body: isPost ? searchParams : undefined,
            credentials: 'same-origin',
            headers: {'Accept': 'application/json'}
        });
    } catch (error) {
        throw new ApiError(0, 'Network error', null);
    }
    const body = await response.json().catch(() => null);
    if (response.status === 401 && redirectOnUnauthorized) {
        redirectToLogin();
    }
    if (!response.ok) {
        throw new ApiError(response.status, body?.message || response.statusText || `HTTP ${response.status}`, body);
    }
    return body;
}

function logout() {
    callApi('POST', 'api/logout/')
        .then(() => window.location = 'index.php')
        .catch(() => console.log('Failed to logout'));
}
