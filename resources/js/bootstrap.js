/**
 * Bootstrap setup for Vite/ES modules
 * Updated to work with modern module system
 */

// jQuery setup (if needed for legacy code). Keep the copy already on the page:
// replacing it would drop its plugins (Select2) and split event handlers.
import jQuery from 'jquery';
window.$ = window.jQuery = window.jQuery || jQuery;

// Axios setup
import axios from 'axios';
window.axios = axios;

window.axios.defaults.headers.common['X-Requested-With'] = 'XMLHttpRequest';

/**
 * Next we will register the CSRF Token as a common header with Axios so that
 * all outgoing HTTP requests automatically have it attached. This is just
 * a simple convenience so we don't have to attach every token manually.
 */

let token = document.head.querySelector('meta[name="csrf-token"]');

if (token) {
    window.axios.defaults.headers.common['X-CSRF-TOKEN'] = token.content;
} else {
    console.error('CSRF token not found: https://laravel.com/docs/csrf#csrf-x-csrf-token');
}
