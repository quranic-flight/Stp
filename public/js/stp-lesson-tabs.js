/* دو تبِ ویرایش درس — هر دو پنل در DOM می‌مانند.
 *
 * تعویض تب پس از لمسِ هر پنل عمداً با reload انجام می‌شود: در این حالت
 * ویرایشِ نیمه‌کاره نه با یک جابه‌جاییِ بی‌صدا گم می‌شود و نه پنل دوم باید
 * دوباره‌سازیِ ویرایشگرهای مستقل را حدس بزند.
 */
(function () {
  'use strict';

  var VALID_TABS = ['workshop', 'advanced'];

  function validTab(value) {
    return VALID_TABS.indexOf(String(value || '')) !== -1 ? String(value) : '';
  }

  function queryTab() {
    var search = String((window.location && window.location.search) || '');
    try {
      return validTab(new URLSearchParams(search).get('stp_tab'));
    } catch (error) {
      var match = search.match(/[?&]stp_tab=([^&]*)/);
      return validTab(match ? decodeURIComponent(match[1]) : '');
    }
  }

  function reloadForTab(name) {
    var href = String((window.location && window.location.href) || '');
    try {
      var url = new URL(href || window.location.pathname, window.location.href);
      url.searchParams.set('stp_tab', name);
      window.location.assign(url.toString());
      return;
    } catch (error) {
      /* URL/URLSearchParams در مرورگرهای خیلی قدیمی ممکن است نباشند. */
      var separator = href.indexOf('?') === -1 ? '?' : '&';
      window.location.href = href + separator + 'stp_tab=' + encodeURIComponent(name);
    }
  }

  function init() {
    var root = document.getElementById('stp-lesson-tabs');
    if (!root) return;

    var tabs = {};
    var panels = {};
    var touched = {};
    VALID_TABS.forEach(function (name) {
      tabs[name] = root.querySelector('[data-lt-tab="' + name + '"]');
      panels[name] = document.getElementById('stp-lt-panel-' + name);
      touched[name] = false;
    });

    function selectTab(name) {
      name = validTab(name) || 'workshop';
      VALID_TABS.forEach(function (item) {
        var active = item === name;
        var tab = tabs[item];
        var panel = panels[item];
        if (tab) {
          tab.setAttribute('aria-selected', active ? 'true' : 'false');
          tab.setAttribute('tabindex', active ? '0' : '-1');
        }
        if (panel) {
          panel.hidden = !active;
          panel.style.display = active ? '' : 'none';
          panel.setAttribute('aria-hidden', active ? 'false' : 'true');
        }
      });
      root.setAttribute('data-active-tab', name);
    }

    function requestTab(name, sourceTab) {
      name = validTab(name);
      var current = validTab(root.getAttribute('data-active-tab')) || 'workshop';
      if (!name || name === current) return;

      if (touched[current]) {
        var leave = window.confirm('در این پنل تغییراتی انجام داده‌ای. با رفتن به تب دیگر، تغییرات ذخیره‌نشده از بین می‌رود. ادامه می‌دهی؟');
        if (!leave) {
          if (sourceTab && typeof sourceTab.focus === 'function') sourceTab.focus();
          return;
        }
        reloadForTab(name);
        return;
      }
      selectTab(name);
    }

    VALID_TABS.forEach(function (name) {
      var panel = panels[name];
      var tab = tabs[name];
      if (panel) {
        ['input', 'change', 'pointerup'].forEach(function (eventName) {
          panel.addEventListener(eventName, function () { touched[name] = true; });
        });
      }
      if (tab) {
        tab.addEventListener('click', function () { requestTab(name, tab); });
        tab.addEventListener('keydown', function (event) {
          var index = VALID_TABS.indexOf(name);
          var next = '';
          if (event.key === 'ArrowLeft' || event.key === 'ArrowUp') next = VALID_TABS[(index + 1) % VALID_TABS.length];
          if (event.key === 'ArrowRight' || event.key === 'ArrowDown') next = VALID_TABS[(index + VALID_TABS.length - 1) % VALID_TABS.length];
          if (event.key === 'Home') next = VALID_TABS[0];
          if (event.key === 'End') next = VALID_TABS[VALID_TABS.length - 1];
          if (!next) return;
          event.preventDefault();
          if (tabs[next] && typeof tabs[next].focus === 'function') tabs[next].focus();
          requestTab(next, tabs[next]);
        });
      }
    });

    var requested = queryTab();
    var configured = validTab(root.getAttribute('data-default-tab'));
    selectTab(requested || configured || 'workshop');

    window.STP_LESSON_TABS = {
      selectTab: selectTab,
      requestTab: requestTab,
      touched: touched,
      initialTab: requested || configured || 'workshop'
    };
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
  else init();
}());
