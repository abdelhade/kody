/**
 * تحديد محتوى الحقل كله عند الفوكس:
 *  - كل input (رقم/نص/بحث/تليفون/إيميل/باسورد) أوتوماتيك.
 *  - الـ textarea بإضافة class: select-on-focus
 *  - لو حقل عايزه من غير تحديد: data-no-select
 */
(function ($) {
  'use strict';
  if (!$ || window.__kodySelectFocus) return;
  window.__kodySelectFocus = true;

  var SEL = 'input[type=number], input[type=text], input[type=search], input[type=tel], input[type=email], input[type=url], input[type=password], input:not([type]), input.select-on-focus, textarea.select-on-focus';

  $(document).on('focus', SEL, function () {
    var el = this;
    if (el.readOnly || el.disabled || el.hasAttribute('data-no-select')) return;
    el.__kodyJustFocused = true;
    window.setTimeout(function () {
      try { el.select(); } catch (e) {}
    }, 0);
  });

  // أول mouseup بعد الفوكس بالكليك: امنعه عشان المتصفح ميلغيش التحديد
  $(document).on('mouseup', SEL, function (e) {
    if (this.__kodyJustFocused) {
      this.__kodyJustFocused = false;
      e.preventDefault();
    }
  });
  $(document).on('blur', SEL, function () { this.__kodyJustFocused = false; });
})(window.jQuery || window.$);
