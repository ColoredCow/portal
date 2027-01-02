import _ from "lodash";
import Popper from "popper.js";
import jQuery from "jquery";
import axios from "axios";

/**
 * jQuery + the Bootstrap jQuery plugin provide the JavaScript behind modals,
 * tabs and tooltips. Vite dedupes jquery, so Bootstrap attaches its plugins to
 * the same instance exposed on window.$.
 */
import "bootstrap";

window._ = _;
window.Popper = Popper;
window.$ = window.jQuery = jQuery;

/**
 * Pages mount their own Vue instance on DOMContentLoaded, and mounting replaces
 * the HTML inside it. jQuery's ready callbacks must run after that, or the
 * handlers they attach are lost. This bundle is a deferred module, so jQuery
 * could otherwise fire them early, while a module's own script still loads.
 */
if (document.readyState !== "complete") {
	jQuery.holdReady(true);
	document.addEventListener("DOMContentLoaded", () => jQuery.holdReady(false));
}

/**
 * axios issues requests to the Laravel back-end and automatically attaches the
 * CSRF token from the page's meta tag.
 */
window.axios = axios;
window.axios.defaults.headers.common["X-Requested-With"] = "XMLHttpRequest";

let token = document.head.querySelector("meta[name='csrf-token']");

if (token) {
	window.axios.defaults.headers.common["X-CSRF-TOKEN"] = token.content;
} else {
	console.error("CSRF token not found: https://laravel.com/docs/csrf#csrf-x-csrf-token");
}
