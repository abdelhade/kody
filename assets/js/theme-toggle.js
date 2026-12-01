/**
 * Kody Unified Light / Dark Theme Controller
 * يحفظ التفضيل في الكوكيز و localStorage ويطبّقه فوراً على الواجهة.
 */
(function () {
  'use strict';

  var COOKIE_NAME = 'ui_theme';
  var STORAGE_KEY = 'ui_theme';

  function normalize(val) {
    if (!val) return 'light';
    var v = String(val).toLowerCase().trim();
    if (v === 'dark' || v === 'monokai' || v === 'tokyo_night') return 'dark';
    return 'light';
  }

  function readCookie() {
    var match = document.cookie.match(/(?:^|;\s*)ui_theme=([^;]*)/);
    return match ? decodeURIComponent(match[1]) : null;
  }

  function writeCookie(theme) {
    var exp = new Date();
    exp.setFullYear(exp.getFullYear() + 1);
    document.cookie = COOKIE_NAME + '=' + encodeURIComponent(theme) + '; expires=' + exp.toUTCString() + '; path=/; SameSite=Lax';
  }

  function getTheme() {
    var attr = document.documentElement.getAttribute('data-theme');
    if (attr === 'dark' || attr === 'light') return attr;
    var c = readCookie();
    if (c) return normalize(c);
    try {
      var ls = localStorage.getItem(STORAGE_KEY);
      if (ls) return normalize(ls);
    } catch (e) {}
    return 'light';
  }

  function updateToggleButtons(theme) {
    var isDark = theme === 'dark';
    var btns = document.querySelectorAll('[data-theme-toggle]');
    btns.forEach(function (btn) {
      btn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
      btn.setAttribute('title', isDark ? 'التبديل إلى الوضع الفاتح' : 'التبديل إلى الوضع الداكن');
      var icon = btn.querySelector('[data-theme-icon]');
      if (icon) {
        icon.classList.remove('fa-sun', 'fa-moon');
        icon.classList.add(isDark ? 'fa-sun' : 'fa-moon');
        if (btn.classList.contains('dropdown-item')) {
          icon.classList.toggle('text-warning', isDark);
          icon.classList.toggle('text-muted', !isDark);
        }
      }
      var label = btn.querySelector('[data-theme-label]');
      if (label) {
        label.textContent = isDark ? 'الوضع الفاتح' : 'الوضع الداكن';
      }
    });
  }

  function applyTheme(theme, persist) {
    var t = normalize(theme);
    var root = document.documentElement;
    root.setAttribute('data-theme', t);
    root.style.colorScheme = t;

    if (document.body) {
      document.body.classList.remove('theme-light', 'theme-dark', 'theme-solarized-white', 'theme-monokai', 'theme-tokyo-night');
      document.body.classList.add('theme-' + t);
      document.body.setAttribute('data-theme', t);
    }

    if (persist !== false) {
      writeCookie(t);
      try {
        localStorage.setItem(STORAGE_KEY, t);
      } catch (e) {}
    }

    updateToggleButtons(t);

    try {
      window.dispatchEvent(new CustomEvent('kody:theme-change', { detail: { theme: t } }));
    } catch (e) {}

    return t;
  }

  function toggleTheme() {
    return applyTheme(getTheme() === 'dark' ? 'light' : 'dark', true);
  }

  // تطبيق مبكر قبل DOMContentLoaded لتجنب أي وميض
  var initial = getTheme();
  document.documentElement.setAttribute('data-theme', initial);
  document.documentElement.style.colorScheme = initial;

  document.addEventListener('DOMContentLoaded', function () {
    applyTheme(getTheme(), false);
  });

  document.addEventListener('click', function (e) {
    var btn = e.target && e.target.closest ? e.target.closest('[data-theme-toggle]') : null;
    if (!btn) return;
    e.preventDefault();
    toggleTheme();
  });

  window.KodyTheme = {
    get: getTheme,
    set: function (t) { return applyTheme(t, true); },
    toggle: toggleTheme,
    sync: function () { updateToggleButtons(getTheme()); }
  };
})();
